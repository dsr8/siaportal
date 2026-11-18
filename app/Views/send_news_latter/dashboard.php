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
        <a class="nl-btn" href="<?php echo base_url('send_news_latter/imports'); ?>"><i class="fas fa-file-import"></i> Import contacts</a>
        <a class="nl-btn nl-btn-primary" href="<?php echo base_url('send_news_latter/contacts/add'); ?>"><i class="fas fa-plus"></i> Add contact</a>
    </div>
</div>

<div class="nl-stats">
    <?php $icons = ['subscribed' => 'check', 'pending' => 'clock', 'not_subscribed' => 'user', 'unsubscribed' => 'minus', 'hard_bounced' => 'x', 'complained' => 'alert']; ?>
    <?php foreach ($icons as $st => $ic): ?>
        <a class="nl-stat nl-bd-<?php echo $st; ?>" href="<?php echo base_url('send_news_latter/contacts?status=' . $st); ?>">
            <div class="ic"><?php echo nl_icon($ic); ?></div>
            <div><div class="v"><?php echo number_format($counts[$st]); ?></div>
            <div class="l"><?php echo esc(Nl_contact_model::STATUSES[$st]); ?></div></div>
        </a>
    <?php endforeach; ?>
    <a class="nl-stat nl-bd-total" href="<?php echo base_url('send_news_latter/contacts'); ?>">
        <div class="ic"><?php echo nl_icon('users'); ?></div>
        <div><div class="v"><?php echo number_format($counts['total']); ?></div>
        <div class="l">Total contacts</div></div>
    </a>
</div>

<style>
    .nl-card-hd { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 6px; }
    .nl-card-hd h3 { margin: 0; }
    .nl-card-hd a, .nl-card-ft a { color: #e23b3b; font-weight: 700; font-size: 13.5px; }
    .nl-card-ft { text-align: center; border-top: 1px solid #f1f2f4; margin: 4px -20px -18px; padding: 14px; }
    .nl-camp { display: grid; grid-template-columns: minmax(0, 1fr) 80px 80px 90px; gap: 12px; align-items: center; padding: 14px 0; border-bottom: 1px solid #f1f2f4; }
    .nl-camp:last-of-type { border-bottom: none; }
    .nl-camp .nm { font-weight: 700; font-size: 14px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .nl-camp .mt { font-size: 12px; color: #9aa0aa; margin-top: 3px; }
    .nl-camp .k { font-size: 11.5px; color: #6b7280; }
    .nl-camp .n { font-size: 16px; font-weight: 800; }
    .nl-kpi { border: 1px solid #eef0f2; border-radius: 12px; padding: 18px 20px; display: flex; justify-content: space-between; align-items: center; margin-top: 12px; }
    .nl-kpi .v { font-size: 24px; font-weight: 800; line-height: 1.1; }
    .nl-kpi .l { font-size: 13px; color: #6b7280; font-weight: 600; margin-top: 4px; }
    .nl-kpi .ic { width: 46px; height: 46px; border-radius: 11px; display: flex; align-items: center; justify-content: center; background: #f3f4f6; color: #1f2430; }
    .nl-kpi .ic svg { width: 22px; height: 22px; }
    .nl-kpi.green .ic { background: #e6f9ee; color: #1e9e57; }
    .nl-act { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .nl-act .v { font-size: 26px; font-weight: 800; line-height: 1.1; }
    .nl-act .l { font-size: 13px; color: #6b7280; font-weight: 600; margin-top: 4px; }
    .nl-bars { display: flex; align-items: flex-end; gap: 6px; height: 70px; margin: 16px 0 4px; }
    .nl-bars div { flex: 1; text-align: center; font-size: 10.5px; color: #9aa0aa; }
    .nl-bars span { display: block; background: #e23b3b; opacity: .8; border-radius: 4px 4px 0 0; min-height: 2px; margin-bottom: 4px; }
    .nl-mini { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 14px; }
    .nl-mini div { background: #f8f9fb; border-radius: 10px; padding: 10px 12px; }
    .nl-mini b { display: block; font-size: 16px; }
    .nl-mini small { color: #6b7280; font-size: 11.5px; font-weight: 600; }
    .nl-quota { margin-top: 14px; font-size: 12.5px; color: #6b7280; }
    .nl-quota .bar { height: 6px; background: #eef0f2; border-radius: 4px; margin: 6px 0 4px; overflow: hidden; }
    .nl-quota .bar span { display: block; height: 100%; background: #2f80ed; }
    @media (max-width: 600px) { .nl-camp { grid-template-columns: 1fr 1fr 1fr; } .nl-camp > div:first-child { grid-column: 1 / -1; } }
</style>

<div class="row">
    <div class="col-md-7">
        <div class="nl-card">
            <div class="nl-card-hd">
                <h3>Your last campaigns</h3>
                <span class="nl-muted">Create a campaign — coming in Phase 3</span>
            </div>
            <?php if (empty($campaigns)): ?>
                <p class="nl-coming" style="margin:10px 0 0;">No campaigns sent yet. Sent campaigns will show here with their open, click and conversion rates.</p>
            <?php else: ?>
                <?php foreach ($campaigns as $c): ?>
                    <div class="nl-camp">
                        <div>
                            <div class="nm" title="<?php echo esc($c['name']); ?>"><?php echo esc($c['name']); ?></div>
                            <div class="mt">#<?php echo (int) $c['id']; ?> &bull; Sent on <?php echo esc(date('M d, Y \a\t h:i A', strtotime($c['sent_at']))); ?>
                                &nbsp;<span class="nl-badge nl-st-subscribed">Sent</span></div>
                        </div>
                        <div><div class="k">Open rate</div><div class="n"><?php echo number_format($c['open_rate'], 2); ?>%</div></div>
                        <div><div class="k">Click rate</div><div class="n"><?php echo number_format($c['click_rate'], 2); ?>%</div></div>
                        <div><div class="k">Conversions</div><div class="n"><?php echo number_format((int) $c['conversions']); ?></div></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="nl-card">
            <div class="nl-card-hd">
                <h3>Your automation and transactional emails activity</h3>
                <?php if (!empty($ses['configured'])): ?>
                    <a href="<?php echo base_url('send_news_latter/dashboard?refresh=1'); ?>" title="Fetch fresh numbers from Amazon SES"><i class="fas fa-sync-alt"></i> Refresh</a>
                <?php endif; ?>
            </div>
            <?php if (empty($ses['configured'])): ?>
                <p class="nl-coming" style="margin:10px 0 0;">Amazon SES is not connected yet. Add <b>nl.ses.region</b>, <b>nl.ses.key</b> and <b>nl.ses.secret</b> to the <b>.env</b> file
                    (IAM user with <b>ses:GetSendStatistics</b> and <b>ses:GetSendQuota</b>) to see emails sent through SES.</p>
            <?php elseif (!empty($ses['error'])): ?>
                <div class="nl-flash nl-flash-error" style="margin:10px 0 0;">&#9888;&#65039; <?php echo esc($ses['error']); ?></div>
            <?php else: ?>
                <?php $maxDay = max(1, max($ses['daily'])); $s7 = max(1, $ses['sent_7d']); ?>
                <div class="nl-act" style="margin-top:10px;">
                    <div>
                        <div class="v"><?php echo number_format($ses['sent_7d']); ?></div>
                        <div class="l">Emails sent last 7 days</div>
                    </div>
                    <div class="nl-kpi" style="margin:0;border:none;padding:0;"><div class="ic"><?php echo nl_icon('mail'); ?></div></div>
                </div>
                <div class="nl-bars">
                    <?php foreach ($ses['daily'] as $d => $n): ?>
                        <div title="<?php echo esc(date('d M', strtotime($d)) . ': ' . number_format($n)); ?>">
                            <span style="height:<?php echo round($n * 52 / $maxDay); ?>px"></span><?php echo esc(date('D', strtotime($d))); ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="nl-mini">
                    <div><b style="color:#e74c3c;"><?php echo number_format($ses['bounces_7d']); ?></b><small>Bounces (<?php echo number_format($ses['bounces_7d'] * 100 / $s7, 2); ?>%)</small></div>
                    <div><b style="color:#e67e22;"><?php echo number_format($ses['complaints_7d']); ?></b><small>Complaints (<?php echo number_format($ses['complaints_7d'] * 100 / $s7, 3); ?>%)</small></div>
                    <div><b style="color:#6b7280;"><?php echo number_format($ses['rejects_7d']); ?></b><small>Rejected</small></div>
                </div>
                <?php if ($ses['max_24h'] > 0): ?>
                    <div class="nl-quota">
                        SES sending quota (last 24 hours)
                        <div class="bar"><span style="width:<?php echo min(100, round($ses['sent_24h'] * 100 / $ses['max_24h'], 1)); ?>%"></span></div>
                        <b><?php echo number_format($ses['max_24h'] - $ses['sent_24h']); ?></b> left out of <?php echo number_format($ses['max_24h']); ?>
                        &middot; max <?php echo rtrim(rtrim(number_format($ses['max_rate'], 2), '0'), '.'); ?> emails/sec
                    </div>
                <?php endif; ?>
                <p class="nl-muted" style="margin:10px 0 0;">All mail sent through this Amazon SES account. Updated <?php echo esc(date('d M Y h:i A', strtotime($ses['checked_at']))); ?>.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-md-5">
        <div class="nl-card">
            <div class="nl-card-hd">
                <h3>Your contacts</h3>
                <a href="<?php echo base_url('send_news_latter/contacts/add'); ?>">Add contact</a>
            </div>
            <a class="nl-kpi" href="<?php echo base_url('send_news_latter/contacts'); ?>" style="color:inherit;">
                <div><div class="v"><?php echo number_format($counts['total']); ?></div><div class="l">Total contacts</div></div>
                <div class="ic"><?php echo nl_icon('users'); ?></div>
            </a>
            <div class="nl-kpi green">
                <div><div class="v"><?php echo number_format($new30); ?></div><div class="l">New contacts over the last 30 days</div></div>
                <div class="ic"><?php echo nl_icon('plus'); ?></div>
            </div>
            <div class="nl-card-ft" style="margin-top:16px;"><a href="<?php echo base_url('send_news_latter/contacts'); ?>">Go to Contacts</a></div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-6">
        <div class="nl-card">
            <h3>Recent imports</h3>
            <?php if (empty($imports)): ?>
                <p class="nl-muted">No imports yet.</p>
            <?php else: ?>
                <table class="nl-table">
                    <tr><th>File</th><th>Added</th><th>Updated</th><th>Skipped</th><th>Date</th></tr>
                    <?php foreach ($imports as $im): ?>
                        <tr>
                            <td><a href="<?php echo base_url('send_news_latter/imports/result/' . $im['id']); ?>"><?php echo esc($im['file_name']); ?></a>
                                <div class="nl-muted"><?php echo ['suppression' => 'Suppression', 'sync' => 'CRM sync'][$im['import_type']] ?? 'Contacts'; ?></div></td>
                            <td><?php echo number_format($im['added']); ?></td>
                            <td><?php echo number_format($im['updated']); ?></td>
                            <td><?php echo number_format($im['duplicates'] + $im['invalid'] + $im['blocked']); ?></td>
                            <td class="nl-muted"><?php echo esc(date('d M Y H:i', strtotime($im['insert_on']))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-md-6">
        <div class="nl-card">
            <h3>Groups</h3>
            <?php if (empty($groups)): ?>
                <p class="nl-muted">No groups yet. <a href="<?php echo base_url('send_news_latter/groups'); ?>">Create one</a>.</p>
            <?php else: ?>
                <table class="nl-table">
                    <tr><th>Group</th><th>Subscribed</th><th>Total</th></tr>
                    <?php foreach (array_slice($groups, 0, 8) as $g): ?>
                        <tr>
                            <td><a href="<?php echo base_url('send_news_latter/contacts?group_id=' . $g['id']); ?>"><?php echo esc($g['name']); ?></a></td>
                            <td><?php echo number_format((int) $g['subscribed']); ?></td>
                            <td><?php echo number_format((int) $g['total']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        </div>

        <div class="nl-card">
            <h3>Contact sync</h3>
            <?php if ($sync['started'] === 0): ?>
                <p class="nl-muted" style="margin:0 0 10px;">Not started. Choose which CRM lists to sync.</p>
            <?php else: ?>
                <p style="margin:0 0 6px;font-size:13.5px;">Last successful sync: <b><?php echo $sync['last_success'] ? esc(date('d M Y H:i', strtotime($sync['last_success']))) : 'never'; ?></b></p>
                <p class="nl-muted" style="margin:0 0 10px;"><?php echo (int) $sync['started']; ?> of <?php echo (int) $sync['total']; ?> lists active
                    <?php if ($sync['errors']): ?> · <span style="color:#c0392b;font-weight:700;"><?php echo (int) $sync['errors']; ?> failing</span><?php endif; ?></p>
            <?php endif; ?>
            <a class="nl-btn nl-btn-sm" href="<?php echo base_url('send_news_latter/sync'); ?>">Open contact sync</a>
        </div>
    </div>
</div>
<?php echo view('send_news_latter/partials/bottom'); ?>
