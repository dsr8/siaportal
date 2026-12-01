<?php
namespace App\Libraries\send_news_latter;

/**
 * Checks that a message really comes from Amazon SNS, from OUR topic:
 *  1. the signing certificate is downloaded only from https://sns.<region>.amazonaws.com/….pem
 *  2. the RSA signature over the SNS fields must match (SignatureVersion 1 = SHA1, 2 = SHA256)
 *  3. the TopicArn must be one of ours (.env nl.ses.sns_topic_arn, comma-separated)
 * Without (3) anyone with an AWS account could point their own topic at our URL and send fake
 * bounces that block real contacts — so with no topic set in .env, nothing is accepted.
 */
class Nl_sns_verifier
{
    private const CERT_HOST = '/^sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/';

    /** @return string|null  null when valid, otherwise why it was refused */
    public static function check(array $m): ?string
    {
        foreach (['Type', 'MessageId', 'Timestamp', 'TopicArn', 'Signature', 'SigningCertURL', 'SignatureVersion'] as $k) {
            if (!isset($m[$k]) || !is_string($m[$k]) || $m[$k] === '') {
                return 'Missing ' . $k;
            }
        }
        $allowed = array_filter(array_map('trim', explode(',', (string) env('nl.ses.sns_topic_arn', ''))));
        if (!$allowed) {
            return 'No SNS topic allowed yet (set nl.ses.sns_topic_arn in .env)';
        }
        if (!in_array($m['TopicArn'], $allowed, true)) {
            return 'Topic not allowed: ' . $m['TopicArn'];
        }
        $cert = self::certificate($m['SigningCertURL']);
        if ($cert === null) {
            return 'Bad signing certificate URL';
        }
        $algo = $m['SignatureVersion'] === '2' ? OPENSSL_ALGO_SHA256 : ($m['SignatureVersion'] === '1' ? OPENSSL_ALGO_SHA1 : null);
        if ($algo === null) {
            return 'Unknown SignatureVersion';
        }
        $key = openssl_pkey_get_public($cert);
        $sig = base64_decode($m['Signature'], true);
        if (!$key || $sig === false || openssl_verify(self::stringToSign($m), $sig, $key, $algo) !== 1) {
            return 'Signature does not match';
        }
        return null;
    }

    // The fields AWS signs, in this exact order: "Name\nValue\n" each.
    public static function stringToSign(array $m): string
    {
        $keys = $m['Type'] === 'Notification'
            ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
            : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
        $s = '';
        foreach ($keys as $k) {
            if (isset($m[$k])) { // Subject is optional on notifications
                $s .= $k . "\n" . $m[$k] . "\n";
            }
        }
        return $s;
    }

    // Is this an SNS subscribe link we may open? (https, SNS host, the ConfirmSubscription action)
    public static function isSnsUrl(string $url): bool
    {
        $p = parse_url($url);
        parse_str((string) ($p['query'] ?? ''), $q);
        return $p && ($p['scheme'] ?? '') === 'https' && preg_match(self::CERT_HOST, strtolower($p['host'] ?? ''))
            && ($q['Action'] ?? '') === 'ConfirmSubscription';
    }

    private static function certificate(string $url): ?string
    {
        $p = parse_url($url);
        if (!$p || ($p['scheme'] ?? '') !== 'https' || !preg_match(self::CERT_HOST, strtolower($p['host'] ?? '')) || substr($p['path'] ?? '', -4) !== '.pem') {
            return null;
        }
        $file = WRITEPATH . 'cache/nl_sns_' . md5($url) . '.pem';
        if (is_file($file) && filemtime($file) > time() - 86400) {
            return (string) file_get_contents($file);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true]);
        $pem  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 200 || !is_string($pem) || strpos($pem, 'BEGIN CERTIFICATE') === false) {
            return null;
        }
        @file_put_contents($file, $pem);
        return $pem;
    }
}
