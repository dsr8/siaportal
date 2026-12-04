<?php
echo view('send_news_latter/partials/top', ['title' => 'Newsletters', 'active' => 'campaigns']);
$base = base_url('newsletter/campaigns');
$url = static fn (array $over = []) => $base . '?' . http_build_query(array_filter(array_merge(['status' => $filters['status'], 'q' => $filters['q']], $over), static fn ($v) => $v !== null && $v !== '' && $v !== 1));
$fmt = static fn ($d) => $d ? date('d M Y H:i', strtotime($d)) : '–';
$badge = ['draft' => 'not_subscribed', 'scheduled' => 'pending', 'sending' => 'group', 'paused' => 'pending', 'sent' => 'subscribed', 'cancelled' => 'hard_bounced'];
$all = array_sum($counts);
?>
<div class="nl-head">
    <div>
        <h1>Newsletters</h1>
        <p>Write a newsletter by pasting its HTML, preview it on desktop and mobile, and save it as a draft.</p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn nl-btn-primary" href="<?php echo base_url('newsletter/campaigns/add'); ?>"><i class="fas fa-plus"></i> New newsletter</a>
    </div>
</div>

<nav class="nl-tabs" style="margin-bottom:16px;">
    <a href="<?php echo $url(['status' => null, 'page' => null]); ?>" class="<?php echo $filters['status'] === null ? 'on' : ''; ?>">All (<?php echo number_format($all); ?>)</a>
    <?php foreach (\App\Models\send_news_latter\Nl_campaign_model::STATUSES as $k => $label): if (in_array($k, ['cancelled', 'paused'], true) && !$counts[$k]) continue; ?>
        <a href="<?php echo $url(['status' => $k, 'page' => null]); ?>" class="<?php echo $filters['status'] === $k ? 'on' : ''; ?>"><?php echo esc($label); ?> (<?php echo number_format($counts[$k]); ?>)</a>
    <?php endforeach; ?>
</nav>

<?php // Phone: the search sits behind the "Filters" button (CSS top.php, toggle bottom.php). ?>
<form class="nl-filters nl-filters-collapse" method="get" action="<?php echo $base; ?>">
    <?php if ($filters['status']): ?><input type="hidden" name="status" value="<?php echo esc($filters['status']); ?>"><?php endif; ?>
    <button type="button" class="nl-btn nl-filters-toggle" aria-expanded="false"><i class="fas fa-sliders-h"></i> Filters<?php if ($filters['q']): ?> <span class="nl-fcount">1</span><?php endif; ?></button>
    <div class="f nl-fx">
        <label>Search</label>
        <input type="text" name="q" value="<?php echo esc((string) $filters['q']); ?>" placeholder="Campaign name or subject">
    </div>
    <button class="nl-btn nl-btn-primary nl-fx" type="submit"><i class="fas fa-search"></i> Search</button>
    <?php if ($filters['q']): ?><a class="nl-btn nl-fx" href="<?php echo $url(['q' => null, 'page' => null]); ?>" style="align-items:center;">Clear</a><?php endif; ?>
</form>

<div class="nl-table-wrap">
    <table class="nl-table">
        <thead><tr><th>Newsletter</th><th>Status</th><th>Sender</th><th>Last change</th><th>Sent / scheduled</th><th></th></tr></thead>
        <tbody>
        <?php if (empty($rows)): ?>
            <tr><td colspan="6" class="nl-empty">
                <?php if ($filters['q'] || $filters['status']): ?>No newsletters match this filter.
                <?php else: ?>No newsletters yet. <a href="<?php echo base_url('newsletter/campaigns/add'); ?>" style="color:#F15B62;">Write your first one &rsaquo;</a><?php endif; ?>
            </td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): $isDraft = $r['status'] === 'draft'; ?>
            <tr>
                <td>
                    <a href="<?php echo base_url('newsletter/campaigns/edit/' . $r['id']); ?>"><?php echo esc($r['name']); ?></a>
                    <div class="nl-muted"><?php echo $r['subject'] !== null && $r['subject'] !== '' ? esc($r['subject']) : '<i>No subject yet</i>'; ?></div>
                </td>
                <td><span class="nl-badge nl-st-<?php echo $badge[$r['status']] ?? 'not_subscribed'; ?>"><?php echo esc(\App\Models\send_news_latter\Nl_campaign_model::STATUSES[$r['status']] ?? $r['status']); ?></span></td>
                <td class="nl-muted"><?php echo esc((string) $r['from_name']) ?: '–'; ?></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($r['update_on'] ?: $r['insert_on'])); ?><?php if (trim((string) $r['updated_by_name']) !== ''): ?><div><?php echo esc($r['updated_by_name']); ?></div><?php endif; ?></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($r['sent_at'] ?: $r['scheduled_at'])); ?></td>
                <td style="white-space:nowrap;text-align:right;">
                    <a class="nl-btn nl-btn-sm nl-btn-outline" href="<?php echo base_url('newsletter/campaigns/edit/' . $r['id']); ?>"><i class="fas fa-<?php echo $isDraft ? 'pen' : 'eye'; ?>"></i> <?php echo $isDraft ? 'Edit' : 'View'; ?></a>
                    <a class="nl-btn nl-btn-sm" href="<?php echo base_url('newsletter/campaigns/send/' . $r['id']); ?>" title="<?php echo $isDraft ? 'Send / schedule' : 'Sending progress & results'; ?>" style="color:#F15B62;"><i class="fas fa-<?php echo $isDraft ? 'paper-plane' : 'chart-bar'; ?>"></i></a>
                    <?php if (!$isDraft): ?><a class="nl-btn nl-btn-sm" href="<?php echo base_url('newsletter/reports/campaign/' . $r['id']); ?>" title="Report: delivered, opened, clicked, bounced…" style="color:#2563c9;"><i class="fas fa-chart-pie"></i> Report</a><?php endif; ?>
                    <a class="nl-btn nl-btn-sm" href="<?php echo base_url('newsletter/campaigns/preview/' . $r['id']); ?>" target="_blank" rel="noopener" title="Open preview in a new tab"><i class="fas fa-external-link-alt"></i></a>
                    <a class="nl-btn nl-btn-sm" href="<?php echo base_url('newsletter/campaigns/html/' . $r['id']); ?>" title="Download HTML"><i class="fas fa-download"></i></a>
                    <form method="post" action="<?php echo base_url('newsletter/campaigns/duplicate/' . $r['id']); ?>" style="display:inline;">
                        <button class="nl-btn nl-btn-sm" type="submit" title="Duplicate — reuse as a new draft"><i class="fas fa-copy"></i></button>
                    </form>
                    <?php if ($isDraft): ?>
                        <form method="post" action="<?php echo base_url('newsletter/campaigns/delete/' . $r['id']); ?>" style="display:inline;" data-confirm="Delete the draft &quot;<?php echo esc($r['name']); ?>&quot;? This cannot be undone.">
                            <button class="nl-btn nl-btn-sm" type="submit" title="Delete draft" style="color:#d63c45;"><i class="fas fa-trash"></i></button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($pages > 1): ?>
        <div class="nl-pg">
            <span>Page <?php echo $page; ?> of <?php echo $pages; ?></span>
            <div class="pg">
                <?php if ($page > 1): ?><a class="nav" href="<?php echo $url(['page' => $page - 1]); ?>">&lsaquo; Prev</a><?php endif; ?>
                <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
                    <a href="<?php echo $url(['page' => $p]); ?>" class="<?php echo $p === $page ? 'on' : ''; ?>"><?php echo $p; ?></a>
                <?php endfor; ?>
                <?php if ($page < $pages): ?><a class="nav" href="<?php echo $url(['page' => $page + 1]); ?>">Next &rsaquo;</a><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php echo view('send_news_latter/partials/bottom'); ?>
