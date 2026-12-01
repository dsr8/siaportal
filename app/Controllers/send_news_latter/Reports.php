<?php namespace App\Controllers\send_news_latter;

use App\Models\send_news_latter\Nl_consent_model;
use App\Models\send_news_latter\Nl_report_model;
use App\Models\send_news_latter\Nl_ses_model;

/**
 * Reports:
 *  newsletter/reports                     every sent newsletter with its numbers (point 15)
 *  newsletter/reports/campaign/{id}       one newsletter: delivered, bounces + reasons, spam, opens, clicks, unsubscribes;
 *                                         every number opens the list of people (?show=opened …), CSV export
 *  newsletter/reports/amazon              Amazon SES: daily limit, used, remaining, account health, events link
 *  newsletter/reports/consent             subscribe / unsubscribe report (points 13 + 14)
 */
class Reports extends NlBaseController
{
    public function index()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $R = new Nl_report_model();
        $R->linkEvents();
        return view('send_news_latter/reports_campaigns', ['rows' => $R->campaigns(), 'lastEvent' => $R->lastEvent()]);
    }

    public function campaign($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $R = new Nl_report_model();
        $c = $R->campaign((int) $id);
        if (!$c) {
            return redirect()->to(base_url('newsletter/reports'))->with('error', 'Newsletter not found.');
        }
        $R->linkEvents();
        $show = (string) $this->request->getGet('show');
        $show = isset(Nl_report_model::METRICS[$show]) ? $show : '';
        $per = 50;
        $page = max(1, (int) $this->request->getGet('page'));
        $total = $show ? $R->countPeople((int) $id, $show) : 0;
        return view('send_news_latter/reports_campaign', [
            'c' => $c, 'n' => $R->stats((int) $id), 'bounces' => $R->bounceReasons((int) $id), 'links' => $R->links((int) $id),
            'perDay' => $R->perDay((int) $id), 'show' => $show, 'people' => $show ? $R->people((int) $id, $show, $page, $per) : [],
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)),
        ]);
    }

    public function campaign_export($id = null)
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $R = new Nl_report_model();
        $show = (string) $this->request->getGet('show');
        if (!$R->campaign((int) $id) || !isset(Nl_report_model::METRICS[$show])) {
            return redirect()->to(base_url('newsletter/reports/campaign/' . (int) $id));
        }
        set_time_limit(0);
        $rows = [];
        foreach ($R->people((int) $id, $show, 1, 100000) as $p) {
            $rows[] = [$p['email'], trim($p['first_name'] . ' ' . $p['last_name']), $p['contact_status'], $p['sent_at'], $p['at'], $p['n_events'], str_replace("\n", ' | ', (string) $p['detail'])];
        }
        return $this->csvDownload('newsletter_' . (int) $id . '_' . $show . '.csv', ['Email', 'Name', 'Contact status now', 'Sent at', 'When', 'Count', 'Detail'], $rows);
    }

    public function amazon()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $R = new Nl_report_model();
        return view('send_news_latter/reports_amazon', [
            'h' => (new Nl_ses_model())->getHealth((bool) $this->request->getGet('refresh')),
            'lastEvent' => $R->lastEvent(), 'events7' => $R->eventCounts(7),
            'webhook' => base_url('send_news_latter/webhooks/ses'), 'topic' => trim((string) env('nl.ses.sns_topic_arn', '')),
        ]);
    }

    // ── subscribe / unsubscribe report ──

    private function filters(): array
    {
        $d = static function ($v, $def) {
            return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : $def;
        };
        $from = $d($this->request->getGet('from'), date('Y-m-d', strtotime('-29 days')));
        $to   = $d($this->request->getGet('to'), date('Y-m-d'));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $ev = (string) $this->request->getGet('event');
        return [
            'from' => $from, 'to' => $to,
            'event' => in_array($ev, ['subscribe', 'unsubscribe'], true) ? $ev : '',
            'campaign' => preg_replace('/[^0-9]/', '', (string) $this->request->getGet('campaign')),
            'day' => $d($this->request->getGet('day'), ''),
        ];
    }

    public function consent()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $f = $this->filters();
        $M = new Nl_consent_model();
        $per = 50;
        $page = max(1, (int) $this->request->getGet('page'));
        $total = $M->countList($f);
        return view('send_news_latter/reports', [
            'f' => $f, 'totals' => $M->totals($f['from'], $f['to']), 'byCampaign' => $M->byCampaign($f['from'], $f['to']),
            'byDate' => $M->byDate($f['from'], $f['to']), 'rows' => $M->getList($f, $page, $per),
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'campaigns' => $M->campaignOptions(),
        ]);
    }

    public function export()
    {
        if (!$this->isAuthorized()) {
            return $this->toLogin();
        }
        $f = $this->filters();
        $rows = [];
        (new Nl_consent_model())->eachForExport($f, function ($r) use (&$rows) {
            $rows[] = [
                $r['insert_on'], $r['event'] === 'subscribe' ? 'Subscribed' : 'Unsubscribed', $r['email'],
                trim($r['first_name'] . ' ' . $r['last_name']),
                $r['event'] === 'unsubscribe' ? ($r['campaign_id'] ? ($r['campaign_name'] ?: '#' . $r['campaign_id']) : 'General') : '',
                Nl_consent_model::CHANNELS[$r['channel']] ?? $r['channel'], $r['reason'], $r['client_mail'], $r['team_mail'],
            ];
        });
        return $this->csvDownload('newsletter_subscribe_unsubscribe_' . $f['from'] . '_' . $f['to'] . '.csv',
            ['Date', 'Action', 'Email', 'Name', 'Newsletter', 'How', 'Reason', 'Email to person', 'Email to team'], $rows);
    }
}
