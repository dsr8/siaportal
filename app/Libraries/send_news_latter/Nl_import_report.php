<?php
namespace App\Libraries\send_news_latter;

use App\Models\send_news_latter\Nl_campaign_model;
use App\Models\send_news_latter\Nl_import_model;
use App\Models\send_news_latter\Nl_ses_model;

/**
 * Detailed report email after every contacts upload (Upload Emails page), sent through Amazon SES
 * to the team (default mj@ + kr@siaimmigration.com; .env nl.report_to = comma-separated list overrides it).
 * Counts, list, who uploaded, and the rows that were not added (invalid / blocked first), plus a link
 * to the full report page.
 */
class Nl_import_report
{
    public const DEFAULT_TO = ['mj@siaimmigration.com', 'kr@siaimmigration.com'];
    private const MAX_ROWS = 100; // problem rows listed in the email; the rest are on the report page

    public static function recipients(): array
    {
        $env = trim((string) env('nl.report_to', ''));
        $list = $env !== '' ? preg_split('/[\s,;]+/', $env) : self::DEFAULT_TO;
        return array_values(array_unique(array_filter(array_map('strtolower', array_map('trim', $list)), static function ($e) {
            return (bool) filter_var($e, FILTER_VALIDATE_EMAIL);
        })));
    }

    /**
     * Client rule (2026-11-25): EVERY newsletter notification email (subscribe / unsubscribe, contact upload …)
     * is CC'd to these addresses. .env nl.cc_to (comma-separated) overrides. Not used for the newsletters themselves.
     */
    public const DEFAULT_CC = ['noreply@siaimmigration.com', 'mj@siaimmigration.com', 'kr@siaimmigration.com'];

    public static function ccList(): array
    {
        $env = trim((string) env('nl.cc_to', ''));
        $list = $env !== '' ? preg_split('/[\s,;]+/', $env) : self::DEFAULT_CC;
        return array_values(array_unique(array_filter(array_map('strtolower', array_map('trim', $list)), static function ($e) {
            return (bool) filter_var($e, FILTER_VALIDATE_EMAIL);
        })));
    }

    /** Sends the report for upload $id. Returns the addresses it was sent to (errors are logged, never thrown). */
    public static function send(int $id): array
    {
        $Import = new Nl_import_model();
        $im = $Import->getWithUploader($id);
        if (!$im) {
            return [];
        }
        [$subject, $html, $text] = self::build($im, $Import);
        $to = self::recipients();
        if (!$to) {
            return [];
        }
        // One email: first team address in To, the other team addresses + the CC list in CC (no double copies).
        $cc = array_merge(array_slice($to, 1), self::ccList());
        try {
            (new Nl_ses_model())->sendEmail([
                'from_email' => Nl_campaign_model::DEFAULT_FROM_EMAIL, 'from_name' => Nl_campaign_model::DEFAULT_FROM_NAME,
                'reply_to' => Nl_campaign_model::DEFAULT_REPLY_TO, 'to' => $to[0], 'cc' => $cc,
                'subject' => $subject, 'html' => $html, 'text' => $text,
            ]);
            return array_values(array_unique(array_merge($to, $cc)));
        } catch (\Throwable $e) {
            log_message('error', 'Newsletter upload report #' . $id . ' to ' . implode(', ', $to) . ' failed: ' . $e->getMessage());
            return [];
        }
    }

    private static function build(array $im, Nl_import_model $Import): array
    {
        $e = static function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $n = static function ($v) { return number_format((int) $v); };
        $list = $im['group_name'] ?: '(no list)';
        $by = trim((string) $im['created_by_name']) ?: ($im['created_by'] ? 'user #' . $im['created_by'] : 'system');
        $url = base_url('newsletter/imports/result/' . (int) $im['id']);
        $kind = $im['import_type'] === 'suppression' ? 'Suppression upload' : 'Contacts upload';
        $notAdded = (int) $im['invalid'] + (int) $im['blocked'] + (int) $im['duplicates'];

        $subject = $kind . ' #' . $im['id'] . ' finished: ' . $n($im['list_added']) . ' added to "' . $list . '"'
            . ((int) $im['invalid'] + (int) $im['blocked'] ? ', ' . $n((int) $im['invalid'] + (int) $im['blocked']) . ' not accepted' : '');

        $rows = [
            ['Rows in the file', $im['total_rows'] ?: $im['processed']],
            ['Checked', $im['processed']],
            ['New contacts created', $im['added']],
            ['Existing contacts updated', $im['updated']],
            ['Added to the list "' . $list . '"', $im['list_added']],
            ['Already in the list (not added twice)', $im['already_in_list']],
            ['Repeated / duplicate rows', $im['duplicates']],
            ['Invalid emails (not added)', $im['invalid']],
            ['Blocked — unsubscribed / bounced / complained (not added)', $im['blocked']],
        ];
        $tr = '';
        foreach ($rows as $i => $r) {
            $bad = $i >= 7 && (int) $r[1] > 0;
            $tr .= '<tr><td style="padding:7px 10px;border-bottom:1px solid #eef0f2;">' . $e($r[0]) . '</td>'
                . '<td style="padding:7px 10px;border-bottom:1px solid #eef0f2;text-align:right;font-weight:700;' . ($bad ? 'color:#d63c45;' : '') . '">' . $n($r[1]) . '</td></tr>';
        }

        // Problem rows: invalid and blocked first (those need action), then duplicates.
        $issues = [];
        foreach (['invalid', 'blocked', 'repeat', 'in_list', 'exists'] as $type) {
            if (count($issues) >= self::MAX_ROWS) {
                break;
            }
            foreach ($Import->getIssuePage((int) $im['id'], $type, 1, self::MAX_ROWS - count($issues)) as $is) {
                $issues[] = [Nl_import_model::ISSUE_TYPES[$type][0], $is];
            }
        }
        $totalIssues = $Import->countIssues((int) $im['id'], null);
        $it = '';
        foreach ($issues as [$label, $is]) {
            $it .= '<tr><td style="padding:5px 8px;border-bottom:1px solid #f1f2f4;color:#6b7280;">' . (int) $is['row_no'] . '</td>'
                . '<td style="padding:5px 8px;border-bottom:1px solid #f1f2f4;word-break:break-all;">' . $e($is['email']) . '</td>'
                . '<td style="padding:5px 8px;border-bottom:1px solid #f1f2f4;font-weight:700;">' . $e($label) . '</td>'
                . '<td style="padding:5px 8px;border-bottom:1px solid #f1f2f4;color:#6b7280;">' . $e($is['detail']) . '</td></tr>';
        }

        $html = '<!doctype html><html><head><meta charset="utf-8"></head><body style="margin:0;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2430;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:20px 10px;">'
            . '<table role="presentation" width="640" cellpadding="0" cellspacing="0" style="max-width:640px;width:100%;background:#fff;border-radius:10px;">'
            . '<tr><td style="padding:20px 24px 6px;"><div style="font-size:12px;font-weight:700;color:#79B63C;letter-spacing:1px;">SEND NEWSLETTER · UPLOAD REPORT</div>'
            . '<h2 style="margin:6px 0 4px;font-size:20px;">' . $e($kind) . ' #' . (int) $im['id'] . ' finished</h2>'
            . '<div style="font-size:13px;color:#6b7280;line-height:1.6;">File: <b>' . $e($im['file_name'] ?: '—') . '</b><br>List: <b>' . $e($list) . '</b> · Status given to new contacts: <b>' . $e($im['new_status'] ?: '—') . '</b><br>'
            . 'Uploaded by: <b>' . $e($by) . '</b>' . ($im['created_by_email'] ? ' (' . $e($im['created_by_email']) . ')' : '')
            . ' · ' . $e(date('d M Y, h:i A', strtotime((string) ($im['finished_on'] ?: $im['insert_on'])))) . '</div></td></tr>'
            . '<tr><td style="padding:12px 24px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;border:1px solid #eef0f2;border-radius:8px;">' . $tr . '</table></td></tr>'
            . ($issues
                ? '<tr><td style="padding:6px 24px 4px;"><h3 style="margin:8px 0 6px;font-size:15px;">Rows not added (' . $n($totalIssues) . ')</h3>'
                    . ($totalIssues > count($issues) ? '<div style="font-size:12px;color:#6b7280;margin-bottom:6px;">First ' . count($issues) . ' shown — invalid and blocked first. All rows are in the full report.</div>' : '')
                    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:12.5px;"><tr style="background:#f8f9fb;">'
                    . '<th align="left" style="padding:6px 8px;">Row</th><th align="left" style="padding:6px 8px;">Email</th><th align="left" style="padding:6px 8px;">Why</th><th align="left" style="padding:6px 8px;">Detail</th></tr>'
                    . $it . '</table></td></tr>'
                : '<tr><td style="padding:6px 24px;font-size:14px;color:#4d8a1f;font-weight:700;">Every row was accepted — nothing was skipped.</td></tr>')
            . '<tr><td style="padding:16px 24px 22px;"><a href="' . $e($url) . '" style="display:inline-block;background:#1f2430;color:#fff;text-decoration:none;font-weight:700;font-size:14px;padding:11px 18px;border-radius:8px;">Open the full report</a>'
            . '<div style="font-size:11.5px;color:#9aa0aa;margin-top:12px;">Automatic message from the Sia Immigration CRM (Send Newsletter). ' . $n($notAdded) . ' row(s) were not added; nothing was sent to the contacts.</div></td></tr>'
            . '</table></td></tr></table></body></html>';

        $text = $kind . ' #' . $im['id'] . " finished\n"
            . 'File: ' . ($im['file_name'] ?: '-') . "\nList: " . $list . "\nUploaded by: " . $by . "\n\n";
        foreach ($rows as $r) {
            $text .= str_pad($r[0] . ':', 60) . $n($r[1]) . "\n";
        }
        if ($issues) {
            $text .= "\nRows not added (" . $totalIssues . "):\n";
            foreach ($issues as [$label, $is]) {
                $text .= 'Row ' . $is['row_no'] . ' | ' . $is['email'] . ' | ' . $label . ' | ' . $is['detail'] . "\n";
            }
        }
        $text .= "\nFull report: " . $url . "\n";
        return [$subject, $html, $text];
    }
}
