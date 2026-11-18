<?php namespace App\Controllers\send_news_latter;

use App\Models\send_news_latter\Nl_contact_model;
use App\Models\send_news_latter\Nl_group_model;
use App\Models\send_news_latter\Nl_import_model;

// CSV import of contacts or Brevo suppression records. No email is ever sent from here.
class Imports extends NlBaseController
{
    // Normalised header (lower-case, letters/digits only) → contact field.
    // Covers our own template and Brevo's export headers (EMAIL, FIRSTNAME, LASTNAME, SMS).
    private const HEADER_MAP = [
        'email' => 'email', 'emailaddress' => 'email', 'mail' => 'email',
        'firstname' => 'first_name', 'fname' => 'first_name', 'prenom' => 'first_name',
        'lastname' => 'last_name', 'lname' => 'last_name', 'surname' => 'last_name', 'nom' => 'last_name',
        'name' => 'full_name', 'fullname' => 'full_name', 'clientname' => 'full_name',
        'phone' => 'phone', 'mobile' => 'phone', 'sms' => 'phone', 'phonenumber' => 'phone', 'number' => 'phone', 'whatsapp' => 'phone',
        'country' => 'country', 'city' => 'city', 'source' => 'source',
    ];

    private const CONTACT_STATUSES     = ['subscribed', 'not_subscribed'];
    private const SUPPRESSION_STATUSES = ['unsubscribed', 'hard_bounced', 'complained'];

    public function index()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        return view('send_news_latter/imports', [
            'groups'  => (new Nl_group_model())->getOptions(),
            'imports' => (new Nl_import_model())->getRecent(20),
        ]);
    }

    public function upload()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('send_news_latter/imports'));
        }
        $back = redirect()->to(base_url('send_news_latter/imports'));

        $type   = $this->request->getPost('import_type') === 'suppression' ? 'suppression' : 'contacts';
        $status = (string) $this->request->getPost($type === 'suppression' ? 'suppression_status' : 'contact_status');
        $allowed = $type === 'suppression' ? self::SUPPRESSION_STATUSES : self::CONTACT_STATUSES;
        if (!in_array($status, $allowed, true)) {
            return $back->with('error', 'Please choose what status these contacts should get.');
        }

        $file = $this->request->getFile('csv_file');
        if (!$file || !$file->isValid()) {
            return $back->with('error', 'Please choose a CSV file to upload.');
        }
        if (strtolower($file->getClientExtension()) !== 'csv') {
            return $back->with('error', 'Only .csv files are accepted. In Excel use File > Save As > CSV UTF-8.');
        }

        $parsed = $this->parseCsv($file->getTempName());
        if (is_string($parsed)) {
            return $back->with('error', $parsed);
        }

        $Group   = new Nl_group_model();
        $groupId = (int) ($this->request->getPost('group_id') ?? 0) ?: null;
        $newGroup = trim((string) $this->request->getPost('new_group'));
        if ($type === 'contacts' && $newGroup !== '') {
            $groupId = $Group->findOrCreate($newGroup);
        }
        if ($type === 'suppression') {
            $groupId = null;
        }
        $source = trim((string) $this->request->getPost('source')) ?: ($type === 'suppression' ? 'brevo_suppression' : 'import');

        set_time_limit(0);
        $Import   = new Nl_import_model();
        $importId = $Import->start([
            'import_type' => $type, 'file_name' => mb_substr($file->getClientName(), 0, 255), 'new_status' => $status,
            'group_id' => $groupId, 'source' => mb_substr($source, 0, 100), 'created_by' => $this->userId(),
        ]);

        $res = (new Nl_contact_model())->importRows($parsed, [
            'type' => $type, 'new_status' => $status, 'group_id' => $groupId, 'source' => $source,
            'import_id' => $importId, 'by' => $this->userId(),
        ]);
        $Import->finish($importId, $res, $res['issues']);

        return redirect()->to(base_url('send_news_latter/imports/result/' . $importId));
    }

    // Returns rows [email, first_name, last_name, phone, country, city, source, _row, _raw] or an error string.
    private function parseCsv(string $path)
    {
        $fh = fopen($path, 'r');
        if (!$fh) {
            return 'Could not read the uploaded file.';
        }
        $first = fgets($fh);
        if ($first === false) {
            fclose($fh);
            return 'The file is empty.';
        }
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = str_getcsv(trim($first), $delim, '"', '\\');

        $map = [];
        foreach ($header as $i => $h) {
            $key = preg_replace('/[^a-z0-9]/', '', strtolower((string) $h));
            if (isset(self::HEADER_MAP[$key]) && !in_array(self::HEADER_MAP[$key], $map, true)) {
                $map[$i] = self::HEADER_MAP[$key];
            }
        }
        if (!in_array('email', $map, true)) {
            fclose($fh);
            return 'No email column found. The first row must be headers, with a column named "email".';
        }

        $rows = [];
        $rowNo = 1;
        while (($cells = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
            $rowNo++;
            if ($cells === [null] || implode('', $cells) === '') {
                continue;
            }
            $raw = [];
            foreach ($cells as $i => $v) {
                $raw[(string) ($header[$i] ?? ('col' . ($i + 1)))] = $v;
            }
            $r = ['_row' => $rowNo, '_raw' => $raw];
            foreach ($map as $i => $field) {
                $r[$field] = trim((string) ($cells[$i] ?? ''));
            }
            if (!empty($r['full_name']) && empty($r['first_name']) && empty($r['last_name'])) {
                $parts = preg_split('/\s+/', $r['full_name'], 2);
                $r['first_name'] = $parts[0];
                $r['last_name']  = $parts[1] ?? '';
            }
            unset($r['full_name']);
            $rows[] = $r;
        }
        fclose($fh);

        return empty($rows) ? 'The file has headers but no data rows.' : $rows;
    }

    public function result($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $Import = new Nl_import_model();
        $import = $Import->getOne((int) $id);
        if (!$import) {
            return redirect()->to(base_url('send_news_latter/imports'))->with('error', 'Import not found.');
        }
        return view('send_news_latter/import_result', [
            'import' => $import,
            'issues' => $Import->getIssuePreview((int) $id, 50),
        ]);
    }

    // Download every skipped / error row of one import, with the original columns.
    public function issues($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $rows = [];
        foreach ((new Nl_import_model())->getIssues((int) $id) as $i) {
            $raw = json_decode((string) $i['raw_data'], true);
            $rows[] = [$i['row_no'], $i['email'], $i['issue'], $i['detail'], is_array($raw) ? json_encode($raw, JSON_UNESCAPED_UNICODE) : ''];
        }
        return $this->csvDownload('import_' . (int) $id . '_skipped_rows.csv', ['Row', 'Email', 'Issue', 'Detail', 'Original row'], $rows);
    }
}
