<?php
echo view('send_news_latter/partials/top', ['title' => 'Upload Emails', 'active' => 'imports']);
$runLabel = ['staging' => 'Uploading', 'staged' => 'Waiting', 'processing' => 'In progress', 'abandoned' => 'Stopped'];
$selName = '';
foreach ($groups as $g) {
    if ((int) $g['id'] === $selGroup) {
        $selName = $g['name'];
    }
}
?>
<style>
    .up-wrap { max-width: 860px; margin: 0 auto; }
    .up-step { background: #fff; border-radius: 14px; padding: 20px 22px; margin-bottom: 16px; box-shadow: 0 2px 10px rgba(20,20,43,0.05); }
    .up-step h3 { display: flex; align-items: center; gap: 10px; font-size: 16px; font-weight: 800; margin: 0 0 4px; color: #1f2430; }
    .up-step h3 .n { width: 28px; height: 28px; border-radius: 50%; background: #F15B62; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0; }
    .up-step.done h3 .n { background: #79B63C; }
    .up-step .hint { color: #9aa0aa; font-size: 12.5px; margin: 0 0 14px 38px; }

    .up-lists { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 10px; }
    .up-list { border: 2px solid #e6e8eb; border-radius: 12px; padding: 12px 14px; cursor: pointer; background: #fff; text-align: left; transition: border-color .15s, background .15s; }
    .up-list:hover { border-color: #f0a5a5; }
    .up-list.on { border-color: #F15B62; background: #fdeeef; }
    .up-list .nm { font-weight: 800; font-size: 14px; color: #1f2430; word-break: break-word; }
    .up-list .ct { font-size: 12px; color: #9aa0aa; margin-top: 2px; }
    .up-list.new { border-style: dashed; color: #F15B62; display: flex; align-items: center; justify-content: center; gap: 6px; font-weight: 800; font-size: 14px; }
    .up-newbox { display: none; margin-top: 12px; }

    .up-ways { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-bottom: 14px; }
    .up-way { border: 2px solid #e6e8eb; border-radius: 12px; padding: 14px 8px; cursor: pointer; background: #fff; text-align: center; transition: border-color .15s, background .15s; }
    .up-way:hover { border-color: #f0a5a5; }
    .up-way.on { border-color: #F15B62; background: #fdeeef; }
    .up-way .ic { font-size: 22px; color: #F15B62; }
    .up-way .t { font-weight: 800; font-size: 13.5px; margin-top: 6px; color: #1f2430; }
    .up-way .s { font-size: 11.5px; color: #9aa0aa; }
    .up-way-st { border: 2px solid #e6e8eb; border-radius: 12px; padding: 12px 8px; cursor: pointer; background: #fff; text-align: center; font-weight: 400; transition: border-color .15s, background .15s; }
    .up-way-st.on { border-color: #79B63C; background: #f1fbf5; }
    .up-way-st .ic { font-size: 22px; }
    .up-way-st .t { font-weight: 800; font-size: 13.5px; margin-top: 4px; color: #1f2430; }
    .up-way-st .s { font-size: 11.5px; color: #9aa0aa; }

    .up-drop { border: 2px dashed #d8dce1; border-radius: 12px; padding: 34px 16px; text-align: center; cursor: pointer; background: #fafbfc; transition: border-color .15s, background .15s; }
    .up-drop:hover, .up-drop.over { border-color: #F15B62; background: #fdf6f6; }
    .up-drop .big { font-size: 15px; font-weight: 800; color: #1f2430; margin: 8px 0 4px; }
    .up-drop.has { border-style: solid; border-color: #79B63C; background: #f1fbf5; }
    .up-file { margin-top: 8px; font-weight: 800; color: #4d8a1f; word-break: break-all; }

    .up-go { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 6px 0 4px; }
    .up-go .nl-btn-primary { font-size: 15px; padding: 13px 34px; }
    .up-bar { height: 10px; background: #eef0f2; border-radius: 6px; overflow: hidden; width: 100%; max-width: 420px; }
    .up-bar > div { height: 100%; width: 0; background: #F15B62; transition: width .2s; }
    .up-safe { font-size: 12.5px; color: #4d8a1f; font-weight: 700; }

    .up-more { margin-top: 4px; }
    .up-more summary { cursor: pointer; color: #6b7280; font-size: 13px; font-weight: 700; padding: 6px 0; }
    .up-more .box { border: 1px solid #eef0f2; border-radius: 10px; padding: 14px; margin-top: 8px; }
    .nl-req { color: #F15B62; }
    @media (max-width: 600px) { .up-ways { grid-template-columns: 1fr; } .up-step .hint { margin-left: 0; } }
</style>

<div class="up-wrap">
<div class="nl-head">
    <div>
        <h1>Upload emails</h1>
        <p>3 easy steps — choose a list, add emails, upload.</p>
    </div>
</div>

<form method="post" enctype="multipart/form-data" action="<?php echo base_url('newsletter/imports/upload'); ?>" id="nlImportForm">
    <input type="hidden" name="input_mode" value="file">
    <input type="hidden" name="group_id" id="nlGroupId" value="<?php echo $selGroup ?: ''; ?>">
    <input type="hidden" name="import_type" id="nlType" value="contacts">

    <!-- Step 1 -->
    <div class="up-step" id="nlStep1">
        <h3><span class="n">1</span> Choose a list</h3>
        <p class="hint">Which list should these emails go into?</p>
        <div class="up-lists">
            <?php foreach ($groups as $g): ?>
                <button type="button" class="up-list <?php echo $selGroup === (int) $g['id'] ? 'on' : ''; ?>" data-id="<?php echo (int) $g['id']; ?>" data-name="<?php echo esc($g['name']); ?>">
                    <div class="nm"><?php echo esc($g['name']); ?></div>
                    <div class="ct"><?php echo number_format((int) $g['total']); ?> emails</div>
                </button>
            <?php endforeach; ?>
            <button type="button" class="up-list new" id="nlNewBtn"><i class="fas fa-plus"></i> New list</button>
        </div>
        <div class="up-newbox" id="nlNewBox">
            <label>New list name <span class="nl-req">*</span></label>
            <input type="text" name="new_group" id="nlNewGroup" maxlength="150" placeholder="e.g. Client, Agent, Student">
        </div>
    </div>

    <!-- Step 2 -->
    <div class="up-step" id="nlStep2">
        <h3><span class="n">2</span> Add emails</h3>
        <p class="hint">Pick one way.</p>
        <div class="up-ways">
            <div class="up-way on" data-mode="file"><div class="ic"><i class="fas fa-file-excel"></i></div><div class="t">Upload a file</div><div class="s">Excel, CSV or TXT</div></div>
            <div class="up-way" data-mode="paste"><div class="ic"><i class="fas fa-paste"></i></div><div class="t">Paste emails</div><div class="s">Copy from anywhere</div></div>
            <div class="up-way" data-mode="single"><div class="ic"><i class="fas fa-at"></i></div><div class="t">One email</div><div class="s">Type it in</div></div>
        </div>

        <div class="nl-mode nl-mode-file">
            <div class="up-drop" id="nlDrop">
                <i class="fas fa-cloud-upload-alt" style="font-size:32px;color:#F15B62;" id="nlDropIcon"></i>
                <div class="big" id="nlDropText">Drop your file here, or click to choose</div>
                <div class="nl-muted">.xlsx · .csv · .txt — up to <?php echo esc($maxUpload); ?></div>
                <div class="up-file" id="nlFileName"></div>
            </div>
            <input type="file" name="list_file" id="nlFile" accept=".xlsx,.xls,.csv,.txt,.tsv" style="display:none;">
        </div>

        <div class="nl-mode nl-mode-paste" style="display:none;">
            <textarea name="paste_text" id="nlPaste" rows="7" placeholder="Paste emails here — one per line, or separated by commas or spaces."></textarea>
            <div class="nl-muted" style="margin-top:6px;" id="nlPasteCount"></div>
        </div>

        <div class="nl-mode nl-mode-single" style="display:none;">
            <div class="form-row" style="margin-bottom:10px;">
                <div><label>Email <span class="nl-req">*</span></label><input type="email" name="single_email" maxlength="191" placeholder="name@example.com"></div>
                <div><label>Phone</label><input type="text" name="single_phone" maxlength="40"></div>
            </div>
            <div class="form-row" style="margin-bottom:0;">
                <div><label>First name</label><input type="text" name="single_first_name" maxlength="100"></div>
                <div><label>Last name</label><input type="text" name="single_last_name" maxlength="100"></div>
            </div>
        </div>
    </div>

    <!-- Step 3 -->
    <div class="up-step">
        <h3><span class="n">3</span> Upload</h3>
        <div class="nl-type-contacts" style="margin:6px 0 14px;">
            <label style="font-weight:800;">These emails will be</label>
            <div class="up-ways up-ways-st" style="grid-template-columns:repeat(2,1fr);margin:6px 0 0;">
                <label class="up-way-st up-status on" style="margin:0;"><input type="radio" name="contact_status" value="subscribed" checked style="display:none;">
                    <div class="ic"><i class="fas fa-check-circle" style="color:#79B63C;"></i></div><div class="t">Subscribed</div>
                    <div class="s">They agreed to receive the newsletter — they get it</div></label>
                <label class="up-way-st up-status" style="margin:0;"><input type="radio" name="contact_status" value="not_subscribed" style="display:none;">
                    <div class="ic"><i class="fas fa-pause-circle" style="color:#9aa0aa;"></i></div><div class="t">Not subscribed</div>
                    <div class="s">Saved only — no newsletter until they subscribe</div></label>
            </div>
            <div class="nl-muted" style="margin-top:6px;font-size:12px;">Unsubscribed, hard-bounced and spam-complaint emails always stay blocked — an upload never subscribes them again.</div>
        </div>
        <div class="up-go">
            <button class="nl-btn nl-btn-primary" type="submit" id="nlImportBtn"><i class="fas fa-upload"></i> <span id="nlBtnText">Upload</span></button>
            <div class="up-safe"><i class="fas fa-shield-alt"></i> An email already in the list is never added again.</div>
            <div id="nlUpProgress" style="display:none;width:100%;text-align:center;">
                <div class="up-bar" style="margin:6px auto;"><div id="nlUpBar"></div></div>
                <div class="nl-muted" id="nlUpText">Uploading…</div>
            </div>
        </div>

        <details class="up-more">
            <summary>More options</summary>
            <div class="box">
                <div class="form-row" style="margin-bottom:12px;">
                    <div>
                        <label>Source label (optional)</label>
                        <input type="text" name="source" maxlength="100" placeholder="e.g. expo_nov_2026">
                    </div>
                </div>
                <label style="font-weight:600;display:flex;gap:8px;align-items:center;">
                    <input type="checkbox" id="nlSupToggle"> This is a Brevo suppression list (people who must never get emails)
                </label>
                <div class="nl-type-suppression" style="display:none;margin-top:10px;">
                    <label>These emails are</label>
                    <select name="suppression_status">
                        <option value="unsubscribed">Unsubscribed</option>
                        <option value="hard_bounced">Hard bounced</option>
                        <option value="complained">Spam complaint</option>
                    </select>
                </div>
            </div>
        </details>
    </div>
</form>

<div class="nl-card">
    <h3 style="display:flex;justify-content:space-between;align-items:center;">Recent uploads
        <a href="<?php echo base_url('newsletter/imports/history'); ?>" style="font-size:13px;color:#F15B62;">All upload reports &rsaquo;</a></h3>
    <?php if (empty($imports)): ?>
        <p class="nl-muted">Nothing uploaded yet.</p>
    <?php else: ?>
    <div class="nl-table-wrap" style="border:none;">
        <table class="nl-table">
            <tr><th>File</th><th>List</th><th>Added</th><th>Already there</th><th>Skipped</th><th>Date</th></tr>
            <?php foreach ($imports as $im):
                $rs = $im['run_status'] ?? 'done';
                $isList = !empty($im['group_id']);
                $skip = (int) $im['invalid'] + (int) $im['blocked'] + (int) $im['duplicates'] - ($isList ? (int) ($im['already_in_list'] ?? 0) : 0);
            ?>
                <tr>
                    <td><a href="<?php echo base_url('newsletter/imports/result/' . $im['id']); ?>"><?php echo esc($im['file_name']); ?></a>
                        <?php if ($rs !== 'done'): ?> <span class="nl-badge nl-st-pending"><?php echo esc($runLabel[$rs] ?? $rs); ?></span><?php endif; ?></td>
                    <td><?php if ($isList): ?><span class="nl-badge nl-badge-plain nl-st-group"><?php echo esc($im['group_name']); ?></span>
                        <?php else: ?><span class="nl-muted"><?php echo ['suppression' => 'Suppression', 'sync' => 'CRM sync'][$im['import_type']] ?? '–'; ?></span><?php endif; ?></td>
                    <td style="color:#4d8a1f;font-weight:800;"><?php echo number_format($isList ? (int) ($im['list_added'] ?? 0) : (int) $im['added']); ?></td>
                    <td><?php echo $isList ? number_format((int) ($im['already_in_list'] ?? 0)) : '–'; ?></td>
                    <td><?php echo number_format(max(0, $skip)); ?></td>
                    <td class="nl-muted" style="white-space:nowrap;"><?php echo esc(date('d M Y H:i', strtotime($im['insert_on']))); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>
</div>
</div>
<?php
$selNameJs = json_encode($selName);
$maxBytesJs = (int) $maxBytes;
$maxLabelJs = json_encode((string) $maxUpload);
$extraJs = <<<JS
<script>
(function () {
    var \$form = $('#nlImportForm'), \$btn = $('#nlImportBtn'), fileInput = document.getElementById('nlFile');
    var droppedFile = null, listName = {$selNameJs}, maxBytes = {$maxBytesJs}, maxLabel = {$maxLabelJs};

    function refresh() {
        var sup = $('#nlSupToggle').is(':checked');
        var name = sup ? '' : (listName || $('#nlNewGroup').val().trim());
        $('#nlBtnText').text(sup ? 'Upload suppression list' : (name ? 'Upload to "' + name + '"' : 'Upload'));
        $('#nlStep1').toggleClass('done', !!name);
    }

    // Step 1: list cards
    $('.up-list[data-id]').on('click', function () {
        $('.up-list').removeClass('on'); $(this).addClass('on');
        $('#nlGroupId').val(this.dataset.id); listName = this.dataset.name;
        $('#nlNewBox').hide(); $('#nlNewGroup').val('');
        refresh();
    });
    $('#nlNewBtn').on('click', function () {
        $('.up-list').removeClass('on'); $(this).addClass('on');
        $('#nlGroupId').val(''); listName = '';
        $('#nlNewBox').show(); $('#nlNewGroup').focus();
        refresh();
    });
    $('#nlNewGroup').on('input', refresh);

    // Step 2: way to add
    $('.up-way').on('click', function () {
        var m = this.dataset.mode;
        $('.up-way').removeClass('on'); $(this).addClass('on');
        $('.nl-mode').hide(); $('.nl-mode-' + m).show();
        \$form.find('[name=input_mode]').val(m);
    });

    $('#nlPaste').on('input', function () {
        // Same rule as the server: entries split on new line , ; tab |  — every entry is one row.
        var parts = this.value.match(/(?:"[^"]*"|"|[^,;\\t|\\r\\n"])+/g) || [], total = 0, ok = 0;
        var okRe = /^[a-z0-9._%+'-]+@[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/i;
        for (var i = 0; i < parts.length; i++) {
            var p = parts[i].trim(); if (!p) { continue; }
            var m = p.match(/<\s*([^<>\s]+)\s*>$/); if (m) { p = m[1]; }
            p = p.replace(/^(e-?mail|mail|mailto)\s*:\s*/i, '');
            var w = p.split(/\s+/), allAt = w.every(function (x) { return x.indexOf('@') >= 0; });
            if (allAt) { total += w.length; w.forEach(function (x) { if (okRe.test(x.replace(/^["'(]+|["'().!?]+$/g, ''))) { ok++; } }); }
            else { total++; }
        }
        var bad = total - ok;
        $('#nlPasteCount').text(total ? total + ' entr' + (total > 1 ? 'ies' : 'y') + ': ' + ok + ' look like email' + (ok === 1 ? '' : 's')
            + (bad ? ', ' + bad + ' will be reported as invalid' : '') : '');
    });

    // Drag & drop
    var drop = document.getElementById('nlDrop');
    drop.addEventListener('click', function () { fileInput.click(); });
    fileInput.addEventListener('change', function () { droppedFile = null; showFile(this.files[0]); });
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); }); });
    drop.addEventListener('drop', function (e) {
        if (e.dataTransfer.files.length) { droppedFile = e.dataTransfer.files[0]; fileInput.value = ''; showFile(droppedFile); }
    });
    function showFile(f) {
        drop.classList.toggle('has', !!f);
        $('#nlDropText').text(f ? 'File ready — click to change' : 'Drop your file here, or click to choose');
        $('#nlFileName').text(f ? f.name + ' (' + (f.size / 1048576).toFixed(2) + ' MB)' : '');
    }

    // Step 3: Subscribed / Not subscribed
    $('.up-way-st').on('click', function () {
        $('.up-way-st').removeClass('on'); $(this).addClass('on');
        $(this).find('input').prop('checked', true);
    });

    // More options: suppression
    $('#nlSupToggle').on('change', function () {
        var sup = this.checked;
        $('#nlType').val(sup ? 'suppression' : 'contacts');
        $('#nlStep1').toggle(!sup);
        $('.nl-type-contacts').toggle(!sup);
        $('.nl-type-suppression').toggle(sup);
        $('.up-way[data-mode=single]').toggle(!sup);
        $('#nlStep2 .n').text(sup ? '1' : '2');
        if (sup && \$form.find('[name=input_mode]').val() === 'single') { $('.up-way[data-mode=file]').click(); }
        refresh();
    });

    function warn(msg) { Swal.fire({ type: 'warning', title: 'Please check', text: msg }); }

    \$form.on('submit', function (e) {
        e.preventDefault();
        var sup = $('#nlSupToggle').is(':checked'), mode = \$form.find('[name=input_mode]').val();
        if (!sup && !$('#nlGroupId').val() && !$('#nlNewGroup').val().trim()) { return warn('Step 1: please choose a list, or click "New list" and type a name.'); }
        var file = droppedFile || fileInput.files[0];
        if (mode === 'file' && !file) { return warn('Step 2: please choose or drop a file.'); }
        // The whole form must fit in the server limit (a little room for the other fields).
        if (mode === 'file' && maxBytes > 0 && file.size > maxBytes - 65536) { return warn('This file is ' + (file.size / 1048576).toFixed(1) + ' MB. The server accepts up to ' + maxLabel + '. Save it as CSV (much smaller than Excel) or split it into parts.'); }
        if (mode === 'file' && /\.xls$/i.test(file.name)) { return warn('Old Excel format (.xls) is not supported. In Excel use File > Save As > Excel Workbook (.xlsx) or CSV.'); }
        if (mode === 'paste' && !$('#nlPaste').val().trim()) { return warn('Step 2: please paste some emails.'); }
        if (mode === 'single' && !\$form.find('[name=single_email]').val().trim()) { return warn('Step 2: please type the email address.'); }

        var fd = new FormData(this);
        fd.delete('list_file');
        if (mode === 'file') { fd.append('list_file', file); }

        \$btn.prop('disabled', true);
        $('#nlUpProgress').show(); $('#nlUpBar').css('width', '0');
        var xhr = new XMLHttpRequest();
        xhr.open('POST', \$form.attr('action'));
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.onprogress = function (ev) {
            if (!ev.lengthComputable) { return; }
            var p = Math.round(ev.loaded / ev.total * 100);
            $('#nlUpBar').css('width', p + '%');
            $('#nlUpText').text(p < 100 ? 'Uploading… ' + p + '%' : 'Saving… big files take a few seconds');
        };
        xhr.onload = function () {
            var r = null;
            try { r = JSON.parse(xhr.responseText); } catch (err) {}
            if (r && r.ok) { window.location = r.url; return; }
            fail(r && r.error ? r.error : 'Upload failed (server said ' + xhr.status + '). If the file is very large, save it as CSV or split it, and try again.');
        };
        xhr.onerror = function () { fail('Upload failed. Please check your connection and try again.'); };
        xhr.send(fd);
    });

    function fail(msg) {
        \$btn.prop('disabled', false);
        $('#nlUpProgress').hide();
        Swal.fire({ type: 'error', title: 'Not uploaded', text: msg });
    }

    refresh();
})();
</script>
JS;
echo view('send_news_latter/partials/bottom', ['extraJs' => $extraJs]);
?>
