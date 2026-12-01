<?php
use App\Models\send_news_latter\Nl_contact_model;
echo view('send_news_latter/partials/top', ['title' => 'Send Newsletter', 'active' => 'dashboard']);
?>
<div class="nl-head">
    <div>
        <h1>Send Newsletter</h1>
        <p>Contacts, imports and newsletter sending in one place.</p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo base_url('newsletter/campaigns/add'); ?>"><i class="fas fa-pen"></i> Write newsletter</a>
        <a class="nl-btn" href="<?php echo base_url('newsletter/imports'); ?>"><i class="fas fa-file-import"></i> Import contacts</a>
        <a class="nl-btn nl-btn-primary" href="<?php echo base_url('newsletter/contacts/add'); ?>"><i class="fas fa-plus"></i> Add contact</a>
    </div>
</div>

<div class="nl-stats">
    <?php $icons = ['subscribed' => 'check', 'pending' => 'clock', 'not_subscribed' => 'user', 'unsubscribed' => 'minus', 'hard_bounced' => 'x', 'complained' => 'alert']; ?>
    <?php foreach ($icons as $st => $ic): if ($st === 'pending' && empty($counts['pending'])) { continue; } // website subscribe is direct now — no Pending ?>
        <a class="nl-stat nl-bd-<?php echo $st; ?>" href="<?php echo base_url('newsletter/contacts?status=' . $st); ?>">
            <div class="ic"><?php echo nl_icon($ic); ?></div>
            <div><div class="v"><?php echo number_format($counts[$st]); ?></div>
            <div class="l"><?php echo esc(Nl_contact_model::STATUSES[$st]); ?></div></div>
        </a>
    <?php endforeach; ?>
    <a class="nl-stat nl-bd-total" href="<?php echo base_url('newsletter/contacts'); ?>">
        <div class="ic"><?php echo nl_icon('users'); ?></div>
        <div><div class="v"><?php echo number_format($counts['total']); ?></div>
        <div class="l">Total contacts</div></div>
    </a>
</div>

<style>
    .nl-card-hd { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 6px; }
    .nl-card-hd h3 { margin: 0; }
    .nl-card-hd a, .nl-card-ft a { color: #F15B62; font-weight: 700; font-size: 13.5px; }
    .nl-card-ft { text-align: center; border-top: 1px solid #f1f2f4; margin: 4px -20px -18px; padding: 14px; }
    .nl-camp { display: grid; grid-template-columns: minmax(0, 1fr) repeat(6, 92px) 30px; gap: 10px; align-items: center; padding: 14px 16px; margin-top: 10px;
               border: 1px solid #eef0f2; border-radius: 12px; color: #1f2430 !important; transition: box-shadow .15s ease, border-color .15s ease; }
    .nl-camp:hover { border-color: #d8dce1; box-shadow: 0 6px 16px rgba(20,20,43,0.07); }
    .nl-camp .nm { font-weight: 700; font-size: 14px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .nl-camp .mt { font-size: 12px; color: #9aa0aa; margin-top: 3px; }
    .nl-camp .mt b { color: #6b7280; font-weight: 700; margin-right: 6px; }
    .nl-camp .dot { display: inline-block; width: 7px; height: 7px; border-radius: 50%; margin-right: 6px; vertical-align: 1px; }
    .nl-camp .k { font-size: 11px; color: #9aa0aa; font-weight: 600; }
    .nl-camp .n { font-size: 15px; font-weight: 800; margin-top: 2px; }
    .nl-camp .p { font-size: 11.5px; color: #6b7280; }
    .nl-camp .bounced .n { color: #d63c45; } .nl-camp .complained .n { color: #b9560f; } .nl-camp .unsubscribed .n { color: #7d3c98; }
    .nl-camp .go { color: #9aa0aa; text-align: right; }
    .nl-camp:hover .go { color: #F15B62; }
    @media (max-width: 991px) { .nl-camp { grid-template-columns: repeat(3, 1fr); } .nl-camp > div:first-child { grid-column: 1 / -1; } .nl-camp .go { display: none; } }
    @media (max-width: 576px) {
        .nl-card-hd { flex-wrap: wrap; align-items: flex-start; }
        .nl-card-ft { margin: 4px -14px -14px; }
        .nl-camp { gap: 8px; padding: 12px; }
        .nl-camp .nm { white-space: normal; word-break: break-word; }
        .nl-camp .n { font-size: 14px; }
    }
</style>

<div class="row">
    <div class="col-md-12">
        <div class="nl-card">
            <div class="nl-card-hd">
                <h3>Your last campaigns</h3>
                <span>
                    <a href="<?php echo base_url('newsletter/campaigns?status=draft'); ?>" class="nl-muted" style="color:#6b7280;margin-right:12px;"><?php echo number_format($campCounts['draft'] ?? 0); ?> draft<?php echo ($campCounts['draft'] ?? 0) === 1 ? '' : 's'; ?> · <?php echo number_format($campCounts['scheduled'] ?? 0); ?> scheduled</a>
                    <a href="<?php echo base_url('newsletter/campaigns/add'); ?>">+ New newsletter</a>
                </span>
            </div>
            <?php if (empty($campaigns)): ?>
                <p class="nl-coming" style="margin:10px 0 0;">No newsletters sent yet. Sent newsletters will show here with recipients, opens, clicks, bounces and unsubscribes.</p>
            <?php else: ?>
                <?php
                // Same look as Brevo's campaign list: count on top, % of recipients below.
                $stDot = ['sent' => '#79B63C', 'sending' => '#2563c9', 'paused' => '#F5B51B', 'scheduled' => '#9aa0aa', 'cancelled' => '#d63c45'];
                $cols  = ['opened' => 'Opens', 'clicked' => 'Clicks', 'bounced' => 'Bounced', 'unsubscribed' => 'Unsubscribed', 'complained' => 'Spam'];
                ?>
                <?php foreach ($campaigns as $c):
                    $n    = $c['n'];
                    $base = max($n['sent'], 0);
                    $when = $c['sent_at'] ?: $c['send_started_at'];
                    $st   = $c['status'];
                    $stLabel = \App\Models\send_news_latter\Nl_campaign_model::STATUSES[$st] ?? ucfirst($st);
                    $report  = base_url('newsletter/reports/campaign/' . (int) $c['id']);
                ?>
                    <a class="nl-camp" href="<?php echo $report; ?>" title="Open the full report">
                        <div>
                            <div class="nm" title="<?php echo esc($c['name']); ?>"><?php echo esc($c['name']); ?></div>
                            <div class="mt"><span class="dot" style="background:<?php echo $stDot[$st] ?? '#9aa0aa'; ?>;"></span><b><?php echo esc($stLabel); ?></b>
                                <?php if ($when): ?><?php echo $st === 'sent' ? 'Sent on' : 'Started'; ?> <?php echo esc(date('M d, Y h:i A', strtotime($when))); ?><?php endif; ?></div>
                            <div class="mt">#<?php echo (int) $c['id']; ?></div>
                        </div>
                        <div><div class="k">Recipients</div><div class="n"><?php echo number_format($base); ?></div><div class="p"><?php echo $base ? '100%' : '–'; ?></div></div>
                        <?php foreach ($cols as $key => $label): $v = (int) $n[$key]; ?>
                            <div class="<?php echo $key; ?>"><div class="k"><?php echo $label; ?></div>
                                <div class="n"><?php echo $base ? number_format($v) : '–'; ?></div>
                                <div class="p"><?php echo $base ? rtrim(rtrim(number_format($v * 100 / $base, 2), '0'), '.') . '%' : '–'; ?></div></div>
                        <?php endforeach; ?>
                        <div class="go"><i class="fas fa-chart-line"></i></div>
                    </a>
                <?php endforeach; ?>
                <div class="nl-card-ft" style="margin-top:6px;"><a href="<?php echo base_url('newsletter/reports'); ?>">All newsletter reports</a></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php echo view('send_news_latter/partials/bottom'); ?>
