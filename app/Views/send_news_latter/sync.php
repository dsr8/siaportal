<?php
echo view('send_news_latter/partials/top', ['title' => 'Contact Sync', 'active' => 'sync']);
$fmt = static fn ($d) => $d ? date('d M Y H:i', strtotime($d)) : '–';
?>
<div class="nl-head">
    <div>
        <h1>Contact sync</h1>
        <p>New emails from the CRM "Download email" lists come in here automatically, as Not subscribed.</p>
    </div>
    <div class="nl-actions">
        <form method="post" action="<?php echo base_url('send_news_latter/sync/run'); ?>" id="nlSyncRun">
            <button class="nl-btn nl-btn-primary" type="submit"><i class="fas fa-sync-alt"></i> Run sync now</button>
        </form>
    </div>
</div>

<div class="nl-table-wrap" style="margin-bottom:20px;">
    <table class="nl-table">
        <thead>
            <tr><th>CRM list</th><th>Status</th><th>Waiting</th><th>Last success</th><th>Last run</th><th>Last run added</th><th>Total synced</th><th>Error</th></tr>
        </thead>
        <tbody>
        <?php foreach ($sources as $s): $st = $s['state']; ?>
            <tr>
                <td><b><?php echo esc($s['label']); ?></b><div class="nl-muted">source: <?php echo esc($s['source']); ?></div></td>
                <td>
                    <?php if (!$st): ?>
                        <span class="nl-badge nl-st-pending">Not started</span>
                        <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap;">
                            <form method="post" action="<?php echo base_url('send_news_latter/sync/start'); ?>"
                                  data-confirm="Only CRM records added from now on will be synced. The existing <?php echo number_format($s['pending']); ?> records are skipped.">
                                <input type="hidden" name="source_key" value="<?php echo esc($s['key']); ?>">
                                <input type="hidden" name="mode" value="from_now">
                                <button class="nl-btn nl-btn-sm nl-btn-outline" type="submit">Start from now</button>
                            </form>
                            <form method="post" action="<?php echo base_url('send_news_latter/sync/start'); ?>"
                                  data-confirm="All <?php echo number_format($s['pending']); ?> existing records in this list will be loaded as Not subscribed contacts on the next run.">
                                <input type="hidden" name="source_key" value="<?php echo esc($s['key']); ?>">
                                <input type="hidden" name="mode" value="load_existing">
                                <button class="nl-btn nl-btn-sm" type="submit">Load existing too</button>
                            </form>
                        </div>
                    <?php elseif (!empty($st['last_error'])): ?>
                        <span class="nl-badge nl-st-hard_bounced">Failing</span>
                    <?php else: ?>
                        <span class="nl-badge nl-st-subscribed">Active</span>
                        <div class="nl-muted" style="margin-top:4px;"><?php echo $st['started_mode'] === 'from_now' ? 'From' : 'All since'; ?> <?php echo esc($fmt($st['started_at'])); ?></div>
                    <?php endif; ?>
                    <?php if ($st && $st['started_mode'] === 'from_now' && $s['skipped'] > 0): ?>
                        <form method="post" action="<?php echo base_url('send_news_latter/sync/load_existing'); ?>" style="margin-top:8px;"
                              data-confirm="The <?php echo number_format($s['skipped']); ?> older records skipped by &quot;Start from now&quot; will be loaded as Not subscribed contacts on the next run.">
                            <input type="hidden" name="source_key" value="<?php echo esc($s['key']); ?>">
                            <button class="nl-btn nl-btn-sm" type="submit">Load existing too (<?php echo number_format($s['skipped']); ?>)</button>
                        </form>
                    <?php endif; ?>
                </td>
                <td><?php echo number_format($s['pending']); ?><div class="nl-muted"><?php echo $st ? 'new rows' : 'rows with email'; ?></div></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($st['last_success_at'] ?? null)); ?></td>
                <td class="nl-muted" style="white-space:nowrap;"><?php echo esc($fmt($st['last_run_at'] ?? null)); ?></td>
                <td><?php echo $st ? number_format((int) $st['last_added']) : '–'; ?></td>
                <td><?php if ($s['total'] > 0): ?><a href="<?php echo base_url('send_news_latter/contacts?source=' . urlencode($s['source'])); ?>" style="color:#2f80ed;font-weight:800;"><?php echo number_format($s['total']); ?></a><?php else: ?>–<?php endif; ?></td>
                <td style="color:#c0392b;font-size:12.5px;max-width:240px;"><?php echo esc($st['last_error'] ?? ''); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="nl-card">
    <h3>How it works</h3>
    <ul class="nl-muted" style="padding-left:18px;line-height:1.8;margin:0 0 14px;">
        <li>Same 8 lists as sia_backoffice <b>Download email</b>. Records are only read, never changed.</li>
        <li>Each list remembers the last record it synced, so each run only picks up new records (up to 5,000 per list per run).</li>
        <li>New people are added as <b>Not subscribed</b>: being in the CRM is not newsletter consent. Source shows which list they came from.</li>
        <li>Same duplicate rules as imports. Unsubscribed, hard-bounced and spam-complaint contacts stay blocked. Alternate emails are added as their own contacts.</li>
        <li>Every run that adds rows shows in <a href="<?php echo base_url('send_news_latter/imports'); ?>">Import history</a> with its full report.</li>
    </ul>
    <label>cPanel cron command (every 15 minutes)</label>
    <input type="text" readonly value="*/15 * * * * curl -s &quot;<?php echo esc($cronUrl); ?>&quot; > /dev/null" onclick="this.select();" style="font-family:monospace;font-size:12px;">
</div>
<?php
$extraJs = <<<'JS'
<script>
    $('#nlSyncRun').on('submit', function () {
        $(this).find('button').prop('disabled', true).html('Syncing… please wait');
    });
</script>
JS;
echo view('send_news_latter/partials/bottom', ['extraJs' => $extraJs]);
?>
