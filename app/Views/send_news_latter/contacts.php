<?php
use App\Models\send_news_latter\Nl_contact_model;
echo view('send_news_latter/partials/top', ['title' => 'Newsletter Contacts', 'active' => 'contacts']);

$qs = array_filter([
    'q' => $filters['q'], 'status' => $filters['status'], 'group_id' => $filters['group_id'], 'source' => $filters['source'],
], static fn ($v) => $v !== null && $v !== '');
$pageUrl = static function (int $p) use ($qs, $perPage) {
    $q = $qs + ($perPage !== 25 ? ['per_page' => $perPage] : []) + ($p > 1 ? ['page' => $p] : []);
    return base_url('newsletter/contacts') . ($q ? '?' . http_build_query($q) : '');
};
$exportUrl = base_url('newsletter/contacts/export') . ($qs ? '?' . http_build_query($qs) : '');
?>
<div class="nl-head">
    <div>
        <h1>Contacts</h1>
        <p><?php echo number_format($total); ?> matching of <?php echo number_format($counts['total']); ?> contacts</p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo $exportUrl; ?>"><i class="fas fa-download"></i> Export <?php echo $qs ? 'filtered' : 'all'; ?> (CSV)</a>
        <a class="nl-btn" href="<?php echo base_url('newsletter/contacts/export_suppression'); ?>"><i class="fas fa-ban"></i> Suppression list</a>
        <a class="nl-btn nl-btn-primary" href="<?php echo base_url('newsletter/contacts/add'); ?>"><i class="fas fa-plus"></i> Add contact</a>
    </div>
</div>

<?php // Phone: Status / List / Source sit behind the "Filters" button (CSS top.php, toggle bottom.php); the number shows how many are set.
$nlActiveF = count(array_filter([$filters['status'], $filters['group_id'], $filters['source']], static fn ($v) => $v !== null && $v !== '')); ?>
<form class="nl-filters nl-filters-collapse" method="get" action="<?php echo base_url('newsletter/contacts'); ?>">
    <div class="f" style="flex:2;">
        <label>Search</label>
        <input type="text" name="q" value="<?php echo esc($filters['q'] ?? ''); ?>" placeholder="Email, name or phone">
    </div>
    <button type="button" class="nl-btn nl-filters-toggle" aria-expanded="false"><i class="fas fa-sliders-h"></i> Filters<?php if ($nlActiveF): ?> <span class="nl-fcount"><?php echo $nlActiveF; ?></span><?php endif; ?></button>
    <div class="f nl-fx">
        <label>Status</label>
        <select name="status">
            <option value="">All statuses</option>
            <?php foreach (Nl_contact_model::STATUSES as $k => $label): if ($k === 'pending' && empty($counts['pending']) && $filters['status'] !== 'pending') { continue; } ?>
                <option value="<?php echo $k; ?>" <?php echo $filters['status'] === $k ? 'selected' : ''; ?>><?php echo esc($label); ?> (<?php echo number_format($counts[$k]); ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f nl-fx">
        <label>List</label>
        <select name="group_id">
            <option value="">All lists</option>
            <?php foreach ($groups as $g): ?>
                <option value="<?php echo (int) $g['id']; ?>" <?php echo (int) $filters['group_id'] === (int) $g['id'] ? 'selected' : ''; ?>><?php echo esc($g['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f nl-fx">
        <label>Source</label>
        <select name="source">
            <option value="">All sources</option>
            <?php foreach ($sources as $s): ?>
                <option value="<?php echo esc($s); ?>" <?php echo $filters['source'] === $s ? 'selected' : ''; ?>><?php echo esc($s); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="nl-fx" style="display:flex;gap:8px;">
        <button class="nl-btn nl-btn-primary" type="submit"><i class="fas fa-filter"></i> Filter</button>
        <a class="nl-btn nl-btn-outline" href="<?php echo base_url('newsletter/contacts'); ?>"><i class="fas fa-undo"></i> Reset</a>
    </div>
</form>

<div class="nl-table-wrap">
    <table class="nl-table">
        <thead>
            <tr><th>Email</th><th>Name</th><th>Phone</th><th>Status</th><th>Lists</th><th>Source</th><th>Added</th><th></th></tr>
        </thead>
        <tbody>
        <?php if (empty($rows)): ?>
            <tr><td colspan="8" class="nl-muted" style="text-align:center;padding:30px;">No contacts found.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $c): ?>
            <tr>
                <td><a href="<?php echo base_url('newsletter/contacts/view/' . $c['id']); ?>" style="font-weight:600;"><?php echo esc($c['email']); ?></a></td>
                <td><?php echo esc(trim($c['first_name'] . ' ' . $c['last_name'])) ?: '&ndash;'; ?></td>
                <td><?php echo esc($c['phone'] ?? '') ?: '&ndash;'; ?></td>
                <td><span class="nl-badge nl-st-<?php echo esc($c['status']); ?>"><?php echo esc(Nl_contact_model::STATUSES[$c['status']] ?? $c['status']); ?></span>
                    <?php if ((int) $c['soft_bounce_count'] > 0): ?><div class="nl-muted"><?php echo (int) $c['soft_bounce_count']; ?> soft bounce(s)</div><?php endif; ?></td>
                <td class="nl-muted"><?php echo esc(implode(', ', $c['group_names'])) ?: '&ndash;'; ?></td>
                <td class="nl-muted"><?php echo esc($c['source'] ?? ''); ?></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo $c['insert_on'] ? esc(date('d M Y', strtotime($c['insert_on']))) : ''; ?></td>
                <td style="white-space:nowrap;">
                    <a class="nl-btn nl-btn-sm" href="<?php echo base_url('newsletter/contacts/edit/' . $c['id']); ?>" title="Edit"><i class="fas fa-pen"></i></a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="nl-pg">
    <div>Showing <?php echo $total ? number_format(($page - 1) * $perPage + 1) : 0; ?>&ndash;<?php echo number_format(min($total, $page * $perPage)); ?> of <?php echo number_format($total); ?>
        <span class="pp">&nbsp;·&nbsp; Per page:
        <?php foreach ([25, 50, 100] as $pp): ?>
            <a class="<?php echo $pp === $perPage ? 'on' : ''; ?>" href="<?php echo base_url('newsletter/contacts') . '?' . http_build_query($qs + ['per_page' => $pp]); ?>"><?php echo $pp; ?></a>
        <?php endforeach; ?></span>
    </div>
    <div class="pg">
        <a class="nav" href="<?php echo $pageUrl(max(1, $page - 1)); ?>">&lsaquo;</a>
        <?php $prev = 0; for ($p = 1; $p <= $totalPages; $p++):
            if ($p !== 1 && $p !== $totalPages && abs($p - $page) > 2) continue;
            if ($prev && $p - $prev > 1): ?><span>…</span><?php endif; $prev = $p; ?>
            <a class="<?php echo $p === $page ? 'on' : ''; ?>" href="<?php echo $pageUrl($p); ?>"><?php echo $p; ?></a>
        <?php endfor; ?>
        <a class="nav" href="<?php echo $pageUrl(min($totalPages, $page + 1)); ?>">&rsaquo;</a>
    </div>
</div>
<?php echo view('send_news_latter/partials/bottom'); ?>
