<?php
// Shared page top for every Send Newsletter screen. Look and colours follow the
// Agreement / Declaration dashboards (red #F15B62 accent, white cards, coloured left borders).
// Vars: $title (string), $active (dashboard|contacts|imports|groups)
$active = $active ?? '';
$nlTabs = [
    'dashboard' => ['Dashboard', 'newsletter/dashboard'],
    'campaigns' => ['Newsletters', 'newsletter/campaigns'],
    'reports'   => ['Reports', 'newsletter/reports'],
];
// Everything about contacts sits under one "Contacts" tab (dropdown).
$nlContactTabs = [
    'contacts'  => ['Contacts', 'newsletter/contacts', 'users'],
    'groups'    => ['Lists', 'newsletter/groups', 'list'],
    'imports'   => ['Upload Emails', 'newsletter/imports', 'file-upload'],
    'history'   => ['Upload Reports', 'newsletter/imports/history', 'file-alt'],
    'syncreport'=> ['Sync Report', 'newsletter/sync/report', 'history', 'hidden'], // old page: now redirects to Automatic Sync
    'syncauto'  => ['Automatic Sync', 'newsletter/sync/auto', 'sync-alt'],
    'sync'      => ['Contact Sync', 'newsletter/sync', 'sync-alt', 'hidden'], // page still works (newsletter/sync), button hidden
];
$nlInContacts = isset($nlContactTabs[$active]);

if (!function_exists('nl_icon')) {
    // Small inline SVG icons (same stroke style as the Declaration dashboard).
    function nl_icon(string $name): string
    {
        $p = [
            'check'   => '<path d="M5 13l4 4L19 7"/>',
            'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>',
            'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'minus'   => '<circle cx="12" cy="12" r="9"/><path d="M8 12h8"/>',
            'x'       => '<path d="M18 6 6 18M6 6l12 12"/>',
            'alert'   => '<path d="M12 3 2 21h20L12 3Z"/><path d="M12 10v4M12 17.5v.5"/>',
            'users'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6 6 0 0 1 3.5 6"/>',
            'file'    => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
            'plus'    => '<path d="M12 5v14M5 12h14"/>',
            'edit'    => '<path d="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
            'mail'    => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
            'copy'    => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
        ];
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . ($p[$name] ?? '') . '</svg>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta http-equiv="X-UA-Compatible" content="IE=edge" />
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
        <title><?php echo esc($title ?? 'Send Newsletter'); ?> - Siaportal</title>
        <link href="<?php echo base_url();?>/public/dist/css/styles.css" rel="stylesheet" />
        <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.11.2/js/all.min.js" crossorigin="anonymous"></script>
        <link href="//netdna.bootstrapcdn.com/bootstrap/3.2.0/css/bootstrap.min.css" rel="stylesheet">
        <style>
            .nl { font-family: 'Segoe UI', Arial, sans-serif; color: #1f2430; padding-top: 6px; padding-bottom: 30px; }
            .nl * { box-sizing: border-box; }
            .nl a { text-decoration: none; }

            /* ── Page title: red gradient icon box, like Declaration ── */
            .nl-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 14px; flex-wrap: wrap; margin-bottom: 22px; }
            .nl-head > div:first-child { position: relative; padding-left: 54px; min-height: 42px; display: flex; flex-direction: column; justify-content: center; }
            .nl-head > div:first-child::before {
                content: ''; position: absolute; left: 0; top: 50%; transform: translateY(-50%);
                width: 42px; height: 42px; border-radius: 12px; background-color: #F15B62;
                background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M22 2 11 13'/%3E%3Cpath d='M22 2 15 22l-4-9-9-4Z'/%3E%3C/svg%3E"), linear-gradient(135deg,#F15B62,#d63c45);
                background-repeat: no-repeat; background-position: center, center; background-size: 20px 20px, cover;
                box-shadow: 0 6px 14px rgba(241,91,98,0.28);
            }
            .nl-head h1 { font-size: 21px; font-weight: 800; margin: 0; color: #1f2430 !important; line-height: 1.2; background: none !important; -webkit-text-fill-color: #1f2430; }
            .nl-head p { font-size: 12.5px; color: #9aa0aa; margin: 2px 0 0; }
            .nl-actions { display: flex; gap: 10px; flex-wrap: wrap; }

            .nl-tabs { display: flex; gap: 4px; border-bottom: 1px solid #e6e8eb; margin-bottom: 20px; flex-wrap: wrap; }
            .nl-tabs a { padding: 9px 16px; font-size: 13.5px; font-weight: 700; color: #6b7280; border-bottom: 2px solid transparent; margin-bottom: -1px; }
            .nl-tabs a:hover { color: #1f2430; }
            .nl-tabs a.on { color: #F15B62; border-bottom-color: #F15B62; }
            .nl-tabs a.nl-back { display: inline-flex; align-items: center; gap: 7px; align-self: center; margin: 0 8px 4px 0; padding: 6px 12px; border: 1px solid #e6e8eb; border-radius: 8px; background: #fff; color: #6b7280; font-size: 13px; }
            .nl-tabs a.nl-back:hover { background: #f8f9fb; color: #1f2430; border-color: #d8dce1; }
            /* Second tab row under "Contacts" */
            .nl-tabs + .nl-subtabs { margin-top: -12px; }
            .nl-subtabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 20px; }
            .nl-subtabs a { display: inline-flex; align-items: center; gap: 7px; padding: 7px 14px; border-radius: 20px; font-size: 13px; font-weight: 700; color: #6b7280; background: #fff; border: 1px solid #e6e8eb; }
            .nl-subtabs a svg, .nl-subtabs a i { color: #9aa0aa; font-size: 12px; }
            .nl-subtabs a:hover { color: #1f2430; border-color: #d8dce1; background: #f8f9fb; }
            .nl-subtabs a.on { background: #fdeeef; border-color: #f8c9cc; color: #F15B62; }
            .nl-subtabs a.on svg, .nl-subtabs a.on i { color: #F15B62; }

            /* ── Buttons ── */
            .nl-btn { display: inline-flex; align-items: center; gap: 7px; background: #fff; color: #6b7280; border: 1px solid #e6e8eb; border-radius: 10px; padding: 10px 16px; font-size: 13.5px; font-weight: 700; cursor: pointer; transition: background .15s ease, color .15s ease, border-color .15s ease; }
            .nl-btn:hover { background: #f8f9fb; color: #1f2430; border-color: #d8dce1; }
            /* Same palette as the Invitation dashboard: dark navy main buttons, coral #F15B62 accents,
               green #79B63C / yellow #F5B51B / coral for good / waiting / problem, blue #2563c9 for info. */
            .nl-btn-primary { background: #1f2430; border-color: #1f2430; color: #fff; }
            .nl-btn-primary:hover { background: #374151; border-color: #374151; color: #fff; }
            .nl-btn-outline { background: #fff; border: 1px solid #e3e6ea; color: #1f2430; }
            .nl-btn-outline:hover { background: #f8f9fb; color: #1f2430; border-color: #d8dce1; }
            .nl-btn-sm { padding: 6px 10px; font-size: 12px; border-radius: 8px; box-shadow: none; }
            .nl-btn[disabled] { opacity: .6; cursor: not-allowed; transform: none; }

            .nl-flash { padding: 12px 18px; border-radius: 10px; font-size: 13.5px; font-weight: 600; margin-bottom: 18px; }
            .nl-flash-success { background: #eef8e6; color: #3f7a17; }
            .nl-flash-error { background: #fdecec; color: #d63c45; }

            .nl-card { background: #fff; border-radius: 14px; padding: 18px 20px; margin-bottom: 20px; box-shadow: 0 2px 10px rgba(20,20,43,0.05); }
            .nl-card h3 { font-size: 15px; font-weight: 800; margin: 0 0 14px; color: #1f2430; }
            .nl-muted { color: #9aa0aa; font-size: 12.5px; }

            /* ── Stat cards (same as dc-stat-card) ── */
            .nl-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 16px; margin-bottom: 24px; }
            .nl-stat { background: #fff; border-radius: 14px; padding: 18px 20px; border-left: 4px solid #9aa0aa; box-shadow: 0 2px 10px rgba(20,20,43,0.05); display: flex; align-items: center; gap: 14px; color: inherit; transition: transform .15s ease, box-shadow .15s ease; }
            a.nl-stat:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(20,20,43,0.09); color: inherit; }
            .nl-stat .ic { width: 40px; height: 40px; border-radius: 11px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
            .nl-stat .ic svg { width: 19px; height: 19px; }
            .nl-stat .v { font-size: 25px; font-weight: 800; line-height: 1.1; }
            .nl-stat .l { font-size: 12.5px; color: #6b7280; margin-top: 3px; font-weight: 600; }

            /* Status colours — one per contact status, reused by cards and badges */
            .nl-bd-subscribed     { border-left-color: #79B63C; } .nl-bd-subscribed .v, .nl-bd-subscribed .ic svg { color: #79B63C; } .nl-bd-subscribed .ic { background: #dcefc9; }
            .nl-bd-pending        { border-left-color: #F5B51B; } .nl-bd-pending .v, .nl-bd-pending .ic svg { color: #F5B51B; } .nl-bd-pending .ic { background: #fdebb9; }
            .nl-bd-not_subscribed { border-left-color: #9aa0aa; } .nl-bd-not_subscribed .v, .nl-bd-not_subscribed .ic svg { color: #6b7280; } .nl-bd-not_subscribed .ic { background: #eef0f2; }
            .nl-bd-unsubscribed   { border-left-color: #8e44ad; } .nl-bd-unsubscribed .v, .nl-bd-unsubscribed .ic svg { color: #8e44ad; } .nl-bd-unsubscribed .ic { background: #f3e8fb; }
            .nl-bd-hard_bounced   { border-left-color: #F15B62; } .nl-bd-hard_bounced .v, .nl-bd-hard_bounced .ic svg { color: #F15B62; } .nl-bd-hard_bounced .ic { background: #fdecec; }
            .nl-bd-complained     { border-left-color: #e67e22; } .nl-bd-complained .v, .nl-bd-complained .ic svg { color: #e67e22; } .nl-bd-complained .ic { background: #fdf0e3; }
            .nl-bd-total          { border-left-color: #2563c9; } .nl-bd-total .v, .nl-bd-total .ic svg { color: #2563c9; } .nl-bd-total .ic { background: #e6f0fd; }

            .nl-badge { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px 5px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; white-space: nowrap; }
            .nl-badge::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor; flex-shrink: 0; }
            .nl-badge-plain::before { display: none; }
            .nl-st-subscribed     { background: #f1f8ea; color: #4d8a1f; }
            .nl-st-pending        { background: #fff4d9; color: #a8760a; }
            .nl-st-not_subscribed { background: #eef0f2; color: #6b7280; }
            .nl-st-unsubscribed   { background: #efe3f6; color: #7d3c98; }
            .nl-st-hard_bounced   { background: #fde6e7; color: #d63c45; }
            .nl-st-complained     { background: #fde7d3; color: #b9560f; }
            .nl-st-group          { background: #e6f0fd; color: #2563c9; }

            /* ── Tables (same as dc-table-card) ── */
            .nl-table-wrap { background: #fff; border-radius: 14px; overflow-x: auto; box-shadow: 0 2px 10px rgba(20,20,43,0.05); }
            .nl-card .nl-table-wrap { box-shadow: none; border-radius: 0; }
            .nl-table { width: 100%; border-collapse: collapse; margin: 0; }
            .nl-table th { background: #f8f9fb; text-align: left; font-size: 12px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .02em; padding: 14px 12px; border-bottom: 1px solid #eef0f2; white-space: nowrap; }
            .nl-table td { padding: 14px 12px; border-bottom: 1px solid #f1f2f4; font-size: 13.5px; color: #1f2430; vertical-align: middle; }
            .nl-table tr:last-child td { border-bottom: none; }
            .nl-table tbody tr:hover td, .nl-table tr:hover td { background: #fafbfc; }
            .nl-table a { color: #1f2430; font-weight: 700; }
            .nl-table a:hover { color: #F15B62; }
            .nl-table a.nl-btn { font-weight: 700; }

            /* ── Filters (same as dc-filter-box) ── */
            .nl-filters { display: flex; gap: 12px; align-items: stretch; flex-wrap: wrap; margin-bottom: 20px; }
            .nl-filters .f { background: #fff; border: 1px solid #e6e8eb; border-radius: 9px; padding: 7px 14px; flex: 1; min-width: 160px; display: flex; flex-direction: column; gap: 2px; justify-content: center; transition: border-color .15s ease, box-shadow .15s ease; }
            .nl-filters .f:focus-within { border-color: #c7cbd1; box-shadow: 0 0 0 3px rgba(241,91,98,0.08); }
            .nl-filters .f label { font-size: 10.5px; color: #9aa0aa; font-weight: 600; margin: 0; }
            .nl-filters .f input[type=text], .nl-filters .f select { border: none; background: transparent; padding: 0; height: 20px; font-size: 13px; font-weight: 700; color: #1f2430; width: 100%; }
            .nl-filters .f input::placeholder { color: #9aa0aa; font-weight: 600; }
            .nl-filters .nl-btn { padding: 0 22px; min-height: 48px; }
            /* "Filters" button (form.nl-filters-collapse): only on phones, see the mobile section */
            .nl-filters-toggle { display: none !important; }
            .nl-fcount { display: inline-flex; align-items: center; justify-content: center; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9px; background: #F15B62; color: #fff; font-size: 11px; font-weight: 800; }

            .nl label { font-size: 12.5px; font-weight: 700; color: #374151; margin: 0 0 5px; }
            .nl input[type=text], .nl input[type=email], .nl select, .nl textarea { width: 100%; height: 40px; border: 1px solid #e6e8eb; border-radius: 9px; padding: 0 12px; font-size: 13px; background: #fff; color: #1f2430; transition: border-color .15s ease, box-shadow .15s ease; }
            .nl input:focus, .nl select:focus, .nl textarea:focus { outline: none; border-color: #c7cbd1; box-shadow: 0 0 0 3px rgba(241,91,98,0.08); }
            .nl textarea { height: auto; padding: 9px 12px; }
            .nl input[type=checkbox], .nl input[type=radio] { accent-color: #F15B62; }
            .nl .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 16px; }

            /* ── Pagination (same as dc-pg-btn) ── */
            .nl-pg { display: flex; justify-content: space-between; align-items: center; padding: 14px 18px; flex-wrap: wrap; gap: 10px; font-size: 13px; color: #6b7280; }
            .nl-pg .pg { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
            .nl-pg .pg a { min-width: 32px; height: 32px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; color: #6b7280; padding: 0 8px; }
            .nl-pg .pg a:not(.on):hover { background: #f8f9fb; color: #1f2430; }
            .nl-pg .pg a.on { background: #F15B62; color: #fff; }
            .nl-pg .pg a.nav { color: #F15B62; }
            .nl-pg .pg span { color: #9aa0aa; padding: 0 4px; }
            .nl-pg .pp a { color: #6b7280; font-weight: 700; margin: 0 2px; }
            .nl-pg .pp a.on { color: #F15B62; }

            .nl-coming { border: 1px dashed #e6e8eb; border-radius: 10px; padding: 14px 16px; color: #9aa0aa; font-size: 13px; background: #fafbfc; }
            .nl-empty { text-align: center; padding: 48px 18px; color: #9aa0aa; font-size: 13.5px; font-weight: 600; }

            /* ── Mobile view (phones / small tablets) — applies to every newsletter page ── */
            .nl img, .nl iframe, .nl video { max-width: 100%; }
            @media (max-width: 768px) {
                .nl { padding-left: 12px; padding-right: 12px; }
                .nl .row { margin-left: -12px; margin-right: -12px; }
                .nl .row > [class*="col-"] { padding-left: 12px; padding-right: 12px; }
                .nl-head { flex-direction: column; align-items: stretch; margin-bottom: 16px; }
                .nl-head > div { min-width: 0; max-width: 100%; }
                .nl-head h1, .nl-head p { overflow-wrap: anywhere; }
                .nl-head h1 { font-size: 19px; }
                .nl-actions { gap: 8px; }
                .nl-actions > .nl-btn, .nl-actions > form { flex: 1 1 auto; }
                .nl-actions .nl-btn { justify-content: center; }
                .nl-actions > form .nl-btn { width: 100%; }
                .nl-btn { padding: 9px 12px; font-size: 13px; }
                .nl-btn-sm { padding: 6px 10px; font-size: 12px; }
                /* Main tabs: all fit on one line (Back becomes just an arrow, the tabs share the width).
                   Longer tab rows (e.g. the status tabs on Newsletters) go onto a second line instead of being cut off. */
                .nl-tabs { flex-wrap: wrap; gap: 0; }
                .nl-tabs a { flex: 1 1 auto; text-align: center; white-space: nowrap; padding: 9px 4px; font-size: 12.5px; }
                .nl-tabs a.nl-back { flex: 0 0 auto; margin: 0 6px 4px 0; padding: 6px 10px; font-size: 0; gap: 0; }
                .nl-tabs a.nl-back svg, .nl-tabs a.nl-back i { font-size: 13px; }
                /* Contacts pill tabs: wrap onto a second line so nothing is cut off */
                .nl-subtabs { flex-wrap: wrap; gap: 6px; }
                .nl-subtabs a { flex: 1 1 auto; justify-content: center; white-space: nowrap; padding: 7px 10px; font-size: 12.5px; }
                .nl-tabs + .nl-subtabs { margin-top: -10px; }
                .nl-card { padding: 14px; border-radius: 12px; margin-bottom: 14px; }
                .nl-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-bottom: 16px; }
                .nl-stat { padding: 12px; gap: 10px; }
                .nl-stat .ic { width: 34px; height: 34px; border-radius: 9px; }
                .nl-stat .ic svg { width: 16px; height: 16px; }
                .nl-stat .v { font-size: 20px; }
                .nl-stat .l { font-size: 11.5px; }
                .nl-table th { padding: 10px 8px; font-size: 11px; }
                .nl-table td { padding: 10px 8px; font-size: 12.5px; }
                .nl-filters { gap: 8px; }
                .nl-filters .f { flex: 1 1 100%; min-width: 0; }
                .nl-filters .nl-btn { min-height: 42px; flex: 1 1 auto; justify-content: center; }
                /* Search stays visible; Status / List / Source + Filter / Reset open from the "Filters" button */
                .nl-filters-collapse .nl-filters-toggle { display: inline-flex !important; flex: 0 0 auto; padding: 0 14px; }
                .nl-filters-collapse .nl-filters-toggle[aria-expanded="true"] { background: #fdeeef; border-color: #f8c9cc; color: #F15B62; }
                .nl-filters-collapse:not(.open) .nl-fx { display: none !important; }
                .nl .form-row { grid-template-columns: 1fr; gap: 12px; }
                .nl-pg { justify-content: center; padding: 12px; }
                .nl-flash { padding: 10px 14px; font-size: 13px; }
            }
            @media (max-width: 400px) {
                .nl-head > div:first-child { padding-left: 48px; }
                .nl-head > div:first-child::before { width: 38px; height: 38px; }
                .nl-head h1 { font-size: 17px; }
                .nl-stat .v { font-size: 18px; }
                .nl-tabs a { font-size: 11.5px; padding: 9px 3px; }   /* small phones: Back + 4 tabs still on one line */
                .nl-tabs a.nl-back { padding: 6px 8px; margin-right: 4px; }
            }
            /* ── Phone: every table row becomes a card; each cell shows its column name above the value.
                  bottom.php JS adds .nl-stack + data-label from the header row (tables without a header stay as they are;
                  .sa-table on Automatic Sync has its own card layout). ── */
            @media (max-width: 640px) {
                .nl-table td { overflow-wrap: anywhere; }   /* long emails / reasons break instead of pushing the page wide */
                .nl-table.nl-stack thead, .nl-table.nl-stack tr.nl-hdrow { display: none; }
                .nl-table.nl-stack, .nl-table.nl-stack tbody, .nl-table.nl-stack tr, .nl-table.nl-stack td { display: block; width: 100% !important; }
                .nl-table.nl-stack tr { border-bottom: 1px solid #eef0f2; padding: 10px 14px;
                                        display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 14px; }
                /* title, buttons and "nothing found" rows use the full card width; other values sit two per line */
                .nl-table.nl-stack td:first-child, .nl-table.nl-stack td[data-label=""], .nl-table.nl-stack td[colspan] { grid-column: 1 / -1; }
                .nl-table.nl-stack tr:last-child { border-bottom: none; }
                .nl-table.nl-stack td { border: none !important; padding: 5px 0; text-align: left !important; white-space: normal !important;
                                        min-width: 0 !important; max-width: none !important; overflow-wrap: anywhere; font-size: 13px; }
                .nl-table.nl-stack tr:hover td { background: transparent; }
                .nl-table.nl-stack td[data-label]:not([data-label=""])::before { content: attr(data-label); display: block; font-size: 10.5px; font-weight: 700;
                                        color: #9aa0aa; text-transform: uppercase; letter-spacing: .02em; margin-bottom: 2px; }
                .nl-table.nl-stack td:first-child { font-size: 14px; }
                /* action cell (no column name): buttons in a wrapping row */
                .nl-table.nl-stack td[data-label=""] { display: flex; flex-wrap: wrap; gap: 6px; padding-top: 8px; }
                .nl-table.nl-stack td[data-label=""] form { display: inline-flex !important; }
                .nl-table.nl-stack td[colspan] { text-align: center !important; }
                .nl-table.nl-stack td[colspan]::before { display: none !important; }
                .nl-table.nl-stack .rp-bar { min-width: 0; }
                .nl-table.nl-stack td[data-label=""] > .rp-bar { flex: 1 1 100%; }
            }
        </style>
    </head>
    <body class="sb-nav-fixed">
        <?php if (\App\Libraries\send_news_latter\Nl_access::isNewsletterOnly()): ?>
            <?php // Newsletter-only login: its own top bar + a menu with the newsletter only — no CRM header, menu or links. ?>
            <?= view('send_news_latter/partials/nl_only_nav', ['active' => $active, 'nlInContacts' => $nlInContacts]); ?>
        <?php else: ?>
        <?= view('admininclude/header.php'); ?>
        <div id="layoutSidenav">
            <div id="layoutSidenav_nav">
                <?= view('admininclude/admin_nav'); ?>
            </div>
        <?php endif; ?>
            <div id="layoutSidenav_content">
                <main>
                    <div class="container-fluid nl">
                        <nav class="nl-tabs">
                            <?php if ($active !== 'dashboard'): ?>
                                <?php // Back: previous page in this portal; opened directly → Dashboard. ?>
                                <a href="<?php echo base_url('newsletter/dashboard'); ?>" class="nl-back"
                                   onclick="if (document.referrer.indexOf(location.host) !== -1 && history.length > 1) { history.back(); return false; }">
                                    <i class="fas fa-arrow-left"></i> Back</a>
                            <?php endif; ?>
                            <?php foreach ($nlTabs as $key => $t): ?>
                                <a href="<?php echo base_url($t[1]); ?>" class="<?php echo $active === $key ? 'on' : ''; ?>"><?php echo esc($t[0]); ?></a>
                            <?php endforeach; ?>
                            <a href="<?php echo base_url('newsletter/contacts'); ?>" class="<?php echo $nlInContacts ? 'on' : ''; ?>">Contacts</a>
                        </nav>
                        <?php if ($nlInContacts): ?>
                            <!-- Second row: everything under "Contacts" -->
                            <nav class="nl-subtabs">
                                <?php foreach ($nlContactTabs as $key => $t): if (($t[3] ?? '') === 'hidden') { continue; } ?>
                                    <a href="<?php echo base_url($t[1]); ?>" class="<?php echo $active === $key ? 'on' : ''; ?>"><i class="fas fa-<?php echo $t[2]; ?>"></i> <?php echo esc($t[0]); ?></a>
                                <?php endforeach; ?>
                            </nav>
                        <?php endif; ?>
                        <?php if (session()->getFlashdata('message')): ?>
                            <div class="nl-flash nl-flash-success">&#9989; <?php echo esc(session()->getFlashdata('message')); ?></div>
                        <?php endif; ?>
                        <?php if (session()->getFlashdata('error')): ?>
                            <div class="nl-flash nl-flash-error">&#9888;&#65039; <?php echo esc(session()->getFlashdata('error')); ?></div>
                        <?php endif; ?>
