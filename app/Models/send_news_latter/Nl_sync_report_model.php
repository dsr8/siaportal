<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

/**
 * Sync Report (Contacts → Sync Report): reads the log that Nl_sync_model::runAll writes —
 * tbl_nl_sync_run (one row per run: cron every minute / "Run sync now") and
 * tbl_nl_sync_row (one row per CRM email a run read).
 * "CRM record now" is checked live against the CRM table by record id, so an inquiry that was
 * deleted in the CRM after it was synced shows as "Deleted in CRM" (its email stays in the newsletter).
 */
class Nl_sync_report_model extends Model
{
    protected $table      = 'tbl_nl_sync_row';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    /** SQL (1/0): the CRM record of report row r no longer exists. Checked by id only, so a status change is not "deleted". */
    private function deletedExpr(): string
    {
        $byTable = [];
        foreach (Nl_sync_model::SOURCES as $key => $s) {
            $byTable[$s[2]][] = $this->db->escape($key);
        }
        $sql = 'CASE';
        foreach ($byTable as $table => $keys) {
            $sql .= ' WHEN r.source_key IN (' . implode(',', $keys) . ') THEN NOT EXISTS (SELECT 1 FROM ' . $table . ' x WHERE x.id = r.crm_id)';
        }
        return $sql . ' ELSE 0 END';
    }

    private function rowWhere(array $f): array
    {
        $w = ['1=1'];
        $b = [];
        if ($f['from'] !== '') {
            $w[] = 'r.insert_on >= ?';
            $b[] = $f['from'] . ' 00:00:00';
        }
        if ($f['to'] !== '') {
            $w[] = 'r.insert_on < ?';
            $b[] = date('Y-m-d', strtotime($f['to'] . ' +1 day')) . ' 00:00:00';
        }
        if ($f['source'] !== '') {
            $w[] = 'r.source_key = ?';
            $b[] = $f['source'];
        }
        if ($f['result'] !== '') {
            $w[] = 'r.result = ?';
            $b[] = $f['result'];
        }
        if ($f['run'] > 0) {
            $w[] = 'r.run_id = ?';
            $b[] = $f['run'];
        }
        if ($f['q'] !== '') {
            $w[] = "(r.email LIKE ? ESCAPE '!' OR r.name LIKE ? ESCAPE '!')"; // escapeLikeString() escapes with "!"
            $like = '%' . $this->db->escapeLikeString($f['q']) . '%';
            $b[] = $like;
            $b[] = $like;
        }
        if ($f['crm'] !== '') {
            $w[] = '(' . $this->deletedExpr() . ') = ' . ($f['crm'] === 'deleted' ? '1' : '0');
        }
        return [implode(' AND ', $w), $b];
    }

    public function countRows(array $f): int
    {
        [$where, $b] = $this->rowWhere($f);
        return (int) $this->db->query('SELECT COUNT(*) AS c FROM ' . Nl_sync_model::ROW_TABLE . " r WHERE {$where}", $b)->getRow()->c;
    }

    public function rows(array $f, int $page, int $perPage): array
    {
        [$where, $b] = $this->rowWhere($f);
        $b[] = ($page - 1) * $perPage;
        $b[] = $perPage;
        return $this->db->query('SELECT r.*, n.trigger_by, (' . $this->deletedExpr() . ') AS crm_deleted, c.status AS contact_status
            FROM ' . Nl_sync_model::ROW_TABLE . ' r
            JOIN ' . Nl_sync_model::RUN_TABLE . ' n ON n.id = r.run_id
            LEFT JOIN tbl_nl_contact c ON c.id = r.contact_id
            WHERE ' . $where . ' ORDER BY r.id DESC LIMIT ?, ?', $b)->getResultArray();
    }

    private function runWhere(array $f): array
    {
        $w = ['1=1'];
        $b = [];
        if ($f['from'] !== '') {
            $w[] = 'n.started_at >= ?';
            $b[] = $f['from'] . ' 00:00:00';
        }
        if ($f['to'] !== '') {
            $w[] = 'n.started_at < ?';
            $b[] = date('Y-m-d', strtotime($f['to'] . ' +1 day')) . ' 00:00:00';
        }
        if ($f['run'] > 0) {
            $w[] = 'n.id = ?';
            $b[] = $f['run'];
        } elseif (!$f['all']) {
            $w[] = "n.status NOT IN ('empty', 'busy')"; // the every-minute checks that found nothing are hidden by default
        }
        if ($f['source'] !== '') {
            $w[] = 'EXISTS (SELECT 1 FROM ' . Nl_sync_model::ROW_TABLE . ' r WHERE r.run_id = n.id AND r.source_key = ?)';
            $b[] = $f['source'];
        }
        return [implode(' AND ', $w), $b];
    }

    public function countRuns(array $f): int
    {
        [$where, $b] = $this->runWhere($f);
        return (int) $this->db->query('SELECT COUNT(*) AS c FROM ' . Nl_sync_model::RUN_TABLE . " n WHERE {$where}", $b)->getRow()->c;
    }

    public function runs(array $f, int $page, int $perPage): array
    {
        [$where, $b] = $this->runWhere($f);
        $b[] = ($page - 1) * $perPage;
        $b[] = $perPage;
        return $this->db->query("SELECT n.*, TRIM(CONCAT(IFNULL(a.firstname, ''), ' ', IFNULL(a.lastname, ''))) AS user_name
            FROM " . Nl_sync_model::RUN_TABLE . ' n
            LEFT JOIN tbl_reg a ON a.id = n.user_id
            WHERE ' . $where . ' ORDER BY n.id DESC LIMIT ?, ?', $b)->getResultArray();
    }

    /** Cards at the top: last check, today / 7 days, deleted in CRM, failed runs today. */
    public function summary(): array
    {
        $run = Nl_sync_model::RUN_TABLE;
        $row = Nl_sync_model::ROW_TABLE;
        $today = date('Y-m-d') . ' 00:00:00';
        $week = date('Y-m-d', strtotime('-6 days')) . ' 00:00:00';
        $last = $this->db->query("SELECT * FROM {$run} WHERE status <> 'running' ORDER BY id DESC LIMIT 1")->getRowArray();
        $lastAuto = $this->db->query("SELECT started_at FROM {$run} WHERE trigger_by = 'cron' ORDER BY id DESC LIMIT 1")->getRow();
        $sum = static function ($r) {
            return ['found' => (int) ($r->found ?? 0), 'added' => (int) ($r->added ?? 0)];
        };
        return [
            'last'      => $last,
            'last_auto' => $lastAuto ? (string) $lastAuto->started_at : null,
            'today'     => $sum($this->db->query("SELECT SUM(found) AS found, SUM(added) AS added FROM {$run} WHERE started_at >= ?", [$today])->getRow()),
            'week'      => $sum($this->db->query("SELECT SUM(found) AS found, SUM(added) AS added FROM {$run} WHERE started_at >= ?", [$week])->getRow()),
            'deleted'   => (int) $this->db->query("SELECT COUNT(*) AS c FROM {$row} r WHERE (" . $this->deletedExpr() . ') = 1')->getRow()->c,
            'errors'    => (int) $this->db->query("SELECT COUNT(*) AS c FROM {$run} WHERE status = 'error' AND started_at >= ?", [$today])->getRow()->c,
        ];
    }

    /** One line per CRM list: started how / when, last checked, emails synced in total (from this report), last error. */
    public function sourceStatus(): array
    {
        $states = array_column($this->db->table('tbl_nl_sync_source')->whereIn('source_key', array_keys(Nl_sync_model::SOURCES))->get()->getResultArray(), null, 'source_key');
        $counts = [];
        foreach ($this->db->query('SELECT source_key, COUNT(*) AS c, SUM(result = \'new\') AS n, MAX(insert_on) AS last_email FROM ' . Nl_sync_model::ROW_TABLE . ' GROUP BY source_key')->getResultArray() as $c) {
            $counts[$c['source_key']] = $c;
        }
        $out = [];
        foreach (Nl_sync_model::SOURCES as $key => $s) {
            $out[$key] = [
                'label' => $s[0], 'state' => $states[$key] ?? null,
                'emails' => (int) ($counts[$key]['c'] ?? 0), 'new' => (int) ($counts[$key]['n'] ?? 0),
                'last_email' => $counts[$key]['last_email'] ?? null,
            ];
        }
        return $out;
    }

    // ── Automatic Sync page (newsletter/sync/auto) ────────────────────────────────────────────

    // Result shown on the Automatic Sync page => [label, badge class]. "blocked" in the log is split by the contact's status.
    public const AUTO_RESULTS = [
        'new'          => ['New contact added', 'nl-st-subscribed'],
        'existing'     => ['Email already exists', 'nl-st-not_subscribed'],
        'repeated'     => ['Duplicate skipped', 'nl-st-pending'],
        'unsubscribed' => ['Already unsubscribed', 'nl-st-unsubscribed'],
        'blocked'      => ['Blocked (hard bounce / spam)', 'nl-st-hard_bounced'],
        'invalid'      => ['Invalid email', 'nl-st-hard_bounced'],
        'failed'       => ['Sync failed', 'nl-st-hard_bounced'],
    ];

    /** When the cron last checked (light query — the full summary() also counts "deleted in CRM", which is slow). */
    public function lastAutoCheck(): ?string
    {
        $r = $this->db->query('SELECT started_at FROM ' . Nl_sync_model::RUN_TABLE . " WHERE trigger_by = 'cron' ORDER BY id DESC LIMIT 1")->getRow();
        return $r ? (string) $r->started_at : null;
    }

    /** SQL: the Automatic Sync page result of report row r (needs "LEFT JOIN tbl_nl_contact c"). */
    private function autoResultExpr(): string
    {
        return "CASE WHEN r.result = 'blocked' THEN IF(c.status IN ('hard_bounced', 'complained'), 'blocked', 'unsubscribed') ELSE r.result END";
    }

    /** Filters: from, to (date synced), source, result (not 'failed' — see autoFailures), q (email / name). */
    private function autoWhere(array $f, bool $withResult = true): array
    {
        $w = ['r.source_key IN (' . implode(',', array_map([$this->db, 'escape'], array_keys(Nl_sync_model::SOURCES))) . ')'];
        $b = [];
        if ($f['from'] !== '') {
            $w[] = 'r.insert_on >= ?';
            $b[] = $f['from'] . ' 00:00:00';
        }
        if ($f['to'] !== '') {
            $w[] = 'r.insert_on < ?';
            $b[] = date('Y-m-d', strtotime($f['to'] . ' +1 day')) . ' 00:00:00';
        }
        if ($f['source'] !== '') {
            $w[] = 'r.source_key = ?';
            $b[] = $f['source'];
        }
        if ($f['q'] !== '') {
            $w[] = "(r.email LIKE ? ESCAPE '!' OR r.name LIKE ? ESCAPE '!')";
            $like = '%' . $this->db->escapeLikeString($f['q']) . '%';
            $b[] = $like;
            $b[] = $like;
        }
        if ($withResult && $f['result'] !== '' && $f['result'] !== 'failed') {
            $w[] = '(' . $this->autoResultExpr() . ') = ?';
            $b[] = $f['result'];
        }
        return [implode(' AND ', $w), $b];
    }

    public function autoCount(array $f): int
    {
        [$where, $b] = $this->autoWhere($f);
        return (int) $this->db->query('SELECT COUNT(*) AS c FROM ' . Nl_sync_model::ROW_TABLE . ' r
            LEFT JOIN tbl_nl_contact c ON c.id = r.contact_id WHERE ' . $where, $b)->getRow()->c;
    }

    /** Synced emails, newest first, with the page result and the contact's status now. $perPage 0 = all (Excel). */
    public function autoRows(array $f, int $page, int $perPage): array
    {
        [$where, $b] = $this->autoWhere($f);
        $limit = '';
        if ($perPage > 0) {
            $limit = ' LIMIT ?, ?';
            $b[] = ($page - 1) * $perPage;
            $b[] = $perPage;
        }
        return $this->db->query('SELECT r.id, r.run_id, r.source_key, r.crm_id, r.email, r.name, r.list_added, r.contact_id, r.insert_on,
                (' . $this->autoResultExpr() . ') AS auto_result, c.status AS contact_status
            FROM ' . Nl_sync_model::ROW_TABLE . ' r
            LEFT JOIN tbl_nl_contact c ON c.id = r.contact_id
            WHERE ' . $where . ' ORDER BY r.id DESC' . $limit, $b)->getResultArray();
    }

    /** result => count for the summary cards (same filters, any result), 'failed' = failed source syncs. */
    public function autoResultCounts(array $f): array
    {
        [$where, $b] = $this->autoWhere($f, false);
        $out = array_fill_keys(array_keys(self::AUTO_RESULTS), 0);
        foreach ($this->db->query('SELECT (' . $this->autoResultExpr() . ') AS res, COUNT(*) AS n
            FROM ' . Nl_sync_model::ROW_TABLE . ' r LEFT JOIN tbl_nl_contact c ON c.id = r.contact_id
            WHERE ' . $where . ' GROUP BY res', $b)->getResultArray() as $r) {
            if (isset($out[$r['res']])) {
                $out[$r['res']] = (int) $r['n'];
            }
        }
        $out['failed'] = count($this->autoFailures($f));
        return $out;
    }

    /**
     * "Sync failed" entries: one per back-office source that failed in a run (the reason is saved on the run).
     * Filters: from, to (run date), source, q (in the reason). Newest first, at most the last 1,000 failed runs.
     */
    public function autoFailures(array $f): array
    {
        $w = ["status = 'error'"];
        $b = [];
        if ($f['from'] !== '') {
            $w[] = 'started_at >= ?';
            $b[] = $f['from'] . ' 00:00:00';
        }
        if ($f['to'] !== '') {
            $w[] = 'started_at < ?';
            $b[] = date('Y-m-d', strtotime($f['to'] . ' +1 day')) . ' 00:00:00';
        }
        $runs = $this->db->query('SELECT id, started_at, trigger_by, details, error FROM ' . Nl_sync_model::RUN_TABLE
            . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT 1000', $b)->getResultArray();
        $out = [];
        foreach ($runs as $run) {
            $details = json_decode((string) $run['details'], true) ?: [];
            foreach ($details as $key => $d) {
                if (empty($d['error']) || !isset(Nl_sync_model::SOURCES[$key])) {
                    continue;
                }
                if ($f['source'] !== '' && $f['source'] !== $key) {
                    continue;
                }
                if ($f['q'] !== '' && stripos($d['error'], $f['q']) === false) {
                    continue;
                }
                $out[] = ['run_id' => (int) $run['id'], 'at' => $run['started_at'], 'trigger_by' => $run['trigger_by'],
                          'source_key' => $key, 'error' => (string) $d['error']];
            }
        }
        return $out;
    }
}
