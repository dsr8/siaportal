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
        </script>
        <?php echo $extraJs ?? ''; ?>
    </body>
</html>
