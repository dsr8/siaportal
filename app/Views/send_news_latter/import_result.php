<?php
echo view('send_news_latter/partials/top', ['title' => 'Upload Result', 'active' => 'imports']);
$im = $import;
$rs = $im['run_status'] ?? 'done';
$running = in_array($rs, ['staging', 'staged', 'processing'], true);
$isList = !empty($im['group_id']);
$skipped = (int) $im['duplicates'] + (int) $im['invalid'] + (int) $im['blocked'];
$total = max((int) ($im['total_rows'] ?? 0), (int) $im['processed']);
$repeatInFile = max(0, (int) $im['duplicates'] - ($isList ? (int) $im['already_in_list'] : 0));
?>
<div class="nl-head">
    <div>
        <h1>Upload #<?php echo (int) $im['id']; ?><?php echo $running ? ' — checking…' : ' result'; ?></h1>
        <p><?php echo esc($im['file_name']); ?> · <?php echo ['suppression' => 'Suppression list', 'sync' => 'CRM sync'][$im['import_type']] ?? 'Contacts'; ?>
           · <?php echo esc(date('d M Y H:i', strtotime($im['insert_on']))); ?>
           <?php if (!empty($im['group_name'])): ?> · list <b><?php echo esc($im['group_name']); ?></b><?php endif; ?></p>
    </div>
    <div class="nl-actions">
        <?php if ($isList): ?>
            <a class="nl-btn" href="<?php echo base_url('newsletter/contacts?group_id=' . $im['group_id']); ?>"><i class="fas fa-users"></i> View list</a>
            <a class="nl-btn" href="<?php echo base_url('newsletter/groups/duplicates/' . $im['group_id']); ?>"><i class="fas fa-copy"></i> All duplicate tries of this list</a>
        <?php endif; ?>
        <a class="nl-btn" href="<?php echo base_url('newsletter/imports/history' . ($isList ? '?list=' . $im['group_id'] : '')); ?>"><i class="fas fa-file-alt"></i> <?php echo $isList ? 'All upload reports of this list' : 'All upload reports'; ?></a>
        <a class="nl-btn nl-btn-primary" href="<?php echo base_url('newsletter/imports' . ($isList ? '?group_id=' . $im['group_id'] : '')); ?>">Upload more</a>
    </div>
</div>

<?php if ($rs === 'abandoned'): ?>
    <div class="nl-flash nl-flash-error">&#9888;&#65039; This upload was not finished within 3 days and was stopped. The rows shown below were saved; upload the file again to add the rest (rows already in the list will be skipped).</div>
<?php endif; ?>

<?php if ($running): ?>
<div class="nl-card" id="nlProgCard">
    <h3>Checking emails <span class="nl-muted" id="nlProgPct" style="font-weight:600;"></span></h3>
    <div style="height:12px;background:#eef0f2;border-radius:6px;overflow:hidden;margin-bottom:8px;"><div id="nlProgBar" style="height:100%;width:0;background:#F15B62;transition:width .25s;"></div></div>
    <div class="nl-muted" id="nlProgText">Starting…</div>
    <div class="nl-muted" style="margin-top:6px;">You can leave this page — come back to this upload from Upload history and it will continue.</div>
</div>
<?php endif; ?>

<div class="nl-stats" id="nlStats">
    <?php
    $cards = $isList ? [
        ['total', 'file', 'total_rows', $total, 'Total rows'],
        ['subscribed', 'plus', 'list_added', $im['list_added'], 'Added to list'],
        ['not_subscribed', 'copy', 'already_in_list', $im['already_in_list'], 'Already in list (skipped)'],
        ['pending', 'copy', 'repeat', $repeatInFile, 'Repeated in file'],
        ['hard_bounced', 'x', 'invalid', $im['invalid'], 'Invalid'],
        ['complained', 'alert', 'blocked', $im['blocked'], 'Blocked (kept blocked)'],
        ['total', 'user', 'added', $im['added'], 'New contacts created'],
    ] : [
        ['total', 'file', 'total_rows', $total, 'Total rows'],
        ['subscribed', 'plus', 'added', $im['added'], 'Added'],
        ['pending', 'edit', 'updated', $im['updated'], 'Updated'],
        ['not_subscribed', 'copy', 'duplicates', $im['duplicates'], 'Duplicates skipped'],
        ['hard_bounced', 'x', 'invalid', $im['invalid'], 'Invalid'],
        ['complained', 'alert', 'blocked', $im['blocked'], 'Blocked (kept blocked)'],
    ];
    $cardTab = ['already_in_list' => 'in_list', 'repeat' => 'repeat', 'invalid' => 'invalid', 'blocked' => 'blocked', 'duplicates' => 'exists'];
    foreach ($cards as [$cls, $ic, $key, $val, $lbl]):
        $link = (!$running && (int) $val > 0 && isset($cardTab[$key])) ? base_url('newsletter/imports/result/' . $im['id']) . '?show=' . $cardTab[$key] . '#skipped' : null;
        $tag = $link ? 'a' : 'div';
    ?>
        <<?php echo $tag; ?> class="nl-stat nl-bd-<?php echo $cls; ?>"<?php echo $link ? ' href="' . $link . '" title="Show these emails"' : ''; ?>>
            <div class="ic"><?php echo nl_icon($ic); ?></div>
            <div><div class="v" data-k="<?php echo $key; ?>"><?php echo number_format((int) $val); ?></div><div class="l"><?php echo esc($lbl); ?><?php echo $link ? ' &rsaquo;' : ''; ?></div></div>
        </<?php echo $tag; ?>>
    <?php endforeach; ?>
</div>

<?php if (!$running):
    $types = \App\Models\send_news_latter\Nl_import_model::ISSUE_TYPES;
    $badge = ['in_list' => 'pending', 'repeat' => 'not_subscribed', 'exists' => 'not_subscribed', 'invalid' => 'hard_bounced', 'blocked' => 'complained'];
    $tabUrl = static fn ($t, $p = 1) => base_url('newsletter/imports/result/' . $im['id']) . '?show=' . $t . ($p > 1 ? '&page=' . $p : '') . '#skipped';
?>
<style>
    .rs-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
    .rs-tabs a { border: 1.5px solid #e6e8eb; border-radius: 20px; padding: 7px 14px; font-size: 13px; font-weight: 700; color: #6b7280; background: #fff; }
    .rs-tabs a:hover { border-color: #f0a5a5; color: #1f2430; }
    .rs-tabs a.on { border-color: #F15B62; background: #fdeeef; color: #F15B62; }
    .rs-tabs a b { margin-left: 4px; }
</style>
<div class="nl-card" id="skipped">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px;">
        <h3 style="margin:0;">Emails not added</h3>
        <?php if ($issueTotal > 0): ?>
            <a class="nl-btn nl-btn-sm" href="<?php echo base_url('newsletter/imports/issues/' . $im['id']) . ($show !== 'all' ? '?type=' . $show : ''); ?>">
                <i class="fas fa-download"></i> Download <?php echo $show === 'all' ? 'all' : esc(strtolower($types[$show][0])); ?> (<?php echo number_format($issueTotal); ?>)</a>
        <?php endif; ?>
    </div>

    <?php if (empty($counts)): ?>
        <p class="nl-muted" style="margin:0;">&#9989; Nothing was skipped — every email was added.</p>
    <?php else: ?>
        <div class="rs-tabs">
            <?php foreach ($counts as $t => $n): ?>
                <a href="<?php echo $tabUrl($t); ?>" class="<?php echo $show === $t ? 'on' : ''; ?>"><?php echo esc($types[$t][0]); ?> <b><?php echo number_format($n); ?></b></a>
            <?php endforeach; ?>
            <?php if (count($counts) > 1): ?>
                <a href="<?php echo $tabUrl('all'); ?>" class="<?php echo $show === 'all' ? 'on' : ''; ?>">All <b><?php echo number_format(array_sum($counts)); ?></b></a>
            <?php endif; ?>
        </div>
        <?php if ($show === 'in_list'): ?>
            <p class="nl-muted" style="margin:-4px 0 12px;">These emails were already in <b><?php echo esc($im['group_name'] ?? 'this list'); ?></b>, so they were not added again.</p>
        <?php elseif ($show === 'repeat'): ?>
            <p class="nl-muted" style="margin:-4px 0 12px;">These emails came more than once in this file. The first one was used; the repeats are listed here.</p>
        <?php endif; ?>

        <div class="nl-table-wrap" style="border:none;">
            <table class="nl-table">
                <tr><th>Row</th><th>Email</th><th>Reason</th><th>Detail</th></tr>
                <?php foreach ($issues as $i):
                    $kind = $i['issue'];
                    if ($kind === 'duplicate') {
                        $kind = strpos($i['detail'], 'Already in this list') === 0 ? 'in_list' : (strpos($i['detail'], 'Repeated') === 0 ? 'repeat' : 'exists');
                    }
                ?>
                    <tr>
                        <td><?php echo (int) $i['row_no']; ?></td>
                        <td style="font-weight:700;"><?php echo esc($i['email']); ?></td>
                        <td><span class="nl-badge nl-st-<?php echo $badge[$kind] ?? 'not_subscribed'; ?>"><?php echo esc($types[$kind][0] ?? ucfirst($kind)); ?></span></td>
                        <td class="nl-muted"><?php echo esc($i['detail']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
        <?php if ($pages > 1): ?>
            <div class="nl-pg" style="padding:14px 0 0;">
                <span>Page <?php echo $page; ?> of <?php echo $pages; ?> · <?php echo number_format($issueTotal); ?> emails</span>
                <div class="pg">
                    <?php if ($page > 1): ?><a class="nav" href="<?php echo $tabUrl($show, $page - 1); ?>">&lsaquo; Prev</a><?php endif; ?>
                    <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
                        <a href="<?php echo $tabUrl($show, $p); ?>" class="<?php echo $p === $page ? 'on' : ''; ?>"><?php echo $p; ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $pages): ?><a class="nav" href="<?php echo $tabUrl($show, $page + 1); ?>">Next &rsaquo;</a><?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php
$extraJs = '';
if ($running) {
    $processUrl = json_encode(base_url('newsletter/imports/process/' . (int) $im['id']));
    $isListJs = $isList ? 'true' : 'false';
    $extraJs = <<<JS
<script>
(function () {
    var url = {$processUrl}, isList = {$isListJs}, errors = 0;
    function fmt(n) { return Number(n || 0).toLocaleString('en-IN'); }
    function show(r) {
        var total = r.total_rows || 0, done = r.processed || 0, pct = total ? Math.min(100, Math.floor(done / total * 100)) : 0;
        $('#nlProgBar').css('width', pct + '%');
        $('#nlProgPct').text(pct + '%');
        $('#nlProgText').text(fmt(done) + ' of ' + fmt(total) + ' rows checked');
        var vals = { total_rows: total, list_added: r.list_added, already_in_list: r.already_in_list, invalid: r.invalid, blocked: r.blocked,
                     added: r.added, updated: r.updated, duplicates: r.duplicates,
                     repeat: Math.max(0, (r.duplicates || 0) - (isList ? (r.already_in_list || 0) : 0)) };
        $('#nlStats .v').each(function () { var k = this.dataset.k; if (k in vals) { this.textContent = fmt(vals[k]); } });
    }
    function step() {
        $.ajax({ url: url, type: 'POST', dataType: 'json', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .done(function (r) {
                if (!r.ok) { $('#nlProgText').html('<span style="color:#d63c45;font-weight:700;"></span>').find('span').text(r.error + ' — retrying in 5 s…'); setTimeout(step, 5000); return; }
                errors = 0;
                show(r);
                if (r.done) {
                    var mail = r.report_sent_to && r.report_sent_to.length ? ' Report emailed to ' + r.report_sent_to.join(', ') + '.' : '';
                    $('#nlProgText').text('Done.' + mail + ' Loading the report…');
                    setTimeout(function () { window.location.reload(); }, mail ? 1500 : 0);
                    return;
                }
                setTimeout(step, r.busy ? 1500 : 50);
            })
            .fail(function () {
                errors++;
                $('#nlProgText').text('Connection problem — retrying (' + errors + ')…');
                setTimeout(step, Math.min(15000, 2000 * errors));
            });
    }
    step();
})();
</script>
JS;
}
echo view('send_news_latter/partials/bottom', ['extraJs' => $extraJs]);
?>
