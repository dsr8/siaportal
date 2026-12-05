<?php namespace App\Controllers\send_news_latter;

use App\Libraries\send_news_latter\Nl_consent_notify;
use App\Models\send_news_latter\Nl_group_model;
use App\Models\send_news_latter\Nl_sync_model;
use App\Models\send_news_latter\Nl_sync_report_model;

// Automatic contact sync from the CRM "Download email" lists (see Nl_sync_model).
class Sync extends NlBaseController
{
    // Secret token for the cPanel curl cron (same pattern as Invitation::cron_daily).
    private const CRON_TOKEN = 'SIA_NEWSLETTER_SYNC_CRON';

    // Old Contact Sync + Sync Report pages are hidden: both URLs open the Automatic Sync page (messages kept).
    public function moved()
    {
        session()->keepFlashdata(['message', 'error', 'web_message']);
        return redirect()->to(base_url('newsletter/sync/auto'));
    }

    // Old Contact Sync page (no route any more — kept so it can be brought back).
    public function index()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $Sync = new Nl_sync_model();
        return view('send_news_latter/sync', [
            'sources'  => $Sync->getStates(),
            'web'      => $Sync->getWebStates(),
            'webRecent'=> $Sync->getWebRecent(30),
            'groups'   => (new Nl_group_model())->getOptions(),
            // (the cron command is no longer shown on the page — it is set up on the server once)
            'cronUrl'  => base_url('newsletter/sync/cron') . '?token=' . self::CRON_TOKEN,
        ]);
    }

    // Start one source: always "from now" — old records are never loaded (agreed: no full sync / reload of cleaned data).
    public function start()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/sync'));
        }
        $ok = (new Nl_sync_model())->startSource((string) $this->request->getPost('source_key'), 'from_now');
        return redirect()->to(base_url('newsletter/sync'))
            ->with($ok ? 'message' : 'error', $ok ? 'Sync started for this list. Click "Run sync now" or wait for the cron.' : 'Could not start sync for this list.');
    }

    // Turned off: loading a source's old records is not allowed (agreed: only new records from the start date;
    // the old data is already cleaned). Selected older contacts can be added with "Upload Emails" if ever needed.
    public function load_existing()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        return redirect()->to(base_url('newsletter/sync/auto'))
            ->with('error', 'Loading old records is turned off — only new records from each list\'s start date are synced. Add selected older contacts with Upload Emails.');
    }

    // "Add to list" for one CRM list: tick + choose a newsletter list (or untick to stop).
    public function set_list()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $back = redirect()->to(base_url('newsletter/sync'));
        if (!$this->isPost()) {
            return $back;
        }
        $Sync  = new Nl_sync_model();
        $key   = (string) $this->request->getPost('source_key');
        $label = Nl_sync_model::SOURCES[$key][0] ?? (Nl_sync_model::WEB_SOURCES[$key][0] ?? '');
        $on    = (bool) $this->request->getPost('add_to_list');
        if ($key === 'website_subscribe') {
            $gid = (int) $this->request->getPost('group_id');
            if ($gid <= 0 || !$Sync->setList($key, $gid, $this->userId())) {
                return $back->with('error', 'Please choose a list for the website subscribe form.');
            }
            return $back->with('message', 'Saved. New website subscribers now go into "' . ($Sync->webList()['group_name'] ?? '') . '".');
        }
        $gid   = $on ? (int) $this->request->getPost('group_id') : 0;
        if ($label === '') {
            return $back->with('error', 'Unknown CRM list.');
        }
        if ($on && $gid <= 0) {
            return $back->with('error', 'Please choose a list for "' . $label . '".');
        }
        if (!$Sync->setList($key, $gid ?: null, $this->userId())) {
            return $back->with('error', 'Could not save — the chosen list was not found.');
        }
        if (!$on) {
            return $back->with('message', '"' . $label . '" will no longer add contacts to a list. People already in the list stay there.');
        }
        $listName = $Sync->getAttachedLists()[$key]['group_name'] ?? '';
        $msg = 'Saved. From the next sync, new contacts from "' . $label . '" also go into the list "' . $listName . '".';
        if ($this->request->getPost('add_existing')) {
            set_time_limit(0);
            try {
                $r = $Sync->addSyncedToList($key, $this->userId());
            } catch (\Throwable $e) {
                log_message('error', 'Newsletter sync add-to-list failed: ' . $e->getMessage());
                $r = 'Something went wrong (' . $e->getMessage() . '). The list setting is saved; try again.';
            }
            if (is_string($r)) {
                return $back->with('error', $msg . ' Adding the people already synced did not run: ' . $r);
            }
            $msg .= ' People already synced: ' . number_format($r['list_added']) . ' added to the list, '
                . number_format($r['already_in_list']) . ' were already in it, ' . number_format($r['blocked'])
                . ' blocked (not added). Report: Upload #' . $r['import_id'] . '.';
        }
        return $back->with('message', $msg);
    }

    public function run()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/sync'));
        }
        set_time_limit(0);
        $web = (new Nl_sync_model())->runWebsite(); // website forms first: quick, and unsubscribes matter most
        Nl_consent_notify::run(20); // welcome / "you are unsubscribed" + team email
        $webMsg = $this->webSummary($web);
        $res = (new Nl_sync_model())->runAll($this->userId(), 'button', $this->webCount($web));
        $runId = (int) ($res['_run_id'] ?? 0);
        unset($res['_run_id']);
        if ($webMsg !== '') {
            session()->setFlashdata('web_message', $webMsg);
        }
        if (!empty($res['_locked'])) {
            return redirect()->to(base_url('newsletter/sync'))->with('error', 'A sync or an email upload is running right now. Try again in a minute.');
        }
        $back = redirect()->to(base_url('newsletter/sync'));
        if (empty($res)) {
            return $back->with('error', 'No list is started yet. Click "Start from now" or "Load existing too" on a list first.');
        }
        $added   = array_sum(array_column($res, 'added'));
        $updated = array_sum(array_column($res, 'updated'));
        $toLists = array_sum(array_column($res, 'list_added'));
        $failed  = count(array_filter($res, static function ($r) { return empty($r['ok']); }));
        if ($failed) {
            return $back->with('error', "Sync finished with {$failed} failed list(s). See the error column.");
        }
        if ($added === 0 && $updated === 0 && $toLists === 0) {
            return $back->with('message', 'Everything is up to date — no new CRM records since the last run (' . count($res) . ' list(s) checked).');
        }
        return $back->with('message', 'Sync finished. ' . number_format($added) . ' new contact(s) added'
            . ($updated ? ', ' . number_format($updated) . ' updated' : '')
            . ($toLists ? ', ' . number_format($toLists) . ' put into lists' : '') . '.'
            . ($runId ? ' Details: Sync Report, run #' . $runId . '.' : ''));
    }

    // cPanel cron, EVERY MINUTE: curl -s "https://.../send_news_latter/sync/cron?token=..."
    // Every minute so that a CRM inquiry that is deleted soon after it was made is still synced first.
    public function cron()
    {
        if ($this->request->getGet('token') !== self::CRON_TOKEN) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }
        set_time_limit(0);
        $Sync = new Nl_sync_model();
        $autoStarted = $Sync->autoStartFresh(); // lists nobody started: only fresh records, from now on
        $web = $Sync->runWebsite();
        Nl_consent_notify::run(20); // welcome / "you are unsubscribed" + team email
        $res = $Sync->runAll(null, 'cron', $this->webCount($web));
        $Sync->purgeEmptyRuns(3);
        foreach ($web as $k => $w) {
            unset($web[$k]['rows']);
        }
        return $this->response->setJSON($res + ['_website' => $web, '_auto_started' => $autoStarted]);
    }

    /**
     * Sync Report: every CRM email each automatic sync read (also those whose CRM record was deleted later),
     * or (view=runs) every sync run. Filters: from, to, source, result, crm (deleted|exists), q, run.
     */
    public function report()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $Rep  = new Nl_sync_report_model();
        $f    = $this->reportFilters();
        $view = $this->request->getGet('view') === 'runs' ? 'runs' : 'emails';
        $perPage = 50;
        $total = $view === 'runs' ? $Rep->countRuns($f) : $Rep->countRows($f);
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min($pages, max(1, (int) ($this->request->getGet('page') ?? 1)));
        return view('send_news_latter/sync_report', [
            'view'    => $view,
            'f'       => $f,
            'summary' => $Rep->summary(),
            'sources' => $Rep->sourceStatus(),
            'items'   => $view === 'runs' ? $Rep->runs($f, $page, $perPage) : $Rep->rows($f, $page, $perPage),
            'total'   => $total,
            'page'    => $page,
            'pages'   => $pages,
        ]);
    }

    // Same filters as the report, as CSV (emails view only).
    public function report_export()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        set_time_limit(0);
        $rows = (new Nl_sync_report_model())->rows($this->reportFilters(), 1, 200000);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                date('d M Y H:i', strtotime((string) $r['insert_on'])), $r['email'], (string) $r['name'],
                Nl_sync_model::SOURCES[$r['source_key']][0] ?? $r['source_key'], $r['crm_id'],
                $r['crm_deleted'] ? 'Deleted in CRM' : 'Still in CRM',
                Nl_sync_model::ROW_RESULTS[$r['result']][0] ?? $r['result'],
                $r['list_added'] ? 'Yes' : 'No', $r['run_id'], $r['trigger_by'] === 'cron' ? 'Automatic' : 'Run sync now',
            ];
        }
        return $this->csvDownload('newsletter-sync-report-' . date('Ymd-His') . '.csv',
            ['Synced at', 'Email', 'Name', 'CRM list', 'CRM record id', 'CRM record now', 'Result', 'Put in list', 'Run #', 'How'], $out);
    }

    /**
     * Automatic Sync page (simple copy of Contact Sync + Sync Report): the 8 back-office sources and every
     * email they synced, plus an Excel export. Only new records since each source's start date are synced —
     * this page has no "load existing" / full reload.
     */
    public function auto()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $Rep  = new Nl_sync_report_model();
        $f    = $this->autoFilters();
        $perPage = 25;
        $failedView = $f['result'] === 'failed';
        $failures = $failedView ? $Rep->autoFailures($f) : [];
        $total = $failedView ? count($failures) : $Rep->autoCount($f);
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min($pages, max(1, (int) ($this->request->getGet('page') ?? 1)));
        return view('send_news_latter/sync_auto', [
            'f'       => $f,
            'lastAuto'=> $Rep->lastAutoCheck(),
            'counts'  => $Rep->autoResultCounts($f),
            'sources' => $Rep->sourceStatus(),
            'lists'   => (new Nl_sync_model())->getAttachedLists(),
            'agreedStart' => (new Nl_sync_model())->agreedStart(), // .env nl.sync_start_date (null = not set / not valid)
            'agreedStartRaw' => (new Nl_sync_model())->agreedStartRaw(),
            'items'   => $failedView ? array_slice($failures, ($page - 1) * $perPage, $perPage) : $Rep->autoRows($f, $page, $perPage),
            'total'   => $total,
            'page'    => $page,
            'pages'   => $pages,
        ]);
    }

    // Export Excel: one source or all, From / To (date synced) → .xlsx of the synced contact records.
    public function auto_export()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $f = $this->autoFilters();
        $f['result'] = '';
        $f['q'] = '';
        if ($f['from'] !== '' && $f['to'] !== '' && $f['from'] > $f['to']) {
            return redirect()->to(base_url('newsletter/sync/auto') . '#export')->with('error', '"From" date must be on or before "To" date.');
        }
        set_time_limit(0);
        $out = [];
        foreach ((new Nl_sync_report_model())->autoRows($f, 1, 0) as $r) {
            $out[] = [
                date('d M Y H:i', strtotime((string) $r['insert_on'])), $r['email'], (string) $r['name'],
                Nl_sync_model::SOURCES[$r['source_key']][0] ?? $r['source_key'], $r['crm_id'],
                Nl_sync_report_model::AUTO_RESULTS[$r['auto_result']][0] ?? $r['auto_result'],
                $r['contact_status'] !== null ? (\App\Models\send_news_latter\Nl_contact_model::STATUSES[$r['contact_status']] ?? $r['contact_status']) : '',
                $r['list_added'] ? 'Yes' : 'No', $r['run_id'],
            ];
        }
        $name = 'newsletter-sync-' . ($f['source'] !== '' ? str_replace('_', '-', $f['source']) : 'all-sources')
            . ($f['from'] !== '' || $f['to'] !== '' ? '_' . ($f['from'] ?: 'start') . '_to_' . ($f['to'] ?: 'today') : '')
            . '_' . date('Ymd-His') . '.xlsx';
        $xlsx = \App\Libraries\send_news_latter\Nl_xlsx_writer::build('Synced contacts',
            ['Synced at', 'Email', 'Name', 'Back-office source', 'CRM record id', 'Sync result', 'Contact status now', 'Added to list', 'Run #'], $out);
        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setBody($xlsx);
    }

    private function autoFilters(): array
    {
        $g = function ($k) {
            return trim((string) ($this->request->getGet($k) ?? ''));
        };
        $date = static function ($v) {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        };
        return [
            'from'   => $date($g('from')),
            'to'     => $date($g('to')),
            'source' => isset(Nl_sync_model::SOURCES[$g('source')]) ? $g('source') : '',
            'result' => isset(Nl_sync_report_model::AUTO_RESULTS[$g('result')]) ? $g('result') : '',
            'q'      => mb_substr($g('q'), 0, 100),
        ];
    }

    private function reportFilters(): array
    {
        $g = function ($k) {
            return trim((string) ($this->request->getGet($k) ?? ''));
        };
        $date = static function ($v) {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        };
        return [
            'from'   => $date($g('from')),
            'to'     => $date($g('to')),
            'source' => isset(Nl_sync_model::SOURCES[$g('source')]) ? $g('source') : '',
            'result' => isset(Nl_sync_model::ROW_RESULTS[$g('result')]) ? $g('result') : '',
            'crm'    => in_array($g('crm'), ['deleted', 'exists'], true) ? $g('crm') : '',
            'q'      => mb_substr($g('q'), 0, 100),
            'run'    => max(0, (int) $g('run')),
            'all'    => $g('all') === '1', // runs view: also the checks that found nothing
        ];
    }

    private function webCount(array $web): int
    {
        $n = 0;
        foreach ($web as $w) {
            $n += is_array($w) ? (int) ($w['processed'] ?? 0) : 0;
        }
        return $n;
    }

    private function webSummary(array $web): string
    {
        if (!empty($web['_locked'])) {
            return 'Website forms: another run is busy — they will be done on the next run.';
        }
        $parts = [];
        foreach ($web as $key => $w) {
            $label = Nl_sync_model::WEB_SOURCES[$key][0] ?? $key;
            if (empty($w['ok'])) {
                $parts[] = $label . ': failed (' . ($w['error'] ?? '') . ')';
            } elseif ($w['processed'] > 0) {
                $c = [];
                foreach ($w['counts'] as $r => $n) {
                    $c[] = $n . ' ' . strtolower(Nl_sync_model::WEB_RESULTS[$r][0] ?? $r);
                }
                $parts[] = $label . ': ' . implode(', ', $c);
            }
        }
        return $parts ? 'Website forms — ' . implode(' · ', $parts) . '.' : '';
    }
}
