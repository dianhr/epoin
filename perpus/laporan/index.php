<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Koneksi database tidak tersedia. Pastikan path config/koneksi.php benar dan variabel $conn dibuat di sana.');
}

if (!isset($_SESSION['perpus_login'])) {
    header('Location: ../login.php');
    exit;
}

$err = '';

function h($v){
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$daily = [];
$weekly = [];
$monthly = [];
$yearly = [];

try {
    $res = $conn->query("SELECT tanggal_pinjam, COUNT(*) AS total FROM peminjaman GROUP BY tanggal_pinjam ORDER BY tanggal_pinjam DESC LIMIT 31");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $daily[] = $row;
        }
    }

    $res = $conn->query("SELECT YEARWEEK(tanggal_pinjam, 1) AS tahun_minggu, MIN(tanggal_pinjam) AS start_date, MAX(tanggal_pinjam) AS end_date, COUNT(*) AS total FROM peminjaman GROUP BY tahun_minggu ORDER BY tahun_minggu DESC LIMIT 12");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $weekly[] = $row;
        }
    }

    $res = $conn->query("SELECT DATE_FORMAT(tanggal_pinjam, '%Y-%m') AS tahun_bulan, COUNT(*) AS total FROM peminjaman GROUP BY tahun_bulan ORDER BY tahun_bulan DESC LIMIT 24");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $monthly[] = $row;
        }
    }

    $res = $conn->query("SELECT YEAR(tanggal_pinjam) AS tahun, COUNT(*) AS total FROM peminjaman GROUP BY tahun ORDER BY tahun DESC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $yearly[] = $row;
        }
    }
} catch (Throwable $e) {
    $err = $e->getMessage();
}
require_once __DIR__ . '/../_layout.php';
perpus_render_layout_start('Laporan Perpustakaan', 'laporan', '../');
?>

    <?php if ($err): ?>
        <div class="alert alert-warning rounded-3">Perlu penyesuaian: <?= h($err) ?></div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1">Rekap Peminjaman Buku Siswa</h5>
            <div class="text-muted small">Ringkasan peminjaman berdasarkan periode harian, mingguan, bulanan, dan tahunan.</div>
        </div>
        <button type="button" class="btn btn-outline-primary btn-sm px-3" onclick="window.print()">
            <i class="bi bi-printer me-1"></i>Cetak Laporan
        </button>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="perpus-card h-100">
                <div class="perpus-card-header">
                    <h5><i class="bi bi-calendar-day text-primary me-2"></i>Harian (Terbaru)</h5>
                </div>
                <?php if (empty($daily)): ?>
                    <div class="text-center text-muted py-4">Belum ada data</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table perpus-table">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th style="width:120px">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($daily as $d): ?>
                                <tr>
                                    <td><?= h($d['tanggal_pinjam']) ?></td>
                                    <td><span class="badge bg-primary-subtle text-primary rounded-pill px-3"><?= h($d['total']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="perpus-card h-100">
                <div class="perpus-card-header">
                    <h5><i class="bi bi-calendar-week text-success me-2"></i>Mingguan (12 Periode Terakhir)</h5>
                </div>
                <?php if (empty($weekly)): ?>
                    <div class="text-center text-muted py-4">Belum ada data</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table perpus-table">
                            <thead>
                            <tr>
                                <th>Tahun-Minggu</th>
                                <th>Range</th>
                                <th style="width:120px">Total</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($weekly as $w): ?>
                                <tr>
                                    <td class="fw-semibold"><?= h($w['tahun_minggu']) ?></td>
                                    <td class="text-muted"><?= h($w['start_date']) ?> s/d <?= h($w['end_date']) ?></td>
                                    <td><span class="badge bg-success-subtle text-success rounded-pill px-3"><?= h($w['total']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="perpus-card h-100">
                <div class="perpus-card-header">
                    <h5><i class="bi bi-calendar-month text-warning me-2"></i>Bulanan (24 Periode Terakhir)</h5>
                </div>
                <?php if (empty($monthly)): ?>
                    <div class="text-center text-muted py-4">Belum ada data</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table perpus-table">
                            <thead>
                            <tr>
                                <th>Bulan</th>
                                <th style="width:120px">Total</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($monthly as $m): ?>
                                <tr>
                                    <td class="fw-semibold"><?= h($m['tahun_bulan']) ?></td>
                                    <td><span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-3"><?= h($m['total']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="perpus-card h-100">
                <div class="perpus-card-header">
                    <h5><i class="bi bi-calendar3 text-info me-2"></i>Tahunan</h5>
                </div>
                <?php if (empty($yearly)): ?>
                    <div class="text-center text-muted py-4">Belum ada data</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table perpus-table">
                            <thead>
                            <tr>
                                <th>Tahun</th>
                                <th style="width:120px">Total</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($yearly as $y): ?>
                                <tr>
                                    <td class="fw-semibold"><?= h($y['tahun']) ?></td>
                                    <td><span class="badge bg-info-subtle text-info-emphasis rounded-pill px-3"><?= h($y['total']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

<?php perpus_render_layout_end(); ?>

