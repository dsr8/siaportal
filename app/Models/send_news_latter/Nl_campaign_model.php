<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

/**
 * Newsletter campaigns.
 * Phase 2 (writer): name, subject, preheader, sender, reply-to, pasted HTML, drafts, copies,
 * personalization and pre-send checks. Sending (SES), schedule and counters come in later phases.
 */
class Nl_campaign_model extends Model
{
    protected $table      = 'tbl_nl_campaign';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    public const STATUSES = ['draft' => 'Draft', 'scheduled' => 'Scheduled', 'sending' => 'Sending', 'paused' => 'Paused', 'sent' => 'Sent', 'cancelled' => 'Stopped'];

    // Personalization: {{first_name}} or with fallback text {{first_name|there}}.
    public const MERGE_FIELDS = [
        'first_name' => 'First name', 'last_name' => 'Last name', 'full_name' => 'Full name',
        'email' => 'Email', 'phone' => 'Phone', 'country' => 'Country', 'city' => 'City',
    ];
    // Links filled in per recipient at send time (Phase 3/4). In previews they point to "#".
    public const LINK_TAGS = ['unsubscribe_url' => 'Unsubscribe link', 'preferences_url' => 'Preferences link', 'view_in_browser_url' => 'View in browser link'];

    // Company sender details for every newsletter (sender name = the RCIC's name since 2026-11-22).
    // The brand itself is still written "Sia Immigration" (not "SIA").
    public const DEFAULT_FROM_NAME  = 'Manpreet Joshi RCIC';
    public const DEFAULT_FROM_EMAIL = 'connect@siaimmigration.com';
    public const DEFAULT_REPLY_TO   = 'consult@siaimmigration.com';

    // Business details required in every marketing email (CASL): name, mailing address, way to unsubscribe.
    public const BUSINESS_NAME    = 'Sia Immigration Solutions Inc.';
    public const BUSINESS_ADDRESS = '#304 — 8318 120 Street, Surrey, BC V3W 3N4, Canada';

    /**
     * Adds the compact business footer (name, address, why they get it, unsubscribe) when the newsletter
     * HTML has no unsubscribe link of its own. A newsletter with its own footer + {{unsubscribe_url}} is left as it is.
     */
    public static function withFooter(string $html): string
    {
        if (preg_match('/\{\{\s*(unsubscribe_url|unsubscribe)\s*\}\}/i', $html)) {
            return $html;
        }
        $f = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;"><tr><td align="center" style="padding:18px 16px 26px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:18px;color:#6b7280;">'
            . '<b style="color:#374151;">' . htmlspecialchars(self::BUSINESS_NAME) . '</b><br>' . htmlspecialchars(self::BUSINESS_ADDRESS) . '<br>'
            . 'You receive this email because you subscribed to updates from ' . htmlspecialchars(self::DEFAULT_FROM_NAME) . '.<br>'
            . '<a href="{{view_in_browser_url}}" style="color:#374151;text-decoration:underline;">View in browser</a> &nbsp;·&nbsp; '
            . '<a href="{{unsubscribe_url}}" style="color:#374151;text-decoration:underline;">Unsubscribe</a></td></tr></table>';
        return preg_match('#</body>#i', $html) ? preg_replace('#</body>#i', $f . '</body>', $html, 1) : $html . $f;
    }

    // Signed, per-recipient unsubscribe token "<campaign>-<contact>-<signature>" (no login needed to use it).
    /**
     * Address of a public (client-facing) newsletter page. Clients must only see the company domain, so on live
     * .env nl.public_url = https://siaimmigration.com/nl/ — the website forwards /nl/… to this CRM (website
     * controller Nl.php). Without the setting the CRM's own send_news_latter/… address is used.
     */
    public static function publicUrl(string $path = ''): string
    {
        $base = trim((string) env('nl.public_url', ''));
        return rtrim($base !== '' ? $base : base_url('newsletter'), '/') . '/' . ltrim($path, '/');
    }

    /** "Unsubscribe from all" page clients are sent to (live: the website's own siaimmigration.com/Home/unsubscribe). */
    public static function unsubscribePageUrl(): string
    {
        return trim((string) env('nl.unsubscribe_page_url', '')) ?: self::publicUrl('unsubscribe');
    }

    public static function unsubToken(int $campaignId, int $contactId): string
    {
        return $campaignId . '-' . $contactId . '-' . substr(hash_hmac('sha256', $campaignId . '|' . $contactId, self::secret()), 0, 20);
    }

    /** @return array{0:int,1:int}|null  [campaign id, contact id] when the token is genuine */
    public static function readUnsubToken(string $token): ?array
    {
        if (!preg_match('/^(\d+)-(\d+)-([a-f0-9]{20})$/', $token, $m)) {
            return null;
        }
        return hash_equals(self::unsubToken((int) $m[1], (int) $m[2]), $token) ? [(int) $m[1], (int) $m[2]] : null;
    }

    public static function secret(): string
    {
        $s = trim((string) env('nl.secret', ''));
        if ($s === '') {
            throw new \RuntimeException('nl.secret is missing in .env — needed to sign unsubscribe links.');
        }
        return $s;
    }

    // Brevo tags in HTML made for Brevo → our tags, so old newsletters can be pasted as they are.
    public const TAG_ALIASES = [
        'mirror' => 'view_in_browser_url', 'unsubscribe' => 'unsubscribe_url', 'update_profile' => 'preferences_url',
        'contact.firstname' => 'first_name', 'contact.lastname' => 'last_name', 'contact.email' => 'email', 'contact.sms' => 'phone',
    ];

    private static function tagName(string $t): string
    {
        $t = strtolower(trim($t));
        return self::TAG_ALIASES[$t] ?? $t;
    }

    private const EDITABLE = ['name', 'subject', 'preheader', 'share_image', 'from_name', 'from_email', 'reply_to', 'html_body'];
    private const MAX_LEN  = ['name' => 255, 'subject' => 255, 'preheader' => 255, 'share_image' => 500, 'from_name' => 150, 'from_email' => 191, 'reply_to' => 191];

    /** A share image must be a public http(s) link (social apps fetch it themselves). '' = automatic. */
    public static function validShareImage(string $url): bool
    {
        return $url === '' || (strlen($url) <= 500 && preg_match('#^https?://[^\s"\'<>]+$#i', $url) && filter_var($url, FILTER_VALIDATE_URL) !== false);
    }

    /**
     * Link-preview picture. Can be changed at any time — also after sending, because that is when the
     * "view in browser" link gets shared. Returns [ok, message].
     */
    public function setShareImage(int $id, string $url, ?int $by): array
    {
        $url = trim($url);
        if (!self::validShareImage($url)) {
            return [false, 'Please use a full image link starting with https://'];
        }
        if (!$this->getOne($id)) {
            return [false, 'Newsletter not found.'];
        }
        $this->db->table($this->table)->where('id', $id)->update(['share_image' => $url === '' ? null : $url, 'updated_by' => $by, 'update_on' => date('Y-m-d H:i:s')]);
        return [true, $url === '' ? 'Link preview picture set back to automatic.' : 'Link preview picture saved.'];
    }

    // ── dashboard ─────────────────────────────────────────────

    // Last sent campaigns with open / click rates worked out (rate base = delivered, else recipients).
    public function getLastSent(int $limit = 3): array
    {
        if (!$this->db->tableExists($this->table)) {
            return [];
        }
        $rows = $this->db->table($this->table)
            ->select('id, name, subject, status, sent_at, recipients, delivered, unique_opens, unique_clicks, conversions')
            ->where('status', 'sent')
            ->orderBy('sent_at', 'desc')
            ->limit($limit)
            ->get()->getResultArray();

        foreach ($rows as &$r) {
            $base = (int) $r['delivered'] > 0 ? (int) $r['delivered'] : (int) $r['recipients'];
            $r['open_rate']  = $base > 0 ? round($r['unique_opens'] * 100 / $base, 2) : 0;
            $r['click_rate'] = $base > 0 ? round($r['unique_clicks'] * 100 / $base, 2) : 0;
        }
        return $rows;
    }

    public function getStatusCounts(): array
    {
        $out = array_fill_keys(array_keys(self::STATUSES), 0);
        if (!$this->db->tableExists($this->table)) {
            return $out;
        }
        foreach ($this->db->table($this->table)->select('status, COUNT(*) AS c')->groupBy('status')->get()->getResultArray() as $r) {
            $out[$r['status']] = (int) $r['c'];
        }
        return $out;
    }

    // ── list ──────────────────────────────────────────────────

    private function listQuery(array $f)
    {
        $b = $this->db->table($this->table . ' c');
        if (!empty($f['status'])) {
            $b->where('c.status', $f['status']);
        }
        if (!empty($f['q'])) {
            $b->groupStart()->like('c.name', $f['q'])->orLike('c.subject', $f['q'])->groupEnd();
        }
        return $b;
    }

    public function getList(array $f, int $page, int $perPage): array
    {
        return $this->listQuery($f)
            ->select("c.id, c.name, c.subject, c.from_name, c.status, c.scheduled_at, c.sent_at, c.recipients, c.insert_on, c.update_on,
                      TRIM(CONCAT(IFNULL(u.firstname, ''), ' ', IFNULL(u.lastname, ''))) AS updated_by_name", false)
            ->join('tbl_reg u', 'u.id = IFNULL(c.updated_by, c.created_by)', 'left')
            ->orderBy('c.id', 'desc')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
    }

    public function countList(array $f): int
    {
        return (int) $this->listQuery($f)->countAllResults();
    }

    public function getOne(int $id): ?array
    {
        $row = $this->db->table($this->table)->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    // Sender fields filled in on every new newsletter.
    public static function defaultSender(): array
    {
        return ['from_name' => self::DEFAULT_FROM_NAME, 'from_email' => self::DEFAULT_FROM_EMAIL, 'reply_to' => self::DEFAULT_REPLY_TO];
    }

    // ── save / copy / delete ──────────────────────────────────

    /** Returns [true, id] or [false, message]. Only drafts can be edited. */
    public function saveDraft(?int $id, array $in, ?int $by): array
    {
        $data = [];
        $in = array_merge($in, self::defaultSender()); // sender is fixed: whatever is posted, the company sender is saved
        foreach (self::EDITABLE as $f) {
            $v = (string) ($in[$f] ?? '');
            $v = $f === 'html_body' ? $v : trim(preg_replace('/\s+/u', ' ', $v));
            if (isset(self::MAX_LEN[$f])) {
                $v = mb_substr($v, 0, self::MAX_LEN[$f]);
            }
            $data[$f] = $v === '' ? null : $v;
        }
        foreach (['from_email', 'reply_to'] as $f) {
            if ($data[$f] !== null) {
                $data[$f] = strtolower($data[$f]);
            }
        }
        if ($data['name'] === null) {
            return [false, 'Please give the campaign an internal name.'];
        }
        // A draft may be incomplete, but whatever is filled must be a real email address.
        foreach (['from_email' => 'Sender email', 'reply_to' => 'Reply-to address'] as $f => $label) {
            if ($data[$f] !== null && !Nl_contact_model::isValidEmail($data[$f])) {
                return [false, $label . ' is not a valid email address.'];
            }
        }
        if (!self::validShareImage((string) $data['share_image'])) {
            return [false, 'The link preview picture must be a full image link starting with https://'];
        }
        if (strlen((string) $data['html_body']) > 5 * 1024 * 1024) {
            return [false, 'The HTML is larger than 5 MB. Please host big images online and link them instead of embedding them.'];
        }

        $now = date('Y-m-d H:i:s');
        if ($id) {
            $old = $this->getOne($id);
            if (!$old) {
                return [false, 'Campaign not found.'];
            }
            if ($old['status'] !== 'draft') {
                return [false, 'Only drafts can be edited. Use "Duplicate" to reuse this newsletter.'];
            }
            $this->db->table($this->table)->where('id', $id)->update($data + ['updated_by' => $by, 'update_on' => $now]);
            return [true, $id];
        }
        $this->db->table($this->table)->insert($data + ['status' => 'draft', 'created_by' => $by, 'updated_by' => $by, 'insert_on' => $now, 'update_on' => $now]);
        return [true, (int) $this->db->insertID()];
    }

    /** Copy any campaign (sent ones too) into a new draft. Returns the new id or null. */
    public function duplicate(int $id, ?int $by): ?int
    {
        $old = $this->getOne($id);
        if (!$old) {
            return null;
        }
        $data = array_intersect_key($old, array_flip(self::EDITABLE));
        $data['name'] = mb_substr('Copy of ' . $old['name'], 0, 255);
        $data = array_merge($data, self::defaultSender()); // a copy of an old newsletter gets today's fixed sender
        $now = date('Y-m-d H:i:s');
        $this->db->table($this->table)->insert($data + ['status' => 'draft', 'copied_from' => $id, 'created_by' => $by, 'updated_by' => $by, 'insert_on' => $now, 'update_on' => $now]);
        return (int) $this->db->insertID();
    }

    public function deleteDraft(int $id): bool
    {
        $this->db->table($this->table)->where('id', $id)->where('status', 'draft')->delete();
        return $this->db->affectedRows() > 0;
    }

    // ── personalization ───────────────────────────────────────

    /**
     * Fills {{tag}} / {{tag|fallback}} for one contact. Values are HTML-escaped.
     * $links: unsubscribe_url etc. (real per-recipient links when sending, "#" in previews).
     */
    public static function merge(string $text, array $contact, array $links = [], bool $html = true): string
    {
        $c = $contact;
        $c['full_name'] = trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''));
        return (string) preg_replace_callback('/\{\{\s*([a-z_.]+)\s*(?:\|([^}]*))?\}\}/i', static function ($m) use ($c, $links, $html) {
            $tag = self::tagName($m[1]);
            if (isset(self::LINK_TAGS[$tag])) {
                return $links[$tag] ?? '#';
            }
            if (!isset(self::MERGE_FIELDS[$tag])) {
                return $m[0]; // unknown tag stays visible (the checks report it)
            }
            $v = trim((string) ($c[$tag] ?? ''));
            if ($v === '') {
                $v = trim((string) ($m[2] ?? ''));
            }
            return $html ? htmlspecialchars($v, ENT_QUOTES, 'UTF-8') : $v;
        }, $text);
    }

    /**
     * The email as one contact receives it: [subject, html, text].
     * The preheader goes in as hidden text at the top of <body> (what inboxes show next to the subject).
     */
    public static function buildEmail(array $c, array $contact, array $links = []): array
    {
        $subject = self::merge((string) $c['subject'], $contact, $links, false);
        $html    = self::merge((string) $c['html_body'], $contact, $links);
        $pre     = trim(self::merge((string) ($c['preheader'] ?? ''), $contact, $links, false));
        if ($pre !== '') {
            $hidden = '<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">'
                . htmlspecialchars($pre, ENT_QUOTES, 'UTF-8') . str_repeat('&#8204;&nbsp;', 40) . '</div>';
            $html = preg_match('/<body\b[^>]*>/i', $html) ? preg_replace('/(<body\b[^>]*>)/i', '$1' . $hidden, $html, 1) : $hidden . $html;
        }
        return [$subject, $html, self::toText($html, $pre)];
    }

    // Plain-text part (some inboxes and spam filters look for it): links kept as "text (url)".
    public static function toText(string $html, string $preheader = ''): string
    {
        $t = preg_replace('#<(head|style|script|title)\b.*?</\1>#is', '', $html);
        $t = preg_replace('#<div style="display:none[^>]*>.*?</div>#is', '', $t);
        $t = preg_replace_callback('#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', static function ($m) {
            $txt = trim(strip_tags($m[2]));
            return $txt !== '' && $txt !== $m[1] ? $txt . ' (' . $m[1] . ')' : $m[1];
        }, $t);
        $t = preg_replace('#<br\s*/?>|</(p|div|h[1-6]|tr|li|table)>#i', "\n", $t);
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
        $t = preg_replace("/[ \t\x{00A0}\x{200C}]+/u", ' ', $t);
        $t = trim(preg_replace("/\n\s*\n\s*\n+/", "\n\n", preg_replace("/ *\n */", "\n", $t)));
        return $t;
    }

    /**
     * Text a normal email app (Gmail, Apple Mail, browser) would show: HTML comments removed the way
     * browsers do it (a comment runs to the first "-->"), then head / style / tags stripped.
     */
    public static function visibleText(string $html): string
    {
        $t = preg_replace('/<!--.*?-->/s', ' ', $html);
        $t = preg_replace('/<!--.*$/s', ' ', (string) $t); // an unclosed comment hides everything after it
        $t = preg_replace('#<(head|style|script|title)\b.*?</\1>#is', ' ', (string) $t);
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $t), ENT_QUOTES, 'UTF-8')));
    }

    /**
     * The picture social media shows when the "view in browser" link is shared (og:image): the first
     * real content picture — not a logo, icon or tracking pixel. Absolute https/http links only.
     */
    public static function shareImage(string $html): string
    {
        if (!preg_match_all('/<img\b[^>]*>/i', $html, $m)) {
            return '';
        }
        $fallback = '';
        foreach ($m[0] as $tag) {
            if (!preg_match('/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $tag, $s)) {
                continue;
            }
            $src = html_entity_decode($s[1], ENT_QUOTES, 'UTF-8');
            if (!preg_match('#^https?://#i', $src) || strpos($src, '{{') !== false) {
                continue;
            }
            $w = preg_match('/\bwidth\s*=\s*["\']?(\d+)/i', $tag, $wm) ? (int) $wm[1] : 0;
            $small = ($w > 0 && $w < 200) || preg_match('/\bwidth\s*:\s*(\d+)px/i', $tag, $cw) && (int) $cw[1] < 200;
            $logoish = preg_match('/logo|icon|pixel|spacer|social|facebook|instagram|linkedin|youtube|whatsapp|twitter/i', $src . ' ' . ($tag));
            if (!$small && !$logoish) {
                return $src;
            }
            if ($fallback === '' && !$small) {
                $fallback = $src; // e.g. a large logo, better than nothing
            }
        }
        return $fallback;
    }

    /**
     * Visible text blocks (headings, paragraphs, cards, addresses …) that appear more than once —
     * a section that was repeated by mistake. Short repeated labels ("Read more ›", "Explore") are normal
     * and ignored. Returns text => count, longest repeats first.
     */
    public static function repeatedBlocks(string $html): array
    {
        $t = preg_replace('/<!--.*?-->/s', ' ', $html);
        $t = preg_replace('#<(head|style|script|title)\b.*?</\1>#is', ' ', (string) $t);
        $t = preg_replace('#<div[^>]*display\s*:\s*none[^>]*>.*?</div>#is', ' ', (string) $t); // hidden preheader
        $t = preg_replace('#<(br|/p|/div|/td|/th|/tr|/li|/h[1-6]|/table)\b[^>]*>#i', "\n", (string) $t);
        $t = html_entity_decode(strip_tags((string) $t), ENT_QUOTES, 'UTF-8');
        $seen = [];
        foreach (preg_split('/\n+/', $t) as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line));
            if (mb_strlen($line) < 24 || preg_match('#^(https?://|\{\{)#i', $line)) {
                continue;
            }
            $k = mb_strtolower($line);
            $seen[$k] = ['text' => $line, 'n' => ($seen[$k]['n'] ?? 0) + 1];
        }
        $rep = [];
        foreach ($seen as $s) {
            if ($s['n'] > 1) {
                $rep[$s['text']] = $s['n'];
            }
        }
        uksort($rep, static function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); });
        return $rep;
    }

    /**
     * Repairs the common broken form of Outlook "not mso" blocks. Correct:  <!--[if !mso]><!--> … <!--<![endif]-->
     * Broken: <!--[if !mso]> … <![endif]-->  — every other app treats the whole block as a comment and hides it.
     */
    public static function repairConditionalComments(string $html): string
    {
        return (string) preg_replace_callback('/<!--\[if\s+!\s*mso[^\]]*\]>(?!\s*<!-->)(.*?)<!\[endif\]-->/is', static function ($m) {
            return '<!--[if !mso]><!-->' . $m[1] . '<!--<![endif]-->';
        }, $html);
    }

    public static function sampleContact(): array
    {
        return ['first_name' => 'Aman', 'last_name' => 'Sharma', 'email' => 'aman.sharma@example.com', 'phone' => '+1 416 555 0100', 'country' => 'Canada', 'city' => 'Toronto'];
    }

    // ── checks before sending (spec point 8) ──────────────────

    /**
     * Fast checks that need no network. Returns [[level, group, message], ...]
     * level: error (must fix before sending) | warning (should fix) | ok | info.
     */
    public static function checks(array $c): array
    {
        $out  = [];
        $add  = static function ($level, $group, $msg) use (&$out) { $out[] = [$level, $group, $msg]; };
        $html = (string) ($c['html_body'] ?? '');

        // Required details
        foreach (['subject' => 'Subject line', 'from_name' => 'Sender name', 'from_email' => 'Sender email'] as $f => $label) {
            if (trim((string) ($c[$f] ?? '')) === '') {
                $add('error', 'Details', $label . ' is empty.');
            }
        }
        if (trim($html) === '') {
            $add('error', 'Details', 'The newsletter HTML is empty.');
        }
        if (trim((string) ($c['preheader'] ?? '')) === '') {
            $add('warning', 'Details', 'No inbox preview text (preheader). Inboxes will show the first words of the email instead.');
        }
        if (mb_strlen((string) ($c['subject'] ?? '')) > 90) {
            $add('warning', 'Details', 'Subject is ' . mb_strlen($c['subject']) . ' characters — inboxes usually cut it after about 60–90.');
        }
        if (trim((string) ($c['reply_to'] ?? '')) === '') {
            $add('info', 'Details', 'No reply-to address: replies will go to the sender email.');
        }
        // Company sender rules: "Manpreet Joshi RCIC" <connect@…>, replies to consult@….
        foreach (['from_name' => [self::DEFAULT_FROM_NAME, 'Sender name'], 'from_email' => [self::DEFAULT_FROM_EMAIL, 'Sender email'],
                  'reply_to' => [self::DEFAULT_REPLY_TO, 'Reply-to']] as $f => [$want, $label]) {
            $v = trim((string) ($c[$f] ?? ''));
            $same = $f === 'from_name' ? $v === $want : strtolower($v) === $want;
            if ($v !== '' && !$same) {
                $add('warning', 'Details', $label . ' is "' . $v . '" — the company standard is "' . $want . '".');
            }
        }
        // A typo in the domain ("siaimmigtation.com") would lose every reply.
        $rt = strtolower(trim((string) ($c['reply_to'] ?? '')));
        if ($rt !== '' && $rt !== self::DEFAULT_REPLY_TO && strpos($rt, '@') !== false) {
            $domain = substr(strrchr($rt, '@'), 1);
            if ($domain !== '' && !checkdnsrr($domain, 'MX') && !checkdnsrr($domain, 'A')) {
                $add('error', 'Details', 'Reply-to domain "' . $domain . '" does not exist — replies would be lost. Check the spelling.');
            }
        }
        if (empty(array_filter(array_column($out, 0), static fn ($l) => $l === 'error'))) {
            $add('ok', 'Details', 'Subject, sender and HTML are filled in.');
        }

        // Personalization tags
        $all = ($c['subject'] ?? '') . ' ' . ($c['preheader'] ?? '') . ' ' . $html;
        if (preg_match_all('/\{\{\s*([^}|]*?)\s*(?:\|[^}]*)?\}\}/', $all, $m)) {
            $bad = array_unique(array_filter($m[1], static fn ($t) => !isset(self::MERGE_FIELDS[self::tagName($t)]) && !isset(self::LINK_TAGS[self::tagName($t)])));
            foreach ($bad as $t) {
                $add('error', 'Personalization', 'Unknown tag {{' . $t . '}} — it would be sent as plain text.');
            }
            $noFallback = [];
            foreach ($m[0] as $i => $whole) {
                $t = self::tagName($m[1][$i]);
                if (isset(self::MERGE_FIELDS[$t]) && strpos($whole, '|') === false) {
                    $noFallback[$t] = true;
                }
            }
            if ($noFallback) {
                $add('warning', 'Personalization', 'No fallback text for ' . implode(', ', array_map(static fn ($t) => '{{' . $t . '}}', array_keys($noFallback)))
                    . '. Contacts without that detail get an empty space — e.g. use {{first_name|there}}.');
            }
            if (!$bad) {
                $add('ok', 'Personalization', 'All personalization tags are known.');
            }
        }

        if ($html === '') {
            return $out;
        }

        // Placeholders left by the AI / template, e.g. [ADD NEWSLETTER HEADLINE] or [ADD LINK]
        $ph = self::placeholders(($c['subject'] ?? '') . ' ' . ($c['preheader'] ?? '') . ' ' . $html);
        if ($ph) {
            $add('error', 'Details', count($ph) . ' placeholder(s) still to fill: ' . implode(', ', array_slice($ph, 0, 4)) . (count($ph) > 4 ? ' …' : '')
                . ' — use "Fill placeholders" above the HTML.');
        }

        // Unsubscribe
        if (!preg_match('/\{\{\s*(unsubscribe_url|unsubscribe)\s*\}\}/i', $html)) {
            $add('info', 'Unsubscribe', 'No {{unsubscribe_url}} in the HTML. The footer with business details and an unsubscribe link is added automatically to every marketing email when sending.');
        } else {
            $add('ok', 'Unsubscribe', 'Unsubscribe link is in the HTML. Make sure your footer also shows the company name and address (' . self::BUSINESS_NAME . ', ' . self::BUSINESS_ADDRESS . '). One-click unsubscribe is added to every email automatically.');
        }

        // Links
        $links = self::links($html);
        $empty = $insecure = 0;
        foreach ($links as $u) {
            if ($u === '' || $u === '#' || stripos($u, 'javascript:') === 0) {
                $empty++;
            } elseif (stripos($u, 'http://') === 0) {
                $insecure++;
            }
        }
        if ($empty) {
            $add('error', 'Links', $empty . ' link(s) go nowhere (empty, "#" or javascript:).');
        }
        if ($insecure) {
            $add('warning', 'Links', $insecure . ' link(s) use http:// instead of https://.');
        }
        if ($links && !$empty) {
            $add('ok', 'Links', count($links) . ' link(s) found. Use "Check links & images" to test that they open.');
        }

        // Images
        $imgs = self::images($html);
        $noAlt = $relative = $httpImg = $embedded = 0;
        foreach ($imgs as $i) {
            if ($i['alt'] === null || trim($i['alt']) === '') {
                $noAlt++;
            }
            if (stripos($i['src'], 'data:') === 0) {
                $embedded++;
            } elseif ($i['src'] === '' || !preg_match('#^(https?:)?//#i', $i['src'])) {
                $relative++;
            } elseif (stripos($i['src'], 'http://') === 0) {
                $httpImg++;
            }
        }
        if ($relative) {
            $add('error', 'Images', $relative . ' image(s) have no full web address (e.g. "images/a.jpg"). They will be missing in the inbox — use https://… links.');
        }
        if ($embedded) {
            $add('warning', 'Images', $embedded . ' image(s) are embedded as data: — Gmail and Outlook usually block these. Host them online instead.');
        }
        if ($httpImg) {
            $add('warning', 'Images', $httpImg . ' image(s) use http:// — some inboxes block them. Use https://.');
        }
        if ($noAlt) {
            $add('warning', 'Images', $noAlt . ' image(s) have no alt text (shown when images are blocked).');
        }
        if ($imgs && !$relative && !$embedded) {
            $add('ok', 'Images', count($imgs) . ' image(s) use full web addresses.');
        }

        // Content hidden from every app except Outlook (broken conditional comments)
        if (preg_match('/<!--\[if\s+!\s*mso[^\]]*\]>(?!\s*<!-->)/i', $html)) {
            $add('error', 'Compatibility', 'An "<!--[if !mso]>" block is written wrongly — Gmail, Apple Mail and Yahoo will hide its content. It must be "<!--[if !mso]><!-->" … "<!--<![endif]-->".');
        }
        if (strlen($html) > 1024 && mb_strlen(self::visibleText($html)) < 30) {
            $add('error', 'Compatibility', 'The email shows (almost) nothing in Gmail, Apple Mail or a browser — the content is probably inside an HTML comment or hidden. Check the HTML before sending.');
        }

        // Email HTML compatibility
        $compat = [
            '/<script\b/i'                         => ['error', '<script> is removed by every inbox.'],
            '/<form\b/i'                           => ['warning', 'Forms do not work in most inboxes — link to a web page instead.'],
            '/<iframe\b/i'                         => ['error', '<iframe> is blocked by inboxes.'],
            '/<(video|audio)\b/i'                  => ['warning', 'Video/audio do not play in most inboxes — use an image that links to the video.'],
            '/<svg\b/i'                            => ['warning', 'SVG images do not show in Gmail and Outlook — use PNG or JPG.'],
            '/display\s*:\s*(flex|grid)/i'         => ['warning', 'CSS flex/grid is not supported in Outlook — use tables for layout.'],
            '/position\s*:\s*(absolute|fixed)/i'   => ['warning', 'CSS position absolute/fixed is ignored by most inboxes.'],
            '/<link\b[^>]*stylesheet/i'            => ['warning', 'External stylesheets (<link>) are removed by Gmail — put CSS inline.'],
            '/@import\b/i'                         => ['warning', 'CSS @import is not supported by most inboxes.'],
            '/background(-image)?\s*:[^;"]*url\(/i' => ['warning', 'CSS background images do not show in Outlook (desktop) — keep important content out of backgrounds.'],
        ];
        $compatIssues = 0;
        foreach ($compat as $re => [$level, $msg]) {
            if (preg_match($re, $html)) {
                $add($level, 'Compatibility', $msg);
                $compatIssues++;
            }
        }
        $kb = (int) ceil(strlen($html) / 1024);
        if ($kb > 102) {
            $add('warning', 'Compatibility', 'HTML is ' . $kb . ' KB. Gmail cuts messages over ~102 KB and hides the rest (including the unsubscribe link).');
            $compatIssues++;
        }
        if (!preg_match('/<meta[^>]+name=["\']?viewport/i', $html)) {
            $add('info', 'Compatibility', 'No <meta name="viewport"> — the mobile layout may be zoomed out on some phones.');
        }
        $rep = self::repeatedBlocks($html);
        if ($rep) {
            $ex = [];
            foreach (array_slice($rep, 0, 3, true) as $txt => $n) {
                $ex[] = '"' . (mb_strlen($txt) > 60 ? mb_substr($txt, 0, 57) . '…' : $txt) . '" (' . $n . '×)';
            }
            $add('warning', 'Content', count($rep) . ' part(s) of the newsletter appear more than once: ' . implode(', ', $ex)
                . (count($rep) > 3 ? ' …' : '') . '. Keep each section once — e.g. "Change with AI": "remove the repeated sections".');
            $compatIssues++;
        }
        if (!$compatIssues) {
            $add('ok', 'Compatibility', 'No common email-HTML problems found (' . $kb . ' KB).');
        }
        foreach (self::spamChecks($c) as $s) {
            $out[] = $s;
        }
        return $out;
    }

    // Words spam filters (SpamAssassin, Gmail, Outlook) weigh against marketing email. Kept short and
    // specific so normal immigration wording ("free assessment" is fine once) does not trip it.
    private const SPAM_WORDS = [
        'act now', 'apply now!', 'as seen on', 'buy now', 'call now', 'cash bonus', 'click here', 'click below', 'congratulations',
        'dear friend', 'double your', 'earn money', 'extra income', 'final notice', 'free gift', 'free money', 'get paid',
        'guaranteed', '100% guaranteed', 'guarantee', 'increase sales', 'limited time', 'lowest price', 'make money', 'million dollars',
        'no cost', 'no fees', 'no obligation', 'not spam', 'once in a lifetime', 'order now', 'risk-free', 'risk free', 'special promotion',
        'this is not spam', 'urgent', 'winner', 'you have been selected', 'you\'re a winner', 'claim your', '100% free', 'act immediately',
        'visa guaranteed', 'guaranteed visa', 'guaranteed pr', 'guaranteed job', 'instant approval', 'pre-approved',
    ];
    private const SHORTENERS = ['bit.ly', 'tinyurl.com', 'goo.gl', 't.co', 'ow.ly', 'is.gd', 'buff.ly', 'rebrand.ly', 'cutt.ly', 'shorturl.at', 'rb.gy', 'tiny.cc', 'bl.ink', 's.id', 'shorte.st'];

    /**
     * Point 12 — content that makes spam filters put a newsletter in Spam / Promotions-spam.
     * [level, 'Spam filters', message] like checks(). Authentication (SPF / DKIM / DMARC) is on
     * Reports → Amazon account; this looks only at what is inside the newsletter.
     */
    public static function spamChecks(array $c): array
    {
        $out = [];
        $add = static function ($level, $msg) use (&$out) { $out[] = [$level, 'Spam filters', $msg]; };
        $subject = trim((string) ($c['subject'] ?? ''));
        $html = (string) ($c['html_body'] ?? '');
        if ($html === '' && $subject === '') {
            return $out;
        }
        $text = self::visibleText($html);
        $lower = mb_strtolower($subject . ' ' . $text);
        $problems = 0;

        // Subject
        if (preg_match('/^\s*(re|fw|fwd)\s*:/i', $subject)) {
            $add('error', 'Subject starts with "' . strtok($subject, ':') . ':" — a fake reply / forward is treated as deceptive and goes to spam.');
            $problems++;
        }
        $caps = preg_match_all('/\b[A-Z]{4,}\b/', preg_replace('/\b(RCIC|CRS|PNP|IRCC|LMIA|BCPNP|OINP|AAIP|SINP|MPNP|NSNP|PGWP|CEC|FSW|FST|USA|CANADA)\b/', '', $subject));
        if ($caps >= 2) {
            $add('warning', 'Subject has ' . $caps . ' words in CAPITALS — spam filters score shouting. Use normal capitals.');
            $problems++;
        }
        if (substr_count($subject, '!') > 1 || preg_match('/[!?]{2,}|\${2,}/', $subject)) {
            $add('warning', 'Subject has "!!", "??" or "$$" — remove them; at most one "!".');
            $problems++;
        }
        $emoji = preg_match_all('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $subject);
        if ($emoji > 2) {
            $add('warning', 'Subject has ' . $emoji . ' emojis — keep it to one or none.');
            $problems++;
        }

        // Spam phrases (subject + visible text)
        $found = [];
        foreach (self::SPAM_WORDS as $w) {
            if (strpos($lower, $w) !== false) {
                $found[] = $w;
            }
        }
        if ($found) {
            $inSubject = array_filter($found, static fn ($w) => stripos($subject, $w) !== false);
            $add(count($found) >= 3 || $inSubject ? 'warning' : 'info', 'Spam-filter words: "' . implode('", "', array_slice($found, 0, 8)) . '"'
                . ($inSubject ? ' (in the subject — worst place)' : '') . '. Rephrase, e.g. "click here" → "Read the full update", "guaranteed" → describe the real result.');
            $problems += count($found) >= 3 || $inSubject ? 1 : 0;
        }

        // Text vs images: image-only / image-heavy emails are a classic spam signal
        $imgs = $html !== '' ? count(self::images($html)) : 0;
        $chars = mb_strlen($text);
        if ($html !== '' && $imgs > 0 && $chars < 300) {
            $add('error', 'Almost no text (' . $chars . ' characters) but ' . $imgs . ' image(s) — image-only emails go to spam. Put the main message in real text, not inside pictures.');
            $problems++;
        } elseif ($imgs > 0 && $chars / max(1, $imgs) < 120) {
            $add('warning', 'Many pictures for little text (' . $imgs . ' images, ' . $chars . ' characters of text). Aim for at least 2–3 short paragraphs of real text per big image.');
            $problems++;
        }
        $letters = preg_replace('/[^A-Za-z]/', '', $text);
        if (strlen($letters) > 200 && strlen(preg_replace('/[^A-Z]/', '', $letters)) / strlen($letters) > 0.35) {
            $add('warning', 'A lot of the text is in CAPITAL letters — spam filters read it as shouting.');
            $problems++;
        }
        if (substr_count($text, '!') > 8) {
            $add('info', substr_count($text, '!') . ' exclamation marks in the text — fewer looks more professional and less like spam.');
        }

        // Links
        $links = $html !== '' ? self::links($html) : [];
        $short = $ip = $mismatch = [];
        $domains = [];
        foreach ($links as $u) {
            $host = strtolower((string) parse_url($u, PHP_URL_HOST));
            if ($host === '') {
                continue;
            }
            $domains[preg_replace('/^www\./', '', $host)] = true;
            if (in_array(preg_replace('/^www\./', '', $host), self::SHORTENERS, true)) {
                $short[] = $host;
            }
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                $ip[] = $host;
            }
        }
        // a link whose visible text is a web address on another site (phishing pattern)
        if ($html !== '' && preg_match_all('#<a\b[^>]*href=["\'](https?://[^"\']+)["\'][^>]*>(.*?)</a>#is', $html, $am, PREG_SET_ORDER)) {
            foreach ($am as $a) {
                $shown = trim(html_entity_decode(strip_tags($a[2]), ENT_QUOTES, 'UTF-8'));
                if (preg_match('#^(https?://)?([a-z0-9-]+\.)+[a-z]{2,}#i', $shown, $sm) && strpos($shown, ' ') === false) {
                    $shownHost = preg_replace('/^www\./', '', strtolower((string) parse_url(preg_match('#^https?://#i', $shown) ? $shown : 'http://' . $shown, PHP_URL_HOST)));
                    $realHost = preg_replace('/^www\./', '', strtolower((string) parse_url($a[1], PHP_URL_HOST)));
                    if ($shownHost !== '' && $realHost !== '' && $shownHost !== $realHost && strpos($a[1], '{{') === false) {
                        $mismatch[] = $shown;
                    }
                }
            }
        }
        if ($short) {
            $add('error', 'Link shorteners (' . implode(', ', array_unique($short)) . ') — spam filters distrust them. Use the full link to the real page.');
            $problems++;
        }
        if ($ip) {
            $add('error', 'Links to a bare IP address (' . implode(', ', array_unique($ip)) . ') — use a domain name.');
            $problems++;
        }
        if ($mismatch) {
            $add('warning', 'Link text shows one web address but the link goes to another site (' . implode(', ', array_slice(array_unique($mismatch), 0, 3)) . ') — looks like phishing. Make the text match, or use words instead of an address.');
            $problems++;
        }
        if (count($links) > 30) {
            $add('warning', count($links) . ' links — very link-heavy emails score as spam. Keep it under about 25.');
            $problems++;
        }
        if (count($domains) > 8) {
            $add('info', 'Links go to ' . count($domains) . ' different websites — fewer, trusted domains (siaimmigration.com, canada.ca) look better.');
        }

        if (!$problems) {
            $add('ok', 'No common spam-filter triggers found in the subject, text, images and links. The email is sent with SPF + DKIM + DMARC, one-click unsubscribe and a plain-text version.');
        } else {
            $add('info', 'Tip: before a big send, send a test to the address shown on mail-tester.com and open its score — it checks the real email as an inbox would.');
        }
        return $out;
    }

    // Same pattern as the "Fill placeholders" window in the editor.
    public const PLACEHOLDER_RE = '/\[(?:ADD|INSERT|ENTER|YOUR|REPLACE|PASTE)\b[^\[\]<>]{0,100}\]/';

    /** Unique placeholders like [ADD LINK] in the text. */
    public static function placeholders(string $text): array
    {
        preg_match_all(self::PLACEHOLDER_RE, $text, $m);
        return array_values(array_unique($m[0]));
    }

    /** All href values of <a> tags (decoded), merge-link tags excluded. */
    public static function links(string $html): array
    {
        $out = [];
        if (preg_match_all('/<a\b[^>]*?\bhref\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $u = trim(html_entity_decode($x[2] !== '' ? $x[2] : ($x[3] ?? '') . ($x[4] ?? ''), ENT_QUOTES, 'UTF-8'));
                if (strpos($u, '{{') === 0 || preg_match('/^(mailto|tel|sms):/i', $u)) { // per-recipient tag links are filled at send time
                    continue;
                }
                $out[] = $u;
            }
        }
        return $out;
    }

    /** <img> tags: [[src, alt|null], ...] */
    public static function images(string $html): array
    {
        $out = [];
        if (preg_match_all('/<img\b[^>]*>/i', $html, $m)) {
            foreach ($m[0] as $tag) {
                $src = preg_match('/\bsrc\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $s) ? ($s[2] !== '' ? $s[2] : ($s[3] ?? '') . ($s[4] ?? '')) : '';
                $alt = preg_match('/\balt\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $a) ? ($a[2] !== '' ? $a[2] : ($a[3] ?? '') . ($a[4] ?? '')) : null;
                $out[] = ['src' => trim(html_entity_decode($src, ENT_QUOTES, 'UTF-8')), 'alt' => $alt];
            }
        }
        return $out;
    }
}
