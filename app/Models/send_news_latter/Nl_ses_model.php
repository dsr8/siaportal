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

    private function call(string $action): \SimpleXMLElement
    {
        $host    = 'email.' . $this->region . '.amazonaws.com';
        $body    = http_build_query(['Action' => $action, 'Version' => '2010-12-01']);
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
            CURLOPT_TIMEOUT        => 10,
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
            throw new \RuntimeException('Amazon SES ' . $action . ' failed: ' . $msg);
        }
        return $xml;
    }
}
