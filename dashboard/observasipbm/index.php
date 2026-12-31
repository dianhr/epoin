<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$OBS_MODE   = isset($OBS_MODE) && in_array($OBS_MODE, ['self_assessment', 'asesor'], true) ? $OBS_MODE : 'observasi';
$isSelf     = ($OBS_MODE === 'self_assessment');
$isAsesor   = ($OBS_MODE === 'asesor');
$isAdminMode = (!$isSelf && !$isAsesor);

if ($isSelf || $isAsesor) {
    // Mode Self-Assessment atau Asesor Guru: hanya role guru / walas dengan id_guru valid
    if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['guru', 'walas'], true) || empty($_SESSION['id_guru'])) {
        header('Location: ../login.php');
        exit;
    }
} else {
    // Mode Observasi Admin: hanya role admin
    if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
        header('Location: ../../login.php');
        exit;
    }
}

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/observasi_db.php';

// Buat tabel otomatis bila belum ada
$tableError = '';
try {
    obs_ensure_tables($conn);
} catch (Throwable $e) {
    $tableError = $e->getMessage();
}

// Token CSRF untuk request simpan/hapus
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$obsCsrf   = $_SESSION['csrf_token'];
$obsLoadId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$obsMaster = $tableError === '' ? obs_master($conn) : [
    'sekolah' => 'SMK Negeri 1 Cikampek', 'tahunList' => [], 'tahunAktif' => '',
    'kepsek' => ['nama' => '', 'nip' => ''], 'guru' => [], 'kelas' => [], 'mapel' => [], 'gmk' => [],
];

$obsLockedGuru       = null;
$obsLockedSupervisor = null;
$obsAsesiNames       = null;
$obsPreselectAsesi   = null;
$obsSelfSeed         = null;
$obsSelfMeta         = null;

if ($isSelf) {
    $sessGuruId = (int)$_SESSION['id_guru'];
    foreach ($obsMaster['guru'] as $gRow) {
        if ((int)$gRow['id_guru'] === $sessGuruId) {
            $obsLockedGuru = $gRow;
            break;
        }
    }
} elseif ($isAsesor) {
    $sessGuruId = (int)$_SESSION['id_guru'];
    $asesiIds   = obs_asesor_get_asesi_ids($conn, $sessGuruId);
    if (empty($asesiIds)) {
        header('Location: index.php');
        exit;
    }
    $reqAsesiId = (int)($_GET['asesi'] ?? 0);
    $obsAsesiNames = [];
    foreach ($obsMaster['guru'] as $gRow) {
        $gid = (int)$gRow['id_guru'];
        if ($gid === $sessGuruId) {
            $obsLockedSupervisor = $gRow;
        }
        if (in_array($gid, $asesiIds, true)) {
            $obsAsesiNames[] = $gRow['nama_guru'];
            if ($reqAsesiId > 0 && $gid === $reqAsesiId) {
                $obsPreselectAsesi = $gRow;
            }
        }
    }

    // Jika asesor klik "Mulai Observasi" (belum ada id observasi), muat otomatis isian Self-Assessment terakhir milik asesi
    if ($obsLoadId === 0 && $reqAsesiId > 0 && in_array($reqAsesiId, $asesiIds, true)) {
        $stSf = $conn->prepare("
            SELECT id_observasi, nilai_rata, predikat, tanggal_observasi
            FROM observasi_pbm
            WHERE jenis = 'self_assessment' AND id_guru = ?
            ORDER BY updated_at DESC, id_observasi DESC
            LIMIT 1
        ");
        if ($stSf) {
            $stSf->bind_param('i', $reqAsesiId);
            if ($stSf->execute()) {
                $sfRow = $stSf->get_result()->fetch_assoc();
                if ($sfRow) {
                    $seed = obs_get($conn, (int)$sfRow['id_observasi'], 'self_assessment', $reqAsesiId);
                    if ($seed) {
                        $seed['id'] = null; // Jangan menimpa data self_assessment milik asesi saat asesor klik Simpan
                        $seed['jenis'] = 'observasi';
                        if ($obsLockedSupervisor) {
                            $seed['identity']['supervisor']    = $obsLockedSupervisor['nama_guru'] ?? '';
                            $seed['identity']['nipSupervisor'] = $obsLockedSupervisor['nip'] ?? '';
                        }
                        $obsSelfSeed = $seed;
                        $obsSelfMeta = [
                            'nama'     => $seed['identity']['namaGuru'] ?? ($obsPreselectAsesi['nama_guru'] ?? ''),
                            'nilai'    => number_format((float)$sfRow['nilai_rata'], 2),
                            'predikat' => (string)($sfRow['predikat'] ?? '-'),
                            'tanggal'  => (string)($sfRow['tanggal_observasi'] ?? ''),
                        ];
                    }
                }
            }
            $stSf->close();
        }
    }
}

$obsApiUrl    = $isSelf ? '../dashboard/observasipbm/api.php' : ($isAsesor ? '../dashboard/observasipbm/api.php?mode=asesor' : 'api.php');
$obsPageUrl   = $isSelf ? 'self_observasi.php' : ($isAsesor ? 'asesor_observasi.php' : 'index.php');
$obsBackUrl   = ($isSelf || $isAsesor) ? 'index.php' : '../admin.php';
$obsBackLabel = ($isSelf || $isAsesor) ? 'Beranda Guru' : 'Admin';
$obsDraftKey  = $isSelf
    ? ('instrumen_self_observasi_v2_' . (int)($_SESSION['id_guru'] ?? 0))
    : ($isAsesor ? ('instrumen_asesor_obs_v2_' . (int)($_SESSION['id_guru'] ?? 0) . '_' . (int)($_GET['asesi'] ?? 0)) : 'instrumen_supervisi_data_v2');
$obsPageTitle = $isSelf
    ? 'Self-Assessment Observasi Pembelajaran (PM & Panca Waluya)'
    : ($isAsesor ? 'Observasi PBM Asesor (Supervisor) - SMKN 1 Cikampek' : 'Instrumen Supervisi Guru & Observasi Pembelajaran Mendalam (PM)');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($obsPageTitle) ?></title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts - Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- SheetJS for Excel Export -->
    <!-- Tom Select (autocomplete dropdown) -->
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.default.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                    colors: {
                        brand: {
                            50: '#f0f7ff',
                            100: '#e0effe',
                            500: '#0284c7',
                            600: '#0284c7',
                            700: '#0369a1',
                            800: '#075985',
                            900: '#0c4a6e',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        /* CSS Print Stylesheet untuk Format Laporan Resmi */
        @media print {
            @page {
                size: 215mm 330mm;
                margin: 12mm 14mm;
            }
            body {
                background: white !important;
                color: black !important;
                font-size: 9.5pt;
                line-height: 1.35;
            }
            main {
                max-width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .print-only {
                display: block !important;
            }
            .page-break {
                page-break-before: always;
                break-before: page;
            }
            .print-keep-together {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            .print-rekap-head {
                break-after: avoid !important;
                page-break-after: avoid !important;
                padding-bottom: 6px !important;
                margin-bottom: 8px !important;
            }
            .print-rekap-head h2 {
                font-size: 12pt !important;
            }
            .card-box {
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 0 8px 0 !important;
            }
            .tab-content {
                display: block !important;
            }
            .print-identity-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 9pt;
                margin-bottom: 10px;
            }
            .print-identity-table td {
                padding: 2.5px 4px;
                vertical-align: top;
            }
            .print-identity-table td.lbl {
                width: 17%;
                font-weight: 600;
                color: #1e293b;
                white-space: nowrap;
            }
            .print-identity-table td.sep {
                width: 1.5%;
                text-align: center;
            }
            .print-identity-table td.val {
                width: 31.5%;
            }
            .print-compact-section {
                margin-bottom: 10px !important;
            }
            .print-compact-table th,
            .print-compact-table td {
                padding: 4px 6px !important;
                font-size: 9pt !important;
            }
            .print-compact-table th:last-child,
            .print-compact-table td:last-child {
                white-space: nowrap !important;
                width: 1% !important;
            }
            .print-predikat-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
                padding: 6px !important;
                gap: 6px !important;
                margin-bottom: 10px !important;
            }
            .print-predikat-grid > div {
                padding: 4px !important;
            }
            .print-sign-block {
                padding-top: 8px !important;
                margin-top: 8px !important;
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            .print-sign-col {
                min-height: 92px !important;
            }
            textarea {
                border: 1px solid #cbd5e1 !important;
                border-radius: 4px !important;
                resize: none !important;
                background: transparent !important;
                padding: 4px 6px !important;
                font-size: 9pt !important;
                min-height: 36px !important;
                height: auto !important;
            }
            textarea::placeholder,
            input::placeholder {
                color: transparent !important;
                opacity: 0 !important;
            }
            input[type="text"], input[type="date"], select {
                border: none !important;
                background: transparent !important;
                padding: 0 !important;
            }
        }

        /* Tom Select: samakan tampilan dengan input lain */
        .ts-wrapper .ts-control {
            border-radius: 0.75rem;
            border-color: #e2e8f0;
            background: #f8fafc;
            padding: 0.5rem 0.75rem;
            font-size: 0.875rem;
            font-weight: 500;
            box-shadow: none;
        }
        .ts-wrapper.focus .ts-control { border-color: #3b82f6; box-shadow: 0 0 0 2px rgba(59,130,246,.35); background: #fff; }
        .ts-dropdown { border-radius: 0.75rem; font-size: 0.875rem; z-index: 60; }
        @media print { .ts-wrapper .ts-control { border: none !important; background: transparent !important; padding: 0 !important; } .ts-wrapper .clear-button { display: none !important; } }

        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: #f1f5f9;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased min-h-screen flex flex-col">

    <!-- Toast Notification -->
    <div id="toast" class="fixed bottom-5 right-5 z-50 transform translate-y-20 opacity-0 transition-all duration-300 ease-in-out bg-slate-900 text-white px-5 py-3 rounded-xl shadow-2xl flex items-center space-x-3 pointer-events-none">
        <i id="toast-icon" class="fas fa-check-circle text-emerald-400 text-lg"></i>
        <span id="toast-message" class="text-sm font-medium">Pesan notifikasi</span>
    </div>

    <!-- Custom Modal Confirm Reset -->
    <div id="modal-confirm" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-100 transform transition-all scale-95 opacity-0" id="modal-box">
            <div class="w-12 h-12 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center mb-4 text-xl">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h3 class="text-lg font-bold text-slate-900 mb-2">Konfirmasi Kosongkan Data</h3>
            <p class="text-sm text-slate-600 mb-6">Apakah Anda yakin ingin menghapus seluruh isian instrumen? Tindakan ini tidak dapat dibatalkan.</p>
            <div class="flex justify-end space-x-3">
                <button onclick="closeResetModal()" class="px-4 py-2 rounded-xl text-slate-600 bg-slate-100 hover:bg-slate-200 text-sm font-semibold transition">Batal</button>
                <button onclick="executeResetData()" class="px-4 py-2 rounded-xl text-white bg-rose-600 hover:bg-rose-700 text-sm font-semibold transition shadow-md shadow-rose-200">Ya, Kosongkan</button>
            </div>
        </div>
    </div>

    <!-- Modal Riwayat Observasi (database) -->
    <div id="modal-riwayat" class="no-print fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-3xl w-full max-h-[85vh] flex flex-col shadow-2xl border border-slate-100">
            <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100">
                <h3 class="text-base font-bold text-slate-900"><i class="fas fa-history text-blue-600 mr-2"></i>Riwayat Observasi Tersimpan</h3>
                <button onclick="closeRiwayat()" class="text-slate-400 hover:text-slate-700 text-lg"><i class="fas fa-times"></i></button>
            </div>
            <div class="overflow-auto custom-scrollbar p-2">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase text-slate-500 bg-slate-50">
                        <tr>
                            <th class="py-2 px-3">Guru</th>
                            <th class="py-2 px-3">Mapel</th>
                            <th class="py-2 px-3">Tanggal</th>
                            <th class="py-2 px-3 text-center">Nilai</th>
                            <th class="py-2 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="riwayat-body" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>
    </div>

    <?php if ($isAdminMode): ?>
    <!-- Modal Monitoring Status Guru Observasi (Khusus Admin) -->
    <div id="modal-monitoring-guru" class="no-print fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-5xl w-full max-h-[90vh] flex flex-col shadow-2xl border border-slate-100 overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 bg-slate-50">
                <div>
                    <h3 class="text-base font-bold text-slate-900"><i class="fas fa-user-check text-teal-600 mr-2"></i>Status Pengisian Observasi Guru &amp; Self-Assessment TU</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Pantau guru dan pegawai TU yang sudah maupun belum mengisi observasi / self-assessment</p>
                </div>
                <div class="flex items-center gap-2">
                    <button onclick="exportMonitoringExcel()" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold flex items-center gap-1.5 transition">
                        <i class="fas fa-file-excel"></i><span>Export Excel</span>
                    </button>
                    <button onclick="closeMonitoringGuru()" class="text-slate-400 hover:text-slate-700 text-lg px-2"><i class="fas fa-times"></i></button>
                </div>
            </div>

            <!-- Ringkasan Statistik -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 px-5 py-3.5 bg-white border-b border-slate-100">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[11px] font-semibold uppercase text-slate-500">Total Guru &amp; TU</div>
                    <div id="mon-total" class="text-2xl font-extrabold text-slate-800">0</div>
                </div>
                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                    <div class="text-[11px] font-semibold uppercase text-emerald-700">Sudah Mengisi</div>
                    <div id="mon-sudah" class="text-2xl font-extrabold text-emerald-700">0</div>
                </div>
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200">
                    <div class="text-[11px] font-semibold uppercase text-rose-700">Belum Mengisi</div>
                    <div id="mon-belum" class="text-2xl font-extrabold text-rose-700">0</div>
                </div>
                <div class="p-3 rounded-xl bg-blue-50 border border-blue-200">
                    <div class="text-[11px] font-semibold uppercase text-blue-700">Capaian</div>
                    <div id="mon-persen" class="text-2xl font-extrabold text-blue-700">0%</div>
                </div>
            </div>

            <!-- Filter & Pencarian -->
            <div class="px-5 py-3 bg-slate-50/70 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap gap-1.5" id="mon-filter-bar">
                    <button type="button" onclick="setMonFilter('all', this)" class="mon-filter-btn px-3 py-1.5 rounded-full text-xs font-semibold bg-slate-900 text-white transition">Semua</button>
                    <button type="button" onclick="setMonFilter('sudah', this)" class="mon-filter-btn px-3 py-1.5 rounded-full text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 transition">Sudah Mengisi</button>
                    <button type="button" onclick="setMonFilter('belum', this)" class="mon-filter-btn px-3 py-1.5 rounded-full text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 transition">Belum Mengisi</button>
                    <button type="button" onclick="setMonFilter('self', this)" class="mon-filter-btn px-3 py-1.5 rounded-full text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 transition">Self-Assessment</button>
                    <button type="button" onclick="setMonFilter('obs', this)" class="mon-filter-btn px-3 py-1.5 rounded-full text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 transition">Observasi Admin</button>
                    <button type="button" onclick="setMonFilter('guru', this)" class="mon-filter-btn px-3 py-1.5 rounded-full text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 transition">Khusus Guru</button>
                    <button type="button" onclick="setMonFilter('tu', this)" class="mon-filter-btn px-3 py-1.5 rounded-full text-xs font-semibold bg-white border border-amber-300 text-amber-800 hover:bg-amber-50 transition">Khusus TU</button>
                </div>
                <div class="relative w-full sm:w-64">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" id="mon-search" oninput="renderMonitoringGuru()" placeholder="Cari nama / NIP / mapel / jabatan..." class="w-full pl-8 pr-3 py-1.5 text-xs rounded-lg border border-slate-200 bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none">
                </div>
            </div>

            <!-- Tabel Daftar Guru & TU -->
            <div class="overflow-auto custom-scrollbar flex-1 p-2">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase text-slate-500 bg-slate-50 sticky top-0">
                        <tr>
                            <th class="py-2.5 px-3 w-10">No</th>
                            <th class="py-2.5 px-3">Nama Guru / TU &amp; NIP</th>
                            <th class="py-2.5 px-3">Mapel / Jabatan</th>
                            <th class="py-2.5 px-3 text-center">Status</th>
                            <th class="py-2.5 px-3">Jenis Pengisian</th>
                            <th class="py-2.5 px-3 text-center">Nilai Terakhir</th>
                            <th class="py-2.5 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="monitoring-guru-body" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Pengaturan Asesor & Asesi (Khusus Admin) -->
    <div id="modal-asesor-mapping" class="no-print fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-5xl w-full max-h-[90vh] flex flex-col shadow-2xl border border-slate-100 overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 bg-slate-50">
                <div>
                    <h3 class="text-base font-bold text-slate-900"><i class="fas fa-user-tie text-amber-600 mr-2"></i>Pengaturan Asesor &amp; Asesi Observasi PBM</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Tetapkan guru yang bertugas sebagai Asesor (Supervisor) dan daftar guru Asesi yang akan diobservasi</p>
                </div>
                <button onclick="closeAsesorMappingModal()" class="text-slate-400 hover:text-slate-700 text-lg px-2"><i class="fas fa-times"></i></button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-0 flex-1 overflow-hidden">
                <!-- Panel Kiri: Form Tambah Penugasan -->
                <div class="lg:col-span-5 p-4 border-b lg:border-b-0 lg:border-r border-slate-100 flex flex-col overflow-hidden bg-slate-50/40">
                    <div class="mb-3">
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">1. Pilih Guru Asesor (Supervisor)</label>
                        <select id="map-asesor-select" onchange="renderAsesorChecklist()" class="w-full text-xs rounded-lg border border-slate-300 bg-white px-3 py-2 focus:ring-2 focus:ring-amber-500 focus:outline-none">
                            <option value="">-- Pilih Guru Asesor --</option>
                        </select>
                    </div>

                    <div class="mb-2 flex items-center justify-between">
                        <label class="text-xs font-bold uppercase text-slate-600">2. Pilih Guru Asesi (Bisa Banyak)</label>
                        <span id="map-selected-count" class="text-[11px] font-bold text-amber-700 bg-amber-100 px-2 py-0.5 rounded-full">0 dipilih</span>
                    </div>
                    <input type="text" id="map-asesi-search" oninput="renderAsesorChecklist()" placeholder="Cari nama guru asesi..." class="w-full text-xs rounded-lg border border-slate-200 bg-white px-3 py-1.5 mb-2 focus:ring-2 focus:ring-amber-500 focus:outline-none">

                    <div id="map-asesi-checklist" class="flex-1 overflow-auto border border-slate-200 rounded-xl bg-white p-2 space-y-1 max-h-64 lg:max-h-none"></div>

                    <button type="button" onclick="saveAsesorMapping()" id="btn-save-mapping" class="mt-3 w-full py-2.5 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold transition shadow-md">
                        <i class="fas fa-save mr-1.5"></i>Simpan Penugasan Asesor &rarr; Asesi
                    </button>
                </div>

                <!-- Panel Kanan: Daftar Mapping Aktif -->
                <div class="lg:col-span-7 p-4 flex flex-col overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div class="text-xs font-bold uppercase text-slate-600">
                            Daftar Penugasan Aktif (<span id="map-total-count">0</span>)
                        </div>
                        <input type="text" id="map-table-search" oninput="renderAsesorMappings()" placeholder="Cari asesor / asesi..." class="text-xs rounded-lg border border-slate-200 bg-white px-3 py-1.5 w-48 focus:ring-2 focus:ring-amber-500 focus:outline-none">
                    </div>
                    <div class="flex-1 overflow-auto border border-slate-200 rounded-xl">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-slate-500 uppercase sticky top-0">
                                <tr>
                                    <th class="py-2 px-3">Asesor (Supervisor)</th>
                                    <th class="py-2 px-3">Asesi (Guru Dinilai)</th>
                                    <th class="py-2 px-3 text-right w-16">Hapus</th>
                                </tr>
                            </thead>
                            <tbody id="map-table-body" class="divide-y divide-slate-100"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- HEADER & TOOLBAR (NO-PRINT) -->
    <header class="no-print bg-slate-900 text-white sticky top-0 z-40 shadow-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center space-x-3">
                <a href="<?= htmlspecialchars($obsBackUrl) ?>" title="Kembali ke <?= htmlspecialchars($obsBackLabel) ?>" class="px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 hover:text-white text-xs font-semibold flex items-center space-x-2 transition">
                    <i class="fas fa-arrow-left"></i>
                    <span class="hidden sm:inline"><?= htmlspecialchars($obsBackLabel) ?></span>
                </a>
                <div class="w-10 h-10 rounded-xl <?= $isSelf ? 'bg-indigo-600 shadow-indigo-500/30' : 'bg-blue-600 shadow-blue-500/30' ?> text-white flex items-center justify-center font-bold text-xl shadow-lg">
                    <i class="fas fa-clipboard-check"></i>
                </div>
                <div>
                    <h1 class="font-bold text-base sm:text-lg leading-tight"><?= $isSelf ? 'Self-Assessment Observasi Pembelajaran' : ($isAsesor ? 'Observasi Pembelajaran (Mode Asesor)' : 'Supervisi & Observasi Pembelajaran') ?></h1>
                    <p class="text-xs text-slate-400"><?= $isSelf ? 'Form Penilaian Diri Guru Pra-Observasi (PM &amp; Panca Waluya)' : ($isAsesor ? 'Penilaian Observasi Guru Asesi yang Ditugaskan kepada Anda' : 'Instrumen Terpadu Kuantitatif &amp; Pembelajaran Mendalam (PM)') ?>
                        <span id="db-status" class="ml-2 px-2 py-0.5 rounded bg-slate-700 text-slate-300 font-semibold">Belum disimpan</span>
                    </p>
                </div>
            </div>

            <!-- Global Score Summary Badge -->
            <div class="flex items-center space-x-4 bg-slate-800/80 backdrop-blur border border-slate-700/60 rounded-xl px-4 py-2">
                <div class="text-right">
                    <div class="text-[10px] uppercase tracking-wider text-slate-400 font-semibold">Skor Rata-Rata Supervisi</div>
                    <div class="flex items-center justify-end space-x-2">
                        <span id="header-score" class="font-black text-xl text-emerald-400">0.00</span>
                        <span id="header-grade" class="px-2 py-0.5 rounded text-xs font-bold bg-slate-700 text-slate-300">-</span>
                    </div>
                </div>
            </div>

            <!-- Actions Toolbar -->
            <div class="flex items-center flex-wrap gap-2">
                <?php if ($isAdminMode): ?>
                <button onclick="openAsesorMappingModal()" title="Atur guru Asesor (Supervisor) dan guru Asesi" class="px-3 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 text-white text-xs font-semibold flex items-center space-x-2 transition shadow-md shadow-amber-900/30">
                    <i class="fas fa-user-tie"></i>
                    <span class="hidden sm:inline">Atur Asesor</span>
                </button>
                <button onclick="openMonitoringGuru()" title="Lihat daftar guru yang sudah &amp; belum mengisi observasi" class="px-3 py-2 rounded-lg bg-teal-600 hover:bg-teal-500 text-white text-xs font-semibold flex items-center space-x-2 transition shadow-md shadow-teal-900/30">
                    <i class="fas fa-user-check"></i>
                    <span class="hidden sm:inline">Status Guru</span>
                </button>
                <button onclick="fillDemoData()" title="Isi otomatis dengan data simulasi contoh" class="px-3 py-2 rounded-lg bg-amber-500/20 text-amber-300 hover:bg-amber-500/30 border border-amber-500/30 text-xs font-semibold flex items-center space-x-2 transition">
                    <i class="fas fa-magic"></i>
                    <span class="hidden sm:inline">Isi Simulasi</span>
                </button>
                <?php endif; ?>
                <button onclick="openRiwayat()" title="Riwayat data tersimpan di database" class="px-3 py-2 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-xs font-semibold flex items-center space-x-2 transition">
                    <i class="fas fa-history"></i>
                    <span class="hidden sm:inline">Riwayat</span>
                </button>
                <button onclick="newForm()" title="Buat observasi baru" class="px-3 py-2 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-xs font-semibold flex items-center space-x-2 transition">
                    <i class="fas fa-file"></i>
                    <span class="hidden sm:inline">Baru</span>
                </button>
                <button onclick="saveToDatabase()" id="btn-simpan" class="px-3 py-2 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-xs font-semibold flex items-center space-x-2 transition shadow-md shadow-blue-900/30">
                    <i class="fas fa-save"></i>
                    <span class="hidden sm:inline">Simpan</span>
                </button>
                <button onclick="openResetModal()" title="Kosongkan Form" class="px-3 py-2 rounded-lg bg-rose-500/20 text-rose-300 hover:bg-rose-500/30 border border-rose-500/30 text-xs font-semibold flex items-center space-x-2 transition">
                    <i class="fas fa-trash-alt"></i>
                </button>
                <button onclick="exportToExcel()" class="px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold flex items-center space-x-2 transition shadow-md shadow-emerald-900/30">
                    <i class="fas fa-file-excel"></i>
                    <span class="hidden sm:inline">Export Excel</span>
                </button>
                <button onclick="triggerPrint()" class="px-3.5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold flex items-center space-x-2 transition shadow-md shadow-indigo-900/30">
                    <i class="fas fa-print"></i>
                    <span>Cetak PDF</span>
                </button>
            </div>
        </div>
    </header>

    <!-- MAIN CONTAINER -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 flex-1 w-full">

        <?php if ($isAsesor && $obsSelfMeta): ?>
        <div class="no-print mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 flex flex-wrap items-center justify-between gap-3 shadow-sm">
            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded-xl bg-emerald-600 text-white flex items-center justify-center flex-shrink-0 mt-0.5">
                    <i class="fas fa-clipboard-check"></i>
                </div>
                <div>
                    <div class="text-sm font-bold text-emerald-900">
                        Isian Self-Assessment Asesi Dimuat sebagai Acuan Observasi
                    </div>
                    <div class="text-xs text-emerald-800 mt-0.5">
                        Menampilkan data penilaian diri milik <strong><?= htmlspecialchars($obsSelfMeta['nama']) ?></strong>
                        (Nilai Self-Assessment: <strong><?= htmlspecialchars($obsSelfMeta['nilai']) ?> / <?= htmlspecialchars($obsSelfMeta['predikat']) ?></strong><?= $obsSelfMeta['tanggal'] !== '' ? ' &bull; ' . htmlspecialchars($obsSelfMeta['tanggal']) : '' ?>).
                        Silakan tinjau/sesuaikan skor &amp; catatan observasi, lalu klik <strong>Simpan</strong> untuk menyimpan sebagai hasil Observasi Asesor.
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- PANEL IDENTITAS SATUAN PENDIDIKAN & GURU -->
        <section class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-5 mb-6 card-box">
            <div class="flex items-center justify-between mb-4 border-b border-slate-100 pb-3 no-print">
                <div class="flex items-center space-x-2 text-slate-800 font-bold text-base">
                    <i class="fas fa-id-card text-blue-600"></i>
                    <span>Identitas Pelaksanaan Supervisi & Observasi</span>
                </div>
                <span class="text-xs text-slate-400">Tersinkronisasi Otomatis ke Seluruh Form</span>
            </div>

            <!-- Print Header Banner (hanya tampil saat dicetak) -->
            <div class="hidden print-only mb-3 text-center border-b-2 border-slate-900 pb-2">
                <h2 class="text-base font-bold uppercase tracking-wide"><?= $isSelf ? 'INSTRUMEN SELF-ASSESSMENT SUPERVISI & OBSERVASI PEMBELAJARAN MENDALAM (PM)' : 'INSTRUMEN TERPADU SUPERVISI AKADEMIK & OBSERVASI PEMBELAJARAN MENDALAM (PM)' ?></h2>
                <p class="text-xs font-medium text-slate-700">Tahun Pelajaran <span id="print-tp">2026/2027</span></p>
            </div>

            <!-- Tabel Identitas Ringkas Khusus Cetak (2 pasang kolom, tidak memanjang ke bawah) -->
            <div class="hidden print-only">
                <table class="print-identity-table">
                    <tr>
                        <td class="lbl">Satuan Pendidikan</td><td class="sep">:</td><td class="val" id="print-id-sekolah">-</td>
                        <td class="lbl">Tahun Pelajaran</td><td class="sep">:</td><td class="val" id="print-id-tp">-</td>
                    </tr>
                    <tr>
                        <td class="lbl">Nama Guru</td><td class="sep">:</td><td class="val" id="print-id-guru">-</td>
                        <td class="lbl">Hari / Tanggal</td><td class="sep">:</td><td class="val" id="print-id-tanggal">-</td>
                    </tr>
                    <tr>
                        <td class="lbl">NIP Guru</td><td class="sep">:</td><td class="val" id="print-id-nip-guru">-</td>
                        <td class="lbl">Mata Pelajaran</td><td class="sep">:</td><td class="val" id="print-id-mapel">-</td>
                    </tr>
                    <tr>
                        <td class="lbl">Supervisor / Observer</td><td class="sep">:</td><td class="val" id="print-id-supervisor">-</td>
                        <td class="lbl">Kelas / Fase / Smt</td><td class="sep">:</td><td class="val" id="print-id-kelas">-</td>
                    </tr>
                    <tr>
                        <td class="lbl">NIP Supervisor</td><td class="sep">:</td><td class="val" id="print-id-nip-supervisor">-</td>
                        <td class="lbl">Kepala Sekolah</td><td class="sep">:</td><td class="val" id="print-id-kepsek">-</td>
                    </tr>
                    <tr>
                        <td class="lbl"></td><td class="sep"></td><td class="val"></td>
                        <td class="lbl">NIP Kepala Sekolah</td><td class="sep">:</td><td class="val" id="print-id-nip-kepsek">-</td>
                    </tr>
                </table>
            </div>

            <div class="no-print grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 text-sm">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Nama Satuan Pendidikan <span class="text-slate-400 font-normal">(dari database)</span></label>
                    <input type="text" id="identitas-sekolah" readonly class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 font-medium text-slate-700 cursor-not-allowed">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Tahun Pelajaran</label>
                    <select id="identitas-tp" onchange="handleIdentityInput('tp')" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:bg-white transition font-medium"></select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Hari / Tanggal Observasi</label>
                    <input type="date" id="identitas-tanggal-iso" onchange="handleIdentityInput('tanggal')" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:bg-white transition font-medium">
                    <p id="identitas-tanggal-teks" class="text-[11px] text-slate-400 mt-1"></p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Nama Guru Yang Disupervisi</label>
                    <select id="identitas-nama-guru" onchange="handleIdentityInput('guru')" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:bg-white transition font-medium"></select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">NIP Guru</label>
                    <input type="text" id="identitas-nip-guru" readonly class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 font-medium text-slate-700 cursor-not-allowed">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Mata Pelajaran</label>
                    <select id="identitas-mapel" onchange="handleIdentityInput('mapel')" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:bg-white transition font-medium"></select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Kelas</label>
                    <select id="identitas-kelas" onchange="handleIdentityInput('kelas')" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:bg-white transition font-medium"></select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Semester <span class="text-slate-400 font-normal">(Fase otomatis: <span id="identitas-fase">-</span>)</span></label>
                    <select id="identitas-semester" onchange="handleIdentityInput('semester')" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:bg-white transition font-medium">
                        <option value="Ganjil">Ganjil</option>
                        <option value="Genap">Genap</option>
                    </select>
                </div>
                <div></div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Nama Supervisor / Observer</label>
                    <select id="identitas-supervisor" onchange="handleIdentityInput('supervisor')" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:bg-white transition font-medium"></select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">NIP Supervisor</label>
                    <input type="text" id="identitas-nip-supervisor" readonly class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 font-medium text-slate-700 cursor-not-allowed">
                </div>
                <div></div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Nama Kepala Sekolah <span class="text-slate-400 font-normal">(Pengaturan Rapor)</span></label>
                    <input type="text" id="identitas-kepsek" readonly class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 font-medium text-slate-700 cursor-not-allowed">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">NIP Kepala Sekolah</label>
                    <input type="text" id="identitas-nip-kepsek" readonly class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2 font-medium text-slate-700 cursor-not-allowed">
                </div>
            </div>
        </section>

        <!-- NAVIGATION TABS (NO-PRINT) -->
        <div class="no-print border-b border-slate-200 mb-6 flex overflow-x-auto custom-scrollbar space-x-1 sm:space-x-2">
            <button onclick="switchTab('tab-perencanaan')" id="btn-tab-perencanaan" class="tab-btn px-4 py-3 rounded-t-xl font-semibold text-sm flex items-center space-x-2 whitespace-nowrap transition border-b-2 border-transparent hover:text-blue-600">
                <i class="fas fa-file-signature"></i>
                <span>1. Perencanaan (16)</span>
                <span id="badge-perencanaan" class="ml-1 text-[11px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-bold">0%</span>
            </button>
            <button onclick="switchTab('tab-proses')" id="btn-tab-proses" class="tab-btn px-4 py-3 rounded-t-xl font-semibold text-sm flex items-center space-x-2 whitespace-nowrap transition border-b-2 border-transparent hover:text-blue-600">
                <i class="fas fa-chalkboard-teacher"></i>
                <span>2. Proses Pembelajaran (48)</span>
                <span id="badge-proses" class="ml-1 text-[11px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-bold">0%</span>
            </button>
            <button onclick="switchTab('tab-penilaian')" id="btn-tab-penilaian" class="tab-btn px-4 py-3 rounded-t-xl font-semibold text-sm flex items-center space-x-2 whitespace-nowrap transition border-b-2 border-transparent hover:text-blue-600">
                <i class="fas fa-tasks"></i>
                <span>3. Penilaian (10)</span>
                <span id="badge-penilaian" class="ml-1 text-[11px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-bold">0%</span>
            </button>
            <button onclick="switchTab('tab-pm')" id="btn-tab-pm" class="tab-btn px-4 py-3 rounded-t-xl font-semibold text-sm flex items-center space-x-2 whitespace-nowrap transition border-b-2 border-transparent hover:text-blue-600">
                <i class="fas fa-brain"></i>
                <span>4. Observasi PM &amp; Panca Waluya (23)</span>
                <span id="badge-pm" class="ml-1 text-[11px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-bold">0%</span>
            </button>
            <button onclick="switchTab('tab-rekap')" id="btn-tab-rekap" class="tab-btn px-4 py-3 rounded-t-xl font-semibold text-sm flex items-center space-x-2 whitespace-nowrap transition border-b-2 border-transparent hover:text-blue-600">
                <i class="fas fa-poll"></i>
                <span>5. Rekap & Cetak Laporan</span>
            </button>
        </div>

        <!-- TAB CONTENT 1: PERENCANAAN -->
        <div id="tab-perencanaan" class="tab-pane space-y-4">
            <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200 card-box">
                <div class="flex flex-wrap items-center justify-between gap-4 mb-4 border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-lg font-bold text-slate-800">1. Supervisi Perencanaan Pembelajaran</h2>
                        <p class="text-xs text-slate-500">Evaluasi kelengkapan dokumen administrasi pembelajaran (Skala Skor 1 - 4 | SM = 64)</p>
                    </div>
                    <div class="flex items-center space-x-3 bg-slate-50 px-4 py-2 rounded-xl border border-slate-200">
                        <div class="text-right">
                            <span class="text-xs text-slate-500 block">Skor: <strong id="score-perencanaan-sp" class="text-slate-800">0</strong> / 64</span>
                            <span class="text-xs text-slate-500">Nilai: <strong id="score-perencanaan-nilai" class="text-blue-600 text-sm">0.00</strong></span>
                        </div>
                        <span id="grade-perencanaan" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-slate-200 text-slate-600">Predikat -</span>
                    </div>
                </div>

                <!-- Rubrik Kriteria Penilaian Info -->
                <div class="no-print bg-blue-50/60 border border-blue-100 rounded-xl p-3 mb-4 text-xs text-blue-900 grid grid-cols-1 sm:grid-cols-4 gap-2">
                    <div><strong>Skor 4:</strong> Ada/Sesuai & Terisi Lengkap</div>
                    <div><strong>Skor 3:</strong> Ada/Sesuai Sebagian Besar Terisi</div>
                    <div><strong>Skor 2:</strong> Ada/Sebagian Kecil Terisi</div>
                    <div><strong>Skor 1:</strong> Ada namun Belum Terisi / Tidak Ada</div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm border-collapse">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700 text-xs uppercase tracking-wider border-b border-slate-200">
                                <th class="py-3 px-3 w-12 text-center">No</th>
                                <th class="py-3 px-4 min-w-[240px]">Komponen / Dokumen Perencanaan</th>
                                <th class="py-3 px-3 w-44 text-center">Skor (1 - 4)</th>
                                <th class="py-3 px-4 min-w-[200px]">Deskripsi Catatan / Bukti Fisik</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-perencanaan" class="divide-y divide-slate-100">
                            <!-- Rendered dynamically -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB CONTENT 2: PROSES PEMBELAJARAN -->
        <div id="tab-proses" class="tab-pane hidden space-y-4">
            <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200 card-box">
                <div class="flex flex-wrap items-center justify-between gap-4 mb-4 border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-lg font-bold text-slate-800">2. Supervisi Proses Pembelajaran</h2>
                        <p class="text-xs text-slate-500">Observasi pelaksanaan pembelajaran di kelas (48 Butir | Skala Skor 1 - 4 | SM = 192)</p>
                    </div>
                    <div class="flex items-center space-x-3 bg-slate-50 px-4 py-2 rounded-xl border border-slate-200">
                        <div class="text-right">
                            <span class="text-xs text-slate-500 block">Skor: <strong id="score-proses-sp" class="text-slate-800">0</strong> / 192</span>
                            <span class="text-xs text-slate-500">Nilai: <strong id="score-proses-nilai" class="text-blue-600 text-sm">0.00</strong></span>
                        </div>
                        <span id="grade-proses" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-slate-200 text-slate-600">Predikat -</span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm border-collapse">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700 text-xs uppercase tracking-wider border-b border-slate-200">
                                <th class="py-3 px-3 w-12 text-center">No</th>
                                <th class="py-3 px-4 min-w-[280px]">Aspek Pengamatan Pembelajaran</th>
                                <th class="py-3 px-3 w-44 text-center">Skor (1 - 4)</th>
                                <th class="py-3 px-4 min-w-[200px]">Deskripsi Catatan Observasi</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-proses" class="divide-y divide-slate-100">
                            <!-- Rendered dynamically -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB CONTENT 3: PENILAIAN -->
        <div id="tab-penilaian" class="tab-pane hidden space-y-4">
            <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200 card-box">
                <div class="flex flex-wrap items-center justify-between gap-4 mb-4 border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-lg font-bold text-slate-800">3. Supervisi Penilaian Hasil Belajar</h2>
                        <p class="text-xs text-slate-500">Evaluasi perangkat dan pelaksanaan asesmen pembelajaran (10 Butir | SM = 40)</p>
                    </div>
                    <div class="flex items-center space-x-3 bg-slate-50 px-4 py-2 rounded-xl border border-slate-200">
                        <div class="text-right">
                            <span class="text-xs text-slate-500 block">Skor: <strong id="score-penilaian-sp" class="text-slate-800">0</strong> / 40</span>
                            <span class="text-xs text-slate-500">Nilai: <strong id="score-penilaian-nilai" class="text-blue-600 text-sm">0.00</strong></span>
                        </div>
                        <span id="grade-penilaian" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-slate-200 text-slate-600">Predikat -</span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm border-collapse">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700 text-xs uppercase tracking-wider border-b border-slate-200">
                                <th class="py-3 px-3 w-12 text-center">No</th>
                                <th class="py-3 px-4 min-w-[280px]">Komponen Penilaian / Asesmen</th>
                                <th class="py-3 px-3 w-44 text-center">Skor (1 - 4)</th>
                                <th class="py-3 px-4 min-w-[200px]">Deskripsi Catatan / Bukti Fisik</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-penilaian" class="divide-y divide-slate-100">
                            <!-- Rendered dynamically -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB CONTENT 4: OBSERVASI PEMBELAJARAN MENDALAM (PM) -->
        <div id="tab-pm" class="tab-pane hidden space-y-4">
            <div class="bg-white rounded-2xl p-5 shadow-sm border border-slate-200 card-box">
                <div class="flex flex-wrap items-center justify-between gap-4 mb-4 border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-lg font-bold text-slate-800">4. Instrumen Observasi Pembelajaran Mendalam (PM) &amp; Panca Waluya</h2>
                        <p class="text-xs text-slate-500">Observasi Kualitatif Deskriptif (23 Butir dalam 6 Kategori Utama, termasuk Pendidikan Karakter Panca Waluya)</p>
                    </div>
                    <div class="text-xs bg-indigo-50 text-indigo-700 px-3 py-1.5 rounded-lg border border-indigo-100 font-medium">
                        Fokus: Bukti Kualitatif & Refleksi Pembelajaran Bermakna
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm border-collapse">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700 text-xs uppercase tracking-wider border-b border-slate-200">
                                <th class="py-3 px-3 w-12 text-center">No</th>
                                <th class="py-3 px-4 min-w-[260px]">Aspek yang Diamati (Pembelajaran Mendalam)</th>
                                <th class="py-3 px-4 min-w-[250px]">Bukti Pembelajaran (Fakta Lapangan)</th>
                                <th class="py-3 px-4 min-w-[250px]">Catatan / Refleksi Supervisor</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-pm" class="divide-y divide-slate-100">
                            <!-- Rendered dynamically -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB CONTENT 5: REKAPITULASI & CETAK LAPORAN -->
        <div id="tab-rekap" class="tab-pane hidden space-y-6">
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 card-box">
                <!-- Judul + Ringkasan Nilai Kuantitatif (dijaga tetap menyatu saat cetak) -->
                <div class="print-keep-together mb-8 print-compact-section">
                <div class="border-b border-slate-200 pb-4 mb-6 print-rekap-head">
                    <h2 class="text-xl font-bold text-slate-900 text-center uppercase tracking-wide">REKAPITULASI HASIL SUPERVISI & OBSERVASI PEMBELAJARAN</h2>
                    <p class="text-center text-xs text-slate-500 mt-1">Laporan Komprehensif Evaluasi Kinerja Mengajar Guru</p>
                </div>

                <div>
                    <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider mb-3 flex items-center space-x-2">
                        <i class="fas fa-chart-line text-blue-600"></i>
                        <span>A. Rekapitulasi Penilaian Kuantitatif</span>
                    </h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm border border-slate-200 rounded-xl print-compact-table">
                            <thead class="bg-slate-100 text-slate-700 text-xs uppercase">
                                <tr>
                                    <th class="py-3 px-4 border-b">No</th>
                                    <th class="py-3 px-4 border-b">Domain Supervisi Akademik</th>
                                    <th class="py-3 px-4 border-b text-center">Skor Perolehan (SP)</th>
                                    <th class="py-3 px-4 border-b text-center">Skor Maksimal (SM)</th>
                                    <th class="py-3 px-4 border-b text-center">Nilai Akhir (100)</th>
                                    <th class="py-3 px-4 border-b text-center whitespace-nowrap min-w-[135px]">Predikat</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr>
                                    <td class="py-3 px-4 font-semibold text-center">1</td>
                                    <td class="py-3 px-4 font-medium">Supervisi Perencanaan Pembelajaran</td>
                                    <td class="py-3 px-4 text-center font-bold" id="rekap-perencanaan-sp">0</td>
                                    <td class="py-3 px-4 text-center font-medium">64</td>
                                    <td class="py-3 px-4 text-center font-bold text-blue-600" id="rekap-perencanaan-nilai">0.00</td>
                                    <td class="py-3 px-4 text-center" id="rekap-perencanaan-predikat font-bold"><span class="px-2 py-0.5 rounded text-xs bg-slate-100 text-slate-600">-</span></td>
                                </tr>
                                <tr>
                                    <td class="py-3 px-4 font-semibold text-center">2</td>
                                    <td class="py-3 px-4 font-medium">Supervisi Proses Pembelajaran</td>
                                    <td class="py-3 px-4 text-center font-bold" id="rekap-proses-sp">0</td>
                                    <td class="py-3 px-4 text-center font-medium">192</td>
                                    <td class="py-3 px-4 text-center font-bold text-blue-600" id="rekap-proses-nilai">0.00</td>
                                    <td class="py-3 px-4 text-center" id="rekap-proses-predikat font-bold"><span class="px-2 py-0.5 rounded text-xs bg-slate-100 text-slate-600">-</span></td>
                                </tr>
                                <tr>
                                    <td class="py-3 px-4 font-semibold text-center">3</td>
                                    <td class="py-3 px-4 font-medium">Supervisi Penilaian Hasil Belajar</td>
                                    <td class="py-3 px-4 text-center font-bold" id="rekap-penilaian-sp">0</td>
                                    <td class="py-3 px-4 text-center font-medium">40</td>
                                    <td class="py-3 px-4 text-center font-bold text-blue-600" id="rekap-penilaian-nilai">0.00</td>
                                    <td class="py-3 px-4 text-center" id="rekap-penilaian-predikat font-bold"><span class="px-2 py-0.5 rounded text-xs bg-slate-100 text-slate-600">-</span></td>
                                </tr>
                                <tr class="bg-slate-50/80 font-bold border-t-2 border-slate-300">
                                    <td colspan="2" class="py-3 px-4 text-right uppercase tracking-wider text-slate-700">Rata-Rata Nilai Supervisi Akademik</td>
                                    <td class="py-3 px-4 text-center" id="rekap-total-sp">0</td>
                                    <td class="py-3 px-4 text-center">296</td>
                                    <td class="py-3 px-4 text-center text-emerald-600 text-base" id="rekap-rata-nilai">0.00</td>
                                    <td class="py-3 px-4 text-center" id="rekap-rata-predikat"><span class="px-3 py-1 rounded-lg text-xs bg-slate-200 text-slate-700 font-extrabold">-</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                </div>

                <!-- Konversi Predikat Kriteria Info -->
                <div class="mb-8 p-4 bg-slate-50 border border-slate-200 rounded-xl text-xs grid grid-cols-2 md:grid-cols-4 gap-3 text-center font-medium print-keep-together print-predikat-grid">
                    <div class="p-2 bg-emerald-50 text-emerald-800 rounded-lg border border-emerald-200">
                        <strong class="block text-sm">A (Sangat Baik)</strong>
                        <span>86.00 – 100.00</span>
                    </div>
                    <div class="p-2 bg-blue-50 text-blue-800 rounded-lg border border-blue-200">
                        <strong class="block text-sm">B (Baik)</strong>
                        <span>70.00 – 85.99</span>
                    </div>
                    <div class="p-2 bg-amber-50 text-amber-800 rounded-lg border border-amber-200">
                        <strong class="block text-sm">C (Cukup)</strong>
                        <span>55.00 – 69.99</span>
                    </div>
                    <div class="p-2 bg-rose-50 text-rose-800 rounded-lg border border-rose-200">
                        <strong class="block text-sm">D (Kurang)</strong>
                        <span>&lt; 55.00</span>
                    </div>
                </div>

                <!-- Catatan & Tindak Lanjut Supervisi -->
                <div class="mb-8 space-y-4 print-compact-section print-keep-together">
                    <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider flex items-center space-x-2">
                        <i class="fas fa-comment-dots text-blue-600"></i>
                        <span>B. Catatan General & Rekomendasi Tindak Lanjut</span>
                    </h3>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Catatan Evaluasi / Catatan Umum Supervisor:</label>
                        <textarea id="rekap-catatan-umum" rows="3" oninput="handleRekapInput()" placeholder="Tuliskan catatan umum terkait kelebihan, aspek khas, dan hal penting dari proses observasi..." class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:bg-white text-sm transition"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Rencana Tindak Lanjut (RTL) & Pengembangan Keprofesian Guru:</label>
                        <textarea id="rekap-tindak-lanjut" rows="3" oninput="handleRekapInput()" placeholder="Tuliskan rekomendasi bimbingan, pelatihan, atau penyempurnaan perangkat pembelajaran..." class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 focus:bg-white text-sm transition"></textarea>
                    </div>
                </div>

                <!-- BLOK TANDA TANGAN (Siap Cetak PDF - F4) -->
                <div class="pt-6 border-t border-slate-200 print-sign-block">
                    <!-- Baris 1: Guru Mata Pelajaran & Supervisor / Observer -->
                    <div class="grid grid-cols-2 gap-8 text-center text-xs">
                        <!-- Kolom Guru -->
                        <div class="flex flex-col justify-between min-h-[130px] print-sign-col">
                            <div>
                                <p class="font-medium text-slate-600">&nbsp;<br>Guru Mata Pelajaran,</p>
                            </div>
                            <div>
                                <p id="sign-guru-nama" class="font-bold underline text-slate-900">Budi Santoso, S.Pd.</p>
                                <p class="text-slate-500">NIP. <span id="sign-guru-nip">19850512 201001 1 008</span></p>
                            </div>
                        </div>

                        <!-- Kolom Supervisor -->
                        <div class="flex flex-col justify-between min-h-[130px] print-sign-col">
                            <div>
                                <p class="font-medium text-slate-600"><span id="sign-lokasi-tgl">Cikampek, 23 November 2026</span><br>Supervisor / Observer,</p>
                            </div>
                            <div>
                                <p id="sign-supervisor-nama" class="font-bold underline text-slate-900">Drs. H. Ahmad Dahlan, M.Pd.</p>
                                <p class="text-slate-500">NIP. <span id="sign-supervisor-nip">19720315 199802 1 003</span></p>
                            </div>
                        </div>
                    </div>

                    <!-- Baris 2: Kepala Satuan Pendidikan (di bawah NIP Guru & Supervisor) -->
                    <div class="mt-6 flex justify-center text-center text-xs">
                        <div class="flex flex-col justify-between min-h-[130px] print-sign-col min-w-[240px]">
                            <div>
                                <p class="font-medium text-slate-600">Mengetahui,<br>Kepala Satuan Pendidikan</p>
                            </div>
                            <div>
                                <p id="sign-kepsek-nama" class="font-bold underline text-slate-900">Dr. Endang Supriatna, M.Pd.</p>
                                <p class="text-slate-500">NIP. <span id="sign-kepsek-nip">19690820 199403 1 004</span></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </main>

    <!-- FOOTER (NO PRINT) -->
    <footer class="no-print bg-white border-t border-slate-200 py-4 mt-auto text-center text-xs text-slate-500">
        <div class="max-w-7xl mx-auto px-4">
            Aplikasi Instrumen Supervisi Guru & Observasi Pembelajaran Mendalam (PM) &bull; SMK Negeri 1 Cikampek &bull; Berbasis Kurikulum Merdeka
        </div>
    </footer>

    <!-- JAVASCRIPT LOGIC -->
    <script>
        // DATA MASTER BUTIR INSTRUMEN

        const ITEMS_PERENCANAAN = [
            "Kalender Pendidikan (Kaldik)",
            "Capaian Pembelajaran (CP)",
            "Program Tahunan (Prota)",
            "Analisis Capaian Pembelajaran (Analisis CP)",
            "Alur Tujuan Pembelajaran (ATP)",
            "Program Semester (Promes)",
            "Modul Ajar / Rencana Pelaksanaan Pembelajaran (RPP)",
            "Modul Proyek Penguatan Profil Pelajar Pancasila (P5)",
            "Jurnal 7 Kebiasaan Anak Indonesia Hebat",
            "Jadwal Tatap Muka Guru",
            "Agenda Harian Guru",
            "Absensi Siswa",
            "Rekapitulasi Absensi Siswa",
            "Buku Catatan Naik / Tidak Naik Kelas",
            "Program Bimbingan Konseling (BK) / Wali Kelas",
            "Buku Pembimbingan Siswa"
        ];

        const ITEMS_PROSES = [
            // I. PENDAHULUAN
            { section: "I. KEGIATAN PENDAHULUAN", text: "Mempersiapkan fisik dan psikis peserta didik dalam mengawali kegiatan pembelajaran" },
            { section: "I. KEGIATAN PENDAHULUAN", text: "Menjelaskan / Menyepakati Keyakinan atau Kesepakatan Kelas" },
            { section: "I. KEGIATAN PENDAHULUAN", text: "Melakukan Asesmen Awal (Non-kognitif / Kognitif) sebelum pembelajaran" },
            { section: "I. KEGIATAN PENDAHULUAN", text: "Mengaitkan materi pembelajaran dengan pengalaman siswa atau pembelajaran sebelumnya (Apersepsi)" },
            { section: "I. KEGIATAN PENDAHULUAN", text: "Mengajukan pertanyaan pemantik / tantangan untuk memotivasi rasa ingin tahu siswa" },
            { section: "I. KEGIATAN PENDAHULUAN", text: "Menyampaikan tujuan pembelajaran yang ingin dicapai" },
            { section: "I. KEGIATAN PENDAHULUAN", text: "Menyampaikan garis besar cakupan materi dan skenario kegiatan pembelajaran" },
            { section: "I. KEGIATAN PENDAHULUAN", text: "Menerapkan Pembelajaran Sosial Emosional (KSE) di awal pembelajaran" },

            // II. KEGIATAN INTI - A. Penguasaan Materi
            { section: "II. KEGIATAN INTI - A. Penguasaan Materi Pembelajaran", text: "Kemampuan menyesuaikan materi dengan tujuan pembelajaran" },
            { section: "II. KEGIATAN INTI - A. Penguasaan Materi Pembelajaran", text: "Mengaitkan materi dengan pengetahuan lain yang relevan, IPTEK, dan kehidupan nyata" },
            { section: "II. KEGIATAN INTI - A. Penguasaan Materi Pembelajaran", text: "Menyajikan materi secara sistematis dan hirarkis (mudah ke sulit, konkret ke abstrak)" },
            { section: "II. KEGIATAN INTI - A. Penguasaan Materi Pembelajaran", text: "Menyajikan materi pembelajaran secara akurat, mutakhir, dan bebas dari konsepsi yang keliru" },
            { section: "II. KEGIATAN INTI - A. Penguasaan Materi Pembelajaran", text: "Mengintegrasikan nilai moral, etika, dan nilai karakter dalam materi" },

            // II. KEGIATAN INTI - B. Strategi Mendidik
            { section: "II. KEGIATAN INTI - B. Strategi & Model Pembelajaran Mendidik", text: "Melaksanakan pembelajaran sesuai alokasi waktu dan rencana yang dirancang" },
            { section: "II. KEGIATAN INTI - B. Strategi & Model Pembelajaran Mendidik", text: "Melaksanakan pembelajaran secara runtut, logis, dan terstruktur" },
            { section: "II. KEGIATAN INTI - B. Strategi & Model Pembelajaran Mendidik", text: "Mendorong dan memfasilitasi keterlibatan aktif siswa dalam eksplorasi dan pemecahan masalah" },
            { section: "II. KEGIATAN INTI - B. Strategi & Model Pembelajaran Mendidik", text: "Mengembangkan suasana kelas yang memacu interaksi positif dan rasa percaya diri siswa" },
            { section: "II. KEGIATAN INTI - B. Strategi & Model Pembelajaran Mendidik", text: "Mengintegrasikan literasi (baca-tulis, digital, sains) dalam aktivitas pembelajaran" },
            { section: "II. KEGIATAN INTI - B. Strategi & Model Pembelajaran Mendidik", text: "Mengintegrasikan numerasi dalam pemecahan masalah kontekstual" },
            { section: "II. KEGIATAN INTI - B. Strategi & Model Pembelajaran Mendidik", text: "Menstimulasi berpikir tingkat tinggi (HOTS) dan bernalar kritis" },
            { section: "II. KEGIATAN INTI - B. Strategi & Model Pembelajaran Mendidik", text: "Memberikan umpan balik (feedback) secara konstruktif dan tepat waktu selama proses belajar" },
            { section: "II. KEGIATAN INTI - B. Strategi & Model Pembelajaran Mendidik", text: "Menunjukkan fleksibilitas dalam merespons kebutuhan dan dinamika belajar siswa" },
            { section: "II. KEGIATAN INTI - B. Strategi & Model Pembelajaran Mendidik", text: "Mengarahkan peserta didik untuk melakukan refleksi terhadap proses pembelajaran" },

            // II. KEGIATAN INTI - C. Media & Sumber
            { section: "II. KEGIATAN INTI - C. Pemanfaatan Sumber & Media Pembelajaran", text: "Memanfaatkan media pembelajaran / TIK secara efektif, efisien, dan menarik" },
            { section: "II. KEGIATAN INTI - C. Pemanfaatan Sumber & Media Pembelajaran", text: "Memanfaatkan lingkungan sekolah atau sumber belajar nyata di sekitar siswa" },

            // II. KEGIATAN INTI - D. 4C & Disiplin Positif
            { section: "II. KEGIATAN INTI - D. Keterampilan Abad 21 (4C) & Disiplin Positif", text: "Mendorong kolaborasi dan kerja sama produktif antar peserta didik (Collaboration)" },
            { section: "II. KEGIATAN INTI - D. Keterampilan Abad 21 (4C) & Disiplin Positif", text: "Melatih keterampilan komunikasi efektif lisan maupun tertulis (Communication)" },
            { section: "II. KEGIATAN INTI - D. Keterampilan Abad 21 (4C) & Disiplin Positif", text: "Menumbuhkan daya pikir kreatif dan keinovasian peserta didik (Creativity)" },
            { section: "II. KEGIATAN INTI - D. Keterampilan Abad 21 (4C) & Disiplin Positif", text: "Melatih pemecahan masalah dan berpikir kritis (Critical Thinking)" },
            { section: "II. KEGIATAN INTI - D. Keterampilan Abad 21 (4C) & Disiplin Positif", text: "Menerapkan disiplin positif tanpa unsur kekerasan atau intimidasi" },
            { section: "II. KEGIATAN INTI - D. Keterampilan Abad 21 (4C) & Disiplin Positif", text: "Menghargai keragaman pendapat dan kesetaraan partisipasi gender/kebutuhan siswa" },

            // II. KEGIATAN INTI - E. Diferensiasi
            { section: "II. KEGIATAN INTI - E. Keterlibatan Siswa & Pembelajaran Berdiferensiasi", text: "Menumbuhkan partisipasi aktif siswa melalui interaksi multidarah (guru-siswa, siswa-siswa)" },
            { section: "II. KEGIATAN INTI - E. Keterlibatan Siswa & Pembelajaran Berdiferensiasi", text: "Merespons pertanyaan dan kesulitan belajar siswa dengan sabar dan responsif" },
            { section: "II. KEGIATAN INTI - E. Keterlibatan Siswa & Pembelajaran Berdiferensiasi", text: "Menunjukkan minat dan perhatian terhadap seluruh peserta didik secara adil" },
            { section: "II. KEGIATAN INTI - E. Keterlibatan Siswa & Pembelajaran Berdiferensiasi", text: "Menerapkan Diferensiasi Konten sesuai tingkat kesiapan dan minat belajar peserta didik" },
            { section: "II. KEGIATAN INTI - E. Keterlibatan Siswa & Pembelajaran Berdiferensiasi", text: "Menerapkan Diferensiasi Proses melalui variasi aktivitas dan pengelompokan fleksibel" },
            { section: "II. KEGIATAN INTI - E. Keterlibatan Siswa & Pembelajaran Berdiferensiasi", text: "Menerapkan Diferensiasi Produk dengan pilihan bentuk unjuk kerja / tugas hasil belajar" },
            { section: "II. KEGIATAN INTI - E. Keterlibatan Siswa & Pembelajaran Berdiferensiasi", text: "Memfasilitasi murid yang memerlukan bimbingan khusus atau pendampingan individual" },
            { section: "II. KEGIATAN INTI - E. Keterlibatan Siswa & Pembelajaran Berdiferensiasi", text: "Mengelola dinamika kelompok kerja secara efektif dan kooperatif" },

            // II. KEGIATAN INTI - F. Penggunaan Bahasa
            { section: "II. KEGIATAN INTI - F. Penggunaan Bahasa", text: "Menggunakan bahasa Indonesia yang baik, benar, dan santun secara lisan maupun tulisan" },
            { section: "II. KEGIATAN INTI - F. Penggunaan Bahasa", text: "Menggunakan artikulasi suara yang jelas, nada yang kondusif, dan volume yang memadai" },
            { section: "II. KEGIATAN INTI - F. Penggunaan Bahasa", text: "Menghindari kata-kata atau gestur yang mendiskreditkan rasa percaya diri peserta didik" },

            // III. KEGIATAN PENUTUP
            { section: "III. KEGIATAN PENUTUP", text: "Membimbing peserta didik membuat rangkuman / kesimpulan poin penting pembelajaran" },
            { section: "III. KEGIATAN PENUTUP", text: "Melakukan refleksi bersama peserta didik terhadap manfaat dan proses belajar yang dijalani" },
            { section: "III. KEGIATAN PENUTUP", text: "Melaksanakan asesmen akhir (sumatif) atau evaluasi singkat untuk mengukur pencapaian tujuan" },
            { section: "III. KEGIATAN PENUTUP", text: "Memberikan umpan balik atau tindak lanjut (tugas mandiri, remedi, atau pengayaan)" },
            { section: "III. KEGIATAN PENUTUP", text: "Menyampaikan rencana pembelajaran atau topik yang akan dipelajari pada pertemuan berikutnya" },
            { section: "III. KEGIATAN PENUTUP", text: "Menutup pembelajaran dengan doa bersama dan salam secara ramah" }
        ];

        const ITEMS_PENILAIAN = [
            "Rekapitulasi / Buku Daftar Nilai Siswa",
            "Dokumen Asesmen Awal Non-Kognitif (Gaya belajar, emosi, latar belakang)",
            "Dokumen Asesmen Awal Kognitif (Prasyarat pengetahuan)",
            "Dokumen / Peta Hasil Pemetaan Kebutuhan Belajar Siswa",
            "Instrumen Asesmen Formatif (Rubrik, Lembar Pengamatan, Catatan Anekdot, Check list)",
            "Instrumen Asesmen Sumatif Akhir Tujuan Pembelajaran - Bentuk Tes",
            "Instrumen Asesmen Sumatif Akhir Tujuan Pembelajaran - Bentuk Non-Tes (Proyek, Portofolio, Unjuk Kerja)",
            "Naskah Soal SAS / SAT beserta Kisi-kisi dan Kunci Jawaban",
            "Instrumen Evaluasi SAS / SAT (Analisis Butir Soal, Rubrik Penilaian, dan Rekapitulasi)",
            "Program & Pelaksanaan Pembelajaran Remedial dan Pengayaan"
        ];

        const ITEMS_PM = [
            // Kategori I
            { category: "I. KESELARASAN", text: "Keselarasan tindakan guru di tahap awal, inti, dan penutup dengan RPP/Modul Ajar" },
            { category: "I. KESELARASAN", text: "Keselarasan upaya pencapaian Dimensi Profil Lulusan dengan kebutuhan belajar murid" },

            // Kategori II
            { category: "II. IMPLEMENTASI KERANGKA PEMBELAJARAN", text: "Kesesuaian atau modifikasi strategi pembelajaran menghadapi tantangan Capaian Pembelajaran" },
            { category: "II. IMPLEMENTASI KERANGKA PEMBELAJARAN", text: "Pelaksanaan Kemitraan Pembelajaran (kolaborasi guru, siswa, orang tua, DUDI/Mitra)" },
            { category: "II. IMPLEMENTASI KERANGKA PEMBELAJARAN", text: "Pemanfaatan Lingkungan Belajar yang kondusif, aman, dan kaya sumber belajar" },
            { category: "II. IMPLEMENTASI KERANGKA PEMBELAJARAN", text: "Pemanfaatan Teknologi Digital secara efektif dalam mendukung pembelajaran" },

            // Kategori III
            { category: "III. LANGKAH PEMBELAJARAN", text: "Praktik Saling Memuliakan (verbal & nonverbal) antara guru-murid dan antarmurid" },
            { category: "III. LANGKAH PEMBELAJARAN", text: "Pengalaman Belajar Memahami (Pengetahuan awal, konteks nyata, eksploratif, nilai moral & karakter)" },
            { category: "III. LANGKAH PEMBELAJARAN", text: "Pengalaman Belajar Mengaplikasi (Penerapan situasi nyata, eksplorasi lanjut, berpikir kritis & solusi inovatif)" },
            { category: "III. LANGKAH PEMBELAJARAN", text: "Pengalaman Belajar Merefleksi (Motivasi mandiri, evaluasi diri, strategi berpikir, metakognisi, regulasi emosi)" },
            { category: "III. LANGKAH PEMBELAJARAN", text: "Penerapan Prinsip Pembelajaran Mendalam (Berkesadaran, Bermakna, Menggembirakan)" },
            { category: "III. LANGKAH PEMBELAJARAN", text: "Kesesuaian langkah pembelajaran dengan keragaman karakteristik peserta didik" },

            // Kategori IV
            { category: "IV. ASESMEN PEMBELAJARAN PM", text: "Pelaksanaan Asesmen Awal (Kesiapan emosional, mental, dan pengetahuan prasyarat)" },
            { category: "IV. ASESMEN PEMBELAJARAN PM", text: "Pelaksanaan Asesmen Proses / Formatif (Umpan balik dua arah yang berkelanjutan)" },
            { category: "IV. ASESMEN PEMBELAJARAN PM", text: "Pelaksanaan Asesmen Hasil / Sumatif dengan beragam teknik (tes, portofolio, proyek, presentasi)" },

            // Kategori V
            { category: "V. REFLEKSI SUPERVISOR", text: "Keberhasilan yang dicapai selama pembelajaran beserta faktor-faktor pendukungnya" },
            { category: "V. REFLEKSI SUPERVISOR", text: "Hal-hal yang belum memuaskan / tantangan yang dihadapi beserta faktor penghambatnya" },
            { category: "V. REFLEKSI SUPERVISOR", text: "Rencana Tindak Lanjut (RTL) perbaikan untuk pertemuan / siklus berikutnya" },

            // Kategori VI: Pendidikan Karakter Panca Waluya
            { category: "VI. IMPLEMENTASI PENDIDIKAN KARAKTER PANCA WALUYA", text: "Cageur (Sehat Jasmani & Rohani): Guru menumbuhkan kebiasaan hidup sehat, menjaga kebersihan kelas, serta menciptakan suasana belajar yang aman dan nyaman secara fisik maupun mental" },
            { category: "VI. IMPLEMENTASI PENDIDIKAN KARAKTER PANCA WALUYA", text: "Bageur (Berakhlak Mulia & Santun): Guru meneladankan dan membiasakan sikap sopan santun, empati, saling menghargai, serta karakter religius dalam interaksi pembelajaran" },
            { category: "VI. IMPLEMENTASI PENDIDIKAN KARAKTER PANCA WALUYA", text: "Bener (Jujur, Disiplin & Berintegritas): Guru menegakkan kejujuran akademik, kedisiplinan waktu, kepatuhan pada kesepakatan kelas, dan tanggung jawab peserta didik" },
            { category: "VI. IMPLEMENTASI PENDIDIKAN KARAKTER PANCA WALUYA", text: "Pinter (Cerdas, Kritis & Kreatif): Guru mendorong penguasaan kompetensi, nalar kritis, literasi-numerasi, serta pemecahan masalah yang kontekstual dan inovatif" },
            { category: "VI. IMPLEMENTASI PENDIDIKAN KARAKTER PANCA WALUYA", text: "Singer (Terampil, Cekatan & Peduli): Guru melatih kemandirian, inisiatif, keterampilan praktik/vokasi, serta kepedulian sosial dan gotong royong peserta didik" }
        ];

        // STATE APLIKASI
        const OBS = {
            mode: <?= json_encode($OBS_MODE) ?>,
            apiUrl: <?= json_encode($obsApiUrl) ?>,
            pageUrl: <?= json_encode($obsPageUrl) ?>,
            draftKey: <?= json_encode($obsDraftKey) ?>,
            lockedGuru: <?= json_encode($obsLockedGuru, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
            lockedSupervisor: <?= json_encode($obsLockedSupervisor, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
            asesiNames: <?= json_encode($obsAsesiNames, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
            preselectAsesi: <?= json_encode($obsPreselectAsesi, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
            selfSeed: <?= json_encode($obsSelfSeed, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
            csrf: <?= json_encode($obsCsrf) ?>,
            loadId: <?= (int)$obsLoadId ?>,
            tableError: <?= json_encode($tableError) ?>,
            master: <?= json_encode($obsMaster, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>
        };

        let state = {
            id: null,
            identity: {
                sekolah: "", tp: "", tanggal: "", namaGuru: "", nipGuru: "", kelas: "", mapel: "",
                supervisor: "", nipSupervisor: "", kepsek: "", nipKepsek: ""
            },
            perencanaan: Array(ITEMS_PERENCANAAN.length).fill(null).map(() => ({ score: 0, note: "" })),
            proses: Array(ITEMS_PROSES.length).fill(null).map(() => ({ score: 0, note: "" })),
            penilaian: Array(ITEMS_PENILAIAN.length).fill(null).map(() => ({ score: 0, note: "" })),
            pm: Array(ITEMS_PM.length).fill(null).map(() => ({ bukti: "", catatan: "" })),
            rekap: {
                catatanUmum: "",
                tindakLanjut: ""
            }
        };

        // INISIALISASI SAAT DOM READY
        window.addEventListener('DOMContentLoaded', async () => {
            if (OBS.tableError) {
                showToast('Tabel database gagal dibuat: ' + OBS.tableError, 'error');
            }
            initAutocomplete();
            if (OBS.loadId > 0) {
                await loadFromDatabase(OBS.loadId);
            } else if (OBS.selfSeed) {
                state = { ...state, ...OBS.selfSeed, id: null };
                normalizeStateArrays();
            } else {
                loadFromLocalStorage();
            }
            syncIdentityInputs();
            renderTables();
            syncIdentityFields();
            updateCalculations();
            updateDbStatus();
            switchTab('tab-perencanaan');
        });

        // RENDER TABEL UTAMA
        function renderTables() {
            renderPerencanaanTable();
            renderProsesTable();
            renderPenilaianTable();
            renderPmTable();
        }

        function renderPerencanaanTable() {
            const tbody = document.getElementById('tbody-perencanaan');
            tbody.innerHTML = ITEMS_PERENCANAAN.map((item, idx) => {
                const itemData = state.perencanaan[idx] || { score: 0, note: "" };
                return `
                    <tr class="hover:bg-slate-50 transition">
                        <td class="py-3 px-3 text-center font-semibold text-slate-500">${idx + 1}</td>
                        <td class="py-3 px-4 font-medium text-slate-800">${item}</td>
                        <td class="py-3 px-3 text-center">
                            <div class="flex items-center justify-center space-x-1 sm:space-x-2">
                                ${[1, 2, 3, 4].map(val => `
                                    <label class="cursor-pointer inline-flex items-center justify-center w-8 h-8 rounded-lg border text-xs font-bold transition ${itemData.score === val ? 'bg-blue-600 text-white border-blue-600 shadow-sm' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'}">
                                        <input type="radio" name="perencanaan-${idx}" value="${val}" ${itemData.score === val ? 'checked' : ''} onchange="setScore('perencanaan', ${idx}, ${val})" class="sr-only">
                                        ${val}
                                    </label>
                                `).join('')}
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            <input type="text" value="${escapeHtml(itemData.note)}" oninput="setNote('perencanaan', ${idx}, this.value)" placeholder="Catatan bukti fisik / kelengkapan..." class="w-full text-xs p-2 bg-slate-50 border border-slate-200 rounded-lg focus:ring-1 focus:ring-blue-500 focus:bg-white transition">
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderProsesTable() {
            const tbody = document.getElementById('tbody-proses');
            let currentSection = "";
            let html = "";

            ITEMS_PROSES.forEach((item, idx) => {
                const itemData = state.proses[idx] || { score: 0, note: "" };
                if (item.section !== currentSection) {
                    currentSection = item.section;
                    html += `
                        <tr class="bg-slate-100/80">
                            <td colspan="4" class="py-2.5 px-4 font-bold text-xs uppercase tracking-wider text-slate-700 border-y border-slate-200">
                                <i class="fas fa-folder-open text-blue-600 mr-2"></i> ${currentSection}
                            </td>
                        </tr>
                    `;
                }
                html += `
                    <tr class="hover:bg-slate-50 transition">
                        <td class="py-3 px-3 text-center font-semibold text-slate-500">${idx + 1}</td>
                        <td class="py-3 px-4 font-medium text-slate-800">${item.text}</td>
                        <td class="py-3 px-3 text-center">
                            <div class="flex items-center justify-center space-x-1 sm:space-x-2">
                                ${[1, 2, 3, 4].map(val => `
                                    <label class="cursor-pointer inline-flex items-center justify-center w-8 h-8 rounded-lg border text-xs font-bold transition ${itemData.score === val ? 'bg-blue-600 text-white border-blue-600 shadow-sm' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'}">
                                        <input type="radio" name="proses-${idx}" value="${val}" ${itemData.score === val ? 'checked' : ''} onchange="setScore('proses', ${idx}, ${val})" class="sr-only">
                                        ${val}
                                    </label>
                                `).join('')}
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            <input type="text" value="${escapeHtml(itemData.note)}" oninput="setNote('proses', ${idx}, this.value)" placeholder="Catatan bukti teramati..." class="w-full text-xs p-2 bg-slate-50 border border-slate-200 rounded-lg focus:ring-1 focus:ring-blue-500 focus:bg-white transition">
                        </td>
                    </tr>
                `;
            });
            tbody.innerHTML = html;
        }

        function renderPenilaianTable() {
            const tbody = document.getElementById('tbody-penilaian');
            tbody.innerHTML = ITEMS_PENILAIAN.map((item, idx) => {
                const itemData = state.penilaian[idx] || { score: 0, note: "" };
                return `
                    <tr class="hover:bg-slate-50 transition">
                        <td class="py-3 px-3 text-center font-semibold text-slate-500">${idx + 1}</td>
                        <td class="py-3 px-4 font-medium text-slate-800">${item}</td>
                        <td class="py-3 px-3 text-center">
                            <div class="flex items-center justify-center space-x-1 sm:space-x-2">
                                ${[1, 2, 3, 4].map(val => `
                                    <label class="cursor-pointer inline-flex items-center justify-center w-8 h-8 rounded-lg border text-xs font-bold transition ${itemData.score === val ? 'bg-blue-600 text-white border-blue-600 shadow-sm' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'}">
                                        <input type="radio" name="penilaian-${idx}" value="${val}" ${itemData.score === val ? 'checked' : ''} onchange="setScore('penilaian', ${idx}, ${val})" class="sr-only">
                                        ${val}
                                    </label>
                                `).join('')}
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            <input type="text" value="${escapeHtml(itemData.note)}" oninput="setNote('penilaian', ${idx}, this.value)" placeholder="Catatan instrumen penilaian..." class="w-full text-xs p-2 bg-slate-50 border border-slate-200 rounded-lg focus:ring-1 focus:ring-blue-500 focus:bg-white transition">
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderPmTable() {
            const tbody = document.getElementById('tbody-pm');
            let currentCategory = "";
            let html = "";

            ITEMS_PM.forEach((item, idx) => {
                const itemData = state.pm[idx] || { bukti: "", catatan: "" };
                if (item.category !== currentCategory) {
                    currentCategory = item.category;
                    html += `
                        <tr class="bg-indigo-50/80">
                            <td colspan="4" class="py-2.5 px-4 font-bold text-xs uppercase tracking-wider text-indigo-900 border-y border-indigo-100">
                                <i class="fas fa-layer-group text-indigo-600 mr-2"></i> ${currentCategory}
                            </td>
                        </tr>
                    `;
                }
                html += `
                    <tr class="hover:bg-slate-50 transition">
                        <td class="py-3 px-3 text-center font-semibold text-slate-500">${idx + 1}</td>
                        <td class="py-3 px-4 font-medium text-slate-800">${item.text}</td>
                        <td class="py-3 px-4">
                            <textarea rows="2" oninput="setPmField(${idx}, 'bukti', this.value)" placeholder="Bukti konkret / fakta lapangan yang teramati..." class="w-full text-xs p-2 bg-slate-50 border border-slate-200 rounded-lg focus:ring-1 focus:ring-indigo-500 focus:bg-white transition">${escapeHtml(itemData.bukti)}</textarea>
                        </td>
                        <td class="py-3 px-4">
                            <textarea rows="2" oninput="setPmField(${idx}, 'catatan', this.value)" placeholder="Catatan apresiasi / saran perbaikan supervisor..." class="w-full text-xs p-2 bg-slate-50 border border-slate-200 rounded-lg focus:ring-1 focus:ring-indigo-500 focus:bg-white transition">${escapeHtml(itemData.catatan)}</textarea>
                        </td>
                    </tr>
                `;
            });
            tbody.innerHTML = html;
        }

        // TAB SWITCHING LOGIC
        function switchTab(tabId) {
            document.querySelectorAll('.tab-pane').forEach(el => el.classList.add('hidden'));
            document.getElementById(tabId).classList.remove('hidden');

            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('border-blue-600', 'text-blue-600', 'bg-blue-50/50');
                btn.classList.add('border-transparent', 'text-slate-600');
            });

            const activeBtn = document.getElementById('btn-' + tabId);
            if (activeBtn) {
                activeBtn.classList.remove('border-transparent', 'text-slate-600');
                activeBtn.classList.add('border-blue-600', 'text-blue-600', 'bg-blue-50/50');
            }
        }

        // UPDATE SCORE & CALCULATIONS
        function setScore(domain, idx, val) {
            state[domain][idx].score = parseInt(val);
            renderTables();
            updateCalculations();
            saveToLocalStorage();
        }

        function setNote(domain, idx, text) {
            state[domain][idx].note = text;
            saveToLocalStorage();
        }

        function setPmField(idx, field, text) {
            state.pm[idx][field] = text;
            updateCalculations();
            saveToLocalStorage();
        }

        // IDENTITAS: semua pilihan bersumber dari database (OBS.master)
        const M = OBS.master;
        const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        const byId = id => document.getElementById(id);

        function todayIso() {
            const d = new Date();
            return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        }
        function isoToIndo(iso) {
            if (!iso) return '';
            const [y, m, d] = iso.split('-').map(Number);
            const dt = new Date(y, m - 1, d);
            return `${HARI[dt.getDay()]}, ${d} ${BULAN[m - 1]} ${y}`;
        }
        function indoToIso(txt) {
            const m = /(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/.exec(txt || '');
            if (!m) return '';
            const b = BULAN.findIndex(x => x.toLowerCase() === m[2].toLowerCase());
            return b < 0 ? '' : `${m[3]}-${String(b + 1).padStart(2, '0')}-${m[1].padStart(2, '0')}`;
        }
        function defaultSemester() { return new Date().getMonth() + 1 >= 7 ? 'Ganjil' : 'Genap'; }
        function faseDariKelas(nama) {
            const s = (nama || '').trim().toUpperCase();
            if (/^XII\b|^XI\b/.test(s)) return 'Fase F';
            if (/^X\b/.test(s)) return 'Fase E';
            return '';
        }

        function setSelectValue(el, val) {
            if (!val) { el.value = ''; return; }
            if (![...el.options].some(o => o.value === val)) {
                const o = document.createElement('option');
                o.value = val; o.textContent = val;
                el.appendChild(o);
            }
            el.value = val;
        }
        function fillSelect(el, items, selected, placeholder) {
            // Mode autocomplete (Tom Select)
            if (el.tomselect) {
                const ts = el.tomselect;
                ts.clear(true);
                ts.clearOptions();
                items.forEach(v => ts.addOption({ value: v, text: v }));
                if (selected && !items.includes(selected)) ts.addOption({ value: selected, text: selected });
                if (selected) ts.setValue(selected, true);
                ts.refreshOptions(false);
                return;
            }
            el.innerHTML = `<option value="">${placeholder}</option>` +
                items.map(v => `<option value="${escapeHtml(v)}">${escapeHtml(v)}</option>`).join('');
            setSelectValue(el, selected);
        }

        // Autocomplete untuk Nama Guru, Mata Pelajaran, Kelas, Supervisor (Tom Select via CDN)
        function initAutocomplete() {
            if (typeof TomSelect === 'undefined') return; // CDN tidak termuat -> tetap pakai select biasa
            [
                ['identitas-nama-guru', 'Ketik untuk mencari guru...'],
                ['identitas-mapel', 'Ketik untuk mencari mata pelajaran...'],
                ['identitas-kelas', 'Ketik untuk mencari kelas...'],
                ['identitas-supervisor', 'Ketik untuk mencari supervisor...']
            ].forEach(([id, placeholder]) => {
                const el = byId(id);
                if (!el || el.tomselect) return;
                new TomSelect(el, {
                    create: false,
                    maxOptions: 1000,
                    placeholder: placeholder,
                    plugins: ['clear_button'],
                    selectOnTab: true
                });
            });
        }

        function guruByName(nama) { return M.guru.find(g => g.nama_guru === nama) || null; }

        function mapelOptionsForGuru(gr) {
            const semua = M.mapel.map(x => x.nama_mapel);
            if (!gr) return semua;
            const ids = new Set(M.gmk.filter(x => String(x.id_guru) === String(gr.id_guru)).map(x => String(x.id_mapel)));
            let names = M.mapel.filter(x => ids.has(String(x.id_mapel))).map(x => x.nama_mapel);
            if (!names.length && gr.mapel) names = String(gr.mapel).split(',').map(s => s.trim()).filter(Boolean);
            return names.length ? names : semua;
        }

        function kelasOptionsFor(gr, mapelNama) {
            const semua = M.kelas.map(k => k.nama_kelas);
            if (!gr) return semua;
            const mp = M.mapel.find(x => x.nama_mapel === mapelNama);
            let rows = M.gmk.filter(x => String(x.id_guru) === String(gr.id_guru) && (!mp || String(x.id_mapel) === String(mp.id_mapel)));
            if (!rows.length) rows = M.gmk.filter(x => String(x.id_guru) === String(gr.id_guru));
            const ids = new Set(rows.map(x => String(x.id_kelas)));
            const names = M.kelas.filter(k => ids.has(String(k.id_kelas))).map(k => k.nama_kelas);
            return names.length ? names : semua;
        }

        function readIdentityFromDom() {
            const v = id => byId(id).value;
            const idn = state.identity;
            const gr = guruByName(v('identitas-nama-guru'));
            const sv = guruByName(v('identitas-supervisor'));
            const kelasNama = v('identitas-kelas');
            const fase = faseDariKelas(kelasNama);

            idn.sekolah = M.sekolah || idn.sekolah;
            idn.tp = v('identitas-tp');
            idn.tanggal = isoToIndo(v('identitas-tanggal-iso'));
            idn.namaGuru = v('identitas-nama-guru');
            idn.nipGuru = !idn.namaGuru ? '' : (gr ? (gr.nip || '') : idn.nipGuru);
            idn.mapel = v('identitas-mapel');
            idn.kelas = kelasNama ? [kelasNama, fase, v('identitas-semester')].filter(Boolean).join(' / ') : '';
            idn.supervisor = v('identitas-supervisor');
            idn.nipSupervisor = !idn.supervisor ? '' : (sv ? (sv.nip || '') : idn.nipSupervisor);
            idn.kepsek = M.kepsek.nama || idn.kepsek;
            idn.nipKepsek = M.kepsek.nama ? (M.kepsek.nip || '') : idn.nipKepsek;

            byId('identitas-sekolah').value = idn.sekolah;
            byId('identitas-nip-guru').value = idn.nipGuru;
            byId('identitas-nip-supervisor').value = idn.nipSupervisor;
            byId('identitas-kepsek').value = idn.kepsek;
            byId('identitas-nip-kepsek').value = idn.nipKepsek;
            byId('identitas-fase').innerText = fase || '-';
            byId('identitas-tanggal-teks').innerText = idn.tanggal;
        }

        function handleIdentityInput(changed) {
            if (changed === 'guru' || changed === 'mapel') {
                const gr = guruByName(byId('identitas-nama-guru').value);
                const mapelEl = byId('identitas-mapel');
                if (changed === 'guru') {
                    const opts = mapelOptionsForGuru(gr);
                    fillSelect(mapelEl, opts, gr && opts.length === 1 ? opts[0] : '', '-- Pilih Mata Pelajaran --');
                }
                const kOpts = kelasOptionsFor(gr, mapelEl.value);
                fillSelect(byId('identitas-kelas'), kOpts, gr && kOpts.length === 1 ? kOpts[0] : '', '-- Pilih Kelas --');
            }
            readIdentityFromDom();
            syncIdentityFields();
            saveToLocalStorage();
        }

        function syncIdentityInputs() {
            const idn = state.identity;
            if (OBS.lockedGuru) {
                idn.namaGuru = OBS.lockedGuru.nama_guru || idn.namaGuru;
                idn.nipGuru = OBS.lockedGuru.nip || '';
            }
            if (OBS.preselectAsesi && !idn.namaGuru) {
                idn.namaGuru = OBS.preselectAsesi.nama_guru || '';
                idn.nipGuru = OBS.preselectAsesi.nip || '';
            }
            if (OBS.lockedSupervisor) {
                idn.supervisor = OBS.lockedSupervisor.nama_guru || idn.supervisor;
                idn.nipSupervisor = OBS.lockedSupervisor.nip || '';
            }
            const gr = guruByName(idn.namaGuru);
            const parts = (idn.kelas || '').split(' / ');

            fillSelect(byId('identitas-tp'), M.tahunList, idn.tp || M.tahunAktif, '-- Pilih Tahun --');
            byId('identitas-tanggal-iso').value = indoToIso(idn.tanggal) || todayIso();
            const guruEl = byId('identitas-nama-guru');
            const guruOpts = Array.isArray(OBS.asesiNames) && OBS.asesiNames.length ? OBS.asesiNames : M.guru.map(g => g.nama_guru);
            fillSelect(guruEl, guruOpts, idn.namaGuru, '-- Pilih Guru --');
            if (OBS.lockedGuru) {
                if (guruEl.tomselect) guruEl.tomselect.disable();
                guruEl.disabled = true;
            }
            const supEl = byId('identitas-supervisor');
            fillSelect(supEl, M.guru.map(g => g.nama_guru), idn.supervisor, '-- Pilih Supervisor --');
            if (OBS.lockedSupervisor) {
                if (supEl.tomselect) supEl.tomselect.disable();
                supEl.disabled = true;
            }
            fillSelect(byId('identitas-mapel'), mapelOptionsForGuru(gr), idn.mapel, '-- Pilih Mata Pelajaran --');
            fillSelect(byId('identitas-kelas'), kelasOptionsFor(gr, idn.mapel), parts[0] || '', '-- Pilih Kelas --');
            byId('identitas-semester').value = parts[2] || defaultSemester();

            byId('rekap-catatan-umum').value = state.rekap.catatanUmum;
            byId('rekap-tindak-lanjut').value = state.rekap.tindakLanjut;
            readIdentityFromDom();
        }

        function handleRekapInput() {
            state.rekap.catatanUmum = document.getElementById('rekap-catatan-umum').value;
            state.rekap.tindakLanjut = document.getElementById('rekap-tindak-lanjut').value;
            saveToLocalStorage();
        }

        function syncIdentityFields() {
            const idn = state.identity;
            document.getElementById('print-tp').innerText = idn.tp || '-';
            const setText = (id, val) => { const el = document.getElementById(id); if (el) el.innerText = val || '-'; };
            setText('print-id-sekolah', idn.sekolah);
            setText('print-id-tp', idn.tp);
            setText('print-id-guru', idn.namaGuru);
            setText('print-id-tanggal', idn.tanggal);
            setText('print-id-nip-guru', idn.nipGuru);
            setText('print-id-mapel', idn.mapel);
            setText('print-id-supervisor', idn.supervisor);
            setText('print-id-kelas', idn.kelas);
            setText('print-id-nip-supervisor', idn.nipSupervisor);
            setText('print-id-kepsek', idn.kepsek);
            setText('print-id-nip-kepsek', idn.nipKepsek);

            document.getElementById('sign-guru-nama').innerText = idn.namaGuru || '-';
            document.getElementById('sign-guru-nip').innerText = idn.nipGuru || '-';
            document.getElementById('sign-kepsek-nama').innerText = idn.kepsek || '-';
            document.getElementById('sign-kepsek-nip').innerText = idn.nipKepsek || '-';
            document.getElementById('sign-supervisor-nama').innerText = idn.supervisor || '-';
            document.getElementById('sign-supervisor-nip').innerText = idn.nipSupervisor || '-';

            const locDate = (idn.sekolah.includes('Cikampek') ? 'Cikampek' : 'Tempat') + ', ' + (idn.tanggal || 'Tanggal');
            document.getElementById('sign-lokasi-tgl').innerText = locDate;
        }

        function updateCalculations() {
            // 1. Perencanaan (SM = 64)
            const spPerencanaan = state.perencanaan.reduce((acc, curr) => acc + (curr.score || 0), 0);
            const nilaiPerencanaan = (spPerencanaan / 64) * 100;
            const predikatPerencanaan = getPredikat(nilaiPerencanaan);

            document.getElementById('score-perencanaan-sp').innerText = spPerencanaan;
            document.getElementById('score-perencanaan-nilai').innerText = nilaiPerencanaan.toFixed(2);
            setGradeBadge('grade-perencanaan', predikatPerencanaan);
            updateProgressBadge('badge-perencanaan', state.perencanaan.filter(i => i.score > 0).length, 16);

            // 2. Proses (SM = 192)
            const spProses = state.proses.reduce((acc, curr) => acc + (curr.score || 0), 0);
            const nilaiProses = (spProses / 192) * 100;
            const predikatProses = getPredikat(nilaiProses);

            document.getElementById('score-proses-sp').innerText = spProses;
            document.getElementById('score-proses-nilai').innerText = nilaiProses.toFixed(2);
            setGradeBadge('grade-proses', predikatProses);
            updateProgressBadge('badge-proses', state.proses.filter(i => i.score > 0).length, 48);

            // 3. Penilaian (SM = 40)
            const spPenilaian = state.penilaian.reduce((acc, curr) => acc + (curr.score || 0), 0);
            const nilaiPenilaian = (spPenilaian / 40) * 100;
            const predikatPenilaian = getPredikat(nilaiPenilaian);

            document.getElementById('score-penilaian-sp').innerText = spPenilaian;
            document.getElementById('score-penilaian-nilai').innerText = nilaiPenilaian.toFixed(2);
            setGradeBadge('grade-penilaian', predikatPenilaian);
            updateProgressBadge('badge-penilaian', state.penilaian.filter(i => i.score > 0).length, 10);

            // 4. PM Progress
            const pmFilled = state.pm.filter(i => i.bukti.trim() !== "" || i.catatan.trim() !== "").length;
            updateProgressBadge('badge-pm', pmFilled, ITEMS_PM.length);

            // 5. Total & Rata-rata
            const totalSp = spPerencanaan + spProses + spPenilaian;
            const rataNilai = (nilaiPerencanaan + nilaiProses + nilaiPenilaian) / 3;
            const rataPredikat = getPredikat(rataNilai);

            // Header Global
            document.getElementById('header-score').innerText = rataNilai.toFixed(2);
            setGradeBadge('header-grade', rataPredikat);

            // Tab Rekapitulasi
            document.getElementById('rekap-perencanaan-sp').innerText = spPerencanaan;
            document.getElementById('rekap-perencanaan-nilai').innerText = nilaiPerencanaan.toFixed(2);
            setGradeBadgeHtml('rekap-perencanaan-predikat font-bold', predikatPerencanaan);

            document.getElementById('rekap-proses-sp').innerText = spProses;
            document.getElementById('rekap-proses-nilai').innerText = nilaiProses.toFixed(2);
            setGradeBadgeHtml('rekap-proses-predikat font-bold', predikatProses);

            document.getElementById('rekap-penilaian-sp').innerText = spPenilaian;
            document.getElementById('rekap-penilaian-nilai').innerText = nilaiPenilaian.toFixed(2);
            setGradeBadgeHtml('rekap-penilaian-predikat font-bold', predikatPenilaian);

            document.getElementById('rekap-total-sp').innerText = totalSp;
            document.getElementById('rekap-rata-nilai').innerText = rataNilai.toFixed(2);
            setGradeBadgeHtml('rekap-rata-predikat', rataPredikat);
        }

        function getPredikat(nilai) {
            if (nilai >= 86.0) return { code: "A", name: "Sangat Baik", class: "bg-emerald-100 text-emerald-800 border-emerald-300" };
            if (nilai >= 70.0) return { code: "B", name: "Baik", class: "bg-blue-100 text-blue-800 border-blue-300" };
            if (nilai >= 55.0) return { code: "C", name: "Cukup", class: "bg-amber-100 text-amber-800 border-amber-300" };
            return { code: "D", name: "Kurang", class: "bg-rose-100 text-rose-800 border-rose-300" };
        }

        function setGradeBadge(elementId, predikat) {
            const el = document.getElementById(elementId);
            if (el) {
                el.innerText = `${predikat.code} (${predikat.name})`;
                el.className = `px-2.5 py-1 rounded-lg text-xs font-bold border ${predikat.class}`;
            }
        }

        function setGradeBadgeHtml(elementId, predikat) {
            const el = document.getElementById(elementId);
            if (el) {
                el.innerHTML = `<span class="inline-block whitespace-nowrap px-2.5 py-1 rounded-lg text-xs font-bold border ${predikat.class}">${predikat.code} - ${predikat.name}</span>`;
            }
        }

        function updateProgressBadge(elementId, count, total) {
            const el = document.getElementById(elementId);
            if (el) {
                const pct = Math.round((count / total) * 100);
                el.innerText = `${pct}%`;
                el.className = `ml-1 text-[11px] px-2 py-0.5 rounded-full font-bold ${pct === 100 ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-700'}`;
            }
        }

        // DRAFT LOKAL (cadangan otomatis di browser; data resmi ada di database)
        function saveToLocalStorage(showToastAlert = false) {
            try {
                localStorage.setItem(OBS.draftKey, JSON.stringify({ ...state, id: null }));
                if (showToastAlert) {
                    showToast('Draft disimpan di browser.', 'info');
                }
            } catch (e) {
                console.error('Gagal menyimpan ke localStorage', e);
            }
        }

        function normalizeStateArrays() {
            const pad = (arr, len, factory) => Array.from({ length: len }, (_, i) => (Array.isArray(arr) && arr[i]) ? arr[i] : factory());
            state.perencanaan = pad(state.perencanaan, ITEMS_PERENCANAAN.length, () => ({ score: 0, note: "" }));
            state.proses      = pad(state.proses, ITEMS_PROSES.length, () => ({ score: 0, note: "" }));
            state.penilaian   = pad(state.penilaian, ITEMS_PENILAIAN.length, () => ({ score: 0, note: "" }));
            state.pm          = pad(state.pm, ITEMS_PM.length, () => ({ bukti: "", catatan: "" }));
        }

        function loadFromLocalStorage() {
            try {
                const saved = localStorage.getItem(OBS.draftKey);
                if (saved) {
                    const parsed = JSON.parse(saved);
                    state = { ...state, ...parsed, id: null };
                }
            } catch (e) {
                console.error('Gagal memuat dari localStorage', e);
            }
            normalizeStateArrays();
        }

        // DATABASE
        async function obsApi(action, payload = null, query = '') {
            const opts = { method: payload ? 'POST' : 'GET', headers: { 'X-CSRF-Token': OBS.csrf } };
            if (payload) {
                opts.headers['Content-Type'] = 'application/json';
                opts.body = JSON.stringify(payload);
            }
            const sep = OBS.apiUrl.includes('?') ? '&' : '?';
            const res = await fetch(OBS.apiUrl + sep + 'action=' + action + query, opts);
            let json;
            try { json = await res.json(); } catch (e) { json = { ok: false, message: 'Respons server tidak valid' }; }
            if (!res.ok || !json.ok) throw new Error(json.message || 'Permintaan gagal');
            return json;
        }

        function updateDbStatus() {
            const el = document.getElementById('db-status');
            if (!el) return;
            if (state.id) {
                el.innerText = 'Tersimpan di database #' + state.id;
                el.className = 'ml-2 px-2 py-0.5 rounded bg-emerald-900/60 text-emerald-300 font-semibold';
            } else {
                el.innerText = 'Belum disimpan';
                el.className = 'ml-2 px-2 py-0.5 rounded bg-slate-700 text-slate-300 font-semibold';
            }
        }

        async function saveToDatabase() {
            const btn = document.getElementById('btn-simpan');
            if (btn) btn.disabled = true;
            try {
                const r = await obsApi('save', state);
                state.id = r.id;
                history.replaceState(null, '', '?id=' + r.id);
                updateDbStatus();
                saveToLocalStorage();
                showToast('Data berhasil disimpan ke database (#' + r.id + ')', 'success');
            } catch (e) {
                showToast('Gagal menyimpan: ' + e.message, 'error');
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        async function loadFromDatabase(id) {
            try {
                const r = await obsApi('get', null, '&id=' + id);
                state = { ...state, ...r.data };
                normalizeStateArrays();
            } catch (e) {
                showToast('Gagal memuat data: ' + e.message, 'error');
                state.id = null;
                loadFromLocalStorage();
            }
        }

        function newForm() {
            if (!confirm('Mulai form baru? Isian yang belum disimpan akan hilang.')) return;
            try { localStorage.removeItem(OBS.draftKey); } catch (e) {}
            window.location.href = OBS.pageUrl;
        }

        async function openRiwayat() {
            const modal = document.getElementById('modal-riwayat');
            const body = document.getElementById('riwayat-body');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            body.innerHTML = '<tr><td colspan="5" class="py-6 text-center text-slate-400">Memuat...</td></tr>';
            try {
                const r = await obsApi('list');
                if (!r.data.length) {
                    body.innerHTML = '<tr><td colspan="5" class="py-6 text-center text-slate-400">Belum ada data tersimpan.</td></tr>';
                    return;
                }
                body.innerHTML = r.data.map(row => {
                    const isSelfRow = row.jenis === 'self_assessment';
                    const badge = isSelfRow
                        ? '<span class="ml-1.5 px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-100 text-indigo-700">Self-Assessment</span>'
                        : '<span class="ml-1.5 px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-700">Observasi</span>';
                    return `
                    <tr class="hover:bg-slate-50">
                        <td class="py-2 px-3 font-medium">${escapeHtml(row.nama_guru) || '-'}${OBS.mode === 'observasi' ? badge : ''}</td>
                        <td class="py-2 px-3">${escapeHtml(row.mapel) || '-'}</td>
                        <td class="py-2 px-3 text-xs text-slate-500">${escapeHtml(row.tanggal_observasi) || '-'}</td>
                        <td class="py-2 px-3 text-center font-bold">${Number(row.nilai_rata).toFixed(2)} <span class="text-xs text-slate-500">(${escapeHtml(row.predikat)})</span></td>
                        <td class="py-2 px-3 text-right whitespace-nowrap">
                            <button onclick="openObservasi(${row.id_observasi})" class="px-2.5 py-1 rounded-lg bg-blue-600 text-white text-xs font-semibold hover:bg-blue-500">Buka</button>
                            <button onclick="deleteObservasi(${row.id_observasi})" class="px-2.5 py-1 rounded-lg bg-rose-100 text-rose-700 text-xs font-semibold hover:bg-rose-200">Hapus</button>
                        </td>
                    </tr>`;
                }).join('');
            } catch (e) {
                body.innerHTML = '<tr><td colspan="5" class="py-6 text-center text-rose-600">Gagal memuat: ' + escapeHtml(e.message) + '</td></tr>';
            }
        }

        function closeRiwayat() {
            const modal = document.getElementById('modal-riwayat');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function openObservasi(id) {
            window.location.href = OBS.pageUrl + '?id=' + id;
        }

        async function deleteObservasi(id) {
            if (!confirm('Hapus data #' + id + ' dari database? Tindakan ini tidak dapat dibatalkan.')) return;
            try {
                await obsApi('delete', { id });
                showToast('Data berhasil dihapus.', 'info');
                if (state.id === id) {
                    state.id = null;
                    history.replaceState(null, '', OBS.pageUrl);
                    updateDbStatus();
                }
                openRiwayat();
            } catch (e) {
                showToast('Gagal menghapus: ' + e.message, 'error');
            }
        }

        // SIMULASI DEMO DATA
        function fillDemoData() {
            // Perencanaan: high scores (3 and 4)
            state.perencanaan = ITEMS_PERENCANAAN.map((_, i) => ({
                score: i % 3 === 0 ? 3 : 4,
                note: "Dokumen terlampir dan tersusun sistematis sesuai pedoman Kurikulum Merdeka."
            }));

            // Proses: high scores
            state.proses = ITEMS_PROSES.map((_, i) => ({
                score: i % 4 === 0 ? 3 : 4,
                note: "Teramati dilaksanakan dengan sangat baik dan mendorong keaktifan murid."
            }));

            // Penilaian: high scores
            state.penilaian = ITEMS_PENILAIAN.map((_, i) => ({
                score: i % 2 === 0 ? 4 : 3,
                note: "Lengkap beserta rubrik penilaian dan kisi-kisi asesmen."
            }));

            // PM Qualitative notes
            state.pm = ITEMS_PM.map((item, i) => ({
                bukti: `Terlihat murid aktif berdiskusi dalam kelompok, mengaplikasikan konsep ${item.text.toLowerCase()} dalam simulasi praktikum.`,
                catatan: `Praktik yang sangat baik. Pertahankan motivasi belajar dan variasi pemanfaatan media digital.`
            }));

            // Rekap
            state.rekap = {
                catatanUmum: "Secara keseluruhan pelaksanaan pembelajaran berbasis Pembelajaran Mendalam (PM) telah terlaksana sangat baik. Guru mampu menciptakan suasana kelas yang inklusif, kondusif, dan interaktif.",
                tindakLanjut: "Direkomendasikan untuk berbagi praktik baik (sharing session) dengan sejawat dalam MGMP sekolah terkait pengintegrasian diferensiasi produk."
            };

            syncIdentityInputs();
            syncIdentityFields();
            renderTables();
            updateCalculations();
            saveToLocalStorage();
            showToast('Contoh data simulasi berhasil diisikan!', 'info');
        }

        // RESET DATA MODAL & ACTIONS
        function openResetModal() {
            const modal = document.getElementById('modal-confirm');
            const box = document.getElementById('modal-box');
            modal.classList.remove('hidden');
            setTimeout(() => {
                box.classList.remove('scale-95', 'opacity-0');
                box.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function closeResetModal() {
            const modal = document.getElementById('modal-confirm');
            const box = document.getElementById('modal-box');
            box.classList.remove('scale-100', 'opacity-100');
            box.classList.add('scale-95', 'opacity-0');
            setTimeout(() => {
                modal.classList.add('hidden');
            }, 200);
        }

        function executeResetData() {
            closeResetModal();
            state.perencanaan = Array(ITEMS_PERENCANAAN.length).fill(null).map(() => ({ score: 0, note: "" }));
            state.proses = Array(ITEMS_PROSES.length).fill(null).map(() => ({ score: 0, note: "" }));
            state.penilaian = Array(ITEMS_PENILAIAN.length).fill(null).map(() => ({ score: 0, note: "" }));
            state.pm = Array(ITEMS_PM.length).fill(null).map(() => ({ bukti: "", catatan: "" }));
            state.rekap = { catatanUmum: "", tindakLanjut: "" };

            document.getElementById('rekap-catatan-umum').value = "";
            document.getElementById('rekap-tindak-lanjut').value = "";

            renderTables();
            updateCalculations();
            saveToLocalStorage();
            showToast('Seluruh data instrumen berhasil dikosongkan.', 'info');
        }

        // EXPORT TO EXCEL USING SHEETJS
        function exportToExcel() {
            try {
                const wb = XLSX.utils.book_new();

                // Sheet Identitas & Rekap
                const dataRekap = [
                    ["LAPORAN SUPERVISI GURU & OBSERVASI PEMBELAJARAN MENDALAM"],
                    ["Satuan Pendidikan", state.identity.sekolah],
                    ["Tahun Pelajaran", state.identity.tp],
                    ["Hari / Tanggal", state.identity.tanggal],
                    ["Nama Guru", state.identity.namaGuru],
                    ["NIP Guru", state.identity.nipGuru],
                    ["Kelas / Mapel", `${state.identity.kelas} / ${state.identity.mapel}`],
                    ["Supervisor", state.identity.supervisor],
                    ["Kepala Sekolah", state.identity.kepsek],
                    [],
                    ["REKAPITULASI KUANTITATIF"],
                    ["No", "Domain Supervisi", "Skor Perolehan (SP)", "Skor Maksimal (SM)", "Nilai Akhir", "Predikat"],
                    [1, "Perencanaan Pembelajaran", document.getElementById('rekap-perencanaan-sp').innerText, 64, document.getElementById('rekap-perencanaan-nilai').innerText, document.getElementById('rekap-perencanaan-predikat font-bold').innerText],
                    [2, "Proses Pembelajaran", document.getElementById('rekap-proses-sp').innerText, 192, document.getElementById('rekap-proses-nilai').innerText, document.getElementById('rekap-proses-predikat font-bold').innerText],
                    [3, "Penilaian Hasil Belajar", document.getElementById('rekap-penilaian-sp').innerText, 40, document.getElementById('rekap-penilaian-nilai').innerText, document.getElementById('rekap-penilaian-predikat font-bold').innerText],
                    ["-", "RATA-RATA KESELURAHAN", document.getElementById('rekap-total-sp').innerText, 296, document.getElementById('rekap-rata-nilai').innerText, document.getElementById('rekap-rata-predikat').innerText],
                    [],
                    ["CATATAN GENERAL & TINDAK LANJUT"],
                    ["Catatan Umum", state.rekap.catatanUmum],
                    ["Tindak Lanjut", state.rekap.tindakLanjut]
                ];
                const wsRekap = XLSX.utils.aoa_to_sheet(dataRekap);
                XLSX.utils.book_append_sheet(wb, wsRekap, "Rekap & Hasil");

                // Sheet 1: Perencanaan
                const dataPerencanaan = [
                    ["SUPERVISI PERENCANAAN PEMBELAJARAN"],
                    ["No", "Komponen Perencanaan", "Skor (1-4)", "Catatan / Bukti Fisik"],
                    ...ITEMS_PERENCANAAN.map((item, idx) => [idx + 1, item, state.perencanaan[idx].score || "-", state.perencanaan[idx].note || "-"])
                ];
                XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(dataPerencanaan), "Perencanaan");

                // Sheet 2: Proses
                const dataProses = [
                    ["SUPERVISI PROSES PEMBELAJARAN"],
                    ["No", "Section / Sub-Aspek", "Aspek Pengamatan", "Skor (1-4)", "Catatan Observasi"],
                    ...ITEMS_PROSES.map((item, idx) => [idx + 1, item.section, item.text, state.proses[idx].score || "-", state.proses[idx].note || "-"])
                ];
                XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(dataProses), "Proses Pembelajaran");

                // Sheet 3: Penilaian
                const dataPenilaian = [
                    ["SUPERVISI PENILAIAN HASIL BELAJAR"],
                    ["No", "Komponen Penilaian", "Skor (1-4)", "Catatan / Bukti Fisik"],
                    ...ITEMS_PENILAIAN.map((item, idx) => [idx + 1, item, state.penilaian[idx].score || "-", state.penilaian[idx].note || "-"])
                ];
                XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(dataPenilaian), "Penilaian");

                // Sheet 4: Observasi PM
                const dataPM = [
                    ["OBSERVASI PEMBELAJARAN MENDALAM (PM)"],
                    ["No", "Kategori", "Aspek Pengamatan PM", "Bukti Pembelajaran", "Catatan / Refleksi Supervisor"],
                    ...ITEMS_PM.map((item, idx) => [idx + 1, item.category, item.text, state.pm[idx].bukti || "-", state.pm[idx].catatan || "-"])
                ];
                XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(dataPM), "Observasi PM");

                const fileName = `Supervisi_${state.identity.namaGuru.replace(/[^a-zA-Z0-0]/g, '_')}_${state.identity.tp.replace('/', '-')}.xlsx`;
                XLSX.writeFile(wb, fileName);
                showToast('File Excel berhasil di-export!', 'success');
            } catch (e) {
                console.error('Gagal export Excel', e);
                showToast('Terjadi kesalahan saat meng-export Excel', 'error');
            }
        }

        // TRIGGER CETAK / SAVE PDF
        function triggerPrint() {
            switchTab('tab-rekap');
            setTimeout(() => {
                window.print();
            }, 200);
        }

        // MONITORING STATUS GURU (KHUSUS ADMIN)
        let monGuruItems = [];
        let monFilter = 'all';

        async function openMonitoringGuru() {
            const modal = document.getElementById('modal-monitoring-guru');
            const body = document.getElementById('monitoring-guru-body');
            if (!modal || !body) return;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            body.innerHTML = '<tr><td colspan="7" class="py-8 text-center text-slate-400"><i class="fas fa-spinner fa-spin mr-2"></i>Memuat status pengisian guru...</td></tr>';
            try {
                const r = await obsApi('monitoring_guru');
                const sum = r.data.summary || {};
                monGuruItems = r.data.items || [];
                document.getElementById('mon-total').textContent = sum.total_guru ?? 0;
                document.getElementById('mon-sudah').textContent = sum.sudah_isi ?? 0;
                document.getElementById('mon-belum').textContent = sum.belum_isi ?? 0;
                document.getElementById('mon-persen').textContent = (sum.persentase ?? 0) + '%';
                renderMonitoringGuru();
            } catch (e) {
                body.innerHTML = '<tr><td colspan="7" class="py-8 text-center text-rose-600">Gagal memuat: ' + escapeHtml(e.message) + '</td></tr>';
            }
        }

        function closeMonitoringGuru() {
            const modal = document.getElementById('modal-monitoring-guru');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function setMonFilter(filterVal, btnEl) {
            monFilter = filterVal;
            document.querySelectorAll('#mon-filter-bar .mon-filter-btn').forEach(b => {
                b.className = 'mon-filter-btn px-3 py-1.5 rounded-full text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 transition';
            });
            if (btnEl) {
                btnEl.className = 'mon-filter-btn px-3 py-1.5 rounded-full text-xs font-semibold bg-slate-900 text-white transition';
            }
            renderMonitoringGuru();
        }

        function getFilteredMonitoringItems() {
            const q = (document.getElementById('mon-search')?.value || '').trim().toLowerCase();
            return monGuruItems.filter(it => {
                if (monFilter === 'sudah' && !it.sudah_isi) return false;
                if (monFilter === 'belum' && it.sudah_isi) return false;
                if (monFilter === 'self' && !(it.jml_self > 0)) return false;
                if (monFilter === 'obs' && !(it.jml_observasi > 0)) return false;
                if (monFilter === 'guru' && it.kategori === 'tu') return false;
                if (monFilter === 'tu' && it.kategori !== 'tu') return false;
                if (q !== '') {
                    const hay = ((it.nama_guru || '') + ' ' + (it.nip || '') + ' ' + (it.mapel || '') + ' ' + (it.kategori || '')).toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });
        }

        function renderMonitoringGuru() {
            const body = document.getElementById('monitoring-guru-body');
            if (!body) return;
            const list = getFilteredMonitoringItems();
            if (!list.length) {
                body.innerHTML = '<tr><td colspan="7" class="py-8 text-center text-slate-400">Tidak ada data guru/TU yang sesuai filter.</td></tr>';
                return;
            }
            body.innerHTML = list.map((it, idx) => {
                const isTu = it.kategori === 'tu';
                const roleBadge = isTu
                    ? '<span class="ml-1.5 px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 uppercase">TU</span>'
                    : '';

                const statusBadge = it.sudah_isi
                    ? '<span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700"><i class="fas fa-check-circle mr-1"></i>Sudah</span>'
                    : '<span class="px-2.5 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-700"><i class="fas fa-clock mr-1"></i>Belum</span>';

                let jenisBadges = '<span class="text-xs text-slate-400">-</span>';
                if (it.sudah_isi) {
                    const parts = [];
                    if (isTu) {
                        parts.push(`<span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-100 text-amber-800">Self-Assessment TU (${it.jml_self}x)</span>`);
                    } else {
                        if (it.jml_self > 0) parts.push(`<span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-indigo-100 text-indigo-700">Self (${it.jml_self}x)</span>`);
                        if (it.jml_observasi > 0) parts.push(`<span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-teal-100 text-teal-700">Admin (${it.jml_observasi}x)</span>`);
                    }
                    jenisBadges = '<div class="flex flex-wrap gap-1">' + parts.join('') + '</div>';
                    if (it.last_tanggal) {
                        jenisBadges += `<div class="text-[11px] text-slate-400 mt-0.5">${escapeHtml(it.last_tanggal)}</div>`;
                    }
                }

                const nilaiTxt = it.sudah_isi
                    ? `<span class="font-bold text-slate-800">${Number(it.last_nilai).toFixed(2)}</span> <span class="text-xs text-slate-500">(${escapeHtml(it.last_predikat || '-')})</span>`
                    : '<span class="text-slate-400">-</span>';

                let aksiBtn = '<span class="text-xs text-slate-400">-</span>';
                if (isTu && it.last_id_tu_sa > 0) {
                    aksiBtn = `<a href="../tu/cetak_self_assessment_pdf.php?id=${it.last_id_tu_sa}" target="_blank" class="inline-block px-2.5 py-1 rounded-lg bg-rose-600 text-white text-xs font-semibold hover:bg-rose-500"><i class="fas fa-file-pdf mr-1"></i>PDF</a>`;
                } else if (it.last_id_observasi > 0) {
                    aksiBtn = `<button onclick="closeMonitoringGuru(); openObservasi(${it.last_id_observasi})" class="px-2.5 py-1 rounded-lg bg-blue-600 text-white text-xs font-semibold hover:bg-blue-500">Buka</button>`;
                }

                return `
                <tr class="hover:bg-slate-50">
                    <td class="py-2.5 px-3 text-slate-500 text-xs">${idx + 1}</td>
                    <td class="py-2.5 px-3">
                        <div class="font-semibold text-slate-800">${escapeHtml(it.nama_guru)}${roleBadge}</div>
                        <div class="text-xs text-slate-400">${escapeHtml(it.nip || '-')}</div>
                    </td>
                    <td class="py-2.5 px-3 text-xs text-slate-600">${escapeHtml(it.mapel || '-')}</td>
                    <td class="py-2.5 px-3 text-center whitespace-nowrap">${statusBadge}</td>
                    <td class="py-2.5 px-3">${jenisBadges}</td>
                    <td class="py-2.5 px-3 text-center whitespace-nowrap">${nilaiTxt}</td>
                    <td class="py-2.5 px-3 text-right whitespace-nowrap">${aksiBtn}</td>
                </tr>`;
            }).join('');
        }

        function exportMonitoringExcel() {
            const list = getFilteredMonitoringItems();
            if (!list.length) {
                showToast('Tidak ada data untuk di-export.', 'info');
                return;
            }
            const rows = [
                ['REKAP STATUS PENGISIAN OBSERVASI PBM GURU & SELF-ASSESSMENT TU'],
                ['No', 'Kategori', 'Nama Guru / TU', 'NIP / Akun', 'Mapel / Jabatan', 'Status', 'Jml Self-Assessment', 'Jml Observasi Admin', 'Tanggal / Periode Terakhir', 'Nilai Terakhir', 'Predikat'],
                ...list.map((it, i) => [
                    i + 1,
                    it.kategori === 'tu' ? 'Tata Usaha (TU)' : 'Guru',
                    it.nama_guru || '-',
                    it.nip || '-',
                    it.mapel || '-',
                    it.sudah_isi ? 'Sudah Mengisi' : 'Belum Mengisi',
                    it.jml_self || 0,
                    it.jml_observasi || 0,
                    it.last_tanggal || '-',
                    it.sudah_isi ? Number(it.last_nilai).toFixed(2) : '-',
                    it.sudah_isi ? (it.last_predikat || '-') : '-'
                ])
            ];
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet(rows), 'Status Guru & TU');
            XLSX.writeFile(wb, 'Status_Observasi_Guru_dan_TU.xlsx');
            showToast('Rekap Status Guru & TU berhasil di-export ke Excel!', 'success');
        }

        // PENGATURAN ASESOR & ASESI (KHUSUS ADMIN)
        let asesorMappings = [];
        let selectedAsesiSet = new Set();

        async function openAsesorMappingModal() {
            const modal = document.getElementById('modal-asesor-mapping');
            if (!modal) return;
            modal.classList.remove('hidden');
            modal.classList.add('flex');

            const sel = document.getElementById('map-asesor-select');
            if (sel && sel.options.length <= 1) {
                sel.innerHTML = '<option value="">-- Pilih Guru Asesor --</option>' +
                    M.guru.map(g => `<option value="${g.id_guru}">${escapeHtml(g.nama_guru)}${g.nip ? ' (' + escapeHtml(g.nip) + ')' : ''}</option>`).join('');
            }
            selectedAsesiSet.clear();
            renderAsesorChecklist();

            const tbody = document.getElementById('map-table-body');
            if (tbody) tbody.innerHTML = '<tr><td colspan="3" class="py-6 text-center text-slate-400"><i class="fas fa-spinner fa-spin mr-1"></i>Memuat data mapping...</td></tr>';
            try {
                const r = await obsApi('mapping_list');
                asesorMappings = r.data || [];
                renderAsesorMappings();
            } catch (e) {
                if (tbody) tbody.innerHTML = '<tr><td colspan="3" class="py-6 text-center text-rose-600">' + escapeHtml(e.message) + '</td></tr>';
            }
        }

        function closeAsesorMappingModal() {
            const modal = document.getElementById('modal-asesor-mapping');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function toggleAsesiCheck(idGuru, checked) {
            const sid = String(idGuru);
            if (checked) selectedAsesiSet.add(sid);
            else selectedAsesiSet.delete(sid);
            const cntEl = document.getElementById('map-selected-count');
            if (cntEl) cntEl.textContent = selectedAsesiSet.size + ' dipilih';
        }

        function renderAsesorChecklist() {
            const box = document.getElementById('map-asesi-checklist');
            if (!box) return;
            const asesorId = String(document.getElementById('map-asesor-select')?.value || '');
            const q = (document.getElementById('map-asesi-search')?.value || '').trim().toLowerCase();

            // Tandai guru yang sudah dipasangkan ke asesor ini
            const alreadySet = new Set(
                asesorMappings.filter(m => String(m.id_asesor) === asesorId).map(m => String(m.id_asesi))
            );

            const filtered = M.guru.filter(g => {
                if (asesorId && String(g.id_guru) === asesorId) return false;
                if (!q) return true;
                return ((g.nama_guru || '') + ' ' + (g.nip || '') + ' ' + (g.mapel || '')).toLowerCase().includes(q);
            });

            if (!filtered.length) {
                box.innerHTML = '<div class="text-xs text-slate-400 text-center py-4">Tidak ada guru yang cocok.</div>';
                return;
            }
            box.innerHTML = filtered.map(g => {
                const gid = String(g.id_guru);
                const isAlready = alreadySet.has(gid);
                const isChecked = selectedAsesiSet.has(gid);
                return `
                <label class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg hover:bg-amber-50/70 cursor-pointer border border-transparent ${isChecked ? 'bg-amber-50 border-amber-200' : ''}">
                    <div class="flex items-center gap-2 min-w-0">
                        <input type="checkbox" ${isChecked ? 'checked' : ''} ${isAlready ? 'disabled' : ''} onchange="toggleAsesiCheck(${g.id_guru}, this.checked)" class="rounded text-amber-600 focus:ring-amber-500">
                        <div class="min-w-0">
                            <div class="text-xs font-semibold text-slate-800 truncate">${escapeHtml(g.nama_guru)}</div>
                            <div class="text-[11px] text-slate-400 truncate">${escapeHtml(g.mapel || g.nip || '-')}</div>
                        </div>
                    </div>
                    ${isAlready ? '<span class="text-[10px] font-bold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full flex-shrink-0">Sudah</span>' : ''}
                </label>`;
            }).join('');

            const cntEl = document.getElementById('map-selected-count');
            if (cntEl) cntEl.textContent = selectedAsesiSet.size + ' dipilih';
        }

        async function saveAsesorMapping() {
            const asesorId = parseInt(document.getElementById('map-asesor-select')?.value || '0', 10);
            const asesiIds = Array.from(selectedAsesiSet).map(v => parseInt(v, 10)).filter(v => v > 0);
            if (!asesorId) {
                showToast('Pilih guru Asesor terlebih dahulu.', 'error');
                return;
            }
            if (!asesiIds.length) {
                showToast('Pilih minimal satu guru Asesi.', 'error');
                return;
            }
            const btn = document.getElementById('btn-save-mapping');
            if (btn) btn.disabled = true;
            try {
                const r = await obsApi('mapping_save', { id_asesor: asesorId, asesi_ids: asesiIds });
                asesorMappings = r.data || [];
                selectedAsesiSet.clear();
                renderAsesorChecklist();
                renderAsesorMappings();
                showToast('Penugasan asesor berhasil disimpan (' + (r.saved ?? asesiIds.length) + ' pasangan baru).', 'success');
            } catch (e) {
                showToast('Gagal menyimpan: ' + e.message, 'error');
            } finally {
                if (btn) btn.disabled = false;
            }
        }

        function renderAsesorMappings() {
            const tbody = document.getElementById('map-table-body');
            const totalEl = document.getElementById('map-total-count');
            if (totalEl) totalEl.textContent = asesorMappings.length;
            if (!tbody) return;

            const q = (document.getElementById('map-table-search')?.value || '').trim().toLowerCase();
            const list = asesorMappings.filter(m => {
                if (!q) return true;
                return ((m.nama_asesor || '') + ' ' + (m.nama_asesi || '') + ' ' + (m.mapel_asesi || '')).toLowerCase().includes(q);
            });

            if (!list.length) {
                tbody.innerHTML = '<tr><td colspan="3" class="py-8 text-center text-slate-400">Belum ada penugasan asesor &amp; asesi.</td></tr>';
                return;
            }
            tbody.innerHTML = list.map(m => `
                <tr class="hover:bg-slate-50">
                    <td class="py-2 px-3">
                        <div class="font-bold text-slate-800"><i class="fas fa-user-tie text-amber-600 mr-1"></i>${escapeHtml(m.nama_asesor)}</div>
                        <div class="text-[11px] text-slate-400">${escapeHtml(m.nip_asesor || '-')}</div>
                    </td>
                    <td class="py-2 px-3">
                        <div class="font-semibold text-slate-700">${escapeHtml(m.nama_asesi)}</div>
                        <div class="text-[11px] text-slate-400">${escapeHtml(m.mapel_asesi || m.nip_asesi || '-')}</div>
                    </td>
                    <td class="py-2 px-3 text-right">
                        <button type="button" onclick="deleteAsesorMapping(${m.id_mapping})" class="px-2 py-1 rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-600 hover:text-white transition" title="Hapus penugasan">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </td>
                </tr>
            `).join('');
        }

        async function deleteAsesorMapping(idMapping) {
            if (!confirm('Hapus penugasan asesor-asesi ini?')) return;
            try {
                const r = await obsApi('mapping_delete', { id_mapping: idMapping });
                asesorMappings = r.data || [];
                renderAsesorChecklist();
                renderAsesorMappings();
                showToast('Penugasan berhasil dihapus.', 'info');
            } catch (e) {
                showToast('Gagal menghapus: ' + e.message, 'error');
            }
        }

        // HELPER UTILITIES
        function escapeHtml(str) {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function showToast(msg, type = 'success') {
            const toast = document.getElementById('toast');
            const icon = document.getElementById('toast-icon');
            const text = document.getElementById('toast-message');

            text.innerText = msg;

            if (type === 'success') {
                icon.className = 'fas fa-check-circle text-emerald-400 text-lg';
            } else if (type === 'info') {
                icon.className = 'fas fa-info-circle text-blue-400 text-lg';
            } else {
                icon.className = 'fas fa-exclamation-circle text-rose-400 text-lg';
            }

            toast.classList.remove('translate-y-20', 'opacity-0', 'pointer-events-none');
            toast.classList.add('translate-y-0', 'opacity-100');

            setTimeout(() => {
                toast.classList.remove('translate-y-0', 'opacity-100');
                toast.classList.add('translate-y-20', 'opacity-0', 'pointer-events-none');
            }, 3000);
        }
    </script>
</body>
</html>