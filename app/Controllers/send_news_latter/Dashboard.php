<?php namespace App\Controllers\send_news_latter;

use App\Models\send_news_latter\Nl_campaign_model;
use App\Models\send_news_latter\Nl_contact_model;
use App\Models\send_news_latter\Nl_group_model;
use App\Models\send_news_latter\Nl_import_model;
use App\Models\send_news_latter\Nl_ses_model;
use App\Models\send_news_latter\Nl_sync_model;

class Dashboard extends NlBaseController
{
    public function index()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }

        $Contact = new Nl_contact_model();
        $Group   = new Nl_group_model();
        $Import  = new Nl_import_model();

        return view('send_news_latter/dashboard', [
            'counts'    => $Contact->getStatusCounts(),
            'new30'     => $Contact->countNewSince(30),
            'campaigns' => (new Nl_campaign_model())->getLastSent(3),
            'ses'       => (new Nl_ses_model())->getActivity($this->request->getGet('refresh') === '1'),
            'groups'    => $Group->getAllWithCounts(),
            'imports'   => $Import->getRecent(5),
            'sync'      => (new Nl_sync_model())->getSummary(),
        ]);
    }
}
