<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

/**
 * Pulls new CRM emails into the newsletter contacts — the same 8 lists as
 * sia_backoffice "Download email" (Backoffice8::export_email_sheet), read from the same
 * database. Only reads those tables; never writes to them.
 *
 * Each source remembers the highest id already synced, so a run only picks up new rows.
 * Synced people get status "not_subscribed": being in the CRM is not marketing consent.
 */
class Nl_sync_model extends Model
{
    protected $table      = 'tbl_nl_sync_source';
    protected $primaryKey = 'source_key';
    protected $returnType = 'array';

    private const BATCH = 5000; // rows per source per run

    // key => [label, source label stored on the contact, table, extra WHERE, select]
    public const SOURCES = [
        'agent_dropdown'   => ['Daily dropdown (SIA Immigration agent)', 'crm_agent_dropdown', 'tbl_excel',
                               "agent_name = '86'", 'id, name, email, e_email AS alt_email'],
        'new_admission'    => ['New admission records', 'crm_new_admission', 'tbl_news_new',
                               '1=1', 'id, heading AS name, email'],
        'assessment_form'  => ['Student assessment forms', 'crm_assessment_form', 'tbl_imm_ass',
                               '1=1', 'id, name, email'],
        'canada_inquiry'   => ['Canada frontend inquiries', 'crm_canada_inquiry', 'tbl_immigration_enquiry',
                               "(typee IS NULL OR typee != 'overseas') AND (entery_type IS NULL OR entery_type != 'Diclined')", 'id, heading AS name, email'],
        'overseas_inquiry' => ['Overseas inquiries', 'crm_overseas_inquiry', 'tbl_immigration_enquiry',
                               "typee = 'overseas' AND (entery_type IS NULL OR entery_type != 'Diclined')", 'id, heading AS name, email'],
        'declined_inquiry' => ['Declined inquiries', 'crm_declined_inquiry', 'tbl_immigration_enquiry',
                               "entery_type = 'Diclined'", 'id, heading AS name, email'],
        'portal_prospect'  => ['SIA portal prospects', 'crm_portal_prospect', 'tbl_client_prospect',
                               "entery_status = 'prospect'", 'id, heading AS name, email, cc, number, id AS prospect_id'],
        'portal_client'    => ['SIA portal clients', 'crm_portal_client', 'tbl_client_prospect',
                               "entery_status = 'client'", 'id, heading AS name, email, cc, number, id AS prospect_id'],
    ];

    public function getStates(): array
    {
        $rows = $this->db->table($this->table)->get()->getResultArray();
        $byKey = array_column($rows, null, 'source_key');
        // Contacts that came in from each list, over all runs.
        $totals = array_column($this->db->table('tbl_nl_contact')->select('source, COUNT(*) AS c')
            ->whereIn('source', array_column(self::SOURCES, 1))->groupBy('source')->get()->getResultArray(), 'c', 'source');
        $out = [];
        foreach (self::SOURCES as $key => $s) {
            $st = $byKey[$key] ?? null;
            $out[$key] = [
                'key'     => $key,
                'label'   => $s[0],
                'source'  => $s[1],
                'state'   => $st,
                'pending' => $st ? $this->countNew($key, (int) $st['last_id']) : $this->countNew($key, 0),
                'total'   => (int) ($totals[$s[1]] ?? 0),
            ];
            // Records skipped by "Start from now" that can still be loaded later.
            $out[$key]['skipped'] = ($st && $st['started_mode'] === 'from_now')
                ? $this->countNew($key, 0) - $out[$key]['pending'] : 0;
        }
        return $out;
    }

    private function countNew(string $key, int $afterId): int
    {
        [, , $table, $where] = self::SOURCES[$key];
        return (int) $this->db->query("SELECT COUNT(*) AS c FROM {$table} WHERE ({$where}) AND id > ? AND email IS NOT NULL AND TRIM(email) != ''", [$afterId])->getRow()->c;
    }

    private function maxId(string $key): int
    {
        [, , $table, $where] = self::SOURCES[$key];
        return (int) $this->db->query("SELECT COALESCE(MAX(id), 0) AS m FROM {$table} WHERE {$where}")->getRow()->m;
    }

    /**
     * First-time choice per source: 'from_now' (skip everything already in the CRM —
     * the old CRM database is not imported again) or 'load_existing' (sync all rows).
     */
    public function startSource(string $key, string $mode): bool
    {
        if (!isset(self::SOURCES[$key]) || !in_array($mode, ['from_now', 'load_existing'], true)) {
            return false;
        }
        if ($this->db->table($this->table)->where('source_key', $key)->countAllResults() > 0) {
            return false; // already started — never reset silently
        }
        $this->db->table($this->table)->insert([
            'source_key' => $key, 'last_id' => $mode === 'from_now' ? $this->maxId($key) : 0,
            'started_mode' => $mode, 'started_at' => date('Y-m-d H:i:s'),
        ]);
        return true;
    }

    /**
     * A list started "from now" can later load its older records too: the bookmark goes
     * back to 0, so the next run reads the whole list. Rows already synced just come back
     * as duplicates (statuses are never weakened). Uses the sync lock so a running sync
     * cannot overwrite the reset bookmark.
     */
    public function loadExistingLater(string $key): bool
    {
        if (!isset(self::SOURCES[$key])) {
            return false;
        }
        if ((int) $this->db->query("SELECT GET_LOCK('nl_contact_sync', 0) AS l")->getRow()->l !== 1) {
            return false;
        }
        $this->db->table($this->table)->where('source_key', $key)->where('started_mode', 'from_now')
            ->update(['last_id' => 0, 'started_mode' => 'load_existing', 'last_error' => null]);
        $ok = $this->db->affectedRows() > 0;
        $this->db->query("SELECT RELEASE_LOCK('nl_contact_sync')");
        return $ok;
    }

    // Rows (id ASC) newer than $afterId, turned into import rows. Alternate emails become their own rows.
    private function fetchRows(string $key, int $afterId): array
    {
        [, , $table, $where, $select] = self::SOURCES[$key];
        $raw = $this->db->query("SELECT {$select} FROM {$table} WHERE ({$where}) AND id > ? ORDER BY id ASC LIMIT " . self::BATCH, [$afterId])->getResultArray();

        $rows = [];
        foreach ($raw as $r) {
            $name  = trim(preg_replace('/\s+/', ' ', (string) ($r['name'] ?? '')));
            $parts = $name !== '' ? explode(' ', $name, 2) : ['', ''];
            $phone = '';
            if (!empty($r['number'])) {
                $phone = trim((!empty($r['cc']) ? '+' . ltrim((string) $r['cc'], '+') . ' ' : '') . $r['number']);
            }
            // One CRM field can hold "a@x.com, b@y.com"; e_email is the alternate on tbl_excel.
            $emails = preg_split('/[,;]+/', (string) $r['email'] . ',' . (string) ($r['alt_email'] ?? ''));
            foreach ($emails as $i => $e) {
                $e = trim($e);
                if ($e === '') {
                    continue;
                }
                $rows[] = [
                    'email' => $e, 'first_name' => $parts[0], 'last_name' => $parts[1] ?? '', 'phone' => $phone,
                    'prospect_id' => $r['prospect_id'] ?? null,
                    '_row' => (int) $r['id'], '_raw' => ['source' => $key, 'id' => $r['id'], 'name' => $name, 'email' => $e],
                ];
            }
        }
        return ['rows' => $rows, 'max_id' => empty($raw) ? $afterId : (int) end($raw)['id']];
    }

    /**
     * Runs every started source once. Returns per-source results.
     * A MySQL named lock stops two runs (cron + button) from overlapping.
     */
    public function runAll(?int $by): array
    {
        $lock = $this->db->query("SELECT GET_LOCK('nl_contact_sync', 0) AS l")->getRow()->l;
        if ((int) $lock !== 1) {
            return ['_locked' => true];
        }

        $Contact = new Nl_contact_model();
        $Import  = new Nl_import_model();
        $states  = array_column($this->db->table($this->table)->get()->getResultArray(), null, 'source_key');
        $results = [];

        foreach (self::SOURCES as $key => $s) {
            if (!isset($states[$key])) {
                continue; // not started yet — admin must choose from_now / load_existing first
            }
            $now = date('Y-m-d H:i:s');
            try {
                $batch = $this->fetchRows($key, (int) $states[$key]['last_id']);
                $res = ['added' => 0, 'updated' => 0, 'import_id' => null];
                if (!empty($batch['rows'])) {
                    $importId = $Import->start([
                        'import_type' => 'sync', 'file_name' => 'Sync: ' . $s[0], 'new_status' => 'not_subscribed',
                        'source' => $s[1], 'created_by' => $by,
                    ]);
                    $res = $Contact->importRows($batch['rows'], [
                        'type' => 'contacts', 'new_status' => 'not_subscribed', 'group_id' => null,
                        'source' => $s[1], 'import_id' => $importId, 'by' => $by,
                    ]);
                    $Import->finish($importId, $res, $res['issues']);
                    $res['import_id'] = $importId;
                }
                $this->db->table($this->table)->where('source_key', $key)->update([
                    'last_id' => $batch['max_id'], 'last_run_at' => $now, 'last_success_at' => $now,
                    'last_added' => $res['added'], 'last_updated' => $res['updated'], 'last_error' => null,
                ]);
                $results[$key] = ['ok' => true, 'added' => $res['added'], 'updated' => $res['updated'], 'import_id' => $res['import_id']];
            } catch (\Throwable $e) {
                log_message('error', 'Newsletter sync ' . $key . ' failed: ' . $e->getMessage());
                $this->db->table($this->table)->where('source_key', $key)->update([
                    'last_run_at' => $now, 'last_error' => mb_substr($e->getMessage(), 0, 255),
                ]);
                $results[$key] = ['ok' => false, 'error' => $e->getMessage()];
            }
        }

        $this->db->query("SELECT RELEASE_LOCK('nl_contact_sync')");
        return $results;
    }

    // For the dashboard: newest successful sync and whether any source is failing.
    public function getSummary(): array
    {
        $rows = $this->db->table($this->table)->get()->getResultArray();
        $lastOk = null;
        $errors = 0;
        foreach ($rows as $r) {
            if ($r['last_success_at'] && (!$lastOk || $r['last_success_at'] > $lastOk)) {
                $lastOk = $r['last_success_at'];
            }
            if (!empty($r['last_error'])) {
                $errors++;
            }
        }
        return ['started' => count($rows), 'total' => count(self::SOURCES), 'last_success' => $lastOk, 'errors' => $errors];
    }
}
