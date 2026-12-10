<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$search    = trim($_GET['q'] ?? '');
$method    = trim($_GET['method'] ?? '');
$dateFrom  = trim($_GET['from'] ?? '');
$dateTo    = trim($_GET['to'] ?? '');
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 15;
$offset    = ($page - 1) * $perPage;

$where  = [];
$params = [];

if ($search !== '') {
    $where[] = "(e.nip LIKE :q OR e.nik LIKE :q OR e.nama_karyawan LIKE :q OR e.divisi_karyawan LIKE :q)";
    $params[':q'] = "%{$search}%";
}
if ($method === 'rfid' || $method === 'finger') {
    $where[] = "l.in_method = :method";
    $params[':method'] = $method;
}
if ($dateFrom !== '') {
    $where[] = "DATE(l.in_time) >= :date_from";
    $params[':date_from'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = "DATE(l.in_time) <= :date_to";
    $params[':date_to'] = $dateTo;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Hitung total baris
$countSql = "SELECT COUNT(*)
             FROM logs l
             INNER JOIN employees e ON e.id_employee = l.id_employee
             {$whereSql}";
$stmtCount = $pdo->prepare($countSql);
$stmtCount->execute($params);
$totalRows  = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

// Ambil data log dengan pagination
$dataSql = "SELECT l.id_log, l.in_time, l.in_method,
                   e.id_employee, e.nip, e.nik, e.nama_karyawan, e.divisi_karyawan, e.foto_karyawan
            FROM logs l
            INNER JOIN employees e ON e.id_employee = l.id_employee
            {$whereSql}
            ORDER BY l.in_time DESC, l.id_log DESC
            LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($dataSql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$logs = $stmt->fetchAll();

// Cek apakah halaman dalam mode live feed (halaman 1 tanpa filter tanggal lampau)
$todayStr = date('Y-m-d');
$isLiveEligible = ($page === 1 && ($dateTo === '' || $dateTo >= $todayStr));

$pageTitle = 'Log Akses Masuk - Mixing Room';
require_once __DIR__ . '/includes/header.php';
?>

<style>
@keyframes flashNewRow {
    0%   { background-color: #d1e7dd; }
    70%  { background-color: #d1e7dd; }
    100% { background-color: transparent; }
}
.row-live-new {
    animation: flashNewRow 2.8s ease-out;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h4 class="fw-bold mb-0"><i class="bi bi-clock-history text-primary me-2"></i>Riwayat Akses Masuk Mixing Room</h4>
        <small class="text-muted">Total tercatat: <strong id="totalLogCounter"><?= number_format($totalRows) ?></strong> aktivitas masuk</small>
    </div>

    <div class="d-flex align-items-center gap-2">
        <span id="wsLiveBadge" class="badge bg-secondary px-3 py-2">
            <i class="bi bi-broadcast me-1"></i>Menghubungkan Live Monitor...
        </span>
    </div>
</div>

<!-- Filter Bar -->
<div class="card shadow-sm border-0 rounded-4 mb-4">
    <div class="card-body">
        <form method="GET" action="log.php" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Cari Karyawan</label>
                <input type="text" name="q" class="form-control" placeholder="NIP / NIK / Nama / Divisi..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Metode Akses</label>
                <select name="method" class="form-select">
                    <option value="">Semua Metode</option>
                    <option value="rfid" <?= $method === 'rfid' ? 'selected' : '' ?>>RFID Card</option>
                    <option value="finger" <?= $method === 'finger' ? 'selected' : '' ?>>Fingerprint</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Dari Tanggal</label>
                <input type="date" name="from" class="form-control" value="<?= e($dateFrom) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Sampai Tanggal</label>
                <input type="date" name="to" class="form-control" value="<?= e($dateTo) ?>">
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel-fill me-1"></i>Filter</button>
                <a href="log.php" class="btn btn-outline-secondary" title="Reset Filter"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Tabel Log -->
<div class="card shadow-sm border-0 rounded-4 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-dark">
                <tr>
                    <th width="6%">No</th>
                    <th width="18%">Waktu Masuk</th>
                    <th width="10%">Foto</th>
                    <th>Nama Karyawan</th>
                    <th>NIP / NIK</th>
                    <th>Divisi</th>
                    <th width="14%">Metode</th>
                </tr>
            </thead>
            <tbody id="logTableBody">
                <?php if (!$logs): ?>
                    <tr id="emptyLogRow">
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-1 d-block mb-2"></i>Belum ada data log akses masuk.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $i => $row): ?>
                        <?php
                            $foto = (!empty($row['foto_karyawan']) && file_exists(__DIR__ . '/' . $row['foto_karyawan']))
                                ? $row['foto_karyawan']
                                : 'https://placehold.co/60x80?text=3x4';
                        ?>
                        <tr data-log-id="<?= (int)$row['id_log'] ?>">
                            <td class="row-num"><?= $offset + $i + 1 ?></td>
                            <td>
                                <div class="fw-semibold"><?= date('d M Y', strtotime($row['in_time'])) ?></div>
                                <small class="text-muted"><?= date('H:i:s', strtotime($row['in_time'])) ?> WIB</small>
                            </td>
                            <td>
                                <img src="<?= e($foto) ?>" alt="Foto" class="rounded border" style="width:45px;height:60px;object-fit:cover;">
                            </td>
                            <td>
                                <a href="karyawan_detail.php?nip=<?= urlencode($row['nip']) ?>" class="fw-bold text-decoration-none">
                                    <?= e($row['nama_karyawan']) ?>
                                </a>
                            </td>
                            <td>
                                <div><span class="badge bg-light text-dark border">NIP: <?= e($row['nip']) ?></span></div>
                                <small class="text-muted">NIK: <?= e($row['nik']) ?></small>
                            </td>
                            <td><?= e($row['divisi_karyawan']) ?></td>
                            <td>
                                <?php if ($row['in_method'] === 'finger'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success px-3 py-2">
                                        <i class="bi bi-fingerprint me-1"></i>Fingerprint
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-primary-subtle text-primary border border-primary px-3 py-2">
                                        <i class="bi bi-credit-card-2-front me-1"></i>RFID Card
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white py-3">
            <nav>
                <ul class="pagination justify-content-center mb-0">
                    <?php
                        $queryBase = $_GET;
                        for ($p = 1; $p <= $totalPages; $p++):
                            $queryBase['page'] = $p;
                            $url = 'log.php?' . http_build_query($queryBase);
                    ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e($url) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<script>
const IS_LIVE_ELIGIBLE = <?= $isLiveEligible ? 'true' : 'false' ?>;
const FILTER_SEARCH    = <?= json_encode(mb_strtolower($search)) ?>;
const FILTER_METHOD    = <?= json_encode($method) ?>;
const PER_PAGE_LIMIT   = <?= (int)$perPage ?>;

let totalLogCount     = <?= (int)$totalRows ?>;
let lastInsertedLogId = <?= !empty($logs) ? (int)$logs[0]['id_log'] : 0 ?>;

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
}

function formatDateTimeId(mysqlDateTime) {
    const dt = new Date(mysqlDateTime.replace(' ', 'T'));
    if (isNaN(dt.getTime())) {
        return { dateStr: mysqlDateTime, timeStr: '' };
    }
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const dd = String(dt.getDate()).padStart(2, '0');
    const mon = months[dt.getMonth()];
    const yyyy = dt.getFullYear();
    const hh = String(dt.getHours()).padStart(2, '0');
    const mm = String(dt.getMinutes()).padStart(2, '0');
    const ss = String(dt.getSeconds()).padStart(2, '0');
    return {
        dateStr: `${dd} ${mon} ${yyyy}`,
        timeStr: `${hh}:${mm}:${ss} WIB`
    };
}

function matchesCurrentFilter(log) {
    if (FILTER_METHOD && (log.in_method || '').toLowerCase() !== FILTER_METHOD) {
        return false;
    }
    if (FILTER_SEARCH) {
        const hay = `${log.nip || ''} ${log.nik || ''} ${log.nama_karyawan || ''} ${log.divisi_karyawan || ''}`.toLowerCase();
        if (!hay.includes(FILTER_SEARCH)) {
            return false;
        }
    }
    return true;
}

function renumberRows() {
    const rows = document.querySelectorAll('#logTableBody tr[data-log-id]');
    rows.forEach((tr, index) => {
        const numCell = tr.querySelector('.row-num');
        if (numCell) numCell.textContent = index + 1;
    });
}

function prependLiveLog(log) {
    if (!log || !log.id_log) return;
    const logId = Number(log.id_log);
    if (logId <= lastInsertedLogId) return;
    lastInsertedLogId = logId;

    if (!matchesCurrentFilter(log)) return;

    totalLogCount += 1;
    const counterEl = document.getElementById('totalLogCounter');
    if (counterEl) {
        counterEl.textContent = totalLogCount.toLocaleString('en-US');
    }

    if (!IS_LIVE_ELIGIBLE) return;

    const tbody = document.getElementById('logTableBody');
    if (!tbody) return;

    const emptyRow = document.getElementById('emptyLogRow');
    if (emptyRow) emptyRow.remove();

    const { dateStr, timeStr } = formatDateTimeId(log.in_time || '');
    const foto = log.foto_karyawan ? escapeHtml(log.foto_karyawan) : 'https://placehold.co/60x80?text=3x4';
    const methodBadge = (log.in_method || '').toLowerCase() === 'finger'
        ? `<span class="badge bg-success-subtle text-success border border-success px-3 py-2">
               <i class="bi bi-fingerprint me-1"></i>Fingerprint
           </span>`
        : `<span class="badge bg-primary-subtle text-primary border border-primary px-3 py-2">
               <i class="bi bi-credit-card-2-front me-1"></i>RFID Card
           </span>`;

    const tr = document.createElement('tr');
    tr.setAttribute('data-log-id', String(logId));
    tr.className = 'row-live-new';
    tr.innerHTML = `
        <td class="row-num">1</td>
        <td>
            <div class="fw-semibold">${escapeHtml(dateStr)}</div>
            <small class="text-muted">${escapeHtml(timeStr)}</small>
        </td>
        <td>
            <img src="${foto}" alt="Foto" class="rounded border" style="width:45px;height:60px;object-fit:cover;">
        </td>
        <td>
            <a href="karyawan_detail.php?nip=${encodeURIComponent(log.nip || '')}" class="fw-bold text-decoration-none">
                ${escapeHtml(log.nama_karyawan)}
            </a>
            <span class="badge bg-success ms-1">BARU</span>
        </td>
        <td>
            <div><span class="badge bg-light text-dark border">NIP: ${escapeHtml(log.nip)}</span></div>
            <small class="text-muted">NIK: ${escapeHtml(log.nik)}</small>
        </td>
        <td>${escapeHtml(log.divisi_karyawan)}</td>
        <td>${methodBadge}</td>
    `;

    tbody.insertBefore(tr, tbody.firstChild);

    // Pertahankan jumlah baris per halaman sesuai pagination
    const allDataRows = tbody.querySelectorAll('tr[data-log-id]');
    if (allDataRows.length > PER_PAGE_LIMIT) {
        allDataRows[allDataRows.length - 1].remove();
    }

    renumberRows();
}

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
            if (payload.event_type === 'LOG_INSERTED' && payload.new_log) {
                prependLiveLog(payload.new_log);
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
