<?php namespace App\Controllers\send_news_latter;

use App\Models\send_news_latter\Nl_campaign_model;
use App\Models\send_news_latter\Nl_contact_model;
use App\Models\send_news_latter\Nl_report_model;

class Dashboard extends NlBaseController
{
    public function index()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }

        $Rep = new Nl_report_model();
        $Rep->linkEvents(); // Amazon events that came in before their newsletter id was known
        return view('send_news_latter/dashboard', [
            'counts'     => (new Nl_contact_model())->getStatusCounts(),
            'campaigns'  => $Rep->campaigns(5), // same numbers as Reports → Newsletters
            'campCounts' => (new Nl_campaign_model())->getStatusCounts(),
        ]);
    }
}
