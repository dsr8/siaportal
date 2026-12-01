<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

/**
 * Subscribe / unsubscribe log (points 13 + 14). One row each time a person THEMSELVES changes their status
 * for real — never for "already unsubscribed", so one action = one row = one set of emails.
 *  - campaign_id: the newsletter whose own unsubscribe link was used; NULL = "General" (website form,
 *    unsubscribe page …). A General unsubscribe is never guessed onto a campaign.
 *  - Uploads, CRM sync and manual edits by the team are not logged here (the person did not act).
 * The emails (client confirmation + team notification) are sent from this log by Nl_consent_notify.
 */
class Nl_consent_model extends Model
{
    protected $table      = 'tbl_nl_consent_event';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    public const CHANNELS = [
        'email_link'       => 'Unsubscribe link in the newsletter',
        'one_click'        => 'One-click unsubscribe (Gmail / Outlook / Apple Mail button)',
        'mail_app'         => 'Unsubscribe via the email app (Amazon)',
        'website_form'     => 'Website form',
        'unsubscribe_page' => 'Unsubscribe page (confirmed by email)',
        'email_confirm'    => 'Subscribed again by clicking the email link',
    ];

    public function log(string $event, ?int $contactId, string $email, ?int $campaignId, string $channel, ?string $reason, ?string $oldStatus, bool $notify = true, ?string $when = null): int
    {
        $this->db->table($this->table)->insert([
            'event' => $event, 'contact_id' => $contactId, 'email' => mb_substr(Nl_contact_model::normalizeEmail($email), 0, 191),
            'campaign_id' => $campaignId ?: null, 'channel' => mb_substr($channel, 0, 30),
            'reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null,
            'old_status' => $oldStatus, 'notify' => $notify ? 1 : 0,
            'client_mail' => $notify ? null : 'skipped', 'team_mail' => $notify ? null : 'skipped',
            'insert_on' => $when && strtotime($when) ? date('Y-m-d H:i:s', strtotime($when)) : date('Y-m-d H:i:s'), // old record: its own date
        ]);
        return (int) $this->db->insertID();
    }

    // ── emails ──

    /** Events whose emails are not sent yet (at most 3 tries). */
    public function pendingMail(int $limit): array
    {
        return $this->db->table($this->table . ' e')
            ->select('e.*, c.first_name, c.last_name, c.source AS contact_source, k.name AS campaign_name, k.subject AS campaign_subject')
            ->join('tbl_nl_contact c', 'c.id = e.contact_id', 'left')
            ->join('tbl_nl_campaign k', 'k.id = e.campaign_id', 'left')
            ->where('e.notify', 1)->where('e.mail_tries <', 3)
            ->groupStart()->where('e.client_mail', null)->orWhere('e.team_mail', null)->orWhere('e.client_mail', 'failed')->orWhere('e.team_mail', 'failed')->groupEnd()
            ->orderBy('e.id', 'asc')->limit($limit)->get()->getResultArray();
    }

    /** Takes one event for mailing (so two runs at the same moment never both send it). */
    public function claimMail(int $id): bool
    {
        $this->db->query('UPDATE ' . $this->table . ' SET mail_tries = mail_tries + 1 WHERE id = ? AND mail_tries < 3', [$id]);
        return $this->db->affectedRows() > 0;
    }

    public function setMail(int $id, ?string $client, ?string $team): void
    {
        $upd = [];
        if ($client !== null) {
            $upd['client_mail'] = $client;
        }
        if ($team !== null) {
            $upd['team_mail'] = $team;
        }
        if ($upd) {
            $this->db->table($this->table)->where('id', $id)->update($upd);
        }
    }

    /** True when this person already got the same kind of email in the last $minutes (double-click guard). */
    public function recentlyMailed(string $email, string $event, int $exceptId, int $minutes = 10): bool
    {
        return $this->db->table($this->table)->where('email', $email)->where('event', $event)->where('id !=', $exceptId)
            ->where('client_mail', 'sent')->where('insert_on >=', date('Y-m-d H:i:s', time() - $minutes * 60))->countAllResults() > 0;
    }

    /** Today's totals for the team email ("3rd unsubscribe today"). */
    public function countToday(string $event): int
    {
        return $this->db->table($this->table)->where('event', $event)->where('insert_on >=', date('Y-m-d 00:00:00'))->countAllResults();
    }

    // ── report ──

    private function range($b, string $from, string $to, string $alias = '')
    {
        return $b->where($alias . 'insert_on >=', $from . ' 00:00:00')->where($alias . 'insert_on <=', $to . ' 23:59:59');
    }

    public function totals(string $from, string $to): array
    {
        $r = $this->range($this->db->table($this->table), $from, $to)
            ->select("SUM(event = 'unsubscribe') AS unsub, SUM(event = 'unsubscribe' AND campaign_id IS NOT NULL) AS unsub_campaign,
                      SUM(event = 'unsubscribe' AND campaign_id IS NULL) AS unsub_general, SUM(event = 'subscribe') AS sub", false)
            ->get()->getRowArray();
        return array_map('intval', $r ?: []);
    }

    /** Unsubscribes per newsletter (+ one "General" row, campaign_id 0), with how many it was sent to. */
    public function byCampaign(string $from, string $to): array
    {
        $rows = $this->range($this->db->table($this->table . ' e'), $from, $to, 'e.')
            ->select('COALESCE(e.campaign_id, 0) AS campaign_id, k.name, k.subject, k.sent_count, k.send_started_at, COUNT(*) AS unsubscribes, MAX(e.insert_on) AS last_at')
            ->join('tbl_nl_campaign k', 'k.id = e.campaign_id', 'left')
            ->where('e.event', 'unsubscribe')->groupBy('COALESCE(e.campaign_id, 0), k.name, k.subject, k.sent_count, k.send_started_at')
            ->orderBy('unsubscribes', 'desc')->get()->getResultArray();
        return $rows;
    }

    /** Per day: unsubscribes from newsletters, General unsubscribes, subscribes. Newest day first. */
    public function byDate(string $from, string $to): array
    {
        return $this->range($this->db->table($this->table), $from, $to)
            ->select("DATE(insert_on) AS day, SUM(event = 'unsubscribe' AND campaign_id IS NOT NULL) AS unsub_campaign,
                      SUM(event = 'unsubscribe' AND campaign_id IS NULL) AS unsub_general, SUM(event = 'subscribe') AS sub", false)
            ->groupBy('DATE(insert_on)')->orderBy('day', 'desc')->get()->getResultArray();
    }

    // $f: from, to, event (subscribe|unsubscribe|''), campaign ('' all, '0' General, id), day (Y-m-d)
    private function listQuery(array $f)
    {
        $b = $this->range($this->db->table($this->table . ' e'), $f['from'], $f['to'], 'e.');
        if (in_array($f['event'], ['subscribe', 'unsubscribe'], true)) {
            $b->where('e.event', $f['event']);
        }
        if ($f['campaign'] === '0') {
            $b->where('e.campaign_id', null);
        } elseif ($f['campaign'] !== '' && ctype_digit($f['campaign'])) {
            $b->where('e.campaign_id', (int) $f['campaign']);
        }
        if (!empty($f['day']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['day'])) {
            $b->where('e.insert_on >=', $f['day'] . ' 00:00:00')->where('e.insert_on <=', $f['day'] . ' 23:59:59');
        }
        return $b;
    }

    public function countList(array $f): int
    {
        return $this->listQuery($f)->countAllResults();
    }

    public function getList(array $f, int $page, int $per): array
    {
        return $this->listQuery($f)->select('e.*, k.name AS campaign_name, c.first_name, c.last_name, c.status AS contact_status')
            ->join('tbl_nl_campaign k', 'k.id = e.campaign_id', 'left')->join('tbl_nl_contact c', 'c.id = e.contact_id', 'left')
            ->orderBy('e.id', 'desc')->limit($per, ($page - 1) * $per)->get()->getResultArray();
    }

    public function eachForExport(array $f, callable $fn): void
    {
        $rows = $this->listQuery($f)->select('e.*, k.name AS campaign_name, c.first_name, c.last_name')
            ->join('tbl_nl_campaign k', 'k.id = e.campaign_id', 'left')->join('tbl_nl_contact c', 'c.id = e.contact_id', 'left')
            ->orderBy('e.id', 'desc')->limit(50000)->get()->getResultArray();
        foreach ($rows as $r) {
            $fn($r);
        }
    }

    public function campaignOptions(): array
    {
        return $this->db->table('tbl_nl_campaign')->select('id, name')->where('status !=', 'draft')->orderBy('id', 'desc')->get()->getResultArray();
    }
}
