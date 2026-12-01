<?php namespace App\Controllers\send_news_latter;

use App\Libraries\send_news_latter\Nl_image_store;
use App\Libraries\send_news_latter\Nl_link_checker;
use App\Libraries\send_news_latter\Nl_zip_import;
use App\Models\send_news_latter\Nl_ai_model;
use App\Models\send_news_latter\Nl_campaign_model;
use App\Models\send_news_latter\Nl_contact_model;
use App\Models\send_news_latter\Nl_preview_model;
use App\Models\send_news_latter\Nl_send_model;
use App\Models\send_news_latter\Nl_ses_model;

/**
 * Newsletter writer (spec point 6) + preview and checks (point 8).
 * Paste HTML → live desktop / mobile preview → save as draft. Nothing is sent from here yet:
 * test emails and sending come with Amazon SES in the next phase.
 */
class Campaigns extends NlBaseController
{
    public function index()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $status = (string) ($this->request->getGet('status') ?? '');
        $f = [
            'status' => isset(Nl_campaign_model::STATUSES[$status]) ? $status : null,
            'q'      => trim((string) ($this->request->getGet('q') ?? '')) ?: null,
        ];
        $M = new Nl_campaign_model();
        $perPage = 25;
        $total = $M->countList($f);
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min($pages, max(1, (int) ($this->request->getGet('page') ?? 1)));
        return view('send_news_latter/campaigns', [
            'rows' => $M->getList($f, $page, $perPage), 'filters' => $f, 'counts' => $M->getStatusCounts(),
            'total' => $total, 'page' => $page, 'pages' => $pages,
        ]);
    }

    public function form($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $M = new Nl_campaign_model();
        if ($id) {
            $c = $M->getOne((int) $id);
            if (!$c) {
                return redirect()->to(base_url('newsletter/campaigns'))->with('error', 'Campaign not found.');
            }
        } else {
            $c = ['id' => null, 'name' => '', 'subject' => '', 'preheader' => '', 'share_image' => '', 'html_body' => '', 'status' => 'draft'] + Nl_campaign_model::defaultSender();
        }
        $Ai = new Nl_ai_model();
        return view('send_news_latter/campaign_form', [
            'c' => $c, 'readOnly' => $c['status'] !== 'draft',
            'aiReady' => (new \App\Libraries\send_news_latter\Nl_openai())->isConfigured(),
            'aiStyles' => $Ai->styleOptions($c['id'] ? (int) $c['id'] : null),
            'aiUsage' => $Ai->monthUsage(),
            'targets' => (new Nl_preview_model())->getAll(),
        ]);
    }

    // Save draft. AJAX → JSON (used by the Save button and Ctrl+S); normal post → redirect.
    public function save()
    {
        if (!$this->isAuthorized()) {
            return $this->isAJAX() ? $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']) : $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/campaigns'));
        }
        $id = (int) ($this->request->getPost('id') ?? 0) ?: null;
        [$ok, $res] = (new Nl_campaign_model())->saveDraft($id, $this->request->getPost(), $this->userId());
        if ($this->isAJAX()) {
            return $this->json($ok ? ['ok' => true, 'id' => $res, 'saved_at' => date('H:i'),
                                      'edit_url' => base_url('newsletter/campaigns/edit/' . $res)]
                                   : ['ok' => false, 'error' => $res]);
        }
        if (!$ok) {
            return redirect()->back()->withInput()->with('error', $res);
        }
        return redirect()->to(base_url('newsletter/campaigns/edit/' . $res))->with('message', 'Draft saved.');
    }

    // AJAX: link-preview picture (og:image of the "view in browser" page). Works for sent newsletters too.
    public function share_image($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        if (!$this->isPost()) {
            return $this->json(['ok' => false, 'error' => 'Not allowed.']);
        }
        [$ok, $msg] = (new Nl_campaign_model())->setShareImage((int) $id, (string) $this->request->getPost('share_image'), $this->userId());
        return $this->json($ok ? ['ok' => true, 'message' => $msg] : ['ok' => false, 'error' => $msg]);
    }

    public function duplicate($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/campaigns'));
        }
        $new = (new Nl_campaign_model())->duplicate((int) $id, $this->userId());
        if (!$new) {
            return redirect()->to(base_url('newsletter/campaigns'))->with('error', 'Campaign not found.');
        }
        return redirect()->to(base_url('newsletter/campaigns/edit/' . $new))->with('message', 'Copy created as a new draft. Change what you need and save.');
    }

    public function delete($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/campaigns'));
        }
        $ok = (new Nl_campaign_model())->deleteDraft((int) $id);
        return redirect()->to(base_url('newsletter/campaigns'))
            ->with($ok ? 'message' : 'error', $ok ? 'Draft deleted.' : 'Only drafts can be deleted.');
    }

    /**
     * Live preview (AJAX): the unsaved form values → personalised subject, preheader, HTML and checks.
     * preview_email: show it as that contact would see it; otherwise a sample contact.
     */
    public function render()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        if (!$this->isPost()) {
            return $this->json(['ok' => false, 'error' => 'Bad request.']);
        }
        $in = $this->request->getPost();
        [$contact, $who] = $this->previewContact((string) ($in['preview_email'] ?? ''));
        return $this->json([
            'ok'        => true,
            'who'       => $who,
            'subject'   => Nl_campaign_model::merge((string) ($in['subject'] ?? ''), $contact, [], false),
            'preheader' => Nl_campaign_model::merge((string) ($in['preheader'] ?? ''), $contact, [], false),
            'html'      => Nl_campaign_model::merge((string) ($in['html_body'] ?? ''), $contact),
            'checks'    => Nl_campaign_model::checks($in),
        ]);
    }

    // AJAX: open every link and image of the (unsaved) HTML and report the broken ones.
    public function check_links()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        if (!$this->isPost()) {
            return $this->json(['ok' => false, 'error' => 'Bad request.']);
        }
        set_time_limit(60);
        $html  = Nl_campaign_model::merge((string) $this->request->getPost('html_body'), Nl_campaign_model::sampleContact());
        $links = array_values(array_filter(Nl_campaign_model::links($html), static fn ($u) => preg_match('#^(https?:)?//#i', $u)));
        $imgs  = array_values(array_filter(array_column(Nl_campaign_model::images($html), 'src'), static fn ($u) => preg_match('#^(https?:)?//#i', $u)));
        $res   = Nl_link_checker::check(array_merge($links, $imgs));
        $isImg = array_flip($imgs);
        foreach ($res as &$r) {
            $r['type'] = isset($isImg[$r['url']]) ? 'Image' : 'Link';
        }
        unset($r);
        return $this->json(['ok' => true, 'results' => $res, 'limited' => count(array_unique(array_merge($links, $imgs))) > count($res)]);
    }

    /**
     * Test email (AJAX) with the current — even unsaved — form values, to up to 5 addresses.
     * Subject gets "[TEST]". Each address is personalised as that contact (or the sample contact).
     * SES sandbox: an address that is not verified yet gets an AWS verification email instead.
     */
    public function send_test()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        if (!$this->isPost()) {
            return $this->json(['ok' => false, 'error' => 'Bad request.']);
        }
        $in = $this->request->getPost();
        $to = [];
        foreach (preg_split('/[\s,;]+/', (string) ($in['test_to'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $e) {
            $e = Nl_contact_model::normalizeEmail($e);
            if (!Nl_contact_model::isValidEmail($e)) {
                return $this->json(['ok' => false, 'error' => '"' . $e . '" is not a valid email address.']);
            }
            $to[$e] = true;
        }
        $to = array_keys($to);
        if (!$to) {
            return $this->json(['ok' => false, 'error' => 'Enter at least one email address for the test.']);
        }
        if (count($to) > 5) {
            return $this->json(['ok' => false, 'error' => 'A test can go to at most 5 addresses.']);
        }
        $c = [
            'subject'    => trim((string) ($in['subject'] ?? '')),
            'preheader'  => (string) ($in['preheader'] ?? ''),
            'html_body'  => (string) ($in['html_body'] ?? ''),
            // Fixed company sender — never taken from the request.
            'from_name'  => Nl_campaign_model::DEFAULT_FROM_NAME,
            'from_email' => Nl_campaign_model::DEFAULT_FROM_EMAIL,
            'reply_to'   => Nl_campaign_model::DEFAULT_REPLY_TO,
        ];
        foreach (['subject' => 'Subject line', 'from_email' => 'Sender email', 'html_body' => 'Newsletter HTML'] as $f => $label) {
            if (trim($c[$f]) === '') {
                return $this->json(['ok' => false, 'error' => $label . ' is empty — fill it in before sending a test.']);
            }
        }
        if (!Nl_contact_model::isValidEmail($c['from_email']) || ($c['reply_to'] !== '' && !Nl_contact_model::isValidEmail($c['reply_to']))) {
            return $this->json(['ok' => false, 'error' => 'Sender email or reply-to address is not valid.']);
        }

        $Ses = new Nl_ses_model();
        if (!$Ses->isConfigured()) {
            return $this->json(['ok' => false, 'error' => 'Amazon SES is not connected yet (keys missing in .env).']);
        }
        set_time_limit(120);
        try {
            $domains = array_map(static fn ($e) => substr(strrchr($e, '@'), 1), array_merge([$c['from_email']], $to));
            $status  = $Ses->verificationStatus(array_merge([$c['from_email']], $to, $domains));
            if (!$Ses->isVerified($c['from_email'], $status)) {
                return $this->json(['ok' => false, 'error' => 'Sender ' . $c['from_email'] . ' is not verified in Amazon SES. Use an address on the verified domain (e.g. …@siaimmigration.com).']);
            }
            $sandbox = $Ses->isSandbox();
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }

        $Contact = new Nl_contact_model();
        $results = [];
        $sent = 0;
        foreach ($to as $email) {
            if ($sandbox && !$Ses->isVerified($email, $status)) {
                try {
                    if (!isset($status[$email])) {
                        $Ses->requestVerification($email);
                    }
                    $results[] = ['to' => $email, 'ok' => false, 'note' => 'Not sent: Amazon SES is still in sandbox mode, so this address must be verified first. '
                        . (isset($status[$email]) ? 'A verification email was already sent by AWS — click its link, then send the test again.' : 'AWS has now emailed it a verification link — click it, then send the test again.')];
                } catch (\Throwable $e) {
                    $results[] = ['to' => $email, 'ok' => false, 'note' => 'Not sent: could not request verification (' . $e->getMessage() . ').'];
                }
                continue;
            }
            try {
                if ($sent > 0) {
                    usleep(1100000); // stay under the sandbox rate of 1 email per second
                }
                [$subject, $html, $text] = Nl_campaign_model::buildEmail($c, $Contact->findByEmail($email) ?? Nl_campaign_model::sampleContact());
                $id = $Ses->sendEmail(['from_email' => $c['from_email'], 'from_name' => $c['from_name'], 'reply_to' => $c['reply_to'],
                                       'to' => $email, 'subject' => '[TEST] ' . $subject, 'html' => $html, 'text' => $text]);
                $sent++;
                log_message('info', 'Newsletter test email to ' . $email . ' by user ' . $this->userId() . ' (SES ' . $id . ')');
                $results[] = ['to' => $email, 'ok' => true, 'note' => 'Sent — check the inbox (and spam folder).'];
            } catch (\Throwable $e) {
                $results[] = ['to' => $email, 'ok' => false, 'note' => 'Failed: ' . $e->getMessage()];
            }
        }
        return $this->json(['ok' => true, 'sent' => $sent, 'results' => $results, 'sandbox' => $sandbox]);
    }

    /**
     * AI assistant (AJAX): create a newsletter from notes or revise the current HTML.
     * Returns the draft for review only — nothing is saved until the user applies and saves it.
     */
    public function ai()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        if (!$this->isPost()) {
            return $this->json(['ok' => false, 'error' => 'Bad request.']);
        }
        $in   = $this->request->getPost();
        $by   = $this->userId();
        $mode = ($in['ai_mode'] ?? '') === 'revise' ? 'revise' : 'create';
        $id   = (int) ($in['id'] ?? 0) ?: null;

        $style = '';
        if ($mode === 'create') {
            $ref = (string) ($in['ai_style'] ?? '');
            if ($ref === 'current') {
                $style = (string) ($in['html_body'] ?? '');
            } elseif (ctype_digit($ref)) {
                $style = (string) ((new Nl_campaign_model())->getOne((int) $ref)['html_body'] ?? '');
            }
        }
        // The AI can take a minute or two: release the session so other CRM pages are not blocked meanwhile.
        session_write_close();
        set_time_limit(!empty($in['ai_images']) ? 720 : 360); // AI images add a few minutes

        // Background job: answer the browser at once, then keep working; the page polls ai_status.
        // A big newsletter takes 2–3 minutes — longer than the hosting keeps one request open.
        $job = (string) ($in['ai_job'] ?? '');
        if ($job !== '') {
            if (!preg_match('/^[a-f0-9]{32}$/', $job) || is_file(self::aiJobFile($job))) {
                return $this->json(['ok' => false, 'error' => 'Bad request.']);
            }
            self::aiJobSave($job, ['status' => 'running', 'by' => $by, 'started' => time()]);
            ignore_user_abort(true);
            $this->sendNow(json_encode(['ok' => true, 'pending' => true, 'job' => $job]));
            $out = $this->aiRun($mode, $in, $style, $id, $by);
            self::aiJobSave($job, ['status' => 'done', 'by' => $by, 'started' => time(), 'result' => $out]);
            exit; // the answer was already sent
        }
        return $this->json($this->aiRun($mode, $in, $style, $id, $by));
    }

    private function aiRun(string $mode, array $in, string $style, ?int $id, ?int $by): array
    {
        try {
            $r = (new Nl_ai_model())->generate($mode, (string) ($in['ai_prompt'] ?? ''), $in, $style, $id, $by, !empty($in['ai_images']));
            $r['checks'] = Nl_campaign_model::checks(['subject' => $r['subject'], 'preheader' => $r['preheader'], 'html_body' => $r['html']]
                + array_intersect_key($in, array_flip(['from_name', 'from_email', 'reply_to'])));
            $r['preview'] = Nl_campaign_model::merge($r['html'], Nl_campaign_model::sampleContact());
            $r['usage'] = (new Nl_ai_model())->monthUsage();
        } catch (\Throwable $e) {
            log_message('error', 'Newsletter AI failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        return ['ok' => true] + $r;
    }

    // AJAX (GET): the image library (newest first).
    public function images()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        return $this->json(['ok' => true, 'images' => Nl_image_store::all()]);
    }

    // AJAX (POST multipart, field images[]): upload one or more images to the library.
    public function image_upload()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        if (!$this->isPost()) {
            return $this->json(['ok' => false, 'error' => 'Bad request.']);
        }
        $files = $this->request->getFiles()['images'] ?? [];
        $files = is_array($files) ? $files : [$files];
        $saved = [];
        $errors = [];
        foreach ($files as $f) {
            if (!$f || !$f->isValid()) {
                $errors[] = ($f ? '"' . $f->getClientName() . '": ' . $f->getErrorString() : 'No file received.')
                    . ' (the server allows up to ' . ini_get('upload_max_filesize') . ' per file)';
                continue;
            }
            if (preg_match('/\.zip$/i', (string) $f->getClientName())) {
                set_time_limit(300);
                [$zs, $ze] = Nl_image_store::storeZip($f->getTempName(), (string) $f->getClientName());
                $saved = array_merge($saved, $zs);
                $errors = array_merge($errors, $ze);
                continue;
            }
            $r = Nl_image_store::store($f->getTempName(), (string) $f->getClientName(), (int) $f->getSize());
            if (is_string($r)) {
                $errors[] = $r;
            } else {
                $saved[] = $r;
            }
        }
        if (!$saved && !$errors) {
            $errors[] = 'No image received. The files may be bigger than the server allows (' . ini_get('post_max_size') . ' in total).';
        }
        return $this->json(['ok' => (bool) $saved, 'images' => $saved, 'errors' => $errors, 'error' => implode(' ', $errors)]);
    }

    // AJAX (POST multipart): one piece of a big .zip (sent in pieces so the hosting upload limit never applies).
    public function zip_chunk()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        $f = $this->request->getFile('chunk');
        if (!$this->isPost() || !$f || !$f->isValid()) {
            return $this->json(['ok' => false, 'error' => 'A piece of the upload did not arrive' . ($f ? ': ' . $f->getErrorString() : '') . '.']);
        }
        $err = Nl_zip_import::addChunk((string) $this->request->getPost('upload_id'), (int) $this->request->getPost('index'), $f->getTempName(), (int) $this->userId());
        return $this->json($err === null ? ['ok' => true] : ['ok' => false, 'error' => $err]);
    }

    // AJAX (POST): all pieces arrived — use the zip as images (mode=images) or as a newsletter package (mode=package).
    public function zip_finish()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        $id   = (string) $this->request->getPost('upload_id');
        $name = (string) $this->request->getPost('name') ?: 'upload.zip';
        $zip  = $this->isPost() ? Nl_zip_import::finished($id, (int) $this->userId()) : null;
        if (!$zip) {
            return $this->json(['ok' => false, 'error' => 'Upload not found — try again.']);
        }
        session_write_close();
        set_time_limit(300);
        try {
            if ($this->request->getPost('mode') === 'package') {
                $out = Nl_zip_import::importPackage($zip);
            } else {
                [$saved, $errors] = Nl_image_store::storeZip($zip, $name);
                $out = ['ok' => (bool) $saved, 'images' => $saved, 'errors' => $errors, 'error' => implode(' ', $errors)];
            }
        } catch (\Throwable $e) {
            log_message('error', 'Newsletter zip import failed: ' . $e->getMessage());
            $out = ['ok' => false, 'error' => 'Could not read the zip: ' . $e->getMessage()];
        } finally {
            Nl_zip_import::cleanup($id);
        }
        return $this->json($out);
    }

    // POST (normal form, opens a download): the newsletter on screen as a .zip package.
    public function package_download()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $in = $this->request->getPost();
        $html = (string) ($in['html_body'] ?? '');
        if (!$this->isPost() || trim($html) === '') {
            return redirect()->back()->with('error', 'There is no newsletter HTML to download yet.');
        }
        $name = trim((string) ($in['name'] ?? '')) ?: 'newsletter';
        $zip = Nl_zip_import::buildPackage($html, (string) ($in['subject'] ?? ''), (string) ($in['preheader'] ?? ''), $name);
        $data = (string) file_get_contents($zip);
        @unlink($zip);
        $file = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $name), '_') ?: 'newsletter';
        return $this->response->setHeader('Content-Type', 'application/zip')
            ->setHeader('Content-Disposition', 'attachment; filename="' . substr($file, 0, 60) . '_package.zip"')
            ->setBody($data);
    }

    // AJAX (GET): result of a background AI job — {pending}, {missing} or the normal AI answer.
    public function ai_status($job = null)
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        $job = (string) $job;
        $file = preg_match('/^[a-f0-9]{32}$/', $job) ? self::aiJobFile($job) : '';
        $j = $file !== '' && is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($j) || (int) ($j['by'] ?? 0) !== (int) $this->userId()) {
            return $this->json(['ok' => false, 'missing' => true]);
        }
        if (($j['status'] ?? '') !== 'done') {
            if (time() - (int) $j['started'] > 800) {
                @unlink($file);
                return $this->json(['ok' => false, 'error' => 'The server stopped the AI before it finished. Try a shorter request, or one section at a time.']);
            }
            return $this->json(['ok' => true, 'pending' => true]);
        }
        @unlink($file);
        return $this->json((array) $j['result']);
    }

    private static function aiJobFile(string $job): string
    {
        return WRITEPATH . 'nl_ai_jobs/' . $job . '.json';
    }

    private static function aiJobSave(string $job, array $data): void
    {
        $dir = WRITEPATH . 'nl_ai_jobs/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        foreach (glob($dir . '*.json') ?: [] as $old) { // results nobody picked up
            if (filemtime($old) < time() - 86400) {
                @unlink($old);
            }
        }
        file_put_contents(self::aiJobFile($job), json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX);
    }

    // Sends $body as the complete answer and closes the connection; PHP keeps running after it.
    private function sendNow(string $body): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Length: ' . strlen($body));
        header('Connection: close');
        header('Cache-Control: no-store');
        echo $body;
        flush();
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
    }

    // ── sending ──────────────────────────────────────────────

    // Send / schedule page: choose the audience and time (draft), or follow the progress (after that).
    public function send($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $c = (new Nl_campaign_model())->getOne((int) $id);
        if (!$c) {
            return redirect()->to(base_url('newsletter/campaigns'))->with('error', 'Campaign not found.');
        }
        $Send = new Nl_send_model();
        return view('send_news_latter/campaign_send', [
            'c' => $c,
            'groups' => (new \App\Models\send_news_latter\Nl_group_model())->getAllWithCounts(),
            'checks' => Nl_campaign_model::checks($c),
            'progress' => $Send->progress((int) $c['id']),
            'failures' => $c['status'] === 'draft' ? [] : $Send->failures((int) $c['id']),
            'tz' => Nl_send_model::timezoneLabel(),
        ]);
    }

    public static function cronToken(): string
    {
        return substr(hash_hmac('sha256', 'nl-send-cron', Nl_campaign_model::secret()), 0, 32);
    }

    // AJAX: how many would receive it with this audience.
    public function audience_count()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        $a = Nl_send_model::cleanAudience((array) $this->request->getPost());
        return $this->json(['ok' => true] + (new Nl_send_model())->audienceCount($a));
    }

    // Draft → scheduled (send now or later). Everything is checked again here, not only in the browser.
    public function queue($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $back = redirect()->to(base_url('newsletter/campaigns/send/' . (int) $id));
        if (!$this->isPost()) {
            return $back;
        }
        $c = (new Nl_campaign_model())->getOne((int) $id);
        if (!$c || $c['status'] !== 'draft') {
            return $back->with('error', 'Only a draft can be sent.');
        }
        $errors = array_filter(Nl_campaign_model::checks($c), static fn ($x) => $x[0] === 'error');
        if ($errors) {
            return $back->with('error', 'Fix these first: ' . implode(' ', array_map(static fn ($x) => $x[2], $errors)));
        }
        $a = Nl_send_model::cleanAudience((array) $this->request->getPost());
        if (!$a['all'] && !$a['groups']) {
            return $back->with('error', 'Choose who receives it: all subscribed contacts or at least one list.');
        }
        $when = null;
        if ($this->request->getPost('when') === 'later') {
            $t = strtotime((string) $this->request->getPost('send_at')); // app timezone = Vancouver
            if (!$t || $t < time() + 120) {
                return $back->with('error', 'Choose a send time at least 2 minutes from now.');
            }
            $when = date('Y-m-d H:i:s', $t);
        }
        if (!$this->request->getPost('confirm')) {
            return $back->with('error', 'Please tick the confirmation box.');
        }
        [$ok, $res] = (new Nl_send_model())->queue((int) $id, $a, $when, $this->userId());
        if (!$ok) {
            return $back->with('error', $res);
        }
        log_message('info', 'Newsletter #' . (int) $id . ' queued for ' . $res . ' recipients by user ' . $this->userId() . ($when ? ' for ' . $when : ' (now)'));
        return $back->with('message', $when
            ? 'Scheduled: ' . number_format($res) . ' recipients on ' . date('d M Y, h:i A', strtotime($when)) . ' ' . Nl_send_model::timezoneLabel() . '.'
            : 'Sending started to ' . number_format($res) . ' recipients. It continues in the background — you can close this page.');
    }

    // pause | resume | cancel
    public function control($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/campaigns/send/' . (int) $id));
        }
        [$ok, $msg] = (new Nl_send_model())->control((int) $id, (string) $this->request->getPost('action'));
        log_message('info', 'Newsletter #' . (int) $id . ' ' . $this->request->getPost('action') . ' by user ' . $this->userId() . ': ' . $msg);
        return redirect()->to(base_url('newsletter/campaigns/send/' . (int) $id))->with($ok ? 'message' : 'error', $msg);
    }

    /**
     * Progress for the open page (AJAX). While the page is open it also moves the sending forward
     * (same code and lock as the cron), so it works even before the cron is set up.
     */
    public function progress($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        $id = (int) $id;
        session_write_close();
        $Send = new Nl_send_model();
        $c = (new Nl_campaign_model())->getOne($id);
        if ($c && ($c['status'] === 'sending' || ($c['status'] === 'scheduled' && $c['scheduled_at'] <= date('Y-m-d H:i:s')))) {
            set_time_limit(60);
            $Send->tick($id, 20.0);
            $c = (new Nl_campaign_model())->getOne($id);
        }
        return $this->json(['ok' => true, 'status' => $c['status'] ?? '', 'progress' => $Send->progress($id),
            'delivered' => (int) ($c['delivered'] ?? 0), 'bounces' => (int) ($c['bounces'] ?? 0), 'complaints' => (int) ($c['complaints'] ?? 0),
            'unsubscribes' => (int) ($c['unsubscribes'] ?? 0), 'last_error' => (string) ($c['last_error'] ?? '')]);
    }

    // Add a device or email app to the preview window (AJAX).
    public function add_target()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        if (!$this->isPost()) {
            return $this->json(['ok' => false, 'error' => 'Bad request.']);
        }
        [$ok, $res] = (new Nl_preview_model())->add($this->request->getPost(), $this->userId());
        return $this->json($ok ? ['ok' => true, 'target' => $res] : ['ok' => false, 'error' => $res]);
    }

    // "Add a device": look up the screen size of a device by name (ready-made list first, then AI).
    public function device_size()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        if (!$this->isPost()) {
            return $this->json(['ok' => false, 'error' => 'Bad request.']);
        }
        $name = trim((string) $this->request->getPost('name'));
        // Exact (case / spacing insensitive) match in the ready-made list — instant and free.
        $key = static fn ($s) => preg_replace('/[^a-z0-9]/', '', strtolower($s));
        foreach (Nl_preview_model::DEVICE_PRESETS as $list) {
            foreach ($list as [$n, $w, $h]) {
                if ($key($n) === $key($name) || $key(preg_replace('/\s*\(.*\)$/', '', $n)) === $key($name)) {
                    return $this->json(['ok' => true, 'source' => 'list', 'found' => true, 'name' => $n, 'width' => $w, 'height' => $h,
                        'type' => $w < 600 ? 'phone' : ($w < 1100 ? 'tablet' : 'desktop'), 'confidence' => 'high', 'note' => 'From the ready-made list.']);
                }
            }
        }
        $by = $this->userId();
        session_write_close();
        try {
            return $this->json(['ok' => true, 'source' => 'ai'] + (new Nl_ai_model())->deviceSize($name, $by));
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function delete_target($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        if (!$this->isPost()) {
            return $this->json(['ok' => false, 'error' => 'Bad request.']);
        }
        return $this->json(['ok' => (new Nl_preview_model())->remove((int) $id)]);
    }

    // AI review of the current HTML for Gmail, Yahoo, Apple Mail, Outlook and dark mode (AJAX).
    public function ai_check()
    {
        if (!$this->isAuthorized()) {
            return $this->json(['ok' => false, 'error' => 'Your session has expired. Please log in again.']);
        }
        if (!$this->isPost()) {
            return $this->json(['ok' => false, 'error' => 'Bad request.']);
        }
        $in = $this->request->getPost();
        $by = $this->userId();
        session_write_close(); // the check can take a minute — do not block other CRM pages
        set_time_limit(240);
        try {
            $apps = array_values(array_filter((new Nl_preview_model())->getAll(), static fn ($t) => $t['kind'] === 'app'));
            $r = (new Nl_ai_model())->clientCheck((string) ($in['html_body'] ?? ''), (string) ($in['subject'] ?? ''), (string) ($in['preheader'] ?? ''),
                (int) ($in['id'] ?? 0) ?: null, $by, $apps);
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
        return $this->json(['ok' => true] + $r);
    }

    // Full-page preview in a new tab (saved version), as a sample contact or ?email=.
    public function preview($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $c = (new Nl_campaign_model())->getOne((int) $id);
        if (!$c) {
            return redirect()->to(base_url('newsletter/campaigns'))->with('error', 'Campaign not found.');
        }
        [$contact] = $this->previewContact((string) ($this->request->getGet('email') ?? ''));
        // Own origin, so the preview's HTML cannot run scripts against the CRM.
        return $this->response
            ->setHeader('Content-Security-Policy', "script-src 'none'; form-action 'none'; base-uri 'none'")
            ->setBody(Nl_campaign_model::merge((string) $c['html_body'], $contact));
    }

    // Download the newsletter HTML (spec point 17), tags kept as written.
    public function html($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $c = (new Nl_campaign_model())->getOne((int) $id);
        if (!$c) {
            return redirect()->to(base_url('newsletter/campaigns'))->with('error', 'Campaign not found.');
        }
        $name = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $c['name']), '-') ?: 'newsletter';
        // A download response (not text/html), so nothing — e.g. the dev toolbar — is added to the file.
        return $this->response->download($name . '-' . $c['id'] . '.html', (string) $c['html_body']);
    }

    /** [contact row, "who" label] for previews. */
    private function previewContact(string $email): array
    {
        $email = Nl_contact_model::normalizeEmail($email);
        if ($email !== '') {
            $row = (new Nl_contact_model())->findByEmail($email);
            if ($row) {
                return [$row, 'Showing as ' . $row['email']];
            }
            return [Nl_campaign_model::sampleContact(), $email . ' is not a contact — showing a sample contact'];
        }
        return [Nl_campaign_model::sampleContact(), 'Showing a sample contact (Aman Sharma)'];
    }

    private function isAJAX(): bool
    {
        return strtolower((string) $this->request->getHeaderLine('X-Requested-With')) === 'xmlhttprequest';
    }

    // JSON answer that never fails on a broken character in user / AI text (it becomes U+FFFD).
    private function json(array $data)
    {
        return $this->response->setContentType('application/json')
            ->setBody((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
