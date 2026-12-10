<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$pageTitle = 'Log Akses Masuk - Mixing Room';
require_once __DIR__ . '/includes/header.php';
?>

<style>
@keyframes flashNewRow {
    0%   { background-color: #d1e7dd; }
    70%  { background-color: #d1e7dd; }
    100% { background-color: transparent; }
}
tr.row-live-new > td {
    animation: flashNewRow 2.8s ease-out;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h4 class="fw-bold mb-0"><i class="bi bi-clock-history text-primary me-2"></i>Riwayat Akses Masuk Mixing Room</h4>
        <small class="text-muted">Total tercatat: <strong id="totalLogCounter">0</strong> aktivitas masuk</small>
    </div>

    <div class="d-flex align-items-center gap-2">
        <span id="wsLiveBadge" class="badge bg-secondary px-3 py-2">
            <i class="bi bi-broadcast me-1"></i>Menghubungkan Live Monitor...
        </span>
    </div>
</div>

<!-- Tabel Log (DataTables AJAX) -->
<div class="card shadow-sm border-0 rounded-4">
    <div class="card-body">
        <div class="table-responsive">
            <table id="tableLogAjax" class="table table-striped table-hover align-middle w-100">
                <thead class="table-dark">
                    <tr>
                        <th width="6%">No</th>
                        <th width="18%">Waktu Masuk</th>
                        <th width="9%">Foto</th>
                        <th>Nama Karyawan</th>
                        <th>NIP / NIK</th>
                        <th>Divisi</th>
                        <th width="15%">Metode</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<script>
const IS_ADMIN_USER = <?= isAdmin() ? 'true' : 'false' ?>;
let newestLogId = null;
let highlightLogId = null;
let logDataTable = null;

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
}

document.addEventListener('DOMContentLoaded', function () {
    logDataTable = new DataTable('#tableLogAjax', {
        ajax: {
            url: 'actions/log_data.php',
            dataSrc: function (json) {
                const rows = json.data || [];
                const counterEl = document.getElementById('totalLogCounter');
                if (counterEl) {
                    counterEl.textContent = rows.length.toLocaleString('en-US');
                }
                if (rows.length > 0) {
                    const topId = Number(rows[0].id_log);
                    if (newestLogId !== null && topId > newestLogId) {
                        highlightLogId = topId;
                    }
                    newestLogId = topId;
                }
                return rows;
            }
        },
        pageLength: 25,
        order: [[1, 'desc']],
        columns: [
            {
                data: null,
                orderable: false,
                searchable: false,
                render: function (data, type, row, meta) {
                    return meta.row + meta.settings._iDisplayStart + 1;
                }
            },
            {
                data: 'in_time_raw',
                render: function (data, type, row) {
                    if (type === 'sort' || type === 'type') {
                        return data;
                    }
                    return `<div class="fw-semibold">${escapeHtml(row.date_formatted)}</div>
                            <small class="text-muted">${escapeHtml(row.time_formatted)}</small>`;
                }
            },
            {
                data: 'foto',
                orderable: false,
                searchable: false,
                render: function (data) {
                    return `<img src="${escapeHtml(data)}" alt="Foto" class="rounded border" style="width:45px;height:60px;object-fit:cover;">`;
                }
            },
            {
                data: 'nama_karyawan',
                render: function (data, type, row) {
                    if (type !== 'display') return data;
                    const badgeBaru = (highlightLogId !== null && Number(row.id_log) === highlightLogId)
                        ? ' <span class="badge bg-success ms-1">BARU</span>'
                        : '';
                    if (IS_ADMIN_USER) {
                        return `<a href="karyawan_detail.php?nip=${encodeURIComponent(row.nip)}" class="fw-bold text-decoration-none">${escapeHtml(data)}</a>${badgeBaru}`;
                    }
                    return `<span class="fw-bold">${escapeHtml(data)}</span>${badgeBaru}`;
                }
            },
            {
                data: null,
                render: function (data, type, row) {
                    if (type !== 'display') {
                        return `${row.nip} ${row.nik}`;
                    }
                    return `<div><span class="badge bg-light text-dark border">NIP: ${escapeHtml(row.nip)}</span></div>
                            <small class="text-muted">NIK: ${escapeHtml(row.nik)}</small>`;
                }
            },
            {
                data: 'divisi_karyawan',
                render: function (data, type) {
                    return type === 'display' ? escapeHtml(data) : data;
                }
            },
            {
                data: 'in_method',
                render: function (data, type) {
                    if (type !== 'display') return data;
                    if (data === 'finger') {
                        return `<span class="badge bg-success-subtle text-success border border-success px-3 py-2">
                                    <i class="bi bi-fingerprint me-1"></i>Fingerprint
                                </span>`;
                    }
                    return `<span class="badge bg-primary-subtle text-primary border border-primary px-3 py-2">
                                <i class="bi bi-credit-card-2-front me-1"></i>RFID Card
                            </span>`;
                }
            }
        ],
        createdRow: function (row, data) {
            if (highlightLogId !== null && Number(data.id_log) === highlightLogId) {
                row.classList.add('row-live-new');
            }
        },
        language: {
            search: "Cari Log:",
            lengthMenu: "Tampilkan _MENU_ baris",
            info: "Menampilkan _START_ - _END_ dari _TOTAL_ log",
            infoEmpty: "Menampilkan 0 data",
            infoFiltered: "(disaring dari _MAX_ total log)",
            zeroRecords: "Log tidak ditemukan",
            emptyTable: "Belum ada aktivitas keluar/masuk",
            loadingRecords: "Memuat data log..."
        }
    });

    // Perbarui nomor urut otomatis saat search/sort/pagination berubah
    logDataTable.on('order.dt search.dt draw.dt', function () {
        let i = 1;
        logDataTable.cells(null, 0, { search: 'applied', order: 'applied' }).every(function () {
            this.data(i++);
        });
    });
});

function connectLogWebSocket() {
    const wsHost = window.location.hostname;
    const badgeEl = document.getElementById('wsLiveBadge');
    const ws = new WebSocket(`ws://${wsHost}:5000/ws`);

    ws.onopen = () => {
        badgeEl.className = 'badge bg-success px-3 py-2';
        badgeEl.innerHTML = '<i class="bi bi-circle-fill me-1" style="font-size:0.6rem;"></i>Live Monitor Aktif';
    };

    ws.onmessage = (event) => {
        try {
            const payload = JSON.parse(event.data);
            if (payload.event_type === 'LOG_INSERTED' && logDataTable) {
                logDataTable.ajax.reload(null, false);
            }
        } catch (err) {
            console.error('Error parsing WS log event:', err);
        }
    };

    ws.onclose = () => {
        badgeEl.className = 'badge bg-warning text-dark px-3 py-2';
        badgeEl.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>Menyambung Ulang...';
        setTimeout(connectLogWebSocket, 2000);
    };

    ws.onerror = () => {
        ws.close();
    };
}

connectLogWebSocket();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
