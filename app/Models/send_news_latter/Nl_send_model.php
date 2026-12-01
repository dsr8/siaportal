<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

/**
 * Sending a newsletter (spec points 9 and 11).
 *
 * Audience  {all: bool, groups: [ids], exclude: [ids]} — only "Subscribed" contacts are ever eligible
 *           (CRM contacts are Not subscribed: being in the CRM is not consent). A contact in several
 *           chosen lists gets the email once; anyone in an excluded list is left out.
 * Queue     queue() copies the eligible contacts into tbl_nl_send. UNIQUE(campaign_id, contact_id)
 *           makes a second email to the same person impossible, even if queue() ran twice.
 * Sending   tick() — called every minute by cron (and by the open progress page as a fallback) —
 *           sends the next queued rows within the SES rate limit, under one MySQL lock so two runs
 *           never send at once. Right before each email the contact's status is read again, so someone
 *           who unsubscribed after the campaign was queued is skipped (spec 12). Temporary SES errors
 *           are retried 3 times; a full SES rate stops the run and continues next minute.
 */
class Nl_send_model extends Model
{
    protected $table      = 'tbl_nl_send';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    private const LOCK        = 'nl_campaign_send';
    private const MAX_TRIES   = 3;
    private const TIMEZONE_LABEL = 'Pacific Time (Vancouver)';

    public static function timezoneLabel(): string
    {
        return self::TIMEZONE_LABEL;
    }

    // ── audience ─────────────────────────────────────────────

    public static function cleanAudience(array $in): array
    {
        $ids = static fn ($v) => array_values(array_unique(array_filter(array_map('intval', (array) $v))));
        return ['all' => !empty($in['all']), 'groups' => $ids($in['groups'] ?? []), 'exclude' => $ids($in['exclude'] ?? [])];
    }

    /** SQL (and binds) selecting the contact ids of the base audience — before status / exclusion filters. */
    private function baseSql(array $a): array
    {
        if ($a['all']) {
            return ['SELECT c.id FROM tbl_nl_contact c', []];
        }
        if (!$a['groups']) {
            return ['SELECT c.id FROM tbl_nl_contact c WHERE 1 = 0', []];
        }
        $in = implode(',', array_fill(0, count($a['groups']), '?'));
        return ["SELECT DISTINCT c.id FROM tbl_nl_contact c JOIN tbl_nl_contact_group g ON g.contact_id = c.id AND g.group_id IN ($in)", $a['groups']];
    }

    private function excludeSql(array $a): array
    {
        if (!$a['exclude']) {
            return ['', []];
        }
        $in = implode(',', array_fill(0, count($a['exclude']), '?'));
        return [" AND c.id NOT IN (SELECT x.contact_id FROM tbl_nl_contact_group x WHERE x.group_id IN ($in))", $a['exclude']];
    }

    /** Who would get it: eligible + why the others are left out. */
    public function audienceCount(array $a): array
    {
        [$base, $b1] = $this->baseSql($a);
        [$ex, $b2] = $this->excludeSql($a);
        $row = $this->db->query("SELECT COUNT(*) AS total,
                SUM(c.status = 'subscribed') AS subscribed,
                SUM(c.status IN ('unsubscribed', 'hard_bounced', 'complained')) AS blocked,
                SUM(c.status NOT IN ('subscribed', 'unsubscribed', 'hard_bounced', 'complained')) AS no_consent
            FROM tbl_nl_contact c WHERE c.id IN ($base)", $b1)->getRowArray();
        $eligible = (int) $this->db->query("SELECT COUNT(*) AS n FROM tbl_nl_contact c WHERE c.id IN ($base) AND c.status = 'subscribed'" . $ex, array_merge($b1, $b2))->getRow()->n;
        return [
            'total' => (int) $row['total'], 'eligible' => $eligible, 'excluded_lists' => (int) $row['subscribed'] - $eligible,
            'no_consent' => (int) $row['no_consent'], 'blocked' => (int) $row['blocked'],
        ];
    }

    // ── queue / control ──────────────────────────────────────

    /**
     * Draft → scheduled: copies the eligible contacts into the queue. Returns [true, queued count] or [false, message].
     * $when: 'Y-m-d H:i:s' in the app timezone, or null = now.
     */
    public function queue(int $campaignId, array $a, ?string $when, ?int $by): array
    {
        $this->db->transBegin();
        $c = $this->db->query('SELECT * FROM tbl_nl_campaign WHERE id = ? FOR UPDATE', [$campaignId])->getRowArray();
        if (!$c || $c['status'] !== 'draft') {
            $this->db->transRollback();
            return [false, 'This newsletter is no longer a draft — it was already scheduled or sent.'];
        }
        [$base, $b1] = $this->baseSql($a);
        [$ex, $b2] = $this->excludeSql($a);
        $now = date('Y-m-d H:i:s');
        $this->db->query("INSERT IGNORE INTO tbl_nl_send (campaign_id, contact_id, email, status, insert_on)
            SELECT ?, c.id, c.email, 'queued', ? FROM tbl_nl_contact c WHERE c.id IN ($base) AND c.status = 'subscribed'" . $ex,
            array_merge([$campaignId, $now], $b1, $b2));
        $n = (int) $this->db->table($this->table)->where('campaign_id', $campaignId)->countAllResults();
        if ($n === 0) {
            $this->db->transRollback();
            return [false, 'Nobody to send to: the chosen audience has no Subscribed contacts.'];
        }
        $this->db->table('tbl_nl_campaign')->where('id', $campaignId)->update([
            'status' => 'scheduled', 'scheduled_at' => $when ?: $now, 'audience_json' => json_encode($a),
            'public_token' => $c['public_token'] ?: bin2hex(random_bytes(12)),
            'recipients' => $n, 'queued' => $n, 'sent_count' => 0, 'failed_count' => 0, 'skipped_count' => 0,
            'last_error' => null, 'queued_by' => $by, 'update_on' => $now,
        ]);
        $this->db->transCommit();
        return [true, $n];
    }

    /** pause | resume | cancel. Returns [ok, message]. */
    public function control(int $id, string $action): array
    {
        $c = $this->db->table('tbl_nl_campaign')->where('id', $id)->get()->getRowArray();
        if (!$c) {
            return [false, 'Newsletter not found.'];
        }
        $now = date('Y-m-d H:i:s');
        if ($action === 'pause' && in_array($c['status'], ['scheduled', 'sending'], true)) {
            $this->db->table('tbl_nl_campaign')->where('id', $id)->update(['status' => 'paused', 'update_on' => $now]);
            return [true, 'Paused. Nothing more is sent until you resume.'];
        }
        if ($action === 'resume' && $c['status'] === 'paused') {
            $this->db->table('tbl_nl_campaign')->where('id', $id)->update(['status' => $c['send_started_at'] ? 'sending' : 'scheduled', 'update_on' => $now]);
            return [true, 'Resumed.'];
        }
        if ($action === 'cancel' && in_array($c['status'], ['scheduled', 'sending', 'paused'], true)) {
            // Waits for a running batch, so nothing is cancelled half-way through an email.
            $this->db->query("SELECT GET_LOCK('" . self::LOCK . "', 60)");
            $sent = (int) $this->db->table($this->table)->where('campaign_id', $id)->where('status', 'sent')->countAllResults();
            if ($sent === 0) {
                // Nothing went out yet: back to an editable draft.
                $this->db->table($this->table)->where('campaign_id', $id)->delete();
                $this->db->table('tbl_nl_campaign')->where('id', $id)->update(['status' => 'draft', 'scheduled_at' => null, 'queued' => 0, 'recipients' => 0, 'update_on' => $now]);
                $msg = 'Schedule cancelled — the newsletter is a draft again.';
            } else {
                $this->db->table($this->table)->where('campaign_id', $id)->where('status', 'queued')->update(['status' => 'skipped', 'error' => 'Campaign stopped']);
                $this->db->table('tbl_nl_campaign')->where('id', $id)->update(['status' => 'cancelled', 'update_on' => $now]);
                $this->refreshCounts($id);
                $msg = 'Sending stopped. ' . $sent . ' email(s) had already been sent; the rest will not be sent.';
            }
            $this->db->query("SELECT RELEASE_LOCK('" . self::LOCK . "')");
            return [true, $msg];
        }
        return [false, 'That is not possible in the current state (' . $c['status'] . ').'];
    }

    public function progress(int $id): array
    {
        $rows = $this->db->table($this->table)->select('status, COUNT(*) AS n')->where('campaign_id', $id)->groupBy('status')->get()->getResultArray();
        $p = ['queued' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach ($rows as $r) {
            $p[$r['status']] = (int) $r['n'];
        }
        $p['total'] = array_sum($p);
        return $p;
    }

    private function refreshCounts(int $id): array
    {
        $p = $this->progress($id);
        $this->db->table('tbl_nl_campaign')->where('id', $id)->update([
            'queued' => $p['queued'], 'sent_count' => $p['sent'], 'failed_count' => $p['failed'], 'skipped_count' => $p['skipped'],
        ]);
        return $p;
    }

    public function failures(int $id, int $limit = 50): array
    {
        return $this->db->table($this->table)->select('email, status, error, attempts')->where('campaign_id', $id)
            ->whereIn('status', ['failed', 'skipped'])->orderBy('id')->limit($limit)->get()->getResultArray();
    }

    // ── sending ──────────────────────────────────────────────

    /**
     * One sending run of at most $budget seconds (cron: ~50s every minute). $onlyId limits it to one campaign.
     * Returns a short summary: sent / skipped / failed per campaign, or ['_locked' => true].
     */
    public function tick(?int $onlyId = null, float $budget = 50.0): array
    {
        if ((int) $this->db->query("SELECT GET_LOCK('" . self::LOCK . "', 0) AS l")->getRow()->l !== 1) {
            return ['_locked' => true];
        }
        $start = microtime(true);
        $out = [];
        try {
            $b = $this->db->table('tbl_nl_campaign')->groupStart()
                    ->groupStart()->where('status', 'scheduled')->where('scheduled_at <=', date('Y-m-d H:i:s'))->groupEnd()
                    ->orWhere('status', 'sending')
                ->groupEnd();
            if ($onlyId) {
                $b->where('id', $onlyId);
            }
            $campaigns = $b->orderBy('id')->get()->getResultArray();
            if (!$campaigns) {
                return $out;
            }
            $Ses = new Nl_ses_model();
            $rate = 1.0;
            try {
                $rate = max(1.0, (float) $Ses->getQuota()['max_rate']);
            } catch (\Throwable $e) {
                log_message('error', 'Newsletter send: could not read SES quota: ' . $e->getMessage());
            }
            $gap = 1.0 / $rate; // seconds between emails, to stay under the SES per-second limit

            foreach ($campaigns as $c) {
                $id = (int) $c['id'];
                $res = ['sent' => 0, 'skipped' => 0, 'failed' => 0, 'retry' => 0, 'throttled' => 0];
                if ($c['status'] === 'scheduled') {
                    $this->db->table('tbl_nl_campaign')->where('id', $id)->update(['status' => 'sending', 'send_started_at' => date('Y-m-d H:i:s')]);
                }
                $stopAll = false;
                while (microtime(true) - $start < $budget) {
                    // Paused / cancelled from the screen while we were sending? Stop at once.
                    $st = (string) $this->db->table('tbl_nl_campaign')->select('status')->where('id', $id)->get()->getRow()->status;
                    if ($st !== 'sending') {
                        break;
                    }
                    $rows = $this->db->query("SELECT s.id, s.contact_id, s.email, s.attempts, k.status AS contact_status, k.email AS contact_email,
                            k.first_name, k.last_name, k.phone, k.country, k.city
                        FROM tbl_nl_send s LEFT JOIN tbl_nl_contact k ON k.id = s.contact_id
                        WHERE s.campaign_id = ? AND s.status = 'queued' AND (s.next_try_at IS NULL OR s.next_try_at <= ?)
                        ORDER BY s.id LIMIT 50", [$id, date('Y-m-d H:i:s')])->getResultArray();
                    if (!$rows) {
                        break;
                    }
                    foreach ($rows as $r) {
                        if (microtime(true) - $start >= $budget) {
                            break 2;
                        }
                        $result = $this->sendOne($c, $r, $Ses);
                        $res[$result]++;
                        if ($result === 'throttled') {
                            $stopAll = true; // SES says slow down — continue on the next run
                            break 2;
                        }
                        if ($result === 'sent') {
                            usleep((int) ($gap * 1000000));
                        }
                    }
                }
                $p = $this->refreshCounts($id);
                $waiting = (int) $this->db->table($this->table)->where('campaign_id', $id)->where('status', 'queued')->countAllResults();
                if ($waiting === 0) {
                    $this->db->table('tbl_nl_campaign')->where('id', $id)->where('status', 'sending')
                        ->update(['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s')]);
                }
                unset($res['throttled']);
                $out[$id] = $res + ['left' => $waiting, 'total' => $p['total']];
                if ($stopAll || microtime(true) - $start >= $budget) {
                    break;
                }
            }
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('" . self::LOCK . "')");
        }
        return $out;
    }

    /** Sends to one queue row. Returns sent | skipped | failed | throttled (row stays queued). */
    private function sendOne(array $c, array $r, Nl_ses_model $Ses): string
    {
        $now = date('Y-m-d H:i:s');
        // Read just now (not when queued): unsubscribed / bounced / deleted since then → not sent.
        if ($r['contact_status'] !== 'subscribed') {
            $why = $r['contact_status'] === null ? 'Contact deleted' : 'Contact is now ' . (Nl_contact_model::STATUSES[$r['contact_status']] ?? $r['contact_status']);
            $this->db->table($this->table)->where('id', $r['id'])->where('status', 'queued')->update(['status' => 'skipped', 'error' => $why]);
            return 'skipped';
        }
        $contact = ['first_name' => $r['first_name'], 'last_name' => $r['last_name'], 'email' => $r['contact_email'],
                    'phone' => $r['phone'], 'country' => $r['country'], 'city' => $r['city']];
        $token = Nl_campaign_model::unsubToken((int) $c['id'], (int) $r['contact_id']);
        $unsub = Nl_campaign_model::publicUrl('u/' . $token); // company domain (website forwards /nl/ to the CRM)
        $links = ['unsubscribe_url' => $unsub, 'preferences_url' => $unsub,
                  'view_in_browser_url' => Nl_campaign_model::publicUrl('v/' . $c['public_token'])];
        $c['html_body'] = Nl_campaign_model::withFooter((string) $c['html_body']);
        [$subject, $html, $text] = Nl_campaign_model::buildEmail($c, $contact, $links);
        try {
            $msgId = $Ses->sendRaw([
                'from_email' => Nl_campaign_model::DEFAULT_FROM_EMAIL, 'from_name' => Nl_campaign_model::DEFAULT_FROM_NAME,
                'reply_to' => Nl_campaign_model::DEFAULT_REPLY_TO, 'to' => $r['contact_email'], 'subject' => $subject, 'html' => $html, 'text' => $text,
                'headers' => [
                    // One-click unsubscribe (RFC 8058) — required by Gmail / Yahoo for bulk senders.
                    'List-Unsubscribe' => '<' . $unsub . '>',
                    'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
                    'X-Campaign-ID' => 'nl-' . (int) $c['id'],
                ],
            ]);
            $this->db->table($this->table)->where('id', $r['id'])->update(['status' => 'sent', 'ses_message_id' => $msgId, 'sent_at' => $now, 'error' => null, 'attempts' => (int) $r['attempts'] + 1]);
            return 'sent';
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (preg_match('/^\[(Throttling|ThrottlingException)\]|Maximum sending rate exceeded/i', $msg)) {
                return 'throttled';
            }
            $tries = (int) $r['attempts'] + 1;
            // Permanent: SES rejected this message / address — retrying will not help.
            $permanent = (bool) preg_match('/^\[(MessageRejected|InvalidParameterValue|MailFromDomainNotVerified|AccountSendingPausedException)\]/', $msg);
            $done = $permanent || $tries >= self::MAX_TRIES;
            $this->db->table($this->table)->where('id', $r['id'])->update([
                'status' => $done ? 'failed' : 'queued', 'attempts' => $tries, 'error' => mb_substr($msg, 0, 255),
                'next_try_at' => $done ? null : date('Y-m-d H:i:s', time() + 120 * $tries), // retry after 2, 4 min
            ]);
            $this->db->table('tbl_nl_campaign')->where('id', $c['id'])->update(['last_error' => mb_substr($msg, 0, 255)]);
            return $done ? 'failed' : 'retry';
        }
    }
}
