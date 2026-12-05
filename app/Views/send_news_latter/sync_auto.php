<?php
use App\Models\send_news_latter\Nl_sync_model;
use App\Models\send_news_latter\Nl_sync_report_model;

echo view('send_news_latter/partials/top', ['title' => 'Automatic Sync', 'active' => 'syncauto']);
$base = base_url('newsletter/sync/auto');
$q = static function (array $over = []) use ($f) {
    $p = array_merge(['q' => $f['q'], 'from' => $f['from'], 'to' => $f['to'], 'source' => $f['source'], 'result' => $f['result']], $over);
    return http_build_query(array_filter($p, static function ($v) { return $v !== null && $v !== ''; }));
};
$url = static function (array $over = []) use ($base, $q) {
    $s = $q($over);
    return $base . ($s !== '' ? '?' . $s : '');
};
$ago = static function (?string $dt): string {
    if (!$dt) {
        return 'never';
    }
    $s = max(0, time() - strtotime($dt));
    if ($s < 60) return 'just now';
    if ($s < 3600) return floor($s / 60) . ' min ago';
    if ($s < 86400) return floor($s / 3600) . ' h ago';
    return floor($s / 86400) . ' day' . (floor($s / 86400) == 1 ? '' : 's') . ' ago';
};
$fmt = static function (?string $dt): string {
    return $dt ? date('d M Y H:i', strtotime($dt)) : '–';
};
$healthy = $lastAuto && time() - strtotime($lastAuto) <= 180; // cron runs every minute
$failedView = $f['result'] === 'failed';
$filtered = $f['q'] !== '' || $f['from'] !== '' || $f['to'] !== '' || $f['source'] !== '';
// card colour per result
$cardClass = [
    'new' => 'nl-bd-subscribed', 'existing' => 'nl-bd-not_subscribed', 'repeated' => 'nl-bd-pending',
    'unsubscribed' => 'nl-bd-unsubscribed', 'blocked' => 'nl-bd-complained', 'invalid' => 'nl-bd-hard_bounced', 'failed' => 'nl-bd-hard_bounced',
];
$cardIcon = ['new' => 'plus', 'existing' => 'user', 'repeated' => 'copy', 'unsubscribed' => 'minus', 'blocked' => 'x', 'invalid' => 'alert', 'failed' => 'alert'];
?>
<style>
    .sa-jump { display: flex; gap: 6px; margin: 0 0 16px; flex-wrap: wrap; }
    .sa-jump a { padding: 7px 14px; border-radius: 9px; font-size: 13px; font-weight: 700; color: #6b7280; background: #fff; border: 1px solid #e6e8eb; }
    .sa-jump a:hover { color: #1f2430; text-decoration: none; }
    .sa-h2 { font-size: 17px; font-weight: 800; color: #1f2430; margin: 8px 0 12px; display: flex; align-items: center; gap: 8px; scroll-margin-top: 80px; }
    .sa-h2 .n { width: 26px; height: 26px; border-radius: 50%; background: #F15B62; color: #fff; font-size: 13px; display: inline-flex; align-items: center; justify-content: center; }
    .sa-note { font-size: 12.5px; color: #6b7280; background: #f8f9fb; border-radius: 10px; padding: 10px 14px; margin: 0 0 16px; line-height: 1.6; }
    .sa-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 20px; }
    .sa-stats .nl-stat { padding: 14px 16px; gap: 10px; }
    .sa-stats .nl-stat .v { font-size: 21px; }
    .sa-stats .nl-stat.on { box-shadow: 0 0 0 2px #1f2430; }
    .sa-small { font-size: 12px; color: #9aa0aa; }
    .sa-ok { color: #4d8a1f; font-size: 12.5px; font-weight: 700; }
    .sa-err { display: inline-block; font-size: 12px; font-weight: 700; color: #d63c45; background: #fde6e7; border-radius: 6px; padding: 3px 8px; }
    .sa-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; background: currentColor; }
    .nl-filters .f input[type=date] { border: none; background: transparent; padding: 0; height: 20px; font-size: 13px; font-weight: 700; color: #1f2430; width: 100%; }
    /* Mobile: every table row becomes a small card, each cell shows its column name */
    @media (max-width: 640px) {
        .sa-table thead { display: none; }
        .sa-table, .sa-table tbody, .sa-table tr, .sa-table td { display: block; width: 100%; }
        .sa-table tr { border-bottom: 1px solid #eef0f2; padding: 8px 4px; }
        .sa-table td { border: none !important; padding: 4px 8px !important; display: flex; justify-content: space-between; gap: 12px; text-align: right; overflow-wrap: anywhere; }
        .sa-table td::before { content: attr(data-label); font-size: 11px; font-weight: 700; color: #9aa0aa; text-transform: uppercase; text-align: left; flex-shrink: 0; }
        .sa-table td.sa-main { font-size: 14px; text-align: left; }
        .sa-table td.sa-main::before { display: none; }
        .sa-table td.nl-empty { text-align: center; justify-content: center; }
        .sa-table td.nl-empty::before { display: none; }
        .sa-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    }
</style>

<div class="nl-head">
    <div>
        <h1>Automatic sync</h1>
        <p>New contacts from the 8 back-office lists come in automatically every minute. Duplicates and unsubscribed / blocked emails are handled in the background.</p>
    </div>
</div>

<div class="sa-jump">
    <a href="#auto"><i class="fas fa-sync-alt"></i> 1. Automatic Sync</a>
    <a href="#export"><i class="fas fa-file-excel"></i> 2. Export Excel</a>
</div>

<?php // ───────────────────────── 1. Automatic Sync ───────────────────────── ?>
<h2 class="sa-h2" id="auto"><span class="n">1</span> Automatic Sync</h2>

<p class="sa-note">
    Only <b>new records from each list's start date</b> are synced — no full sync and no reload of old records (that data is already cleaned).
    <?php if (!empty($agreedStart)): ?>Agreed start date: <b><?php echo esc(date('d M Y', strtotime($agreedStart))); ?></b>.
    <?php elseif (!empty($agreedStartRaw)): ?><span class="sa-err">Start date "<?php echo esc($agreedStartRaw); ?>" in .env (nl.sync_start_date) is not a valid date (YYYY-MM-DD) — not used.</span><?php endif; ?>
    New people are added as <b>Not subscribed</b>. An email already in the newsletter is never added twice, and an unsubscribed,
    hard-bounced or spam-complaint email always stays blocked.
</p>

<div class="sa-stats">
    <div class="nl-stat <?php echo $healthy ? 'nl-bd-subscribed' : 'nl-bd-hard_bounced'; ?>">
        <div class="ic"><?php echo nl_icon('clock'); ?></div>
        <div>
            <div class="v" style="font-size:17px;"><?php echo esc($ago($lastAuto)); ?></div>
            <div class="l">Last automatic check</div>
            <div class="sa-small" style="color:<?php echo $healthy ? '#4d8a1f' : '#d63c45'; ?>;font-weight:700;"><span class="sa-dot"></span>
                <?php echo $healthy ? 'Running' : ($lastAuto ? 'Not running — check cron' : 'Not set up yet'); ?></div>
        </div>
    </div>
    <?php foreach (Nl_sync_report_model::AUTO_RESULTS as $k => $r): ?>
        <a class="nl-stat <?php echo $cardClass[$k] . ($f['result'] === $k ? ' on' : ''); ?>" href="<?php echo esc($url(['result' => $f['result'] === $k ? null : $k, 'page' => null]) . '#emails'); ?>">
            <div class="ic"><?php echo nl_icon($cardIcon[$k]); ?></div>
            <div><div class="v"><?php echo number_format($counts[$k]); ?></div><div class="l"><?php echo esc($r[0]); ?></div></div>
        </a>
    <?php endforeach; ?>
</div>
<?php if ($filtered): ?>
    <p class="sa-small" style="margin:-10px 0 16px;">Card numbers follow the filters below (<a href="<?php echo esc($base); ?>">show all time</a>).</p>
<?php endif; ?>

<div class="nl-card">
    <h3>Back-office sources</h3>
    <div class="nl-table-wrap">
        <table class="nl-table sa-table">
            <thead><tr><th>Source</th><th>Destination list</th><th>Syncing new records since</th><th>Last sync</th><th>Emails added</th><th>Result</th></tr></thead>
            <tbody>
            <?php foreach ($sources as $key => $s): $st = $s['state']; $list = $lists[$key] ?? null; ?>
                <tr>
                    <td class="sa-main" data-label="Source"><a href="<?php echo esc($url(['source' => $key, 'result' => null, 'page' => null]) . '#emails'); ?>"><?php echo esc($s['label']); ?></a></td>
                    <td data-label="Destination list"><?php if ($list): ?>
                        <a href="<?php echo base_url('newsletter/contacts?group_id=' . (int) $list['group_id']); ?>"><?php echo esc($list['group_name']); ?></a><?php echo $list['is_default'] ? ' <span class="sa-small">(default)</span>' : ''; ?>
                        <?php else: ?><span class="nl-muted">No list</span><?php endif; ?></td>
                    <td data-label="Since" style="white-space:nowrap;"><?php if ($st): ?><?php echo esc($fmt($st['started_at'])); ?>
                        <?php if ($st['started_mode'] === 'load_existing'): ?><div class="sa-small" style="color:#b9560f;">old records were also loaded earlier</div><?php endif; ?>
                        <?php else: ?><span class="nl-muted">Starts on the next check</span><?php endif; ?></td>
                    <td data-label="Last sync" style="white-space:nowrap;"><?php echo $st ? esc($ago($st['last_run_at'])) : '–'; ?>
                        <?php if ($st && $st['last_run_at']): ?><div class="sa-small"><?php echo esc($fmt($st['last_run_at'])); ?></div><?php endif; ?></td>
                    <td data-label="Emails added"><b style="color:#4d8a1f;"><?php echo number_format($s['new']); ?></b>
                        <div class="sa-small">of <?php echo number_format($s['emails']); ?> read</div></td>
                    <td data-label="Result"><?php if (!$st): ?><span class="nl-badge nl-st-pending">Waiting</span>
                        <?php elseif (!empty($st['last_error'])): ?><span class="sa-err" title="<?php echo esc($st['last_error']); ?>">Failed: <?php echo esc(mb_strimwidth($st['last_error'], 0, 80, '…')); ?></span>
                        <?php else: ?><span class="sa-ok">&#10003; OK</span><div class="sa-small">last run: <?php echo number_format((int) $st['last_added']); ?> new</div><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<h3 id="emails" style="font-size:15px;font-weight:800;margin:4px 0 10px;scroll-margin-top:80px;">Synced emails</h3>
<?php // Phone: From / To / Source / Result sit behind the "Filters" button (CSS top.php, toggle bottom.php); search stays visible.
$saActiveF = count(array_filter([$f['from'], $f['to'], $f['source'], $f['result']], static function ($v) { return $v !== ''; })); ?>
<form class="nl-filters nl-filters-collapse" method="get" action="<?php echo $base; ?>#emails">
    <div class="f" style="flex:2;"><label>Search</label><input type="text" name="q" value="<?php echo esc($f['q']); ?>" placeholder="<?php echo $failedView ? 'Text in the failure reason' : 'Email or name'; ?>"></div>
    <button type="button" class="nl-btn nl-filters-toggle" aria-expanded="false"><i class="fas fa-sliders-h"></i> Filters<?php if ($saActiveF): ?> <span class="nl-fcount"><?php echo $saActiveF; ?></span><?php endif; ?></button>
    <div class="f nl-fx"><label>From</label><input type="date" name="from" value="<?php echo esc($f['from']); ?>" max="<?php echo date('Y-m-d'); ?>"></div>
    <div class="f nl-fx"><label>To</label><input type="date" name="to" value="<?php echo esc($f['to']); ?>" max="<?php echo date('Y-m-d'); ?>"></div>
    <div class="f nl-fx"><label>Source</label>
        <select name="source"><option value="">All sources</option>
            <?php foreach (Nl_sync_model::SOURCES as $k => $s): ?><option value="<?php echo esc($k); ?>" <?php echo $f['source'] === $k ? 'selected' : ''; ?>><?php echo esc($s[0]); ?></option><?php endforeach; ?>
        </select></div>
    <div class="f nl-fx"><label>Result</label>
        <select name="result"><option value="">All results</option>
            <?php foreach (Nl_sync_report_model::AUTO_RESULTS as $k => $r): ?><option value="<?php echo esc($k); ?>" <?php echo $f['result'] === $k ? 'selected' : ''; ?>><?php echo esc($r[0]); ?></option><?php endforeach; ?>
        </select></div>
    <button class="nl-btn nl-btn-primary nl-fx" type="submit"><i class="fas fa-filter"></i> Filter</button>
    <a class="nl-btn nl-fx" href="<?php echo $base; ?>#emails"><i class="fas fa-undo"></i> Reset</a>
</form>

<div class="nl-table-wrap" style="margin-bottom:28px;">
    <?php if ($failedView): ?>
    <table class="nl-table sa-table">
        <thead><tr><th>Time</th><th>Source</th><th>Result</th><th>Reason</th><th>How</th></tr></thead>
        <tbody>
        <?php if (empty($items)): ?><tr><td colspan="5" class="nl-empty">No failed syncs<?php echo $filtered ? ' for these filters' : ''; ?>.</td></tr><?php endif; ?>
        <?php foreach ($items as $r): ?>
            <tr>
                <td class="sa-main" data-label="Time" style="white-space:nowrap;"><?php echo esc($fmt($r['at'])); ?></td>
                <td data-label="Source"><?php echo esc(Nl_sync_model::SOURCES[$r['source_key']][0] ?? $r['source_key']); ?></td>
                <td data-label="Result"><span class="nl-badge nl-st-hard_bounced">Sync failed</span></td>
                <td data-label="Reason" style="color:#d63c45;"><?php echo esc($r['error']); ?></td>
                <td data-label="How" class="nl-muted"><?php echo $r['trigger_by'] === 'cron' ? 'Automatic' : 'Run sync now'; ?> · #<?php echo (int) $r['run_id']; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <table class="nl-table sa-table">
        <thead><tr><th>Synced at</th><th>Email</th><th>Name</th><th>Source</th><th>Result</th><th>Added to list</th></tr></thead>
        <tbody>
        <?php if (empty($items)): ?>
            <tr><td colspan="6" class="nl-empty">No synced emails<?php echo $filtered || $f['result'] !== '' ? ' match these filters' : ' yet — new back-office records show here within a minute'; ?>.</td></tr>
        <?php endif; ?>
        <?php foreach ($items as $r): $res = Nl_sync_report_model::AUTO_RESULTS[$r['auto_result']] ?? [$r['auto_result'], 'nl-st-not_subscribed']; ?>
            <tr>
                <td data-label="Synced at" style="white-space:nowrap;" class="nl-muted"><?php echo esc($fmt($r['insert_on'])); ?></td>
                <td class="sa-main" data-label="Email"><?php if ($r['contact_id']): ?><a href="<?php echo base_url('newsletter/contacts/view/' . (int) $r['contact_id']); ?>"><?php echo esc($r['email']); ?></a>
                    <?php else: ?><?php echo esc($r['email']); ?><?php endif; ?></td>
                <td data-label="Name"><?php echo $r['name'] !== null && $r['name'] !== '' ? esc($r['name']) : '<span class="nl-muted">–</span>'; ?></td>
                <td data-label="Source"><?php echo esc(Nl_sync_model::SOURCES[$r['source_key']][0] ?? $r['source_key']); ?></td>
                <td data-label="Result"><span class="nl-badge <?php echo esc($res[1]); ?>"><?php echo esc($res[0]); ?></span></td>
                <td data-label="Added to list"><?php echo $r['list_added'] ? '<span class="sa-ok">&#10003; Yes</span>' : '<span class="nl-muted">–</span>'; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <div class="nl-pg">
        <span><?php echo number_format($total); ?> <?php echo $failedView ? 'failed sync' . ($total === 1 ? '' : 's') : 'email' . ($total === 1 ? '' : 's'); ?><?php echo $pages > 1 ? ' · page ' . $page . ' of ' . $pages : ''; ?></span>
        <?php if ($pages > 1): ?>
        <div class="pg">
            <?php if ($page > 1): ?><a class="nav" href="<?php echo esc($url(['page' => $page - 1]) . '#emails'); ?>">&lsaquo; Prev</a><?php endif; ?>
            <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
                <a href="<?php echo esc($url(['page' => $p > 1 ? $p : null]) . '#emails'); ?>" class="<?php echo $p === $page ? 'on' : ''; ?>"><?php echo $p; ?></a>
            <?php endfor; ?>
            <?php if ($page < $pages): ?><a class="nav" href="<?php echo esc($url(['page' => $page + 1]) . '#emails'); ?>">Next &rsaquo;</a><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php // ───────────────────────── 2. Export Excel ───────────────────────── ?>
<h2 class="sa-h2" id="export"><span class="n">2</span> Export Excel</h2>
<div class="nl-card">
    <p class="sa-small" style="margin:0 0 12px;">Download the synced contact records (email, name, source, back-office record id, sync result, contact status now) for cross-checking.</p>
    <form class="nl-filters" method="get" action="<?php echo base_url('newsletter/sync/auto/export'); ?>" id="saExport" style="margin:0;">
        <div class="f" style="flex:2;"><label>Source</label>
            <select name="source"><option value="">All sources</option>
                <?php foreach (Nl_sync_model::SOURCES as $k => $s): ?><option value="<?php echo esc($k); ?>"><?php echo esc($s[0]); ?></option><?php endforeach; ?>
            </select></div>
        <div class="f"><label>From</label><input type="date" name="from" value="<?php echo date('Y-m-d', strtotime('-30 days')); ?>" max="<?php echo date('Y-m-d'); ?>"></div>
        <div class="f"><label>To</label><input type="date" name="to" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>"></div>
        <button class="nl-btn nl-btn-primary" type="submit"><i class="fas fa-file-excel"></i> Download Excel</button>
    </form>
</div>
<?php
$extraJs = <<<'JS'
<script>
    $('#saExport').on('submit', function (e) {
        var from = this.from.value, to = this.to.value;
        if (from && to && from > to) {
            e.preventDefault();
            Swal.fire({ type: 'warning', title: 'Check the dates', text: '"From" must be on or before "To".' });
        }
    });
</script>
JS;
echo view('send_news_latter/partials/bottom', ['extraJs' => $extraJs]);
?>
