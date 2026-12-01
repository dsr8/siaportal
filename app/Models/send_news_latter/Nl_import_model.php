<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

// Import runs (one row per uploaded file) and their skipped/error rows.
class Nl_import_model extends Model
{
    protected $table      = 'tbl_nl_import';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    public function start(array $data): int
    {
        $data['insert_on'] = date('Y-m-d H:i:s');
        $this->db->table($this->table)->insert($data);
        return (int) $this->db->insertID();
    }

    public function finish(int $id, array $counts, array $issues): void
    {
        $this->db->table($this->table)->where('id', $id)->update([
            'processed'  => $counts['processed'],
            'added'      => $counts['added'],
            'updated'    => $counts['updated'],
            'duplicates' => $counts['duplicates'],
            'invalid'    => $counts['invalid'],
            'blocked'    => $counts['blocked'],
            'total_rows' => $counts['processed'],
            'list_added'      => (int) ($counts['list_added'] ?? 0),
            'already_in_list' => (int) ($counts['already_in_list'] ?? 0),
            'finished_on' => date('Y-m-d H:i:s'),
        ]);
        $this->saveIssues($id, $issues);
    }

    // ── Staged (fast) import: copy rows unchecked, then process in chunks ──

    public const STAGE_TABLE = 'tbl_nl_import_stage';

    // Rows from Nl_list_file_reader → holding table. Called with ~1000 rows at a time.
    public function stageRows(int $importId, array $rows): void
    {
        if (empty($rows)) {
            return;
        }
        $this->db->table(self::STAGE_TABLE)->insertBatch(array_map(static fn ($r) => [
            'import_id'  => $importId,
            'row_no'     => (int) $r['_row'],
            'sheet'      => isset($r['_sheet']) ? mb_substr((string) $r['_sheet'], 0, 100) : null,
            'email'      => (string) $r['email'],
            'first_name' => $r['first_name'] !== '' ? $r['first_name'] : null,
            'last_name'  => $r['last_name'] !== '' ? $r['last_name'] : null,
            'phone'      => $r['phone'] !== '' ? $r['phone'] : null,
            'country'    => $r['country'] !== '' ? $r['country'] : null,
            'city'       => $r['city'] !== '' ? $r['city'] : null,
            'source'     => $r['source'] !== '' ? $r['source'] : null,
            'raw_data'   => self::rawJson($r['_raw']),
        ], $rows));
    }

    public function setStaged(int $importId, int $totalRows): void
    {
        $this->db->table($this->table)->where('id', $importId)->update(['run_status' => 'staged', 'total_rows' => $totalRows]);
    }

    /**
     * Mark every repeat of an email inside the same file with the row (and sheet) it first
     * appeared on. One SQL pass over the whole file, so repeats are caught across chunks and sheets.
     */
    public function markFileDuplicates(int $importId): void
    {
        $this->db->query(
            'UPDATE ' . self::STAGE_TABLE . ' s
             JOIN (SELECT email, MIN(id) AS keep_id
                   FROM ' . self::STAGE_TABLE . ' WHERE import_id = ? AND email <> \'\'
                   GROUP BY email HAVING COUNT(*) > 1) d ON d.email = s.email
             JOIN ' . self::STAGE_TABLE . ' k ON k.id = d.keep_id
             SET s.dup_of_row = k.row_no, s.dup_of_sheet = k.sheet
             WHERE s.import_id = ? AND s.id <> d.keep_id',
            [$importId, $importId]
        );
        $this->db->table($this->table)->where('id', $importId)->update(['run_status' => 'processing']);
    }

    public function getStageChunk(int $importId, int $afterId, int $limit): array
    {
        return $this->db->table(self::STAGE_TABLE)->where('import_id', $importId)->where('id >', $afterId)
            ->orderBy('id', 'asc')->limit($limit)->get()->getResultArray();
    }

    // Adds one chunk's counts to the running totals and stores its issues.
    public function addChunk(int $id, array $c, int $lastStageId): void
    {
        $this->db->query(
            'UPDATE ' . $this->table . ' SET processed = processed + ?, added = added + ?, updated = updated + ?,
                duplicates = duplicates + ?, invalid = invalid + ?, blocked = blocked + ?,
                list_added = list_added + ?, already_in_list = already_in_list + ?, last_stage_id = ?
             WHERE id = ?',
            [(int) $c['processed'], (int) $c['added'], (int) $c['updated'], (int) $c['duplicates'], (int) $c['invalid'],
             (int) $c['blocked'], (int) ($c['list_added'] ?? 0), (int) ($c['already_in_list'] ?? 0), $lastStageId, $id]
        );
        $this->saveIssues($id, $c['issues'] ?? []);
    }

    // Import finished: drop its holding rows.
    public function complete(int $id): void
    {
        $this->db->table($this->table)->where('id', $id)->update(['run_status' => 'done', 'finished_on' => date('Y-m-d H:i:s')]);
        $this->db->table(self::STAGE_TABLE)->where('import_id', $id)->delete();
    }

    // Holding rows of imports nobody finished for 3 days are removed (the import row stays).
    public function cleanupAbandoned(): void
    {
        $old = $this->db->table($this->table)->select('id')->whereIn('run_status', ['staging', 'staged', 'processing'])
            ->where('insert_on <', date('Y-m-d H:i:s', strtotime('-3 days')))->get()->getResultArray();
        foreach (array_column($old, 'id') as $id) {
            $this->db->table(self::STAGE_TABLE)->where('import_id', (int) $id)->delete();
            $this->db->table($this->table)->where('id', (int) $id)->update(['run_status' => 'abandoned']);
        }
    }

    // Upload that produced no rows / could not be read.
    public function deleteImport(int $id): void
    {
        $this->db->table(self::STAGE_TABLE)->where('import_id', $id)->delete();
        $this->db->table('tbl_nl_import_issue')->where('import_id', $id)->delete();
        $this->db->table($this->table)->where('id', $id)->delete();
    }

    // Same lock name as the CRM contact sync (Nl_sync_model): only ONE job writes contacts at a
    // time, so two uploads (or an upload and the sync) can never insert the same new email together.
    public const WRITE_LOCK = 'nl_contact_sync';

    public function lock(): bool
    {
        return (int) $this->db->query('SELECT GET_LOCK(?, 0) AS l', [self::WRITE_LOCK])->getRow()->l === 1;
    }

    public function unlock(): void
    {
        $this->db->query('SELECT RELEASE_LOCK(?)', [self::WRITE_LOCK]);
    }

    // One process() call = one transaction: the chunk's contacts, list links, counters and
    // cursor are saved together or not at all, so a retry after an error never double-counts.
    public function begin(): void
    {
        $this->db->transStart();
    }

    public function commit(): void
    {
        $this->db->transComplete();
        if ($this->db->transStatus() === false) {
            throw new \RuntimeException('The database did not save this chunk.');
        }
    }

    public function rollbackAll(): void
    {
        for ($i = 0; $i < 10 && $this->db->transRollback(); $i++) {
            // nested transStart() levels unwind one by one; the last one really rolls back
        }
        if (method_exists($this->db, 'resetTransStatus')) {
            $this->db->resetTransStatus(); // CI 4.3+: let a later transaction in this request start clean
        }
    }

    private function saveIssues(int $id, array $issues): void
    {
        foreach (array_chunk($issues, 500) as $chunk) {
            $this->db->table('tbl_nl_import_issue')->insertBatch(array_map(static fn ($i) => [
                'import_id' => $id,
                'row_no'    => (int) $i[0],
                'email'     => mb_substr((string) $i[1], 0, 255),
                'issue'     => $i[2],
                'detail'    => mb_substr((string) $i[3], 0, 255),
                'raw_data'  => self::rawJson($i[4]),
            ], $chunk));
        }
    }

    // Original row as JSON, kept under the TEXT column limit (64 KB) so one huge row never breaks an upload.
    private static function rawJson($raw): string
    {
        $j = (string) json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (strlen($j) > 60000) {
            $j = (string) json_encode(['note' => 'Row too long, shortened', 'start' => mb_strcut($j, 0, 2000, 'UTF-8')], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        return $j;
    }

    public function getOne(int $id): ?array
    {
        $row = $this->db->table($this->table . ' i')->select('i.*, g.name AS group_name')
            ->join('tbl_nl_group g', 'g.id = i.group_id', 'left')->where('i.id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    // One upload with its list name and the name of the person who uploaded it (for the report email).
    public function getWithUploader(int $id): ?array
    {
        $row = $this->db->table($this->table . ' i')
            ->select("i.*, g.name AS group_name, TRIM(CONCAT(IFNULL(a.firstname, ''), ' ', IFNULL(a.lastname, ''))) AS created_by_name, a.email AS created_by_email", false)
            ->join('tbl_nl_group g', 'g.id = i.group_id', 'left')
            ->join('tbl_reg a', 'a.id = i.created_by', 'left')
            ->where('i.id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    public function getRecent(int $limit = 20): array
    {
        return $this->db->table($this->table . ' i')->select('i.*, g.name AS group_name')
            ->join('tbl_nl_group g', 'g.id = i.group_id', 'left')
            ->orderBy('i.id', 'desc')->limit($limit)->get()->getResultArray();
    }

    // Upload history (every upload, newest first). $groupId: 0 = all, -1 = uploads without a list (CRM sync / suppression).
    private function historyQuery(int $groupId)
    {
        $b = $this->db->table($this->table . ' i');
        if ($groupId > 0) {
            $b->where('i.group_id', $groupId);
        } elseif ($groupId === -1) {
            $b->groupStart()->where('i.group_id', null)->orWhere('i.group_id', 0)->groupEnd();
        }
        return $b;
    }

    public function getHistory(int $groupId, int $page, int $perPage): array
    {
        return $this->historyQuery($groupId)
            ->select("i.*, g.name AS group_name, TRIM(CONCAT(IFNULL(a.firstname, ''), ' ', IFNULL(a.lastname, ''))) AS created_by_name", false)
            ->join('tbl_nl_group g', 'g.id = i.group_id', 'left')
            ->join('tbl_reg a', 'a.id = i.created_by', 'left') // login users (User_model)
            ->orderBy('i.id', 'desc')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
    }

    public function countHistory(int $groupId): int
    {
        return (int) $this->historyQuery($groupId)->countAllResults();
    }

    // Skipped-row kinds shown as tabs on the result page: key => [label, issue, detail LIKE].
    // "duplicate" rows are split by their detail text into the two duplicate kinds.
    public const ISSUE_TYPES = [
        'in_list' => ['Already in list',    'duplicate', 'Already in this list%'],
        'repeat'  => ['Repeated in file',   'duplicate', 'Repeated in this file%'],
        'exists'  => ['Already a contact',  'duplicate', 'Already exists%'],
        'invalid' => ['Invalid',            'invalid',   null],
        'blocked' => ['Blocked',            'blocked',   null],
    ];

    private function issueQuery(int $importId, ?string $type)
    {
        $b = $this->db->table('tbl_nl_import_issue')->where('import_id', $importId);
        if ($type !== null && isset(self::ISSUE_TYPES[$type])) {
            [, $issue, $like] = self::ISSUE_TYPES[$type];
            $b->where('issue', $issue);
            if ($like !== null) {
                $b->like('detail', rtrim($like, '%'), 'after');
            }
        }
        return $b;
    }

    // [type => count] for one import, only types that occur (one query).
    public function getIssueCounts(int $importId): array
    {
        $rows = $this->db->query(
            "SELECT CASE
                WHEN issue = 'duplicate' AND detail LIKE 'Already in this list%' THEN 'in_list'
                WHEN issue = 'duplicate' AND detail LIKE 'Repeated in this file%' THEN 'repeat'
                WHEN issue = 'duplicate' AND detail LIKE 'Already exists%' THEN 'exists'
                ELSE issue END AS t, COUNT(*) AS n
             FROM tbl_nl_import_issue WHERE import_id = ? GROUP BY t",
            [$importId]
        )->getResultArray();
        $byType = array_column($rows, 'n', 't');
        $out = [];
        foreach (array_keys(self::ISSUE_TYPES) as $t) { // keep tab order
            if (!empty($byType[$t])) {
                $out[$t] = (int) $byType[$t];
            }
        }
        return $out;
    }

    public function getIssuePage(int $importId, ?string $type, int $page, int $perPage): array
    {
        return $this->issueQuery($importId, $type)->orderBy('id', 'asc')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
    }

    public function countIssues(int $importId, ?string $type): int
    {
        return $this->issueQuery($importId, $type)->countAllResults();
    }

    public function getIssues(int $importId, ?string $type = null): array
    {
        return $this->issueQuery($importId, $type)->orderBy('id', 'asc')->get()->getResultArray();
    }

    // ── Duplicate tries for one list, across all its uploads ──

    private function listDupQuery(int $groupId, string $q = '')
    {
        $b = $this->db->table('tbl_nl_import_issue ii')
            ->join($this->table . ' i', 'i.id = ii.import_id')
            ->where('i.group_id', $groupId)->where('ii.issue', 'duplicate')
            ->groupStart()->like('ii.detail', 'Already in this list', 'after')->orLike('ii.detail', 'Repeated in this file', 'after')->groupEnd();
        if ($q !== '') {
            $b->like('ii.email', $q);
        }
        return $b;
    }

    /**
     * One row per email: how many times it was tried again (already in list / repeated in a file),
     * first + last try and the uploads involved. Newest tries first.
     */
    public function getListDuplicates(int $groupId, string $q, int $page, int $perPage): array
    {
        return $this->listDupQuery($groupId, $q)
            ->select("ii.email, COUNT(*) AS tries,
                      SUM(CASE WHEN ii.detail LIKE 'Already in this list%' THEN 1 ELSE 0 END) AS in_list,
                      SUM(CASE WHEN ii.detail LIKE 'Repeated in this file%' THEN 1 ELSE 0 END) AS in_file,
                      MIN(i.insert_on) AS first_try, MAX(i.insert_on) AS last_try,
                      GROUP_CONCAT(DISTINCT ii.import_id ORDER BY ii.import_id DESC) AS import_ids", false)
            ->groupBy('ii.email')->orderBy('last_try', 'desc')->orderBy('ii.email', 'asc')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
    }

    // [distinct emails, total tries]
    public function countListDuplicates(int $groupId, string $q = ''): array
    {
        $row = $this->listDupQuery($groupId, $q)->select('COUNT(DISTINCT ii.email) AS emails, COUNT(*) AS tries', false)
            ->get()->getRowArray();
        return [(int) ($row['emails'] ?? 0), (int) ($row['tries'] ?? 0)];
    }
}
