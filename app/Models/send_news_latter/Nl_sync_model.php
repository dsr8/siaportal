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
        'agent_dropdown'   => ['Daily dropdown (Sia Immigration agent)', 'crm_agent_dropdown', 'tbl_excel',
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

    // Newsletter list attached to a CRM list: every sync puts its contacts into that list too.
    public const LIST_TABLE = 'tbl_nl_sync_list';

    /**
     * The website's own forms (same database). Rows are only read, never changed; each run takes the rows
     * after the bookmark, and the website also asks for a run right after each form post, so it is instant.
     * key => [label, source label stored on the contact, table, select]
     *   website_subscribe   www.siaimmigration.com/nl/subscribe → Subscribed, into the chosen list (default list)
     *   website_unsubscribe www.siaimmigration.com/Home/unsubscribe (incl. all its old records) → Unsubscribed
     */
    public const WEB_SOURCES = [
        'website_subscribe'   => ['Website subscribe form', 'website_subscribe', 'tbl_nl_web_signup',
                                  'id, email, first_name, consent_text, insert_on'],
        'website_unsubscribe' => ['Website unsubscribe form', 'website_unsubscribe', 'tbl_unsubscribe_email',
                                  'id, un_email AS email, reason, insert_on'],
    ];
    public const WEB_RESULT_TABLE = 'tbl_nl_web_result';
    // result => [label, colour class] for the Contact Sync page
    public const WEB_RESULTS = [
        'subscribed'         => ['Subscribed', 'nl-st-subscribed'],
        'already'            => ['Already (no change)', 'nl-st-not_subscribed'],
        'was_unsubscribed'   => ['Unsubscribed earlier — kept', 'nl-st-unsubscribed'],
        'unsubscribed'       => ['Unsubscribed', 'nl-st-unsubscribed'],
        'added_unsubscribed' => ['New email saved as Unsubscribed', 'nl-st-unsubscribed'],
        'blocked'            => ['Blocked (bounce / spam)', 'nl-st-hard_bounced'],
        'invalid'            => ['Invalid email', 'nl-st-hard_bounced'],
        'error'              => ['Error', 'nl-st-hard_bounced'],
    ];
    private const WEB_BATCH = 2000;

    /**
     * source_key => [source_key, group_id, group_name, is_default] — the list each CRM list's contacts go into.
     * A CRM list with no saved choice (or whose chosen list was deleted) uses the default list.
     * A saved group_id 0 means "Add to list" was unticked: no list, so it is left out.
     */
    public function getAttachedLists(): array
    {
        $rows = array_column($this->db->table(self::LIST_TABLE . ' s')->select('s.source_key, s.group_id, g.name AS group_name')
            ->join('tbl_nl_group g', 'g.id = s.group_id', 'left')->get()->getResultArray(), null, 'source_key');
        $def = (new Nl_group_model())->getDefault();
        $out = [];
        foreach (array_keys(self::SOURCES) as $key) {
            $r = $rows[$key] ?? null;
            if ($r && (int) $r['group_id'] === 0) {
                continue; // explicitly no list
            }
            if ($r && $r['group_name'] !== null) {
                $out[$key] = ['source_key' => $key, 'group_id' => (int) $r['group_id'], 'group_name' => $r['group_name'],
                              'is_default' => $def && (int) $def['id'] === (int) $r['group_id']];
            } elseif ($def) {
                $out[$key] = ['source_key' => $key, 'group_id' => (int) $def['id'], 'group_name' => $def['name'], 'is_default' => true];
            }
        }
        return $out;
    }

    /** Attach list $groupId to CRM list $key, or save "no list" (group_id 0) when $groupId is null. */
    public function setList(string $key, ?int $groupId, ?int $by): bool
    {
        if (!isset(self::SOURCES[$key]) && $key !== 'website_subscribe') {
            return false;
        }
        if ($key === 'website_subscribe' && !$groupId) {
            return false; // website subscribers always go into a list
        }
        if (!$groupId) {
            $this->db->query('REPLACE INTO ' . self::LIST_TABLE . ' (source_key, group_id, update_by, update_on) VALUES (?, 0, ?, ?)',
                [$key, $by, date('Y-m-d H:i:s')]);
            return true;
        }
        if (!$this->db->table('tbl_nl_group')->where('id', $groupId)->countAllResults()) {
            return false;
        }
        $this->db->query('REPLACE INTO ' . self::LIST_TABLE . ' (source_key, group_id, update_by, update_on) VALUES (?, ?, ?, ?)',
            [$key, $groupId, $by, date('Y-m-d H:i:s')]);
        return true;
    }

    /**
     * One-time: put the people this CRM list already synced (CRM rows up to the bookmark that are
     * already newsletter contacts) into the attached list. Nobody new is created and no details
     * change. Same list rules as uploads: never twice in a list, blocked contacts not added.
     * Saved as an upload report. Returns the import id + counts, or an error string.
     */
    public function addSyncedToList(string $key, ?int $by)
    {
        $list = $this->getAttachedLists()[$key] ?? null;
        $st   = $this->db->table($this->table)->where('source_key', $key)->get()->getRowArray();
        if (!$list) {
            return 'No list is attached to this CRM list.';
        }
        if (!$st || (int) $st['last_id'] === 0) {
            return 'Nothing has been synced from this CRM list yet — new contacts will go into the list on the next sync.';
        }
        if ((int) $this->db->query("SELECT GET_LOCK('nl_contact_sync', 0) AS l")->getRow()->l !== 1) {
            return 'A sync or an email upload is running right now. Try again in a minute.';
        }
        try {
            $gid    = (int) $list['group_id'];
            $Import = new Nl_import_model();
            $importId = $Import->start([
                'import_type' => 'sync', 'file_name' => 'Sync: ' . self::SOURCES[$key][0] . ' — people already synced',
                'new_status' => 'not_subscribed', 'group_id' => $gid, 'source' => self::SOURCES[$key][1], 'created_by' => $by,
            ]);
            $Contact = new Nl_contact_model();
            $tot = ['matched' => 0, 'list_added' => 0, 'already_in_list' => 0, 'blocked' => 0];
            $seen = [];
            $cursor = 0;
            $lastId = (int) $st['last_id'];
            while ($cursor < $lastId) {
                $batch = $this->fetchRows($key, $cursor, $lastId);
                if ($batch['max_id'] <= $cursor) {
                    break;
                }
                $cursor = $batch['max_id'];
                $emails = [];
                foreach ($batch['rows'] as $r) {
                    $e = Nl_contact_model::normalizeEmail($r['email']);
                    if (!isset($seen[$e]) && Nl_contact_model::isValidEmail($e)) {
                        $seen[$e] = true;
                        $emails[] = $e;
                    }
                }
                foreach ($Contact->addExistingToList($emails, $gid) as $k => $v) {
                    $tot[$k] += $v;
                }
            }
            $Import->finish($importId, [
                'processed' => $tot['matched'], 'added' => 0, 'updated' => 0, 'invalid' => 0,
                'duplicates' => $tot['already_in_list'], 'blocked' => $tot['blocked'],
                'list_added' => $tot['list_added'], 'already_in_list' => $tot['already_in_list'],
            ], []);
            return ['import_id' => $importId, 'list' => $list['group_name']] + $tot;
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('nl_contact_sync')");
        }
    }

    public function getStates(): array
    {
        $rows = $this->db->table($this->table)->get()->getResultArray();
        $lists = $this->getAttachedLists();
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
                'list'    => $lists[$key] ?? null,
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

    // Highest id in the source's whole table (not only this source's rows): every row there now is old, so an old
    // row that is moved into this source later (e.g. an inquiry changed to "Canada") is never synced.
    private function maxId(string $key): int
    {
        [, , $table] = self::SOURCES[$key];
        return (int) $this->db->query("SELECT COALESCE(MAX(id), 0) AS m FROM {$table}")->getRow()->m;
    }

    // Typo guard for the agreed start date: a source is never started / moved back more than this many days
    // before the day it starts (or started), so e.g. "2025-12-01" instead of "2026-12-01" cannot pull in old records.
    private const START_MAX_BACK_DAYS = 92;

    /** The .env value as written (Automatic Sync page shows a warning when it is set but not a valid date). */
    public function agreedStartRaw(): string
    {
        return trim((string) env('nl.sync_start_date', ''));
    }

    /**
     * Agreed sync start date, set once per server in .env:  nl.sync_start_date = 2026-12-01
     * Records made before it are never synced (that data is already cleaned). Not set or not a real
     * YYYY-MM-DD date = not used: sources then start "from now" as before. (No log here: the cron reads it
     * every minute — the Automatic Sync page shows the warning instead.)
     */
    public function agreedStart(): ?string
    {
        $d = $this->agreedStartRaw();
        $t = $d !== '' ? strtotime($d) : false;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $t === false || date('Y-m-d', $t) !== $d) {
            return null;
        }
        return $d;
    }

    /**
     * Highest id in the source's whole table made before $date (any category — an old row moved into this source
     * later stays old; only rows with a real date count — empty / 0000-00-00 dates are ignored). Rows up to it are
     * skipped, newer rows are synced. If no dated row is older than $date, the highest id now is used (same as
     * "from now"), so a table with missing dates can never pull in its old rows.
     */
    private function boundaryId(string $key, string $date): int
    {
        [, , $table] = self::SOURCES[$key];
        $b = $this->db->query("SELECT MAX(id) AS b FROM {$table}
            WHERE LEFT(insert_on, 10) >= '1971-01-01' AND LEFT(insert_on, 10) < ?", [$date])->getRow()->b;
        $max = $this->maxId($key);
        return $b === null ? $max : min((int) $b, $max);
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
        // "From now" with an agreed start date (already passed, and not more than START_MAX_BACK_DAYS back):
        // new records from that date on, nothing older.
        $start   = $mode === 'from_now' ? $this->agreedStart() : null;
        $useDate = $start !== null && $start . ' 00:00:00' < date('Y-m-d H:i:s')
            && strtotime($start) >= strtotime('-' . self::START_MAX_BACK_DAYS . ' days', strtotime('today'));
        $this->db->table($this->table)->insert([
            'source_key' => $key,
            'last_id' => $mode === 'from_now' ? ($useDate ? $this->boundaryId($key, $start) : $this->maxId($key)) : 0,
            'started_mode' => $mode, 'started_at' => $useDate ? $start . ' 00:00:00' : date('Y-m-d H:i:s'),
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

    // Rows (id ASC) newer than $afterId (and up to $upToId when given), turned into import rows.
    // Alternate emails become their own rows. $skipSynced: leave out CRM rows this source already synced
    // (in the sync log) — so moving a bookmark back to the agreed start date never reads a row twice.
    private function fetchRows(string $key, int $afterId, ?int $upToId = null, bool $skipSynced = false): array
    {
        [, , $table, $where, $select] = self::SOURCES[$key];
        $sql  = "SELECT {$select} FROM {$table} WHERE ({$where}) AND id > ?" . ($upToId !== null ? ' AND id <= ?' : '')
            . ($skipSynced ? ' AND NOT EXISTS (SELECT 1 FROM ' . self::ROW_TABLE . " sr WHERE sr.source_key = ? AND sr.crm_id = {$table}.id)" : '')
            . ' ORDER BY id ASC LIMIT ' . self::BATCH;
        $bind = $upToId !== null ? [$afterId, $upToId] : [$afterId];
        if ($skipSynced) {
            $bind[] = $key;
        }
        $raw  = $this->db->query($sql, $bind)->getResultArray();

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
     * The cron (every minute) starts any CRM list nobody has started yet "from now": only records made from
     * this moment on are synced — the old CRM database is not loaded. "Load existing too" stays a manual choice.
     * Returns the keys it started.
     */
    public function autoStartFresh(): array
    {
        $started = array_column($this->db->table($this->table)->select('source_key')->get()->getResultArray(), 'source_key');
        $out = [];
        foreach (array_keys(self::SOURCES) as $key) {
            if (!in_array($key, $started, true) && $this->startSource($key, 'from_now')) {
                $out[] = $key;
            }
        }
        foreach ($this->applyAgreedStart() as $key) {
            $out[] = $key . ' (moved back to the agreed start date)';
        }
        return $out;
    }

    /**
     * A source started "from now" AFTER the agreed start date (nl.sync_start_date) missed the records made in
     * between. Once: its bookmark goes back to that date and "since" becomes that date (so the next check finds
     * nothing to do). Rows it already synced are not read again (runAll skips CRM ids already in the sync log).
     * Inside the sync lock, so a running sync cannot overwrite the bookmark. Returns the keys moved.
     */
    private function applyAgreedStart(): array
    {
        $start = $this->agreedStart();
        if ($start === null || $start . ' 00:00:00' >= date('Y-m-d H:i:s')) {
            return [];
        }
        // only sources that started up to START_MAX_BACK_DAYS after the date (typo guard, fixed per source — never expires)
        $late = $this->db->table($this->table)->select('source_key')->where('started_mode', 'from_now')
            ->where('started_at >', $start . ' 00:00:00')
            ->where('started_at <', date('Y-m-d', strtotime($start . ' +' . (self::START_MAX_BACK_DAYS + 1) . ' days')) . ' 00:00:00')
            ->get()->getResultArray();
        $late = array_values(array_filter(array_column($late, 'source_key'), static fn ($k) => isset(self::SOURCES[$k])));
        if (!$late || (int) $this->db->query("SELECT GET_LOCK('nl_contact_sync', 0) AS l")->getRow()->l !== 1) {
            return []; // nothing to do, or a sync is running — tried again on the next check
        }
        $out = [];
        try {
            foreach ($late as $key) {
                $this->db->query('UPDATE ' . $this->table . ' SET last_id = LEAST(last_id, ?), started_at = ?
                    WHERE source_key = ? AND started_mode = \'from_now\' AND started_at > ?',
                    [$this->boundaryId($key, $start), $start . ' 00:00:00', $key, $start . ' 00:00:00']);
                if ($this->db->affectedRows() > 0) {
                    $out[] = $key;
                }
            }
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('nl_contact_sync')");
        }
        return $out;
    }

    /**
     * Runs every started source once. Returns per-source results (+ '_run_id').
     * A MySQL named lock stops two runs (cron + button) from overlapping.
     * Every run is saved in tbl_nl_sync_run, and every CRM email it read in tbl_nl_sync_row (Sync Report page),
     * so a CRM record that is deleted later still shows what was synced from it.
     * $trigger: cron | button; $webProcessed = website form rows handled just before (shown on the run).
     */
    public function runAll(?int $by, string $trigger = 'button', int $webProcessed = 0): array
    {
        $t0 = microtime(true);
        $runId = $this->startRun($trigger, $by, $webProcessed);
        $lock = $this->db->query("SELECT GET_LOCK('nl_contact_sync', 0) AS l")->getRow()->l;
        if ((int) $lock !== 1) {
            $this->finishRun($runId, $t0, 'busy', [], [], 'A sync or an email upload was already running — this check was skipped.');
            return ['_locked' => true];
        }

        $Contact = new Nl_contact_model();
        $Import  = new Nl_import_model();
        $states  = array_column($this->db->table($this->table)->get()->getResultArray(), null, 'source_key');
        $lists   = $this->getAttachedLists();
        $results = [];
        $tot     = ['found' => 0, 'added' => 0, 'existing' => 0, 'repeated' => 0, 'invalid' => 0, 'blocked' => 0, 'list_added' => 0];
        $details = [];
        $errors  = [];

        try {
            foreach (self::SOURCES as $key => $s) {
                if (!isset($states[$key])) {
                    continue; // not started yet — admin must choose from_now / load_existing first (the cron starts it "from now")
                }
                $now = date('Y-m-d H:i:s');
                try {
                    $batch = $this->fetchRows($key, (int) $states[$key]['last_id'], null, true);
                    $res = ['added' => 0, 'updated' => 0, 'list_added' => 0, 'import_id' => null];
                    // "Add to list" ticked: same list checks as an upload (no duplicate in the list,
                    // blocked contacts not added, invalid emails reported).
                    $gid = isset($lists[$key]) ? (int) $lists[$key]['group_id'] : null;
                    $counts = null;
                    if (!empty($batch['rows'])) {
                        $before = $this->contactState($batch['rows'], $gid);
                        $importId = $Import->start([
                            'import_type' => 'sync', 'file_name' => 'Sync: ' . $s[0], 'new_status' => 'not_subscribed',
                            'group_id' => $gid, 'source' => $s[1], 'created_by' => $by,
                        ]);
                        $res = $Contact->importRows($batch['rows'], [
                            'type' => 'contacts', 'new_status' => 'not_subscribed', 'group_id' => $gid,
                            'source' => $s[1], 'import_id' => $importId, 'by' => $by,
                        ]);
                        $Import->finish($importId, $res, $res['issues']);
                        $res['import_id'] = $importId;
                        $counts = $this->saveRunRows($runId, $key, $batch['rows'], $before, $gid, $importId);
                        foreach ($counts as $k => $v) {
                            $tot[$k] += $v;
                        }
                        $details[$key] = $counts + ['import_id' => $importId];
                    }
                    $this->db->table($this->table)->where('source_key', $key)->update([
                        'last_id' => $batch['max_id'], 'last_run_at' => $now, 'last_success_at' => $now,
                        'last_added' => $res['added'], 'last_updated' => $res['updated'], 'last_error' => null,
                    ]);
                    $results[$key] = ['ok' => true, 'added' => $res['added'], 'updated' => $res['updated'],
                                      'list_added' => (int) ($res['list_added'] ?? 0), 'import_id' => $res['import_id']];
                } catch (\Throwable $e) {
                    log_message('error', 'Newsletter sync ' . $key . ' failed: ' . $e->getMessage());
                    $this->db->table($this->table)->where('source_key', $key)->update([
                        'last_run_at' => $now, 'last_error' => mb_substr($e->getMessage(), 0, 255),
                    ]);
                    $results[$key] = ['ok' => false, 'error' => $e->getMessage()];
                    $errors[] = self::SOURCES[$key][0] . ': ' . $e->getMessage();
                    $details[$key] = ['error' => mb_substr($e->getMessage(), 0, 255)];
                }
            }
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('nl_contact_sync')");
        }

        $status = $errors ? 'error' : ($tot['found'] > 0 ? 'ok' : 'empty');
        $this->finishRun($runId, $t0, $status, $tot, $details, $errors ? implode(' · ', $errors) : null);
        return $results + ['_run_id' => $runId];
    }

    // ── sync report log ────────────────────────────────────────────────────────────────────

    public const RUN_TABLE = 'tbl_nl_sync_run';
    public const ROW_TABLE = 'tbl_nl_sync_row';
    // result => [label, badge class] for one CRM email in a sync
    public const ROW_RESULTS = [
        'new'      => ['New contact', 'nl-st-subscribed'],
        'existing' => ['Already a contact', 'nl-st-not_subscribed'],
        'repeated' => ['Repeated in this sync', 'nl-st-pending'],
        'invalid'  => ['Invalid email', 'nl-st-hard_bounced'],
        'blocked'  => ['Blocked (unsubscribed / bounced)', 'nl-st-unsubscribed'],
    ];

    private function startRun(string $trigger, ?int $by, int $webProcessed): int
    {
        $this->db->table(self::RUN_TABLE)->insert([
            'trigger_by' => $trigger === 'cron' ? 'cron' : 'button', 'user_id' => $by,
            'started_at' => date('Y-m-d H:i:s'), 'status' => 'running', 'web_processed' => $webProcessed,
        ]);
        return (int) $this->db->insertID();
    }

    private function finishRun(int $runId, float $t0, string $status, array $tot, array $details, ?string $error): void
    {
        $this->db->table(self::RUN_TABLE)->where('id', $runId)->update([
            'finished_at' => date('Y-m-d H:i:s'), 'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
            'status' => $status, 'details' => $details ? json_encode($details) : null,
            'error' => $error !== null ? mb_substr($error, 0, 255) : null,
        ] + array_map('intval', $tot));
    }

    /** Before the import: email => [id, status] of existing contacts, and which of them are already in list $gid. */
    private function contactState(array $rows, ?int $gid): array
    {
        $emails = [];
        foreach ($rows as $r) {
            $e = Nl_contact_model::normalizeEmail($r['email'] ?? '');
            if (Nl_contact_model::isValidEmail($e)) {
                $emails[$e] = true;
            }
        }
        $contacts = [];
        $inList = [];
        foreach (array_chunk(array_keys($emails), 1000) as $chunk) {
            foreach ($this->db->table('tbl_nl_contact')->select('id, email, status')->whereIn('email', $chunk)->get()->getResultArray() as $c) {
                $contacts[$c['email']] = $c;
            }
        }
        if ($gid && $contacts) {
            foreach (array_chunk(array_column($contacts, 'id'), 1000) as $chunk) {
                foreach ($this->db->table('tbl_nl_contact_group')->select('contact_id')->where('group_id', $gid)->whereIn('contact_id', $chunk)->get()->getResultArray() as $m) {
                    $inList[(int) $m['contact_id']] = true;
                }
            }
        }
        return ['contacts' => $contacts, 'in_list' => $inList];
    }

    /** Saves one report row per CRM email of this batch (same rules as importRows) and returns the counts. */
    private function saveRunRows(int $runId, string $key, array $rows, array $before, ?int $gid, int $importId): array
    {
        $counts = ['found' => 0, 'added' => 0, 'existing' => 0, 'repeated' => 0, 'invalid' => 0, 'blocked' => 0, 'list_added' => 0];
        // after the import: ids of every valid email (new ones too) + list membership now
        $after = $this->contactState($rows, $gid);
        $now = date('Y-m-d H:i:s');
        $seen = [];
        $insert = [];
        foreach ($rows as $r) {
            $e = Nl_contact_model::normalizeEmail($r['email'] ?? '');
            $old = $before['contacts'][$e] ?? null;
            $cid = isset($after['contacts'][$e]) ? (int) $after['contacts'][$e]['id'] : null;
            $toList = 0;
            if (!Nl_contact_model::isValidEmail($e)) {
                $res = 'invalid';
            } elseif (isset($seen[$e])) {
                $res = 'repeated';
            } elseif ($old && Nl_contact_model::isBlocked($old['status'])) {
                $res = 'blocked';
            } else {
                $res = $old ? 'existing' : 'new';
                $toList = ($gid && $cid && isset($after['in_list'][$cid]) && !isset($before['in_list'][$cid])) ? 1 : 0;
            }
            $seen[$e] = true;
            $counts['found']++;
            $counts[$res === 'new' ? 'added' : $res]++;
            $counts['list_added'] += $toList;
            $name = trim(trim((string) ($r['first_name'] ?? '')) . ' ' . trim((string) ($r['last_name'] ?? '')));
            $insert[] = [
                'run_id' => $runId, 'source_key' => $key, 'crm_id' => (int) $r['_row'],
                'email' => mb_substr($e !== '' ? $e : trim((string) ($r['email'] ?? '')), 0, 191),
                'name' => $name !== '' ? mb_substr($name, 0, 150) : null, 'result' => $res, 'list_added' => $toList,
                'contact_id' => $res === 'invalid' ? null : $cid, 'import_id' => $importId, 'insert_on' => $now,
            ];
        }
        foreach (array_chunk($insert, 500) as $chunk) {
            $this->db->table(self::ROW_TABLE)->insertBatch($chunk);
        }
        return $counts;
    }

    /** Checks that found nothing are only kept for a few days (the cron runs every minute); runs with emails stay. */
    public function purgeEmptyRuns(int $days = 3): void
    {
        $this->db->table(self::RUN_TABLE)->whereIn('status', ['empty', 'busy'])
            ->where('started_at <', date('Y-m-d H:i:s', time() - $days * 86400))->delete();
    }

    // ── website forms ─────────────────────────────────────────────────────────────────────

    /** The list website subscribers go into: the one chosen on Contact Sync, else the default list. */
    public function webList(): ?array
    {
        $r = $this->db->table(self::LIST_TABLE . ' s')->select('s.group_id, g.name AS group_name')
            ->join('tbl_nl_group g', 'g.id = s.group_id')->where('s.source_key', 'website_subscribe')->get()->getRowArray();
        $def = (new Nl_group_model())->getDefault();
        if ($r) {
            return ['group_id' => (int) $r['group_id'], 'group_name' => $r['group_name'], 'is_default' => $def && (int) $def['id'] === (int) $r['group_id']];
        }
        return $def ? ['group_id' => (int) $def['id'], 'group_name' => $def['name'], 'is_default' => true] : null;
    }

    /**
     * Processes new rows of both website forms (cron, "Run sync now", and the website right after a post).
     * Unsubscribe rows from before the first run (old records) are applied too, but get no email.
     * Returns [source_key => ['ok', 'processed', 'counts', 'rows' => [row_id => result]]] or ['_locked' => true].
     */
    public function runWebsite(): array
    {
        if ((int) $this->db->query("SELECT GET_LOCK('nl_web_sync', 15) AS l")->getRow()->l !== 1) {
            return ['_locked' => true];
        }
        $out = [];
        try {
            $Contact = new Nl_contact_model();
            $list = $this->webList();
            foreach (self::WEB_SOURCES as $key => $s) {
                $now = date('Y-m-d H:i:s');
                $st = $this->db->table($this->table)->where('source_key', $key)->get()->getRowArray();
                if (!$st) { // first run: every row, old ones too (an old unsubscribe must still be honoured)
                    $this->db->table($this->table)->insert(['source_key' => $key, 'last_id' => 0, 'started_mode' => 'load_existing', 'started_at' => $now]);
                    $st = ['last_id' => 0, 'started_at' => $now];
                }
                $mailFrom = strtotime((string) $st['started_at']) - 86400; // rows older than the start: no email
                try {
                    $rows = $this->db->query("SELECT {$s[3]} FROM {$s[2]} WHERE id > ? ORDER BY id ASC LIMIT " . self::WEB_BATCH, [(int) $st['last_id']])->getResultArray();
                    $res = ['ok' => true, 'processed' => 0, 'counts' => [], 'rows' => []];
                    $lastId = (int) $st['last_id'];
                    foreach ($rows as $r) {
                        $res['processed']++;
                        $fresh = strtotime((string) $r['insert_on']) >= $mailFrom;
                        try {
                            if ($key === 'website_subscribe') {
                                [$result, $cid, $detail] = $Contact->webSubscribe((string) $r['email'], (string) $r['first_name'],
                                    $list ? $list['group_id'] : null, $s[1], (string) ($r['consent_text'] ?: 'Website subscribe form'), $fresh, (string) $r['insert_on']);
                            } else {
                                [$result, $cid, $detail] = $Contact->webUnsubscribe((string) $r['email'], (string) $r['reason'], $s[1], $fresh, (string) $r['insert_on']);
                            }
                            // welcome / "you are unsubscribed" + team email go out from the subscribe/unsubscribe log (Nl_consent_notify)
                            $mail = $fresh ? (in_array($result, ['subscribed', 'unsubscribed', 'added_unsubscribed'], true) ? 1
                                : $this->webMail($key, $result, (string) $r['email'])) : 0;
                        } catch (\Throwable $e) {
                            log_message('error', 'Newsletter website form ' . $key . ' row ' . $r['id'] . ': ' . $e->getMessage());
                            [$result, $cid, $detail, $mail] = ['error', null, mb_substr($e->getMessage(), 0, 255), 0];
                        }
                        $this->db->query('REPLACE INTO ' . self::WEB_RESULT_TABLE . ' (source_key, row_id, email, result, detail, contact_id, mail_sent, row_date, insert_on) VALUES (?,?,?,?,?,?,?,?,?)',
                            [$key, (int) $r['id'], mb_substr(Nl_contact_model::normalizeEmail((string) $r['email']), 0, 191), $result, $detail, $cid, $mail, $r['insert_on'], $now]);
                        $res['counts'][$result] = ($res['counts'][$result] ?? 0) + 1;
                        $res['rows'][(int) $r['id']] = $result;
                        $lastId = (int) $r['id'];
                    }
                    $added = ($res['counts']['subscribed'] ?? 0) + ($res['counts']['unsubscribed'] ?? 0) + ($res['counts']['added_unsubscribed'] ?? 0);
                    $this->db->table($this->table)->where('source_key', $key)->update([
                        'last_id' => $lastId, 'last_run_at' => $now, 'last_success_at' => $now,
                        'last_added' => $added, 'last_updated' => 0, 'last_error' => null,
                    ]);
                    $out[$key] = $res;
                } catch (\Throwable $e) {
                    log_message('error', 'Newsletter website form sync ' . $key . ' failed: ' . $e->getMessage());
                    $this->db->table($this->table)->where('source_key', $key)->update(['last_run_at' => $now, 'last_error' => mb_substr($e->getMessage(), 0, 255)]);
                    $out[$key] = ['ok' => false, 'error' => $e->getMessage()];
                }
            }
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('nl_web_sync')");
        }
        return $out;
    }

    /** Re-subscribe link for someone who unsubscribed before (the other emails come from Nl_consent_notify). 1 = sent. */
    private function webMail(string $key, string $result, string $email): int
    {
        $email = Nl_contact_model::normalizeEmail($email);
        try {
            if ($key === 'website_subscribe' && $result === 'was_unsubscribed'
                && \App\Libraries\send_news_latter\Nl_public_guard::rate('mail-sub-' . $email, 1, 600)
                && \App\Libraries\send_news_latter\Nl_public_guard::rate('mail-sub-day-' . $email, 3, 86400)) {
                // Unsubscribed before: only the person's own click on this link subscribes them again.
                \App\Libraries\send_news_latter\Nl_public_mail::confirmSubscribe($email, Nl_campaign_model::publicUrl('confirm/'
                    . \App\Libraries\send_news_latter\Nl_public_guard::linkToken('sub', $email, 'website_subscribe')));
                return 1;
            }
        } catch (\Throwable $e) {
            log_message('error', 'Newsletter website form email to ' . $email . ' failed: ' . $e->getMessage());
        }
        return 0;
    }

    /** Contact Sync page: both website forms with their counts per result and the latest rows. */
    public function getWebStates(): array
    {
        $states = array_column($this->db->table($this->table)->whereIn('source_key', array_keys(self::WEB_SOURCES))->get()->getResultArray(), null, 'source_key');
        $out = [];
        foreach (self::WEB_SOURCES as $key => $s) {
            $st = $states[$key] ?? null;
            $counts = array_column($this->db->table(self::WEB_RESULT_TABLE)->select('result, COUNT(*) AS c')
                ->where('source_key', $key)->groupBy('result')->get()->getResultArray(), 'c', 'result');
            $out[$key] = [
                'key' => $key, 'label' => $s[0], 'source' => $s[1], 'state' => $st,
                'waiting' => (int) $this->db->query("SELECT COUNT(*) AS c FROM {$s[2]} WHERE id > ?", [(int) ($st['last_id'] ?? 0)])->getRow()->c,
                'counts' => array_map('intval', $counts), 'total' => array_sum(array_map('intval', $counts)),
                'list' => $key === 'website_subscribe' ? $this->webList() : null,
            ];
        }
        return $out;
    }

    public function webResult(string $key, int $rowId): ?string
    {
        $r = $this->db->table(self::WEB_RESULT_TABLE)->select('result')->where('source_key', $key)->where('row_id', $rowId)->get()->getRow();
        return $r ? (string) $r->result : null;
    }

    public function getWebRecent(int $limit = 30): array
    {
        return $this->db->table(self::WEB_RESULT_TABLE)->orderBy('insert_on', 'desc')->orderBy('row_id', 'desc')
            ->limit($limit)->get()->getResultArray();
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
        return ['started' => count($rows), 'total' => count(self::SOURCES) + count(self::WEB_SOURCES), 'last_success' => $lastOk, 'errors' => $errors];
    }
}
