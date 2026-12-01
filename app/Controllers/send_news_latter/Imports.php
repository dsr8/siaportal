<?php namespace App\Controllers\send_news_latter;

use App\Libraries\send_news_latter\Nl_import_report;
use App\Libraries\send_news_latter\Nl_list_file_reader;
use App\Models\send_news_latter\Nl_contact_model;
use App\Models\send_news_latter\Nl_group_model;
use App\Models\send_news_latter\Nl_import_model;

/**
 * Upload emails into a list (or a Brevo suppression list). No email is ever sent from here.
 *
 * Two steps so even 1 lakh emails never slow the system down:
 *  1. upload()  — the file / pasted text / single email is copied UNCHECKED into
 *                 tbl_nl_import_stage (fast bulk insert), then the browser goes to the result page.
 *  2. process() — the result page calls this again and again; each call checks the next
 *                 CHUNK rows (format, repeats in the file, already in the list, blocked) and saves
 *                 them. The page shows a progress bar and can be closed and resumed at any time.
 */
class Imports extends NlBaseController
{
    private const CONTACT_STATUSES     = ['subscribed', 'not_subscribed'];
    private const SUPPRESSION_STATUSES = ['unsubscribed', 'hard_bounced', 'complained'];
    private const STAGE_BATCH = 1000;   // rows per bulk insert while staging
    private const CHUNK       = 2500;   // rows checked per process() call
    private const MAX_ROWS    = 500000;

    public function index()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        return view('send_news_latter/imports', [
            'groups'   => (new Nl_group_model())->getAllWithCounts(),
            'imports'  => (new Nl_import_model())->getRecent(20),
            'selGroup' => (int) ($this->request->getGet('group_id') ?? 0),
            'maxUpload' => $this->maxUpload(),
            'maxBytes'  => $this->maxUpload(true),
        ]);
    }

    // Every upload ever made (the report of each one opens from here), filter by list.
    public function history()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $Import  = new Nl_import_model();
        $groupId = (int) ($this->request->getGet('list') ?? 0);
        $perPage = 25;
        $total   = $Import->countHistory($groupId);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = min($pages, max(1, (int) ($this->request->getGet('page') ?? 1)));
        return view('send_news_latter/import_history', [
            'groups'  => (new Nl_group_model())->getOptions(), // id + name only — no member counting
            'groupId' => $groupId,
            'imports' => $Import->getHistory($groupId, $page, $perPage),
            'total'   => $total,
            'page'    => $page,
            'pages'   => $pages,
        ]);
    }

    public function upload()
    {
        if (!$this->isAuthorized()) {
            return $this->isAJAX() ? $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']) : $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/imports'));
        }
        // Bigger than post_max_size: PHP drops the whole form, so say that instead of "choose a status".
        if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            return $this->fail('The file is too big for the server (max ' . $this->maxUpload() . '). Save it as CSV (smaller) or split it into parts.');
        }

        $type    = $this->request->getPost('import_type') === 'suppression' ? 'suppression' : 'contacts';
        $status  = (string) $this->request->getPost($type === 'suppression' ? 'suppression_status' : 'contact_status');
        $allowed = $type === 'suppression' ? self::SUPPRESSION_STATUSES : self::CONTACT_STATUSES;
        if (!in_array($status, $allowed, true)) {
            return $this->fail('Please choose what status these contacts should get.');
        }

        // Which list
        $Group   = new Nl_group_model();
        $groupId = null;
        if ($type === 'contacts') {
            $newGroup = trim((string) $this->request->getPost('new_group'));
            $groupId  = $newGroup !== '' ? $Group->findOrCreate($newGroup, $this->userId()) : ((int) ($this->request->getPost('group_id') ?? 0) ?: null);
            if (!$groupId || !$Group->getOne($groupId)) {
                return $this->fail('Please choose a list, or type a name to create a new one.');
            }
        }

        // What to read: file, pasted text, or one email
        $mode = (string) $this->request->getPost('input_mode');
        $source = trim((string) $this->request->getPost('source'));
        $fileName = '';
        $reader = null;
        if ($mode === 'paste') {
            $text = (string) $this->request->getPost('paste_text');
            if (trim($text) === '') {
                return $this->fail('Please paste some emails.');
            }
            $fileName = 'Pasted emails';
            $reader = static fn (callable $sink) => Nl_list_file_reader::readText($text, $sink);
        } elseif ($mode === 'single') {
            $email = trim((string) $this->request->getPost('single_email'));
            if ($email === '') {
                return $this->fail('Please enter an email address.');
            }
            $fileName = 'Single email';
            $one = ['_row' => 1, '_raw' => ['email' => $email], 'email' => mb_substr(strtolower($email), 0, 255), 'source' => ''];
            foreach (['first_name' => 100, 'last_name' => 100, 'phone' => 40] as $f => $len) {
                $one[$f] = mb_substr(trim((string) $this->request->getPost('single_' . $f)), 0, $len);
            }
            $one += ['country' => '', 'city' => ''];
            $reader = static function (callable $sink) use ($one) { $sink($one); return 1; };
        } else {
            $file = $this->request->getFile('list_file');
            if (!$file || !$file->isValid()) {
                $err = $file ? $file->getErrorString() : 'No file received.';
                return $this->fail('Please choose a file to upload. (' . $err . ')');
            }
            $ext = strtolower($file->getClientExtension());
            $fileName = mb_substr($file->getClientName(), 0, 255);
            $path = $file->getTempName();
            $reader = static fn (callable $sink) => Nl_list_file_reader::readFile($path, $ext, $sink);
        }

        set_time_limit(0);
        $Import = new Nl_import_model();
        $Import->cleanupAbandoned();
        $importId = $Import->start([
            'import_type' => $type, 'file_name' => $fileName, 'new_status' => $status, 'group_id' => $groupId,
            'source' => mb_substr($source ?: ($type === 'suppression' ? 'brevo_suppression' : 'import'), 0, 100),
            'run_status' => 'staging', 'created_by' => $this->userId(),
        ]);

        // Copy rows unchecked, 1000 at a time.
        $buf = [];
        $total = 0;
        $tooMany = false;
        try {
            $result = $reader(function (array $row) use (&$buf, &$total, &$tooMany, $Import, $importId) {
                if ($total >= self::MAX_ROWS) {
                    $tooMany = true;
                    return;
                }
                $buf[] = $row;
                $total++;
                if (count($buf) >= self::STAGE_BATCH) {
                    $Import->stageRows($importId, $buf);
                    $buf = [];
                }
            });
            $Import->stageRows($importId, $buf);
        } catch (\Throwable $e) {
            log_message('error', 'Newsletter upload #' . $importId . ' staging failed: ' . $e->getMessage());
            $Import->deleteImport($importId);
            return $this->fail('Could not save this file: ' . $e->getMessage());
        }

        if (is_string($result) || $total === 0) {
            $Import->deleteImport($importId);
            return $this->fail(is_string($result) ? $result : 'No emails found.');
        }
        $Import->setStaged($importId, $total);

        $url = base_url('newsletter/imports/result/' . $importId);
        if ($this->isAJAX()) {
            return $this->json(['ok' => true, 'import_id' => $importId, 'total' => $total, 'url' => $url,
                                'note' => $tooMany ? 'Only the first ' . number_format(self::MAX_ROWS) . ' rows were taken.' : null]);
        }
        return redirect()->to($url);
    }

    // Checks and saves the next chunk of a staged import. Called repeatedly by the result page.
    public function process($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        $id = (int) $id;
        $Import = new Nl_import_model();
        $im = $Import->getOne($id);
        if (!$im) {
            return $this->json(['ok' => false, 'error' => 'Import not found.']);
        }
        if ($im['run_status'] === 'staging') {
            return $this->json(['ok' => true, 'busy' => true] + $this->progress($im, false)); // upload still copying
        }
        if (!in_array($im['run_status'], ['staged', 'processing'], true)) {
            return $this->json($this->progress($im, true));
        }
        if (!$Import->lock()) {
            // another upload chunk or the CRM sync is writing right now — the page retries shortly
            return $this->json(['ok' => true, 'busy' => true] + $this->progress($im, false));
        }

        set_time_limit(0);
        $finished = false;
        try {
            if ($im['run_status'] === 'staged') {
                $Import->markFileDuplicates($id);
            }
            $stage = $Import->getStageChunk($id, (int) $im['last_stage_id'], self::CHUNK);
            if (!empty($stage)) {
                $Import->begin();
                $this->processChunk($im, $stage, $Import);
                $Import->commit();
            }
            if (count($stage) < self::CHUNK) {
                $Import->complete($id);
                $finished = true; // happens once per upload (under the lock)
            }
        } catch (\Throwable $e) {
            $Import->rollbackAll();
            log_message('error', 'Newsletter import #' . $id . ' chunk failed: ' . $e->getMessage());
            $Import->unlock();
            return $this->json(['ok' => false, 'error' => 'Processing stopped: ' . $e->getMessage()]);
        }
        $Import->unlock();

        $im = $Import->getOne($id);
        $out = $this->progress($im, $im['run_status'] === 'done');
        if ($finished) {
            // Detailed report to the team (mj@ / kr@ — .env nl.report_to). A failed email never fails the upload.
            try {
                $out['report_sent_to'] = Nl_import_report::send($id);
            } catch (\Throwable $e) {
                log_message('error', 'Newsletter upload report #' . $id . ' failed: ' . $e->getMessage());
                $out['report_sent_to'] = [];
            }
        }
        return $this->json($out);
    }

    private function processChunk(array $im, array $stage, Nl_import_model $Import): void
    {
        $rows = [];
        $repeat = ['processed' => 0, 'duplicates' => 0, 'issues' => []];
        foreach ($stage as $s) {
            $raw = json_decode((string) $s['raw_data'], true) ?: [];
            // A broken email stays "Invalid" even when it appears twice — "Repeated" is only for real emails.
            if ($s['dup_of_row'] !== null && Nl_contact_model::isValidEmail(Nl_contact_model::normalizeEmail($s['email']))) {
                $repeat['processed']++;
                $repeat['duplicates']++;
                $where = 'row ' . $s['dup_of_row'] . ($s['dup_of_sheet'] !== null ? ' of "' . $s['dup_of_sheet'] . '"' : '');
                $repeat['issues'][] = [$s['row_no'], $s['email'], 'duplicate', 'Repeated in this file (first at ' . $where . ')', $raw];
                continue;
            }
            $rows[] = ['_row' => (int) $s['row_no'], '_raw' => $raw, 'email' => $s['email'],
                       'first_name' => $s['first_name'], 'last_name' => $s['last_name'], 'phone' => $s['phone'],
                       'country' => $s['country'], 'city' => $s['city'], 'source' => $s['source']];
        }

        $res = ['processed' => 0, 'added' => 0, 'updated' => 0, 'duplicates' => 0, 'invalid' => 0, 'blocked' => 0,
                'list_added' => 0, 'already_in_list' => 0, 'issues' => []];
        if (!empty($rows)) {
            $res = (new Nl_contact_model())->importRows($rows, [
                'type' => $im['import_type'] === 'suppression' ? 'suppression' : 'contacts',
                'new_status' => $im['new_status'], 'group_id' => $im['group_id'] ? (int) $im['group_id'] : null,
                'source' => (string) $im['source'], 'import_id' => (int) $im['id'], 'by' => $this->userId(),
            ]);
        }
        $res['processed']  += $repeat['processed'];
        $res['duplicates'] += $repeat['duplicates'];
        $res['issues']      = array_merge($repeat['issues'], $res['issues']);

        // Multi-sheet Excel: row numbers repeat per sheet, so say which sheet the row is on.
        foreach ($res['issues'] as &$i) {
            if (isset($i[4]['Sheet'])) {
                $i[3] .= ' · sheet "' . $i[4]['Sheet'] . '"';
            }
        }
        unset($i);

        $Import->addChunk((int) $im['id'], $res, (int) end($stage)['id']);
    }

    private function progress(array $im, bool $done): array
    {
        $keys = ['total_rows', 'processed', 'added', 'updated', 'duplicates', 'invalid', 'blocked', 'list_added', 'already_in_list'];
        $out = ['ok' => true, 'done' => $done, 'status' => $im['run_status']];
        foreach ($keys as $k) {
            $out[$k] = (int) $im[$k];
        }
        return $out;
    }

    public function result($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $Import = new Nl_import_model();
        $import = $Import->getOne((int) $id);
        if (!$import) {
            return redirect()->to(base_url('newsletter/imports'))->with('error', 'Import not found.');
        }
        $counts = $Import->getIssueCounts((int) $id);
        // Default tab: the duplicates, since that is what people look for first.
        $show = (string) $this->request->getGet('show');
        if (!isset(Nl_import_model::ISSUE_TYPES[$show]) && $show !== 'all') {
            $show = array_key_first($counts) ?? 'all';
        }
        $type    = $show === 'all' ? null : $show;
        $perPage = 50;
        $total   = $Import->countIssues((int) $id, $type);
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = max(1, min($pages, (int) ($this->request->getGet('page') ?? 1)));

        return view('send_news_latter/import_result', [
            'import' => $import,
            'counts' => $counts,
            'show'   => $show,
            'issues' => $Import->getIssuePage((int) $id, $type, $page, $perPage),
            'page'   => $page,
            'pages'  => $pages,
            'issueTotal' => $total,
        ]);
    }

    // Download skipped rows of one import (?type=in_list|repeat|invalid|blocked|exists, or all).
    public function issues($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        set_time_limit(0);
        $type = (string) $this->request->getGet('type');
        $type = isset(Nl_import_model::ISSUE_TYPES[$type]) ? $type : null;
        $rows = [];
        foreach ((new Nl_import_model())->getIssues((int) $id, $type) as $i) {
            $raw = json_decode((string) $i['raw_data'], true);
            $rows[] = [$i['row_no'], $i['email'], $i['issue'], $i['detail'], is_array($raw) ? json_encode($raw, JSON_UNESCAPED_UNICODE) : ''];
        }
        $name = 'upload_' . (int) $id . '_' . ($type ?? 'all_skipped') . '.csv';
        return $this->csvDownload($name, ['Row', 'Email', 'Issue', 'Detail', 'Original row'], $rows);
    }

    // Smaller of upload_max_filesize and post_max_size, e.g. "40M" (or bytes with $asBytes).
    private function maxUpload(bool $asBytes = false)
    {
        $toBytes = static function ($v) {
            $v = trim((string) $v);
            $n = (float) $v;
            switch (strtoupper(substr($v, -1))) {
                case 'G': $n *= 1024;
                // no break
                case 'M': $n *= 1024;
                // no break
                case 'K': $n *= 1024;
            }
            return $n;
        };
        $u = ini_get('upload_max_filesize');
        $p = ini_get('post_max_size');
        $min = ($toBytes($p) > 0 && $toBytes($p) < $toBytes($u)) ? (string) $p : (string) $u;
        return $asBytes ? (int) $toBytes($min) : $min;
    }

    private function isAJAX(): bool
    {
        return $this->request->isAJAX();
    }

    private function json(array $data)
    {
        return $this->response->setJSON($data);
    }

    private function fail(string $msg)
    {
        if ($this->isAJAX()) {
            return $this->json(['ok' => false, 'error' => $msg]);
        }
        return redirect()->to(base_url('newsletter/imports'))->with('error', $msg);
    }
}
