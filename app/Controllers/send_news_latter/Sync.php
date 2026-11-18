<?php namespace App\Controllers\send_news_latter;

use App\Models\send_news_latter\Nl_sync_model;

// Automatic contact sync from the CRM "Download email" lists (see Nl_sync_model).
class Sync extends NlBaseController
{
    // Secret token for the cPanel curl cron (same pattern as Invitation::cron_daily).
    private const CRON_TOKEN = 'SIA_NEWSLETTER_SYNC_CRON';

    public function index()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        return view('send_news_latter/sync', [
            'sources'  => (new Nl_sync_model())->getStates(),
            'cronUrl'  => base_url('send_news_latter/sync/cron') . '?token=' . self::CRON_TOKEN,
        ]);
    }

    // First-time choice for one source: from_now | load_existing.
    public function start()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('send_news_latter/sync'));
        }
        $ok = (new Nl_sync_model())->startSource((string) $this->request->getPost('source_key'), (string) $this->request->getPost('mode'));
        return redirect()->to(base_url('send_news_latter/sync'))
            ->with($ok ? 'message' : 'error', $ok ? 'Sync started for this list. Click "Run sync now" or wait for the cron.' : 'Could not start sync for this list.');
    }

    // A list started "from now" can still load its older records later.
    public function load_existing()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('send_news_latter/sync'));
        }
        $ok = (new Nl_sync_model())->loadExistingLater((string) $this->request->getPost('source_key'));
        return redirect()->to(base_url('send_news_latter/sync'))
            ->with($ok ? 'message' : 'error', $ok
                ? 'Existing records will be loaded on the next run. Click "Run sync now" or wait for the cron.'
                : 'Could not switch this list. A sync may be running — try again in a minute.');
    }

    public function run()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('send_news_latter/sync'));
        }
        set_time_limit(0);
        $res = (new Nl_sync_model())->runAll($this->userId());
        if (!empty($res['_locked'])) {
            return redirect()->to(base_url('send_news_latter/sync'))->with('error', 'A sync is already running. Try again in a minute.');
        }
        $back = redirect()->to(base_url('send_news_latter/sync'));
        if (empty($res)) {
            return $back->with('error', 'No list is started yet. Click "Start from now" or "Load existing too" on a list first.');
        }
        $added   = array_sum(array_column($res, 'added'));
        $updated = array_sum(array_column($res, 'updated'));
        $failed  = count(array_filter($res, static function ($r) { return empty($r['ok']); }));
        if ($failed) {
            return $back->with('error', "Sync finished with {$failed} failed list(s). See the error column.");
        }
        if ($added === 0 && $updated === 0) {
            return $back->with('message', 'Everything is up to date — no new CRM records since the last run (' . count($res) . ' list(s) checked).');
        }
        return $back->with('message', 'Sync finished. ' . number_format($added) . ' new contact(s) added'
            . ($updated ? ', ' . number_format($updated) . ' updated' : '') . '.');
    }

    // cPanel cron: curl -s "https://.../send_news_latter/sync/cron?token=..."
    public function cron()
    {
        if ($this->request->getGet('token') !== self::CRON_TOKEN) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }
        set_time_limit(0);
        $res = (new Nl_sync_model())->runAll(null);
        return $this->response->setJSON($res);
    }
}
