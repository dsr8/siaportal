<?php
echo view('send_news_latter/partials/top', ['title' => 'Import Result', 'active' => 'imports']);
$im = $import;
$skipped = (int) $im['duplicates'] + (int) $im['invalid'] + (int) $im['blocked'];
?>
<div class="nl-head">
    <div>
        <h1>Import #<?php echo (int) $im['id']; ?> result</h1>
        <p><?php echo esc($im['file_name']); ?> · <?php echo ['suppression' => 'Suppression list', 'sync' => 'CRM sync'][$im['import_type']] ?? 'Contacts'; ?>
           · <?php echo esc(date('d M Y H:i', strtotime($im['insert_on']))); ?>
           <?php if (!empty($im['group_name'])): ?> · group <b><?php echo esc($im['group_name']); ?></b><?php endif; ?></p>
    </div>
    <div class="nl-actions">
        <?php if ($skipped > 0): ?>
            <a class="nl-btn" href="<?php echo base_url('send_news_latter/imports/issues/' . $im['id']); ?>"><i class="fas fa-download"></i> Download skipped rows (<?php echo number_format($skipped); ?>)</a>
        <?php endif; ?>
        <a class="nl-btn nl-btn-primary" href="<?php echo base_url('send_news_latter/imports'); ?>">New import</a>
    </div>
</div>

<div class="nl-stats">
    <?php foreach ([
        ['total', 'file', $im['processed'], 'Processed'],
        ['subscribed', 'plus', $im['added'], 'Added'],
        ['pending', 'edit', $im['updated'], 'Updated'],
        ['not_subscribed', 'copy', $im['duplicates'], 'Duplicates skipped'],
        ['hard_bounced', 'x', $im['invalid'], 'Invalid'],
        ['complained', 'alert', $im['blocked'], 'Blocked (kept blocked)'],
    ] as [$cls, $ic, $val, $lbl]): ?>
        <div class="nl-stat nl-bd-<?php echo $cls; ?>">
            <div class="ic"><?php echo nl_icon($ic); ?></div>
            <div><div class="v"><?php echo number_format((int) $val); ?></div><div class="l"><?php echo esc($lbl); ?></div></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="nl-card">
    <h3>Skipped and error rows<?php echo $skipped > 50 ? ' (first 50)' : ''; ?></h3>
    <?php if (empty($issues)): ?>
        <p class="nl-muted">Nothing was skipped.</p>
    <?php else: ?>
    <div class="nl-table-wrap" style="border:none;">
        <table class="nl-table">
            <tr><th>Row</th><th>Email</th><th>Issue</th><th>Detail</th></tr>
            <?php foreach ($issues as $i): ?>
                <tr>
                    <td><?php echo (int) $i['row_no']; ?></td>
                    <td><?php echo esc($i['email']); ?></td>
                    <td><span class="nl-badge nl-st-<?php echo $i['issue'] === 'invalid' ? 'hard_bounced' : ($i['issue'] === 'blocked' ? 'complained' : 'not_subscribed'); ?>"><?php echo esc(ucfirst($i['issue'])); ?></span></td>
                    <td class="nl-muted"><?php echo esc($i['detail']); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php echo view('send_news_latter/partials/bottom'); ?>
