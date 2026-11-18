<?php
use App\Models\send_news_latter\Nl_contact_model;
$isEdit = !empty($contact);
echo view('send_news_latter/partials/top', ['title' => $isEdit ? 'Edit Contact' : 'Add Contact', 'active' => 'contacts']);

$val = static function (string $f) use ($contact) {
    $old = old($f);
    return $old !== null ? $old : ($contact[$f] ?? '');
};
$locked = $isEdit && in_array($contact['status'], ['hard_bounced', 'complained'], true);
$curStatus = $val('status') ?: 'not_subscribed';
$oldGroups = old('groups');
$checked = is_array($oldGroups) ? array_map('intval', $oldGroups) : $groupIds;
?>
<div class="nl-head">
    <div>
        <h1><?php echo $isEdit ? 'Edit contact' : 'Add contact'; ?></h1>
        <p><?php echo $isEdit ? esc($contact['email']) : 'Manually add one contact. No email is sent.'; ?></p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn" href="<?php echo base_url($isEdit ? 'send_news_latter/contacts/view/' . $contact['id'] : 'send_news_latter/contacts'); ?>">Cancel</a>
    </div>
</div>

<form class="nl-card" method="post" action="<?php echo base_url('send_news_latter/contacts/save'); ?>">
    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?php echo (int) $contact['id']; ?>"><?php endif; ?>
    <div class="form-row">
        <div><label>Email *</label><input type="email" name="email" required maxlength="191" value="<?php echo esc($val('email')); ?>"></div>
        <div><label>First name</label><input type="text" name="first_name" maxlength="100" value="<?php echo esc($val('first_name')); ?>"></div>
        <div><label>Last name</label><input type="text" name="last_name" maxlength="100" value="<?php echo esc($val('last_name')); ?>"></div>
    </div>
    <div class="form-row">
        <div><label>Phone</label><input type="text" name="phone" maxlength="40" value="<?php echo esc($val('phone')); ?>"></div>
        <div><label>Country</label><input type="text" name="country" maxlength="100" value="<?php echo esc($val('country')); ?>"></div>
        <div><label>City</label><input type="text" name="city" maxlength="100" value="<?php echo esc($val('city')); ?>"></div>
    </div>
    <div class="form-row">
        <div><label>Source</label><input type="text" name="source" maxlength="100" placeholder="manual" value="<?php echo esc($val('source')); ?>"></div>
        <div>
            <label>Status</label>
            <?php if ($locked): ?>
                <div style="padding-top:6px;"><span class="nl-badge nl-st-<?php echo esc($contact['status']); ?>"><?php echo esc(Nl_contact_model::STATUSES[$contact['status']]); ?></span></div>
                <div class="nl-muted" style="margin-top:4px;">Blocked contacts cannot be reactivated by hand.</div>
            <?php else: ?>
                <select name="status">
                    <?php foreach (($isEdit && $contact['status'] === 'unsubscribed' ? ['unsubscribed', 'not_subscribed'] : ['subscribed', 'not_subscribed', 'unsubscribed']) as $st): ?>
                        <option value="<?php echo $st; ?>" <?php echo $curStatus === $st ? 'selected' : ''; ?>><?php echo esc(Nl_contact_model::STATUSES[$st]); ?></option>
                    <?php endforeach; ?>
                    <?php if ($curStatus === 'pending'): ?><option value="pending" selected>Pending</option><?php endif; ?>
                </select>
                <div class="nl-muted" style="margin-top:4px;"><?php echo $isEdit && $contact['status'] === 'unsubscribed'
                    ? 'This person unsubscribed. Only a fresh signup that they confirm can subscribe them again.'
                    : 'Choose Subscribed only if this person has agreed to receive newsletters.'; ?></div>
            <?php endif; ?>
        </div>
    </div>

    <label>Groups</label>
    <?php if (empty($groups)): ?>
        <p class="nl-muted">No groups yet. <a href="<?php echo base_url('send_news_latter/groups'); ?>">Create groups</a> first.</p>
    <?php else: ?>
        <div style="display:flex;flex-wrap:wrap;gap:8px 18px;margin-bottom:16px;">
            <?php foreach ($groups as $g): ?>
                <label style="font-weight:500;display:flex;gap:6px;align-items:center;">
                    <input type="checkbox" name="groups[]" value="<?php echo (int) $g['id']; ?>" <?php echo in_array((int) $g['id'], $checked, true) ? 'checked' : ''; ?>>
                    <?php echo esc($g['name']); ?>
                </label>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <button class="nl-btn nl-btn-primary" type="submit"><i class="fas fa-save"></i> Save contact</button>
</form>
<?php echo view('send_news_latter/partials/bottom'); ?>
