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

    public static function normalizeEmail(?string $email): string
    {
        return strtolower(trim((string) $email));
    }

    // Format check only — never a promise that the mailbox exists. "+" aliases stay valid.
    public static function isValidEmail(string $email): bool
    {
        return $email !== '' && strlen($email) <= 191 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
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

    // $filters: q (email/name/phone), status, group_id, source, blocked_only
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

        $res = ['processed' => 0, 'added' => 0, 'updated' => 0, 'duplicates' => 0, 'invalid' => 0, 'blocked' => 0, 'issues' => []];

        // 1) Validate + de-duplicate inside the file itself.
        $clean = [];
        foreach ($rows as $r) {
            $res['processed']++;
            $email = self::normalizeEmail($r['email'] ?? '');
            if (!self::isValidEmail($email)) {
                $res['invalid']++;
                $res['issues'][] = [$r['_row'], $r['email'] ?? '', 'invalid', 'Invalid email format', $r['_raw']];
                continue;
            }
            if (isset($clean[$email])) {
                $res['duplicates']++;
                $res['issues'][] = [$r['_row'], $email, 'duplicate', 'Repeated in this file (row ' . $clean[$email]['_row'] . ')', $r['_raw']];
                continue;
            }
            $r['email'] = $email;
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
                foreach (self::DETAIL_FIELDS as $f) {
                    $v = trim((string) ($r[$f] ?? ''));
                    if ($v !== '' && $v !== (string) $old[$f]) {
                        $upd[$f] = $v;
                    }
                }
                if (!empty($r['prospect_id']) && empty($old['prospect_id'])) {
                    $upd['prospect_id'] = (int) $r['prospect_id']; // CRM link: filled once, never replaced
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
                    $blockedRow = true; // counted once, as blocked — details may still be filled in below
                    $res['blocked']++;
                    $res['issues'][] = [$r['_row'], $email, 'blocked', 'Kept as ' . self::STATUSES[$old['status']], $r['_raw']];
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
                    if (!$blockedRow) {
                        $res['duplicates']++;
                        $res['issues'][] = [$r['_row'], $email, 'duplicate', 'Already exists, nothing to update', $r['_raw']];
                    }
                    continue;
                }

                $upd['update_on'] = $now;
                $this->db->table($this->table)->where('id', $old['id'])->update($upd);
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

            // Group membership for every valid contact row in this chunk (new + existing).
            if ($groupId && $type === 'contacts') {
                $all = $this->db->table($this->table)->select('id')->whereIn('email', array_keys($chunk))->get()->getResultArray();
                $have = $this->db->table('tbl_nl_contact_group')->select('contact_id')->where('group_id', $groupId)
                    ->whereIn('contact_id', array_column($all, 'id'))->get()->getResultArray();
                $haveIds = array_flip(array_column($have, 'contact_id'));
                $links = [];
                foreach ($all as $a) {
                    if (!isset($haveIds[$a['id']])) {
                        $links[] = ['contact_id' => (int) $a['id'], 'group_id' => $groupId, 'insert_on' => $now];
                    }
                }
                if (!empty($links)) {
                    $this->db->table('tbl_nl_contact_group')->insertBatch($links);
                }
            }
            $this->db->transComplete();
        }

        return $res;
    }
}
