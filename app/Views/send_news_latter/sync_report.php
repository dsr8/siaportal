<?php
use App\Models\send_news_latter\Nl_sync_model;

echo view('send_news_latter/partials/top', ['title' => 'Sync Report', 'active' => 'syncreport']);
$base = base_url('newsletter/sync/report');
$q = static function (array $over = []) use ($f, $view) {
    $p = array_merge(['view' => $view === 'runs' ? 'runs' : null, 'from' => $f['from'], 'to' => $f['to'], 'source' => $f['source'],
        'result' => $f['result'], 'crm' => $f['crm'], 'q' => $f['q'], 'run' => $f['run'] ?: null, 'all' => $f['all'] ? 1 : null], $over);
    return http_build_query(array_filter($p, static function ($v) { return $v !== null && $v !== '' && $v !== 0; }));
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
$num = static function ($n, string $color = '') {
    return (int) $n > 0 ? '<span style="font-weight:800;' . $color . '">' . number_format((int) $n) . '</span>' : '<span class="nl-muted">0</span>';
};
$lastAuto = $summary['last_auto'];
$healthy = $lastAuto && time() - strtotime($lastAuto) <= 180; // cron runs every minute
$runStatus = [
    'ok'      => ['New emails found', 'nl-st-subscribed'],
    'empty'   => ['Nothing new', 'nl-st-not_subscribed'],
    'busy'    => ['Skipped (busy)', 'nl-st-pending'],
    'error'   => ['Failed', 'nl-st-hard_bounced'],
    'running' => ['Running / stopped', 'nl-st-pending'],
];
?>
<style>
    .sr-views { display: flex; gap: 6px; margin: 0 0 14px; flex-wrap: wrap; }
    .sr-views a { padding: 7px 14px; border-radius: 9px; font-size: 13px; font-weight: 700; color: #6b7280; background: #fff; border: 1px solid #e6e8eb; }
    .sr-views a.on { background: #1f2430; border-color: #1f2430; color: #fff; }
    .sr-del { display: inline-block; font-size: 11px; font-weight: 800; color: #d63c45; background: #fde6e7; border-radius: 6px; padding: 2px 7px; white-space: nowrap; }
    .sr-ok { color: #4d8a1f; font-size: 12px; font-weight: 700; white-space: nowrap; }
    .sr-small { font-size: 12px; color: #9aa0aa; }
    .sr-health { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; }
    .sr-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
    .nl-filters .f input[type=date] { border: none; background: transparent; padding: 0; height: 20px; font-size: 13px; font-weight: 700; color: #1f2430; width: 100%; }
</style>

<div class="nl-head">
    <div>
        <h1>Sync report</h1>
        <p>Every email the automatic CRM sync picked up. It checks every minute and takes only new CRM records — an email stays in the newsletter even if its CRM record is deleted later.</p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo base_url('newsletter/sync'); ?>"><i class="fas fa-cog"></i> Sync settings</a>
        <?php if ($view === 'emails'): ?>
            <a class="nl-btn nl-btn-primary" href="<?php echo base_url('newsletter/sync/report/export') . ($q() !== '' ? '?' . $q() : ''); ?>"><i class="fas fa-download"></i> Export (CSV)</a>
        <?php endif; ?>
    </div>
</div>

<div class="nl-stats">
    <div class="nl-stat <?php echo $healthy ? 'nl-bd-subscribed' : 'nl-bd-hard_bounced'; ?>">
        <div class="ic"><?php echo nl_icon('clock'); ?></div>
        <div>
            <div class="v" style="font-size:19px;"><?php echo esc($ago($lastAuto)); ?></div>
            <div class="l">Last automatic check</div>
            <div class="sr-health" style="color:<?php echo $healthy ? '#4d8a1f' : '#d63c45'; ?>;"><span class="sr-dot" style="background:currentColor;"></span><?php echo $healthy ? 'Running every minute' : ($lastAuto ? 'Not running — check the cron' : 'Cron not set up yet'); ?></div>
        </div>
    </div>
    <a class="nl-stat nl-bd-total" href="<?php echo esc($url(['from' => date('Y-m-d'), 'to' => date('Y-m-d'), 'view' => null, 'run' => null])); ?>">
        <div class="ic"><?php echo nl_icon('users'); ?></div>
        <div><div class="v"><?php echo number_format($summary['today']['added']); ?></div>
            <div class="l">New contacts today</div><div class="sr-small"><?php echo number_format($summary['today']['found']); ?> CRM emails read</div></div>
    </a>
    <a class="nl-stat nl-bd-subscribed" href="<?php echo esc($url(['from' => date('Y-m-d', strtotime('-6 days')), 'to' => date('Y-m-d'), 'view' => null, 'run' => null])); ?>">
        <div class="ic"><?php echo nl_icon('plus'); ?></div>
        <div><div class="v"><?php echo number_format($summary['week']['added']); ?></div>
            <div class="l">New contacts, last 7 days</div><div class="sr-small"><?php echo number_format($summary['week']['found']); ?> CRM emails read</div></div>
    </a>
    <a class="nl-stat nl-bd-hard_bounced" href="<?php echo esc($url(['crm' => 'deleted', 'view' => null, 'run' => null])); ?>">
        <div class="ic"><?php echo nl_icon('x'); ?></div>
        <div><div class="v"><?php echo number_format($summary['deleted']); ?></div>
            <div class="l">Deleted in CRM later</div><div class="sr-small">synced before they were deleted</div></div>
    </a>
    <a class="nl-stat <?php echo $summary['errors'] ? 'nl-bd-hard_bounced' : 'nl-bd-not_subscribed'; ?>" href="<?php echo esc($base . '?view=runs&all=1&from=' . date('Y-m-d')); ?>">
        <div class="ic"><?php echo nl_icon('alert'); ?></div>
        <div><div class="v"><?php echo number_format($summary['errors']); ?></div>
            <div class="l">Failed runs today</div></div>
    </a>
</div>

<div class="nl-card">
    <h3>CRM lists</h3>
    <div class="nl-table-wrap">
        <table class="nl-table">
            <thead><tr><th>CRM list</th><th>Sync</th><th>Last checked</th><th>Emails synced</th><th>New contacts</th><th>Last email</th><th>Problem</th></tr></thead>
            <tbody>
            <?php foreach ($sources as $key => $s): $st = $s['state']; ?>
                <tr>
                    <td><a href="<?php echo esc($url(['source' => $key, 'view' => null, 'run' => null])); ?>"><?php echo esc($s['label']); ?></a></td>
                    <td><?php if (!$st): ?><span class="nl-badge nl-st-pending">Not started</span><div class="sr-small">starts "from now" on the next automatic check</div>
                        <?php else: ?><span class="nl-badge nl-st-subscribed">On</span>
                        <div class="sr-small"><?php echo $st['started_mode'] === 'from_now' ? 'New records only' : 'Old records loaded too'; ?> · since <?php echo esc($fmt($st['started_at'])); ?></div><?php endif; ?></td>
                    <td class="nl-muted" style="white-space:nowrap;"><?php echo $st ? esc($ago($st['last_run_at'])) : '–'; ?></td>
                    <td><?php echo $num($s['emails']); ?></td>
                    <td><?php echo $num($s['new'], 'color:#4d8a1f;'); ?></td>
                    <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($s['last_email'])); ?></td>
                    <td><?php echo $st && !empty($st['last_error']) ? '<span class="sr-del">' . esc($st['last_error']) . '</span>' : '<span class="nl-muted">–</span>'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="sr-views">
    <a href="<?php echo esc($url(['view' => null, 'all' => null])); ?>" class="<?php echo $view === 'emails' ? 'on' : ''; ?>"><i class="fas fa-envelope"></i> Emails synced</a>
    <a href="<?php echo esc($url(['view' => 'runs', 'result' => null, 'crm' => null, 'q' => null])); ?>" class="<?php echo $view === 'runs' ? 'on' : ''; ?>"><i class="fas fa-sync-alt"></i> Sync runs</a>
</div>

<form class="nl-filters" method="get" action="<?php echo $base; ?>">
    <?php if ($view === 'runs'): ?><input type="hidden" name="view" value="runs"><?php endif; ?>
    <?php if ($f['run']): ?><input type="hidden" name="run" value="<?php echo (int) $f['run']; ?>"><?php endif; ?>
    <?php if ($view === 'emails'): ?>
        <div class="f" style="flex:2;"><label>Search</label><input type="text" name="q" value="<?php echo esc($f['q']); ?>" placeholder="Email or name"></div>
    <?php endif; ?>
    <div class="f"><label>From</label><input type="date" name="from" value="<?php echo esc($f['from']); ?>"></div>
    <div class="f"><label>To</label><input type="date" name="to" value="<?php echo esc($f['to']); ?>"></div>
    <div class="f"><label>CRM list</label>
        <select name="source"><option value="">All CRM lists</option>
            <?php foreach (Nl_sync_model::SOURCES as $k => $s): ?><option value="<?php echo esc($k); ?>" <?php echo $f['source'] === $k ? 'selected' : ''; ?>><?php echo esc($s[0]); ?></option><?php endforeach; ?>
        </select></div>
    <?php if ($view === 'emails'): ?>
        <div class="f"><label>Result</label>
            <select name="result"><option value="">All results</option>
                <?php foreach (Nl_sync_model::ROW_RESULTS as $k => $r): ?><option value="<?php echo esc($k); ?>" <?php echo $f['result'] === $k ? 'selected' : ''; ?>><?php echo esc($r[0]); ?></option><?php endforeach; ?>
            </select></div>
        <div class="f"><label>CRM record now</label>
            <select name="crm"><option value="">All</option>
                <option value="exists" <?php echo $f['crm'] === 'exists' ? 'selected' : ''; ?>>Still in CRM</option>
                <option value="deleted" <?php echo $f['crm'] === 'deleted' ? 'selected' : ''; ?>>Deleted in CRM</option>
            </select></div>
    <?php else: ?>
        <div class="f"><label>Show</label>
            <select name="all"><option value="">Runs that found emails</option>
                <option value="1" <?php echo $f['all'] ? 'selected' : ''; ?>>Every check (also "nothing new")</option>
            </select></div>
    <?php endif; ?>
    <button class="nl-btn nl-btn-primary" type="submit"><i class="fas fa-filter"></i> Filter</button>
    <a class="nl-btn" href="<?php echo $base . ($view === 'runs' ? '?view=runs' : ''); ?>"><i class="fas fa-undo"></i> Reset</a>
</form>

<?php if ($f['run']): ?>
    <div class="nl-flash" style="background:#e6f0fd;color:#2563c9;">Showing run #<?php echo (int) $f['run']; ?> only. <a href="<?php echo esc($url(['run' => null])); ?>" style="color:#2563c9;text-decoration:underline;">Show all</a></div>
<?php endif; ?>

<div class="nl-table-wrap">
    <?php if ($view === 'emails'): ?>
    <table class="nl-table">
        <thead><tr><th>Synced at</th><th>Email</th><th>Name</th><th>CRM list</th><th>CRM record</th><th>Result</th><th>Put in list</th><th>Run</th></tr></thead>
        <tbody>
        <?php if (empty($items)): ?>
            <tr><td colspan="8" class="nl-empty">No synced emails<?php echo $q() !== '' ? ' match these filters' : ' yet — new CRM records will show here within a minute'; ?>.</td></tr>
        <?php endif; ?>
        <?php foreach ($items as $r): $res = Nl_sync_model::ROW_RESULTS[$r['result']] ?? [$r['result'], 'nl-st-not_subscribed']; ?>
            <tr>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($r['insert_on'])); ?></td>
                <td><?php if ($r['contact_id']): ?><a href="<?php echo base_url('newsletter/contacts/view/' . (int) $r['contact_id']); ?>"><?php echo esc($r['email']); ?></a>
                    <?php else: ?><?php echo esc($r['email']); ?><?php endif; ?></td>
                <td><?php echo $r['name'] !== null && $r['name'] !== '' ? esc($r['name']) : '<span class="nl-muted">–</span>'; ?></td>
                <td style="white-space:nowrap;"><?php echo esc(Nl_sync_model::SOURCES[$r['source_key']][0] ?? $r['source_key']); ?></td>
                <td style="white-space:nowrap;"><span class="sr-small">#<?php echo (int) $r['crm_id']; ?></span>
                    <?php echo (int) $r['crm_deleted'] ? '<span class="sr-del">Deleted in CRM</span>' : '<span class="sr-ok">&#10003; In CRM</span>'; ?></td>
                <td><span class="nl-badge <?php echo esc($res[1]); ?>"><?php echo esc($res[0]); ?></span></td>
                <td><?php echo $r['list_added'] ? '<span class="sr-ok">&#10003; Yes</span>' : '<span class="nl-muted">–</span>'; ?></td>
                <td style="white-space:nowrap;"><a href="<?php echo esc($base . '?view=runs&run=' . (int) $r['run_id']); ?>">#<?php echo (int) $r['run_id']; ?></a>
                    <div class="sr-small"><?php echo $r['trigger_by'] === 'cron' ? 'Automatic' : 'Run sync now'; ?></div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <table class="nl-table">
        <thead><tr><th>Run</th><th>Started</th><th>How</th><th>Result</th><th>CRM emails</th><th>New</th><th>Already</th><th>Repeated</th><th>Invalid</th><th>Blocked</th><th>Put in list</th><th>Website forms</th><th>Time</th><th></th></tr></thead>
        <tbody>
        <?php if (empty($items)): ?>
            <tr><td colspan="14" class="nl-empty">No sync runs<?php echo $f['all'] ? '' : ' that found emails'; ?> for these filters.</td></tr>
        <?php endif; ?>
        <?php foreach ($items as $n): $rs = $runStatus[$n['status']] ?? [$n['status'], 'nl-st-not_subscribed']; ?>
            <tr>
                <td class="nl-muted">#<?php echo (int) $n['id']; ?></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc(date('d M Y H:i:s', strtotime((string) $n['started_at']))); ?></td>
                <td style="white-space:nowrap;"><?php echo $n['trigger_by'] === 'cron' ? 'Automatic' : 'Run sync now' . (trim((string) $n['user_name']) !== '' ? '<div class="sr-small">' . esc($n['user_name']) . '</div>' : ''); ?></td>
                <td><span class="nl-badge <?php echo esc($rs[1]); ?>"><?php echo esc($rs[0]); ?></span>
                    <?php if (!empty($n['error'])): ?><div class="sr-small" style="color:#d63c45;max-width:260px;"><?php echo esc($n['error']); ?></div><?php endif; ?></td>
                <td><?php echo $num($n['found']); ?></td>
                <td><?php echo $num($n['added'], 'color:#4d8a1f;'); ?></td>
                <td><?php echo $num($n['existing']); ?></td>
                <td><?php echo $num($n['repeated'], 'color:#b9560f;'); ?></td>
                <td><?php echo $num($n['invalid'], 'color:#d63c45;'); ?></td>
                <td><?php echo $num($n['blocked'], 'color:#7d3c98;'); ?></td>
                <td><?php echo $num($n['list_added'], 'color:#2563c9;'); ?></td>
                <td><?php echo $num($n['web_processed']); ?></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo number_format(((int) $n['duration_ms']) / 1000, 1); ?>s</td>
                <td style="text-align:right;"><?php if ((int) $n['found'] > 0): ?><a class="nl-btn nl-btn-sm nl-btn-outline" href="<?php echo esc($base . '?run=' . (int) $n['id']); ?>"><i class="fas fa-envelope"></i> Emails</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <div class="nl-pg">
        <span><?php echo number_format($total); ?> <?php echo $view === 'runs' ? 'run' . ($total === 1 ? '' : 's') : 'email' . ($total === 1 ? '' : 's'); ?><?php echo $pages > 1 ? ' · page ' . $page . ' of ' . $pages : ''; ?></span>
        <?php if ($pages > 1): ?>
        <div class="pg">
            <?php if ($page > 1): ?><a class="nav" href="<?php echo esc($url(['page' => $page - 1])); ?>">&lsaquo; Prev</a><?php endif; ?>
            <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
                <a href="<?php echo esc($url(['page' => $p > 1 ? $p : null])); ?>" class="<?php echo $p === $page ? 'on' : ''; ?>"><?php echo $p; ?></a>
            <?php endfor; ?>
            <?php if ($page < $pages): ?><a class="nav" href="<?php echo esc($url(['page' => $page + 1])); ?>">Next &rsaquo;</a><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php echo view('send_news_latter/partials/bottom'); ?>
