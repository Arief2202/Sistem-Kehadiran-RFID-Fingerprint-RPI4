<!DOCTYPE html>
<html lang="id" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="google" content="notranslate">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mixing Room Door Terminal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        * {
            cursor: none !important;
        }
        html, body {
            height: 100%;
            margin: 0;
            background: radial-gradient(circle at top, #1b263b 0%, #0d1b2a 100%);
            color: #f8f9fa;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            overflow: hidden;
            user-select: none;
        }
        .kiosk-wrapper {
            height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 2rem 3rem;
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.14);
            backdrop-filter: blur(12px);
            border-radius: 24px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.35);
        }
        .pulse-ring {
            width: 110px;
            height: 110px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(13, 202, 240, 0.14);
            border: 2px solid rgba(13, 202, 240, 0.5);
            animation: pulseGlow 2.2s infinite;
        }
        @keyframes pulseGlow {
            0% { box-shadow: 0 0 0 0 rgba(13, 202, 240, 0.45); }
            70% { box-shadow: 0 0 0 22px rgba(13, 202, 240, 0); }
            100% { box-shadow: 0 0 0 0 rgba(13, 202, 240, 0); }
        }
        .emp-photo {
            width: 180px;
            height: 240px;
            object-fit: cover;
            border-radius: 16px;
            border: 3px solid rgba(255, 255, 255, 0.25);
            background-color: #1e293b;
        }
        .clock-time {
            font-size: 2.2rem;
            font-weight: 700;
            letter-spacing: 1px;
        }
    </style>
</head>
<body>
<div class="kiosk-wrapper">
    <!-- Top Bar -->
    <div class="d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-3">
            <div class="bg-info text-dark rounded-3 p-2 d-flex align-items-center justify-content-center" style="width:46px;height:46px;">
                <i class="bi bi-shield-lock-fill fs-4"></i>
            </div>
            <div>
                <div class="fw-bold fs-5 tracking-wide">MIXING ROOM ACCESS CONTROL</div>
                <div class="small text-info">Automated Biometric & RFID Gate</div>
            </div>
        </div>
        <div class="text-end">
            <div id="clockTime" class="clock-time">00:00:00</div>
            <div id="clockDate" class="small text-secondary">-</div>
        </div>
    </div>

    <!-- Center Dynamic View -->
    <div id="screenContainer" class="my-auto">
        <div class="glass-card p-5 text-center mx-auto" style="max-width: 780px;">
            <div class="d-flex justify-content-center gap-4 mb-4">
                <div class="pulse-ring">
                    <i class="bi bi-credit-card-2-front text-info" style="font-size: 3rem;"></i>
                </div>
                <div class="pulse-ring">
                    <i class="bi bi-fingerprint text-info" style="font-size: 3rem;"></i>
                </div>
            </div>
            <h1 class="fw-bold mb-3">Please Tap Your Card or Place Your Finger</h1>
            <p class="fs-5 text-light opacity-75 mb-0">
                Tempelkan kartu RFID atau sidik jari Anda untuk membuka pintu Mixing Room
            </p>
        </div>
    </div>

    <!-- Bottom Status Bar -->
    <div class="d-flex justify-content-between align-items-center small text-secondary">
        <div><i class="bi bi-circle-fill text-success me-2"></i>System Online & Ready</div>
        <div id="connStatus">Connecting WebSocket...</div>
    </div>
</div>

<script>
function updateClock() {
    const now = new Date();
    const hh = String(now.getHours()).padStart(2, '0');
    const mm = String(now.getMinutes()).padStart(2, '0');
    const ss = String(now.getSeconds()).padStart(2, '0');
    document.getElementById('clockTime').textContent = `${hh}:${mm}:${ss}`;

    document.getElementById('clockDate').textContent = now.toLocaleDateString('id-ID', {
        weekday: 'long', day: '2-digit', month: 'long', year: 'numeric'
    });
}
setInterval(updateClock, 1000);
updateClock();

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
}

function renderScreen(state) {
    const container = document.getElementById('screenContainer');

    if (state.mode === 'GRANTED' && state.employee) {
        const emp = state.employee;
        const foto = emp.foto_karyawan ? escapeHtml(emp.foto_karyawan) : 'https://placehold.co/180x240?text=3x4';
        const methodBadge = (state.method || '').toLowerCase() === 'finger'
            ? '<span class="badge bg-success fs-6 px-3 py-2"><i class="bi bi-fingerprint me-1"></i>FINGERPRINT</span>'
            : '<span class="badge bg-primary fs-6 px-3 py-2"><i class="bi bi-credit-card-2-front me-1"></i>RFID CARD</span>';

        container.innerHTML = `
            <div class="glass-card p-4 p-md-5 mx-auto border-success" style="max-width: 820px; border-width: 2px;">
                <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom border-secondary">
                    <span class="badge bg-success fs-5 px-3 py-2"><i class="bi bi-check-circle-fill me-2"></i>ACCESS GRANTED</span>
                    ${methodBadge}
                </div>
                <div class="row g-4 align-items-center">
                    <div class="col-md-4 text-center">
                        <img src="${foto}" class="emp-photo shadow" alt="Foto Karyawan">
                    </div>
                    <div class="col-md-8">
                        <div class="text-success fw-semibold mb-1">Selamat Bekerja,</div>
                        <h1 class="fw-bold display-6 mb-2">${escapeHtml(emp.nama_karyawan)}</h1>
                        <div class="fs-4 text-info mb-3">${escapeHtml(emp.divisi_karyawan)}</div>
                        <div class="p-3 rounded-3" style="background: rgba(0,0,0,0.25);">
                            <div class="mb-2 pb-2 border-bottom border-secondary border-opacity-50">
                                <small class="text-secondary d-block">NIP</small>
                                <span class="fs-5 fw-semibold text-break" style="font-variant-numeric: tabular-nums;">${escapeHtml(emp.nip)}</span>
                            </div>
                            <div>
                                <small class="text-secondary d-block">NIK</small>
                                <span class="fs-5 fw-semibold text-break" style="font-variant-numeric: tabular-nums;">${escapeHtml(emp.nik)}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>`;
        return;
    }

    if (state.mode === 'DENIED') {
        container.innerHTML = `
            <div class="glass-card p-5 text-center mx-auto border-danger" style="max-width: 740px; border-width: 2px;">
                <div class="text-danger mb-3">
                    <i class="bi bi-x-octagon-fill" style="font-size: 5rem;"></i>
                </div>
                <h1 class="fw-bold text-danger mb-2">ACCESS DENIED</h1>
                <p class="fs-4 text-light opacity-75 mb-0">${escapeHtml(state.subtitle)}</p>
            </div>`;
        return;
    }

    if (state.mode === 'REGISTERING') {
        const emp = state.employee || {};
        let badgeHtml = '<span class="badge bg-warning text-dark fs-6 px-3 py-2"><span class="spinner-border spinner-border-sm me-2"></span>MENUNGGU SCAN SENSOR</span>';
        let iconHtml = state.reg_type === 'FINGER'
            ? '<i class="bi bi-fingerprint text-warning" style="font-size: 4.5rem;"></i>'
            : '<i class="bi bi-credit-card-2-front text-warning" style="font-size: 4.5rem;"></i>';

        if (state.reg_status === 'SUCCESS') {
            badgeHtml = '<span class="badge bg-success fs-6 px-3 py-2"><i class="bi bi-check-circle-fill me-1"></i>BERHASIL TERSIMPAN</span>';
            iconHtml = '<i class="bi bi-check-circle-fill text-success" style="font-size: 4.5rem;"></i>';
        } else if (state.reg_status === 'ERROR') {
            badgeHtml = '<span class="badge bg-danger fs-6 px-3 py-2"><i class="bi bi-exclamation-triangle-fill me-1"></i>GAGAL</span>';
            iconHtml = '<i class="bi bi-exclamation-triangle-fill text-danger" style="font-size: 4.5rem;"></i>';
        }

        container.innerHTML = `
            <div class="glass-card p-5 text-center mx-auto border-warning" style="max-width: 780px; border-width: 2px;">
                <div class="mb-3">${badgeHtml}</div>
                <div class="my-3">${iconHtml}</div>
                <h2 class="fw-bold mb-2">${escapeHtml(state.title)}</h2>
                <p class="fs-5 text-info mb-3">${escapeHtml(emp.nama_karyawan || '')} (${escapeHtml(emp.nip || '')})</p>
                <p class="fs-5 text-light opacity-75 mb-0">${escapeHtml(state.subtitle)}</p>
            </div>`;
        return;
    }

    container.innerHTML = `
        <div class="glass-card p-5 text-center mx-auto" style="max-width: 780px;">
            <div class="d-flex justify-content-center gap-4 mb-4">
                <div class="pulse-ring">
                    <i class="bi bi-credit-card-2-front text-info" style="font-size: 3rem;"></i>
                </div>
                <div class="pulse-ring">
                    <i class="bi bi-fingerprint text-info" style="font-size: 3rem;"></i>
                </div>
            </div>
            <h1 class="fw-bold mb-3">${escapeHtml(state.title)}</h1>
            <p class="fs-5 text-light opacity-75 mb-0">${escapeHtml(state.subtitle)}</p>
        </div>`;
}

function connectWebSocket() {
    const wsHost = window.location.hostname;
    const statusEl = document.getElementById('connStatus');
    const ws = new WebSocket(`ws://${wsHost}:5000/ws`);

    ws.onopen = () => {
        statusEl.innerHTML = '<span class="text-success">WebSocket Connected (Real-Time)</span>';
    };

    ws.onmessage = (event) => {
        try {
            const state = JSON.parse(event.data);
            renderScreen(state);
        } catch (err) {
            console.error('Invalid WS payload:', err);
        }
    };

    ws.onclose = () => {
        statusEl.innerHTML = '<span class="text-warning">WebSocket Disconnected. Reconnecting...</span>';
        setTimeout(connectWebSocket, 2000);
    };

    ws.onerror = () => {
        ws.close();
    };
}

connectWebSocket();
</script>
</body>
</html>
