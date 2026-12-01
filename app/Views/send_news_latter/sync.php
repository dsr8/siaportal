<?php
echo view('send_news_latter/partials/top', ['title' => 'Contact Sync', 'active' => 'sync']);
$fmt = static fn ($d) => $d ? date('d M Y H:i', strtotime($d)) : '–';
?>
<div class="nl-head">
    <div>
        <h1>Contact sync</h1>
        <p>Website subscribe / unsubscribe forms and the CRM "Download email" lists come in here automatically.</p>
    </div>
    <div class="nl-actions">
        <form method="post" action="<?php echo base_url('newsletter/sync/run'); ?>" id="nlSyncRun">
            <button class="nl-btn nl-btn-primary" type="submit"><i class="fas fa-sync-alt"></i> Run sync now</button>
        </form>
    </div>
</div>

<?php if (session()->getFlashdata('web_message')): ?>
    <div class="nl-card" style="border-left:4px solid #2563c9;padding:12px 16px;margin-bottom:14px;"><?php echo esc(session()->getFlashdata('web_message')); ?></div>
<?php endif; ?>

<?php // ── Website forms (www.siaimmigration.com subscribe page + unsubscribe page) ── ?>
<h3 style="margin:4px 0 10px;font-size:17px;">Website forms</h3>
<div class="nl-table-wrap" style="margin-bottom:12px;">
    <table class="nl-table">
        <thead>
            <tr><th>Website form</th><th>Goes into</th><th>Waiting</th><th>Result of every form sent</th><th>Last run</th><th>Total</th><th>Error</th></tr>
        </thead>
        <tbody>
        <?php foreach ($web as $w): $st = $w['state']; ?>
            <tr>
                <td style="min-width:190px;"><b><?php echo esc($w['label']); ?></b>
                    <div class="nl-muted"><?php echo $w['key'] === 'website_subscribe'
                        ? '<a href="https://www.siaimmigration.com/nl/subscribe" target="_blank" rel="noopener">siaimmigration.com/nl/subscribe</a>'
                        : '<a href="https://www.siaimmigration.com/Home/unsubscribe" target="_blank" rel="noopener">siaimmigration.com/Home/unsubscribe</a>'; ?></div>
                    <div class="nl-muted">source: <?php echo esc($w['source']); ?></div>
                </td>
                <td style="min-width:220px;">
                    <?php if ($w['key'] === 'website_subscribe'): $att = $w['list']; ?>
                        <form method="post" action="<?php echo base_url('newsletter/sync/set_list'); ?>" class="nl-web-list">
                            <input type="hidden" name="source_key" value="website_subscribe">
                            <input type="hidden" name="add_to_list" value="1">
                            <select name="group_id" style="height:34px;">
                                <?php foreach ($groups as $g): ?>
                                    <option value="<?php echo (int) $g['id']; ?>" <?php echo $att && (int) $att['group_id'] === (int) $g['id'] ? 'selected' : ''; ?>><?php echo esc($g['name']) . (!empty($g['is_default']) ? ' (default)' : ''); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="nl-btn nl-btn-sm nl-btn-outline js-save" type="submit" style="display:none;">Save</button>
                        </form>
                        <div class="nl-muted" style="margin-top:4px;">as <b>Subscribed</b><?php echo $att ? ' — list <a href="' . base_url('newsletter/contacts?group_id=' . (int) $att['group_id']) . '" style="color:#2563c9;font-weight:700;">' . esc($att['group_name']) . '</a>' : ''; ?></div>
                    <?php else: ?>
                        <span class="nl-badge nl-st-unsubscribed">Unsubscribed</span>
                        <div class="nl-muted" style="margin-top:4px;">removed from every newsletter</div>
                    <?php endif; ?>
                </td>
                <td><?php echo number_format($w['waiting']); ?><div class="nl-muted">new rows</div></td>
                <td style="min-width:260px;">
                    <?php if (empty($w['counts'])): ?><span class="nl-muted">Nothing yet</span><?php endif; ?>
                    <?php foreach ($w['counts'] as $r => $n): $lab = \App\Models\send_news_latter\Nl_sync_model::WEB_RESULTS[$r] ?? [$r, '']; ?>
                        <div style="display:flex;justify-content:space-between;gap:10px;margin:2px 0;">
                            <span class="nl-badge <?php echo esc($lab[1]); ?>"><?php echo esc($lab[0]); ?></span><b><?php echo number_format($n); ?></b>
                        </div>
                    <?php endforeach; ?>
                </td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($st['last_run_at'] ?? null)); ?></td>
                <td><?php if ($w['total'] > 0): ?><a href="<?php echo base_url('newsletter/contacts?source=' . urlencode($w['source'])); ?>" style="color:#2563c9;font-weight:800;" title="Forms processed — click for the contacts this form created"><?php echo number_format($w['total']); ?></a><?php else: ?>–<?php endif; ?></td>
                <td style="color:#d63c45;font-size:12.5px;max-width:240px;"><?php echo esc($st['last_error'] ?? ''); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if (!empty($webRecent)): ?>
<details class="nl-card" style="margin-bottom:20px;padding:12px 16px;">
    <summary style="cursor:pointer;font-weight:700;">Latest website form entries (<?php echo count($webRecent); ?>)</summary>
    <div class="nl-table-wrap" style="margin-top:10px;">
        <table class="nl-table">
            <thead><tr><th>Form</th><th>Email</th><th>Result</th><th>Detail</th><th>Email to person</th><th>Sent on website</th></tr></thead>
            <tbody>
            <?php foreach ($webRecent as $r): $lab = \App\Models\send_news_latter\Nl_sync_model::WEB_RESULTS[$r['result']] ?? [$r['result'], '']; ?>
                <tr>
                    <td><?php echo $r['source_key'] === 'website_subscribe' ? 'Subscribe' : 'Unsubscribe'; ?></td>
                    <td><?php if ($r['contact_id']): ?><a href="<?php echo base_url('newsletter/contacts/view/' . (int) $r['contact_id']); ?>" style="color:#2563c9;"><?php echo esc($r['email']); ?></a><?php else: echo esc($r['email']); endif; ?></td>
                    <td><span class="nl-badge <?php echo esc($lab[1]); ?>"><?php echo esc($lab[0]); ?></span></td>
                    <td class="nl-muted"><?php echo esc($r['detail']); ?></td>
                    <td><?php echo $r['mail_sent'] ? 'Sent' : '–'; ?></td>
                    <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($r['row_date'])); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</details>
<?php endif; ?>

<h3 style="margin:4px 0 10px;font-size:17px;">CRM lists</h3>
<?php // Download the contacts a CRM list brought in, by the date they were added to the newsletter (CSV, opens in Excel). ?>
<form class="nl-filters" method="get" action="<?php echo base_url('newsletter/contacts/export'); ?>" id="crmDownload" style="margin-bottom:14px;">
    <div class="f" style="flex:2;"><label>Download CRM list (Excel)</label>
        <select name="source">
            <option value="crm_all">All CRM lists</option>
            <?php foreach ($sources as $s): ?>
                <option value="<?php echo esc($s['source']); ?>"><?php echo esc($s['label']); ?> (<?php echo number_format($s['total']); ?>)</option>
            <?php endforeach; ?>
        </select></div>
    <div class="f"><label>From (date added)</label><input type="date" name="from" max="<?php echo date('Y-m-d'); ?>" style="border:none;background:transparent;padding:0;height:20px;font-size:13px;font-weight:700;"></div>
    <div class="f"><label>To</label><input type="date" name="to" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" style="border:none;background:transparent;padding:0;height:20px;font-size:13px;font-weight:700;"></div>
    <button class="nl-btn nl-btn-primary" type="submit"><i class="fas fa-file-excel"></i> Download</button>
</form>
<div class="nl-table-wrap" style="margin-bottom:20px;">
    <table class="nl-table">
        <thead>
            <tr><th>CRM list</th><th>Add to newsletter list</th><th>Status</th><th>Waiting</th><th>Last success</th><th>Last run</th><th>Last run added</th><th>Total synced</th><th>Error</th></tr>
        </thead>
        <tbody>
        <?php foreach ($sources as $s): $st = $s['state']; ?>
            <tr>
                <td><b><?php echo esc($s['label']); ?></b><div class="nl-muted">source: <?php echo esc($s['source']); ?></div></td>
                <td style="min-width:230px;">
                    <?php $att = $s['list']; ?>
                    <form method="post" action="<?php echo base_url('newsletter/sync/set_list'); ?>" class="nl-sync-list">
                        <input type="hidden" name="source_key" value="<?php echo esc($s['key']); ?>">
                        <label style="display:flex;align-items:center;gap:7px;margin:0;cursor:pointer;">
                            <input type="checkbox" name="add_to_list" value="1" class="js-on" <?php echo $att ? 'checked' : ''; ?>> Add to list
                        </label>
                        <div class="js-more" style="<?php echo $att ? '' : 'display:none;'; ?>margin-top:6px;">
                            <select name="group_id" style="height:34px;">
                                <option value="">— Choose list —</option>
                                <?php foreach ($groups as $g): ?>
                                    <option value="<?php echo (int) $g['id']; ?>" <?php echo $att && (int) $att['group_id'] === (int) $g['id'] ? 'selected' : ''; ?>><?php echo esc($g['name']) . (!empty($g['is_default']) ? ' (default)' : ''); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($st && (int) $st['last_id'] > 0): ?>
                                <label style="display:flex;align-items:flex-start;gap:6px;margin:6px 0 0;font-weight:600;font-size:12px;color:#6b7280;cursor:pointer;">
                                    <input type="checkbox" name="add_existing" value="1" style="margin-top:2px;"> Also add people already synced from this CRM list
                                </label>
                            <?php endif; ?>
                        </div>
                        <button class="nl-btn nl-btn-sm nl-btn-outline js-save" type="submit" style="margin-top:6px;display:none;">Save</button>
                    </form>
                    <?php if ($att): ?>
                        <div class="nl-muted" style="margin-top:4px;">New contacts go into <a href="<?php echo base_url('newsletter/contacts?group_id=' . (int) $att['group_id']); ?>" style="color:#2563c9;font-weight:700;"><?php echo esc($att['group_name']); ?></a><?php echo !empty($att['is_default']) ? ' (default)' : ''; ?></div>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if (!$st): ?>
                        <span class="nl-badge nl-st-pending">Not started</span>
                        <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap;">
                            <form method="post" action="<?php echo base_url('newsletter/sync/start'); ?>"
                                  data-confirm="Only CRM records added from now on will be synced. The existing <?php echo number_format($s['pending']); ?> records are skipped.">
                                <input type="hidden" name="source_key" value="<?php echo esc($s['key']); ?>">
                                <input type="hidden" name="mode" value="from_now">
                                <button class="nl-btn nl-btn-sm nl-btn-outline" type="submit">Start from now</button>
                            </form>
                            <form method="post" action="<?php echo base_url('newsletter/sync/start'); ?>"
                                  data-confirm="All <?php echo number_format($s['pending']); ?> existing records in this list will be loaded as Not subscribed contacts on the next run.">
                                <input type="hidden" name="source_key" value="<?php echo esc($s['key']); ?>">
                                <input type="hidden" name="mode" value="load_existing">
                                <button class="nl-btn nl-btn-sm" type="submit">Load existing too</button>
                            </form>
                        </div>
                    <?php elseif (!empty($st['last_error'])): ?>
                        <span class="nl-badge nl-st-hard_bounced">Failing</span>
                    <?php else: ?>
                        <span class="nl-badge nl-st-subscribed">Active</span>
                        <div class="nl-muted" style="margin-top:4px;"><?php echo $st['started_mode'] === 'from_now' ? 'From' : 'All since'; ?> <?php echo esc($fmt($st['started_at'])); ?></div>
                    <?php endif; ?>
                    <?php if ($st && $st['started_mode'] === 'from_now' && $s['skipped'] > 0): ?>
                        <form method="post" action="<?php echo base_url('newsletter/sync/load_existing'); ?>" style="margin-top:8px;"
                              data-confirm="The <?php echo number_format($s['skipped']); ?> older records skipped by &quot;Start from now&quot; will be loaded as Not subscribed contacts on the next run.">
                            <input type="hidden" name="source_key" value="<?php echo esc($s['key']); ?>">
                            <button class="nl-btn nl-btn-sm" type="submit">Load existing too (<?php echo number_format($s['skipped']); ?>)</button>
                        </form>
                    <?php endif; ?>
                </td>
                <td><?php echo number_format($s['pending']); ?><div class="nl-muted"><?php echo $st ? 'new rows' : 'rows with email'; ?></div></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($st['last_success_at'] ?? null)); ?></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($st['last_run_at'] ?? null)); ?></td>
                <td><?php echo $st ? number_format((int) $st['last_added']) : '–'; ?></td>
                <td style="white-space:nowrap;"><?php if ($s['total'] > 0): ?><a href="<?php echo base_url('newsletter/contacts?source=' . urlencode($s['source'])); ?>" style="color:#2563c9;font-weight:800;"><?php echo number_format($s['total']); ?></a>
                    <div style="margin-top:6px;"><a href="#crmDownload" class="nl-btn nl-btn-sm nl-btn-outline js-crm-dl" data-source="<?php echo esc($s['source']); ?>" title="Download this CRM list (choose dates)"><i class="fas fa-file-excel"></i> Excel</a></div>
                    <?php else: ?>–<?php endif; ?></td>
                <td style="color:#d63c45;font-size:12.5px;max-width:240px;"><?php echo esc($st['last_error'] ?? ''); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="nl-card">
    <h3>How it works</h3>
    <ul class="nl-muted" style="padding-left:18px;line-height:1.8;margin:0;">
        <li><b>Website subscribe form:</b> the person ticks the consent box and "I'm not a robot" → <b>Subscribed</b> at once, put into the chosen list (default list), welcome email. Already subscribed → no change, no second email. Someone who <b>unsubscribed before</b> stays Unsubscribed — they only get an email link, and only their own click subscribes them again. Hard bounced / spam complaint → never mailed again.</li>
        <li><b>Website unsubscribe form</b> (including all its old records): <b>Unsubscribed</b> at once, every email still queued for them is stopped, and a "you are unsubscribed" email goes to them (not for old records). An email we never had is saved as Unsubscribed, so a later upload or sync can never mail it.</li>
        <li><b>An unsubscribed email never gets a newsletter:</b> only Subscribed contacts are sent to, the status is checked again right before each email, and no upload, sync, website form or manual edit can turn Unsubscribed back into Subscribed.</li>
        <li>The website runs this right after each form is sent; the cron and "Run sync now" also run it, so nothing is missed.</li>
        <li>Same 8 lists as sia_backoffice <b>Download email</b>. Records are only read, never changed.</li>
        <li>Each list remembers the last record it synced, so each run only picks up new records (up to 5,000 per list per run).</li>
        <li>New people are added as <b>Not subscribed</b>: being in the CRM is not newsletter consent. Source shows which list they came from.</li>
        <li>Same duplicate rules as imports. Unsubscribed, hard-bounced and spam-complaint contacts stay blocked. Alternate emails are added as their own contacts.</li>
        <li><b>Default list:</b> every CRM list puts its contacts into the default list (set on the <a href="<?php echo base_url('newsletter/groups'); ?>">Lists</a> page) unless you choose another list or untick "Add to list" — for "Run sync now" and for the automatic cron.</li>
        <li><b>Add to list:</b> tick it and choose a newsletter list — every sync then also puts that CRM list's contacts into it, with the same checks as an upload: an email is never twice in one list, blocked contacts are not added, invalid emails are reported. Untick to stop; people already in the list stay. "Also add people already synced" fills the list once with contacts this CRM list brought in before.</li>
        <li>Every run that adds rows shows in <a href="<?php echo base_url('newsletter/imports/history'); ?>">Upload reports</a> with its full report.</li>
    </ul>
</div>
<?php
$extraJs = <<<'JS'
<script>
    $('.nl-web-list').each(function () {
        var f = $(this), start = f.serialize();
        f.on('change', 'select', function () { f.find('.js-save').toggle(f.serialize() !== start); });
    });
    $('#nlSyncRun').on('submit', function () {
        $(this).find('button').prop('disabled', true).html('Syncing… please wait');
    });
    // "Add to list": show the list picker when ticked; Save appears once something changes.
    $('.nl-sync-list').each(function () {
        var f = $(this), start = f.serialize();
        f.on('change', 'input, select', function () {
            f.find('.js-more').toggle(f.find('.js-on').is(':checked'));
            f.find('.js-save').toggle(f.serialize() !== start);
        });
        f.on('submit', function () {
            if (f.find('.js-on').is(':checked') && !f.find('select').val()) {
                Swal.fire('Choose a list', 'Please choose which newsletter list these contacts should go into.', 'warning');
                return false;
            }
            f.find('.js-save').prop('disabled', true).text('Saving…');
        });
    });
    // "Excel" in a CRM list row: pick that list in the download bar above, then choose the dates there.
    $('.js-crm-dl').on('click', function (e) {
        e.preventDefault();
        var f = $('#crmDownload');
        f.find('select[name=source]').val($(this).data('source'));
        $('html, body').animate({ scrollTop: f.offset().top - 90 }, 250);
        f.find('input[name=from]').trigger('focus');
    });
    $('#crmDownload').on('submit', function () {
        var from = this.from.value, to = this.to.value;
        if (from && to && from > to) {
            Swal.fire('Check the dates', '"From" must be on or before "To".', 'warning');
            return false;
        }
    });
</script>
JS;
echo view('send_news_latter/partials/bottom', ['extraJs' => $extraJs]);
?>
