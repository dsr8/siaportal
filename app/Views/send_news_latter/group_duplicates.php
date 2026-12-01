<?php
echo view('send_news_latter/partials/top', ['title' => 'Duplicate Tries', 'active' => 'groups']);
$base = base_url('newsletter/groups/duplicates/' . $group['id']);
$url = static fn ($p = 1) => $base . '?' . http_build_query(array_filter(['q' => $q, 'page' => $p > 1 ? $p : null]));
$fmt = static fn ($d) => $d ? date('d M Y H:i', strtotime($d)) : '–';
?>
<div class="nl-head">
    <div>
        <h1>Duplicate tries — <?php echo esc($group['name']); ?></h1>
        <p>Emails that someone tried to add to this list again. None of them were added twice.</p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo base_url('newsletter/groups'); ?>"><i class="fas fa-arrow-left"></i> Lists</a>
        <?php if ($emails > 0): ?>
            <a class="nl-btn nl-btn-primary" href="<?php echo $base . '?' . http_build_query(array_filter(['q' => $q, 'download' => 1])); ?>"><i class="fas fa-download"></i> Download (<?php echo number_format($emails); ?>)</a>
        <?php endif; ?>
    </div>
</div>

<div class="nl-stats">
    <div class="nl-stat nl-bd-pending">
        <div class="ic"><?php echo nl_icon('copy'); ?></div>
        <div><div class="v"><?php echo number_format($emails); ?></div><div class="l">Emails tried again</div></div>
    </div>
    <div class="nl-stat nl-bd-not_subscribed">
        <div class="ic"><?php echo nl_icon('file'); ?></div>
        <div><div class="v"><?php echo number_format($tries); ?></div><div class="l">Total duplicate tries</div></div>
    </div>
</div>

<form class="nl-filters" method="get" action="<?php echo $base; ?>">
    <div class="f">
        <label>Search email</label>
        <input type="text" name="q" value="<?php echo esc($q); ?>" placeholder="name@example.com">
    </div>
    <button class="nl-btn nl-btn-primary" type="submit"><i class="fas fa-search"></i> Search</button>
    <?php if ($q !== ''): ?><a class="nl-btn" href="<?php echo $base; ?>" style="align-items:center;">Clear</a><?php endif; ?>
</form>

<div class="nl-table-wrap">
    <table class="nl-table">
        <thead><tr><th>Email</th><th>Times tried</th><th>Why skipped</th><th>First try</th><th>Last try</th><th>Upload #</th></tr></thead>
        <tbody>
        <?php if (empty($rows)): ?>
            <tr><td colspan="6" class="nl-empty"><?php echo $q !== '' ? 'No duplicate tries for this search.' : '&#9989; No duplicate tries yet for this list.'; ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $d): ?>
            <tr>
                <td style="font-weight:700;"><?php echo esc($d['email']); ?></td>
                <td><span class="nl-badge nl-badge-plain nl-st-pending"><?php echo number_format((int) $d['tries']); ?>&times;</span></td>
                <td class="nl-muted">
                    <?php if ((int) $d['in_list'] > 0): ?>Already in list &times;<?php echo (int) $d['in_list']; ?><?php endif; ?>
                    <?php if ((int) $d['in_list'] > 0 && (int) $d['in_file'] > 0): ?><br><?php endif; ?>
                    <?php if ((int) $d['in_file'] > 0): ?>Repeated in a file &times;<?php echo (int) $d['in_file']; ?><?php endif; ?>
                </td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($d['first_try'])); ?></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($d['last_try'])); ?></td>
                <td>
                    <?php foreach (array_slice(explode(',', (string) $d['import_ids']), 0, 5) as $iid): ?>
                        <a href="<?php echo base_url('newsletter/imports/result/' . (int) $iid); ?>" style="color:#2563c9;margin-right:6px;">#<?php echo (int) $iid; ?></a>
                    <?php endforeach; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($pages > 1): ?>
        <div class="nl-pg">
            <span>Page <?php echo $page; ?> of <?php echo $pages; ?></span>
            <div class="pg">
                <?php if ($page > 1): ?><a class="nav" href="<?php echo $url($page - 1); ?>">&lsaquo; Prev</a><?php endif; ?>
                <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
                    <a href="<?php echo $url($p); ?>" class="<?php echo $p === $page ? 'on' : ''; ?>"><?php echo $p; ?></a>
                <?php endfor; ?>
                <?php if ($page < $pages): ?><a class="nav" href="<?php echo $url($page + 1); ?>">Next &rsaquo;</a><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php echo view('send_news_latter/partials/bottom'); ?>
