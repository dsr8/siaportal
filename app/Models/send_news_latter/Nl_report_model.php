<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

/**
 * Newsletter performance from Amazon SES events (point 15). Source of truth:
 *  tbl_nl_send        one row per person a newsletter was sent to (ses_message_id = Amazon's id of that email)
 *  tbl_nl_ses_event   Amazon's events for that email: delivery, bounce, complaint, open, click …
 *  tbl_nl_consent_event  unsubscribes counted on the newsletter (its own unsubscribe link)
 * All "people" numbers are unique per recipient: 3 opens by one person = 1 opened (+ 3 opens in total).
 */
class Nl_report_model extends Model
{
    protected $table = 'tbl_nl_send';
    protected $returnType = 'array';

    // metric => label (the clickable numbers; the people list uses the same keys)
    public const METRICS = [
        'sent'        => 'Sent',
        'delivered'   => 'Delivered',
        'opened'      => 'Opened',
        'clicked'     => 'Clicked',
        'bounced'     => 'Bounced',
        'hard'        => 'Hard bounce',
        'soft'        => 'Soft bounce',
        'complained'  => 'Spam reports',
        'unsubscribed'=> 'Unsubscribed',
        'waiting'     => 'No answer from Amazon yet',
        'failed'      => 'Not sent (error)',
        'skipped'     => 'Skipped',
    ];

    /** Events that arrived before their newsletter id was known (older code / backfill): link them now. */
    public function linkEvents(): void
    {
        $this->db->query('UPDATE tbl_nl_ses_event e JOIN tbl_nl_send s ON s.ses_message_id = e.ses_message_id
                          SET e.campaign_id = s.campaign_id WHERE e.campaign_id IS NULL AND e.ses_message_id IS NOT NULL');
    }

    /** Newsletters that were sent (or are sending), newest first, with their numbers. */
    public function campaigns(int $limit = 100): array
    {
        $rows = $this->db->table('tbl_nl_campaign')->select('id, name, subject, status, send_started_at, sent_at, recipients, sent_count, failed_count, skipped_count')
            ->whereIn('status', ['sending', 'paused', 'sent', 'cancelled', 'scheduled'])->orderBy('COALESCE(send_started_at, scheduled_at, insert_on)', 'desc', false)
            ->limit($limit)->get()->getResultArray();
        if (!$rows) {
            return [];
        }
        $ids = array_map('intval', array_column($rows, 'id'));
        $ev = [];
        foreach ($this->db->table('tbl_nl_ses_event')->select("campaign_id, event_type, SUM(bounce_type = 'Permanent') AS hard, COUNT(DISTINCT ses_message_id) AS people", false)
                     ->whereIn('campaign_id', $ids)->whereIn('event_type', ['delivery', 'bounce', 'complaint', 'open', 'click'])
                     ->groupBy('campaign_id, event_type')->get()->getResultArray() as $e) {
            $ev[(int) $e['campaign_id']][$e['event_type']] = (int) $e['people'];
        }
        $un = array_column($this->db->table('tbl_nl_consent_event')->select('campaign_id, COUNT(*) AS n')->where('event', 'unsubscribe')
            ->whereIn('campaign_id', $ids)->groupBy('campaign_id')->get()->getResultArray(), 'n', 'campaign_id');
        $sent = array_column($this->db->table('tbl_nl_send')->select("campaign_id, SUM(status = 'sent') AS n", false)->whereIn('campaign_id', $ids)
            ->groupBy('campaign_id')->get()->getResultArray(), 'n', 'campaign_id');
        foreach ($rows as &$r) {
            $id = (int) $r['id'];
            $r['n'] = [
                'sent' => (int) ($sent[$id] ?? 0), 'delivered' => $ev[$id]['delivery'] ?? 0, 'bounced' => $ev[$id]['bounce'] ?? 0,
                'complained' => $ev[$id]['complaint'] ?? 0, 'opened' => $ev[$id]['open'] ?? 0, 'clicked' => $ev[$id]['click'] ?? 0,
                'unsubscribed' => (int) ($un[$id] ?? 0),
            ];
        }
        return $rows;
    }

    /** Every number of one newsletter (people + totals). */
    public function stats(int $campaignId): array
    {
        $s = $this->db->table('tbl_nl_send')->select("COUNT(*) AS total, SUM(status = 'sent') AS sent, SUM(status = 'failed') AS failed,
                SUM(status = 'skipped') AS skipped, SUM(status = 'queued') AS queued", false)->where('campaign_id', $campaignId)->get()->getRowArray();
        $n = array_map('intval', $s ?: []);
        $e = $this->db->query("SELECT
                COUNT(DISTINCT CASE WHEN event_type = 'delivery' THEN ses_message_id END) AS delivered,
                COUNT(DISTINCT CASE WHEN event_type = 'bounce' THEN ses_message_id END) AS bounced,
                COUNT(DISTINCT CASE WHEN event_type = 'bounce' AND bounce_type = 'Permanent' THEN ses_message_id END) AS hard,
                COUNT(DISTINCT CASE WHEN event_type = 'complaint' THEN ses_message_id END) AS complained,
                COUNT(DISTINCT CASE WHEN event_type = 'open' THEN ses_message_id END) AS opened,
                COUNT(DISTINCT CASE WHEN event_type = 'click' THEN ses_message_id END) AS clicked,
                SUM(event_type = 'open') AS opens_total, SUM(event_type = 'click') AS clicks_total,
                MAX(insert_on) AS last_event
            FROM tbl_nl_ses_event WHERE campaign_id = ?", [$campaignId])->getRowArray() ?: [];
        foreach ($e as $k => $v) {
            $n[$k] = $k === 'last_event' ? $v : (int) $v;
        }
        $n['soft'] = max(0, ($n['bounced'] ?? 0) - ($n['hard'] ?? 0));
        $n['unsubscribed'] = $this->db->table('tbl_nl_consent_event')->where('event', 'unsubscribe')->where('campaign_id', $campaignId)->countAllResults();
        $n['waiting'] = $this->countPeople($campaignId, 'waiting');
        return $n;
    }

    /** Bounce reasons: type, sub-type, Amazon's text — with how many people. */
    public function bounceReasons(int $campaignId): array
    {
        return $this->db->table('tbl_nl_ses_event')->select('bounce_type, bounce_subtype, COUNT(DISTINCT ses_message_id) AS people, MAX(reason) AS example')
            ->where('campaign_id', $campaignId)->where('event_type', 'bounce')->groupBy('bounce_type, bounce_subtype')
            ->orderBy('people', 'desc')->get()->getResultArray();
    }

    /** Clicked links: total clicks and how many people. */
    public function links(int $campaignId): array
    {
        return $this->db->table('tbl_nl_ses_event')->select('reason AS link, COUNT(*) AS clicks, COUNT(DISTINCT ses_message_id) AS people')
            ->where('campaign_id', $campaignId)->where('event_type', 'click')->groupBy('reason')->orderBy('clicks', 'desc')->limit(100)->get()->getResultArray();
    }

    /** Opens and clicks per day (first 30 days after sending). */
    public function perDay(int $campaignId): array
    {
        return $this->db->table('tbl_nl_ses_event')->select("DATE(COALESCE(occurred_at, insert_on)) AS day, SUM(event_type = 'open') AS opens, SUM(event_type = 'click') AS clicks", false)
            ->where('campaign_id', $campaignId)->whereIn('event_type', ['open', 'click'])
            ->groupBy('DATE(COALESCE(occurred_at, insert_on))')->orderBy('day', 'asc')->limit(30)->get()->getResultArray();
    }

    // ── people behind each number ──

    private function exists(string $type, string $extra = ''): string
    {
        return "EXISTS (SELECT 1 FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = '{$type}'{$extra})";
    }

    private function peopleWhere(string $metric): ?string
    {
        switch ($metric) {
            case 'sent':       return "s.status = 'sent'";
            case 'delivered':  return $this->exists('delivery');
            case 'opened':     return $this->exists('open');
            case 'clicked':    return $this->exists('click');
            case 'bounced':    return $this->exists('bounce');
            case 'hard':       return $this->exists('bounce', " AND e.bounce_type = 'Permanent'");
            case 'soft':       return $this->exists('bounce') . ' AND NOT ' . $this->exists('bounce', " AND e.bounce_type = 'Permanent'");
            case 'complained': return $this->exists('complaint');
            case 'unsubscribed': return "EXISTS (SELECT 1 FROM tbl_nl_consent_event u WHERE u.campaign_id = s.campaign_id AND u.contact_id = s.contact_id AND u.event = 'unsubscribe')";
            case 'waiting':    return "s.status = 'sent' AND s.ses_message_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type IN ('delivery','bounce','complaint','reject'))";
            case 'failed':     return "s.status = 'failed'";
            case 'skipped':    return "s.status = 'skipped'";
        }
        return null;
    }

    public function countPeople(int $campaignId, string $metric): int
    {
        $w = $this->peopleWhere($metric);
        return $w ? (int) $this->db->query("SELECT COUNT(*) AS n FROM tbl_nl_send s WHERE s.campaign_id = ? AND {$w}", [$campaignId])->getRow()->n : 0;
    }

    /** People for one number, with the detail that matters for it (bounce reason, links clicked, open count …). */
    public function people(int $campaignId, string $metric, int $page, int $per): array
    {
        $w = $this->peopleWhere($metric);
        if (!$w) {
            return [];
        }
        $detail = [
            'opened'  => "(SELECT COUNT(*) FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'open') AS n_events,
                          (SELECT MIN(COALESCE(e.occurred_at, e.insert_on)) FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'open') AS at,
                          (SELECT MAX(e.reason) FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'open') AS detail",
            'clicked' => "(SELECT COUNT(*) FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'click') AS n_events,
                          (SELECT MIN(COALESCE(e.occurred_at, e.insert_on)) FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'click') AS at,
                          (SELECT GROUP_CONCAT(DISTINCT e.reason SEPARATOR '\n') FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'click') AS detail",
            'delivered' => "(SELECT MIN(COALESCE(e.occurred_at, e.insert_on)) FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'delivery') AS at, NULL AS detail, NULL AS n_events",
            'complained' => "(SELECT MIN(COALESCE(e.occurred_at, e.insert_on)) FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'complaint') AS at,
                          (SELECT MAX(e.bounce_subtype) FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'complaint') AS detail, NULL AS n_events",
            'unsubscribed' => "(SELECT MIN(u.insert_on) FROM tbl_nl_consent_event u WHERE u.campaign_id = s.campaign_id AND u.contact_id = s.contact_id AND u.event = 'unsubscribe') AS at,
                          (SELECT MAX(u.channel) FROM tbl_nl_consent_event u WHERE u.campaign_id = s.campaign_id AND u.contact_id = s.contact_id AND u.event = 'unsubscribe') AS detail, NULL AS n_events",
        ];
        $bounce = "(SELECT MIN(COALESCE(e.occurred_at, e.insert_on)) FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'bounce') AS at,
                   (SELECT MAX(CONCAT(IFNULL(e.bounce_type,''), ' / ', IFNULL(e.bounce_subtype,''), ' — ', IFNULL(e.reason,''))) FROM tbl_nl_ses_event e WHERE e.ses_message_id = s.ses_message_id AND e.event_type = 'bounce') AS detail, NULL AS n_events";
        $sel = $detail[$metric] ?? (in_array($metric, ['bounced', 'hard', 'soft'], true) ? $bounce : 's.sent_at AS at, s.error AS detail, NULL AS n_events');
        $sql = "SELECT s.id, s.contact_id, s.email, s.status, s.sent_at, s.error, c.first_name, c.last_name, c.status AS contact_status, {$sel}
                FROM tbl_nl_send s LEFT JOIN tbl_nl_contact c ON c.id = s.contact_id
                WHERE s.campaign_id = ? AND {$w} ORDER BY s.id ASC LIMIT " . (int) $per . ' OFFSET ' . (int) (($page - 1) * $per);
        return $this->db->query($sql, [$campaignId])->getResultArray();
    }

    /** Last event Amazon sent us (any newsletter) — shows whether the SNS link works. */
    public function lastEvent(): ?array
    {
        return $this->db->table('tbl_nl_ses_event')->select('event_type, email, insert_on')->orderBy('id', 'desc')->limit(1)->get()->getRowArray() ?: null;
    }

    public function eventCounts(int $days): array
    {
        return array_column($this->db->table('tbl_nl_ses_event')->select('event_type, COUNT(*) AS n')
            ->where('insert_on >=', date('Y-m-d H:i:s', strtotime('-' . $days . ' days')))->groupBy('event_type')->get()->getResultArray(), 'n', 'event_type');
    }

    public function campaign(int $id): ?array
    {
        return $this->db->table('tbl_nl_campaign')->where('id', $id)->get()->getRowArray() ?: null;
    }
}
