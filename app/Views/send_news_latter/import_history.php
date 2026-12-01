<?php
echo view('send_news_latter/partials/top', ['title' => 'Upload Reports', 'active' => 'history']);
$base = base_url('newsletter/imports/history');
$url = static fn ($p = 1) => $base . '?' . http_build_query(array_filter(['list' => $groupId ?: null, 'page' => $p > 1 ? $p : null]));
$runLabel = ['staging' => 'Uploading', 'staged' => 'Waiting', 'processing' => 'In progress', 'abandoned' => 'Stopped'];
$listName = '';
foreach ($groups as $g) {
    if ((int) $g['id'] === $groupId) {
        $listName = $g['name'];
    }
}
?>
<div class="nl-head">
    <div>
        <h1>Upload reports<?php echo $listName !== '' ? ' — ' . esc($listName) : ''; ?></h1>
        <p>Every upload is saved here. Open any one to see what was added and which emails were not added, and why.</p>
    </div>
    <div class="nl-actions">
        <?php if ($groupId > 0): ?>
            <a class="nl-btn" href="<?php echo base_url('newsletter/groups/duplicates/' . $groupId); ?>"><i class="fas fa-copy"></i> Duplicate tries of this list</a>
        <?php endif; ?>
        <a class="nl-btn nl-btn-primary" href="<?php echo base_url('newsletter/imports' . ($groupId > 0 ? '?group_id=' . $groupId : '')); ?>"><i class="fas fa-plus"></i> Upload emails</a>
    </div>
</div>

<form class="nl-filters" method="get" action="<?php echo $base; ?>">
    <div class="f">
        <label>List</label>
        <select name="list" onchange="this.form.submit()">
            <option value="0">All uploads</option>
            <?php foreach ($groups as $g): ?>
                <option value="<?php echo (int) $g['id']; ?>" <?php echo (int) $g['id'] === $groupId ? 'selected' : ''; ?>><?php echo esc($g['name']); ?></option>
            <?php endforeach; ?>
            <option value="-1" <?php echo $groupId === -1 ? 'selected' : ''; ?>>No list (CRM sync / suppression)</option>
        </select>
    </div>
    <noscript><button class="nl-btn nl-btn-primary" type="submit">Show</button></noscript>
</form>

<div class="nl-table-wrap">
    <table class="nl-table">
        <thead><tr><th>#</th><th>Date</th><th>What was uploaded</th><th>List</th><th>Total</th><th>Added</th><th>Already in list</th><th>Repeated</th><th>Invalid</th><th>Blocked</th><th>By</th><th></th></tr></thead>
        <tbody>
        <?php if (empty($imports)): ?>
            <tr><td colspan="12" class="nl-empty">No uploads yet<?php echo $listName !== '' ? ' for this list' : ''; ?>.</td></tr>
        <?php endif; ?>
        <?php foreach ($imports as $im):
            $rs = $im['run_status'] ?? 'done';
            $isList = !empty($im['group_id']);
            $inList = $isList ? (int) $im['already_in_list'] : 0;
            $repeat = max(0, (int) $im['duplicates'] - $inList);
            $report = base_url('newsletter/imports/result/' . $im['id']);
            $num = static fn ($n, $color = '') => (int) $n > 0 ? '<span style="font-weight:800;' . $color . '">' . number_format((int) $n) . '</span>' : '<span class="nl-muted">0</span>';
        ?>
            <tr>
                <td class="nl-muted"><?php echo (int) $im['id']; ?></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc(date('d M Y H:i', strtotime((string) $im['insert_on']))); ?></td>
                <td><a href="<?php echo $report; ?>"><?php echo esc($im['file_name'] ?: '–'); ?></a>
                    <?php if ($rs !== 'done'): ?> <span class="nl-badge nl-st-pending"><?php echo esc($runLabel[$rs] ?? $rs); ?></span><?php endif; ?></td>
                <td><?php if ($isList): ?><span class="nl-badge nl-badge-plain nl-st-group"><?php echo esc($im['group_name'] ?? 'Deleted list'); ?></span>
                    <?php else: ?><span class="nl-muted"><?php echo ['suppression' => 'Suppression', 'sync' => 'CRM sync'][$im['import_type']] ?? '–'; ?></span><?php endif; ?></td>
                <td><?php echo number_format((int) ($im['total_rows'] ?: $im['processed'])); ?></td>
                <td><?php echo $num($isList ? $im['list_added'] : $im['added'], 'color:#4d8a1f;'); ?></td>
                <td><?php echo $isList ? $num($inList) : '<span class="nl-muted">–</span>'; ?></td>
                <td><?php echo $num($repeat, 'color:#b9560f;'); ?></td>
                <td><?php echo $num($im['invalid'], 'color:#d63c45;'); ?></td>
                <td><?php echo $num($im['blocked'], 'color:#7d3c98;'); ?></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc(trim((string) ($im['created_by_name'] ?? '')) ?: '–'); ?></td>
                <td style="text-align:right;"><a class="nl-btn nl-btn-sm nl-btn-outline" href="<?php echo $report; ?>"><i class="fas fa-file-alt"></i> View report</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="nl-pg">
        <span><?php echo number_format($total); ?> upload<?php echo $total === 1 ? '' : 's'; ?><?php echo $pages > 1 ? ' · page ' . $page . ' of ' . $pages : ''; ?></span>
        <?php if ($pages > 1): ?>
        <div class="pg">
            <?php if ($page > 1): ?><a class="nav" href="<?php echo $url($page - 1); ?>">&lsaquo; Prev</a><?php endif; ?>
            <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
                <a href="<?php echo $url($p); ?>" class="<?php echo $p === $page ? 'on' : ''; ?>"><?php echo $p; ?></a>
            <?php endfor; ?>
            <?php if ($page < $pages): ?><a class="nav" href="<?php echo $url($page + 1); ?>">Next &rsaquo;</a><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php echo view('send_news_latter/partials/bottom'); ?>
