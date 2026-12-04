                    </div>
                </main>
            </div>
        </div>
        <script src="https://code.jquery.com/jquery-3.4.1.min.js" crossorigin="anonymous"></script>
        <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.3.1/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
        <script src="<?php echo base_url();?>/public/assets_client/js/plugins/sweetalert2.js"></script>
        <script src="<?php echo base_url();?>/public/dist/js/scripts.js"></script>
        <script>
            // Any form with data-confirm asks first (SweetAlert2 v7: icon is `type`, result.value).
            $(document).on('submit', 'form[data-confirm]', function (e) {
                var form = this;
                if (form.dataset.confirmed === '1') return;
                e.preventDefault();
                Swal.fire({ type: 'warning', title: 'Are you sure?', text: form.dataset.confirm, showCancelButton: true, confirmButtonText: 'Yes', cancelButtonText: 'Cancel' })
                    .then(function (result) { if (result.value) { form.dataset.confirmed = '1'; form.submit(); } });
            });

            // Phone: "Filters" button opens / closes Status, List, Source (form.nl-filters-collapse; CSS in top.php)
            $(document).on('click', '.nl-filters-toggle', function () {
                var open = $(this).closest('form').toggleClass('open').hasClass('open');
                this.setAttribute('aria-expanded', open ? 'true' : 'false');
            });

            // Phone view: tables become cards (CSS in top.php, max-width 640px). The column names come from the header row
            // (<thead>, or a first row made only of <th>) onto every cell as data-label, and the table gets .nl-stack.
            // Skipped: tables with no header row (e.g. key / value detail tables) and .sa-table (Automatic Sync has its own).
            // Cells that already have data-label keep it. Tables added later by JS are picked up too.
            (function () {
                function nlStack(t) {
                    if (t.dataset.nlStack || t.classList.contains('sa-table')) { return; }
                    var head = t.tHead && t.tHead.rows.length ? t.tHead.rows[t.tHead.rows.length - 1] : null;
                    if (!head && t.rows.length) {
                        var first = t.rows[0], allTh = first.cells.length > 0;
                        for (var k = 0; k < first.cells.length; k++) { if (first.cells[k].tagName !== 'TH') { allTh = false; } }
                        if (allTh) { head = first; first.classList.add('nl-hdrow'); }
                    }
                    if (!head) { return; }
                    var labels = [];
                    for (var h = 0; h < head.cells.length; h++) {
                        var span = head.cells[h].colSpan || 1, txt = head.cells[h].textContent.replace(/\s+/g, ' ').trim();
                        for (var s = 0; s < span; s++) { labels.push(txt); }
                    }
                    for (var r = 0; r < t.rows.length; r++) {
                        var row = t.rows[r];
                        if (row === head || (t.tHead && row.parentNode === t.tHead)) { continue; }
                        for (var c = 0, col = 0; c < row.cells.length; c++) {
                            var cell = row.cells[c];
                            if (!cell.hasAttribute('data-label') && cell.colSpan === 1) { cell.setAttribute('data-label', labels[col] || ''); }
                            col += cell.colSpan || 1;
                        }
                    }
                    t.dataset.nlStack = '1';
                    t.classList.add('nl-stack');
                }
                document.querySelectorAll('.nl table.nl-table').forEach(nlStack);
                if (window.MutationObserver) {
                    new MutationObserver(function () { document.querySelectorAll('.nl table.nl-table:not([data-nl-stack])').forEach(nlStack); })
                        .observe(document.body, { childList: true, subtree: true });
                }
            })();
        </script>
        <?php echo $extraJs ?? ''; ?>
    </body>
</html>
