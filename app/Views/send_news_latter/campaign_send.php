<?php
use App\Models\send_news_latter\Nl_campaign_model;

echo view('send_news_latter/partials/top', ['title' => 'Send Newsletter', 'active' => 'campaigns']);
$isDraft = $c['status'] === 'draft';
$errors = array_values(array_filter($checks, static fn ($x) => $x[0] === 'error'));
$warns = array_values(array_filter($checks, static fn ($x) => $x[0] === 'warning'));
$aud = json_decode((string) ($c['audience_json'] ?? ''), true) ?: [];
$groupName = array_column($groups, 'name', 'id');
$fmt = static fn ($d) => $d ? date('d M Y, h:i A', strtotime($d)) : '–';
$badge = ['draft' => 'not_subscribed', 'scheduled' => 'pending', 'sending' => 'group', 'paused' => 'pending', 'sent' => 'subscribed', 'cancelled' => 'hard_bounced'];
$statusLabel = ['draft' => 'Draft', 'scheduled' => 'Scheduled', 'sending' => 'Sending', 'paused' => 'Paused', 'sent' => 'Sent', 'cancelled' => 'Stopped'];
$preview = Nl_campaign_model::merge(Nl_campaign_model::withFooter((string) $c['html_body']), Nl_campaign_model::sampleContact());
?>
<style>
    .sd-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 18px; align-items: start; }
    @media (max-width: 1100px) { .sd-grid { grid-template-columns: minmax(0, 1fr); } }
    @media (max-width: 640px) { .nl .sd-card { padding: 14px; } .nl .sd-lists { margin-left: 0; } .nl .sd-frame { height: 460px; } }
    .sd-card { background: #fff; border-radius: 14px; padding: 18px 20px; box-shadow: 0 2px 10px rgba(20,20,43,0.05); margin-bottom: 18px; }
    .sd-card h3 { font-size: 15px; font-weight: 800; margin: 0 0 12px; display: flex; gap: 10px; align-items: center; }
    .sd-card h3 .n { width: 26px; height: 26px; border-radius: 50%; background: #F15B62; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; }
    .sd-opt { display: flex; gap: 8px; align-items: flex-start; margin: 0 0 8px; font-weight: 700; font-size: 13.5px; cursor: pointer; }
    .sd-lists { border: 1px solid #eef0f2; border-radius: 10px; max-height: 230px; overflow: auto; margin: 6px 0 12px 24px; }
    .sd-lists label { display: flex; gap: 8px; align-items: center; padding: 8px 12px; border-bottom: 1px solid #f4f5f7; margin: 0; font-weight: 600; font-size: 13px; cursor: pointer; }
    .sd-lists label:last-child { border-bottom: 0; }
    .sd-lists .ct { margin-left: auto; color: #9aa0aa; font-size: 12px; white-space: nowrap; }
    .sd-count { border-radius: 12px; background: #f8f9fb; padding: 14px 16px; }
    .sd-count .big { font-size: 30px; font-weight: 800; color: #4d8a1f; line-height: 1.1; }
    .sd-count .big.zero { color: #d63c45; }
    .sd-row { display: flex; justify-content: space-between; gap: 10px; padding: 7px 0; border-bottom: 1px solid #f1f2f4; font-size: 13.5px; }
    .sd-row:last-child { border-bottom: 0; }
    .sd-row span:first-child { color: #6b7280; font-weight: 600; }
    .sd-row span:last-child { text-align: right; font-weight: 700; word-break: break-word; }
    .sd-frame { width: 100%; height: 560px; border: 0; border-radius: 8px; background: #fff; color-scheme: light; }
    .sd-bar { height: 12px; background: #eef0f2; border-radius: 8px; overflow: hidden; margin: 10px 0 6px; }
    .sd-bar span { display: block; height: 100%; background: #79B63C; transition: width .4s; }
    .sd-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 10px; margin-top: 12px; }
    .sd-stats div { background: #f8f9fb; border-radius: 10px; padding: 10px 12px; }
    .sd-stats b { display: block; font-size: 20px; }
    .sd-stats small { color: #6b7280; font-weight: 600; font-size: 12px; }
</style>

<div class="nl-head">
    <div>
        <h1><?php echo esc($c['name']); ?> <span class="nl-badge nl-st-<?php echo $badge[$c['status']] ?? 'not_subscribed'; ?>" id="sdStatus" style="vertical-align:middle;font-size:12px;"><?php echo esc($statusLabel[$c['status']] ?? $c['status']); ?></span></h1>
        <p><?php echo $isDraft ? 'Choose who receives it and when. Nothing is sent until you confirm.' : 'Sending runs in the background — this page can be closed.'; ?></p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo base_url('newsletter/campaigns/edit/' . $c['id']); ?>"><i class="fas fa-<?php echo $isDraft ? 'pen' : 'eye'; ?>"></i> <?php echo $isDraft ? 'Edit newsletter' : 'View newsletter'; ?></a>
        <?php if (!$isDraft): ?><a class="nl-btn nl-btn-primary" href="<?php echo base_url('newsletter/reports/campaign/' . $c['id']); ?>"><i class="fas fa-chart-pie"></i> Report</a><?php endif; ?>
        <a class="nl-btn" href="<?php echo base_url('newsletter/campaigns'); ?>"><i class="fas fa-list"></i> All newsletters</a>
    </div>
</div>

<?php if ($isDraft): ?>
<form method="post" action="<?php echo base_url('newsletter/campaigns/queue/' . $c['id']); ?>" id="sdForm">
<div class="sd-grid">
    <div>
        <div class="sd-card">
            <h3><span class="n">1</span> Who receives it</h3>
            <label class="sd-opt"><input type="radio" name="all" value="1"> All subscribed contacts</label>
            <label class="sd-opt"><input type="radio" name="all" value="" checked> Only these lists</label>
            <div class="sd-lists" id="sdIn">
                <?php foreach ($groups as $g): ?>
                    <label><input type="checkbox" name="groups[]" value="<?php echo (int) $g['id']; ?>" <?php echo !empty($g['is_default']) ? 'checked' : ''; ?>> <?php echo esc($g['name']); ?><?php echo !empty($g['is_default']) ? ' <span class="nl-muted">(default)</span>' : ''; ?>
                        <span class="ct"><?php echo number_format((int) $g['subscribed']); ?> subscribed / <?php echo number_format((int) $g['total']); ?></span></label>
                <?php endforeach; ?>
                <?php if (!$groups): ?><div class="nl-muted" style="padding:10px 12px;">No lists yet.</div><?php endif; ?>
            </div>
            <div style="font-weight:700;font-size:13.5px;margin:4px 0 0;">Leave out anyone in these lists (optional)</div>
            <div class="sd-lists" style="margin-left:0;max-height:160px;">
                <?php foreach ($groups as $g): ?>
                    <label><input type="checkbox" name="exclude[]" value="<?php echo (int) $g['id']; ?>"> <?php echo esc($g['name']); ?><span class="ct"><?php echo number_format((int) $g['total']); ?></span></label>
                <?php endforeach; ?>
            </div>
            <div class="sd-count">
                <div class="big" id="sdEligible">–</div>
                <div style="font-weight:700;">will receive this newsletter <span class="nl-muted" style="font-weight:600;">(each person once, even if in several lists)</span></div>
                <div class="nl-muted" id="sdWhy" style="margin-top:6px;line-height:1.6;"></div>
            </div>
            <p class="nl-muted" style="margin:10px 0 0;">Only contacts with status <b>Subscribed</b> get marketing emails. Not subscribed (e.g. CRM contacts without consent), unsubscribed, bounced and spam-complaint contacts are always left out.</p>
        </div>

        <div class="sd-card">
            <h3><span class="n">2</span> When</h3>
            <label class="sd-opt"><input type="radio" name="when" value="now" checked> Send now</label>
            <label class="sd-opt"><input type="radio" name="when" value="later"> Schedule for
                <input type="datetime-local" name="send_at" id="sdAt" style="width:auto;height:32px;margin-left:6px;" disabled></label>
            <div class="nl-muted">Times are <b><?php echo esc($tz); ?></b>. Emails go out gradually within the Amazon SES rate limit; a few thousand take a few minutes.</div>
        </div>

        <div class="sd-card">
            <h3><span class="n">3</span> Checks</h3>
            <?php if ($errors): ?>
                <div class="nl-flash nl-flash-error" style="margin:0 0 8px;">Fix these in the editor before sending:</div>
                <ul style="margin:0 0 0 18px;font-size:13.5px;"><?php foreach ($errors as $e): ?><li><?php echo esc($e[2]); ?></li><?php endforeach; ?></ul>
            <?php else: ?>
                <div style="color:#4d8a1f;font-weight:700;"><i class="fas fa-check-circle"></i> No blocking problems.</div>
            <?php endif; ?>
            <?php if ($warns): ?>
                <ul class="nl-muted" style="margin:8px 0 0 18px;"><?php foreach ($warns as $w): ?><li><?php echo esc($w[2]); ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <label class="sd-opt" style="margin-top:14px;"><input type="checkbox" name="confirm" value="1" id="sdConfirm"> I sent myself a test email and checked it (text, links, images, mobile).</label>
            <button type="submit" class="nl-btn nl-btn-primary" id="sdGo" <?php echo $errors ? 'disabled' : ''; ?>><i class="fas fa-paper-plane"></i> Review &amp; send</button>
        </div>
    </div>

    <div>
        <div class="sd-card">
            <h3><i class="fas fa-envelope-open-text" style="color:#F15B62;"></i> Summary</h3>
            <div class="sd-row"><span>Sender</span><span><?php echo esc(Nl_campaign_model::DEFAULT_FROM_NAME); ?> &lt;<?php echo esc(Nl_campaign_model::DEFAULT_FROM_EMAIL); ?>&gt;</span></div>
            <div class="sd-row"><span>Replies go to</span><span><?php echo esc(Nl_campaign_model::DEFAULT_REPLY_TO); ?></span></div>
            <div class="sd-row"><span>Subject</span><span><?php echo esc((string) $c['subject']); ?></span></div>
            <div class="sd-row"><span>Preheader</span><span><?php echo esc((string) $c['preheader']) ?: '–'; ?></span></div>
            <div class="sd-row"><span>Unsubscribe</span><span>Link + one-click unsubscribe in every email</span></div>
            <iframe class="sd-frame" id="sdFrame" sandbox="allow-popups allow-popups-to-escape-sandbox" title="Newsletter preview" style="margin-top:12px;"></iframe>
            <div class="nl-muted">Preview with a sample contact (Aman). The footer with business details is added if your HTML has none.</div>
        </div>
    </div>
</div>
</form>
<?php else: ?>
<div class="sd-grid">
    <div>
        <div class="sd-card">
            <h3><i class="fas fa-paper-plane" style="color:#F15B62;"></i> Progress</h3>
            <div class="sd-row"><span>Status</span><span id="sdStatusText"><?php echo esc($statusLabel[$c['status']] ?? $c['status']); ?></span></div>
            <div class="sd-row"><span><?php echo $c['status'] === 'scheduled' ? 'Starts' : 'Started'; ?></span><span><?php echo esc($fmt($c['send_started_at'] ?: $c['scheduled_at'])); ?> <span class="nl-muted"><?php echo esc($tz); ?></span></span></div>
            <?php if ($c['sent_at']): ?><div class="sd-row"><span>Finished</span><span><?php echo esc($fmt($c['sent_at'])); ?></span></div><?php endif; ?>
            <div class="sd-row"><span>Audience</span><span><?php
                $parts = [];
                if (!empty($aud['all'])) { $parts[] = 'All subscribed contacts'; }
                foreach ((array) ($aud['groups'] ?? []) as $gid) { $parts[] = $groupName[$gid] ?? ('List #' . $gid); }
                $ex = array_map(static fn ($gid) => $groupName[$gid] ?? ('List #' . $gid), (array) ($aud['exclude'] ?? []));
                echo esc(implode(', ', $parts)) . ($ex ? '<br><span class="nl-muted">without: ' . esc(implode(', ', $ex)) . '</span>' : '');
            ?></span></div>
            <div class="sd-bar"><span id="sdBar" style="width:0"></span></div>
            <div class="nl-muted" id="sdBarText"></div>
            <div class="sd-stats">
                <div><b id="sdSent">0</b><small>Sent</small></div>
                <div><b id="sdQueued">0</b><small>Waiting</small></div>
                <div><b id="sdSkipped">0</b><small>Skipped</small></div>
                <div><b id="sdFailed">0</b><small>Failed</small></div>
            </div>
            <div class="sd-stats">
                <div><b id="sdDelivered">0</b><small>Delivered</small></div>
                <div><b id="sdBounces">0</b><small>Bounces</small></div>
                <div><b id="sdComplaints">0</b><small>Spam complaints</small></div>
                <div><b id="sdUnsubs">0</b><small>Unsubscribes</small></div>
            </div>
            <div class="nl-muted" style="margin-top:8px;">"Delivered" means accepted by the receiving mail server — not a promise it reached the inbox. Skipped = unsubscribed / bounced after it was queued.</div>
            <div class="nl-flash nl-flash-error" id="sdErr" style="display:none;margin:10px 0 0;"></div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;">
                <?php foreach ([['pause', 'Pause', 'pause', ['scheduled', 'sending']], ['resume', 'Resume', 'play', ['paused']],
                                ['cancel', $c['sent_count'] > 0 ? 'Stop sending' : 'Cancel (back to draft)', 'stop', ['scheduled', 'sending', 'paused']]] as [$act, $label, $icon, $states]):
                    if (!in_array($c['status'], $states, true)) { continue; } ?>
                    <form method="post" action="<?php echo base_url('newsletter/campaigns/control/' . $c['id']); ?>"<?php echo $act === 'cancel' ? ' data-confirm="Stop this newsletter? Emails not sent yet will not be sent."' : ''; ?>>
                        <input type="hidden" name="action" value="<?php echo $act; ?>">
                        <button class="nl-btn nl-btn-sm <?php echo $act === 'cancel' ? '' : 'nl-btn-outline'; ?>" type="submit" <?php echo $act === 'cancel' ? 'style="color:#d63c45;"' : ''; ?>><i class="fas fa-<?php echo $icon; ?>"></i> <?php echo esc($label); ?></button>
                    </form>
                <?php endforeach; ?>
                <?php if ($c['public_token']): ?><a class="nl-btn nl-btn-sm" target="_blank" rel="noopener" href="<?php echo esc(\App\Models\send_news_latter\Nl_campaign_model::publicUrl('v/' . $c['public_token'])); ?>"><i class="fas fa-globe"></i> View in browser page</a><?php endif; ?>
            </div>
        </div>
        <?php if ($failures): ?>
        <div class="sd-card">
            <h3>Not sent</h3>
            <div class="nl-table-wrap" style="box-shadow:none;border:1px solid #eef0f2;">
                <table class="nl-table"><tr><th>Email</th><th>Status</th><th>Why</th></tr>
                    <?php foreach ($failures as $f): ?><tr><td><?php echo esc($f['email']); ?></td><td><?php echo esc(ucfirst($f['status'])); ?></td><td class="nl-muted"><?php echo esc((string) $f['error']); ?></td></tr><?php endforeach; ?>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <div>
        <div class="sd-card">
            <h3>What was sent</h3>
            <div class="sd-row"><span>Subject</span><span><?php echo esc((string) $c['subject']); ?></span></div>
            <div class="sd-row"><span>Sender</span><span><?php echo esc((string) $c['from_name']); ?> &lt;<?php echo esc((string) $c['from_email']); ?>&gt;</span></div>
            <iframe class="sd-frame" id="sdFrame" sandbox="allow-popups allow-popups-to-escape-sandbox" title="Newsletter preview" style="margin-top:12px;"></iframe>
        </div>
    </div>
</div>
<?php endif; ?>
<?php
$cfg = json_encode([
    'isDraft' => $isDraft, 'status' => $c['status'],
    'countUrl' => base_url('newsletter/campaigns/audience_count'),
    'progressUrl' => base_url('newsletter/campaigns/progress/' . $c['id']),
    'preview' => $preview, 'subject' => (string) $c['subject'], 'tz' => $tz,
    'groups' => array_column($groups, 'name', 'id'),
], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
$extraJs = '<script>var SD = ' . $cfg . ';</script>' . <<<'JS'
<script>
(function () {
    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
    // Preview through a blob URL (sandboxed: nothing in the email can run here).
    var fr = document.getElementById('sdFrame');
    if (fr) { fr.src = URL.createObjectURL(new Blob([SD.preview.replace(/<head\b[^>]*>/i, function (m) { return m + '<base target="_blank">'; })], { type: 'text/html;charset=utf-8' })); }

    if (SD.isDraft) {
        var form = $('#sdForm'), count = 0, timer = null;
        function aud() { return form.serialize(); }
        function refresh() {
            clearTimeout(timer);
            timer = setTimeout(function () {
                $.post(SD.countUrl, aud()).done(function (r) {
                    if (!r.ok) { $('#sdWhy').text(r.error); return; }
                    count = r.eligible;
                    $('#sdEligible').text(r.eligible.toLocaleString()).toggleClass('zero', r.eligible === 0);
                    var why = [];
                    if (r.no_consent) { why.push(r.no_consent.toLocaleString() + ' left out: Not subscribed (no consent)'); }
                    if (r.blocked) { why.push(r.blocked.toLocaleString() + ' left out: unsubscribed / bounced / complained'); }
                    if (r.excluded_lists) { why.push(r.excluded_lists.toLocaleString() + ' left out: in an excluded list'); }
                    $('#sdWhy').html(why.length ? why.map(esc).join('<br>') : (r.total ? '' : 'Choose all subscribed contacts or at least one list.'));
                });
            }, 250);
        }
        form.on('change', 'input', function () {
            var all = form.find('[name=all]:checked').val() === '1';
            $('#sdIn').css('opacity', all ? .45 : 1).find('input').prop('disabled', all);
            $('#sdAt').prop('disabled', form.find('[name=when]:checked').val() !== 'later');
            refresh();
        });
        refresh();
        form.on('submit', function (e) {
            if (form.data('ok')) { return; }
            e.preventDefault();
            if (!$('#sdConfirm').is(':checked')) { Swal.fire('One more step', 'Please send yourself a test email first and tick the box.', 'warning'); return; }
            if (!count) { Swal.fire('Nobody to send to', 'The chosen audience has no Subscribed contacts.', 'warning'); return; }
            var all = form.find('[name=all]:checked').val() === '1';
            var lists = all ? 'All subscribed contacts' : form.find('[name="groups[]"]:checked').map(function () { return SD.groups[this.value]; }).get().join(', ');
            var later = form.find('[name=when]:checked').val() === 'later';
            var at = $('#sdAt').val();
            if (later && !at) { Swal.fire('When?', 'Choose the date and time to send.', 'warning'); return; }
            Swal.fire({
                type: 'warning', title: later ? 'Schedule this newsletter?' : 'Send this newsletter now?', showCancelButton: true,
                confirmButtonText: later ? 'Yes, schedule' : 'Yes, send now', cancelButtonText: 'Cancel',
                html: '<div style="text-align:left;font-size:14px;line-height:1.7;">' +
                    '<b>Subject:</b> ' + esc(SD.subject) + '<br><b>Audience:</b> ' + esc(lists) + '<br><b>Recipients:</b> ' + count.toLocaleString() +
                    '<br><b>When:</b> ' + (later ? esc(at.replace('T', ' ')) + ' ' + esc(SD.tz) : 'Now') + '<br><span style="color:#6b7280;font-size:13px;">After this it cannot be edited — only paused or stopped.</span></div>'
            }).then(function (res) { if (res.value) { form.data('ok', 1); $('#sdGo').prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Starting…'); form.submit(); } });
        });
        return;
    }

    // Progress (also moves the sending forward while open).
    var label = { scheduled: 'Scheduled', sending: 'Sending', paused: 'Paused', sent: 'Sent', cancelled: 'Stopped', draft: 'Draft' };
    function show(r) {
        var p = r.progress, done = p.sent + p.failed + p.skipped, pct = p.total ? Math.round(done * 100 / p.total) : 0;
        $('#sdBar').css('width', pct + '%');
        $('#sdBarText').text(done.toLocaleString() + ' of ' + p.total.toLocaleString() + ' done (' + pct + '%)');
        $('#sdSent').text(p.sent.toLocaleString()); $('#sdQueued').text(p.queued.toLocaleString());
        $('#sdSkipped').text(p.skipped.toLocaleString()); $('#sdFailed').text(p.failed.toLocaleString());
        $('#sdDelivered').text(r.delivered.toLocaleString()); $('#sdBounces').text(r.bounces.toLocaleString());
        $('#sdComplaints').text(r.complaints.toLocaleString()); $('#sdUnsubs').text(r.unsubscribes.toLocaleString());
        $('#sdStatusText, #sdStatus').text(label[r.status] || r.status);
        $('#sdErr').toggle(!!r.last_error && p.failed > 0).text(r.last_error ? 'Last error: ' + r.last_error : '');
        if (r.status !== SD.status && (r.status === 'sent' || r.status === 'cancelled' || r.status === 'draft')) { location.reload(); }
    }
    function poll() {
        $.getJSON(SD.progressUrl).done(function (r) {
            if (!r.ok) { return; }
            show(r);
            if (['scheduled', 'sending'].indexOf(r.status) >= 0) { setTimeout(poll, 3000); }
            else if (r.status === 'sent') { setTimeout(poll, 30000); } // delivered / bounce counts keep coming in
        }).fail(function () { setTimeout(poll, 10000); });
    }
    poll();
})();
</script>
JS;
echo view('send_news_latter/partials/bottom', ['extraJs' => $extraJs]);
