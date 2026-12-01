<?php
echo view('send_news_latter/partials/top', ['title' => 'Reports', 'active' => 'reports']);
echo view('send_news_latter/partials/reports_nav', ['rp' => 'newsletters']);
$pct = static fn ($a, $b) => $b > 0 ? number_format(100 * $a / $b, 1) . '%' : '–';
$stLabel = ['sending' => 'Sending', 'paused' => 'Paused', 'sent' => 'Sent', 'cancelled' => 'Cancelled', 'scheduled' => 'Scheduled'];
?>
<div class="nl-head">
    <div>
        <h1>Newsletter reports</h1>
        <p>Numbers come from Amazon (delivered, bounced, spam reports, opened, clicked) and from our own unsubscribe links. Click a newsletter for the details and the people behind each number.</p>
    </div>
</div>

<?php if (!$lastEvent): ?>
    <div class="nl-card" style="border-left:4px solid #F5B51B;">
        <b>No report data from Amazon has arrived yet.</b>
        <span class="nl-muted">Delivered / bounce / open / click numbers appear once Amazon sends its events to the CRM. See
        <a href="<?php echo base_url('newsletter/reports/amazon'); ?>" style="color:#2563c9;font-weight:700;">Amazon account</a> for the check list.</span>
    </div>
<?php endif; ?>

<div class="nl-table-wrap">
    <table class="nl-table">
        <thead><tr><th>Newsletter</th><th>Sent</th><th>Delivered</th><th>Opened</th><th>Clicked</th><th>Bounced</th><th>Spam</th><th>Unsubscribed</th><th></th></tr></thead>
        <tbody>
        <?php if (empty($rows)): ?>
            <tr><td colspan="9" class="nl-muted" style="text-align:center;padding:30px;">No newsletter has been sent yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): $n = $r['n']; $u = base_url('newsletter/reports/campaign/' . (int) $r['id']); ?>
            <tr>
                <td style="min-width:220px;"><a href="<?php echo $u; ?>" style="color:#1f2430;font-weight:800;"><?php echo esc($r['name']); ?></a>
                    <div class="nl-muted"><?php echo esc($stLabel[$r['status']] ?? $r['status']); ?><?php echo $r['send_started_at'] ? ' · ' . esc(date('d M Y H:i', strtotime($r['send_started_at']))) : ''; ?></div></td>
                <td><a href="<?php echo $u; ?>?show=sent#people" style="font-weight:800;"><?php echo number_format($n['sent']); ?></a></td>
                <td><a href="<?php echo $u; ?>?show=delivered#people"><?php echo number_format($n['delivered']); ?></a><div class="nl-muted"><?php echo $pct($n['delivered'], $n['sent']); ?></div></td>
                <td><a href="<?php echo $u; ?>?show=opened#people"><?php echo number_format($n['opened']); ?></a><div class="nl-muted"><?php echo $pct($n['opened'], $n['delivered']); ?></div></td>
                <td><a href="<?php echo $u; ?>?show=clicked#people"><?php echo number_format($n['clicked']); ?></a><div class="nl-muted"><?php echo $pct($n['clicked'], $n['delivered']); ?></div></td>
                <td><a href="<?php echo $u; ?>?show=bounced#people" style="<?php echo $n['bounced'] ? 'color:#b42330;' : ''; ?>"><?php echo number_format($n['bounced']); ?></a><div class="nl-muted"><?php echo $pct($n['bounced'], $n['sent']); ?></div></td>
                <td><a href="<?php echo $u; ?>?show=complained#people" style="<?php echo $n['complained'] ? 'color:#b42330;' : ''; ?>"><?php echo number_format($n['complained']); ?></a></td>
                <td><a href="<?php echo $u; ?>?show=unsubscribed#people"><?php echo number_format($n['unsubscribed']); ?></a></td>
                <td><a class="nl-btn nl-btn-sm" href="<?php echo $u; ?>">Report</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="nl-muted" style="font-size:12.5px;">Open and click rates are counted on delivered emails. Opens are approximate: some email apps (for example Apple Mail) load images automatically, and some block them.</p>
<?php echo view('send_news_latter/partials/bottom', ['extraJs' => '']); ?>
