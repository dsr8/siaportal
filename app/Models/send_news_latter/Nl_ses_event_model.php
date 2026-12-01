<?php
namespace App\Models\send_news_latter;

use CodeIgniter\Model;

/**
 * Amazon SES feedback (spec point 13), received through SNS by Webhooks::ses.
 *
 *  Hard bounce (Permanent)  → contact becomes "Hard bounced" = blocked from all marketing sends.
 *  Spam complaint           → contact becomes "Spam complaint" = blocked.
 *  Soft bounce (Transient)  → counted separately (soft_bounce_count, last reason/date). After
 *                             SOFT_BOUNCE_LIMIT soft bounces in a row with no delivery in between,
 *                             the address is treated as dead and blocked like a hard bounce.
 *  Delivery                 → resets the soft-bounce streak.
 * A block is never weakened (unsubscribed < hard bounced < complained), and uploads / sync never
 * remove it. Every SNS message is stored once (unique sns_message_id + email), so a repeat is ignored.
 */
class Nl_ses_event_model extends Model
{
    protected $table      = 'tbl_nl_ses_event';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    public const SOFT_BOUNCE_LIMIT = 5;

    // Transient bounces caused by our own message, not by the mailbox — they do not count towards a block.
    private const NOT_MAILBOX_FAULT = ['MessageTooLarge', 'ContentRejected', 'AttachmentRejected'];

    /**
     * Applies one SES notification (the decoded "Message" of an SNS notification).
     * Returns a short summary per recipient, e.g. ['x@y.com' => 'blocked: hard bounce'].
     */
    public function handle(string $snsMessageId, array $msg): array
    {
        $type = strtolower((string) ($msg['notificationType'] ?? $msg['eventType'] ?? 'other'));
        $mail = $msg['mail'] ?? [];
        $sesId = isset($mail['messageId']) ? (string) $mail['messageId'] : null;
        $raw = json_encode($msg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $out = [];

        switch ($type) {
            case 'bounce':
                $b = $msg['bounce'] ?? [];
                foreach ($b['bouncedRecipients'] ?? [] as $r) {
                    $reason = trim(implode(' ', array_filter([(string) ($r['status'] ?? ''), (string) ($r['diagnosticCode'] ?? '')]))) ?: (string) ($b['bounceSubType'] ?? '');
                    $out += $this->apply($snsMessageId, 'bounce', (string) ($r['emailAddress'] ?? ''), [
                        'bounce_type' => (string) ($b['bounceType'] ?? ''), 'bounce_subtype' => (string) ($b['bounceSubType'] ?? ''),
                        'reason' => $reason, 'ses_message_id' => $sesId, 'occurred_at' => $b['timestamp'] ?? null, 'raw' => $raw,
                    ]);
                }
                break;
            case 'complaint':
                $c = $msg['complaint'] ?? [];
                foreach ($c['complainedRecipients'] ?? [] as $r) {
                    $out += $this->apply($snsMessageId, 'complaint', (string) ($r['emailAddress'] ?? ''), [
                        'bounce_subtype' => (string) ($c['complaintFeedbackType'] ?? ''), 'reason' => (string) ($c['complaintFeedbackType'] ?? 'abuse'),
                        'ses_message_id' => $sesId, 'occurred_at' => $c['timestamp'] ?? null, 'raw' => $raw,
                    ]);
                }
                break;
            case 'delivery':
                $d = $msg['delivery'] ?? [];
                foreach ($d['recipients'] ?? [] as $email) {
                    $out += $this->apply($snsMessageId, 'delivery', (string) $email, [
                        'reason' => (string) ($d['smtpResponse'] ?? ''), 'ses_message_id' => $sesId, 'occurred_at' => $d['timestamp'] ?? null, 'raw' => $raw,
                    ]);
                }
                break;
            case 'subscription':
                // SES list-management unsubscribe (List-Unsubscribe header / SES unsubscribe page).
                $s = $msg['subscription'] ?? [];
                $all = !empty($s['newTopicPreferences']['unsubscribeAll']);
                foreach ((array) ($mail['destination'] ?? []) as $email) {
                    $out += $this->apply($snsMessageId, $all ? 'unsubscribe' : 'subscription', (string) $email, [
                        'reason' => (string) ($s['source'] ?? 'SES unsubscribe'), 'ses_message_id' => $sesId,
                        'occurred_at' => $s['timestamp'] ?? null, 'raw' => $raw,
                    ]);
                }
                break;
            case 'open':
            case 'click':
                // Reports only (no status change). Click: the link; open: the email app / browser.
                $o = $msg[$type] ?? [];
                $what = $type === 'click' ? (string) ($o['link'] ?? '') : (string) ($o['userAgent'] ?? '');
                foreach ((array) ($mail['destination'] ?? ['']) as $email) {
                    $out += $this->apply($snsMessageId, $type, (string) $email, [
                        'reason' => $what, 'ses_message_id' => $sesId, 'occurred_at' => $o['timestamp'] ?? ($mail['timestamp'] ?? null), 'raw' => $raw,
                    ]);
                }
                break;
            default:
                // Send / Reject / DeliveryDelay / Rendering failure … kept for reports, no status change.
                $to = (array) ($mail['destination'] ?? ['']);
                foreach ($to as $email) {
                    $out += $this->apply($snsMessageId, substr($type, 0, 20), (string) $email, ['ses_message_id' => $sesId, 'occurred_at' => $mail['timestamp'] ?? null, 'raw' => $raw]);
                }
        }
        return $out;
    }

    private function apply(string $snsId, string $type, string $email, array $e): array
    {
        $email = self::cleanEmail($email);
        $now = date('Y-m-d H:i:s');
        $this->db->transStart();
        // The event row first: if this SNS message was already handled, the insert is ignored and we stop.
        $this->db->query('INSERT IGNORE INTO ' . $this->table . ' (sns_message_id, event_type, email, bounce_type, bounce_subtype, reason, ses_message_id, occurred_at, raw_data, insert_on)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            mb_substr($snsId, 0, 100), $type, mb_substr($email, 0, 191), $e['bounce_type'] ?? null, isset($e['bounce_subtype']) ? mb_substr($e['bounce_subtype'], 0, 50) : null,
            isset($e['reason']) ? mb_substr($e['reason'], 0, 500) : null, $e['ses_message_id'] ?? null, self::toDate($e['occurred_at'] ?? null), $e['raw'] ?? null, $now,
        ]);
        if ($this->db->affectedRows() === 0) {
            $this->db->transComplete();
            return [$email => 'already handled'];
        }
        $eventId = (int) $this->db->insertID();
        // The newsletter this email belonged to: saved on the event (for the reports) and counted on the
        // newsletter — once per SNS message (duplicates stopped above); opens / clicks once per person.
        $campaignId = null;
        if (!empty($e['ses_message_id'])) {
            $s = $this->db->table('tbl_nl_send')->select('campaign_id')->where('ses_message_id', $e['ses_message_id'])->get()->getRowArray();
            $campaignId = $s ? (int) $s['campaign_id'] : null;
        }
        if ($campaignId) {
            $this->db->table($this->table)->where('id', $eventId)->update(['campaign_id' => $campaignId]);
            $col = ['delivery' => 'delivered', 'bounce' => 'bounces', 'complaint' => 'complaints', 'open' => 'unique_opens', 'click' => 'unique_clicks'][$type] ?? null;
            $first = !in_array($type, ['open', 'click'], true) || $this->db->table($this->table)->where('ses_message_id', $e['ses_message_id'])
                ->where('event_type', $type)->where('id <', $eventId)->countAllResults() === 0;
            if ($col && $first) {
                $this->db->query("UPDATE tbl_nl_campaign SET {$col} = {$col} + 1 WHERE id = ?", [$campaignId]);
            }
        }
        $contact = $email !== '' ? $this->db->table('tbl_nl_contact')->where('email', $email)->get()->getRowArray() : null;
        $action = $contact ? $this->changeContact($contact, $type, $e, $now) : 'no contact with this email';
        $this->db->table($this->table)->where('id', $eventId)->update(['contact_id' => $contact['id'] ?? null, 'action_taken' => mb_substr($action, 0, 100)]);
        $this->db->transComplete();
        return [$email => $action];
    }

    private function changeContact(array $c, string $type, array $e, string $now): string
    {
        $rank = Nl_contact_model::BLOCK_RANK;
        $oldRank = $rank[$c['status']] ?? 0;
        $reason = mb_substr(trim((string) ($e['reason'] ?? '')), 0, 255);
        $upd = [];
        $newStatus = null;
        $action = 'recorded';

        if ($type === 'bounce' && ($e['bounce_type'] ?? '') === 'Permanent') {
            $upd = ['hard_bounce_at' => $now, 'hard_bounce_reason' => $reason ?: 'Permanent bounce'];
            if ($oldRank < $rank['hard_bounced']) {
                $newStatus = 'hard_bounced';
                $upd += ['blocked_at' => $now, 'block_reason' => mb_substr('Hard bounce' . ($reason ? ': ' . $reason : ''), 0, 255)];
                $action = 'blocked: hard bounce';
            } else {
                $action = 'hard bounce recorded (already ' . $c['status'] . ')';
            }
        } elseif ($type === 'bounce') {
            $count = in_array($e['bounce_subtype'] ?? '', self::NOT_MAILBOX_FAULT, true) ? (int) $c['soft_bounce_count'] : (int) $c['soft_bounce_count'] + 1;
            $upd = ['soft_bounce_count' => $count, 'last_soft_bounce_at' => $now, 'last_soft_bounce_reason' => $reason ?: (string) ($e['bounce_subtype'] ?? 'Soft bounce')];
            $action = 'soft bounce ' . $count . '/' . self::SOFT_BOUNCE_LIMIT;
            if ($count >= self::SOFT_BOUNCE_LIMIT && $oldRank < $rank['hard_bounced']) {
                $newStatus = 'hard_bounced';
                $why = $count . ' soft bounces in a row' . ($reason ? ' (last: ' . $reason . ')' : '');
                $upd += ['hard_bounce_at' => $now, 'hard_bounce_reason' => mb_substr($why, 0, 255), 'blocked_at' => $now, 'block_reason' => mb_substr('Repeated soft bounces: ' . $why, 0, 255)];
                $action = 'blocked: ' . $count . ' soft bounces in a row';
            }
        } elseif ($type === 'complaint') {
            if (strtolower((string) ($e['bounce_subtype'] ?? '')) === 'not-spam') {
                return 'complaint marked "not spam" — no change';
            }
            $upd = ['complaint_at' => $now];
            if ($oldRank < $rank['complained']) {
                $newStatus = 'complained';
                $upd += ['blocked_at' => $now, 'block_reason' => mb_substr('Spam complaint' . ($reason && $reason !== 'abuse' ? ': ' . $reason : ''), 0, 255)];
                $action = 'blocked: spam complaint';
            } else {
                $action = 'complaint recorded (already complained)';
            }
        } elseif ($type === 'unsubscribe') {
            if ($oldRank >= $rank['unsubscribed']) {
                return 'unsubscribe recorded (already ' . $c['status'] . ')';
            }
            $newStatus = 'unsubscribed';
            $upd = ['unsubscribed_at' => $now, 'unsubscribe_reason' => mb_substr($reason ?: 'Unsubscribed via email', 0, 255), 'consent_status' => 'withdrawn'];
            $action = 'unsubscribed';
        } elseif ($type === 'delivery') {
            if ((int) $c['soft_bounce_count'] === 0) {
                return 'delivered';
            }
            $upd = ['soft_bounce_count' => 0];
            $action = 'delivered — soft bounce count reset';
        } else {
            return 'recorded';
        }

        if ($newStatus) {
            $upd['status'] = $newStatus;
        }
        $upd['update_on'] = $now;
        $this->db->table('tbl_nl_contact')->where('id', $c['id'])->update($upd);
        if ($newStatus === 'unsubscribed') {
            // subscribe/unsubscribe log: the newsletter this email was (only when Amazon tells us), else General
            $sent = !empty($e['ses_message_id'])
                ? $this->db->table('tbl_nl_send')->select('campaign_id')->where('ses_message_id', $e['ses_message_id'])->get()->getRowArray() : null;
            (new Nl_consent_model())->log('unsubscribe', (int) $c['id'], (string) $c['email'], $sent ? (int) $sent['campaign_id'] : null,
                'mail_app', $reason ?: 'Unsubscribed via the email app', $c['status']);
        }
        if ($newStatus || $type !== 'delivery') {
            $this->db->table('tbl_nl_contact_history')->insert([
                'contact_id' => (int) $c['id'], 'event' => $newStatus ? 'status' : $type,
                'old_status' => $newStatus ? $c['status'] : null, 'new_status' => $newStatus,
                'detail' => mb_substr('Amazon SES ' . $type . ': ' . $action . ($reason ? ' — ' . $reason : ''), 0, 255),
                'source' => 'amazon_ses', 'created_by' => null, 'insert_on' => $now,
            ]);
        }
        return $action;
    }

    // "Name <a@b.com>" → "a@b.com", lower-case.
    private static function cleanEmail(string $email): string
    {
        if (preg_match('/<([^<>\s]+@[^<>\s]+)>/', $email, $m)) {
            $email = $m[1];
        }
        return Nl_contact_model::normalizeEmail($email);
    }

    private static function toDate($iso): ?string
    {
        $t = $iso ? strtotime((string) $iso) : false;
        return $t ? date('Y-m-d H:i:s', $t) : null;
    }

    // ── for the dashboard / feedback page ─────────────────────

    public function getRecent(int $limit = 50, ?string $type = null): array
    {
        $b = $this->db->table($this->table)->select('id, event_type, email, contact_id, bounce_type, bounce_subtype, reason, action_taken, occurred_at, insert_on');
        if ($type) {
            $b->where('event_type', $type);
        } else {
            $b->whereIn('event_type', ['bounce', 'complaint']);
        }
        return $b->orderBy('id', 'desc')->limit($limit)->get()->getResultArray();
    }

    public function lastReceived(): ?string
    {
        $r = $this->db->table($this->table)->selectMax('insert_on', 'm')->get()->getRow();
        return $r->m ?? null;
    }
}
