<?php
namespace App\Libraries\send_news_latter;

use App\Models\send_news_latter\Nl_campaign_model;

/**
 * Protection for the public subscribe / unsubscribe forms (no login).
 *  1. Honeypot: a hidden "website" field people never fill — bots do.
 *  2. Form token: signed time stamp handed out when the form is shown. A post is refused when it comes
 *     faster than 3 seconds (bots) or later than 2 hours, or when the token was not made by us.
 *  3. Rate limit per IP address (and per email for the emails we send).
 *  4. Captcha: Google reCAPTCHA v2 "I'm not a robot" (same keys as the website home page) when .env has
 *     nl.recaptcha.site_key + nl.recaptcha.secret; otherwise Cloudflare Turnstile when nl.turnstile.* are set.
 * And the last line of defence: nothing changes until the person clicks the link in the email we send.
 */
class Nl_public_guard
{
    private const MIN_SECONDS = 3;
    private const MAX_SECONDS = 7200;

    public static function turnstileSiteKey(): string
    {
        return trim((string) env('nl.turnstile.site_key', ''));
    }

    public static function recaptchaSiteKey(): string
    {
        return trim((string) env('nl.recaptcha.site_key', ''));
    }

    /** Which captcha the forms show: ['type' => 'recaptcha'|'turnstile'|'', 'site_key' => ...]. */
    public static function captcha(): array
    {
        if (self::recaptchaSiteKey() !== '' && trim((string) env('nl.recaptcha.secret', '')) !== '') {
            return ['type' => 'recaptcha', 'site_key' => self::recaptchaSiteKey()];
        }
        if (self::turnstileSiteKey() !== '' && trim((string) env('nl.turnstile.secret', '')) !== '') {
            return ['type' => 'turnstile', 'site_key' => self::turnstileSiteKey()];
        }
        return ['type' => '', 'site_key' => ''];
    }

    /** The captcha box + its script for a plain HTML form (unsubscribe page). [box html, head html] */
    public static function captchaHtml(): array
    {
        $c = self::captcha();
        if ($c['type'] === 'recaptcha') {
            return ['<div class="g-recaptcha" data-sitekey="' . esc($c['site_key']) . '" style="margin-bottom:12px;"></div>',
                '<script src="https://www.google.com/recaptcha/api.js" async defer></script>'];
        }
        if ($c['type'] === 'turnstile') {
            return ['<div class="cf-turnstile" data-sitekey="' . esc($c['site_key']) . '" style="margin-bottom:12px;"></div>',
                '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'];
        }
        return ['', ''];
    }

    /** True when the request came through the website's /nl/ forwarder (shared secret header, .env nl.proxy_key). */
    public static function viaProxy($request): bool
    {
        $key = trim((string) env('nl.proxy_key', ''));
        return $key !== '' && hash_equals($key, (string) $request->getHeaderLine('X-NL-Proxy-Key'));
    }

    /** The visitor's IP — through the website forwarder it is in X-Forwarded-For (only trusted with the secret). */
    public static function clientIp($request): string
    {
        if (self::viaProxy($request)) {
            $ip = trim(explode(',', (string) $request->getHeaderLine('X-Forwarded-For'))[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        return (string) $request->getIPAddress();
    }

    public static function formToken(): string
    {
        $t = (string) time();
        return $t . '.' . substr(hash_hmac('sha256', 'nl-form|' . $t, Nl_campaign_model::secret()), 0, 20);
    }

    /** Pages / sites allowed to post the subscribe form from the browser (CORS). */
    public static function allowedOrigins(): array
    {
        $env = trim((string) env('nl.widget_origins', ''));
        $list = $env !== '' ? preg_split('/[\s,;]+/', $env) : ['https://www.siaimmigration.com', 'https://siaimmigration.com'];
        $list[] = rtrim(preg_replace('#^(https?://[^/]+).*$#', '$1', base_url()), '/'); // the CRM itself
        return array_values(array_unique(array_filter(array_map(static fn ($o) => rtrim(trim($o), '/'), $list))));
    }

    /**
     * Checks one post. $in = posted fields, $action = 'subscribe' | 'unsubscribe'.
     * Returns null when fine, or a message for the visitor.
     */
    public static function check(array $in, string $action, string $ip): ?string
    {
        if (trim((string) ($in['website'] ?? '')) !== '') {
            return 'Something went wrong. Please try again.'; // honeypot filled = bot (no hint why)
        }
        $tok = (string) ($in['nl_t'] ?? '');
        if (!preg_match('/^(\d{9,11})\.([a-f0-9]{20})$/', $tok, $m)
            || !hash_equals(substr(hash_hmac('sha256', 'nl-form|' . $m[1], Nl_campaign_model::secret()), 0, 20), $m[2])) {
            return 'The form has expired. Please reload the page and try again.';
        }
        $age = time() - (int) $m[1];
        if ($age < self::MIN_SECONDS) {
            return 'That was very fast — please wait a moment and try again.';
        }
        if ($age > self::MAX_SECONDS) {
            return 'The form has expired. Please reload the page and try again.';
        }
        if (!self::rate('ip-' . $action . '-' . $ip, 8, 3600)) {
            return 'Too many tries from your connection. Please try again in an hour.';
        }
        $c = self::captcha();
        if ($c['type'] === 'recaptcha') {
            $resp = (string) ($in['g-recaptcha-response'] ?? '');
            if ($resp === '') {
                return 'Please tick "I\'m not a robot" and try again.';
            }
            if (!self::verifyCaptcha('https://www.google.com/recaptcha/api/siteverify', (string) env('nl.recaptcha.secret'), $resp, $ip)) {
                return 'The security check failed or expired. Please tick "I\'m not a robot" again.';
            }
        } elseif ($c['type'] === 'turnstile') {
            $resp = (string) ($in['cf-turnstile-response'] ?? '');
            if ($resp === '' || !self::verifyCaptcha('https://challenges.cloudflare.com/turnstile/v0/siteverify', (string) env('nl.turnstile.secret'), $resp, $ip)) {
                return 'Please complete the security check and try again.';
            }
        }
        return null;
    }

    /** True while $key has been used fewer than $max times in the last $seconds (then counts this use). */
    public static function rate(string $key, int $max, int $seconds): bool
    {
        $cache = \Config\Services::cache();
        $k = 'nlrl_' . md5($key);
        $n = (int) $cache->get($k);
        if ($n >= $max) {
            return false;
        }
        $cache->save($k, $n + 1, $seconds);
        return true;
    }

    /** Asks Google (reCAPTCHA) or Cloudflare (Turnstile) whether the captcha answer is real. */
    private static function verifyCaptcha(string $url, string $secret, string $response, string $ip): bool
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 12,
            CURLOPT_POSTFIELDS => http_build_query(['secret' => trim($secret), 'response' => $response, 'remoteip' => $ip])]);
        $raw = curl_exec($ch);
        if ($raw === false) {
            log_message('error', 'Newsletter captcha check could not reach ' . $url . ': ' . curl_error($ch));
        }
        curl_close($ch);
        $res = json_decode((string) $raw, true);
        return !empty($res['success']);
    }

    // ── signed links in the emails we send (confirm subscribe / confirm unsubscribe) ──

    public static function linkToken(string $action, string $email, string $source = ''): string
    {
        $data = rtrim(strtr(base64_encode(json_encode(['a' => $action, 'e' => $email, 's' => $source, 't' => time()])), '+/', '-_'), '=');
        return $data . '.' . substr(hash_hmac('sha256', 'nl-link|' . $data, Nl_campaign_model::secret()), 0, 32);
    }

    /** [email, source] when the token is ours, for $action and not older than 7 days — else null. */
    public static function readLinkToken(string $token, string $action): ?array
    {
        if (!preg_match('/^([A-Za-z0-9_-]+)\.([a-f0-9]{32})$/', $token, $m)
            || !hash_equals(substr(hash_hmac('sha256', 'nl-link|' . $m[1], Nl_campaign_model::secret()), 0, 32), $m[2])) {
            return null;
        }
        $d = json_decode((string) base64_decode(strtr($m[1], '-_', '+/')), true);
        if (!is_array($d) || ($d['a'] ?? '') !== $action || time() - (int) ($d['t'] ?? 0) > 7 * 86400) {
            return null;
        }
        return [(string) $d['e'], (string) ($d['s'] ?? '')];
    }
}
