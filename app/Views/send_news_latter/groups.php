<?php
echo view('send_news_latter/partials/top', ['title' => 'Newsletter Groups', 'active' => 'groups']);
?>
<div class="nl-head">
    <div>
        <h1>Groups</h1>
        <p>Use groups to choose who receives a newsletter. A contact can be in many groups.</p>
    </div>
</div>

<div class="row">
    <div class="col-md-4">
        <form class="nl-card" method="post" action="<?php echo base_url('send_news_latter/groups/save'); ?>" id="nlGroupForm">
            <h3 id="nlGroupFormTitle">New group</h3>
            <input type="hidden" name="id" value="">
            <div style="margin-bottom:12px;"><label>Name *</label><input type="text" name="name" required maxlength="150"></div>
            <div style="margin-bottom:12px;"><label>Description</label><textarea name="description" rows="2" maxlength="255"></textarea></div>
            <button class="nl-btn nl-btn-primary" type="submit"><i class="fas fa-save"></i> Save group</button>
            <button class="nl-btn" type="button" id="nlGroupReset" style="display:none;">Cancel edit</button>
        </form>
    </div>
    <div class="col-md-8">
        <div class="nl-table-wrap">
            <table class="nl-table">
                <thead><tr><th>Group</th><th>Subscribed</th><th>Total contacts</th><th></th></tr></thead>
                <tbody>
                <?php if (empty($groups)): ?>
                    <tr><td colspan="4" class="nl-muted" style="text-align:center;padding:24px;">No groups yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($groups as $g): ?>
                    <tr>
                        <td><a href="<?php echo base_url('send_news_latter/contacts?group_id=' . $g['id']); ?>" style="font-weight:600;"><?php echo esc($g['name']); ?></a>
                            <?php if ($g['description']): ?><div class="nl-muted"><?php echo esc($g['description']); ?></div><?php endif; ?></td>
                        <td><?php echo number_format((int) $g['subscribed']); ?></td>
                        <td><?php echo number_format((int) $g['total']); ?></td>
                        <td style="white-space:nowrap;text-align:right;">
                            <button type="button" class="nl-btn nl-btn-sm nl-group-edit" title="Edit"
                                data-id="<?php echo (int) $g['id']; ?>" data-name="<?php echo esc($g['name']); ?>" data-desc="<?php echo esc($g['description'] ?? ''); ?>"><i class="fas fa-pen"></i></button>
                            <form method="post" action="<?php echo base_url('send_news_latter/groups/delete/' . $g['id']); ?>" style="display:inline;"
                                  data-confirm="Delete group &quot;<?php echo esc($g['name']); ?>&quot;? Its contacts will be kept.">
                                <button class="nl-btn nl-btn-sm" type="submit" title="Delete" style="color:#e23b3b;"><i class="fas fa-trash"></i></button>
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
        $('#nlGroupFormTitle').text('Edit group');
        $('#nlGroupReset').show();
    });
    $('#nlGroupReset').on('click', function () {
        $gf[0].reset();
        $gf.find('[name=id]').val('');
        $('#nlGroupFormTitle').text('New group');
        $(this).hide();
    });
</script>
JS;
echo view('send_news_latter/partials/bottom', ['extraJs' => $extraJs]);
?>
