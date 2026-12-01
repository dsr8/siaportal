<?php
use App\Models\send_news_latter\Nl_contact_model;
use App\Models\send_news_latter\Nl_report_model;
use App\Models\send_news_latter\Nl_consent_model;
echo view('send_news_latter/partials/top', ['title' => 'Report — ' . $c['name'], 'active' => 'reports']);
echo view('send_news_latter/partials/reports_nav', ['rp' => 'newsletters']);

$base = base_url('newsletter/reports/campaign/' . (int) $c['id']);
$pct = static fn ($a, $b) => $b > 0 ? number_format(100 * $a / $b, 1) . '%' : '–';
$sent = (int) ($n['sent'] ?? 0);
$del = (int) ($n['delivered'] ?? 0);
// [metric, label, value, % text, colour, help]
$cards = [
    ['sent', 'Sent', $sent, '', '#1f2430', 'Handed to Amazon'],
    ['delivered', 'Delivered', $del, $pct($del, $sent) . ' of sent', '#79B63C', 'Accepted by the receiving mail server'],
    ['opened', 'Opened', (int) $n['opened'], $pct($n['opened'], $del) . ' of delivered', '#2563c9', number_format((int) $n['opens_total']) . ' opens in total'],
    ['clicked', 'Clicked', (int) $n['clicked'], $pct($n['clicked'], $del) . ' of delivered', '#7c3aed', number_format((int) $n['clicks_total']) . ' clicks in total'],
    ['bounced', 'Bounced', (int) $n['bounced'], $pct($n['bounced'], $sent) . ' of sent', '#F15B62', (int) $n['hard'] . ' hard · ' . (int) $n['soft'] . ' soft'],
    ['complained', 'Spam reports', (int) $n['complained'], $pct($n['complained'], $del) . ' of delivered', '#b42330', 'Marked as spam by the reader'],
    ['unsubscribed', 'Unsubscribed', (int) $n['unsubscribed'], $pct($n['unsubscribed'], $del) . ' of delivered', '#a855f7', 'Used this newsletter\'s unsubscribe link'],
    ['waiting', 'No answer yet', (int) $n['waiting'], '', '#9aa0aa', 'Amazon has not reported delivery or bounce yet'],
];
if ((int) $n['failed'] || (int) $n['skipped']) {
    $cards[] = ['failed', 'Not sent (error)', (int) $n['failed'], '', '#d63c45', 'Amazon refused or an error happened'];
    $cards[] = ['skipped', 'Skipped', (int) $n['skipped'], '', '#9aa0aa', 'Unsubscribed / blocked before their turn'];
}
$maxDay = 1;
foreach ($perDay as $d) {
    $maxDay = max($maxDay, (int) $d['opens'], (int) $d['clicks']);
}
?>
<style>
    .rc-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px; margin-bottom: 18px; }
    .rc-card { display: block; background: #fff; border-radius: 12px; padding: 14px 16px; box-shadow: 0 2px 10px rgba(20,20,43,.05); border-top: 4px solid #e6e8eb; text-decoration: none !important; color: #1f2430; transition: transform .1s, box-shadow .1s; }
    .rc-card:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(20,20,43,.09); }
    .rc-card.on { outline: 2px solid #1f2430; }
    .rc-card .l { font-size: 12.5px; font-weight: 800; color: #6b7280; text-transform: uppercase; letter-spacing: .4px; }
    .rc-card .v { font-size: 28px; font-weight: 800; line-height: 1.2; margin: 4px 0 2px; }
    .rc-card .p { font-size: 13px; font-weight: 700; }
    .rc-card .h { font-size: 12px; color: #9aa0aa; margin-top: 2px; }
    .rc-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 18px; }
    @media (max-width: 1100px) { .rc-grid { grid-template-columns: 1fr; } }
    .rc-link { word-break: break-all; font-size: 12.5px; }
    .rc-bar { height: 8px; border-radius: 4px; background: #f1f2f4; overflow: hidden; } .rc-bar span { display: block; height: 100%; }
</style>

<div class="nl-head">
    <div>
        <h1><?php echo esc($c['name']); ?></h1>
        <p><?php echo esc((string) $c['subject']); ?><?php echo $c['send_started_at'] ? ' · sent ' . esc(date('d M Y H:i', strtotime($c['send_started_at']))) : ''; ?>
            <?php echo $n['last_event'] ? ' · last news from Amazon ' . esc(date('d M H:i', strtotime($n['last_event']))) : ' · no news from Amazon yet'; ?></p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo base_url('newsletter/campaigns/send/' . (int) $c['id']); ?>"><i class="fas fa-paper-plane"></i> Sending page</a>
        <a class="nl-btn" href="<?php echo base_url('newsletter/campaigns/edit/' . (int) $c['id']); ?>"><i class="fas fa-eye"></i> Newsletter</a>
    </div>
</div>

<div class="rc-cards">
    <?php foreach ($cards as [$k, $label, $v, $p, $col, $help]): ?>
        <a class="rc-card <?php echo $show === $k ? 'on' : ''; ?>" href="<?php echo $base . '?show=' . $k; ?>#people" style="border-top-color:<?php echo $col; ?>;">
            <div class="l"><?php echo esc($label); ?></div>
            <div class="v" style="color:<?php echo $col; ?>;"><?php echo number_format($v); ?></div>
            <?php if ($p !== ''): ?><div class="p"><?php echo esc($p); ?></div><?php endif; ?>
            <div class="h"><?php echo esc($help); ?></div>
        </a>
    <?php endforeach; ?>
</div>

<div class="rc-grid">
    <div class="nl-card" style="margin:0;">
        <h3>Links clicked</h3>
        <?php if (empty($links)): ?><p class="nl-muted">No clicks yet.</p><?php else: ?>
        <div class="nl-table-wrap" style="box-shadow:none;margin:0;max-height:360px;overflow:auto;">
            <table class="nl-table">
                <thead><tr><th>Link</th><th>Clicks</th><th>People</th></tr></thead>
                <tbody>
                <?php foreach ($links as $l): ?>
                    <tr><td class="rc-link"><a href="<?php echo esc($l['link']); ?>" target="_blank" rel="noopener noreferrer" style="color:#2563c9;"><?php echo esc($l['link']); ?></a></td>
                        <td><b><?php echo number_format((int) $l['clicks']); ?></b></td><td><?php echo number_format((int) $l['people']); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <div class="nl-card" style="margin:0;">
        <h3>Bounce reasons</h3>
        <?php if (empty($bounces)): ?><p class="nl-muted">No bounces.</p><?php else: ?>
        <div class="nl-table-wrap" style="box-shadow:none;margin:0;">
            <table class="nl-table">
                <thead><tr><th>Type</th><th>Reason</th><th>People</th></tr></thead>
                <tbody>
                <?php foreach ($bounces as $b): $hard = $b['bounce_type'] === 'Permanent'; ?>
                    <tr><td><span class="nl-badge nl-st-<?php echo $hard ? 'hard_bounced' : 'pending'; ?>"><?php echo $hard ? 'Hard' : 'Soft'; ?></span></td>
                        <td><b><?php echo esc($b['bounce_subtype'] ?: '–'); ?></b><div class="nl-muted" style="font-size:12px;word-break:break-word;"><?php echo esc(mb_substr((string) $b['example'], 0, 200)); ?></div></td>
                        <td><b><?php echo number_format((int) $b['people']); ?></b></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="nl-muted" style="font-size:12px;margin:8px 0 0;">Hard bounce = the address does not exist → blocked automatically, never mailed again. Soft bounce = mailbox full / server busy → blocked after 5 in a row.</p>
        <?php endif; ?>
        <?php if (!empty($perDay)): ?>
            <h3 style="margin-top:16px;">Opens &amp; clicks per day</h3>
            <?php foreach ($perDay as $d): ?>
                <div style="display:flex;align-items:center;gap:10px;margin:4px 0;font-size:12.5px;">
                    <span style="width:86px;color:#6b7280;"><?php echo esc(date('d M', strtotime($d['day']))); ?></span>
                    <div style="flex:1;"><div class="rc-bar"><span style="width:<?php echo 100 * (int) $d['opens'] / $maxDay; ?>%;background:#2563c9;"></span></div>
                        <div class="rc-bar" style="margin-top:2px;"><span style="width:<?php echo 100 * (int) $d['clicks'] / $maxDay; ?>%;background:#7c3aed;"></span></div></div>
                    <span style="width:110px;"><?php echo (int) $d['opens']; ?> opens · <?php echo (int) $d['clicks']; ?> clicks</span>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="nl-card" id="people">
    <?php if ($show === ''): ?>
        <h3>People</h3>
        <p class="nl-muted" style="margin:0;">Click any number above to see the people behind it.</p>
    <?php else: ?>
        <h3 style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
            <span><?php echo esc(Nl_report_model::METRICS[$show]); ?> <span class="nl-muted" style="font-weight:600;">(<?php echo number_format($total); ?>)</span></span>
            <span><?php if ($show === 'bounced'): ?><a class="nl-btn nl-btn-sm" href="<?php echo $base; ?>?show=hard#people">Hard only</a> <a class="nl-btn nl-btn-sm" href="<?php echo $base; ?>?show=soft#people">Soft only</a><?php endif; ?>
                <?php if ($total): ?><a class="nl-btn nl-btn-sm" href="<?php echo $base . '/export?show=' . $show; ?>"><i class="fas fa-download"></i> Export (CSV)</a><?php endif; ?></span>
        </h3>
        <?php if (empty($people)): ?>
            <p class="nl-muted">Nobody here.</p>
        <?php else: ?>
        <div class="nl-table-wrap" style="box-shadow:none;margin:0;">
            <table class="nl-table">
                <thead><tr><th>Email</th><th>Contact now</th><th>Sent</th><th><?php echo in_array($show, ['sent', 'failed', 'skipped', 'waiting'], true) ? '' : 'When'; ?></th><th>Detail</th></tr></thead>
                <tbody>
                <?php foreach ($people as $p): $nm = trim($p['first_name'] . ' ' . $p['last_name']); ?>
                    <tr>
                        <td><a href="<?php echo base_url('newsletter/contacts/view/' . (int) $p['contact_id']); ?>" style="color:#2563c9;"><?php echo esc($p['email']); ?></a><?php if ($nm !== ''): ?><div class="nl-muted"><?php echo esc($nm); ?></div><?php endif; ?></td>
                        <td><?php if ($p['contact_status']): ?><span class="nl-badge nl-st-<?php echo esc($p['contact_status']); ?>"><?php echo esc(Nl_contact_model::STATUSES[$p['contact_status']] ?? $p['contact_status']); ?></span><?php else: ?><span class="nl-muted">deleted</span><?php endif; ?></td>
                        <td class="nl-muted" style="white-space:nowrap;"><?php echo $p['sent_at'] ? esc(date('d M H:i', strtotime($p['sent_at']))) : '–'; ?></td>
                        <td class="nl-muted" style="white-space:nowrap;"><?php echo !in_array($show, ['sent', 'failed', 'skipped', 'waiting'], true) && $p['at'] ? esc(date('d M H:i', strtotime($p['at']))) : ''; ?></td>
                        <td style="font-size:12.5px;max-width:460px;word-break:break-word;">
                            <?php if ($show === 'opened'): ?><?php echo (int) $p['n_events']; ?>× opened<?php if ($p['detail']): ?><div class="nl-muted" style="font-size:11.5px;"><?php echo esc(mb_substr((string) $p['detail'], 0, 120)); ?></div><?php endif; ?>
                            <?php elseif ($show === 'clicked'): ?><?php echo (int) $p['n_events']; ?>× clicked<?php foreach (array_filter(explode("\n", (string) $p['detail'])) as $lk): ?><div class="rc-link nl-muted"><?php echo esc($lk); ?></div><?php endforeach; ?>
                            <?php elseif ($show === 'unsubscribed'): ?><?php echo esc(Nl_consent_model::CHANNELS[$p['detail']] ?? (string) $p['detail']); ?>
                            <?php elseif ($show === 'complained'): ?><?php echo esc($p['detail'] ?: 'abuse'); ?>
                            <?php else: ?><?php echo esc((string) $p['detail']); ?><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($pages > 1): ?>
            <div style="display:flex;gap:6px;justify-content:flex-end;margin-top:12px;">
                <?php if ($page > 1): ?><a class="nl-btn nl-btn-sm" href="<?php echo $base . '?show=' . $show . '&page=' . ($page - 1); ?>#people">&larr; Previous</a><?php endif; ?>
                <span class="nl-muted" style="align-self:center;">Page <?php echo $page; ?> of <?php echo $pages; ?></span>
                <?php if ($page < $pages): ?><a class="nl-btn nl-btn-sm" href="<?php echo $base . '?show=' . $show . '&page=' . ($page + 1); ?>#people">Next &rarr;</a><?php endif; ?>
            </div>
        <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php echo view('send_news_latter/partials/bottom', ['extraJs' => '']); ?>
