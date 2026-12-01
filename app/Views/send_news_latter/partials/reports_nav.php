<?php
// Second row under the "Reports" tab. Var: $rp = newsletters | consent | amazon
$rpTabs = [
    'newsletters' => ['Newsletters', 'newsletter/reports', 'chart-bar'],
    'consent'     => ['Subscribe / Unsubscribe', 'newsletter/reports/consent', 'user-check'],
    'amazon'      => ['Amazon account', 'newsletter/reports/amazon', 'heartbeat'],
];
?>
<nav class="nl-subtabs" style="margin:-4px 0 16px;">
    <?php foreach ($rpTabs as $k => $t): ?>
        <a href="<?php echo base_url($t[1]); ?>" class="<?php echo ($rp ?? '') === $k ? 'on' : ''; ?>"><i class="fas fa-<?php echo $t[2]; ?>"></i> <?php echo esc($t[0]); ?></a>
    <?php endforeach; ?>
</nav>
