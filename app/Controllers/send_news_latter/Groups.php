<?php namespace App\Controllers\send_news_latter;

use App\Models\send_news_latter\Nl_group_model;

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
            return redirect()->to(base_url('send_news_latter/groups'));
        }
        $id = (int) ($this->request->getPost('id') ?? 0) ?: null;
        [$ok, $msg] = (new Nl_group_model())->saveGroup($id, (string) $this->request->getPost('name'), $this->request->getPost('description'));

        return redirect()->to(base_url('send_news_latter/groups'))->with($ok ? 'message' : 'error', $ok ? 'Group saved.' : $msg);
    }

    public function delete($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        if (!$this->isPost()) {
            return redirect()->to(base_url('send_news_latter/groups'));
        }
        $ok = (new Nl_group_model())->deleteGroup((int) $id);
        return redirect()->to(base_url('send_news_latter/groups'))->with($ok ? 'message' : 'error', $ok ? 'Group deleted. Its contacts were kept.' : 'Group not found.');
    }
}
