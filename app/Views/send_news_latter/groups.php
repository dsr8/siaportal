<?php
echo view('send_news_latter/partials/top', ['title' => 'Newsletter Lists', 'active' => 'groups']);
?>
<div class="nl-head">
    <div>
        <h1>Lists</h1>
        <p>Make as many lists as you need (Client, Agent, Student …). An email can be in many lists, but only once in each list.</p>
    </div>
    <div class="nl-actions">
        <a class="nl-btn nl-btn-primary" href="<?php echo base_url('newsletter/imports'); ?>"><i class="fas fa-upload"></i> Upload emails</a>
    </div>
</div>

<div class="row">
    <div class="col-md-4">
        <form class="nl-card" method="post" action="<?php echo base_url('newsletter/groups/save'); ?>" id="nlGroupForm">
            <h3 id="nlGroupFormTitle">New list</h3>
            <input type="hidden" name="id" value="">
            <div style="margin-bottom:12px;"><label>List name *</label><input type="text" name="name" required maxlength="150" placeholder="e.g. Client, Agent, Student"></div>
            <div style="margin-bottom:12px;"><label>Description</label><textarea name="description" rows="2" maxlength="255"></textarea></div>
            <button class="nl-btn nl-btn-primary" type="submit"><i class="fas fa-save"></i> Save list</button>
            <button class="nl-btn" type="button" id="nlGroupReset" style="display:none;">Cancel edit</button>
        </form>
    </div>
    <div class="col-md-8">
        <div class="nl-table-wrap">
            <table class="nl-table">
                <thead><tr><th>List</th><th>Subscribed</th><th>Total emails</th><th></th></tr></thead>
                <tbody>
                <?php if (empty($groups)): ?>
                    <tr><td colspan="4" class="nl-muted" style="text-align:center;padding:24px;">No lists yet. Create your first list on the left.</td></tr>
                <?php endif; ?>
                <?php foreach ($groups as $g): ?>
                    <tr>
                        <td><a href="<?php echo base_url('newsletter/contacts?group_id=' . $g['id']); ?>" style="font-weight:600;"><?php echo esc($g['name']); ?></a>
                            <?php if (!empty($g['is_default'])): ?><span class="nl-badge nl-st-subscribed" style="margin-left:6px;" title="Pre-selected for Contact Sync and when sending a newsletter">Default</span><?php endif; ?>
                            <?php if ($g['description']): ?><div class="nl-muted"><?php echo esc($g['description']); ?></div><?php endif; ?></td>
                        <td><?php echo number_format((int) $g['subscribed']); ?></td>
                        <td><?php echo number_format((int) $g['total']); ?></td>
                        <td style="white-space:nowrap;text-align:right;">
                            <a class="nl-btn nl-btn-sm nl-btn-outline" href="<?php echo base_url('newsletter/imports?group_id=' . $g['id']); ?>" title="Add emails to this list"><i class="fas fa-plus"></i> Add emails</a>
                            <a class="nl-btn nl-btn-sm" href="<?php echo base_url('newsletter/contacts?group_id=' . $g['id']); ?>" title="View emails"><i class="fas fa-eye"></i></a>
                            <a class="nl-btn nl-btn-sm" href="<?php echo base_url('newsletter/groups/duplicates/' . $g['id']); ?>" title="Emails tried again (duplicates)"><i class="fas fa-copy"></i> Duplicates</a>
                            <a class="nl-btn nl-btn-sm" href="<?php echo base_url('newsletter/imports/history?list=' . $g['id']); ?>" title="Report of every upload into this list"><i class="fas fa-file-alt"></i> Upload reports</a>
                            <?php if (empty($g['is_default'])): ?>
                            <form method="post" action="<?php echo base_url('newsletter/groups/set_default/' . $g['id']); ?>" style="display:inline;"
                                  data-confirm="Make &quot;<?php echo esc($g['name']); ?>&quot; the default list? It will be pre-selected for Contact Sync and when sending a newsletter.">
                                <button class="nl-btn nl-btn-sm" type="submit" title="Make this the default list"><i class="fas fa-star"></i> Make default</button>
                            </form>
                            <?php endif; ?>
                            <button type="button" class="nl-btn nl-btn-sm nl-group-edit" title="Rename"
                                data-id="<?php echo (int) $g['id']; ?>" data-name="<?php echo esc($g['name']); ?>" data-desc="<?php echo esc($g['description'] ?? ''); ?>"><i class="fas fa-pen"></i></button>
                            <form method="post" action="<?php echo base_url('newsletter/groups/delete/' . $g['id']); ?>" style="display:inline;"
                                  data-confirm="Delete list &quot;<?php echo esc($g['name']); ?>&quot;? The emails stay in Contacts and in other lists.">
                                <button class="nl-btn nl-btn-sm" type="submit" title="Delete" style="color:#F15B62;"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
$extraJs = <<<'JS'
<script>
    var $gf = $('#nlGroupForm');
    $('.nl-group-edit').on('click', function () {
        $gf.find('[name=id]').val(this.dataset.id);
        $gf.find('[name=name]').val(this.dataset.name).focus();
        $gf.find('[name=description]').val(this.dataset.desc);
        $('#nlGroupFormTitle').text('Edit list');
        $('#nlGroupReset').show();
    });
    $('#nlGroupReset').on('click', function () {
        $gf[0].reset();
        $gf.find('[name=id]').val('');
        $('#nlGroupFormTitle').text('New list');
        $(this).hide();
    });
</script>
JS;
echo view('send_news_latter/partials/bottom', ['extraJs' => $extraJs]);
?>
