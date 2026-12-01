<?php namespace App\Controllers\send_news_latter;

use App\Models\send_news_latter\Nl_group_model;
use App\Models\send_news_latter\Nl_import_model;

class Groups extends NlBaseController
{
    public function index()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        return view('send_news_latter/groups', [
            'groups' => (new Nl_group_model())->getAllWithCounts(),
        ]);
    }

    public function save()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/groups'));
        }
        $id = (int) ($this->request->getPost('id') ?? 0) ?: null;
        [$ok, $msg] = (new Nl_group_model())->saveGroup($id, (string) $this->request->getPost('name'), $this->request->getPost('description'), $this->userId());

        return redirect()->to(base_url('newsletter/groups'))->with($ok ? 'message' : 'error', $ok ? 'List saved.' : $msg);
    }

    // Every email someone tried to put into this list again (already in it, or twice in one file).
    public function duplicates($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $group = (new Nl_group_model())->getOne((int) $id);
        if (!$group) {
            return redirect()->to(base_url('newsletter/groups'))->with('error', 'List not found.');
        }
        $Import = new Nl_import_model();
        $q = trim((string) $this->request->getGet('q'));

        if ($this->request->getGet('download')) {
            set_time_limit(0);
            $rows = [];
            foreach ($Import->getListDuplicates((int) $id, $q, 1, 1000000) as $d) {
                $rows[] = [$d['email'], $d['tries'], $d['in_list'], $d['in_file'], $d['first_try'], $d['last_try'], $d['import_ids']];
            }
            $file = 'list_' . preg_replace('/[^a-z0-9]+/i', '_', $group['name']) . '_duplicate_tries.csv';
            return $this->csvDownload($file, ['Email', 'Times tried', 'Already in list', 'Repeated in a file', 'First try', 'Last try', 'Upload #'], $rows);
        }

        $perPage = 50;
        [$emails, $tries] = $Import->countListDuplicates((int) $id, $q);
        $pages = max(1, (int) ceil($emails / $perPage));
        $page  = max(1, min($pages, (int) ($this->request->getGet('page') ?? 1)));

        return view('send_news_latter/group_duplicates', [
            'group'  => $group,
            'rows'   => $Import->getListDuplicates((int) $id, $q, $page, $perPage),
            'emails' => $emails,
            'tries'  => $tries,
            'q'      => $q,
            'page'   => $page,
            'pages'  => $pages,
        ]);
    }

    // Default list: pre-selected for CRM sync (button + cron) and on the send page.
    public function set_default($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/groups'));
        }
        $ok = (new Nl_group_model())->setDefault((int) $id);
        return redirect()->to(base_url('newsletter/groups'))->with($ok ? 'message' : 'error', $ok ? 'Default list changed.' : 'List not found.');
    }

    public function delete($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('newsletter/groups'));
        }
        $ok = (new Nl_group_model())->deleteGroup((int) $id);
        return redirect()->to(base_url('newsletter/groups'))->with($ok ? 'message' : 'error', $ok ? 'List deleted. Its contacts were kept.' : 'List not found.');
    }
}
