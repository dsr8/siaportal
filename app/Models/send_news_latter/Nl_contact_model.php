<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

// Newsletter contacts. One row per email (trimmed + lower-cased). Every write that changes
// status goes through here so the "a block always wins" rule lives in one place:
// unsubscribed / hard_bounced / complained are never overwritten by an import, sync or signup.
class Nl_contact_model extends Model
{
    protected $table      = 'tbl_nl_contact';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    public const STATUSES = [
        'subscribed'     => 'Subscribed',
        'pending'        => 'Pending',
        'not_subscribed' => 'Not subscribed',
        'unsubscribed'   => 'Unsubscribed',
        'hard_bounced'   => 'Hard bounced',
        'complained'     => 'Spam complaint',
    ];

    // Statuses no import / sync / signup may change. Higher number = stronger block.
    public const BLOCK_RANK = ['unsubscribed' => 1, 'hard_bounced' => 2, 'complained' => 3];

    // Detail columns an import or manual edit may fill. Blank values never overwrite.
    public const DETAIL_FIELDS = ['first_name', 'last_name', 'phone', 'country', 'city'];

    // Column sizes in tbl_nl_contact.
    private const FIELD_LEN = ['first_name' => 100, 'last_name' => 100, 'phone' => 40, 'country' => 100, 'city' => 100, 'source' => 100];

    public static function normalizeEmail(?string $email): string
    {
        return strtolower(trim((string) $email));
    }

    // Format check only — never a promise that the mailbox exists. "+" aliases stay valid.
    public static function isValidEmail(string $email): bool
    {
        return $email !== '' && strlen($email) <= 191 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    // Plain words for the "Emails not added" report.
    public static function invalidReason(string $email): string
    {
        if ($email === '') {
            return 'Email is empty';
        }
        if (strpos($email, '@') === false) {
            return 'Not an email (no @ sign)';
        }
        if (preg_match('/\s/u', $email)) {
            return 'Email has a space in it';
        }
        return 'Invalid email format';
    }

    /**
     * Puts contacts that already exist into a list. Never creates a contact or changes details.
     * Blocked contacts are not added; INSERT IGNORE + the (contact_id, group_id) key mean an
     * email is never twice in one list. $emails must be normalised and unique.
     */
    public function addExistingToList(array $emails, int $groupId): array
    {
        $out = ['matched' => 0, 'list_added' => 0, 'already_in_list' => 0, 'blocked' => 0];
        $now = date('Y-m-d H:i:s');
        foreach (array_chunk($emails, 1000) as $chunk) {
            $all = $this->db->table($this->table)->select('id, status')->whereIn('email', $chunk)->get()->getResultArray();
            if (empty($all)) {
                continue;
            }
            $out['matched'] += count($all);
            $have = array_flip(array_column($this->db->table('tbl_nl_contact_group')->select('contact_id')
                ->where('group_id', $groupId)->whereIn('contact_id', array_column($all, 'id'))->get()->getResultArray(), 'contact_id'));
            $values = [];
            foreach ($all as $a) {
                if (self::isBlocked($a['status'])) {
                    $out['blocked']++;
                } elseif (isset($have[$a['id']])) {
                    $out['already_in_list']++;
                } else {
                    $values[] = '(' . (int) $a['id'] . ',' . $groupId . ',' . $this->db->escape($now) . ')';
                }
            }
            if (!empty($values)) {
                $this->db->query('INSERT IGNORE INTO tbl_nl_contact_group (contact_id, group_id, insert_on) VALUES ' . implode(',', $values));
                $added = (int) $this->db->affectedRows();
                $out['list_added'] += $added;
                $out['already_in_list'] += count($values) - $added; // added by someone else a moment ago
            }
        }
        return $out;
    }

    /**
     * Unsubscribe from the link in an email (spec 12). Also stops this person's emails that are still
     * queued in any campaign. A stronger block (hard bounce / complaint) stays as it is.
     * Returns 'unsubscribed' | 'already' | 'not_found'.
     * A real change is written to the subscribe/unsubscribe log (campaign or General, channel) — that log
     * drives the report and the client + team emails. $notify false = old record, no emails.
     */
    public function unsubscribe(int $contactId, string $reason, ?int $campaignId = null, string $channel = 'email_link', bool $notify = true, ?string $when = null): string
    {
        $c = $this->db->table($this->table)->where('id', $contactId)->get()->getRowArray();
        if (!$c) {
            return 'not_found';
        }
        $now = date('Y-m-d H:i:s');
        $this->db->transStart();
        // Queued emails not yet sent are dropped, in every campaign.
        $this->db->table('tbl_nl_send')->where('contact_id', $contactId)->where('status', 'queued')
            ->update(['status' => 'skipped', 'error' => 'Unsubscribed']);
        $done = 'already';
        if ((self::BLOCK_RANK[$c['status']] ?? 0) < self::BLOCK_RANK['unsubscribed']) {
            $this->db->table($this->table)->where('id', $contactId)->update(['status' => 'unsubscribed', 'update_on' => $now]
                + self::statusDates('unsubscribed', $now, mb_substr($reason, 0, 255)));
            $this->db->table('tbl_nl_contact_history')->insert([
                'contact_id' => $contactId, 'event' => 'status', 'old_status' => $c['status'], 'new_status' => 'unsubscribed',
                'detail' => mb_substr($reason . ($campaignId ? ' (newsletter #' . $campaignId . ')' : ''), 0, 255),
                'source' => 'unsubscribe_link', 'created_by' => null, 'insert_on' => $now,
            ]);
            if ($campaignId) {
                $this->db->query('UPDATE tbl_nl_campaign SET unsubscribes = unsubscribes + 1 WHERE id = ?', [$campaignId]);
            }
            $done = 'unsubscribed';
        }
        $this->db->transComplete();
        if ($done === 'unsubscribed') {
            (new Nl_consent_model())->log('unsubscribe', $contactId, (string) $c['email'], $campaignId, $channel, $reason, $c['status'], $notify, $notify ? null : $when);
        }
        return $done;
    }

    // ── website subscribe forms (footer form, popup, subscribe page) — double opt-in ──

    /**
     * Someone asked to subscribe on the website. A new address is saved as "pending"; nothing else
     * changes until they click the confirm link. Returns 'pending' (send the confirm email) |
     * 'already' (subscribed) | 'blocked' (hard bounce / spam complaint — never mailed again).
     * An unsubscribed person keeps that status until they confirm again.
     */
    public function subscribeRequest(string $email, string $firstName, string $source): string
    {
        $email = self::normalizeEmail($email);
        $now = date('Y-m-d H:i:s');
        $c = $this->findByEmail($email);
        if ($c && in_array($c['status'], ['hard_bounced', 'complained'], true)) {
            return 'blocked';
        }
        if ($c && $c['status'] === 'subscribed') {
            return 'already';
        }
        $firstName = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($firstName))), 0, 100);
        if (!$c) {
            $this->db->table($this->table)->insert(['email' => $email, 'first_name' => $firstName !== '' ? $firstName : null,
                'source' => mb_substr($source, 0, 100), 'status' => 'pending', 'consent_status' => 'unknown', 'insert_on' => $now, 'update_on' => $now]);
            $this->addHistory((int) $this->db->insertID(), 'created', null, 'pending', 'Subscribed on the website — waiting for the email confirmation', $source, null);
            return 'pending';
        }
        $upd = [];
        if ($c['status'] === 'not_subscribed') {
            $upd['status'] = 'pending';
        }
        if ($firstName !== '' && trim((string) $c['first_name']) === '') {
            $upd['first_name'] = $firstName;
        }
        if ($upd) {
            $this->db->table($this->table)->where('id', $c['id'])->update($upd + ['update_on' => $now]);
        }
        $this->addHistory((int) $c['id'], 'status', $c['status'], $upd['status'] ?? $c['status'], 'Asked to subscribe on the website — confirmation email sent', $source, null);
        return 'pending';
    }

    /**
     * The person clicked "Confirm my subscription": subscribed, with the consent recorded (CASL), and
     * put into list $groupId. Returns 'subscribed' | 'already' | 'blocked'.
     */
    public function confirmSubscription(string $email, string $source, ?int $groupId): string
    {
        $email = self::normalizeEmail($email);
        $now = date('Y-m-d H:i:s');
        $c = $this->findByEmail($email);
        if ($c && in_array($c['status'], ['hard_bounced', 'complained'], true)) {
            return 'blocked';
        }
        if (!$c) { // e.g. removed by the team after asking — the person still asked for it
            $this->db->table($this->table)->insert(['email' => $email, 'source' => mb_substr($source, 0, 100), 'status' => 'pending', 'insert_on' => $now]);
            $c = $this->findByEmail($email);
        }
        $res = 'already';
        if ($c['status'] !== 'subscribed') {
            $this->db->table($this->table)->where('id', $c['id'])->update([
                'status' => 'subscribed', 'consent_status' => 'given', 'consent_source' => mb_substr('Double opt-in: ' . $source, 0, 100),
                'consent_at' => $now, 'confirmed_at' => $now, 'update_on' => $now,
            ]);
            $this->addHistory((int) $c['id'], 'status', $c['status'], 'subscribed', 'Confirmed the subscription by email (double opt-in)', $source, null);
            (new Nl_consent_model())->log('subscribe', (int) $c['id'], $email, null, 'email_confirm', 'Clicked the confirm link in the email', $c['status']);
            $res = 'subscribed';
        }
        if ($groupId) {
            $this->db->query('INSERT IGNORE INTO tbl_nl_contact_group (contact_id, group_id, insert_on) VALUES (?, ?, ?)', [(int) $c['id'], $groupId, $now]);
        }
        return $res;
    }

    /** Unsubscribe-from-everything page (after the email link was clicked). 'unsubscribed' | 'already' | 'not_found'. */
    public function unsubscribeByEmail(string $email, string $reason, string $channel = 'unsubscribe_page'): string
    {
        $c = $this->findByEmail($email);
        return $c ? $this->unsubscribe((int) $c['id'], $reason, null, $channel) : 'not_found';
    }

    // ── website forms (www.siaimmigration.com/nl/subscribe and Home/unsubscribe), run by the Contact Sync ──

    /**
     * Website subscribe form: subscribed at once (consent = the ticked box on the form) and put into list $groupId.
     * Returns [result, contact_id, detail]. result:
     *   subscribed   new contact, or a Not subscribed / Pending contact that is now Subscribed
     *   already      was Subscribed already (only added to the list if missing)
     *   was_unsubscribed  unsubscribed before → stays Unsubscribed (only their own email-confirm click can change it)
     *   blocked      hard bounce / spam complaint → never mailed again
     *   invalid      not an email address
     */
    public function webSubscribe(string $email, string $firstName, ?int $groupId, string $source, string $consentText, bool $notify = true, ?string $when = null): array
    {
        $r = $this->webSubscribeDo($email, $firstName, $groupId, $source, $consentText);
        if ($r[0] === 'subscribed') {
            (new Nl_consent_model())->log('subscribe', $r[1], $email, null, 'website_form', null, $r[3] ?? null, $notify, $notify ? null : $when);
        }
        return [$r[0], $r[1], $r[2]];
    }

    private function webSubscribeDo(string $email, string $firstName, ?int $groupId, string $source, string $consentText): array
    {
        $email = self::normalizeEmail($email);
        if (!self::isValidEmail($email)) {
            return ['invalid', null, self::invalidReason($email)];
        }
        $now = date('Y-m-d H:i:s');
        $firstName = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($firstName))), 0, 100);
        $c = $this->findByEmail($email);
        if (!$c) {
            $id = $this->insertNew(['email' => $email, 'first_name' => $firstName !== '' ? $firstName : null,
                'source' => mb_substr($source, 0, 100), 'status' => 'subscribed', 'consent_source' => mb_substr($consentText, 0, 100),
                'created_by' => null, 'insert_on' => $now, 'update_on' => $now] + self::statusDates('subscribed', $now));
            if ($id) {
                $this->addHistory($id, 'created', null, 'subscribed', 'Subscribed on the website form', $source, null);
                $this->addToList($id, $groupId, $now);
                return ['subscribed', $id, 'New contact, Subscribed'];
            }
            $c = $this->findByEmail($email); // added at the same moment by an upload / sync
            if (!$c) {
                throw new \RuntimeException('Could not save contact ' . $email);
            }
        }
        $id = (int) $c['id'];
        if (in_array($c['status'], ['hard_bounced', 'complained'], true)) {
            return ['blocked', $id, 'Kept as ' . self::STATUSES[$c['status']] . ' — never mailed again'];
        }
        if ($c['status'] === 'unsubscribed') {
            return ['was_unsubscribed', $id, 'Unsubscribed earlier — kept Unsubscribed'];
        }
        if ($c['status'] === 'subscribed') {
            $this->addToList($id, $groupId, $now);
            return ['already', $id, 'Already Subscribed'];
        }
        $upd = ['status' => 'subscribed', 'consent_source' => mb_substr($consentText, 0, 100), 'update_on' => $now] + self::statusDates('subscribed', $now);
        if ($firstName !== '' && trim((string) $c['first_name']) === '') {
            $upd['first_name'] = $firstName;
        }
        // never over a block that arrived a moment ago
        $this->db->table($this->table)->where('id', $id)->whereNotIn('status', array_keys(self::BLOCK_RANK))->update($upd);
        if ($this->db->affectedRows() < 1) {
            return ['was_unsubscribed', $id, 'Blocked a moment ago — not changed'];
        }
        $this->addHistory($id, 'status', $c['status'], 'subscribed', 'Subscribed on the website form', $source, null);
        $this->addToList($id, $groupId, $now);
        return ['subscribed', $id, self::STATUSES[$c['status']] . ' → Subscribed', $c['status']];
    }

    /**
     * Website unsubscribe form (and its old records): Unsubscribed at once, emails still queued are dropped.
     * An address we never had is saved as an Unsubscribed contact, so a later upload / sync can never mail it.
     * Returns [result, contact_id, detail]: unsubscribed | added_unsubscribed | already | invalid.
     */
    public function webUnsubscribe(string $email, string $reason, string $source, bool $notify = true, ?string $when = null): array
    {
        $email = self::normalizeEmail($email);
        if (!self::isValidEmail($email)) {
            return ['invalid', null, self::invalidReason($email)];
        }
        $reason = mb_substr('Website unsubscribe form' . (trim($reason) !== '' ? ': ' . trim($reason) : ''), 0, 255);
        $c = $this->findByEmail($email);
        if (!$c) {
            $now = date('Y-m-d H:i:s');
            $id = $this->insertNew(['email' => $email, 'source' => mb_substr($source, 0, 100), 'status' => 'unsubscribed',
                'created_by' => null, 'insert_on' => $now, 'update_on' => $now] + self::statusDates('unsubscribed', $now, $reason));
            if ($id) {
                $this->addHistory($id, 'suppressed', null, 'unsubscribed', $reason, $source, null);
                (new Nl_consent_model())->log('unsubscribe', $id, $email, null, 'website_form', $reason, null, $notify, $notify ? null : $when);
                return ['added_unsubscribed', $id, 'Not a contact before — saved as Unsubscribed so it is never mailed'];
            }
            $c = $this->findByEmail($email);
            if (!$c) {
                throw new \RuntimeException('Could not save contact ' . $email);
            }
        }
        $old = $c['status'];
        $done = $this->unsubscribe((int) $c['id'], $reason, null, 'website_form', $notify, $when); // website form = General
        return $done === 'unsubscribed'
            ? ['unsubscribed', (int) $c['id'], self::STATUSES[$old] . ' → Unsubscribed']
            : ['already', (int) $c['id'], 'Already ' . (self::STATUSES[$old] ?? $old)];
    }

    /** Inserts a contact; 0 when the email already exists (someone added it a moment ago). */
    private function insertNew(array $row): int
    {
        try {
            $ok = $this->db->table($this->table)->insert($row);
        } catch (\Throwable $e) {
            return 0; // duplicate email (unique key)
        }
        return $ok ? (int) $this->db->insertID() : 0;
    }

    private function addToList(int $contactId, ?int $groupId, string $now): void
    {
        if ($groupId) {
            $this->db->query('INSERT IGNORE INTO tbl_nl_contact_group (contact_id, group_id, insert_on) VALUES (?, ?, ?)', [$contactId, $groupId, $now]);
        }
    }

    public static function isBlocked(?string $status): bool
    {
        return isset(self::BLOCK_RANK[(string) $status]);
    }

    public function getStatusCounts(): array
    {
        $counts = array_fill_keys(array_keys(self::STATUSES), 0);
        $rows = $this->db->table($this->table)->select('status, COUNT(*) AS c')->groupBy('status')->get()->getResultArray();
        foreach ($rows as $r) {
            if (isset($counts[$r['status']])) {
                $counts[$r['status']] = (int) $r['c'];
            }
        }
        $counts['total'] = array_sum($counts);
        return $counts;
    }

    // Contacts added in the last $days days (by insert_on).
    public function countNewSince(int $days): int
    {
        return (int) $this->db->table($this->table)
            ->where('insert_on >=', date('Y-m-d H:i:s', strtotime('-' . $days . ' days')))
            ->countAllResults();
    }

    public function getSources(): array
    {
        $rows = $this->db->table($this->table)->select('source')->where('source IS NOT NULL')->where('source !=', '')
            ->groupBy('source')->orderBy('source', 'asc')->get()->getResultArray();
        return array_column($rows, 'source');
    }

    // $filters: q (email/name/phone), status, group_id, source, sources (list), from / to (Y-m-d, date added), blocked_only
    private function listQuery(array $filters)
    {
        $b = $this->db->table($this->table . ' c');
        if (!empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $b->groupStart()->like('c.email', $q)->orLike('c.first_name', $q)->orLike('c.last_name', $q)->orLike('c.phone', $q)->groupEnd();
        }
        if (!empty($filters['status']) && isset(self::STATUSES[$filters['status']])) {
            $b->where('c.status', $filters['status']);
        }
        if (!empty($filters['blocked_only'])) {
            $b->whereIn('c.status', array_keys(self::BLOCK_RANK));
        }
        if (!empty($filters['source'])) {
            $b->where('c.source', $filters['source']);
        }
        if (!empty($filters['sources'])) {
            $b->whereIn('c.source', (array) $filters['sources']);
        }
        if (!empty($filters['from'])) {
            $b->where('c.insert_on >=', $filters['from'] . ' 00:00:00');
        }
        if (!empty($filters['to'])) {
            $b->where('c.insert_on <=', $filters['to'] . ' 23:59:59');
        }
        if (!empty($filters['group_id'])) {
            $b->where('c.id IN (SELECT contact_id FROM tbl_nl_contact_group WHERE group_id = ' . (int) $filters['group_id'] . ')', null, false);
        }
        return $b;
    }

    public function getListTotal(array $filters): int
    {
        return $this->listQuery($filters)->countAllResults();
    }

    public function getList(array $filters, int $page, int $perPage): array
    {
        $rows = $this->listQuery($filters)->select('c.*')->orderBy('c.id', 'desc')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        return $this->attachGroupNames($rows);
    }

    // For CSV export: every matching row, in chunks so 30k+ rows don't load at once.
    public function eachForExport(array $filters, callable $fn, int $chunk = 2000): void
    {
        $lastId = PHP_INT_MAX;
        while (true) {
            $rows = $this->listQuery($filters)->select('c.*')->where('c.id <', $lastId)
                ->orderBy('c.id', 'desc')->limit($chunk)->get()->getResultArray();
            if (empty($rows)) {
                break;
            }
            foreach ($this->attachGroupNames($rows) as $row) {
                $fn($row);
            }
            $lastId = (int) end($rows)['id'];
            if (count($rows) < $chunk) {
                break;
            }
        }
    }

    private function attachGroupNames(array $rows): array
    {
        if (empty($rows)) {
            return $rows;
        }
        $ids = array_column($rows, 'id');
        $links = $this->db->table('tbl_nl_contact_group cg')->select('cg.contact_id, g.name')
            ->join('tbl_nl_group g', 'g.id = cg.group_id')->whereIn('cg.contact_id', $ids)
            ->orderBy('g.name', 'asc')->get()->getResultArray();
        $byContact = [];
        foreach ($links as $l) {
            $byContact[(int) $l['contact_id']][] = $l['name'];
        }
        foreach ($rows as &$r) {
            $r['group_names'] = $byContact[(int) $r['id']] ?? [];
        }
        return $rows;
    }

    public function findByEmail(string $email): ?array
    {
        $row = $this->db->table($this->table)->where('email', self::normalizeEmail($email))->get()->getRowArray();
        return $row ?: null;
    }

    public function getGroupIds(int $contactId): array
    {
        $rows = $this->db->table('tbl_nl_contact_group')->select('group_id')->where('contact_id', $contactId)->get()->getResultArray();
        return array_map('intval', array_column($rows, 'group_id'));
    }

    public function setGroups(int $contactId, array $groupIds): void
    {
        $groupIds = array_values(array_unique(array_filter(array_map('intval', $groupIds))));
        $this->db->table('tbl_nl_contact_group')->where('contact_id', $contactId)->delete();
        if (!empty($groupIds)) {
            $now = date('Y-m-d H:i:s');
            $this->db->table('tbl_nl_contact_group')->insertBatch(array_map(static fn ($g) => [
                'contact_id' => $contactId, 'group_id' => $g, 'insert_on' => $now,
            ], $groupIds));
        }
    }

    public function getHistory(int $contactId): array
    {
        return $this->db->table('tbl_nl_contact_history')->where('contact_id', $contactId)
            ->orderBy('id', 'desc')->limit(200)->get()->getResultArray();
    }

    public function addHistory(int $contactId, string $event, ?string $old, ?string $new, ?string $detail, ?string $source, ?int $by): void
    {
        $this->db->table('tbl_nl_contact_history')->insert([
            'contact_id' => $contactId, 'event' => $event, 'old_status' => $old, 'new_status' => $new,
            'detail' => $detail, 'source' => $source, 'created_by' => $by, 'insert_on' => date('Y-m-d H:i:s'),
        ]);
    }

    // Event-date columns that go with a status, so a status change records when it happened.
    private static function statusDates(string $status, string $now, ?string $reason = null): array
    {
        switch ($status) {
            case 'subscribed':   return ['consent_status' => 'given', 'consent_at' => $now];
            case 'unsubscribed': return ['consent_status' => 'withdrawn', 'unsubscribed_at' => $now, 'unsubscribe_reason' => $reason];
            case 'hard_bounced': return ['hard_bounce_at' => $now, 'hard_bounce_reason' => $reason, 'blocked_at' => $now, 'block_reason' => 'Hard bounce' . ($reason ? ': ' . $reason : '')];
            case 'complained':   return ['complaint_at' => $now, 'blocked_at' => $now, 'block_reason' => 'Spam complaint' . ($reason ? ': ' . $reason : '')];
        }
        return [];
    }

    /**
     * Manual add/edit from the contact form. Returns [ok(bool), message|id].
     * A hard-bounced or complained contact cannot be reactivated from the form.
     */
    public function saveManual(?int $id, array $in, array $groupIds, ?int $by): array
    {
        $email = self::normalizeEmail($in['email'] ?? '');
        if (!self::isValidEmail($email)) {
            return [false, 'Please enter a valid email address.'];
        }
        $status = (string) ($in['status'] ?? 'not_subscribed');
        if (!isset(self::STATUSES[$status]) || in_array($status, ['hard_bounced', 'complained'], true)) {
            $status = 'not_subscribed';
        }
        $now = date('Y-m-d H:i:s');
        $data = ['email' => $email, 'source' => trim((string) ($in['source'] ?? '')) ?: 'manual'];
        foreach (self::DETAIL_FIELDS as $f) {
            $data[$f] = trim((string) ($in[$f] ?? '')) ?: null;
        }

        $dupe = $this->findByEmail($email);
        if ($dupe && (int) $dupe['id'] !== (int) $id) {
            return [false, 'This email already exists (contact #' . $dupe['id'] . ').'];
        }

        $this->db->transStart();
        if ($id) {
            $old = $this->db->table($this->table)->where('id', $id)->get()->getRowArray();
            if (!$old) {
                $this->db->transComplete();
                return [false, 'Contact not found.'];
            }
            if (in_array($old['status'], ['hard_bounced', 'complained'], true)) {
                $status = $old['status']; // locked: never reactivated by hand
            }
            if ($old['status'] === 'unsubscribed' && $status === 'subscribed') {
                $this->db->transComplete();
                return [false, 'This person unsubscribed. They can only be subscribed again by confirming a fresh signup themselves.'];
            }
            if (trim((string) ($in['source'] ?? '')) === '') {
                unset($data['source']); // keep the original source when the box is left empty
            }
            $data['update_on'] = $now;
            if ($status !== $old['status']) {
                $data['status'] = $status;
                $data += self::statusDates($status, $now, 'Changed by staff');
                if ($status === 'subscribed') {
                    $data['consent_source'] = 'manual';
                }
            }
            $this->db->table($this->table)->where('id', $id)->update($data);
            if ($status !== $old['status']) {
                $this->addHistory($id, 'status', $old['status'], $status, 'Changed by staff', 'manual', $by);
            } else {
                $this->addHistory($id, 'updated', null, null, 'Details edited by staff', 'manual', $by);
            }
        } else {
            $data += ['status' => $status, 'created_by' => $by, 'insert_on' => $now, 'update_on' => $now];
            $data += self::statusDates($status, $now, 'Added by staff');
            if ($status === 'subscribed') {
                $data['consent_source'] = 'manual';
            }
            $this->db->table($this->table)->insert($data);
            $id = (int) $this->db->insertID();
            $this->addHistory($id, 'created', null, $status, 'Added by staff', $data['source'], $by);
        }
        $this->setGroups($id, $groupIds);
        $this->db->transComplete();

        return $this->db->transStatus() ? [true, $id] : [false, 'Could not save the contact.'];
    }

    /**
     * Import a batch of parsed rows (contacts or suppression). Applies the duplicate rules:
     * new email → add once; existing → fill/update non-blank supplied details; blank never
     * overwrites; blocked statuses are preserved; invalid emails are skipped and reported.
     *
     * $opt: type (contacts|suppression), new_status, group_id, source, import_id, by
     * Returns counts + issues [row_no, email, issue, detail, raw].
     */
    public function importRows(array $rows, array $opt): array
    {
        $type      = $opt['type'] === 'suppression' ? 'suppression' : 'contacts';
        $newStatus = (string) $opt['new_status'];
        $groupId   = (int) ($opt['group_id'] ?? 0);
        $source    = (string) ($opt['source'] ?? 'import');
        $by        = $opt['by'] ?? null;
        $now       = date('Y-m-d H:i:s');

        $res = ['processed' => 0, 'added' => 0, 'updated' => 0, 'duplicates' => 0, 'invalid' => 0, 'blocked' => 0,
                'list_added' => 0, 'already_in_list' => 0, 'issues' => []];
        $toList = $groupId && $type === 'contacts';

        // 1) Validate + de-duplicate inside the file itself.
        $clean = [];
        foreach ($rows as $r) {
            $res['processed']++;
            $email = self::normalizeEmail($r['email'] ?? '');
            if (!self::isValidEmail($email)) {
                $res['invalid']++;
                $res['issues'][] = [$r['_row'], $r['email'] ?? '', 'invalid', self::invalidReason($email), $r['_raw']];
                continue;
            }
            if (isset($clean[$email])) {
                $res['duplicates']++;
                $res['issues'][] = [$r['_row'], $email, 'duplicate', 'Repeated in this file (row ' . $clean[$email]['_row'] . ')', $r['_raw']];
                continue;
            }
            $r['email'] = $email;
            // Fit the column sizes, so a long CRM / file value never fails the insert in strict SQL mode.
            foreach (self::FIELD_LEN as $f => $len) {
                if (isset($r[$f]) && is_string($r[$f])) {
                    $r[$f] = mb_substr(trim($r[$f]), 0, $len);
                }
            }
            $clean[$email] = $r;
        }

        // 2) Process in chunks against existing contacts.
        foreach (array_chunk($clean, 500, true) as $chunk) {
            $existing = [];
            foreach ($this->db->table($this->table)->whereIn('email', array_keys($chunk))->get()->getResultArray() as $e) {
                $existing[$e['email']] = $e;
            }

            $inserts = [];
            $history = [];
            $this->db->transStart();
            foreach ($chunk as $email => $r) {
                $old = $existing[$email] ?? null;

                if ($old === null) {
                    $row = ['email' => $email, 'source' => trim((string) ($r['source'] ?? '')) ?: $source,
                            'status' => $newStatus, 'created_by' => $by, 'insert_on' => $now, 'update_on' => $now];
                    foreach (self::DETAIL_FIELDS as $f) {
                        $row[$f] = trim((string) ($r[$f] ?? '')) ?: null;
                    }
                    if (!empty($r['prospect_id'])) {
                        $row['prospect_id'] = (int) $r['prospect_id'];
                    }
                    $row += self::statusDates($newStatus, $now, $type === 'suppression' ? 'Imported from Brevo' : null);
                    if ($newStatus === 'subscribed') {
                        $row['consent_source'] = $row['source'];
                    }
                    $row += ['prospect_id' => null]; // insertBatch needs the same columns on every row
                    $inserts[] = $row;
                    $res['added']++;
                    continue;
                }

                $upd = [];
                // A blocked contact (unsubscribed / hard bounced / complained) is frozen: no
                // upload, sync or suppression import changes its name, phone, country, city or CRM link.
                if (!self::isBlocked($old['status'])) {
                    foreach (self::DETAIL_FIELDS as $f) {
                        $v = trim((string) ($r[$f] ?? ''));
                        if ($v !== '' && $v !== (string) $old[$f]) {
                            $upd[$f] = $v;
                        }
                    }
                    if (!empty($r['prospect_id']) && empty($old['prospect_id'])) {
                        $upd['prospect_id'] = (int) $r['prospect_id']; // CRM link: filled once, never replaced
                    }
                }
                $statusChange = null;
                $blockedRow   = false;
                if ($type === 'suppression') {
                    // A suppression only ever strengthens a block.
                    $oldRank = self::BLOCK_RANK[$old['status']] ?? 0;
                    if (self::BLOCK_RANK[$newStatus] > $oldRank) {
                        $statusChange = $newStatus;
                    }
                } elseif (self::isBlocked($old['status'])) {
                    $blockedRow = true; // counted once, as blocked — nothing about it is changed
                    $res['blocked']++;
                    $res['issues'][] = [$r['_row'], $email, 'blocked', 'Kept as ' . self::STATUSES[$old['status']] . ($toList ? ' — not added to the list, details not changed' : ' — details not changed'), $r['_raw']];
                } elseif ($newStatus === 'subscribed' && $old['status'] !== 'subscribed') {
                    $statusChange = 'subscribed';
                }

                if ($statusChange) {
                    $upd['status'] = $statusChange;
                    $upd += self::statusDates($statusChange, $now, $type === 'suppression' ? 'Imported from Brevo' : null);
                    if ($statusChange === 'subscribed') {
                        $upd['consent_source'] = $source;
                    }
                }

                if (empty($upd)) {
                    // List import: an existing contact is fine — it is judged by list membership below.
                    if (!$blockedRow && !$toList) {
                        $res['duplicates']++;
                        $res['issues'][] = [$r['_row'], $email, 'duplicate', 'Already exists, nothing to update', $r['_raw']];
                    }
                    continue;
                }

                $upd['update_on'] = $now;
                $q = $this->db->table($this->table)->where('id', $old['id']);
                if ($type !== 'suppression') {
                    // An unsubscribe / bounce that landed after the read above always wins.
                    $q->whereNotIn('status', array_keys(self::BLOCK_RANK));
                }
                $q->update($upd);
                if (!$blockedRow) {
                    $res['updated']++;
                }
                $history[] = ['contact_id' => (int) $old['id'], 'event' => $statusChange ? ($type === 'suppression' ? 'suppressed' : 'status') : 'imported',
                              'old_status' => $statusChange ? $old['status'] : null, 'new_status' => $statusChange,
                              'detail' => 'Import #' . $opt['import_id'] . ' updated ' . implode(', ', array_diff(array_keys($upd), ['update_on'])),
                              'source' => $source, 'created_by' => $by, 'insert_on' => $now];
            }

            if (!empty($inserts)) {
                $this->db->table($this->table)->insertBatch($inserts);
                $ids = $this->db->table($this->table)->select('id, email, status')->whereIn('email', array_column($inserts, 'email'))->get()->getResultArray();
                foreach ($ids as $i) {
                    $history[] = ['contact_id' => (int) $i['id'], 'event' => $type === 'suppression' ? 'suppressed' : 'created',
                                  'old_status' => null, 'new_status' => $i['status'], 'detail' => 'Added by import #' . $opt['import_id'],
                                  'source' => $source, 'created_by' => $by, 'insert_on' => $now];
                }
            }
            if (!empty($history)) {
                $this->db->table('tbl_nl_contact_history')->insertBatch($history);
            }

            // List membership for every valid contact row in this chunk (new + existing).
            // One email can be in many lists, but never twice in one list: rows already in the
            // list are skipped and reported, and INSERT IGNORE + the (contact_id, group_id)
            // primary key stop a duplicate even if two uploads run at the same moment.
            if ($toList) {
                $all = $this->db->table($this->table)->select('id, email, status')->whereIn('email', array_keys($chunk))->get()->getResultArray();
                $have = $this->db->table('tbl_nl_contact_group')->select('contact_id')->where('group_id', $groupId)
                    ->whereIn('contact_id', array_column($all, 'id'))->get()->getResultArray();
                $haveIds = array_flip(array_column($have, 'contact_id'));
                $values = [];
                foreach ($all as $a) {
                    // Blocked (unsubscribed / bounced / complained) emails are counted ONLY as
                    // "blocked" above and are not put into the list, so every row lands in exactly
                    // one bucket: added + already in list + repeated + invalid + blocked = total.
                    if (self::isBlocked($a['status'])) {
                        continue;
                    }
                    if (isset($haveIds[$a['id']])) {
                        $res['already_in_list']++;
                        $res['duplicates']++;
                        $r = $chunk[$a['email']] ?? ['_row' => 0, '_raw' => []];
                        $res['issues'][] = [$r['_row'], $a['email'], 'duplicate', 'Already in this list', $r['_raw']];
                        continue;
                    }
                    $values[] = '(' . (int) $a['id'] . ',' . $groupId . ',' . $this->db->escape($now) . ')';
                }
                if (!empty($values)) {
                    $this->db->query('INSERT IGNORE INTO tbl_nl_contact_group (contact_id, group_id, insert_on) VALUES ' . implode(',', $values));
                    $res['list_added'] += (int) $this->db->affectedRows();
                }
            }
            $this->db->transComplete();
        }

        return $res;
    }
}
