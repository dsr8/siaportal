<?php
namespace App\Libraries\send_news_latter;

use App\Models\send_news_latter\Nl_campaign_model;
use App\Models\send_news_latter\Nl_ses_model;

/**
 * The emails of the public forms, sent through Amazon SES from the company sender:
 *  - "Welcome" after the website subscribe form (subscribed at once)
 *  - "Please confirm your subscription" (someone who unsubscribed before and subscribes again)
 *  - "You have been unsubscribed" after the website unsubscribe form
 *  - "Confirm that you want to unsubscribe" (CRM unsubscribe page, kept for old links)
 */
class Nl_public_mail
{
    public static function confirmSubscribe(string $email, string $link): void
    {
        self::send($email, 'Please confirm your subscription to our newsletter',
            'Confirm your subscription',
            'Thank you for subscribing to the ' . Nl_campaign_model::BUSINESS_NAME . ' newsletter — Canadian immigration updates, draw results and tips, about once a month.',
            'Click the button to confirm. Until you do, we will not send you anything.',
            'Yes, subscribe me', $link, '#79B63C',
            'Did not ask for this? Simply ignore this email — you will not be added.');
    }

    public static function confirmUnsubscribe(string $email, string $link): void
    {
        self::send($email, 'Confirm that you want to unsubscribe',
            'Unsubscribe from all newsletters',
            'We received a request to stop all newsletter emails from ' . Nl_campaign_model::BUSINESS_NAME . ' to ' . $email . '.',
            'Click the button to confirm. Emails already on their way are stopped as well.',
            'Yes, unsubscribe me', $link, '#e23b3b',
            'Did not ask for this? Simply ignore this email — nothing changes.');
    }

    /** After the website subscribe form: subscribed at once. */
    public static function welcome(string $email, string $name = ''): void
    {
        $hi = trim($name) !== '' ? 'Hi ' . trim($name) . ',' : 'Hello,';
        self::send($email, 'Welcome to the ' . Nl_campaign_model::BUSINESS_NAME . ' newsletter',
            'You are subscribed!',
            $hi . ' thank you for subscribing to the ' . Nl_campaign_model::BUSINESS_NAME . ' newsletter. You will receive Canadian immigration updates, draw results and practical tips — about once a month.',
            'Every newsletter has an unsubscribe link at the bottom, so you can stop at any time.',
            'Visit our website', 'https://www.siaimmigration.com/', '#79B63C',
            'Did not subscribe? Open the unsubscribe page and you will not receive anything: ' . Nl_campaign_model::unsubscribePageUrl() . '.', false);
    }

    /** After the website unsubscribe form: unsubscribed at once. */
    public static function unsubscribed(string $email): void
    {
        self::send($email, 'You have been unsubscribed',
            'You are unsubscribed',
            $email . ' has been removed from all ' . Nl_campaign_model::BUSINESS_NAME . ' newsletters. Emails already on their way have been stopped as well.',
            'You may still receive emails about your own application or appointment — those are not newsletters.',
            'Subscribe again', Nl_campaign_model::publicUrl('subscribe'), '#1f2430',
            'Changed your mind? You can subscribe again any time.', false);
    }

    private static function send(string $to, string $subject, string $title, string $p1, string $p2, string $btn, string $link, string $color, string $foot, bool $expires = true): void
    {
        $e = static function ($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
        $html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            . '<body style="margin:0;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2430;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 10px;">'
            . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#fff;border-radius:12px;">'
            . '<tr><td style="height:6px;background:#79B63C;border-radius:12px 12px 0 0;font-size:0;line-height:0;">&nbsp;</td></tr>'
            . '<tr><td style="padding:26px 28px 8px;"><div style="font-size:13px;font-weight:700;color:#79B63C;letter-spacing:1px;">SIA IMMIGRATION</div>'
            . '<h1 style="font-size:22px;margin:8px 0 12px;">' . $e($title) . '</h1>'
            . '<p style="font-size:16px;line-height:1.55;margin:0 0 10px;">' . $e($p1) . '</p>'
            . '<p style="font-size:16px;line-height:1.55;margin:0 0 20px;">' . $e($p2) . '</p>'
            . '<a href="' . $e($link) . '" style="display:inline-block;background:' . $color . ';color:#fff;text-decoration:none;font-weight:700;font-size:16px;padding:13px 24px;border-radius:8px;">' . $e($btn) . '</a>'
            . ($expires ? '<p style="font-size:13px;color:#6b7280;line-height:1.5;margin:22px 0 0;">Button not working? Open this link:<br><a href="' . $e($link) . '" style="color:#2563c9;word-break:break-all;">' . $e($link) . '</a></p>' : '')
            . '<p style="font-size:13px;color:#6b7280;margin:' . ($expires ? '14' : '22') . 'px 0 0;line-height:1.5;">' . $e($foot) . ($expires ? ' The link works for 7 days.' : '') . '</p></td></tr>'
            . '<tr><td style="padding:18px 28px 24px;font-size:12px;color:#9aa0aa;border-top:1px solid #eef0f2;">' . $e(Nl_campaign_model::BUSINESS_NAME) . ' · ' . $e(Nl_campaign_model::BUSINESS_ADDRESS) . '</td></tr>'
            . '</table></td></tr></table></body></html>';
        $text = $title . "\n\n" . $p1 . "\n" . $p2 . "\n\n" . $btn . ': ' . $link . "\n\n" . $foot . ($expires ? ' The link works for 7 days.' : '') . "\n\n"
            . Nl_campaign_model::BUSINESS_NAME . ' · ' . Nl_campaign_model::BUSINESS_ADDRESS . "\n";
        (new Nl_ses_model())->sendEmail([
            'from_email' => Nl_campaign_model::DEFAULT_FROM_EMAIL, 'from_name' => Nl_campaign_model::DEFAULT_FROM_NAME,
            'reply_to' => Nl_campaign_model::DEFAULT_REPLY_TO, 'to' => $to, 'subject' => $subject, 'html' => $html, 'text' => $text,
            'bcc' => Nl_import_report::ccList(), // client rule: team gets a copy, hidden from the person
        ]);
    }
}
