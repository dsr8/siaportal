<?php
namespace App\Models\send_news_latter;

// Reads sending activity straight from Amazon SES (account-wide: newsletter + any other
// mail sent through the same SES account). No DB. Uses the SES v1 query API with a
// hand-made SigV4 signature, so no AWS SDK is needed.
//
// .env keys (IAM user needs only ses:GetSendStatistics + ses:GetSendQuota):
//   nl.ses.region = ap-south-1
//   nl.ses.key    = AKIA...
//   nl.ses.secret = ...
class Nl_ses_model
{
    private const CACHE_KEY = 'nl_ses_activity';
    private const CACHE_TTL = 900;   // 15 min — SES stats are 15-min buckets anyway
    private const ERROR_TTL = 120;

    private $region;
    private $key;
    private $secret;

    public function __construct()
    {
        $this->region = trim((string) env('nl.ses.region', ''));
        $this->key    = trim((string) env('nl.ses.key', ''));
        $this->secret = trim((string) env('nl.ses.secret', ''));
    }

    public function isConfigured(): bool
    {
        return $this->region !== '' && $this->key !== '' && $this->secret !== '';
    }

    // ['configured', 'error', 'sent_7d', 'bounces_7d', 'complaints_7d', 'rejects_7d',
    //  'daily' => [Y-m-d => sent], 'max_24h', 'sent_24h', 'max_rate', 'checked_at']
    public function getActivity(bool $refresh = false): array
    {
        if (!$this->isConfigured()) {
            return ['configured' => false];
        }
        if (!$refresh) {
            $cached = cache(self::CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $out = ['configured' => true, 'error' => null, 'checked_at' => date('Y-m-d H:i:s')];
        try {
            $out += $this->sendStatistics();
            $out += $this->sendQuota();
            cache()->save(self::CACHE_KEY, $out, self::CACHE_TTL);
        } catch (\Throwable $e) {
            $out['error'] = $e->getMessage();
            cache()->save(self::CACHE_KEY, $out, self::ERROR_TTL);
        }
        return $out;
    }

    private function sendStatistics(): array
    {
        $xml = $this->call('GetSendStatistics');

        $daily = [];
        for ($i = 6; $i >= 0; $i--) {
            $daily[date('Y-m-d', strtotime("-$i days"))] = 0;
        }
        $from = strtotime(date('Y-m-d', strtotime('-6 days')) . ' 00:00:00');
        $t = ['sent_7d' => 0, 'bounces_7d' => 0, 'complaints_7d' => 0, 'rejects_7d' => 0];

        $points = $xml->GetSendStatisticsResult->SendDataPoints->member ?? [];
        foreach ($points as $p) {
            $ts = strtotime((string) $p->Timestamp);
            if ($ts === false || $ts < $from) {
                continue;
            }
            $day = date('Y-m-d', $ts);
            $sent = (int) $p->DeliveryAttempts;
            if (isset($daily[$day])) {
                $daily[$day] += $sent;
            }
            $t['sent_7d']       += $sent;
            $t['bounces_7d']    += (int) $p->Bounces;
            $t['complaints_7d'] += (int) $p->Complaints;
            $t['rejects_7d']    += (int) $p->Rejects;
        }
        return $t + ['daily' => $daily];
    }

    private function sendQuota(): array
    {
        $r = $this->call('GetSendQuota')->GetSendQuotaResult;
        return [
            'max_24h'  => (int) $r->Max24HourSend,
            'sent_24h' => (int) $r->SentLast24Hours,
            'max_rate' => (float) $r->MaxSendRate,
        ];
    }

    // ── sending (test emails now; campaigns later) ────────────

    public function getQuota(): array
    {
        return $this->sendQuota();
    }

    // New accounts are in the SES "sandbox": 200 emails a day, only to verified addresses / domains.
    public function isSandbox(): bool
    {
        return $this->sendQuota()['max_24h'] <= 200;
    }

    /** Verification status per identity (email or domain): identity => Success|Pending|Failed|... ; missing = not added. */
    public function verificationStatus(array $identities): array
    {
        $p = [];
        foreach (array_values(array_unique($identities)) as $i => $id) {
            $p['Identities.member.' . ($i + 1)] = $id;
        }
        if (!$p) {
            return [];
        }
        $out = [];
        foreach ($this->call('GetIdentityVerificationAttributes', $p)->GetIdentityVerificationAttributesResult->VerificationAttributes->entry as $e) {
            $out[strtolower((string) $e->key)] = (string) $e->value->VerificationStatus;
        }
        return $out;
    }

    /** Can SES send FROM / (in sandbox) TO this address? Verified address or its verified domain. */
    public function isVerified(string $email, array $status): bool
    {
        $domain = strtolower(substr(strrchr($email, '@'), 1));
        if ($domain === 'simulator.amazonses.com') {
            return true; // Amazon's test mailboxes (success@, bounce@, complaint@ …) work even in the sandbox
        }
        return ($status[strtolower($email)] ?? '') === 'Success' || ($status[$domain] ?? '') === 'Success';
    }

    // Asks AWS to email a verification link to $email (needed for test recipients while in the sandbox).
    public function requestVerification(string $email): void
    {
        $this->call('VerifyEmailIdentity', ['EmailAddress' => $email]);
    }

    /**
     * Sends one email. $m: from_email, from_name, reply_to, to, subject, html, text, cc, bcc (optional lists).
     * Returns the SES MessageId. CC/BCC addresses equal to "to" or repeated are dropped.
     */
    public function sendEmail(array $m): string
    {
        $from = $m['from_email'];
        if (trim((string) ($m['from_name'] ?? '')) !== '') {
            $from = '=?UTF-8?B?' . base64_encode(trim($m['from_name'])) . '?= <' . $m['from_email'] . '>';
        }
        $p = [
            'Source' => $from,
            'Destination.ToAddresses.member.1' => $m['to'],
        ];
        $seen = [strtolower(trim((string) $m['to'])) => true];
        foreach (['cc' => 'CcAddresses', 'bcc' => 'BccAddresses'] as $key => $field) {
            $n = 0;
            foreach ((array) ($m[$key] ?? []) as $addr) {
                $addr = strtolower(trim((string) $addr));
                if ($addr === '' || isset($seen[$addr]) || !filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $seen[$addr] = true;
                $p['Destination.' . $field . '.member.' . (++$n)] = $addr;
            }
        }
        $p += [
            'Message.Subject.Data' => $m['subject'], 'Message.Subject.Charset' => 'UTF-8',
            'Message.Body.Html.Data' => $m['html'], 'Message.Body.Html.Charset' => 'UTF-8',
            'Message.Body.Text.Data' => $m['text'], 'Message.Body.Text.Charset' => 'UTF-8',
        ];
        if (!empty($m['reply_to'])) {
            $p['ReplyToAddresses.member.1'] = $m['reply_to'];
        }
        // Configuration set → SES publishes bounces / complaints / deliveries to SNS → our webhook.
        $set = trim((string) env('nl.ses.config_set', ''));
        if ($set !== '') {
            $p['ConfigurationSetName'] = $set;
        }
        return (string) $this->call('SendEmail', $p, 30)->SendEmailResult->MessageId;
    }

    /**
     * Sends one complete MIME message (needed for List-Unsubscribe headers). $m: from_email, from_name,
     * reply_to, to, subject, html, text, headers (extra "Name" => "value"). Returns the SES MessageId.
     * Errors are thrown with the SES error code first, e.g. "[Throttling] Maximum sending rate exceeded."
     */
    public function sendRaw(array $m): string
    {
        $enc = static fn ($s) => mb_encode_mimeheader((string) $s, 'UTF-8', 'B', "\r\n");
        $boundary = 'nl_' . bin2hex(random_bytes(12));
        $h = [
            'From' => (trim((string) ($m['from_name'] ?? '')) !== '' ? $enc(trim($m['from_name'])) . ' ' : '') . '<' . $m['from_email'] . '>',
            'To' => '<' . $m['to'] . '>',
            'Subject' => $enc($m['subject']),
            'Date' => date('r'),
            'MIME-Version' => '1.0',
        ];
        if (!empty($m['reply_to'])) {
            $h['Reply-To'] = '<' . $m['reply_to'] . '>';
        }
        foreach ((array) ($m['headers'] ?? []) as $k => $v) {
            $h[$k] = $v;
        }
        $h['Content-Type'] = 'multipart/alternative; boundary="' . $boundary . '"';
        $raw = '';
        foreach ($h as $k => $v) {
            $raw .= $k . ': ' . str_replace(["\r", "\n"], '', (string) $v) . "\r\n"; // no header injection
        }
        $raw .= "\r\n";
        // Quoted-printable (like normal mail programs): readable text for spam filters, which score
        // base64-encoded text parts as "disguised" (SpamAssassin MIME_BASE64_TEXT).
        foreach (['text/plain' => (string) $m['text'], 'text/html' => (string) $m['html']] as $type => $body) {
            $body = preg_replace("/\r\n|\r|\n/", "\r\n", $body);
            $raw .= '--' . $boundary . "\r\nContent-Type: " . $type . "; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
                . quoted_printable_encode($body) . "\r\n";
        }
        $raw .= '--' . $boundary . "--\r\n";

        $p = ['RawMessage.Data' => base64_encode($raw), 'Destinations.member.1' => $m['to']];
        $set = trim((string) env('nl.ses.config_set', ''));
        if ($set !== '') {
            $p['ConfigurationSetName'] = $set;
        }
        return (string) $this->call('SendRawEmail', $p, 30)->SendRawEmailResult->MessageId;
    }

    // ── account health (SES v2 REST API) ──────────────────────

    /**
     * Account status for the Reports → Amazon page (cached 10 min, ?refresh=1 skips the cache):
     *  account: enforcement (HEALTHY | PROBATION | SHUTDOWN), production, sending_enabled, review (text)
     *  quota:   max_24h, sent_24h, max_rate
     *  stats:   last 14 days from GetSendStatistics — sent, bounces, complaints, rejects + per day
     *  events:  which events the configuration set sends to SNS (open/click tracking on?)
     * Each part has its own 'error' (the IAM user may not have every read right).
     */
    public function getHealth(bool $refresh = false): array
    {
        if (!$this->isConfigured()) {
            return ['configured' => false];
        }
        $ck = 'nl_ses_health';
        if (!$refresh && is_array($c = cache($ck))) {
            return $c;
        }
        $out = ['configured' => true, 'checked_at' => date('Y-m-d H:i:s'), 'region' => $this->region];
        try {
            $a = $this->callV2('GET', '/v2/email/account');
            $out['account'] = [
                'enforcement' => (string) ($a['EnforcementStatus'] ?? ''), 'production' => !empty($a['ProductionAccessEnabled']),
                'sending_enabled' => !empty($a['SendingEnabled']), 'dedicated_ip' => !empty($a['DedicatedIpAutoWarmupEnabled']),
                'review' => (string) ($a['Details']['ReviewDetails']['Status'] ?? ''), 'case' => (string) ($a['Details']['ReviewDetails']['CaseId'] ?? ''),
            ];
        } catch (\Throwable $e) {
            $out['account'] = ['error' => $e->getMessage()];
        }
        try {
            $out['quota'] = $this->sendQuota();
        } catch (\Throwable $e) {
            $out['quota'] = ['error' => $e->getMessage()];
        }
        try {
            $out['stats'] = $this->stats14();
        } catch (\Throwable $e) {
            $out['stats'] = ['error' => $e->getMessage()];
        }
        $set = trim((string) env('nl.ses.config_set', ''));
        $out['config_set'] = $set;
        if ($set !== '') {
            try {
                $d = $this->callV2('GET', '/v2/email/configuration-sets/' . rawurlencode($set) . '/event-destinations');
                $types = [];
                $sns = '';
                foreach ($d['EventDestinations'] ?? [] as $ed) {
                    if (!empty($ed['Enabled'])) {
                        $types = array_merge($types, array_map('strtolower', (array) ($ed['MatchingEventTypes'] ?? [])));
                        $sns = $sns ?: (string) ($ed['SnsDestination']['TopicArn'] ?? '');
                    }
                }
                $out['events'] = ['types' => array_values(array_unique($types)), 'sns' => $sns];
            } catch (\Throwable $e) {
                $out['events'] = ['error' => $e->getMessage()];
            }
        }
        cache()->save($ck, $out, 600);
        return $out;
    }

    /**
     * Sending domain authentication as Amazon sees it (DKIM, custom MAIL FROM) — for the spam check.
     * ['dkim' => SUCCESS|PENDING|FAILED|…, 'dkim_signing' => bool, 'dkim_tokens' => [...], 'mail_from' => domain, 'mail_from_status' => SUCCESS|…]
     */
    public function getIdentity(string $domain): array
    {
        $ck = 'nl_ses_identity_' . md5($domain);
        if (is_array($c = cache($ck))) {
            return $c;
        }
        try {
            $i = $this->callV2('GET', '/v2/email/identities/' . rawurlencode($domain));
            $out = [
                'verified' => !empty($i['VerifiedForSendingStatus']),
                'dkim' => (string) ($i['DkimAttributes']['Status'] ?? ''), 'dkim_signing' => !empty($i['DkimAttributes']['SigningEnabled']),
                'dkim_tokens' => (array) ($i['DkimAttributes']['Tokens'] ?? []),
                'mail_from' => (string) ($i['MailFromAttributes']['MailFromDomain'] ?? ''), 'mail_from_status' => (string) ($i['MailFromAttributes']['MailFromDomainStatus'] ?? ''),
            ];
        } catch (\Throwable $e) {
            $out = ['error' => $e->getMessage()];
        }
        cache()->save($ck, $out, 600);
        return $out;
    }

    /** Last 14 days (all SES has): totals + per day. */
    private function stats14(): array
    {
        $xml = $this->call('GetSendStatistics');
        $daily = [];
        for ($i = 13; $i >= 0; $i--) {
            $daily[date('Y-m-d', strtotime("-$i days"))] = ['sent' => 0, 'bounces' => 0, 'complaints' => 0, 'rejects' => 0];
        }
        $t = ['sent' => 0, 'bounces' => 0, 'complaints' => 0, 'rejects' => 0];
        foreach ($xml->GetSendStatisticsResult->SendDataPoints->member ?? [] as $p) {
            $ts = strtotime((string) $p->Timestamp);
            $day = $ts ? date('Y-m-d', $ts) : null;
            if (!$day || !isset($daily[$day])) {
                continue;
            }
            foreach (['sent' => 'DeliveryAttempts', 'bounces' => 'Bounces', 'complaints' => 'Complaints', 'rejects' => 'Rejects'] as $k => $f) {
                $daily[$day][$k] += (int) $p->$f;
                $t[$k] += (int) $p->$f;
            }
        }
        return $t + ['daily' => $daily];
    }

    /** Signed call to the SES v2 REST API. Returns the decoded JSON. */
    private function callV2(string $method, string $path, int $timeout = 10): array
    {
        $host    = 'email.' . $this->region . '.amazonaws.com';
        $amzDate = gmdate('Ymd\THis\Z');
        $day     = gmdate('Ymd');
        $payload = hash('sha256', '');
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';
        $canonical = "$method\n$path\n\nhost:$host\nx-amz-content-sha256:$payload\nx-amz-date:$amzDate\n\n$signedHeaders\n$payload";
        $scope  = "$day/{$this->region}/ses/aws4_request";
        $toSign = "AWS4-HMAC-SHA256\n$amzDate\n$scope\n" . hash('sha256', $canonical);
        $k = hash_hmac('sha256', $day, 'AWS4' . $this->secret, true);
        $k = hash_hmac('sha256', $this->region, $k, true);
        $k = hash_hmac('sha256', 'ses', $k, true);
        $k = hash_hmac('sha256', 'aws4_request', $k, true);
        $ch = curl_init('https://' . $host . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => [
                'X-Amz-Date: ' . $amzDate, 'X-Amz-Content-Sha256: ' . $payload,
                'Authorization: AWS4-HMAC-SHA256 Credential=' . $this->key . '/' . $scope . ', SignedHeaders=' . $signedHeaders
                    . ', Signature=' . hash_hmac('sha256', $toSign, $k),
            ],
        ]);
        $res  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($res === false) {
            throw new \RuntimeException('Could not reach Amazon SES: ' . $err);
        }
        $j = json_decode((string) $res, true);
        if ($code !== 200 || !is_array($j)) {
            $msg = is_array($j) ? (string) ($j['message'] ?? $j['Message'] ?? '') : '';
            if ($code === 403) {
                $msg = 'No permission to read this (the AWS user needs this read right). ' . $msg;
            }
            throw new \RuntimeException('Amazon said HTTP ' . $code . ($msg !== '' ? ': ' . $msg : ''));
        }
        return $j;
    }

    private function call(string $action, array $params = [], int $timeout = 10): \SimpleXMLElement
    {
        $host    = 'email.' . $this->region . '.amazonaws.com';
        $body    = http_build_query(['Action' => $action, 'Version' => '2010-12-01'] + $params, '', '&', PHP_QUERY_RFC3986);
        $ctype   = 'application/x-www-form-urlencoded; charset=utf-8';
        $amzDate = gmdate('Ymd\THis\Z');
        $day     = gmdate('Ymd');

        $signedHeaders = 'content-type;host;x-amz-date';
        $canonical = "POST\n/\n\ncontent-type:$ctype\nhost:$host\nx-amz-date:$amzDate\n\n$signedHeaders\n" . hash('sha256', $body);
        $scope     = "$day/{$this->region}/ses/aws4_request";
        $toSign    = "AWS4-HMAC-SHA256\n$amzDate\n$scope\n" . hash('sha256', $canonical);

        $k = hash_hmac('sha256', $day, 'AWS4' . $this->secret, true);
        $k = hash_hmac('sha256', $this->region, $k, true);
        $k = hash_hmac('sha256', 'ses', $k, true);
        $k = hash_hmac('sha256', 'aws4_request', $k, true);
        $signature = hash_hmac('sha256', $toSign, $k);

        $ch = curl_init('https://' . $host . '/');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: ' . $ctype,
                'X-Amz-Date: ' . $amzDate,
                'Authorization: AWS4-HMAC-SHA256 Credential=' . $this->key . '/' . $scope
                    . ', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature,
            ],
        ]);
        $res  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($res === false) {
            throw new \RuntimeException('Could not reach Amazon SES: ' . $err);
        }
        $xml = @simplexml_load_string($res);
        if ($code !== 200 || $xml === false) {
            $msg = $xml !== false && isset($xml->Error->Message) ? (string) $xml->Error->Message : 'HTTP ' . $code;
            $errCode = $xml !== false && isset($xml->Error->Code) ? (string) $xml->Error->Code : 'HTTP' . $code;
            throw new \RuntimeException('[' . $errCode . '] Amazon SES ' . $action . ' failed: ' . $msg);
        }
        return $xml;
    }
}
