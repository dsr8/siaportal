<?php
use App\Models\send_news_latter\Nl_campaign_model;

$isNew = empty($c['id']);
echo view('send_news_latter/partials/top', ['title' => $isNew ? 'New Newsletter' : 'Edit Newsletter', 'active' => 'campaigns']);
$old = static fn ($f) => old($f) ?? ($c[$f] ?? '');
$dis = $readOnly ? 'disabled' : '';
?>
<style>
    .cw-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 18px; align-items: start; }
    @media (max-width: 1200px) { .cw-grid { grid-template-columns: minmax(0, 1fr); } }
    .cw-card { background: #fff; border-radius: 14px; padding: 18px 20px; box-shadow: 0 2px 10px rgba(20,20,43,0.05); margin-bottom: 18px; }
    .cw-card h3 { font-size: 15px; font-weight: 800; margin: 0 0 14px; color: #1f2430; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
    .cw-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px; }
    .cw-row.one { grid-template-columns: 1fr; }
    @media (max-width: 640px) { .cw-row { grid-template-columns: 1fr; } }
    .cw-help { font-size: 11.5px; color: #9aa0aa; margin-top: 4px; }
    .cw-req { color: #F15B62; }
    .cw-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; align-items: center; }
    .cw-tag { border: 1px solid #e6e8eb; background: #f8f9fb; border-radius: 7px; padding: 3px 9px; font-size: 12px; font-weight: 700; color: #374151; cursor: pointer; }
    .cw-tag:hover { border-color: #F15B62; color: #F15B62; }
    .nl textarea#cwHtml { font-family: Consolas, 'Courier New', monospace; font-size: 12.5px; line-height: 1.5; min-height: 520px; white-space: pre; tab-size: 2; resize: vertical; }
    .cw-sticky { position: sticky; top: 70px; }
    @media (max-width: 1200px) { .cw-sticky { position: static; } }
    .cw-inbox { border: 1px solid #e6e8eb; border-radius: 10px; padding: 10px 14px; display: flex; gap: 12px; align-items: center; margin-bottom: 12px; background: #fafbfc; }
    .cw-inbox .av { width: 34px; height: 34px; border-radius: 50%; background: #F15B62; color: #fff; font-weight: 800; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .cw-inbox .t { min-width: 0; font-size: 13px; line-height: 1.35; }
    .cw-inbox .t div { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .cw-dev { display: inline-flex; border: 1px solid #e6e8eb; border-radius: 9px; overflow: hidden; }
    .cw-dev button { border: 0; background: #fff; padding: 6px 12px; font-size: 12.5px; font-weight: 700; color: #6b7280; cursor: pointer; }
    .cw-dev button.on { background: #F15B62; color: #fff; }
    .cw-frame-wrap { background: #eef0f2; border-radius: 10px; padding: 12px; display: flex; justify-content: center; }
    .cw-frame { width: 100%; height: 720px; border: 0; background: #fff; border-radius: 6px; box-shadow: 0 1px 6px rgba(0,0,0,.08); transition: width .2s; }
    .cw-frame.mobile { width: 375px; height: 700px; border-radius: 22px; border: 10px solid #1f2430; }
    .cw-checks { list-style: none; margin: 0; padding: 0; }
    .cw-checks li { display: flex; gap: 9px; padding: 7px 0; border-bottom: 1px solid #f1f2f4; font-size: 13px; }
    .cw-checks li:last-child { border-bottom: 0; }
    .cw-checks .g { font-weight: 800; color: #6b7280; min-width: 104px; font-size: 12px; padding-top: 1px; }
    .cw-checks .i { width: 18px; flex-shrink: 0; text-align: center; }
    .lv-error .i { color: #d63c45; } .lv-warning .i { color: #e67e22; } .lv-ok .i { color: #79B63C; } .lv-info .i { color: #2563c9; }
    .cw-sum { display: flex; gap: 8px; flex-wrap: wrap; }
    .cw-status { font-size: 12.5px; color: #9aa0aa; font-weight: 600; }
    .cw-links td { font-size: 12.5px !important; padding: 8px 10px !important; word-break: break-all; }
    .cw-ai { border: 1.5px solid #f8c9cc; }
    /* Previews always render in light mode, whatever the computer / browser theme is (an iframe follows the
       colour scheme of its <iframe> element) — so dark-mode CSS in the email cannot blank the preview. */
    .cw-frame, #cwAiFrame, .dv-screen iframe { color-scheme: light; }
    .cw-ai-modes { display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 10px; }
    .cw-ai-modes label { font-size: 13px; font-weight: 700; display: flex; gap: 6px; align-items: center; margin: 0; cursor: pointer; }
    .cw-ai-modes.revise + textarea + .cw-ai-style { display: none; }
    /* SweetAlert pop-ups (Add device / app, confirmations) must open above our own windows (z-index 2000). */
    .swal2-container { z-index: 3000 !important; }
    .cw-modal { position: fixed; inset: 0; background: rgba(20,24,33,.55); z-index: 2000; display: none; align-items: center; justify-content: center; padding: 18px; }
    .cw-modal.on { display: flex; }
    .cw-modal-box { background: #fff; border-radius: 14px; width: min(1100px, 100%); max-height: 94vh; display: flex; flex-direction: column; overflow: hidden; }
    .cw-modal-hd { padding: 14px 18px; border-bottom: 1px solid #eef0f2; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
    .cw-modal-hd h3 { margin: 0; font-size: 16px; font-weight: 800; }
    .cw-modal-bd { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 0; overflow: hidden; flex: 1; min-height: 0; }
    @media (max-width: 900px) { .cw-modal-bd { grid-template-columns: 1fr; overflow: auto; } }
    .cw-modal-bd .pv { background: #eef0f2; padding: 12px; overflow: auto; display: flex; justify-content: center; }
    .cw-modal-bd .pv iframe { width: 100%; height: 70vh; border: 0; background: #fff; border-radius: 6px; }
    .cw-modal-bd .pv iframe.mobile { width: 375px; border: 10px solid #1f2430; border-radius: 22px; }
    .cw-modal-bd .side { padding: 14px 16px; overflow: auto; font-size: 13px; }
    .cw-modal-bd .side b { display: block; font-size: 11.5px; color: #6b7280; text-transform: uppercase; letter-spacing: .03em; margin: 10px 0 3px; }
    .cw-modal-ft { padding: 12px 18px; border-top: 1px solid #eef0f2; display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap; }

    /* ── Devices & apps preview ── */
    .dv-box { width: min(1400px, 100%); height: 94vh; }
    .dv-bar { display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; padding: 12px 18px; border-bottom: 1px solid #eef0f2; }
    .dv-bar .f { display: flex; flex-direction: column; gap: 3px; }
    .dv-bar label { font-size: 11px; color: #6b7280; margin: 0; }
    .nl .dv-bar select { height: 34px; width: auto; min-width: 150px; }
    .dv-tg { display: inline-flex; border: 1px solid #e6e8eb; border-radius: 9px; overflow: hidden; height: 34px; }
    .dv-tg button { border: 0; background: #fff; padding: 0 12px; font-size: 12.5px; font-weight: 700; color: #6b7280; cursor: pointer; }
    .dv-tg button.on { background: #1f2430; color: #fff; }
    .dv-stage { flex: 1; min-height: 0; background: #e9ebef; overflow: auto; display: flex; justify-content: center; align-items: flex-start; padding: 18px; }
    .dv-scale { transform-origin: top center; }
    .dv-device { background: #1f2430; border-radius: 42px; padding: 14px; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
    .dv-device.tablet { border-radius: 28px; padding: 18px; }
    .dv-device.desktop { border-radius: 10px; padding: 0; background: #c9ccd2; }
    .dv-device.desktop::before { content: ''; display: block; height: 26px; background: linear-gradient(#e6e8eb, #d6d9de); border-radius: 10px 10px 0 0;
        background-image: radial-gradient(circle at 16px 13px, #ff5f57 5px, transparent 6px), radial-gradient(circle at 34px 13px, #febc2e 5px, transparent 6px), radial-gradient(circle at 52px 13px, #28c840 5px, transparent 6px); }
    .dv-screen { background: #fff; border-radius: 28px; overflow: hidden; display: flex; flex-direction: column; }
    .dv-device.tablet .dv-screen { border-radius: 12px; }
    .dv-device.desktop .dv-screen { border-radius: 0 0 10px 10px; }
    .dv-screen iframe { border: 0; width: 100%; flex: 1; background: #fff; display: block; }
    .dv-app { flex-shrink: 0; font-family: -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; }
    .dv-app .top { display: flex; align-items: center; gap: 12px; padding: 10px 14px; font-size: 15px; font-weight: 700; }
    .dv-app .top .sp { flex: 1; }
    .dv-app .subj { padding: 6px 14px 2px; font-size: 19px; font-weight: 600; line-height: 1.3; color: #1f1f1f; }
    .dv-app .from { display: flex; align-items: center; gap: 10px; padding: 8px 14px 10px; font-size: 13px; color: #444; }
    .dv-app .from .av { width: 36px; height: 36px; border-radius: 50%; color: #fff; font-weight: 700; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .dv-app .from .nm { font-weight: 700; color: #1f1f1f; }
    .dv-app .from .ad { color: #6b7280; font-size: 12px; }
    .dv-app.dark, .dv-app.dark .subj, .dv-app.dark .from .nm { background: #1f1f1f; color: #e8eaed !important; }
    .dv-inbox { flex: 1; overflow: auto; font-family: -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; background: #fff; }
    .dv-inbox .row { display: flex; gap: 12px; padding: 12px 14px; border-bottom: 1px solid #eee; }
    .dv-inbox .row .av { width: 40px; height: 40px; border-radius: 50%; color: #fff; font-weight: 700; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .dv-inbox .row .tx { min-width: 0; flex: 1; font-size: 14px; line-height: 1.35; }
    .dv-inbox .row .tx div { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .dv-inbox .row.unread .tx .s, .dv-inbox .row.unread .tx .n { font-weight: 800; color: #111; }
    .dv-inbox .row .tx .p { color: #6b7280; }
    .dv-inbox .row.ghost .tx div { background: #f0f1f3; color: transparent; border-radius: 4px; margin-bottom: 5px; }
    .dv-inbox.dark { background: #1f1f1f; } .dv-inbox.dark .row { border-color: #333; } .dv-inbox.dark .row.unread .tx .s, .dv-inbox.dark .row.unread .tx .n { color: #fff; }
    .dv-inbox.dark .row.ghost .tx div { background: #2c2c2c; }
    .dv-main { flex: 1; min-height: 0; display: grid; grid-template-columns: minmax(0, 1fr) 340px; }
    /* Narrow screens: preview on top, AI panel below with a real height of its own (it was squeezed to a 28px strip). */
    @media (max-width: 1000px) {
        .dv-main { grid-template-columns: 1fr; grid-template-rows: minmax(260px, 1fr) minmax(220px, 40%); }
        .dv-ai { border-left: 0; border-top: 1px solid #eef0f2; }
    }
    .dv-ai { border-left: 1px solid #eef0f2; padding: 14px 16px; overflow-y: auto; min-height: 220px; font-size: 13px; }
    .dv-stage { min-height: 0; }
    .ai-res .cl { border: 1px solid #eef0f2; border-radius: 10px; margin-bottom: 8px; background: #fff; }
    .ai-res .cl summary { padding: 9px 11px; cursor: pointer; font-weight: 700; display: flex; gap: 8px; align-items: center; list-style: none; font-size: 13px; }
    .ai-res .cl summary::-webkit-details-marker { display: none; }
    .ai-res .cl .rt { margin-left: auto; font-size: 11px; padding: 2px 8px; border-radius: 10px; font-weight: 800; white-space: nowrap; }
    .ai-res .rt.good { background: #f1f8ea; color: #4d8a1f; } .ai-res .rt.minor { background: #fff4d9; color: #a8760a; } .ai-res .rt.problems { background: #fde6e7; color: #d63c45; }
    .ai-res .is { padding: 8px 11px; border-top: 1px solid #f1f2f4; font-size: 12.5px; line-height: 1.45; }
    .ai-res .is i.w { color: #9aa0aa; font-style: normal; font-size: 11.5px; }
    .ai-res .sp-old { color: #d63c45; text-decoration: line-through; } .ai-res .sp-new { color: #4d8a1f; font-weight: 700; }
    .ai-res h5 { font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: .03em; color: #6b7280; margin: 12px 0 6px; }
    .dv-ai h4 { font-size: 14px; font-weight: 800; margin: 0 0 6px; }
    .dv-notes { padding: 10px 18px; border-top: 1px solid #eef0f2; font-size: 12.5px; color: #6b7280; max-height: 110px; overflow: auto; }
    .dv-notes b { color: #1f2430; }

    /* ── Build your newsletter (start card) ── */
    .st-tabs { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin-bottom: 14px; }
    @media (max-width: 640px) { .st-tabs { grid-template-columns: 1fr 1fr; } }
    .st-tabs button { border: 1.5px solid #e6e8eb; background: #fff; border-radius: 10px; padding: 10px 6px; font-size: 13px; font-weight: 800; color: #4b5563; cursor: pointer; }
    .st-tabs button .fas { display: block; font-size: 17px; margin-bottom: 4px; color: #9aa0aa; }
    .st-tabs button:hover { border-color: #F15B62; }
    .st-tabs button.on { border-color: #F15B62; background: #fff4f4; color: #1f2430; }
    .st-tabs button.on .fas { color: #F15B62; }
    .st-panel { display: none; }
    .st-panel.on { display: block; }
    .st-hint { font-size: 12.5px; color: #6b7280; margin-bottom: 8px; line-height: 1.5; }
    .st-check { display: flex; gap: 9px; align-items: flex-start; margin: 12px 0 0; padding: 10px 12px; border: 1px solid #e6e8eb; border-radius: 10px; background: #fafbfc; font-size: 13px; font-weight: 400; cursor: pointer; }
    .st-check input { margin-top: 3px; }
    .st-check .nl-muted { display: block; font-size: 12px; }

    /* ── Images ── */
    .im-drop { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; justify-content: center; border: 2px dashed #cfe4b8; background: #f6fbf0; border-radius: 12px; padding: 14px; cursor: pointer; font-size: 13.5px; color: #1f2430; margin: 0; text-align: center; }
    .im-drop .fas { color: #79B63C; font-size: 18px; }
    .im-drop.over { border-color: #79B63C; background: #eef7e3; }
    .im-drop .nl-muted { flex-basis: 100%; font-size: 12px; }
    .im-note { font-size: 12.5px; margin: 8px 0 0; }
    .im-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; margin-top: 12px; max-height: 430px; overflow: auto; }
    .im-item { border: 1px solid #e6e8eb; border-radius: 10px; overflow: hidden; background: #fff; display: flex; flex-direction: column; }
    .im-item .th { height: 100px; background: #f4f5f7 center / contain no-repeat; }
    .im-item .nm { padding: 6px 8px 2px; font-size: 11.5px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .im-item .mt { padding: 0 8px 6px; font-size: 11px; color: #9aa0aa; }
    .im-item .bt { display: flex; border-top: 1px solid #f1f2f4; }
    .im-item .bt button { flex: 1; border: 0; background: #fff; font-size: 11px; font-weight: 700; color: #374151; padding: 6px 2px; cursor: pointer; }
    .im-item .bt button + button { border-left: 1px solid #f1f2f4; }
    .im-item .bt button:hover { background: #f6fbf0; color: #4d8a1f; }
    .im-grid.pick .im-item { cursor: pointer; }
    .im-grid.pick .im-item:hover { border-color: #79B63C; box-shadow: 0 0 0 2px #cfe4b8; }
    .im-cur { display: flex; gap: 14px; align-items: flex-start; border: 1px solid #eef0f2; border-radius: 10px; padding: 10px; }
    .im-cur img { width: 160px; height: 100px; object-fit: contain; background: #f4f5f7; border-radius: 6px; flex-shrink: 0; }
    .im-grid.big { max-height: none; margin-top: 0; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); }
    .im-grid.big .th { height: 120px; cursor: zoom-in; }
    .im-item.sel { border-color: #79B63C; box-shadow: 0 0 0 2px #cfe4b8; }
    .im-grid.big .im-item { position: relative; }
    .im-item .new { position: absolute; top: 0; left: 0; z-index: 1; margin: 6px; background: #F15B62; color: #fff; font-size: 10px; font-weight: 800; padding: 2px 7px; border-radius: 8px; }
    .im-all-bd { display: grid; grid-template-columns: minmax(0, 1fr) 360px; flex: 1; min-height: 0; }
    @media (max-width: 900px) { .im-all-bd { grid-template-columns: 1fr; overflow: auto; } }
    .im-view { border-left: 1px solid #eef0f2; padding: 14px 16px; overflow: auto; font-size: 13px; }
    .im-view img { width: 100%; max-height: 360px; object-fit: contain; background: #f4f5f7 repeating-conic-gradient(#eceef1 0 25%, #f7f8fa 0 50%) 0 0 / 16px 16px; border-radius: 8px; display: block; }
    .im-view .u { word-break: break-all; font-size: 12px; color: #6b7280; margin: 8px 0; }
    .im-view .acts { display: flex; flex-direction: column; gap: 6px; margin-top: 10px; }
    .im-used { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; }
    .im-used div { height: 58px; border: 1px solid #e6e8eb; border-radius: 6px; background: #f4f5f7 center / contain no-repeat; cursor: pointer; }
    .im-used div:hover { border-color: #79B63C; box-shadow: 0 0 0 2px #cfe4b8; }

    /* ── Mobile view ── */
    @media (max-width: 640px) {
        .cw-card { padding: 14px; border-radius: 12px; margin-bottom: 14px; }
        .cw-frame-wrap { padding: 6px; }
        .cw-frame { height: 560px; }
        .cw-frame.mobile, .cw-modal-bd .pv iframe.mobile { max-width: 100%; }
        .nl textarea#cwHtml { min-height: 320px; }
        .cw-checks li { flex-wrap: wrap; }
        .cw-checks .g { min-width: 0; flex-basis: 100%; }
        .cw-modal { padding: 8px; }
        .cw-modal-ft .nl-btn { flex: 1 1 auto; justify-content: center; }
        .nl .dv-bar select { min-width: 0; width: 100%; }
        .dv-bar { padding: 10px 12px; }
        .dv-stage { padding: 10px; }
        .im-cur { flex-wrap: wrap; }
        .im-cur img { width: 100%; }
        .im-grid, .im-grid.big { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        #imAllQ, #cwAs, #cwTestTo, #imNewUrl { width: 100% !important; min-width: 0 !important; }
    }
</style>

<div class="nl-head">
    <div>
        <h1><?php echo $isNew ? 'New newsletter' : esc($c['name']); ?></h1>
        <p><?php echo $readOnly
            ? 'This newsletter is ' . esc(strtolower(Nl_campaign_model::STATUSES[$c['status']] ?? $c['status'])) . ' and can no longer be edited. Use Duplicate to reuse it.'
            : 'Create it with AI, import a package or paste HTML — the preview shows on the right. Nothing is sent from this page.'; ?></p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo base_url('newsletter/campaigns'); ?>"><i class="fas fa-list"></i> All newsletters</a>
        <?php if (!$isNew): ?>
            <form method="post" action="<?php echo base_url('newsletter/campaigns/duplicate/' . $c['id']); ?>" style="display:inline;">
                <button class="nl-btn" type="submit"><i class="fas fa-copy"></i> Duplicate</button>
            </form>
            <a class="nl-btn" href="<?php echo base_url('newsletter/campaigns/html/' . $c['id']); ?>"><i class="fas fa-download"></i> HTML</a>
        <?php endif; ?>
        <?php if (!$readOnly): ?>
        <button class="nl-btn" type="button" id="pkgDownload" title="The newsletter on screen as a .zip: HTML, its images and the subject — to keep, share or import again"><i class="fas fa-file-archive"></i> Download package</button>
        <?php endif; ?>
        <?php if (!$readOnly): ?>
            <button class="nl-btn nl-btn-outline" type="submit" form="cwForm" id="cwSave"><i class="fas fa-save"></i> Save draft</button>
            <button class="nl-btn nl-btn-primary" type="button" id="cwSaveSend" title="Save, then choose who receives it and when — nothing is sent until you confirm there"><i class="fas fa-paper-plane"></i> Save &amp; send</button>
        <?php else: ?>
            <a class="nl-btn nl-btn-primary" id="cwSendLink" href="<?php echo base_url('newsletter/campaigns/send/' . $c['id']); ?>" title="Sending progress and results"><i class="fas fa-chart-bar"></i> Progress &amp; results</a>
        <?php endif; ?>
    </div>
</div>

<form id="cwForm" method="post" action="<?php echo base_url('newsletter/campaigns/save'); ?>" autocomplete="off">
    <input type="hidden" name="id" value="<?php echo (int) ($c['id'] ?? 0) ?: ''; ?>">
    <div class="cw-grid">
        <div>
            <?php if (!$readOnly): ?>
            <div class="cw-card cw-ai" id="stCard">
                <h3><span><i class="fas fa-rocket" style="color:#F15B62;"></i> Build your newsletter</span>
                    <span class="cw-status" title="OpenAI API usage this month">AI this month: <?php echo number_format($aiUsage['requests']); ?> request<?php echo $aiUsage['requests'] === 1 ? '' : 's'; ?><?php echo $aiUsage['cost'] !== null ? ' · ~$' . number_format($aiUsage['cost'], 2) : ''; ?></span></h3>
                <div class="st-tabs" id="stTabs">
                    <button type="button" data-st="create"><i class="fas fa-magic"></i> Create with AI</button>
                    <button type="button" data-st="change"><i class="fas fa-pen"></i> Change with AI</button>
                    <button type="button" data-st="package"><i class="fas fa-file-archive"></i> Import package</button>
                    <button type="button" data-st="paste"><i class="fas fa-code"></i> HTML code</button>
                </div>
                <div id="cwPh" class="nl-flash" style="display:none;background:#fff4d9;color:#a8760a;margin:0 0 12px;padding:9px 12px;font-size:13px;align-items:center;gap:10px;flex-wrap:wrap;">
                    <span><i class="fas fa-edit"></i> <b id="cwPhN">0</b> placeholder(s) like <code id="cwPhEx"></code> still need your content.</span>
                    <button type="button" class="nl-btn nl-btn-sm nl-btn-primary" id="cwPhOpen" style="box-shadow:none;"><i class="fas fa-pen"></i> Fill placeholders</button>
                    <a href="#" id="cwPhAi" style="color:#a8760a;text-decoration:underline;font-weight:700;">or let AI fill them from my content</a>
                </div>

                <div class="st-panel" data-st="create change">
                    <?php if (!$aiReady): ?>
                        <p class="nl-muted" style="margin:0;">The AI assistant is not connected yet (OpenAI key missing in .env).</p>
                    <?php else: ?>
                    <div class="cw-ai-modes" style="display:none;">
                        <label><input type="radio" name="ai_mode" value="create" checked> Write a new newsletter from my notes</label>
                        <label><input type="radio" name="ai_mode" value="revise"> Change the current HTML</label>
                    </div>
                    <div class="st-hint" id="stAiHint"></div>
                    <textarea name="ai_prompt" id="cwAiPrompt" rows="7" placeholder="Paste this month's content: headlines, short text, links, draw results, image links…&#10;e.g. Top story: new Rural Community Immigration Program opens Jan 1, 2027 — link https://www.siaimmigration.com/blog/…"></textarea>
                    <div class="cw-ai-style" style="margin-top:8px;">
                        <label style="font-size:12px;">Design to copy</label>
                        <select name="ai_style" id="cwAiStyle" style="height:34px;">
                            <option value="current">This newsletter's current HTML (if any)</option>
                            <?php foreach ($aiStyles as $s): ?>
                                <option value="<?php echo (int) $s['id']; ?>"><?php echo esc($s['name']); ?> (#<?php echo (int) $s['id']; ?>)</option>
                            <?php endforeach; ?>
                            <option value="">No reference — clean default design</option>
                        </select>
                    </div>
                    <label class="st-check">
                        <input type="checkbox" name="ai_images" value="1" id="cwAiImages">
                        <span><b>Create images with AI</b> — the AI also makes the pictures (article cards, icons) and adds them to Images.
                            <span class="nl-muted">About $0.05 per image, up to <?php echo \App\Models\send_news_latter\Nl_ai_model::MAX_AI_IMAGES; ?> images; adds 1–3 minutes. Logos and your uploaded images are always kept.</span></span>
                    </label>
                    <div style="display:flex;gap:10px;align-items:center;margin-top:10px;flex-wrap:wrap;">
                        <button type="button" class="nl-btn nl-btn-primary" id="cwAiGo" style="box-shadow:none;"><i class="fas fa-magic"></i> Ask AI</button>
                        <span class="nl-muted" id="cwAiNote">You review the result before it is used. Facts and links come only from your notes.</span>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="st-panel" data-st="package">
                    <label class="im-drop" id="pkgDrop" style="padding:22px;">
                        <input type="file" id="pkgFile" accept=".zip,application/zip" hidden>
                        <i class="fas fa-file-archive"></i> <b>Choose the newsletter package (.zip)</b> — or drop it here
                        <span class="nl-muted">A ready newsletter from ChatGPT, Brevo or a designer: HTML + images (+ a subject text file). Any size — it is sent in small pieces.</span>
                    </label>
                    <div class="st-hint" style="margin-top:10px;">Fills the subject, preheader and HTML, uploads only the images the HTML uses and puts their links in. Then check the preview, change anything with <b>Change with AI</b>, and <b>Save draft</b>.</div>
                    <div class="nl-muted" id="pkgNote" style="font-size:12.5px;margin-top:6px;"></div>
                </div>

                <div class="st-panel" data-st="paste">
                    <div class="st-hint" style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                        <span>Paste or edit the newsletter HTML here — the preview on the right updates as you type. Pasted image names that match your uploaded images get their links by themselves.</span>
                        <span class="cw-status" id="cwSize"></span>
                    </div>
                    <div class="cw-tags">
                        <span class="nl-muted" style="font-weight:700;">Insert:</span>
                        <?php foreach (Nl_campaign_model::MERGE_FIELDS as $k => $label): ?>
                            <span class="cw-tag" data-tag="{{<?php echo $k; ?>|<?php echo $k === 'first_name' ? 'there' : ''; ?>}}" title="<?php echo esc($label); ?> — text after | is used when the contact has no <?php echo esc(strtolower($label)); ?>"><?php echo esc($label); ?></span>
                        <?php endforeach; ?>
                        <?php foreach (Nl_campaign_model::LINK_TAGS as $k => $label): ?>
                            <span class="cw-tag" data-tag="{{<?php echo $k; ?>}}" title="Filled per recipient when sending"><?php echo esc($label); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <textarea name="html_body" id="cwHtml" spellcheck="false" placeholder="Paste the full newsletter HTML here (from <!DOCTYPE html> … to </html>)."><?php echo esc($old('html_body')); ?></textarea>
                    <div class="cw-help">Personalization: <code>{{first_name|there}}</code> shows the contact's first name, or "there" when it is empty. The business footer and unsubscribe link are added automatically when sending.</div>
                </div>
            </div>
            <?php endif; ?>

            <div class="cw-card">
                <h3>Details <span class="cw-status" id="cwStatus"><?php echo $readOnly ? '' : ($isNew ? 'Not saved yet' : 'Saved'); ?></span></h3>
                <div class="cw-row one">
                    <div>
                        <label>Internal campaign name <span class="cw-req">*</span></label>
                        <input type="text" name="name" maxlength="255" value="<?php echo esc($old('name')); ?>" placeholder="e.g. November 2026 – Express Entry update" <?php echo $dis; ?> required>
                        <div class="cw-help">Only your team sees this.</div>
                    </div>
                </div>
                <div class="cw-row one">
                    <div>
                        <label>Subject line</label>
                        <input type="text" name="subject" maxlength="255" value="<?php echo esc($old('subject')); ?>" placeholder="e.g. {{first_name|Hi}}, new PR draws this month" <?php echo $dis; ?>>
                    </div>
                </div>
                <div class="cw-row one">
                    <div>
                        <label>Inbox preview text (preheader)</label>
                        <input type="text" name="preheader" maxlength="255" value="<?php echo esc($old('preheader')); ?>" placeholder="Short line shown next to the subject in the inbox" <?php echo $dis; ?>>
                    </div>
                </div>
                <?php $shareCur = (string) $old('share_image'); $shareAuto = Nl_campaign_model::shareImage((string) ($c['html_body'] ?? '')); ?>
                <div class="cw-row one">
                    <div>
                        <label>Link preview picture <span class="cw-help" style="display:inline;font-weight:400;">— shown when the newsletter link is shared on WhatsApp, Facebook, LinkedIn…</span></label>
                        <input type="hidden" name="share_image" id="cwShareImg" value="<?php echo esc($shareCur); ?>">
                        <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
                            <div id="cwShareThumb" data-auto="<?php echo esc($shareAuto); ?>" style="width:150px;height:79px;border-radius:8px;border:1px solid #e6e8eb;background:#f4f5f7 center/cover no-repeat;display:flex;align-items:center;justify-content:center;color:#9aa0aa;font-size:11px;text-align:center;flex-shrink:0;"></div>
                            <div style="min-width:0;flex:1;">
                                <div id="cwShareWhat" style="font-size:12.5px;color:#4b5563;margin-bottom:6px;word-break:break-all;"></div>
                                <button type="button" class="nl-btn nl-btn-sm" id="cwShareChange"><i class="fas fa-image"></i> Change picture</button>
                                <button type="button" class="nl-btn nl-btn-sm nl-btn-outline" id="cwShareAuto" style="display:none;">Use automatic</button>
                                <span class="nl-muted" id="cwShareMsg" style="font-size:12px;margin-left:6px;"></span>
                            </div>
                        </div>
                        <div class="cw-help">Best size 1200 × 630. Can be changed any time, also after the newsletter is sent.</div>
                    </div>
                </div>
                <?php
                // Company sender — fixed, cannot be edited (a sent newsletter shows what it was sent with).
                $snd = $readOnly ? ['from_name' => $c['from_name'], 'from_email' => $c['from_email'], 'reply_to' => $c['reply_to']] : Nl_campaign_model::defaultSender();
                $lock = 'readonly tabindex="-1" style="background:#f4f5f7;color:#4b5563;cursor:not-allowed;"';
                ?>
                <div class="cw-row">
                    <div>
                        <label>Sender name <i class="fas fa-lock" style="color:#9aa0aa;font-size:11px;" title="Fixed company sender"></i></label>
                        <input type="text" name="from_name" value="<?php echo esc((string) $snd['from_name']); ?>" <?php echo $lock; ?>>
                    </div>
                    <div>
                        <label>Sender email <i class="fas fa-lock" style="color:#9aa0aa;font-size:11px;" title="Fixed company sender"></i></label>
                        <input type="email" name="from_email" value="<?php echo esc((string) $snd['from_email']); ?>" <?php echo $lock; ?>>
                        <div class="cw-help">Verified in Amazon SES.</div>
                    </div>
                </div>
                <div class="cw-row one" style="margin-bottom:0;">
                    <div>
                        <label>Reply-to address <i class="fas fa-lock" style="color:#9aa0aa;font-size:11px;" title="Fixed company sender"></i></label>
                        <input type="email" name="reply_to" value="<?php echo esc((string) $snd['reply_to']); ?>" <?php echo $lock; ?>>
                        <div class="cw-help">Replies to every newsletter go here. These three are fixed for all newsletters.</div>
                    </div>
                </div>
            </div>

            <?php if (!$readOnly): ?>
            <div class="cw-card">
                <h3><span><i class="fas fa-images" style="color:#79B63C;"></i> Images</span>
                    <span class="cw-status">Stored on our server — permanent public links for the email</span></h3>
                <label class="im-drop" id="imDrop">
                    <input type="file" id="imFile" accept="image/jpeg,image/png,image/gif,image/webp,.zip,application/zip" multiple hidden>
                    <i class="fas fa-cloud-upload-alt"></i> <b>Upload images</b> — click or drop files here
                    <span class="nl-muted">JPG, PNG, GIF, WebP · up to 5 MB each (under 1 MB loads faster) · or a .zip with many images</span>
                </label>
                <div class="im-note nl-muted" id="imNote"></div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:10px;">
                    <button type="button" class="nl-btn nl-btn-sm nl-btn-outline" id="imMatch" title="Every image in the newsletter whose file name (e.g. 01_rural_pr_2027.jpg) matches an uploaded image gets that image's real link"><i class="fas fa-link"></i> Match images by file name</button>
                    <span class="nl-muted" id="imMatchNote" style="font-size:12.5px;">HTML made elsewhere with missing pictures? Upload them (or their .zip), then click this.</span>
                </div>
                <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:12px;flex-wrap:wrap;">
                    <span style="font-weight:800;font-size:13px;">Latest uploads</span>
                    <button type="button" class="nl-btn nl-btn-sm nl-btn-outline" id="imAllOpen"><i class="fas fa-th"></i> View all images <span id="imCount"></span></button>
                </div>
                <div class="im-grid" id="imGrid" style="margin-top:8px;"><span class="nl-muted">Loading images…</span></div>
                <div class="cw-help">For each image: <b>Copy link</b>, <b>Give to AI</b> (adds the link to your AI notes) or <b>Put in HTML</b> (inserts it at the cursor in the HTML box). To change an image that is already in the newsletter, click it in the preview.</div>
            </div>
            <?php endif; ?>

            <?php if ($readOnly): ?>
            <div class="cw-card">
                <h3><span>HTML code <span class="cw-status" id="cwSize"></span></span></h3>
                <textarea name="html_body" id="cwHtml" spellcheck="false" readonly><?php echo esc($old('html_body')); ?></textarea>
            </div>
            <?php endif; ?>
        </div>

        <div class="cw-sticky">
            <div class="cw-card">
                <h3>
                    <span>Preview</span>
                    <span style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                        <span class="cw-dev"><button type="button" data-dev="desktop" class="on"><i class="fas fa-desktop"></i> Desktop</button><button type="button" data-dev="mobile"><i class="fas fa-mobile-alt"></i> Mobile</button></span>
                        <?php if (!$readOnly): ?><button type="button" class="nl-btn nl-btn-sm nl-btn-primary" id="cwBigOpen" style="box-shadow:none;" title="Big preview: click images to change them and fill placeholders like [ADD DATE]"><i class="fas fa-expand"></i> Open big preview</button><?php endif; ?>
                        <button type="button" class="nl-btn nl-btn-sm nl-btn-outline" id="cwDevOpen" title="iPhone, Android, iPad, laptop — Gmail, Yahoo, Outlook, Apple Mail, dark mode, AI app check"><i class="fas fa-tablet-alt"></i> Devices &amp; apps</button>
                        <?php if (!$isNew): ?><a class="nl-btn nl-btn-sm" href="<?php echo base_url('newsletter/campaigns/preview/' . $c['id']); ?>" target="_blank" rel="noopener" title="Saved version, full page"><i class="fas fa-external-link-alt"></i></a><?php endif; ?>
                    </span>
                </h3>
                <div style="display:flex;gap:8px;align-items:center;margin-bottom:12px;flex-wrap:wrap;">
                    <input type="email" id="cwAs" placeholder="Preview as contact (email) — empty = sample contact" style="flex:1;min-width:200px;height:34px;">
                    <span class="nl-muted" id="cwWho"></span>
                </div>
                <div class="cw-inbox">
                    <div class="av" id="cwAv">S</div>
                    <div class="t">
                        <div><b id="cwFrom"></b></div>
                        <div><b id="cwSubj"></b></div>
                        <div class="nl-muted" id="cwPre"></div>
                    </div>
                </div>
                <div class="cw-frame-wrap"><iframe id="cwFrame" class="cw-frame" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" title="Newsletter preview"></iframe></div>
                <div class="cw-help" style="margin-top:8px;">Layout preview only. Exact Gmail / Outlook / Apple Mail / dark-mode rendering needs a paid testing service (e.g. Litmus or Email on Acid).</div>
            </div>

            <div class="cw-card">
                <h3><span>Send a test email</span></h3>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <input type="text" id="cwTestTo" placeholder="Up to 5 emails, separated by commas" style="flex:1;min-width:220px;height:36px;">
                    <button type="button" class="nl-btn nl-btn-sm nl-btn-primary" id="cwTest" style="box-shadow:none;"><i class="fas fa-paper-plane"></i> Send test</button>
                </div>
                <div class="cw-help">Sends what is on screen now (saved or not) with "[TEST]" in the subject, through Amazon SES. Each address sees its own personalization.</div>
                <div id="cwTestRes" style="margin-top:8px;"></div>
            </div>

            <div class="cw-card">
                <h3>
                    <span>Checks before sending</span>
                    <span class="cw-sum" id="cwSum"></span>
                </h3>
                <ul class="cw-checks" id="cwChecks"><li class="nl-muted">Checks appear here…</li></ul>
                <div style="margin-top:14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                    <button type="button" class="nl-btn nl-btn-sm nl-btn-outline" id="cwLinks"><i class="fas fa-link"></i> Check links &amp; images</button>
                    <span class="nl-muted" id="cwLinksNote">Opens every link and image to find broken ones.</span>
                </div>
                <div id="cwLinkRes" style="margin-top:10px;"></div>
                <div style="margin-top:12px;padding-top:12px;border-top:1px solid #f1f2f4;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                    <button type="button" class="nl-btn nl-btn-sm nl-btn-outline js-ai-check" data-target="#cwAiCheckRes" <?php echo $aiReady ? '' : 'disabled title="OpenAI key missing in .env"'; ?>><i class="fas fa-magic"></i> Check with AI</button>
                    <span class="nl-muted">Email apps (Gmail, Yahoo, Apple Mail, Outlook, dark mode) + spelling &amp; grammar.</span>
                </div>
                <div id="cwAiCheckRes" class="ai-res" style="margin-top:10px;"></div>
            </div>
        </div>
    </div>
</form>

<div class="cw-modal" id="imAllModal" aria-hidden="true">
    <div class="cw-modal-box" style="width:min(1150px,100%);height:90vh;">
        <div class="cw-modal-hd">
            <h3><i class="fas fa-images" style="color:#79B63C;"></i> Uploaded images <span class="cw-status" id="imAllCount"></span></h3>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <input type="search" id="imAllQ" placeholder="Search by file name" style="height:34px;width:220px;">
                <label class="nl-btn nl-btn-sm nl-btn-primary" style="margin:0;box-shadow:none;cursor:pointer;"><i class="fas fa-upload"></i> Upload
                    <input type="file" id="imFile3" accept="image/jpeg,image/png,image/gif,image/webp,.zip,application/zip" multiple hidden></label>
                <button type="button" class="nl-btn nl-btn-sm" id="imAllClose"><i class="fas fa-times"></i> Close</button>
            </div>
        </div>
        <div class="im-all-bd">
            <div style="overflow:auto;padding:14px 18px;min-height:0;">
                <div class="nl-muted" id="imAllNote" style="font-size:12.5px;margin-bottom:8px;">Newest first. Click an image to see it big.</div>
                <div class="im-grid big" id="imAll"></div>
            </div>
            <div class="im-view" id="imView">
                <div class="nl-muted" style="text-align:center;padding:40px 10px;">Click an image to see it here.</div>
            </div>
        </div>
    </div>
</div>

<div class="cw-modal" id="imModal" aria-hidden="true" style="z-index:2500;">
    <div class="cw-modal-box" style="width:min(860px,100%);">
        <div class="cw-modal-hd">
            <h3><i class="fas fa-image" style="color:#79B63C;"></i> Change image</h3>
            <button type="button" class="nl-btn nl-btn-sm" id="imClose"><i class="fas fa-times"></i> Close</button>
        </div>
        <div style="padding:14px 18px;overflow:auto;">
            <div class="im-cur">
                <img id="imCurImg" alt="">
                <div style="min-width:0;flex:1;">
                    <div style="font-weight:800;margin-bottom:4px;">Current image</div>
                    <div class="nl-muted" id="imCurUrl" style="word-break:break-all;font-size:12px;"></div>
                    <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap;">
                        <input type="url" id="imNewUrl" placeholder="…or paste an image link (https://…)" style="flex:1;min-width:200px;height:34px;">
                        <button type="button" class="nl-btn nl-btn-sm" id="imUseUrl" style="height:34px;">Use link</button>
                    </div>
                </div>
            </div>
            <label class="im-drop" id="imDrop2" style="margin-top:12px;">
                <input type="file" id="imFile2" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
                <i class="fas fa-cloud-upload-alt"></i> <b>Upload a new image</b> — it replaces the current one
            </label>
            <div style="font-weight:800;margin:14px 0 6px;">Or choose from uploaded images</div>
            <div class="im-grid pick" id="imGrid2"></div>
        </div>
    </div>
</div>

<div class="cw-modal" id="phModal" aria-hidden="true" style="z-index:2600;">
    <div class="cw-modal-box" style="width:min(760px,100%);">
        <div class="cw-modal-hd">
            <h3><i class="fas fa-edit" style="color:#F15B62;"></i> Fill placeholders</h3>
            <span class="nl-muted">Type the real content for each one. Leave a box empty to keep that placeholder.</span>
        </div>
        <div style="padding:14px 18px;overflow:auto;" id="phList"></div>
        <div class="cw-modal-ft">
            <button type="button" class="nl-btn" id="phCancel">Cancel</button>
            <button type="button" class="nl-btn nl-btn-primary" id="phApply"><i class="fas fa-check"></i> Apply</button>
        </div>
    </div>
</div>

<div class="cw-modal" id="dvModal" aria-hidden="true">
    <div class="cw-modal-box dv-box">
        <div class="cw-modal-hd">
            <h3><i class="fas fa-tablet-alt" style="color:#F15B62;"></i> Preview on devices &amp; email apps</h3>
            <button type="button" class="nl-btn nl-btn-sm" id="dvClose"><i class="fas fa-times"></i> Close</button>
        </div>
        <div class="dv-bar">
            <div class="f"><label>Device</label>
                <select id="dvDevice">
                    <optgroup label="Phones">
                        <option value="iphone-se">iPhone SE (375 × 667)</option>
                        <option value="iphone-15" selected>iPhone 15 / 14 (393 × 852)</option>
                        <option value="iphone-pro-max">iPhone 15 Pro Max (430 × 932)</option>
                        <option value="galaxy-s23">Samsung Galaxy S23 (360 × 780)</option>
                        <option value="pixel-8">Google Pixel 8 (412 × 915)</option>
                    </optgroup>
                    <optgroup label="Tablets">
                        <option value="ipad-mini">iPad mini (768 × 1024)</option>
                        <option value="ipad-pro">iPad Pro 11" (834 × 1194)</option>
                    </optgroup>
                    <optgroup label="Computers">
                        <option value="laptop">Laptop (1366 × 768)</option>
                        <option value="desktop">Desktop (1920 × 1080)</option>
                    </optgroup>
                    <optgroup label="Added by the team" id="dvMyDevices"></optgroup>
                </select>
            </div>
            <div class="f"><label>&nbsp;</label>
                <span style="display:flex;gap:4px;">
                    <button type="button" class="nl-btn nl-btn-sm" id="dvAddDev" title="Add a device (name + screen size)" style="height:34px;"><i class="fas fa-plus"></i> Add</button>
                    <button type="button" class="nl-btn nl-btn-sm" id="dvDelDev" title="Remove this added device" style="height:34px;display:none;color:#d63c45;"><i class="fas fa-trash"></i></button>
                </span>
            </div>
            <div class="f"><label>Email app</label>
                <select id="dvClient">
                    <option value="gmail">Gmail</option>
                    <option value="yahoo">Yahoo Mail</option>
                    <option value="apple">Apple Mail / iPhone Mail</option>
                    <option value="outlookcom">Outlook.com / Hotmail / new Outlook / Outlook app</option>
                    <option value="outlook">Outlook for Windows (classic desktop)</option>
                    <option value="plain">No app — raw HTML</option>
                    <optgroup label="Added by the team" id="dvMyApps"></optgroup>
                </select>
            </div>
            <div class="f"><label>&nbsp;</label>
                <span style="display:flex;gap:4px;">
                    <button type="button" class="nl-btn nl-btn-sm" id="dvAddApp" title="Add an email app (e.g. Samsung Email, Thunderbird, AOL)" style="height:34px;"><i class="fas fa-plus"></i> Add</button>
                    <button type="button" class="nl-btn nl-btn-sm" id="dvDelApp" title="Remove this added app" style="height:34px;display:none;color:#d63c45;"><i class="fas fa-trash"></i></button>
                </span>
            </div>
            <div class="f"><label>View</label>
                <span class="dv-tg" id="dvView"><button type="button" data-v="open" class="on">Opened email</button><button type="button" data-v="inbox">Inbox list</button></span>
            </div>
            <div class="f"><label>Theme</label>
                <span class="dv-tg" id="dvTheme"><button type="button" data-v="light" class="on"><i class="fas fa-sun"></i> Light</button><button type="button" data-v="dark"><i class="fas fa-moon"></i> Dark</button></span>
            </div>
            <div class="f"><label>Turn</label>
                <span class="dv-tg" id="dvRot"><button type="button" data-v="portrait" class="on">Portrait</button><button type="button" data-v="landscape">Landscape</button></span>
            </div>
            <div class="f"><label>Zoom</label>
                <span class="dv-tg" id="dvZoom"><button type="button" data-v="fit" class="on">Fit</button><button type="button" data-v="100">100%</button></span>
            </div>
        </div>
        <div class="dv-main">
            <div class="dv-stage" id="dvStage"><div class="dv-scale" id="dvScale"></div></div>
            <div class="dv-ai">
                <h4><i class="fas fa-magic" style="color:#F15B62;"></i> AI app check</h4>
                <p class="nl-muted" style="margin:0 0 10px;">AI reads the email and tells what will look wrong in Gmail, Yahoo, Apple Mail, Outlook and dark mode, and finds spelling &amp; grammar mistakes — with fixes. Uses the OpenAI key (a few cents).</p>
                <button type="button" class="nl-btn nl-btn-sm nl-btn-primary js-ai-check" data-target="#dvAiRes" style="box-shadow:none;" <?php echo $aiReady ? '' : 'disabled title="OpenAI key missing in .env"'; ?>><i class="fas fa-magic"></i> Check with AI</button>
                <div id="dvAiRes" class="ai-res" style="margin-top:12px;"></div>
            </div>
        </div>
        <div class="dv-notes" id="dvNotes"></div>
    </div>
</div>

<div class="cw-modal" id="cwAiModal" aria-hidden="true">
    <div class="cw-modal-box">
        <div class="cw-modal-hd">
            <h3 id="cwAiTitle"><i class="fas fa-magic" style="color:#F15B62;"></i> AI draft — review before using</h3>
            <span style="display:flex;gap:8px;align-items:center;">
                <span class="cw-dev" id="cwAiDev"><button type="button" data-dev="desktop" class="on"><i class="fas fa-desktop"></i> Desktop</button><button type="button" data-dev="mobile"><i class="fas fa-mobile-alt"></i> Mobile</button></span>
                <button type="button" class="nl-btn nl-btn-sm" id="cwAiTab" title="Open the AI draft in a new browser tab"><i class="fas fa-external-link-alt"></i> New tab</button>
                <span class="nl-muted" id="cwAiMeta"></span>
            </span>
        </div>
        <div class="cw-modal-bd">
            <div class="pv"><iframe id="cwAiFrame" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" title="AI draft preview"></iframe></div>
            <div class="side">
                <b>Subject</b><div id="cwAiSubj"></div>
                <b>Preheader</b><div id="cwAiPre" class="nl-muted"></div>
                <b>Placeholders like [ADD DATE]</b>
                <div id="cwAiPhWrap" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <span id="cwAiPhN" class="nl-muted"></span>
                    <button type="button" class="nl-btn nl-btn-sm nl-btn-primary" id="cwAiPhBtn" style="box-shadow:none;"><i class="fas fa-pen"></i> Fill them here</button>
                </div>
                <b>Images — click one to change it</b><div id="cwAiImgs" class="im-used"></div>
                <div id="cwAiNotesWrap"><b>AI notes — check these</b><div id="cwAiNotes" style="white-space:pre-wrap;"></div></div>
                <b>Checks</b><ul class="cw-checks" id="cwAiChecks"></ul>
            </div>
        </div>
        <div class="cw-modal-ft">
            <button type="button" class="nl-btn" id="cwAiClose">Discard</button>
            <button type="button" class="nl-btn" id="cwAiAgain"><i class="fas fa-redo"></i> Change my request</button>
            <button type="button" class="nl-btn nl-btn-primary" id="cwAiApply"><i class="fas fa-check"></i> Use this draft</button>
        </div>
    </div>
</div>
<?php
$cfg = json_encode([
    'renderUrl' => base_url('newsletter/campaigns/render'),
    'linksUrl'  => base_url('newsletter/campaigns/check_links'),
    'testUrl'   => base_url('newsletter/campaigns/send_test'),
    'aiUrl'     => base_url('newsletter/campaigns/ai'),
    'aiStatusUrl' => base_url('newsletter/campaigns/ai_status'),
    'imagesUrl'   => base_url('newsletter/campaigns/images'),
    'imageUpUrl'  => base_url('newsletter/campaigns/image_upload'),
    'zipChunkUrl' => base_url('newsletter/campaigns/zip_chunk'),
    'zipDoneUrl'  => base_url('newsletter/campaigns/zip_finish'),
    'pkgUrl'      => base_url('newsletter/campaigns/package_download'),
    'aiCheckUrl' => base_url('newsletter/campaigns/ai_check'),
    'sendUrl'    => base_url('newsletter/campaigns/send'),
    'targets'    => $targets,
    'addTargetUrl' => base_url('newsletter/campaigns/add_target'),
    'deviceSizeUrl' => base_url('newsletter/campaigns/device_size'),
    'aiReady' => (bool) $aiReady,
    'delTargetUrl' => base_url('newsletter/campaigns/delete_target'),
    'engines'    => \App\Models\send_news_latter\Nl_preview_model::ENGINES,
    'deviceTypes' => \App\Models\send_news_latter\Nl_preview_model::DEVICE_TYPES,
    'devicePresets' => \App\Models\send_news_latter\Nl_preview_model::DEVICE_PRESETS,
    'appPresets' => \App\Models\send_news_latter\Nl_preview_model::APP_PRESETS,
    'readOnly'  => $readOnly,
    'shareImgUrl' => base_url('newsletter/campaigns/share_image'),
]);
$extraJs = '<script>var CW = ' . $cfg . ';</script>' . <<<'JS'
<script>
(function () {
    var form = $('#cwForm'), html = $('#cwHtml'), frame = document.getElementById('cwFrame');
    var dirty = false, timer = null, req = null, lastChecks = [];
    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
    // Why an AJAX call failed (HTTP code / bad answer), so a server problem can be traced from the popup.
    function xhrInfo(x, s) {
        var t = String((x && x.responseText) || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160);
        if (window.console) { console.log('Newsletter AJAX failed', s, x && x.status, x && x.responseText); }
        return ' [HTTP ' + ((x && x.status) || 0) + (s === 'parsererror' ? ', answer was not JSON' : '') + (t ? ': ' + t : '') + ']';
    }
    // Links in previews open in a new tab. The <base> goes inside <head>: put before <!doctype> it would
    // switch the preview into quirks mode and render differently from real email apps.
    // Loads HTML into a sandboxed preview iframe through a blob: URL (a real document load, like opening a
    // file) instead of srcdoc. The last blob of each frame is released when it is replaced.
    function showInFrame(frameEl, h) {
        if (frameEl._blobUrl) { URL.revokeObjectURL(frameEl._blobUrl); }
        frameEl.removeAttribute('srcdoc');
        frameEl._blobUrl = URL.createObjectURL(new Blob([withBase(h)], { type: 'text/html;charset=utf-8' }));
        frameEl.src = frameEl._blobUrl;
    }
    function withBase(h) {
        h = h || '';
        var tag = '<base target="_blank">';
        if (/<head\b[^>]*>/i.test(h)) { return h.replace(/<head\b[^>]*>/i, function (m) { return m + tag; }); }
        if (/<html\b[^>]*>/i.test(h)) { return h.replace(/<html\b[^>]*>/i, function (m) { return m + '<head>' + tag + '</head>'; }); }
        return tag + h;
    }

    // ── live preview + checks ──
    function render() {
        if (req) { req.abort(); }
        var data = form.serializeArray();
        data.push({ name: 'preview_email', value: $('#cwAs').val() });
        if (CW.readOnly) { // disabled inputs are not serialized
            form.find(':input[name]').each(function () { data.push({ name: this.name, value: $(this).val() }); });
        }
        req = $.post(CW.renderUrl, $.param(data)).done(function (r) {
            if (!r.ok) { $('#cwWho').text(r.error); return; }
            frame.srcdoc = withBase(r.html || '<p style="font-family:Arial;color:#9aa0aa;padding:40px;text-align:center;">Start on the left: Create with AI, Import package or Paste HTML.</p>');
            var fromName = form.find('[name=from_name]').val() || 'Sender name';
            $('#cwFrom').text(fromName);
            $('#cwAv').text(fromName.trim().charAt(0).toUpperCase() || 'S');
            $('#cwSubj').text(r.subject || '(no subject)');
            $('#cwPre').text(r.preheader || '(no preview text — inbox shows the first words of the email)');
            $('#cwWho').text(r.who);
            showChecks(r.checks || []);
            lastChecks = r.checks || [];
            dvLast = { html: r.html || '', subject: r.subject || '', pre: r.preheader || '' };
            if ($('#dvModal').hasClass('on')) { dvDraw(); }
        });
    }
    function later() { clearTimeout(timer); timer = setTimeout(render, 600); }

    function showChecks(list) {
        var icon = { error: 'fa-times-circle', warning: 'fa-exclamation-triangle', ok: 'fa-check-circle', info: 'fa-info-circle' };
        var order = { error: 0, warning: 1, info: 2, ok: 3 }, n = { error: 0, warning: 0 };
        list.sort(function (a, b) { return order[a[0]] - order[b[0]]; });
        var out = list.map(function (c) {
            if (n[c[0]] !== undefined) { n[c[0]]++; }
            return '<li class="lv-' + c[0] + '"><span class="i"><i class="fas ' + icon[c[0]] + '"></i></span><span class="g">' + esc(c[1]) + '</span><span>' + esc(c[2]) + '</span></li>';
        });
        $('#cwChecks').html(out.join('') || '<li class="nl-muted">Nothing to check yet.</li>');
        $('#cwSum').html(
            (n.error ? '<span class="nl-badge nl-st-hard_bounced">' + n.error + ' to fix</span>' : '') +
            (n.warning ? '<span class="nl-badge nl-st-pending">' + n.warning + ' warning' + (n.warning > 1 ? 's' : '') + '</span>' : '') +
            (!n.error && !n.warning ? '<span class="nl-badge nl-st-subscribed">All good</span>' : ''));
    }

    function size() {
        var kb = Math.ceil(new Blob([html.val()]).size / 1024);
        $('#cwSize').text(html.val() ? kb + ' KB' + (kb > 102 ? ' — Gmail will cut it' : '') : '');
    }

    $('.cw-dev button').on('click', function () {
        $('.cw-dev button').removeClass('on'); $(this).addClass('on');
        $(frame).toggleClass('mobile', $(this).data('dev') === 'mobile');
    });

    // ── editing ──
    if (!CW.readOnly) {
        form.on('input change', ':input', function () {
            if (/^ai_/.test(this.name || '')) { return; } // the AI request box is not part of the newsletter
            dirty = true; $('#cwStatus').text('Unsaved changes'); later(); });
        html.on('input', size);
        // Tab key indents instead of leaving the box.
        html.on('keydown', function (e) {
            if (e.key === 'Tab') {
                e.preventDefault();
                var el = this, s = el.selectionStart;
                el.value = el.value.substring(0, s) + '  ' + el.value.substring(el.selectionEnd);
                el.selectionStart = el.selectionEnd = s + 2;
                html.trigger('input');
            }
        });
        // Personalization buttons insert the tag at the cursor (or into the last focused text box).
        var lastBox = html[0];
        form.on('focus', 'input[name=subject], input[name=preheader], #cwHtml', function () { lastBox = this; });
        $('.cw-tag').on('mousedown', function (e) { e.preventDefault(); }).on('click', function () {
            var t = $(this).data('tag'), el = lastBox, s = el.selectionStart || 0;
            el.value = el.value.substring(0, s) + t + el.value.substring(el.selectionEnd || s);
            el.focus(); el.selectionStart = el.selectionEnd = s + t.length;
            $(el).trigger('input');
        });

        // Save draft without leaving the page (button or Ctrl+S).
        // thenSend: after saving go straight to the Send / schedule page ("Save & send").
        function save(thenSend) {
            var btn = $('#cwSave, #cwSaveSend').prop('disabled', true);
            $('#cwStatus').text('Saving…');
            $.ajax({ url: form.attr('action'), type: 'POST', data: form.serialize(), headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .done(function (r) {
                    if (!r.ok) {
                        $('#cwStatus').text('Not saved');
                        Swal.fire('Not saved', r.error, 'error');
                        return;
                    }
                    dirty = false;
                    $('#cwStatus').text('Saved at ' + r.saved_at);
                    if (thenSend === true) {
                        window.location.href = CW.sendUrl + '/' + r.id;
                    } else if (!form.find('[name=id]').val()) {
                        window.location.href = r.edit_url; // new draft → its own edit page (adds Duplicate / HTML buttons)
                    }
                })
                .fail(function () { $('#cwStatus').text('Not saved'); Swal.fire('Not saved', 'Could not reach the server. Your text is still here — try again.', 'error'); })
                .always(function () { btn.prop('disabled', false); });
        }
        $('#cwSaveSend').on('click', function () { save(true); });
        form.on('submit', function (e) { e.preventDefault(); save(); });
        $(document).on('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); save(); }
        });
        window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    }
    $('#cwAs').on('input', later);

    // ── broken links / images ──
    $('#cwLinks').on('click', function () {
        var btn = $(this).prop('disabled', true);
        $('#cwLinksNote').text('Checking… this can take a few seconds.');
        $.post(CW.linksUrl, { html_body: html.val() }).done(function (r) {
            if (!r.ok) { $('#cwLinksNote').text(r.error); return; }
            var bad = r.results.filter(function (x) { return !x.ok; });
            $('#cwLinksNote').text(r.results.length ? (bad.length ? bad.length + ' of ' + r.results.length + ' do not open.' : 'All ' + r.results.length + ' links and images open.') : 'No links or images to check.');
            if (!r.results.length) { $('#cwLinkRes').empty(); return; }
            var rows = (bad.length ? bad : r.results).map(function (x) {
                return '<tr><td>' + esc(x.type) + '</td><td>' + esc(x.url) + '</td><td style="white-space:nowrap;color:' + (x.ok ? '#4d8a1f' : '#d63c45') + ';font-weight:700;">' + esc(x.note) + '</td></tr>';
            });
            $('#cwLinkRes').html('<div class="nl-table-wrap" style="border:1px solid #eef0f2;box-shadow:none;"><table class="nl-table cw-links"><tr><th>Type</th><th>Address</th><th>Result</th></tr>' + rows.join('') + '</table></div>'
                + (r.limited ? '<div class="cw-help">Only the first 80 addresses were checked.</div>' : ''));
        }).fail(function () { $('#cwLinksNote').text('Check failed — try again.'); })
          .always(function () { btn.prop('disabled', false); });
    });

    // ── AI assistant ──
    var aiDraft = null, aiTimer = null;
    function aiMode() { return form.find('[name=ai_mode]:checked').val(); }
    // ── "Build your newsletter" tabs: Create with AI · Change with AI · Import package · Paste HTML ──
    function stShow(name) {
        $('#stTabs button').removeClass('on').filter('[data-st="' + name + '"]').addClass('on');
        $('.st-panel').removeClass('on').filter(function () { return (' ' + $(this).data('st') + ' ').indexOf(' ' + name + ' ') >= 0; }).addClass('on');
        if (name === 'create' || name === 'change') {
            var want = name === 'change' ? 'revise' : 'create';
            if (aiMode() !== want) { form.find('[name=ai_mode][value=' + want + ']').prop('checked', true).trigger('change'); }
        }
    }
    $('#stTabs').on('click', 'button', function () { stShow($(this).data('st')); });
    form.on('change', '[name=ai_mode]', function () {
        var rev = aiMode() === 'revise';
        $('.cw-ai-style').toggle(!rev);
        $('#cwAiPrompt').attr('placeholder', rev
            ? 'What should change? e.g. "Make the hero title shorter", "Add a section about the Nov 12 Express Entry draw: 3,000 invitations, CRS 520, link …", "Change the button colour to coral", "Make a new picture for the LMIA card".'
            : $('#cwAiPrompt').data('ph'));
        $('#stAiHint').html(rev
            ? 'Say in your own words what to change in the newsletter on the right. Everything else stays the same. You see the result before it is used.'
            : 'Write or paste what this newsletter should say: topics, short text, links, draw numbers. The AI designs the full email. Uploaded image links (Images → Give to AI) are used as they are.');
        // keep the tabs in step when another button switches the mode (e.g. "Ask AI to fix these")
        if ($('#stTabs').length) {
            var t = rev ? 'change' : 'create';
            $('#stTabs button').removeClass('on').filter('[data-st="' + t + '"]').addClass('on');
            $('.st-panel').removeClass('on').filter('[data-st~="create"]').addClass('on');
        }
    });
    $('#cwAiPrompt').data('ph', $('#cwAiPrompt').attr('placeholder'));
    if ($('#stTabs').length) {
        stShow(html.val().trim() ? 'change' : 'create');
        form.find('[name=ai_mode]:checked').trigger('change');
    }
    $('#cwAiGo').on('click', function () {
        var btn = $(this);
        if (!$('#cwAiPrompt').val().trim()) { Swal.fire('Write with AI', 'Write what the newsletter should say, or what to change.', 'warning'); return; }
        if (aiMode() === 'revise' && !html.val().trim()) { Swal.fire('Change with AI', 'There is no newsletter to change yet — use "Create with AI", "Import package" or "Paste HTML" first.', 'warning'); return; }
        var t0 = Date.now(), withImg = $('#cwAiImages').is(':checked');
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Working…');
        aiTimer = setInterval(function () {
            var s = Math.round((Date.now() - t0) / 1000);
            $('#cwAiNote').text((withImg && s > 60 ? 'Writing and making the images… ' : 'The AI is writing… ') + s + 's (' + (withImg ? 'with images this takes 2–5 minutes' : 'a full newsletter can take 1–2 minutes') + ' — keep this page open)');
        }, 1000);
        aiRequest(form.serialize(), function (r) {
            clearInterval(aiTimer); btn.prop('disabled', false).html('<i class="fas fa-magic"></i> Ask AI');
            if (!r.ok) { $('#cwAiNote').text(''); Swal.fire('AI could not finish', r.error, 'error'); return; }
            aiDraft = r;
            showAiDraft(r);
            $('#cwAiNote').text('Draft ready in ' + r.seconds + 's (' + (r.tokens_in + r.tokens_out).toLocaleString() + ' tokens). Review it in the window.');
        });
    });
    /**
     * Runs an AI request as a background job: the POST answers at once with a job id and the page
     * asks for the result every 3 seconds. A long newsletter can take 2–3 minutes, which is longer than
     * the hosting lets one web request stay open ("Could not reach the server"). done(r) gets the
     * normal AI answer, or {ok:false, error}.
     */
    function aiRequest(dataStr, done) {
        var bytes = new Uint8Array(16), job = '', t0 = Date.now(), finished = false, postErr = '', poll = null;
        (window.crypto || window.msCrypto).getRandomValues(bytes);
        for (var i = 0; i < bytes.length; i++) { job += ('0' + bytes[i].toString(16)).slice(-2); }
        function finish(r) {
            if (finished) { return; }
            finished = true;
            clearInterval(poll);
            done(r);
        }
        $.ajax({ url: CW.aiUrl, type: 'POST', data: dataStr + '&ai_job=' + job, timeout: 120000 })
            .done(function (r) { if (r && !r.pending) { finish(r); } }) // checks that failed before the AI started
            .fail(function (x, s) { postErr = xhrInfo(x, s); });          // keep asking: the job may still be running
        poll = setInterval(function () {
            if (Date.now() - t0 > 780000) {
                finish({ ok: false, error: 'The AI did not finish within 13 minutes. Try a shorter request, or one section at a time.' });
                return;
            }
            $.ajax({ url: CW.aiStatusUrl + '/' + job, dataType: 'json', cache: false }).done(function (r) {
                if (r.pending) { return; }
                if (r.missing) {
                    // The job never started: the POST itself was refused (firewall, login, server error).
                    if (postErr || Date.now() - t0 > 30000) {
                        finish({ ok: false, error: 'Could not reach the server — try again.' + postErr });
                    }
                    return;
                }
                finish(r);
            });
        }, 3000);
    }
    // The big review window shows either an AI draft or (r.current) the newsletter that is on the page / saved.
    function showAiDraft(r) {
        var cur = !!r.current;
        $('#cwAiTitle').html(cur ? '<i class="fas fa-expand" style="color:#F15B62;"></i> Preview — change images and fill placeholders'
            : '<i class="fas fa-magic" style="color:#F15B62;"></i> AI draft — review before using');
        $('#cwAiNotesWrap, #cwAiAgain, #cwAiMeta').toggle(!cur);
        $('#cwAiClose').text(cur ? 'Close' : 'Discard');
        $('#cwAiApply').html('<i class="fas fa-check"></i> ' + (cur ? 'Use these changes' : 'Use this draft'));
        showInFrame(document.getElementById('cwAiFrame'), r.preview);
        $('#cwAiSubj').text(r.subject || '(no subject)');
        $('#cwAiPre').text(r.preheader || '(no preheader)');
        $('#cwAiNotes').text(r.notes || '—');
        aiImgList();
        aiPhInfo();
        $('#cwAiMeta').text(cur ? '' : r.model + ' · ' + r.seconds + 's · ' + (r.tokens_in + r.tokens_out).toLocaleString() + ' tokens');
        aiChecksDraw(r.checks || []);
        $('#cwAiModal').addClass('on').attr('aria-hidden', 'false');
    }
    function aiChecksDraw(list) {
        var icon = { error: 'fa-times-circle', warning: 'fa-exclamation-triangle', ok: 'fa-check-circle', info: 'fa-info-circle' };
        var order = { error: 0, warning: 1, info: 2, ok: 3 };
        $('#cwAiChecks').html(list.slice().sort(function (a, b) { return order[a[0]] - order[b[0]]; }).map(function (c) {
            return '<li class="lv-' + c[0] + '"><span class="i"><i class="fas ' + icon[c[0]] + '"></i></span><span>' + esc(c[2]) + '</span></li>';
        }).join(''));
    }
    // After a change inside the big window (placeholder filled, image changed) the checks run again on that version.
    function aiRecheck() {
        if (!aiDraft) { return; }
        var data = form.serializeArray().filter(function (x) { return ['html_body', 'subject', 'preheader'].indexOf(x.name) < 0; });
        data.push({ name: 'html_body', value: aiDraft.html }, { name: 'subject', value: aiDraft.subject || '' }, { name: 'preheader', value: aiDraft.preheader || '' });
        $.post(CW.renderUrl, $.param(data)).done(function (r) {
            if (r.ok && aiDraft) { aiDraft.checks = r.checks || []; aiChecksDraw(aiDraft.checks); }
        });
    }
    // Open the AI draft full-size in a new tab. The email sits in a sandboxed iframe there too, so nothing in
    // its HTML can run as the CRM page.
    $('#cwAiTab').on('click', function () {
        if (!aiDraft) { return; }
        var w = window.open('', '_blank');
        if (!w) { Swal.fire('New tab', 'The browser blocked the new tab — allow pop-ups for this site.', 'warning'); return; }
        w.document.write('<!doctype html><html><head><meta charset="utf-8"><title>AI draft preview</title></head>' +
            '<body style="margin:0"><iframe sandbox="allow-popups allow-popups-to-escape-sandbox" style="border:0;width:100vw;height:100vh;color-scheme:light;display:block"></iframe></body></html>');
        w.document.close();
        showInFrame(w.document.querySelector('iframe'), aiDraft.preview);
        w.opener = null;
    });
    function closeAi() { $('#cwAiModal').removeClass('on').attr('aria-hidden', 'true'); }
    $('#cwAiDev button').on('click', function () {
        $('#cwAiDev button').removeClass('on'); $(this).addClass('on');
        $('#cwAiFrame').toggleClass('mobile', $(this).data('dev') === 'mobile');
    });
    $('#cwAiClose').on('click', function () {
        if (aiDraft && aiDraft.current && aiDraft.changed) {
            Swal.fire({ type: 'warning', title: 'Close without using the changes?', text: 'The images / placeholders you changed in this window are not in the newsletter yet.', showCancelButton: true, confirmButtonText: 'Close anyway', cancelButtonText: 'Back' })
                .then(function (res) { if (res.value) { aiDraft = null; closeAi(); } });
            return;
        }
        aiDraft = null; aiFixOrigin = false; closeAi();
    });
    // "Open big preview": the newsletter on the page (also after Save draft) in the big window.
    $('#cwBigOpen').on('click', function () {
        if (!html.val().trim()) { Swal.fire('Preview', 'There is no newsletter yet — start on the left.', 'info'); return; }
        var open = function () {
            aiDraft = { current: true, changed: false, html: html.val(), preview: dvLast.html || html.val(), checks: lastChecks,
                subject: form.find('[name=subject]').val() || '', preheader: form.find('[name=preheader]').val() || '' };
            showAiDraft(aiDraft);
        };
        if (dvLast.html) { open(); } else { render(); setTimeout(open, 900); }
    });
    $('#cwAiAgain').on('click', function () { closeAi(); $('#cwAiPrompt').focus(); });
    $(document).on('keydown', function (e) {
        if (e.key !== 'Escape') { return; }
        if ($('#imModal').hasClass('on')) { imPicked(null); return; } // the image window sits on top of the AI window
        if ($('#imAllModal').hasClass('on')) { imAllClose(); return; }
        if ($('#cwAiModal').hasClass('on')) { closeAi(); }
    });
    $('#cwAiApply').on('click', function () {
        if (!aiDraft) { return; }
        var apply = function () {
            html.val(aiDraft.html);
            if (aiDraft.subject) { form.find('[name=subject]').val(aiDraft.subject); }
            if (aiDraft.preheader) { form.find('[name=preheader]').val(aiDraft.preheader); }
            closeAi();
            html.trigger('input'); // marks unsaved + refreshes preview and checks
            if (aiDraft.current) {
                $('#cwStatus').text('Changes from the preview applied — Save draft');
                aiDraft = null;
                return;
            }
            if ($('#stTabs').length) { $('#cwAiPrompt').val(''); stShow('change'); } // next step: change it with AI
            // A fix from "Check with AI" was applied → check the NEW html again, so the result shows what is left.
            if (aiFixOrigin) {
                aiFixOrigin = false;
                $('#dvAiRes').html('<span class="nl-muted">Draft applied — the new check runs in "Checks before sending".</span>');
                var mainBtn = $('.js-ai-check[data-target="#cwAiCheckRes"]');
                $('html, body').animate({ scrollTop: mainBtn.offset().top - 120 }, 300);
                mainBtn.click();
            }
            $('#cwAiNote').text('Draft applied. Check it, then Save draft. (Ctrl+Z in the HTML box does not undo this — use Discard next time if unsure.)');
        };
        if (html.val().trim() && aiMode() === 'create' && !aiDraft.current) {
            Swal.fire({ type: 'warning', title: 'Replace the current HTML?', text: 'The newsletter HTML, subject and preheader will be replaced by the AI draft.', showCancelButton: true, confirmButtonText: 'Replace', cancelButtonText: 'Cancel' })
                .then(function (res) { if (res.value) { apply(); } });
        } else {
            apply();
        }
    });

    // ── Devices & email apps preview (simulation — exact app screenshots need Litmus / Email on Acid) ──
    var dvLast = { html: '', subject: '', pre: '' };
    var DV_DEV = {
        'iphone-se': { w: 375, h: 667, k: 'phone', n: 'iPhone SE' }, 'iphone-15': { w: 393, h: 852, k: 'phone', n: 'iPhone 15' },
        'iphone-pro-max': { w: 430, h: 932, k: 'phone', n: 'iPhone 15 Pro Max' }, 'galaxy-s23': { w: 360, h: 780, k: 'phone', n: 'Galaxy S23' },
        'pixel-8': { w: 412, h: 915, k: 'phone', n: 'Pixel 8' }, 'ipad-mini': { w: 768, h: 1024, k: 'tablet', n: 'iPad mini' },
        'ipad-pro': { w: 834, h: 1194, k: 'tablet', n: 'iPad Pro 11"' }, 'laptop': { w: 1366, h: 768, k: 'desktop', n: 'Laptop' },
        'desktop': { w: 1920, h: 1080, k: 'desktop', n: 'Desktop' }
    };
    var DV_APP = {
        gmail:      { name: 'Gmail',      bar: '#ffffff', fg: '#444746', av: '#1a73e8', note: 'Gmail supports @media rules and most CSS. It hides everything after ~102 KB ("Message clipped") and drops ALL <style> CSS when it is over 16 KB. The Gmail app with non-Gmail accounts may ignore <style> completely.' },
        yahoo:      { name: 'yahoo!mail', bar: '#6001d2', fg: '#ffffff', av: '#6001d2', note: 'Yahoo Mail supports @media rules and most CSS (it renames classes, which does not change the look).' },
        apple:      { name: 'Mail',       bar: '#f6f6f8', fg: '#007aff', av: '#8e8e93', note: 'Apple Mail / iPhone Mail use WebKit — the best support. This is very close to the real look.' },
        outlookcom: { name: 'Outlook',    bar: '#0f6cbd', fg: '#ffffff', av: '#0f6cbd', note: 'Outlook.com, the new Outlook and the Outlook phone apps support @media rules and most CSS.' },
        outlook:    { name: 'Outlook',    bar: '#0f6cbd', fg: '#ffffff', av: '#0f6cbd', note: 'Outlook for Windows (classic) uses the Word engine. Removed in this preview: rounded corners, max-width, shadows, CSS background images, animations and all @media (mobile) rules. Layout must come from tables and widths.' },
        plain:      null
    };
    var dv = { device: 'iphone-15', client: 'gmail', view: 'open', theme: 'light', rot: 'portrait', zoom: 'fit' };
    // Built-in app → its own rules; an app added by the team → the built-in app it "renders like".
    function dvEngine() { var a = DV_APP[dv.client]; return a && a.engine ? a.engine : dv.client; }

    // ── devices / apps added by the team (stored in the database, shared) ──
    function dvContrast(hex) {
        var r = parseInt(hex.substr(1, 2), 16), g = parseInt(hex.substr(3, 2), 16), b = parseInt(hex.substr(5, 2), 16);
        return (r * 299 + g * 587 + b * 114) / 1000 > 150 ? '#1f1f1f' : '#ffffff';
    }
    function dvAddTarget(t) {
        if (t.kind === 'device') {
            DV_DEV['c' + t.id] = { w: +t.width, h: +t.height, k: t.device_type, n: t.name, custom: t.id };
            $('#dvMyDevices').append($('<option/>').val('c' + t.id).text(t.name + ' (' + t.width + ' × ' + t.height + ')'));
        } else {
            var base = DV_APP[t.engine];
            DV_APP['c' + t.id] = { name: t.name, bar: t.color, fg: dvContrast(t.color), av: t.color, engine: t.engine, custom: t.id,
                note: 'Added app "' + t.name + '" — simulated with ' + (CW.engines[t.engine] || t.engine) + ' rules. ' + (base ? base.note : 'Raw HTML in a browser.') };
            $('#dvMyApps').append($('<option/>').val('c' + t.id).text(t.name));
        }
        dvGroups();
    }
    function dvGroups() {
        $('#dvMyDevices').toggle($('#dvMyDevices option').length > 0);
        $('#dvMyApps').toggle($('#dvMyApps option').length > 0);
    }
    (CW.targets || []).forEach(dvAddTarget);
    dvGroups();

    function dvSaveTarget(data, selectId, key) {
        $.post(CW.addTargetUrl, data).done(function (r) {
            if (!r.ok) { Swal.fire('Not added', r.error, 'error'); return; }
            dvAddTarget(r.target);
            dv[key] = 'c' + r.target.id;
            $(selectId).val(dv[key]);
            dvDraw();
        }).fail(function () { Swal.fire('Not added', 'Could not reach the server — try again.', 'error'); });
    }
    $('#dvAddDev').on('click', function () {
        var types = $.map(CW.deviceTypes, function (label, k) { return '<option value="' + k + '">' + esc(label) + '</option>'; }).join('');
        var presets = '<option value="">— or type your own below —</option>' + $.map(CW.devicePresets, function (list, group) {
            return '<optgroup label="' + esc(group) + '">' + list.map(function (p) {
                return '<option data-w="' + p[1] + '" data-h="' + p[2] + '">' + esc(p[0]) + ' (' + p[1] + ' × ' + p[2] + ')</option>';
            }).join('') + '</optgroup>';
        }).join('');
        Swal.fire({
            title: 'Add a device', showCancelButton: true, confirmButtonText: 'Add', focusConfirm: false,
            html: '<div style="text-align:left;font-size:13px;">' +
                '<label>Pick a common one</label><select id="swP" class="swal2-select" style="display:block;width:100%;margin:4px 0 12px;">' + presets + '</select>' +
                '<label>Name</label><div style="display:flex;gap:6px;align-items:center;">' +
                '<input id="swN" class="swal2-input" maxlength="60" placeholder="e.g. Vivo V29, Samsung Galaxy A35" style="margin:4px 0;flex:1;">' +
                '<button type="button" id="swFind" class="nl-btn nl-btn-sm nl-btn-outline" style="white-space:nowrap;height:38px;"' + (CW.aiReady ? '' : ' disabled title="OpenAI key missing"') + '><i class="fas fa-search"></i> Find size</button></div>' +
                '<div id="swFindNote" style="font-size:12px;color:#6b7280;min-height:16px;margin:2px 0 8px;">Type a model name — the size fills in by itself.</div>' +
                '<label>Screen size in CSS pixels — width × height</label><div style="display:flex;gap:8px;">' +
                '<input id="swW" type="number" min="240" max="2560" class="swal2-input" placeholder="width e.g. 384" style="margin:4px 0 10px;">' +
                '<input id="swH" type="number" min="300" max="2000" class="swal2-input" placeholder="height e.g. 854" style="margin:4px 0 10px;"></div>' +
                '<label>Type</label><select id="swT" class="swal2-select" style="display:block;width:100%;margin:4px 0 8px;">' + types + '</select>' +
                '<p style="color:#6b7280;font-size:12px;margin:0;">Tip: search "&lt;phone name&gt; viewport size". Use the viewport (CSS) size, not the screen resolution — e.g. iPhone 15 = 393 × 852.</p></div>',
            preConfirm: function () { return { kind: 'device', name: $('#swN').val(), width: $('#swW').val(), height: $('#swH').val(), device_type: $('#swT').val() }; }
        }).then(function (res) { if (res.value) { dvSaveTarget(res.value, '#dvDevice', 'device'); } });
    });
    $('#dvAddApp').on('click', function () {
        var engines = $.map(CW.engines, function (label, k) { return '<option value="' + k + '">' + esc(label) + '</option>'; }).join('');
        var presets = '<option value="">— or type your own below —</option>' + CW.appPresets.map(function (p) {
            return '<option data-e="' + p[1] + '" data-c="' + p[2] + '">' + esc(p[0]) + '</option>';
        }).join('');
        Swal.fire({
            title: 'Add an email app', showCancelButton: true, confirmButtonText: 'Add', focusConfirm: false,
            html: '<div style="text-align:left;font-size:13px;">' +
                '<label>Pick a common one</label><select id="swPA" class="swal2-select" style="display:block;width:100%;margin:4px 0 12px;">' + presets + '</select>' +
                '<label>Name</label><input id="swN" class="swal2-input" maxlength="60" placeholder="e.g. Samsung Email, Thunderbird, AOL Mail" style="margin:4px 0 10px;">' +
                '<label>Renders like</label><select id="swE" class="swal2-select" style="display:block;width:100%;margin:4px 0 10px;">' + engines + '</select>' +
                '<label>Header colour</label><input id="swC" type="color" value="#1f2430" style="display:block;width:70px;height:36px;margin:4px 0 8px;border:0;">' +
                '<p style="color:#6b7280;font-size:12px;margin:0;">"Renders like" decides which CSS rules are simulated. Most phone apps (Samsung Email, iOS apps) render like Apple Mail / WebKit; desktop Outlook-based programs like Outlook for Windows. "Check with AI" also reviews the apps you add.</p></div>',
            preConfirm: function () { return { kind: 'app', name: $('#swN').val(), engine: $('#swE').val(), color: $('#swC').val() }; }
        }).then(function (res) { if (res.value) { dvSaveTarget(res.value, '#dvClient', 'client'); } });
    });
    // Size by device name: ready-made list first, otherwise the AI (an estimate — shown so it can be checked).
    var swLastLookup = '';
    function swFindSize(force) {
        var name = $.trim($('#swN').val());
        if (!name || (!force && (name === swLastLookup || $('#swW').val()))) { return; }
        swLastLookup = name;
        var note = $('#swFindNote').css('color', '#6b7280').html('<i class="fas fa-spinner fa-spin"></i> Looking up the screen size of "' + esc(name) + '"…');
        $('#swFind').prop('disabled', true);
        $.post(CW.deviceSizeUrl, { name: name }).done(function (r) {
            if (!r.ok) { note.css('color', '#d63c45').text(r.error); return; }
            if (!r.width) { note.css('color', '#d63c45').text(r.note || 'No size found — please enter it yourself.'); return; }
            $('#swW').val(r.width); $('#swH').val(r.height); $('#swT').val(r.type);
            // Use the official spelling only when that exact model was found — otherwise keep what was typed.
            if (r.found && r.name && r.name.toLowerCase() !== name.toLowerCase()) { $('#swN').val(r.name); swLastLookup = r.name; }
            var conf = { high: '#4d8a1f', medium: '#a8760a', low: '#d63c45' }[r.confidence] || '#6b7280';
            note.css('color', conf).text((r.source === 'list' ? '✓ ' : (r.confidence === 'high' ? '✓ AI: ' : '⚠ AI estimate (' + r.confidence + ' confidence) — please check: ')) +
                r.width + ' × ' + r.height + (r.note ? ' · ' + r.note : ''));
        }).fail(function () { note.css('color', '#d63c45').text('Could not look it up — enter the size yourself.'); })
          .always(function () { $('#swFind').prop('disabled', !CW.aiReady); });
    }
    $(document).on('click', '#swFind', function () { swFindSize(true); });
    $(document).on('blur', '#swN', function () { if ($('#swFind').length) { swFindSize(false); } });
    $(document).on('keydown', '#swN', function (e) { if (e.key === 'Enter' && $('#swFind').length) { e.preventDefault(); swFindSize(true); } });
    $(document).on('input', '#swN', function () { if ($('#swFind').length) { $('#swW, #swH').val(''); } }); // new name → old size no longer valid

    // Picking a ready-made device / app fills the fields (they can still be changed before "Add").
    $(document).on('change', '#swP', function () {
        var o = $(this).find('option:selected');
        if (!o.data('w')) { return; }
        $('#swN').val(o.text().replace(/\s*\(\d+ × \d+\)$/, ''));
        $('#swW').val(o.data('w'));
        $('#swH').val(o.data('h'));
        var w = +o.data('w');
        $('#swT').val(w < 600 ? 'phone' : (w < 1100 ? 'tablet' : 'desktop'));
    });
    $(document).on('change', '#swPA', function () {
        var o = $(this).find('option:selected');
        if (!o.data('e')) { return; }
        $('#swN').val(o.text());
        $('#swE').val(o.data('e'));
        $('#swC').val(o.data('c'));
    });
    function dvRemove(key, selectId, fallback) {
        var item = (key === 'device' ? DV_DEV : DV_APP)[dv[key]];
        if (!item || !item.custom) { return; }
        Swal.fire({ type: 'warning', title: 'Remove "' + (item.n || item.name) + '"?', text: 'It is removed for everyone on the team.', showCancelButton: true, confirmButtonText: 'Remove', cancelButtonText: 'Cancel' })
            .then(function (res) {
                if (!res.value) { return; }
                $.post(CW.delTargetUrl + '/' + item.custom).done(function () {
                    $(selectId + ' option[value="' + dv[key] + '"]').remove();
                    delete (key === 'device' ? DV_DEV : DV_APP)[dv[key]];
                    dv[key] = fallback;
                    $(selectId).val(fallback);
                    dvGroups();
                    dvDraw();
                });
            });
    }
    $('#dvDelDev').on('click', function () { dvRemove('device', '#dvDevice', 'iphone-15'); });
    $('#dvDelApp').on('click', function () { dvRemove('client', '#dvClient', 'gmail'); });

    function stripBlocks(css, at) { // removes "@media … { … }" (nested braces) blocks
        var out = '', i = 0;
        while (i < css.length) {
            var p = css.toLowerCase().indexOf(at, i);
            if (p < 0) { out += css.slice(i); break; }
            out += css.slice(i, p);
            var o = css.indexOf('{', p); if (o < 0) { break; }
            var depth = 1, j = o + 1;
            while (j < css.length && depth > 0) { if (css[j] === '{') { depth++; } else if (css[j] === '}') { depth--; } j++; }
            i = j;
        }
        return out;
    }
    function dvSimulate(src, client, dark, notes) {
        var doc = new DOMParser().parseFromString(src || '<p style="font-family:Arial;color:#9aa0aa;padding:40px;text-align:center;">Start on the left: Create with AI, Import package or Paste HTML.</p>', 'text/html');
        $(doc).find('script').remove();
        var styles = $(doc).find('style'), cssLen = 0;
        styles.each(function () { cssLen += this.textContent.length; });
        if (client === 'gmail' && cssLen > 16384) {
            styles.remove();
            notes.push('<b>Gmail:</b> your CSS is ' + Math.round(cssLen / 1024) + ' KB (over 16 KB), so Gmail removes it — mobile rules are lost.');
        }
        if (client === 'outlook') {
            var drop = /(border-radius|max-width|min-width|box-shadow|background-image|animation[\w-]*|transition[\w-]*|opacity|object-fit)\s*:[^;"]*;?/gi;
            styles.each(function () { this.textContent = stripBlocks(stripBlocks(this.textContent, '@media'), '@keyframes').replace(drop, ''); });
            $(doc).find('[style]').each(function () {
                this.setAttribute('style', this.getAttribute('style').replace(drop, '').replace(/background\s*:[^;]*url\([^)]*\)[^;]*;?/gi, ''));
            });
        }
        if (client === 'gmail') {
            var size = new Blob([src]).size;
            if (size > 102 * 1024) {
                var body = doc.body.innerHTML;
                doc.body.innerHTML = body.substring(0, Math.max(0, body.length - (size - 102 * 1024))) +
                    '<div style="font-family:Arial;font-size:13px;color:#5f6368;padding:12px 16px;">[Message clipped]&nbsp; <u style="color:#1a73e8;">View entire message</u></div>';
                notes.push('<b>Gmail:</b> the email is ' + Math.round(size / 1024) + ' KB — Gmail cuts it at ~102 KB (the footer/unsubscribe may be hidden).');
            }
        }
        if (dark) {
            var declares = /color-scheme|prefers-color-scheme/i.test(src);
            if (client === 'apple' && !declares) {
                notes.push('<b>Dark mode:</b> Apple Mail keeps this email light, because the HTML does not declare dark-mode support (no color-scheme meta / prefers-color-scheme CSS).');
            } else if (client === 'apple') {
                notes.push('<b>Dark mode:</b> Apple Mail uses the email\'s own dark-mode CSS — shown here as it really renders.');
            } else {
                $(doc.head).append('<style>html{filter:invert(1) hue-rotate(180deg);background:#fff;}img,picture,video,[background],[style*="background-image"]{filter:invert(1) hue-rotate(180deg);}</style>');
                notes.push('<b>Dark mode (approximate):</b> colours are inverted the way the Gmail and Outlook apps do it; photos stay as they are. Check logos with transparent backgrounds and dark text on images.');
            }
        }
        return '<!doctype html>' + doc.documentElement.outerHTML;
    }
    function dvHeader(app, isDesk, dark) {
        var from = form.find('[name=from_name]').val() || 'Sender', mail = form.find('[name=from_email]').val() || '';
        var h = $('<div class="dv-app"/>').toggleClass('dark', dark && dvEngine() !== 'apple');
        var top = $('<div class="top"/>').css({ background: dark && app.bar === '#ffffff' ? '#1f1f1f' : app.bar, color: dark && app.bar === '#ffffff' ? '#e8eaed' : app.fg });
        if (dv.client === 'apple') { top.html('<span>&lsaquo; Inbox</span><span class="sp"></span><i class="far fa-trash-alt"></i><i class="fas fa-reply"></i>'); }
        else if (dv.client === 'gmail') { top.html('<i class="fas fa-arrow-left"></i>' + (isDesk ? '<span>Gmail</span>' : '') + '<span class="sp"></span><i class="fas fa-archive"></i><i class="far fa-trash-alt"></i><i class="far fa-envelope"></i><i class="fas fa-ellipsis-v"></i>'); }
        else { top.html('<i class="fas fa-arrow-left"></i><span>' + esc(app.name) + '</span><span class="sp"></span><i class="far fa-trash-alt"></i><i class="fas fa-ellipsis-h"></i>'); }
        h.append(top);
        if (dv.view === 'open') {
            h.append($('<div class="subj"/>').text(dvLast.subject || '(no subject)'));
            h.append('<div class="from"><div class="av" style="background:' + app.av + '">' + esc(from.trim().charAt(0).toUpperCase() || 'S') + '</div><div><div><span class="nm">' + esc(from) +
                '</span> <span class="ad">&lt;' + esc(mail) + '&gt;</span></div><div class="ad">to me · now</div></div></div>');
        }
        return h;
    }
    function dvInbox(app, dark) {
        var from = form.find('[name=from_name]').val() || 'Sender';
        var box = $('<div class="dv-inbox"/>').toggleClass('dark', dark);
        box.append('<div class="row unread"><div class="av" style="background:' + (app ? app.av : '#F15B62') + '">' + esc(from.trim().charAt(0).toUpperCase() || 'S') + '</div><div class="tx">' +
            '<div class="n">' + esc(from) + ' <span style="float:right;font-weight:400;font-size:12px;color:#6b7280;">now</span></div>' +
            '<div class="s">' + esc(dvLast.subject || '(no subject)') + '</div><div class="p">' + esc(dvLast.pre || 'No preview text — the inbox shows the first words of the email') + '</div></div></div>');
        for (var i = 0; i < 6; i++) { box.append('<div class="row ghost"><div class="av" style="background:#d6d9de"></div><div class="tx"><div style="width:40%">x</div><div style="width:85%">x</div><div style="width:70%">x</div></div></div>'); }
        return box;
    }
    function dvDraw() {
        var d = DV_DEV[dv.device], app = DV_APP[dv.client], dark = dv.theme === 'dark', notes = [];
        $('#dvDelDev').toggle(!!d.custom);
        $('#dvDelApp').toggle(!!(app && app.custom));
        var land = dv.rot === 'landscape' && d.k !== 'desktop';
        var W = land ? d.h : d.w, H = land ? d.w : d.h;
        var dev = $('<div class="dv-device"/>').addClass(d.k === 'phone' ? '' : d.k);
        var scr = $('<div class="dv-screen"/>').css({ width: W, height: H });
        if (app) { scr.append(dvHeader(app, d.k === 'desktop', dark)); }
        dev.append(scr);
        $('#dvScale').empty().append(dev);
        if (dv.view === 'inbox') {
            scr.append(dvInbox(app, dark));
        } else {
            var f = $('<iframe sandbox="allow-popups allow-popups-to-escape-sandbox" title="Device preview"></iframe>');
            scr.append(f);
            // Apple Mail in dark mode really applies @media (prefers-color-scheme: dark) — let the iframe do the same.
            f.css('color-scheme', dark && dvEngine() === 'apple' && /color-scheme|prefers-color-scheme/i.test(dvLast.html) ? 'dark' : 'light');
            f[0].srcdoc = withBase(dvSimulate(dvLast.html, dvEngine(), dark, notes));
        }
        dvFit();
        notes.unshift('<b>' + esc(d.n) + '</b> — screen ' + W + ' px wide' + (W < 620 ? ' (mobile @media rules apply)' : '') + '. ' + (app ? esc(app.note) : 'Raw HTML in a browser.'));
        if (dvEngine() === 'outlook' && d.k !== 'desktop') { notes.push('Outlook for Windows is a desktop program — on phones people use the Outlook app (choose "Outlook.com / new Outlook / Outlook app").'); }
        notes.push('<i>This is a simulation. Exact screenshots from the real apps need a paid service such as Litmus or Email on Acid.</i>');
        $('#dvNotes').html(notes.join('<br>'));
    }
    function dvFit() {
        var dev = $('#dvScale .dv-device'), st = $('#dvStage');
        var ow = dev.outerWidth(), oh = dev.outerHeight();
        var s = dv.zoom === 'fit' ? Math.min(1, (st.innerWidth() - 40) / ow, (st.innerHeight() - 40) / oh) : 1;
        $('#dvScale').css({ transform: 'scale(' + s + ')', width: ow, height: oh, marginBottom: (oh * s - oh) + 'px', marginLeft: (ow * s - ow) / 2 + 'px', marginRight: (ow * s - ow) / 2 + 'px' });
    }
    $('#cwDevOpen').on('click', function () { $('#dvModal').addClass('on').attr('aria-hidden', 'false'); dvDraw(); });
    $('#dvClose').on('click', function () { $('#dvModal').removeClass('on').attr('aria-hidden', 'true'); });
    $('#dvDevice, #dvClient').on('change', function () { dv[this.id === 'dvDevice' ? 'device' : 'client'] = this.value; dvDraw(); });
    $.each({ dvView: 'view', dvTheme: 'theme', dvRot: 'rot', dvZoom: 'zoom' }, function (id, key) {
        $('#' + id + ' button').on('click', function () { $('#' + id + ' button').removeClass('on'); $(this).addClass('on'); dv[key] = $(this).data('v'); dvDraw(); });
    });
    $(window).on('resize', function () { if ($('#dvModal').hasClass('on')) { dvFit(); } });
    $(document).on('keydown', function (e) { if (e.key === 'Escape' && $('#dvModal').hasClass('on')) { $('#dvClose').click(); } });

    // AI check (uses the OpenAI key): email-app problems + spelling & grammar. Same code for the button in
    // "Checks before sending" and the one in the devices window; the result goes to the button's data-target.
    var aiFound = { render: [], spell: [] }, aiFixOrigin = false;
    // Once the HTML changes, an earlier AI check no longer describes it: say so and drop its fix buttons.
    html.on('input', function () {
        $('.ai-res').each(function () {
            var box = $(this);
            if (box.children().length && !box.find('.ai-stale').length && !box.find('.fa-spinner').length) {
                box.find('.js-ai-fix').remove();
                box.prepend('<div class="ai-stale nl-flash nl-flash-error" style="margin:0 0 8px;padding:8px 12px;font-size:12.5px;">The HTML changed after this check — run "Check with AI" again for an up-to-date result.</div>');
            }
        });
    });
    $(document).on('click', '.js-ai-check', function () {
        var btn = $(this), box = $(btn.data('target')), t0 = Date.now();
        if (!html.val().trim()) { Swal.fire('Check with AI', 'There is no HTML to check yet.', 'warning'); return; }
        $('.js-ai-check').prop('disabled', true);
        btn.html('<i class="fas fa-spinner fa-spin"></i> Checking…');
        var tick = setInterval(function () { box.html('<span class="nl-muted">AI is checking… ' + Math.round((Date.now() - t0) / 1000) + 's</span>'); }, 1000);
        var data = form.serializeArray();
        if (CW.readOnly) { form.find(':input[name]').each(function () { data.push({ name: this.name, value: $(this).val() }); }); }
        $.ajax({ url: CW.aiCheckUrl, type: 'POST', data: $.param(data), timeout: 250000 }).done(function (r) {
            if (!r.ok) { box.html('<div class="nl-flash nl-flash-error" style="margin:0;">' + esc(r.error) + '</div>'); return; }
            box.html(aiCheckHtml(r));
        }).fail(function (x, s) { box.html('<div class="nl-flash nl-flash-error" style="margin:0;">' + (s === 'timeout' ? 'The check took too long — try again.' : 'Could not reach the server — try again.' + esc(xhrInfo(x, s))) + '</div>'); })
          .always(function () { clearInterval(tick); $('.js-ai-check').prop('disabled', false).html('<i class="fas fa-magic"></i> Check with AI'); });
    });
    function aiCheckHtml(r) {
        aiFound = { render: [], spell: [] };
        var label = { good: 'Looks fine', minor: 'Small issues', problems: 'Problems' };
        var out = '<p style="margin:0 0 10px;font-size:13px;">' + esc(r.summary) + '</p><h5>Email apps</h5>';
        r.clients.forEach(function (c) {
            out += '<details class="cl"' + (c.rating !== 'good' ? ' open' : '') + '><summary>' + esc(c.name) + '<span class="rt ' + c.rating + '">' + label[c.rating] + '</span></summary>';
            c.issues.forEach(function (i) {
                aiFound.render.push(c.name + ': ' + i.problem + (i.where ? ' (' + i.where + ')' : '') + ' — fix: ' + i.fix);
                out += '<div class="is"><b>' + esc(i.problem) + '</b>' + (i.where ? ' <i class="w">' + esc(i.where) + '</i>' : '') + '<br>Fix: ' + esc(i.fix) + '</div>';
            });
            (c.expected || []).forEach(function (x) {
                out += '<div class="is" style="color:#9aa0aa;"><i class="fas fa-info-circle"></i> ' + (/^Possible/.test(x) ? '' : 'Expected, no fix needed: ') + esc(x) + '</div>';
            });
            out += '</details>';
        });
        if (aiFound.render.length && !CW.readOnly) {
            out += '<button type="button" class="nl-btn nl-btn-sm nl-btn-outline js-ai-fix" data-kind="render"><i class="fas fa-wrench"></i> Ask AI to fix these (' + aiFound.render.length + ')</button>';
        }
        var sp = r.spelling || [];
        out += '<h5>Spelling &amp; grammar</h5><details class="cl" open><summary>Text check<span class="rt ' + (sp.length ? 'minor' : 'good') + '">' + (sp.length ? sp.length + ' mistake' + (sp.length > 1 ? 's' : '') : 'No mistakes') + '</span></summary>';
        sp.forEach(function (s) {
            aiFound.spell.push('"' + s.original + '" → "' + s.corrected + '"' + (s.where ? ' (' + s.where + ')' : ''));
            out += '<div class="is"><span class="sp-old">' + esc(s.original) + '</span> → <span class="sp-new">' + esc(s.corrected) + '</span>' + (s.where ? '<br><i class="w">' + esc(s.where) + '</i>' : '') + '</div>';
        });
        out += '</details>';
        if (aiFound.spell.length && !CW.readOnly) {
            out += '<button type="button" class="nl-btn nl-btn-sm nl-btn-outline js-ai-fix" data-kind="spell"><i class="fas fa-spell-check"></i> Ask AI to fix these (' + aiFound.spell.length + ')</button>';
        }
        return out + '<div class="nl-muted" style="margin-top:8px;font-size:12px;">' + esc(r.model) + ' · ' + r.seconds + 's · ' + (r.tokens_in + r.tokens_out).toLocaleString() + ' tokens</div>';
    }
    // Fixes go through the normal AI "change the HTML" flow, so the result is reviewed before it is used.
    $(document).on('click', '.js-ai-fix', function () {
        var kind = $(this).data('kind'), list = aiFound[kind], label = $(this).html();
        aiFixOrigin = true;
        var prompt = kind === 'spell'
            ? 'Correct these spelling / grammar mistakes in the subject, preheader and email text. Change only these words; keep everything else exactly the same.\n- '
            : 'Fix EVERY one of these email-app rendering problems completely (follow the dark-mode and VML rules). Change only what is needed for them; keep the design, text, images and links the same. In "notes" say what you changed for each item.\n- ';
        $('.js-ai-fix').prop('disabled', true);
        $(this).html('<i class="fas fa-spinner fa-spin"></i> Fixing… (up to 1–2 min)');
        var btn = $(this);
        var data = form.serializeArray().filter(function (x) { return x.name !== 'ai_mode' && x.name !== 'ai_prompt' && x.name !== 'ai_images'; });
        data.push({ name: 'ai_mode', value: 'revise' });
        data.push({ name: 'ai_prompt', value: prompt + list.join('\n- ') });
        aiRequest($.param(data), function (r) {
            $('.js-ai-fix').prop('disabled', false); btn.html(label);
            if (!r.ok) { Swal.fire('AI could not finish', r.error, 'error'); return; }
            aiDraft = r;
            $('#dvClose').click();
            form.find('[name=ai_mode][value=revise]').prop('checked', true).trigger('change');
            showAiDraft(r);
        });
    });

    // ── Images: library, upload, give to AI, put in HTML, change an image from a preview ──
    var imLib = [], imPickCb = null, imLastBatch = [];
    // Same rule as the server's stored name (Nl_image_store::store): "01_Rural PR 2027.JPG" → "01-rural-pr-2027".
    // The extension is left out: the server names the file by its real type.
    function imKey(name) {
        name = String(name || '').split(/[?#]/)[0].split('/').pop() || '';
        try { name = decodeURIComponent(name); } catch (e) { /* keep as is */ }
        var base = name.replace(/\.[A-Za-z0-9]+$/, '');
        base = base.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').substring(0, 40).replace(/^-+|-+$/g, '');
        return base || 'image';
    }
    function imSize(b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
    function imBg(url) { return 'background-image:url(&quot;' + esc(url).replace(/"/g, '%22') + '&quot;)'; }
    function imItem(im, buttons) {
        return '<div class="im-item" data-url="' + esc(im.url) + '"><div class="th" style="' + imBg(im.url) + '"></div>' +
            '<div class="nm" title="' + esc(im.label) + '">' + esc(im.label) + '</div>' +
            '<div class="mt">' + im.width + '×' + im.height + ' · ' + imSize(im.size) + ' · ' + esc(im.date) + '</div>' + (buttons || '') + '</div>';
    }
    var IM_BTNS = '<div class="bt"><button type="button" class="js-im-copy" title="Copy the image link">Copy link</button>' +
        '<button type="button" class="js-im-ai" title="Add the link to your AI notes">Give to AI</button>' +
        '<button type="button" class="js-im-html" title="Insert an image tag at the cursor in the HTML box">Put in HTML</button></div>';
    var imNew = {}; // uploaded while this page is open → "New" badge
    function imDraw() {
        var latest = imLib.slice(0, 6);
        $('#imGrid').html(latest.length ? latest.map(function (im) { return imItem(im, IM_BTNS); }).join('') : '<span class="nl-muted">No images yet — upload the first one above.</span>');
        $('#imCount').text(imLib.length ? '(' + imLib.length + ')' : '');
        $('#imGrid2').html(imLib.length ? imLib.map(function (im) { return imItem(im); }).join('') : '<span class="nl-muted">No uploaded images yet.</span>');
        imAllDraw();
    }
    // "View all images" window: every upload, newest first, filtered by the search box.
    function imAllDraw() {
        var q = ($('#imAllQ').val() || '').trim().toLowerCase();
        var list = imLib.filter(function (im) { return !q || im.label.toLowerCase().indexOf(q) >= 0; });
        $('#imAllCount').text(imLib.length + ' image' + (imLib.length === 1 ? '' : 's') + (q ? ' · ' + list.length + ' found' : ''));
        $('#imAll').html(list.length ? list.map(function (im) {
            return imItem(im, IM_BTNS).replace('<div class="th"', (imNew[im.url] ? '<span class="new">New</span>' : '') + '<div class="th js-im-view" title="Click to see it big"');
        }).join('') : '<span class="nl-muted">' + (q ? 'No image name matches.' : 'No images yet — use Upload.') + '</span>');
    }
    function imShowBig(url) {
        var im = imFind(url);
        if (!im) { return; }
        $('#imAll .im-item').removeClass('sel').filter(function () { return $(this).data('url') === url; }).addClass('sel');
        $('#imView').html('<div data-url="' + esc(im.url) + '"><img src="' + esc(im.url) + '" alt="">' +
            '<div style="font-weight:800;margin-top:10px;word-break:break-all;">' + esc(im.label) + '</div>' +
            '<div class="nl-muted">' + im.width + ' × ' + im.height + ' px · ' + imSize(im.size) + ' · uploaded ' + esc(im.date) + '</div>' +
            '<div class="u">' + esc(im.url) + '</div>' +
            '<div class="acts"><button type="button" class="nl-btn nl-btn-sm nl-btn-primary js-im-html" style="box-shadow:none;"><i class="fas fa-code"></i> Put in HTML (at the cursor)</button>' +
            '<button type="button" class="nl-btn nl-btn-sm js-im-ai"><i class="fas fa-magic"></i> Give to AI</button>' +
            '<button type="button" class="nl-btn nl-btn-sm js-im-copy"><i class="fas fa-link"></i> Copy link</button>' +
            '<a class="nl-btn nl-btn-sm" href="' + esc(im.url) + '" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i> Open full size</a></div></div>');
    }
    function imAllClose() { $('#imAllModal').removeClass('on').attr('aria-hidden', 'true'); }
    function imLoad() {
        return $.ajax({ url: CW.imagesUrl, dataType: 'json', cache: false }).done(function (r) { if (r.ok) { imLib = r.images; imDraw(); } });
    }
    function imFind(url) { for (var i = 0; i < imLib.length; i++) { if (imLib[i].url === url) { return imLib[i]; } } return null; }
    // Big .zip: sent in 1 MB pieces (the live hosting refuses one file over 2 MB), then read on the server.
    // mode 'images' = add its images to the library, 'package' = a whole newsletter. done(answer) gets the result.
    function zipUpload(file, mode, note, done) {
        var CH = 1024 * 1024, total = Math.max(1, Math.ceil(file.size / CH)), bytes = new Uint8Array(16), id = '';
        (window.crypto || window.msCrypto).getRandomValues(bytes);
        for (var b = 0; b < bytes.length; b++) { id += ('0' + bytes[b].toString(16)).slice(-2); }
        var mb = function (n) { return (n / 1048576).toFixed(1); };
        function send(i) {
            if (i >= total) {
                note.text('Uploaded ' + mb(file.size) + ' MB — reading the zip…');
                $.ajax({ url: CW.zipDoneUrl, type: 'POST', dataType: 'json', timeout: 330000, data: { upload_id: id, mode: mode, name: file.name } })
                    .done(done)
                    .fail(function (x, s) { done({ ok: false, error: 'Could not read the zip on the server.' + xhrInfo(x, s) }); });
                return;
            }
            var fd = new FormData();
            fd.append('upload_id', id); fd.append('index', i);
            fd.append('chunk', file.slice(i * CH, (i + 1) * CH), 'chunk.bin');
            note.text('Uploading "' + file.name + '" … ' + mb(Math.min(file.size, (i + 1) * CH)) + ' of ' + mb(file.size) + ' MB');
            $.ajax({ url: CW.zipChunkUrl, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' })
                .done(function (r) { if (r.ok) { send(i + 1); } else { done(r); } })
                .fail(function (x, s) { done({ ok: false, error: 'Upload stopped.' + xhrInfo(x, s) }); });
        }
        send(0);
    }
    // Uploads the chosen files; done(saved images) runs when at least one was stored. A .zip goes in pieces.
    function imUpload(files, note, done) {
        if (!files || !files.length) { return; }
        var list = Array.prototype.slice.call(files);
        var zips = list.filter(function (f) { return /\.zip$/i.test(f.name); });
        if (zips.length) {
            var z = zips[0], rest = list.filter(function (f) { return f !== z; });
            zipUpload(z, 'images', note, function (r) {
                note.text((r.images && r.images.length ? r.images.length + ' image' + (r.images.length === 1 ? '' : 's') + ' uploaded from "' + z.name + '". ' : '') + (r.error || ''));
                if (r.images && r.images.length) {
                    r.images.forEach(function (im) { imNew[im.url] = true; });
                    if (r.images.length > 1 && $('#cwAiPrompt').length) {
                        imLastBatch = r.images;
                        note.append(' <a href="#" class="js-im-ai-all" style="font-weight:800;color:#4d8a1f;text-decoration:underline;">Give all ' + r.images.length + ' to AI</a>');
                    }
                    imLoad();
                    if (done) { done(r.images); }
                }
                if (rest.length) { imUpload(rest, note, done); }
            });
            return;
        }
        files = list;
        var fd = new FormData();
        for (var i = 0; i < files.length; i++) { fd.append('images[]', files[i]); }
        note.text('Uploading ' + files.length + ' image' + (files.length > 1 ? 's' : '') + '…');
        $.ajax({ url: CW.imageUpUrl, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' })
            .done(function (r) {
                note.text((r.images.length ? r.images.length + ' uploaded. ' : '') + (r.errors || []).join(' '));
                if (r.images.length > 1 && $('#cwAiPrompt').length) {
                    imLastBatch = r.images;
                    note.append(' <a href="#" class="js-im-ai-all" style="font-weight:800;color:#4d8a1f;text-decoration:underline;">Give all ' + r.images.length + ' to AI</a>');
                }
                if (r.images.length) {
                    r.images.forEach(function (im) { imNew[im.url] = true; });
                    imLoad();
                    if (done) { done(r.images); }
                }
            })
            .fail(function (x, s) { note.text('Upload failed.' + xhrInfo(x, s)); });
    }
    function imDropZone(zone, input, note, done) {
        input.on('change', function () { imUpload(this.files, note, done); this.value = ''; });
        zone.on('dragover dragenter', function (e) { e.preventDefault(); zone.addClass('over'); })
            .on('dragleave drop', function () { zone.removeClass('over'); })
            .on('drop', function (e) { e.preventDefault(); imUpload(e.originalEvent.dataTransfer.files, note, done); });
    }
    function imCopy(text) {
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () { $('#imNote').text('Link copied: ' + text); });
        } else {
            var t = $('<textarea>').val(text).css({ position: 'fixed', opacity: 0 }).appendTo('body');
            t[0].select(); document.execCommand('copy'); t.remove();
            $('#imNote').text('Link copied: ' + text);
        }
    }
    // Same image link in every <img src="…"> that uses it. Returns [new html, how many were changed].
    function imReplace(h, oldSrc, newSrc) {
        var n = 0;
        h = String(h || '').replace(/(<img\b[^>]*?\bsrc\s*=\s*)(["'])([^"']*)\2/gi, function (m, pre, q, v) {
            if (v.replace(/&amp;/g, '&') !== oldSrc) { return m; }
            n++;
            return pre + q + newSrc.replace(/&/g, '&amp;').replace(/"/g, '%22') + q;
        });
        return [h, n];
    }
    function imSrcs(h) {
        var out = [], m, re = /<img\b[^>]*?\bsrc\s*=\s*(["'])([^"']*)\1/gi;
        while ((m = re.exec(String(h || '')))) { var v = m[2].replace(/&amp;/g, '&'); if (v && out.indexOf(v) < 0) { out.push(v); } }
        return out;
    }
    // Change window: shows the current image; uploading, picking or pasting a link calls cb(newUrl).
    function imChange(oldSrc, cb) {
        imPickCb = cb;
        $('#imCurImg').attr('src', oldSrc);
        $('#imCurUrl').text(oldSrc || '(no link)');
        $('#imNewUrl').val('');
        $('#imModal').addClass('on').attr('aria-hidden', 'false');
        imLoad();
    }
    function imPicked(url) {
        $('#imModal').removeClass('on').attr('aria-hidden', 'true');
        if (imPickCb && url) { imPickCb(url); }
        imPickCb = null;
    }

    // Link preview picture (og:image). Saved at once when the newsletter already exists — also after sending.
    function shareShow() {
        var cur = $('#cwShareImg').val(), auto = $('#cwShareThumb').data('auto') || '', img = cur || auto;
        $('#cwShareThumb').css('background-image', img ? 'url("' + String(img).replace(/"/g, '%22') + '")' : 'none')
            .text(img ? '' : 'No picture');
        $('#cwShareWhat').text(cur ? 'Chosen picture' : (auto ? 'Automatic — first big picture in the newsletter' : 'Automatic — no picture found in the newsletter yet'));
        $('#cwShareAuto').toggle(!!cur);
    }
    function shareSet(url) {
        var id = form.find('[name=id]').val();
        $('#cwShareImg').val(url); shareShow();
        if (!id) { $('#cwShareMsg').text('Saved with the draft.'); $('#cwShareImg').trigger('change'); return; }
        $('#cwShareMsg').text('Saving…');
        $.post(CW.shareImgUrl + '/' + id, { share_image: url }).done(function (r) {
            $('#cwShareMsg').text(r && r.ok ? r.message : ((r && r.error) || 'Could not save.'));
        }).fail(function () { $('#cwShareMsg').text('Could not save — please try again.'); });
    }
    $('#cwShareChange').on('click', function () { imChange($('#cwShareImg').val() || $('#cwShareThumb').data('auto') || '', shareSet); });
    $('#cwShareAuto').on('click', function () { shareSet(''); });
    shareShow();
    // Clicking an image inside a preview iframe opens the change window (the iframe is same-origin, scripts stay off).
    function imBindFrame(frameEl, onClick) {
        frameEl.addEventListener('load', function () {
            var d;
            try { d = frameEl.contentDocument; } catch (e) { return; }
            if (!d || !d.body) { return; }
            var st = d.createElement('style');
            st.textContent = 'img{cursor:pointer!important}img:hover{outline:3px solid #79B63C!important;outline-offset:-3px}';
            (d.head || d.body).appendChild(st);
            d.addEventListener('click', function (e) {
                var t = e.target;
                while (t && t.tagName !== 'IMG') { t = t.parentElement; }
                if (!t) { return; }
                e.preventDefault(); e.stopPropagation();
                onClick(t.getAttribute('src') || '');
            }, true);
        });
    }
    // AI draft window: list of its images + click to change.
    function aiImgList() {
        var srcs = aiDraft ? imSrcs(aiDraft.html) : [];
        $('#cwAiImgs').html(srcs.length ? srcs.map(function (s) {
            return '<div data-src="' + esc(s) + '" title="' + esc(s) + '" style="' + imBg(s) + '"></div>';
        }).join('') : '<span class="nl-muted" style="grid-column:1/-1;">No images in this draft.</span>');
    }
    function aiChangeImg(oldSrc) {
        if (!aiDraft) { return; }
        imChange(oldSrc, function (url) {
            var a = imReplace(aiDraft.html, oldSrc, url);
            if (!a[1]) { Swal.fire('Not changed', 'This image is not in the draft HTML itself, so it cannot be changed here.', 'warning'); return; }
            aiDraft.html = a[0];
            aiDraft.changed = true;
            aiDraft.preview = imReplace(aiDraft.preview, oldSrc, url)[0];
            showInFrame(document.getElementById('cwAiFrame'), aiDraft.preview);
            aiImgList();
            aiRecheck();
        });
    }
    if (!CW.readOnly) {
        imLoad();
        imDropZone($('#imDrop'), $('#imFile'), $('#imNote'));
        imDropZone($('#imDrop2'), $('#imFile2'), $('#imCurUrl'), function (saved) { imPicked(saved[0].url); });
        imDropZone($('#imAllModal'), $('#imFile3'), $('#imAllNote'));
        $('#imAllOpen').on('click', function () {
            $('#imAllModal').addClass('on').attr('aria-hidden', 'false');
            imLoad().done(function () { if (imLib.length) { imShowBig(imLib[0].url); } });
        });
        $('#imAllClose').on('click', imAllClose);
        $('#imAllQ').on('input', imAllDraw);
        $('#imAll').on('click', '.js-im-view', function () { imShowBig($(this).closest('.im-item').data('url')); });
        // The same three actions work in the card, in the "View all" grid and in the big view.
        var IM_ACT = '#imGrid, #imAll, #imView';
        $(IM_ACT).on('click', '.js-im-copy', function () {
            var u = $(this).closest('[data-url]').data('url');
            imCopy(u);
            $('#imAllNote').text('Link copied: ' + u);
        });
        $(IM_ACT).on('click', '.js-im-ai', function () {
            var box = $('#cwAiPrompt');
            if (!box.length) { Swal.fire('AI not connected', 'The AI assistant is not connected yet — use Copy link instead.', 'info'); return; }
            var im = imFind($(this).closest('[data-url]').data('url'));
            imAllClose();
            box.val(box.val().replace(/\s*$/, '') + (box.val().trim() ? '\n' : '') + 'Image (' + im.label + ', ' + im.width + '×' + im.height + '): ' + im.url + ' — use this image for: ');
            box.focus();
            box[0].selectionStart = box[0].selectionEnd = box.val().length;
            $('#imNote').text('Link added to your AI notes — finish the line with where the image should go.');
        });
        $(IM_ACT).on('mousedown', '.js-im-html', function (e) { e.preventDefault(); }); // keep the cursor in the HTML box
        $(IM_ACT).on('click', '.js-im-html', function () {
            var im = imFind($(this).closest('[data-url]').data('url')), el = html[0];
            imAllClose();
            codeOpen(true);
            var w = Math.min(600, im.width || 600);
            var tag = '<img src="' + im.url + '" width="' + w + '" alt="" style="display:block;width:100%;max-width:' + w + 'px;height:auto;border:0;">';
            var s = el.selectionStart || 0;
            el.value = el.value.substring(0, s) + tag + el.value.substring(el.selectionEnd || s);
            el.focus(); el.selectionStart = el.selectionEnd = s + tag.length;
            html.trigger('input');
            $('#imNote').text('Image inserted in the HTML at the cursor — add an alt text (what the image shows).');
        });
        $('#imGrid2').on('click', '.im-item', function () { imPicked($(this).data('url')); });
        // After a multi-image / zip upload: every new image link into the AI notes at once.
        $(document).on('click', '.js-im-ai-all', function (e) {
            e.preventDefault();
            var box = $('#cwAiPrompt');
            var lines = imLastBatch.map(function (im) { return '- ' + im.label + ' (' + im.width + '×' + im.height + '): ' + im.url; });
            box.val(box.val().replace(/\s*$/, '') + (box.val().trim() ? '\n\n' : '') + 'Use these uploaded images (the file name says what each one is for):\n' + lines.join('\n') + '\n');
            imAllClose();
            $('html, body').animate({ scrollTop: box.offset().top - 120 }, 300);
            box.focus();
            $('#imNote').text(lines.length + ' image links added to your AI notes.');
        });
        // Whole newsletter package (.zip with the HTML, its images and a subject/preheader text file).
        $('#pkgFile').on('change', function () { pkgImport(this.files[0], this); });
        $('#pkgDrop').on('dragover dragenter', function (e) { e.preventDefault(); $(this).addClass('over'); })
            .on('dragleave drop', function () { $(this).removeClass('over'); })
            .on('drop', function (e) { e.preventDefault(); pkgImport(e.originalEvent.dataTransfer.files[0], $('#pkgFile')[0]); });
        function pkgImport(file, input) {
            if (!file) { return; }
            if (!/\.zip$/i.test(file.name)) { Swal.fire('Import package', 'Choose a .zip file.', 'warning'); input.value = ''; return; }
            var go = function () {
                var note = $('#pkgNote');
                zipUpload(file, 'package', note, function (r) {
                    input.value = '';
                    if (!r.ok) { note.text(''); Swal.fire('Not imported', r.error || 'The package could not be read.', 'error'); return; }
                    stShow('change');
                    html.val(r.html);
                    if (r.subject) { form.find('[name=subject]').val(r.subject); }
                    if (r.preheader) { form.find('[name=preheader]').val(r.preheader); }
                    if (!form.find('[name=name]').val().trim() && r.title) { form.find('[name=name]').val(r.title.slice(0, 255)); }
                    html.trigger('input'); // unsaved + preview + checks
                    (r.images || []).forEach(function (im) { imNew[im.url] = true; });
                    imLoad();
                    var msg = 'Newsletter "' + r.html_file + '" imported: ' + r.images.length + ' image' + (r.images.length === 1 ? '' : 's') + ' uploaded and linked'
                        + (r.subject ? ', subject' : '') + (r.preheader ? ', preheader' : '') + ' filled.';
                    note.text(msg);
                    var warn = (r.missing || []).length || (r.errors || []).length;
                    Swal.fire(warn ? 'Imported — check these' : 'Newsletter imported', esc(msg) +
                        ((r.missing || []).length ? '<br><br>Images not found in the zip (upload them and click "Match images by file name"):<br><b>' + r.missing.map(function (s) { return esc(s.split('/').pop()); }).join('<br>') + '</b>' : '') +
                        ((r.errors || []).length ? '<br><br>' + r.errors.map(esc).join('<br>') : '') +
                        '<br><br>Check the preview, then <b>Save draft</b>.', warn ? 'warning' : 'success');
                });
            };
            if (html.val().trim()) {
                Swal.fire({ title: 'Replace the current HTML?', text: 'The HTML box already has a newsletter. The package will replace it (and the subject / preheader).', type: 'warning', showCancelButton: true, confirmButtonText: 'Yes, import' })
                    .then(function (res) { if (res.value) { go(); } else { input.value = ''; } });
            } else {
                go();
            }
        }
        // HTML code tab: right after a paste, the newsletter name comes from <title> (when empty) and image
        // file names that match uploaded images get their links. The preview updates on every change.
        html.on('paste', function () {
            setTimeout(function () {
                var h = html.val();
                if (!form.find('[name=name]').val().trim()) {
                    var t = /<title[^>]*>([^<]*)<\/title>/i.exec(h);
                    if (t && t[1].trim()) { form.find('[name=name]').val($('<div>').html(t[1]).text().trim().slice(0, 255)).trigger('input'); }
                }
                if (/<img\b/i.test(h)) { imMatchRun(true); }
            }, 0);
        });
        // HTML made elsewhere: replace each image link whose file name matches an uploaded image (newest upload wins).
        $('#imMatch').on('click', function () { imMatchRun(false); });
        function imMatchRun(quiet) {
            if (!html.val().trim()) { if (!quiet) { Swal.fire('Match images', 'Paste the newsletter HTML first.', 'info'); } return; }
            imLoad().done(function () {
                var byKey = {};
                imLib.slice().reverse().forEach(function (im) { byKey[imKey(im.label)] = im.url; }); // newest last = wins
                var changed = 0, same = 0, missing = [];
                var out = html.val().replace(/(<img\b[^>]*?\bsrc\s*=\s*)(["'])([^"']*)\2/gi, function (m, pre, q, v) {
                    var src = v.replace(/&amp;/g, '&'), url = byKey[imKey(src)];
                    if (!url) { if (missing.indexOf(src) < 0 && !/^https?:\/\/[^\/]*(markaimg|siaimmigration)\./i.test(src)) { missing.push(src); } return m; }
                    if (url === src) { same++; return m; }
                    changed++;
                    return pre + q + url + q;
                });
                if (changed) { html.val(out).trigger('input'); }
                var msg = changed + ' image link' + (changed === 1 ? '' : 's') + ' replaced' + (same ? ', ' + same + ' already right' : '') + '.';
                $('#imMatchNote').text(msg + (missing.length ? ' Not found among uploads: ' + missing.map(function (s) { return s.split('/').pop(); }).join(', ') : ''));
                if (quiet) {
                    if (changed) { $('#imNote').text(changed + ' image link' + (changed === 1 ? '' : 's') + ' in the pasted HTML matched uploaded images.'); }
                } else if (missing.length) {
                    Swal.fire('Some images were not found', msg + '<br><br>Upload these and click again:<br><b>' + missing.map(function (s) { return esc(s.split('/').pop()); }).join('<br>') + '</b>', 'warning');
                }
            });
        }
        // The HTML code lives in the "HTML code" tab; open it when something is put into the code.
        function codeOpen(open) { if (open) { stShow('paste'); } }
        // Download package: the newsletter on screen as a .zip (HTML + its images + subject), without leaving the page.
        $('#pkgDownload').on('click', function () {
            if (!html.val().trim()) { Swal.fire('Download package', 'There is no newsletter yet.', 'info'); return; }
            var btn = $(this).prop('disabled', true), fd = new FormData();
            ['name', 'subject', 'preheader', 'html_body'].forEach(function (n) { fd.append(n, form.find('[name=' + n + ']').val() || ''); });
            var x = new XMLHttpRequest();
            x.open('POST', CW.pkgUrl);
            x.responseType = 'blob';
            x.onload = function () {
                btn.prop('disabled', false);
                if (x.status !== 200 || !/zip/.test(x.getResponseHeader('Content-Type') || '')) { Swal.fire('Download package', 'The package could not be made [HTTP ' + x.status + '].', 'error'); return; }
                var m = /filename="([^"]+)"/.exec(x.getResponseHeader('Content-Disposition') || ''), a = document.createElement('a');
                a.href = URL.createObjectURL(x.response);
                a.download = m ? m[1] : 'newsletter_package.zip';
                document.body.appendChild(a); a.click(); a.remove();
                setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000);
            };
            x.onerror = function () { btn.prop('disabled', false); Swal.fire('Download package', 'Could not reach the server.', 'error'); };
            x.send(fd);
        });
        $('#imUseUrl').on('click', function () {
            var u = $('#imNewUrl').val().trim();
            if (!/^https?:\/\/\S+$/i.test(u)) { Swal.fire('Image link', 'Paste a full link starting with https://', 'warning'); return; }
            imPicked(u);
        });
        $('#imClose').on('click', function () { imPicked(null); });
        // Main preview: click an image to change it in the HTML.
        imBindFrame(frame, function (src) {
            imChange(src, function (url) {
                var a = imReplace(html.val(), src, url);
                if (!a[1]) { Swal.fire('Not changed', 'This image is not in your HTML (it may be added automatically), so it cannot be changed here.', 'warning'); return; }
                html.val(a[0]).trigger('input');
                $('#imNote').text(a[1] + ' place' + (a[1] > 1 ? 's' : '') + ' changed in the HTML.');
            });
        });
        imBindFrame(document.getElementById('cwAiFrame'), aiChangeImg);
        $('#cwAiImgs').on('click', '[data-src]', function () { aiChangeImg($(this).data('src')); });
    }

    // ── placeholders like [ADD NEWSLETTER HEADLINE] / [ADD LINK] ──
    var PH_RE = /\[(?:ADD|INSERT|ENTER|YOUR|REPLACE|PASTE)\b[^\[\]<>]{0,100}\]/g;
    function phInsideTag(src, idx) { return src.lastIndexOf('<', idx) > src.lastIndexOf('>', idx); }
    // Where "Fill placeholders" writes to: the newsletter on the page, or the draft open in the big preview window.
    var PH_MAIN = {
        get: function () { return { html: html.val(), subject: form.find('[name=subject]').val() || '', preheader: form.find('[name=preheader]').val() || '' }; },
        set: function (fn) {
            html.val(fn(html.val(), true));
            ['subject', 'preheader'].forEach(function (n) { var el = form.find('[name=' + n + ']'); el.val(fn(el.val(), false)); });
            html.trigger('input');
            form.find('[name=subject]').trigger('input');
        }
    };
    var PH_DRAFT = {
        get: function () { return { html: aiDraft ? aiDraft.html : '', subject: aiDraft ? aiDraft.subject || '' : '', preheader: aiDraft ? aiDraft.preheader || '' : '' }; },
        set: function (fn) {
            if (!aiDraft) { return; }
            aiDraft.changed = true;
            aiDraft.html = fn(aiDraft.html, true);
            aiDraft.preview = fn(aiDraft.preview, true);
            aiDraft.subject = fn(aiDraft.subject || '', false);
            aiDraft.preheader = fn(aiDraft.preheader || '', false);
            showInFrame(document.getElementById('cwAiFrame'), aiDraft.preview);
            $('#cwAiSubj').text(aiDraft.subject || '(no subject)');
            $('#cwAiPre').text(aiDraft.preheader || '(no preheader)');
            aiPhInfo();
            aiRecheck();
        }
    };
    var phTarget = PH_MAIN;
    function phScan(t) {
        var c = (t || PH_MAIN).get(), src = c.html, found = {}, m;
        var all = [c.subject, c.preheader, src];
        all.forEach(function (text, part) {
            PH_RE.lastIndex = 0;
            while ((m = PH_RE.exec(text)) !== null) {
                var p = found[m[0]] || (found[m[0]] = { ph: m[0], count: 0, url: false, where: '' });
                p.count++;
                if (part === 2 && phInsideTag(text, m.index)) {
                    p.url = p.url || /(href|src)\s*=\s*["']?[^"'>]*$/i.test(text.substring(text.lastIndexOf('<', m.index), m.index));
                } else if (!p.where) {
                    // a few words of the text around it, so the user knows which spot it is
                    var before = $('<div>').html(text.substring(Math.max(0, m.index - 300), m.index)).text().replace(/\s+/g, ' ').slice(-50);
                    p.where = (part === 0 ? 'Subject' : part === 1 ? 'Preheader' : '… ' + before);
                }
            }
        });
        return $.map(found, function (v) { return v; });
    }
    function phBanner() {
        if (!$('#cwPh').length) { return; }
        var list = phScan();
        $('#cwPh').css('display', list.length ? 'flex' : 'none');
        $('#cwPhN').text(list.length);
        $('#cwPhEx').text(list.length ? list[0].ph : '');
    }
    html.on('input', phBanner);
    form.on('input', '[name=subject], [name=preheader]', phBanner);
    $('#cwPhOpen').on('click', function () { phOpen(PH_MAIN); });
    $('#cwAiPhBtn').on('click', function () { phOpen(PH_DRAFT); });
    // Placeholders still in the draft shown in the big preview window.
    function aiPhInfo() {
        var n = aiDraft ? phScan(PH_DRAFT).length : 0;
        $('#cwAiPhN').text(n ? n + ' still to fill' : 'none left');
        $('#cwAiPhBtn').toggle(n > 0);
        $('#cwAiPhWrap').toggleClass('lv-ok', !n);
    }
    function phOpen(t) {
        phTarget = t;
        var items = phScan(t);
        var rows = items.map(function (p, i) {
            var field = p.url
                ? '<input type="url" class="ph-in" data-i="' + i + '" placeholder="https://www.siaimmigration.com/…" style="height:36px;">'
                : '<textarea class="ph-in" data-i="' + i + '" rows="2" style="height:auto;padding:7px 10px;"></textarea>';
            return '<div style="margin-bottom:12px;"><label style="display:flex;justify-content:space-between;gap:8px;"><code style="color:#d63c45;">' + esc(p.ph) + '</code>' +
                '<span class="nl-muted" style="font-weight:600;">' + (p.url ? 'link / image address · ' : '') + p.count + '× ' + (p.where ? '· ' + esc(p.where) : '') + '</span></label>' + field + '</div>';
        });
        $('#phList').data('items', items).html(rows.join('') || '<p class="nl-muted">No placeholders left.</p>');
        $('#phModal').addClass('on').attr('aria-hidden', 'false');
        $('#phList .ph-in').first().focus();
    }
    $('#phCancel').on('click', function () { $('#phModal').removeClass('on').attr('aria-hidden', 'true'); });
    $('#phApply').on('click', function () {
        var items = $('#phList').data('items') || [], vals = {}, bad = '';
        $('#phList .ph-in').each(function () {
            var it = items[$(this).data('i')], v = $.trim($(this).val());
            if (!v) { return; }
            if (it.url && !/^(https?:\/\/|mailto:|tel:|\{\{)/i.test(v)) { bad = it.ph; }
            vals[it.ph] = { v: v, url: it.url };
        });
        if (bad) { Swal.fire('Check the link', bad + ' needs a full address starting with https://', 'warning'); return; }
        var attr = function (s) { return s.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); };
        // isHtml: HTML (escape, keep line breaks) — otherwise subject / preheader (plain one-line text)
        phTarget.set(function (src, isHtml) {
            return String(src || '').replace(PH_RE, function (ph, idx) {
                var f = vals[ph];
                if (!f) { return ph; }
                if (!isHtml) { return f.v.replace(/\s+/g, ' '); }
                return phInsideTag(src, idx) ? attr(f.v) : esc(f.v).replace(/\n/g, '<br>');
            });
        });
        $('#phModal').removeClass('on').attr('aria-hidden', 'true');
    });
    $('#cwPhAi').on('click', function (e) {
        e.preventDefault();
        stShow('change');
        $('#cwAiPrompt').val('Fill every placeholder in square brackets (like [ADD NEWSLETTER HEADLINE]) using my content below. Keep the design. If my content has nothing for a placeholder, leave it as it is.\n\nMY CONTENT:\n').focus();
        $('html, body').animate({ scrollTop: $('#cwAiPrompt').offset().top - 120 }, 300);
    });
    phBanner();

    // ── test email ──
    try { $('#cwTestTo').val(localStorage.getItem('nlTestTo') || ''); } catch (e) {}
    $('#cwTest').on('click', function () {
        var btn = $(this), to = $('#cwTestTo').val().trim();
        if (!to) { Swal.fire('Test email', 'Enter at least one email address.', 'warning'); return; }
        try { localStorage.setItem('nlTestTo', to); } catch (e) {}
        var data = form.serializeArray();
        if (CW.readOnly) { form.find(':input[name]').each(function () { data.push({ name: this.name, value: $(this).val() }); }); }
        data.push({ name: 'test_to', value: to });
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Sending…');
        $('#cwTestRes').empty();
        $.post(CW.testUrl, $.param(data)).done(function (r) {
            if (!r.ok) { $('#cwTestRes').html('<div class="nl-flash nl-flash-error" style="margin:0;">' + esc(r.error) + '</div>'); return; }
            $('#cwTestRes').html(r.results.map(function (x) {
                return '<div style="font-size:13px;padding:5px 0;"><i class="fas ' + (x.ok ? 'fa-check-circle" style="color:#79B63C' : 'fa-exclamation-circle" style="color:#e67e22') + ';"></i> <b>' + esc(x.to) + '</b> — ' + esc(x.note) + '</div>';
            }).join(''));
        }).fail(function () { $('#cwTestRes').html('<div class="nl-flash nl-flash-error" style="margin:0;">Could not reach the server — try again.</div>'); })
          .always(function () { btn.prop('disabled', false).html('<i class="fas fa-paper-plane"></i> Send test'); });
    });

    size();
    render();
})();
</script>
JS;
echo view('send_news_latter/partials/bottom', ['extraJs' => $extraJs]);
