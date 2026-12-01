<?php
namespace App\Libraries\send_news_latter;

use App\Models\send_news_latter\Nl_campaign_model;
use App\Models\send_news_latter\Nl_consent_model;
use App\Models\send_news_latter\Nl_contact_model;
use App\Models\send_news_latter\Nl_ses_model;

/**
 * Points 13 + 14: after someone subscribes or unsubscribes THEMSELVES —
 *   1. the person gets a confirmation (welcome / "you are unsubscribed"),
 *   2. the team (mj@ + kr@, .env nl.report_to) gets a notification with all details.
 * Works from the subscribe/unsubscribe log (tbl_nl_consent_event): one real change = one row = one email each.
 * Each row is claimed before sending, so two runs never send it twice; a failed email is retried (3 tries)
 * by the next run (pages call run() right after the action; the every-minute send cron is the fallback).
 * Never throws — a failed email must never break the unsubscribe itself.
 */
class Nl_consent_notify
{
    private const LOGO = 'https://www.siaimmigration.com/assets/images/logo.png';
    private const SITE = 'https://www.siaimmigration.com/';

    public static function run(int $limit = 10): int
    {
        $done = 0;
        try {
            $Log = new Nl_consent_model();
            foreach ($Log->pendingMail($limit) as $ev) {
                if (!$Log->claimMail((int) $ev['id'])) {
                    continue;
                }
                $client = in_array($ev['client_mail'], [null, 'failed'], true) ? self::sendClient($ev, $Log) : null;
                $team   = in_array($ev['team_mail'], [null, 'failed'], true) ? self::sendTeam($ev, $Log) : null;
                $Log->setMail((int) $ev['id'], $client, $team);
                $done++;
            }
        } catch (\Throwable $e) {
            log_message('error', 'Newsletter subscribe/unsubscribe emails: ' . $e->getMessage());
        }
        return $done;
    }

    // ── to the person ──

    private static function sendClient(array $ev, Nl_consent_model $Log): string
    {
        if ($Log->recentlyMailed((string) $ev['email'], (string) $ev['event'], (int) $ev['id'])) {
            return 'skipped'; // same confirmation a few minutes ago (double click, unsubscribe + one-click …)
        }
        [$subject, $html, $text] = self::buildClient($ev);
        // Client rule: team copy as BCC, so the person does not see the team addresses.
        return self::send((string) $ev['email'], $subject, $html, $text, [], Nl_import_report::ccList());
    }

    /** [subject, html, text] of the email to the person (public for previews). */
    public static function buildClient(array $ev): array
    {
        $name = trim((string) ($ev['first_name'] ?? ''));
        $hi = $name !== '' ? 'Hi ' . $name . ',' : 'Hello,';
        if ($ev['event'] === 'subscribe') {
            $subject = 'Welcome to the Sia Immigration newsletter';
            $pre = 'You are subscribed — Canadian immigration updates, about once a month.';
            $body = self::h1('You are subscribed')
                . self::p($hi)
                . self::p('Thank you for subscribing to the <b>Sia Immigration</b> newsletter. About once a month you will receive:')
                . '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:4px 0 18px;">'
                . self::tick('Express Entry and provincial (PNP) draw results')
                . self::tick('Policy changes that may affect your plans or application')
                . self::tick('Practical tips from our licensed consultants (RCIC)')
                . '</table>'
                . self::button('Visit our website', self::SITE, '#79B63C')
                . self::small('Every newsletter has an unsubscribe link at the bottom, so you can stop at any time.');
            $text = "You are subscribed\n\n{$hi}\nThank you for subscribing to the Sia Immigration newsletter. About once a month you will receive draw results, policy changes and practical tips from our licensed consultants.\n";
        } else {
            $subject = 'You have been unsubscribed';
            $pre = 'You will not receive any more newsletters from Sia Immigration.';
            $body = self::h1('You are unsubscribed')
                . self::p($hi)
                . self::p('<b>' . self::e($ev['email']) . '</b> has been removed from all Sia Immigration newsletters. Any newsletter already on its way to you has been stopped as well.')
                . self::p('We are sorry to see you go, and thank you for having been a reader.')
                . self::note('You may still receive emails about your own application, appointment or file — those are not newsletters.')
                . self::button('Subscribe again', Nl_campaign_model::publicUrl('subscribe'), '#1f2430')
                . self::small('Unsubscribed by mistake? Use the button above, or reply to this email and we will help.');
            $text = "You are unsubscribed\n\n{$hi}\n" . $ev['email'] . " has been removed from all Sia Immigration newsletters. Any newsletter already on its way has been stopped as well.\n\n"
                . "You may still receive emails about your own application or appointment — those are not newsletters.\n\nSubscribe again: " . Nl_campaign_model::publicUrl('subscribe') . "\n";
        }
        return [$subject, self::layout($pre, $body), $text . "\nSia Immigration Solutions Inc. · " . Nl_campaign_model::BUSINESS_ADDRESS . "\n"];
    }

    // ── to the team ──

    private static function sendTeam(array $ev, Nl_consent_model $Log): string
    {
        $to = self::teamRecipients();
        if (!$to) {
            return 'skipped';
        }
        [$subject, $html, $text] = self::buildTeam($ev, $Log->countToday((string) $ev['event']));
        // One email: first team address in To, the other team addresses + the CC list in CC.
        return self::send($to[0], $subject, $html, $text, array_merge(array_slice($to, 1), Nl_import_report::ccList()));
    }

    /** [subject, html, text] of the team notification (public for previews). */
    public static function buildTeam(array $ev, int $today): array
    {
        $isSub = $ev['event'] === 'subscribe';
        $name = trim(trim((string) ($ev['first_name'] ?? '')) . ' ' . trim((string) ($ev['last_name'] ?? '')));
        $where = $ev['campaign_id'] ? ((string) ($ev['campaign_name'] ?: 'Newsletter #' . $ev['campaign_id'])) : 'General (not from a newsletter link)';
        $subject = ($isSub ? 'New newsletter subscriber: ' : 'Newsletter unsubscribe: ') . $ev['email']
            . (!$isSub ? ' — ' . ($ev['campaign_id'] ? $where : 'General') : '');
        $rows = [
            'Email'    => '<a href="mailto:' . self::e($ev['email']) . '" style="color:#2563c9;">' . self::e($ev['email']) . '</a>',
            'Name'     => $name !== '' ? self::e($name) : '<span style="color:#9aa0aa;">not given</span>',
            'When'     => self::e(date('d M Y, H:i', strtotime((string) $ev['insert_on']))),
            'How'      => self::e(Nl_consent_model::CHANNELS[$ev['channel']] ?? $ev['channel']),
        ];
        if (!$isSub) {
            $rows['Newsletter'] = self::e($where);
            $rows['Reason'] = trim((string) $ev['reason']) !== '' ? self::e(preg_replace('/^Website unsubscribe form:\s*/', '', (string) $ev['reason'])) : '<span style="color:#9aa0aa;">not given</span>';
        }
        $rows['Before'] = self::e(Nl_contact_model::STATUSES[$ev['old_status']] ?? ($ev['old_status'] ? $ev['old_status'] : 'New contact'));
        $rows['Now']    = $isSub ? '<b style="color:#3d7a14;">Subscribed</b>' : '<b style="color:#b42330;">Unsubscribed</b> — will not receive any newsletter';
        $rows['Today']  = $today . ' ' . ($isSub ? 'new subscriber' : 'unsubscribe') . ($today === 1 ? '' : 's') . ' so far';

        $tbl = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #eef0f2;border-radius:10px;border-collapse:separate;margin:6px 0 20px;">';
        $i = 0;
        foreach ($rows as $k => $v) {
            $tbl .= '<tr><td style="padding:10px 14px;width:110px;font-size:13px;color:#6b7280;' . ($i ? 'border-top:1px solid #eef0f2;' : '') . '">' . $k . '</td>'
                . '<td style="padding:10px 14px;font-size:14px;color:#1f2430;' . ($i ? 'border-top:1px solid #eef0f2;' : '') . '">' . $v . '</td></tr>';
            $i++;
        }
        $tbl .= '</table>';
        $badge = $isSub ? ['NEW SUBSCRIBER', '#3d7a14', '#eaf6df'] : ['UNSUBSCRIBED', '#b42330', '#fde6e7'];
        $body = '<div style="display:inline-block;font-size:11px;font-weight:800;letter-spacing:1.2px;color:' . $badge[1] . ';background:' . $badge[2] . ';padding:5px 10px;border-radius:20px;margin:0 0 12px;">' . $badge[0] . '</div>'
            . self::h1($isSub ? 'Someone subscribed to the newsletter' : 'Someone unsubscribed from the newsletter')
            . $tbl
            . ($ev['contact_id'] ? self::button('Open contact in CRM', base_url('newsletter/contacts/view/' . (int) $ev['contact_id']), '#1f2430') . ' ' : '')
            . '<a href="' . self::e(base_url('newsletter/reports/consent')) . '" style="display:inline-block;color:#2563c9;font-weight:700;font-size:14px;padding:12px 6px;text-decoration:none;">Subscribe / unsubscribe report →</a>'
            . self::small('The person has also received a confirmation email. This is an automatic message from Send Newsletter.');
        $text = ($isSub ? 'New newsletter subscriber' : 'Newsletter unsubscribe') . "\n\n";
        foreach ($rows as $k => $v) {
            $text .= $k . ': ' . html_entity_decode(strip_tags($v), ENT_QUOTES, 'UTF-8') . "\n";
        }
        return [$subject, self::layout(($isSub ? 'New subscriber: ' : 'Unsubscribed: ') . $ev['email'], $body, false), $text];
    }

    /** .env nl.notify_to (comma-separated) — else the upload-report people (nl.report_to, default mj@ + kr@). */
    public static function teamRecipients(): array
    {
        $env = trim((string) env('nl.notify_to', ''));
        if ($env === '') {
            return Nl_import_report::recipients();
        }
        return array_values(array_unique(array_filter(array_map('strtolower', array_map('trim', preg_split('/[\s,;]+/', $env))), static function ($e) {
            return (bool) filter_var($e, FILTER_VALIDATE_EMAIL);
        })));
    }

    // ── sending + layout ──

    private static function send(string $to, string $subject, string $html, string $text, array $cc = [], array $bcc = []): string
    {
        try {
            (new Nl_ses_model())->sendEmail([
                'from_email' => Nl_campaign_model::DEFAULT_FROM_EMAIL, 'from_name' => Nl_campaign_model::DEFAULT_FROM_NAME,
                'reply_to' => Nl_campaign_model::DEFAULT_REPLY_TO, 'to' => $to, 'subject' => $subject, 'html' => $html, 'text' => $text,
                'cc' => $cc, 'bcc' => $bcc,
            ]);
            return 'sent';
        } catch (\Throwable $e) {
            log_message('error', 'Newsletter subscribe/unsubscribe email to ' . $to . ' failed: ' . $e->getMessage());
            return 'failed';
        }
    }

    private static function layout(string $preheader, string $body, bool $client = true): string
    {
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>Sia Immigration</title></head>'
            . '<body style="margin:0;padding:0;background:#f2f3f5;-webkit-text-size-adjust:100%;">'
            . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">' . self::e($preheader) . str_repeat('&#8199;&#65279;&#847; ', 30) . '</div>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f3f5;"><tr><td align="center" style="padding:28px 12px;">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 2px 14px rgba(20,24,33,.06);">'
            . '<tr><td style="font-size:0;line-height:0;height:6px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
            . '<td width="34%" style="background:#79B63C;height:6px;font-size:0;">&nbsp;</td><td width="33%" style="background:#F5B51B;height:6px;font-size:0;">&nbsp;</td><td width="33%" style="background:#F15B62;height:6px;font-size:0;">&nbsp;</td>'
            . '</tr></table></td></tr>'
            . '<tr><td style="padding:24px 34px 6px;"><a href="' . self::SITE . '" style="text-decoration:none;"><img src="' . self::LOGO . '" width="130" alt="Sia Immigration" style="display:block;border:0;width:130px;max-width:130px;height:auto;"></a></td></tr>'
            . '<tr><td style="padding:14px 34px 30px;font-family:Arial,Helvetica,sans-serif;color:#1f2430;">' . $body . '</td></tr>'
            . '<tr><td style="padding:18px 34px 24px;background:#fafbfc;border-top:1px solid #eef0f2;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#8a919c;">'
            . '<b style="color:#4b5563;">Sia Immigration Solutions Inc.</b> · Regulated Canadian Immigration Consultants<br>'
            . self::e(Nl_campaign_model::BUSINESS_ADDRESS) . '<br>'
            . ($client ? '<a href="' . self::SITE . '" style="color:#6b7280;">siaimmigration.com</a> · <a href="mailto:' . Nl_campaign_model::DEFAULT_REPLY_TO . '" style="color:#6b7280;">' . Nl_campaign_model::DEFAULT_REPLY_TO . '</a>' : 'Internal notification — Send Newsletter (CRM)')
            . '</td></tr></table></td></tr></table></body></html>';
    }

    private static function e($s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    private static function h1(string $t): string
    {
        return '<h1 style="margin:0 0 14px;font-size:24px;line-height:1.3;font-weight:800;color:#1f2430;">' . self::e($t) . '</h1>';
    }

    private static function p(string $html): string
    {
        return '<p style="margin:0 0 14px;font-size:16px;line-height:1.6;color:#374151;">' . $html . '</p>';
    }

    private static function tick(string $t): string
    {
        return '<tr><td valign="top" style="padding:3px 10px 3px 0;color:#79B63C;font-weight:800;font-size:16px;">&#10003;</td>'
            . '<td style="padding:3px 0;font-size:15px;line-height:1.5;color:#374151;">' . self::e($t) . '</td></tr>';
    }

    private static function note(string $t): string
    {
        return '<div style="background:#f4f6f8;border-radius:10px;padding:12px 14px;margin:0 0 20px;font-size:14px;line-height:1.55;color:#4b5563;">' . self::e($t) . '</div>';
    }

    private static function button(string $label, string $href, string $bg): string
    {
        return '<a href="' . self::e($href) . '" style="display:inline-block;background:' . $bg . ';color:#ffffff;text-decoration:none;font-weight:700;font-size:15px;padding:13px 26px;border-radius:9px;margin:0 0 6px;">' . self::e($label) . '</a>';
    }

    private static function small(string $html): string
    {
        return '<p style="margin:18px 0 0;font-size:13px;line-height:1.6;color:#8a919c;">' . $html . '</p>';
    }
}
