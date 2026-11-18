<?php
echo view('send_news_latter/partials/top', ['title' => 'Import Contacts', 'active' => 'imports']);
?>
<div class="nl-head">
    <div>
        <h1>Import contacts</h1>
        <p>Upload a CSV file. Imports never send confirmation or welcome emails.</p>
    </div>
</div>

<div class="row">
    <div class="col-md-7">
        <form class="nl-card" method="post" enctype="multipart/form-data" action="<?php echo base_url('send_news_latter/imports/upload'); ?>" id="nlImportForm">
            <h3>New import</h3>

            <label>What are you importing?</label>
            <div style="display:flex;gap:18px;flex-wrap:wrap;margin-bottom:14px;">
                <label style="font-weight:500;display:flex;gap:6px;align-items:center;"><input type="radio" name="import_type" value="contacts" checked> Contacts</label>
                <label style="font-weight:500;display:flex;gap:6px;align-items:center;"><input type="radio" name="import_type" value="suppression"> Suppression list (from Brevo)</label>
            </div>

            <div class="form-row">
                <div>
                    <label>CSV file *</label>
                    <input type="file" name="csv_file" accept=".csv" required style="font-size:13px;">
                </div>
                <div>
                    <label>Source label</label>
                    <input type="text" name="source" maxlength="100" placeholder="e.g. brevo_2026, crm_initial">
                </div>
            </div>

            <div class="nl-type-contacts">
                <div class="form-row">
                    <div>
                        <label>Status for new contacts</label>
                        <select name="contact_status">
                            <option value="subscribed">Subscribed (they already agreed to newsletters)</option>
                            <option value="not_subscribed">Not subscribed (no newsletter consent yet)</option>
                        </select>
                    </div>
                    <div>
                        <label>Add to group</label>
                        <select name="group_id">
                            <option value="">No group</option>
                            <?php foreach ($groups as $g): ?>
                                <option value="<?php echo (int) $g['id']; ?>"><?php echo esc($g['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="new_group" maxlength="150" placeholder="…or type a new group name" style="margin-top:6px;">
                    </div>
                </div>
            </div>

            <div class="nl-type-suppression" style="display:none;">
                <div class="form-row">
                    <div>
                        <label>These emails are</label>
                        <select name="suppression_status">
                            <option value="unsubscribed">Unsubscribed</option>
                            <option value="hard_bounced">Hard bounced</option>
                            <option value="complained">Spam complaint</option>
                        </select>
                        <div class="nl-muted" style="margin-top:4px;">Upload each Brevo list separately and pick its type. A block is never weakened.</div>
                    </div>
                </div>
            </div>

            <button class="nl-btn nl-btn-primary" type="submit" id="nlImportBtn"><i class="fas fa-upload"></i> Import</button>
        </form>
    </div>
    <div class="col-md-5">
        <div class="nl-card">
            <h3>How the import works</h3>
            <ul class="nl-muted" style="padding-left:18px;line-height:1.7;margin:0;">
                <li>The first row must be headers. An <b>email</b> column is required.</li>
                <li>Recognised columns: email, first name, last name, name, phone / mobile / SMS, country, city, source. Brevo's EMAIL, FIRSTNAME, LASTNAME, SMS work as-is.</li>
                <li>Emails are matched ignoring capitals and spaces. "+" aliases are kept.</li>
                <li>Existing email: blank cells never overwrite saved details; filled cells update them.</li>
                <li>Unsubscribed, hard-bounced and spam-complaint contacts stay blocked.</li>
                <li>Invalid emails are skipped and listed in a downloadable report. The check is format only; it does not confirm the mailbox exists.</li>
                <li>Excel file? Save it as <b>CSV UTF-8</b> first.</li>
            </ul>
        </div>
    </div>
</div>

<div class="nl-card">
    <h3>Import history</h3>
    <?php if (empty($imports)): ?>
        <p class="nl-muted">No imports yet.</p>
    <?php else: ?>
    <div class="nl-table-wrap" style="border:none;">
        <table class="nl-table">
            <tr><th>#</th><th>File</th><th>Type</th><th>Processed</th><th>Added</th><th>Updated</th><th>Duplicates</th><th>Invalid</th><th>Blocked</th><th>Date</th></tr>
            <?php foreach ($imports as $im): ?>
                <tr>
                    <td><a href="<?php echo base_url('send_news_latter/imports/result/' . $im['id']); ?>"><?php echo (int) $im['id']; ?></a></td>
                    <td><a href="<?php echo base_url('send_news_latter/imports/result/' . $im['id']); ?>"><?php echo esc($im['file_name']); ?></a></td>
                    <td><?php echo ['suppression' => 'Suppression', 'sync' => 'CRM sync'][$im['import_type']] ?? 'Contacts'; ?></td>
                    <td><?php echo number_format($im['processed']); ?></td>
                    <td><?php echo number_format($im['added']); ?></td>
                    <td><?php echo number_format($im['updated']); ?></td>
                    <td><?php echo number_format($im['duplicates']); ?></td>
                    <td><?php echo number_format($im['invalid']); ?></td>
                    <td><?php echo number_format($im['blocked']); ?></td>
                    <td class="nl-muted" style="white-space:nowrap;"><?php echo esc(date('d M Y H:i', strtotime($im['insert_on']))); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php
$extraJs = <<<'JS'
<script>
    $('input[name=import_type]').on('change', function () {
        var sup = this.value === 'suppression';
        $('.nl-type-contacts').toggle(!sup);
        $('.nl-type-suppression').toggle(sup);
    });
    $('#nlImportForm').on('submit', function () {
        $('#nlImportBtn').prop('disabled', true).html('Importing… please wait');
    });
</script>
JS;
echo view('send_news_latter/partials/bottom', ['extraJs' => $extraJs]);
?>
