<?php
namespace App\Libraries\send_news_latter;

/**
 * Tests that the links and images of a newsletter open (spec point 8: broken links, missing images).
 * All URLs are checked in parallel with a short timeout. Only public http(s) addresses are
 * contacted — localhost / private network addresses are refused, and redirects are not followed
 * (a 3xx answer counts as working), so this cannot be used to probe the internal network.
 */
class Nl_link_checker
{
    private const MAX_URLS = 80;
    private const TIMEOUT  = 8;

    /** @param string[] $urls  @return array<int, array{url:string, ok:bool, code:int, note:string}> */
    public static function check(array $urls): array
    {
        $urls = array_slice(array_values(array_unique(array_filter(array_map('trim', $urls)))), 0, self::MAX_URLS);
        $out = [];
        $mh = curl_multi_init();
        $handles = [];
        $pins = [];
        foreach ($urls as $i => $u) {
            $full = strpos($u, '//') === 0 ? 'https:' . $u : $u;
            [$why, $pin] = self::refuse($full);
            if ($why !== null) {
                $out[$i] = ['url' => $u, 'ok' => false, 'code' => 0, 'note' => $why];
                continue;
            }
            $pins[$i] = $pin;
            $ch = curl_init($full);
            curl_setopt_array($ch, [
                CURLOPT_RESOLVE => $pin, // connect to the IP that was checked, not a fresh DNS answer
                CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT => self::TIMEOUT, CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (newsletter link check)',
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            if (defined('CURLOPT_PROTOCOLS')) {
                curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            }
            curl_multi_add_handle($mh, $ch);
            $handles[$i] = $ch;
        }
        self::runAll($mh);

        $retry = [];
        foreach ($handles as $i => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            // Some servers refuse HEAD (403/405/501) — try those again with a normal GET.
            if (in_array($code, [403, 405, 501], true)) {
                $retry[$i] = true;
                continue;
            }
            $out[$i] = self::result($urls[$i], $code, $err);
        }
        if ($retry) {
            $handles = [];
            foreach (array_keys($retry) as $i) {
                $u = strpos($urls[$i], '//') === 0 ? 'https:' . $urls[$i] : $urls[$i];
                $ch = curl_init($u);
                curl_setopt_array($ch, [
                    CURLOPT_RESOLVE => $pins[$i],
                    CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_RANGE => '0-1023',
                    CURLOPT_TIMEOUT => self::TIMEOUT, CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (newsletter link check)',
                ]);
                if (defined('CURLOPT_PROTOCOLS')) {
                    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
                }
                curl_multi_add_handle($mh, $ch);
                $handles[$i] = $ch;
            }
            self::runAll($mh);
            foreach ($handles as $i => $ch) {
                $out[$i] = self::result($urls[$i], (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), curl_error($ch));
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
        }
        curl_multi_close($mh);
        ksort($out);
        return array_values($out);
    }

    private static function runAll($mh): void
    {
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running && $status === CURLM_OK);
    }

    private static function result(string $url, int $code, string $err): array
    {
        if ($code === 0) {
            return ['url' => $url, 'ok' => false, 'code' => 0, 'note' => $err !== '' ? 'Could not open (' . $err . ')' : 'No answer'];
        }
        if ($code >= 200 && $code < 400) {
            return ['url' => $url, 'ok' => true, 'code' => $code, 'note' => $code >= 300 ? 'Works (redirects)' : 'Works'];
        }
        return ['url' => $url, 'ok' => false, 'code' => $code, 'note' => $code === 404 ? 'Not found (404)' : 'Error ' . $code];
    }

    /**
     * [reason to refuse | null, CURLOPT_RESOLVE pin]. Allowed only when every IP of the host is public;
     * the pin makes curl connect to exactly that checked IP (no second DNS lookup in between).
     */
    private static function refuse(string $url): array
    {
        $p = parse_url($url);
        if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) {
            return ['Not a web address', []];
        }
        $host = trim($p['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) {
            return ['Website not found (domain does not exist)', []];
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return ['Local / private address — will not open for recipients', []];
            }
        }
        $port = (int) ($p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80));
        return [null, [$host . ':' . $port . ':' . $ips[0]]];
    }
}
