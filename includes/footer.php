</div> <!-- /.container -->

<!-- jQuery & Bootstrap 5.3 Bundle JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- DataTables 2.1 + Bootstrap 5 JS -->
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (document.querySelector('#tableKaryawan')) {
        new DataTable('#tableKaryawan', {
            pageLength: 10,
            order: [[1, 'asc']],
            language: {
                search: "Cari:",
                lengthMenu: "Tampilkan _MENU_ data",
                info: "Menampilkan _START_ - _END_ dari _TOTAL_ karyawan",
                zeroRecords: "Data karyawan tidak ditemukan",
                emptyTable: "Belum ada data karyawan"
            }
        });
    }

    if (document.querySelector('#tableLog')) {
        new DataTable('#tableLog', {
            pageLength: 25,
            order: [[0, 'asc']],
            language: {
                search: "Cari Log:",
                lengthMenu: "Tampilkan _MENU_ baris",
                info: "Menampilkan _START_ - _END_ dari _TOTAL_ log",
                zeroRecords: "Log tidak ditemukan",
                emptyTable: "Belum ada aktivitas keluar/masuk"
            }
        });
    }

    // Aktifkan tooltip Bootstrap (untuk tombol Finger penuh 200 user)
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
        new bootstrap.Tooltip(el);
    });
});
</script>
</body>
</html>
