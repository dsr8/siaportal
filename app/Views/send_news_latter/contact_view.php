<?php
use App\Models\send_news_latter\Nl_contact_model;
echo view('send_news_latter/partials/top', ['title' => 'Contact', 'active' => 'contacts']);
$c = $contact;
$fmt = static fn ($d) => $d ? date('d M Y H:i', strtotime($d)) : '–';
$rowsInfo = [
    'Email' => $c['email'], 'First name' => $c['first_name'], 'Last name' => $c['last_name'], 'Phone' => $c['phone'],
    'Country' => $c['country'], 'City' => $c['city'], 'Source' => $c['source'],
    'CRM prospect ID' => $c['prospect_id'], 'Added' => $fmt($c['insert_on']), 'Details last modified' => $fmt($c['update_on']),
];
$rowsStatus = [
    'Consent' => $c['consent_status'] . ($c['consent_source'] ? ' (' . $c['consent_source'] . ')' : ''),
    'Consent date' => $fmt($c['consent_at']), 'Confirmed date' => $fmt($c['confirmed_at']),
    'Unsubscribed' => $fmt($c['unsubscribed_at']) . ($c['unsubscribe_reason'] ? ' – ' . $c['unsubscribe_reason'] : ''),
    'Hard bounce' => $fmt($c['hard_bounce_at']) . ($c['hard_bounce_reason'] ? ' – ' . $c['hard_bounce_reason'] : ''),
    'Soft bounces' => (int) $c['soft_bounce_count'] . ($c['last_soft_bounce_at'] ? ' (last ' . $fmt($c['last_soft_bounce_at']) . ($c['last_soft_bounce_reason'] ? ': ' . $c['last_soft_bounce_reason'] : '') . ')' : ''),
    'Spam complaint' => $fmt($c['complaint_at']),
    'Blocked' => $c['blocked_at'] ? $fmt($c['blocked_at']) . ' – ' . $c['block_reason'] : '–',
];
?>
<div class="nl-head">
    <div>
        <h1><?php echo esc($c['email']); ?></h1>
        <p><span class="nl-badge nl-st-<?php echo esc($c['status']); ?>"><?php echo esc(Nl_contact_model::STATUSES[$c['status']] ?? $c['status']); ?></span>
           <?php foreach ($groups as $g): ?> <span class="nl-badge nl-badge-plain nl-st-group"><?php echo esc($g['name']); ?></span><?php endforeach; ?></p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo base_url('send_news_latter/contacts'); ?>">Back to contacts</a>
        <a class="nl-btn nl-btn-primary" href="<?php echo base_url('send_news_latter/contacts/edit/' . $c['id']); ?>"><i class="fas fa-pen"></i> Edit</a>
    </div>
</div>

<div class="row">
    <div class="col-md-6">
        <div class="nl-card">
            <h3>Details</h3>
            <table class="nl-table">
                <?php foreach ($rowsInfo as $k => $v): ?>
                    <tr><td class="nl-muted" style="width:40%;"><?php echo esc($k); ?></td><td><?php echo esc((string) ($v ?? '')) ?: '–'; ?></td></tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>
    <div class="col-md-6">
        <div class="nl-card">
            <h3>Subscription status and events</h3>
            <table class="nl-table">
                <?php foreach ($rowsStatus as $k => $v): ?>
                    <tr><td class="nl-muted" style="width:40%;"><?php echo esc($k); ?></td><td><?php echo esc((string) $v); ?></td></tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>
</div>

<div class="nl-card">
    <h3>Subscription history</h3>
    <?php if (empty($history)): ?>
        <p class="nl-muted">No history yet.</p>
    <?php else: ?>
        <div class="nl-table-wrap" style="border:none;">
        <table class="nl-table">
            <tr><th>Date</th><th>Event</th><th>Status</th><th>Detail</th><th>Source</th></tr>
            <?php foreach ($history as $h): ?>
                <tr>
                    <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($h['insert_on'])); ?></td>
                    <td><?php echo esc(ucfirst($h['event'])); ?></td>
                    <td><?php if ($h['old_status'] || $h['new_status']): ?>
                        <?php echo esc(Nl_contact_model::STATUSES[$h['old_status']] ?? ($h['old_status'] ?: '–')); ?> &rarr;
                        <?php echo esc(Nl_contact_model::STATUSES[$h['new_status']] ?? ($h['new_status'] ?: '–')); ?>
                    <?php else: ?>–<?php endif; ?></td>
                    <td><?php echo esc($h['detail'] ?? ''); ?></td>
                    <td class="nl-muted"><?php echo esc($h['source'] ?? ''); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
        </div>
    <?php endif; ?>
</div>

<div class="nl-card">
    <h3>Campaign activity</h3>
    <div class="nl-coming">Sends, opens, clicks and bounces for this contact will show here once campaign sending (Phase 3) is built.</div>
</div>
<?php echo view('send_news_latter/partials/bottom'); ?>
