<?php
echo view('send_news_latter/partials/top', ['title' => 'Amazon account', 'active' => 'reports']);
echo view('send_news_latter/partials/reports_nav', ['rp' => 'amazon']);
$a = $h['account'] ?? [];
$q = $h['quota'] ?? [];
$s = $h['stats'] ?? [];
$ev = $h['events'] ?? [];
$rate = static fn ($a, $b) => $b > 0 ? 100 * $a / $b : 0.0;
$bRate = $rate((int) ($s['bounces'] ?? 0), (int) ($s['sent'] ?? 0));
$cRate = $rate((int) ($s['complaints'] ?? 0), (int) ($s['sent'] ?? 0));
// Amazon's limits: bounce 5% warning / 10% review; complaints 0.1% warning / 0.5% review
$level = static fn ($v, $warn, $bad) => $v >= $bad ? ['Danger', '#b42330', '#fde6e7'] : ($v >= $warn ? ['Warning', '#a8760a', '#fff4d9'] : ['Good', '#3d7a14', '#eaf6df']);
$enf = strtoupper((string) ($a['enforcement'] ?? ''));
$enfCol = $enf === 'HEALTHY' ? ['#3d7a14', '#eaf6df', 'Healthy — Amazon has no concerns'] : ($enf === 'PROBATION' ? ['#a8760a', '#fff4d9', 'On probation — Amazon is watching bounces / complaints; fix them or sending can be stopped']
    : ($enf === 'SHUTDOWN' ? ['#b42330', '#fde6e7', 'Sending is stopped by Amazon'] : ['#6b7280', '#f1f2f4', 'Unknown']));
$max = (int) ($q['max_24h'] ?? 0);
$used = (int) ($q['sent_24h'] ?? 0);
$need = ['delivery' => 'Delivered', 'bounce' => 'Bounces', 'complaint' => 'Spam reports', 'open' => 'Opens', 'click' => 'Clicks', 'subscription' => 'Unsubscribe (mail app)'];
$types = (array) ($ev['types'] ?? []);
$topicOk = !empty($ev['sns']) && $topic !== '' && $ev['sns'] === $topic;
$fmt = static fn ($d) => $d ? date('d M Y H:i', strtotime($d)) : '–';
?>
<style>
    .am-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-bottom: 16px; }
    @media (max-width: 1100px) { .am-grid { grid-template-columns: minmax(0, 1fr); } }
    /* Sent per day: on a phone the 14 bars scroll sideways instead of running off the screen */
    .am-days { overflow-x: auto; } .am-days > div { min-width: 26px; }
    .am-big { font-size: 30px; font-weight: 800; line-height: 1.2; }
    .am-bar { height: 12px; background: #eef0f2; border-radius: 6px; overflow: hidden; margin: 10px 0 6px; } .am-bar span { display: block; height: 100%; background: #79B63C; }
    .am-pill { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 800; }
    .am-row { display: flex; justify-content: space-between; gap: 10px; padding: 8px 0; border-top: 1px solid #f1f2f4; font-size: 14px; }
    .am-row:first-of-type { border-top: 0; }
    .am-ok { color: #3d7a14; font-weight: 800; } .am-no { color: #b42330; font-weight: 800; }
</style>

<div class="nl-head">
    <div>
        <h1>Amazon SES account</h1>
        <p>Sending limit, account health and whether Amazon's report events reach the CRM. Account-wide: every email sent through this Amazon account counts. Region <?php echo esc($h['region'] ?? ''); ?>.</p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo base_url('newsletter/reports/amazon?refresh=1'); ?>"><i class="fas fa-sync-alt"></i> Refresh</a>
    </div>
</div>

<?php if (empty($h['configured'])): ?>
    <div class="nl-card" style="border-left:4px solid #F15B62;"><b>Amazon is not set up.</b> <span class="nl-muted">Add nl.ses.region, nl.ses.key and nl.ses.secret to the .env file.</span></div>
<?php else: ?>

<div class="am-grid">
    <div class="nl-card" style="margin:0;">
        <h3>Account health</h3>
        <?php if (!empty($a['error'])): ?><p class="am-no"><?php echo esc($a['error']); ?></p><?php else: ?>
            <div class="am-pill" style="color:<?php echo $enfCol[0]; ?>;background:<?php echo $enfCol[1]; ?>;font-size:14px;"><?php echo esc($enf ?: '?'); ?></div>
            <p style="margin:8px 0 12px;font-size:14px;"><?php echo esc($enfCol[2]); ?></p>
            <div class="am-row"><span>Production access</span><span class="<?php echo !empty($a['production']) ? 'am-ok' : 'am-no'; ?>"><?php echo !empty($a['production']) ? 'Yes' : 'No — sandbox (only verified addresses)'; ?></span></div>
            <div class="am-row"><span>Sending enabled</span><span class="<?php echo !empty($a['sending_enabled']) ? 'am-ok' : 'am-no'; ?>"><?php echo !empty($a['sending_enabled']) ? 'Yes' : 'No'; ?></span></div>
            <?php if (!empty($a['review'])): ?><div class="am-row"><span>Production review</span><span><?php echo esc(ucfirst(strtolower($a['review']))); ?></span></div><?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="nl-card" style="margin:0;">
        <h3>Daily sending limit</h3>
        <?php if (!empty($q['error'])): ?><p class="am-no"><?php echo esc($q['error']); ?></p><?php else: ?>
            <div class="am-big"><?php echo number_format(max(0, $max - $used)); ?> <span style="font-size:15px;color:#6b7280;font-weight:700;">left</span></div>
            <div class="am-bar"><span style="width:<?php echo $max > 0 ? min(100, 100 * $used / $max) : 0; ?>%;<?php echo $max > 0 && $used / $max > .8 ? 'background:#F15B62;' : ''; ?>"></span></div>
            <div class="am-row"><span>Limit (24 hours)</span><b><?php echo number_format($max); ?></b></div>
            <div class="am-row"><span>Sent in the last 24 hours</span><b><?php echo number_format($used); ?></b></div>
            <div class="am-row"><span>Speed limit</span><b><?php echo number_format((float) ($q['max_rate'] ?? 0)); ?> emails / second</b></div>
        <?php endif; ?>
    </div>

    <div class="nl-card" style="margin:0;">
        <h3>Reputation (last 14 days)</h3>
        <?php if (!empty($s['error'])): ?><p class="am-no"><?php echo esc($s['error']); ?></p><?php else: $bl = $level($bRate, 5, 10); $cl = $level($cRate, 0.1, 0.5); ?>
            <div class="am-row"><span>Emails sent</span><b><?php echo number_format((int) $s['sent']); ?></b></div>
            <div class="am-row"><span>Bounce rate <span class="nl-muted">(<?php echo (int) $s['bounces']; ?>)</span></span>
                <span><b><?php echo number_format($bRate, 2); ?>%</b> <span class="am-pill" style="color:<?php echo $bl[1]; ?>;background:<?php echo $bl[2]; ?>;"><?php echo $bl[0]; ?></span></span></div>
            <div class="am-row"><span>Spam complaint rate <span class="nl-muted">(<?php echo (int) $s['complaints']; ?>)</span></span>
                <span><b><?php echo number_format($cRate, 3); ?>%</b> <span class="am-pill" style="color:<?php echo $cl[1]; ?>;background:<?php echo $cl[2]; ?>;"><?php echo $cl[0]; ?></span></span></div>
            <div class="am-row"><span>Rejected by Amazon</span><b><?php echo number_format((int) $s['rejects']); ?></b></div>
            <p class="nl-muted" style="font-size:12px;margin:8px 0 0;">Amazon warns at 5% bounces / 0.1% complaints and may stop sending at 10% / 0.5%. Keep lists clean: hard bounces and spam reports are blocked automatically.</p>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($s['daily'])): $mx = 1; foreach ($s['daily'] as $d) { $mx = max($mx, $d['sent']); } ?>
<div class="nl-card">
    <h3>Sent per day (last 14 days)</h3>
    <div class="am-days" style="display:flex;align-items:flex-end;gap:6px;height:120px;">
        <?php foreach ($s['daily'] as $day => $d): ?>
            <div style="flex:1;text-align:center;" title="<?php echo esc($day . ': ' . $d['sent'] . ' sent, ' . $d['bounces'] . ' bounces, ' . $d['complaints'] . ' complaints'); ?>">
                <div style="font-size:11px;color:#6b7280;"><?php echo $d['sent'] ?: ''; ?></div>
                <div style="height:<?php echo max(2, (int) (90 * $d['sent'] / $mx)); ?>px;background:<?php echo $d['bounces'] || $d['complaints'] ? '#F15B62' : '#79B63C'; ?>;border-radius:4px 4px 0 0;"></div>
                <div style="font-size:10.5px;color:#9aa0aa;margin-top:3px;"><?php echo esc(date('d/m', strtotime($day))); ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="nl-muted" style="font-size:12px;margin:8px 0 0;">Red bar = that day had bounces or complaints. Includes every email sent through this Amazon account.</p>
</div>
<?php endif; ?>

<div class="nl-card">
    <h3>Report events from Amazon (needed for delivered / bounce / open / click numbers)</h3>
    <div class="am-row"><span>Configuration set used for sending</span><b><?php echo esc($h['config_set'] ?: 'not set (.env nl.ses.config_set)'); ?></b></div>
    <?php if (!empty($ev['error'])): ?>
        <div class="am-row"><span>Events switched on</span><span class="am-no"><?php echo esc($ev['error']); ?></span></div>
    <?php elseif ($h['config_set']): ?>
        <div class="am-row"><span>Events switched on</span><span>
            <?php foreach ($need as $k => $lab): $on = in_array($k, $types, true); ?>
                <span class="am-pill" style="margin:2px;<?php echo $on ? 'color:#3d7a14;background:#eaf6df;' : 'color:#b42330;background:#fde6e7;'; ?>"><?php echo $on ? '✓' : '✗'; ?> <?php echo esc($lab); ?></span>
            <?php endforeach; ?></span></div>
        <div class="am-row"><span>Sent to SNS topic</span><span class="<?php echo $topicOk ? 'am-ok' : 'am-no'; ?>" style="word-break:break-all;"><?php echo esc($ev['sns'] ?: 'none'); ?><?php echo $topicOk ? ' ✓' : ($topic === '' ? ' — .env nl.ses.sns_topic_arn is empty' : ' — differs from .env nl.ses.sns_topic_arn'); ?></span></div>
    <?php endif; ?>
    <div class="am-row"><span>CRM address Amazon must call</span><code style="word-break:break-all;"><?php echo esc($webhook); ?></code></div>
    <div class="am-row"><span>Last event received</span><span class="<?php echo $lastEvent ? 'am-ok' : 'am-no'; ?>"><?php echo $lastEvent ? esc($fmt($lastEvent['insert_on']) . ' (' . $lastEvent['event_type'] . ')') : 'Never'; ?></span></div>
    <div class="am-row"><span>Events in the last 7 days</span><span>
        <?php if (!$events7): ?>none<?php endif; ?>
        <?php foreach ($events7 as $t => $c): ?><span class="am-pill" style="background:#f1f2f4;color:#374151;margin:2px;"><?php echo esc($t); ?>: <?php echo number_format((int) $c); ?></span><?php endforeach; ?></span></div>
    <?php if (!$lastEvent): ?>
        <div style="background:#fff4d9;border-radius:10px;padding:12px 14px;margin-top:12px;font-size:14px;line-height:1.6;">
            <b>Why reports do not update yet:</b> Amazon only sends the events to the CRM after the CRM address is subscribed to the SNS topic.
            <ol style="margin:6px 0 0 18px;padding:0;">
                <li>AWS console → SNS → Topics → <b><?php echo esc(basename(str_replace(':', '/', $ev['sns'] ?? $topic ?: 'sia-ses-events'))); ?></b> → Create subscription</li>
                <li>Protocol <b>HTTPS</b>, Endpoint <code><?php echo esc($webhook); ?></code> → Create</li>
                <li>The CRM confirms it by itself within a minute — the status in AWS becomes <b>Confirmed</b>. Then send a test newsletter.</li>
            </ol>
            <span class="nl-muted">(The live .env needs nl.ses.sns_topic_arn = the same topic ARN, or the CRM refuses the events.)</span>
        </div>
    <?php endif; ?>
    <p class="nl-muted" style="font-size:12px;margin:10px 0 0;">Checked <?php echo esc($fmt($h['checked_at'] ?? null)); ?> (kept for 10 minutes — Refresh to read again).</p>
</div>
<?php endif; ?>
<?php echo view('send_news_latter/partials/bottom', ['extraJs' => '']); ?>
