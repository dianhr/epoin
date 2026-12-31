<?php
session_start();
include '../../config/koneksi.php';

// Proteksi role: hanya BK atau Admin
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['bk', 'admin'])) {
    header("Location: ../../login.php");
    exit;
}

$nama_user = $_SESSION['nama_user'] ?? 'Pengguna';

// --- LOGIKA FILTER DAN PENGAMBILAN DATA ---

$bulan_sekarang = date('m');
$tahun_sekarang = date('Y');

// Ambil filter dari URL, atau gunakan tanggal saat ini sebagai default
$bulan_filter = isset($_GET['bulan']) ? (int)$_GET['bulan'] : $bulan_sekarang;
$tahun_filter = isset($_GET['tahun']) ? (int)$_GET['tahun'] : $tahun_sekarang;

$laporan_data = [];
$stats = ['total' => 0, 'selesai' => 0, 'proses' => 0, 'panggil' => 0];

// Query untuk mengambil data konseling berdasarkan filter bulan dan tahun
$stmt = $conn->prepare("
    SELECT k.tanggal, k.kategori, k.permasalahan, k.tindak_lanjut, k.status, 
           s.nama_siswa, kl.nama_kelas, u.nama_user as nama_konselor
    FROM konseling k
    JOIN tb_siswa s ON k.id_siswa = s.id_siswa
    JOIN tb_kelas kl ON s.id_kelas = kl.id_kelas
    LEFT JOIN tb_user u ON k.id_user = u.id_user
    WHERE MONTH(k.tanggal) = ? AND YEAR(k.tanggal) = ?
    ORDER BY k.tanggal ASC
");
$stmt->bind_param("ii", $bulan_filter, $tahun_filter);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $laporan_data[] = $row;
    if ($row['status'] == 'Selesai') {
        $stats['selesai']++;
    } elseif ($row['status'] == 'Panggil') {
        $stats['panggil']++;
        $stats['proses']++; // Panggil juga dihitung sebagai proses aktif
    } else { // Proses
        $stats['proses']++;
    }
}
$stats['total'] = count($laporan_data);
$stmt->close();

// Helper untuk mendapatkan nama bulan dalam Bahasa Indonesia
function getNamaBulan($nomor_bulan) {
    $bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];
    return $bulan[(int)$nomor_bulan] ?? '';
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Bulanan Konseling</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../../assets/css/bk-dashboard.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/bk-dashboard.css') ?: time() ?>" rel="stylesheet">
    <style>
        .navbar-brand { font-weight: 600; }
        .card-header h5 { margin-bottom: 0; }
        .stat-card { border-left: 4px solid; }
        .table-sm th, .table-sm td { padding: 0.5rem; }

        /* CSS untuk mode cetak */
        @media print {
            body { background-color: #fff; }
            .no-print { display: none !important; }
            .container-fluid { padding: 0 !important; }
            .card { box-shadow: none !important; border: 1px solid #dee2e6 !important; }
            #area-cetak {
                visibility: visible;
                width: 100%;
                position: absolute;
                left: 0;
                top: 0;
            }
            .table { font-size: 11px; }
            .table th, .table td {
                padding: 0.3rem;
                vertical-align: middle;
            }
            .stat-card { border: 1px solid #eee; }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/_layout.php'; bk_render_shell_start('laporan.php', 'Laporan Bulanan Konseling'); ?>

<div class="container-fluid px-0">
    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center no-print">
            <h5 class="py-2"><i class="bi bi-filter-circle me-2"></i>Filter Laporan Konseling</h5>
            <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
                <div class="col-auto">
                    <select name="bulan" class="form-select">
                        <?php for ($i = 1; $i <= 12; $i++): ?>
                            <option value="<?= $i ?>" <?= $i == $bulan_filter ? 'selected' : '' ?>><?= getNamaBulan($i) ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-auto">
                    <select name="tahun" class="form-select">
                        <?php for ($i = $tahun_sekarang; $i >= $tahun_sekarang - 5; $i--): ?>
                            <option value="<?= $i ?>" <?= $i == $tahun_filter ? 'selected' : '' ?>><?= $i ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i> Tampilkan</button>
                    <button type="button" onclick="window.print()" class="btn btn-success"><i class="bi bi-printer me-1"></i> Cetak</button>
                </div>
            </form>
        </div>
        <div class="card-body" id="area-cetak">
            <div class="text-center mb-4">
                <h4 class="mb-1">LAPORAN BIMBINGAN KONSELING</h4>
                <h5 class="text-muted">Periode: <?= getNamaBulan($bulan_filter) ?> <?= $tahun_filter ?></h5>
            </div>

            <!-- Statistik Ringkas -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="card stat-card border-primary h-100">
                        <div class="card-body text-center">
                            <h6 class="text-muted">Total Kasus Ditangani</h6>
                            <h3 class="fw-bold"><?= $stats['total'] ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card stat-card border-success h-100">
                        <div class="card-body text-center">
                            <h6 class="text-muted">Kasus Selesai</h6>
                            <h3 class="fw-bold text-success"><?= $stats['selesai'] ?></h3>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card stat-card border-warning h-100">
                        <div class="card-body text-center">
                            <h6 class="text-muted">Kasus Aktif / Proses</h6>
                            <h3 class="fw-bold text-warning"><?= $stats['proses'] ?></h3>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabel Detail Laporan -->
            <div class="table-responsive">
                <table class="table table-bordered table-hover table-sm">
                    <thead class="table-light text-center">
                        <tr>
                            <th>No</th>
                            <th>Tanggal</th>
                            <th>Nama Siswa</th>
                            <th>Kelas</th>
                            <th>Kategori</th>
                            <th>Permasalahan</th>
                            <th>Tindak Lanjut</th>
                            <th>Status</th>
                            <th>Konselor</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($laporan_data)): ?>
                            <tr>
                                <td colspan="9" class="text-center text-muted p-4">Tidak ada data konseling untuk periode ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php $no = 1; foreach ($laporan_data as $data): ?>
                                <tr>
                                    <td class="text-center"><?= $no++ ?></td>
                                    <td class="text-center"><?= date('d/m/Y', strtotime($data['tanggal'])) ?></td>
                                    <td><?= htmlspecialchars($data['nama_siswa']) ?></td>
                                    <td class="text-center"><?= htmlspecialchars($data['nama_kelas']) ?></td>
                                    <td class="text-center"><?= htmlspecialchars($data['kategori']) ?></td>
                                    <td><?= nl2br(htmlspecialchars($data['permasalahan'])) ?></td>
                                    <td><?= !empty($data['tindak_lanjut']) ? nl2br(htmlspecialchars($data['tindak_lanjut'])) : '-' ?></td>
                                    <td class="text-center">
                                        <?php
                                            $status_class = '';
                                            if ($data['status'] == 'Proses') $status_class = 'bg-warning text-dark';
                                            else if ($data['status'] == 'Selesai') $status_class = 'bg-success';
                                            else if ($data['status'] == 'Panggil') $status_class = 'bg-danger';
                                        ?>
                                        <span class="badge <?= $status_class ?>"><?= htmlspecialchars($data['status']) ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($data['nama_konselor'] ?? 'N/A') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="row mt-4">
                <div class="col-8"></div>
                <div class="col-4 text-center">
                    <p class="mb-5">Cikampek, <?= date('d') ?> <?= getNamaBulan(date('m')) ?> <?= date('Y') ?></p>
                    <p class="mb-0"><strong><u><?= htmlspecialchars($nama_user) ?></u></strong></p>
                    <p>Guru BK</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php bk_render_shell_end(); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>