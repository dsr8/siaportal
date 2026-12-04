<?php
use App\Models\send_news_latter\Nl_consent_model;
echo view('send_news_latter/partials/top', ['title' => 'Reports', 'active' => 'reports']);
echo view('send_news_latter/partials/reports_nav', ['rp' => 'consent']);

$base = ['from' => $f['from'], 'to' => $f['to']];
$url = static function (array $q = []) use ($base) {
    return base_url('newsletter/reports/consent') . '?' . http_build_query(array_filter($base + $q, static fn ($v) => $v !== null && $v !== ''));
};
$listQ = array_filter(['event' => $f['event'], 'campaign' => $f['campaign'], 'day' => $f['day']], static fn ($v) => $v !== '');
$fmtDay = static fn ($d) => date('D, d M Y', strtotime($d));
$maxDay = 1;
foreach ($byDate as $d) {
    $maxDay = max($maxDay, (int) $d['unsub_campaign'] + (int) $d['unsub_general'], (int) $d['sub']);
}
$campaignLabel = '';
if ($f['campaign'] === '0') {
    $campaignLabel = 'General';
} elseif ($f['campaign'] !== '') {
    foreach ($campaigns as $c) {
        if ((int) $c['id'] === (int) $f['campaign']) {
            $campaignLabel = $c['name'];
        }
    }
    $campaignLabel = $campaignLabel ?: 'Newsletter #' . $f['campaign'];
}
?>
<style>
    .rp-bar { display: flex; height: 10px; border-radius: 5px; overflow: hidden; background: #f1f2f4; min-width: 120px; }
    .rp-bar span { display: block; height: 100%; }
    .rp-ch { display: inline-flex; gap: 6px; flex-wrap: wrap; }
    .rp-ch a { padding: 6px 12px; border-radius: 20px; border: 1px solid #e6e8eb; color: #374151; font-weight: 700; font-size: 13px; text-decoration: none; background: #fff; }
    .rp-ch a.on { background: #1f2430; color: #fff; border-color: #1f2430; }
    .rp-grid { display: grid; grid-template-columns: 1.25fr 1fr; gap: 16px; margin-bottom: 18px; }
    @media (max-width: 1100px) { .rp-grid { grid-template-columns: 1fr; } }
    .rp-general td { background: #fafbfc; }
    .rp-mail { font-size: 11.5px; color: #6b7280; white-space: nowrap; }
</style>

<div class="nl-head">
    <div>
        <h1>Subscribe / unsubscribe report</h1>
        <p>People who subscribed or unsubscribed themselves — per newsletter and per day. "General" = not from a newsletter's own unsubscribe link (website form, unsubscribe page).</p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo base_url('newsletter/reports/export') . '?' . http_build_query($base + $listQ); ?>"><i class="fas fa-download"></i> Export (CSV)</a>
    </div>
</div>

<?php // Phone: From / To / Show sit behind the "Filters" button; the quick ranges stay visible (CSS top.php, toggle bottom.php). ?>
<form class="nl-filters nl-filters-collapse" method="get" action="<?php echo base_url('newsletter/reports/consent'); ?>">
    <button type="button" class="nl-btn nl-filters-toggle" aria-expanded="false"><i class="fas fa-sliders-h"></i> Filters</button>
    <div class="f nl-fx"><label>From</label><input type="date" name="from" value="<?php echo esc($f['from']); ?>"></div>
    <div class="f nl-fx"><label>To</label><input type="date" name="to" value="<?php echo esc($f['to']); ?>"></div>
    <div class="f nl-fx" style="align-self:flex-end;"><button class="nl-btn nl-btn-primary" type="submit">Show</button></div>
    <div class="f" style="align-self:flex-end;flex:2;">
        <div class="rp-ch">
            <?php foreach (['Today' => [date('Y-m-d'), date('Y-m-d')], 'Last 7 days' => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
                            'Last 30 days' => [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')], 'This year' => [date('Y-01-01'), date('Y-m-d')]] as $lab => $r): ?>
                <a href="<?php echo base_url('newsletter/reports/consent') . '?from=' . $r[0] . '&to=' . $r[1]; ?>" class="<?php echo $f['from'] === $r[0] && $f['to'] === $r[1] ? 'on' : ''; ?>"><?php echo $lab; ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</form>

<div class="nl-stats">
    <a class="nl-stat nl-bd-unsubscribed" href="<?php echo $url(['event' => 'unsubscribe']); ?>#list">
        <div class="ic"><?php echo nl_icon('minus'); ?></div>
        <div><div class="v"><?php echo number_format($totals['unsub'] ?? 0); ?></div><div class="l">Unsubscribed</div></div></a>
    <a class="nl-stat nl-bd-hard_bounced" href="<?php echo $url(['event' => 'unsubscribe', 'campaign' => '']); ?>#campaigns">
        <div class="ic"><?php echo nl_icon('x'); ?></div>
        <div><div class="v"><?php echo number_format($totals['unsub_campaign'] ?? 0); ?></div><div class="l">From a newsletter link</div></div></a>
    <a class="nl-stat nl-bd-not_subscribed" href="<?php echo $url(['event' => 'unsubscribe', 'campaign' => '0']); ?>#list">
        <div class="ic"><?php echo nl_icon('user'); ?></div>
        <div><div class="v"><?php echo number_format($totals['unsub_general'] ?? 0); ?></div><div class="l">General</div></div></a>
    <a class="nl-stat nl-bd-subscribed" href="<?php echo $url(['event' => 'subscribe']); ?>#list">
        <div class="ic"><?php echo nl_icon('check'); ?></div>
        <div><div class="v"><?php echo number_format($totals['sub'] ?? 0); ?></div><div class="l">Subscribed</div></div></a>
</div>

<div class="rp-grid">
    <div class="nl-card" id="campaigns" style="margin:0;">
        <h3>Unsubscribes per newsletter</h3>
        <?php if (empty($byCampaign)): ?>
            <p class="nl-muted">No unsubscribes in this period.</p>
        <?php else: ?>
        <div class="nl-table-wrap" style="box-shadow:none;margin:0;">
            <table class="nl-table">
                <thead><tr><th>Newsletter</th><th>Sent to</th><th>Unsubscribed</th><th>Rate</th><th>Last</th></tr></thead>
                <tbody>
                <?php foreach ($byCampaign as $r): $gen = (int) $r['campaign_id'] === 0; $rate = !$gen && (int) $r['sent_count'] > 0 ? 100 * (int) $r['unsubscribes'] / (int) $r['sent_count'] : null; ?>
                    <tr class="<?php echo $gen ? 'rp-general' : ''; ?>">
                        <td><?php if ($gen): ?><b>General</b><div class="nl-muted">website form, unsubscribe page — not linked to a newsletter</div>
                            <?php else: ?><b><?php echo esc($r['name'] ?: 'Newsletter #' . $r['campaign_id']); ?></b>
                            <?php if ($r['send_started_at']): ?><div class="nl-muted">sent <?php echo esc(date('d M Y', strtotime($r['send_started_at']))); ?></div><?php endif; ?><?php endif; ?></td>
                        <td><?php echo $gen ? '–' : number_format((int) $r['sent_count']); ?></td>
                        <td><a href="<?php echo $url(['event' => 'unsubscribe', 'campaign' => (string) (int) $r['campaign_id']]); ?>#list" style="color:#2563c9;font-weight:800;"><?php echo number_format((int) $r['unsubscribes']); ?></a></td>
                        <td><?php echo $rate === null ? '–' : number_format($rate, 2) . '%'; ?></td>
                        <td class="nl-muted" style="white-space:nowrap;"><?php echo esc(date('d M H:i', strtotime($r['last_at']))); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <div class="nl-card" style="margin:0;">
        <h3>Per day</h3>
        <?php if (empty($byDate)): ?>
            <p class="nl-muted">Nothing in this period.</p>
        <?php else: ?>
        <div class="nl-muted" style="font-size:12px;margin-bottom:8px;">
            <span style="display:inline-block;width:10px;height:10px;background:#F15B62;border-radius:2px;"></span> from a newsletter &nbsp;
            <span style="display:inline-block;width:10px;height:10px;background:#9aa0aa;border-radius:2px;"></span> General &nbsp;
            <span style="display:inline-block;width:10px;height:10px;background:#79B63C;border-radius:2px;"></span> subscribed
        </div>
        <div class="nl-table-wrap" style="box-shadow:none;margin:0;max-height:420px;overflow:auto;">
            <table class="nl-table">
                <thead><tr><th>Day</th><th>Unsubscribed</th><th></th><th>Subscribed</th></tr></thead>
                <tbody>
                <?php foreach ($byDate as $d): $uc = (int) $d['unsub_campaign']; $ug = (int) $d['unsub_general']; $s = (int) $d['sub']; ?>
                    <tr>
                        <td style="white-space:nowrap;"><a href="<?php echo $url(['day' => $d['day']]); ?>#list" style="color:#1f2430;font-weight:700;"><?php echo esc($fmtDay($d['day'])); ?></a></td>
                        <td><b><?php echo $uc + $ug; ?></b><?php if ($uc + $ug): ?> <span class="nl-muted">(<?php echo $uc; ?> newsletter · <?php echo $ug; ?> general)</span><?php endif; ?></td>
                        <td style="width:34%;"><div class="rp-bar" title="<?php echo $uc; ?> from a newsletter, <?php echo $ug; ?> General, <?php echo $s; ?> subscribed">
                            <span style="width:<?php echo 100 * $uc / $maxDay; ?>%;background:#F15B62;"></span><span style="width:<?php echo 100 * $ug / $maxDay; ?>%;background:#9aa0aa;"></span></div>
                            <?php if ($s): ?><div class="rp-bar" style="margin-top:3px;"><span style="width:<?php echo 100 * $s / $maxDay; ?>%;background:#79B63C;"></span></div><?php endif; ?></td>
                        <td><?php echo $s ?: '–'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="nl-card" id="list">
    <h3 style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
        <span>Entries <span class="nl-muted" style="font-weight:600;">(<?php echo number_format($total); ?>)</span></span>
        <span class="rp-ch">
            <a href="<?php echo $url(array_merge($listQ, ['event' => ''])); ?>#list" class="<?php echo $f['event'] === '' ? 'on' : ''; ?>">All</a>
            <a href="<?php echo $url(array_merge($listQ, ['event' => 'unsubscribe'])); ?>#list" class="<?php echo $f['event'] === 'unsubscribe' ? 'on' : ''; ?>">Unsubscribed</a>
            <a href="<?php echo $url(array_merge($listQ, ['event' => 'subscribe', 'campaign' => ''])); ?>#list" class="<?php echo $f['event'] === 'subscribe' ? 'on' : ''; ?>">Subscribed</a>
        </span>
    </h3>
    <?php if ($campaignLabel !== '' || $f['day'] !== ''): ?>
        <p style="margin:0 0 10px;">Showing: <?php echo $campaignLabel !== '' ? '<b>' . esc($campaignLabel) . '</b> ' : ''; ?><?php echo $f['day'] !== '' ? 'on <b>' . esc($fmtDay($f['day'])) . '</b> ' : ''; ?>
            · <a href="<?php echo $url(['event' => $f['event']]); ?>#list" style="color:#2563c9;">show all</a></p>
    <?php endif; ?>
    <?php if (empty($rows)): ?>
        <p class="nl-muted">Nothing found.</p>
    <?php else: ?>
    <div class="nl-table-wrap" style="box-shadow:none;margin:0;">
        <table class="nl-table">
            <thead><tr><th>When</th><th>Action</th><th>Email</th><th>Newsletter</th><th>How</th><th>Reason</th><th>Emails</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $sub = $r['event'] === 'subscribe'; ?>
                <tr>
                    <td class="nl-muted" style="white-space:nowrap;"><?php echo esc(date('d M Y H:i', strtotime($r['insert_on']))); ?></td>
                    <td><span class="nl-badge nl-st-<?php echo $sub ? 'subscribed' : 'unsubscribed'; ?>"><?php echo $sub ? 'Subscribed' : 'Unsubscribed'; ?></span></td>
                    <td><?php if ($r['contact_id']): ?><a href="<?php echo base_url('newsletter/contacts/view/' . (int) $r['contact_id']); ?>" style="color:#2563c9;"><?php echo esc($r['email']); ?></a><?php else: echo esc($r['email']); endif; ?>
                        <?php $nm = trim($r['first_name'] . ' ' . $r['last_name']); if ($nm !== ''): ?><div class="nl-muted"><?php echo esc($nm); ?></div><?php endif; ?></td>
                    <td><?php echo $sub ? '<span class="nl-muted">–</span>' : ($r['campaign_id'] ? esc($r['campaign_name'] ?: '#' . $r['campaign_id']) : '<b>General</b>'); ?></td>
                    <td style="font-size:12.5px;"><?php echo esc(Nl_consent_model::CHANNELS[$r['channel']] ?? $r['channel']); ?></td>
                    <td style="font-size:12.5px;max-width:260px;"><?php echo esc(preg_replace('/^Website unsubscribe form:\s*/', '', (string) $r['reason'])); ?></td>
                    <td class="rp-mail"><?php if (!(int) $r['notify']): ?>old record — none<?php else: ?>
                        Person: <?php echo esc($r['client_mail'] ?: 'waiting'); ?><br>Team: <?php echo esc($r['team_mail'] ?: 'waiting'); ?><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
        <div style="display:flex;gap:6px;justify-content:flex-end;margin-top:12px;">
            <?php if ($page > 1): ?><a class="nl-btn nl-btn-sm" href="<?php echo $url($listQ + ['page' => $page - 1]); ?>#list">&larr; Newer</a><?php endif; ?>
            <span class="nl-muted" style="align-self:center;">Page <?php echo $page; ?> of <?php echo $pages; ?></span>
            <?php if ($page < $pages): ?><a class="nl-btn nl-btn-sm" href="<?php echo $url($listQ + ['page' => $page + 1]); ?>#list">Older &rarr;</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<div class="nl-card">
    <h3>How it works</h3>
    <ul class="nl-muted" style="padding-left:18px;line-height:1.8;margin:0;">
        <li>Every newsletter's unsubscribe link carries the contact and the newsletter, so an unsubscribe from it is counted on <b>that newsletter</b>. Gmail / Outlook "Unsubscribe" buttons (one-click) count the same way.</li>
        <li>Unsubscribes from the website form or the unsubscribe page are counted as <b>General</b> — they are never guessed onto a newsletter.</li>
        <li>Only a real change is counted: someone who was already unsubscribed and clicks again is not counted twice and gets no second email.</li>
        <li>After each subscribe / unsubscribe the person gets a confirmation email and the team gets a notification (<?php echo esc(implode(', ', \App\Libraries\send_news_latter\Nl_consent_notify::teamRecipients())); ?>).</li>
        <li>Uploads, CRM sync and changes made by the team are not in this report — only what people did themselves.</li>
    </ul>
</div>
<?php echo view('send_news_latter/partials/bottom', ['extraJs' => '']); ?>
