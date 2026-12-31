<?php
session_start();
include '../config/koneksi.php';

// --- Pengecekan Keamanan ---
require_once __DIR__ . '/_auth.php';
hubin_require_auth();

// Get filter values
$filter_kelas = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$filter_tingkat = isset($_GET['tingkat']) ? $_GET['tingkat'] : '';
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// Available tingkat options
$tingkat_options = ['x', 'xi', 'xii'];

// Get options for filters
$kelas_list = [];
$kelas_query = "SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas";
$kelas_result = $conn->query($kelas_query);
while ($row = $kelas_result->fetch_assoc()) {
    $kelas_list[] = $row;
}

// Query to get student PKL mapping data
$query = "
    SELECT 
        s.nama_siswa, 
        k.nama_kelas, 
        dp.mulai, 
        dp.akhir
    FROM data_pkl dp
    JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    WHERE dp.mulai IS NOT NULL AND dp.akhir IS NOT NULL
";

// Add search condition
if (!empty($search_query)) {
    $query .= " AND s.nama_siswa LIKE '%" . $conn->real_escape_string($search_query) . "%'";
}

// Filter by class
if ($filter_kelas > 0) {
    $query .= " AND s.id_kelas = $filter_kelas";
}

// Filter by tingkat
if ($filter_tingkat && in_array($filter_tingkat, $tingkat_options)) {
    $query .= " AND LOWER(k.nama_kelas) LIKE '" . $conn->real_escape_string($filter_tingkat) . "%'";
}

$query .= " ORDER BY dp.mulai DESC, s.nama_siswa ASC";

$result = $conn->query($query);

// --- Data Preparation for Chart ---
$all_data = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $all_data[] = $row;
    }
    // Reset result pointer if you need to loop it again for the table, but we'll use $all_data instead.
}

$start_counts = [];
$end_counts = [];
foreach ($all_data as $row) {
    $start_date = $row['mulai'];
    $end_date = $row['akhir'];
    
    if (!isset($start_counts[$start_date])) $start_counts[$start_date] = 0;
    $start_counts[$start_date]++;
    
    if (!isset($end_counts[$end_date])) $end_counts[$end_date] = 0;
    $end_counts[$end_date]++;
}

// Get all unique dates and sort them
$all_dates = array_unique(array_merge(array_keys($start_counts), array_keys($end_counts)));
sort($all_dates);

$chart_labels = [];
$chart_start_data = [];
$chart_end_data = [];
foreach ($all_dates as $date) {
    $chart_labels[] = date('d M Y', strtotime($date));
    $chart_start_data[] = $start_counts[$date] ?? 0;
    $chart_end_data[] = $end_counts[$date] ?? 0;
}
require_once __DIR__ . '/_layout.php';
hubin_render_layout_start('Distribusi Siswa PKL', 'mapingsiswa.php', '<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>');
?>
<div class="hubin-card p-3 p-md-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-0"><i class="bi bi-people-fill text-success me-2"></i>Pemetaan Tanggal PKL Siswa</h4>
            <div class="small text-muted">Pantau jadwal mulai &amp; selesai PKL siswa per kelas dan tingkat.</div>
        </div>
    </div>

    <!-- Chart Section -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Grafik Harian Mulai & Selesai PKL</h5>
        </div>
        <div class="card-body">
            <div style="height: 350px;">
                <canvas id="pklChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="mb-4">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="search" class="form-label">Cari Nama Siswa</label>
                <input type="text" class="form-control" id="search" name="search" placeholder="Ketik nama..." value="<?= htmlspecialchars($search_query) ?>">
            </div>
            <div class="col-md-3">
                <label for="tingkat" class="form-label">Filter Tingkat</label>
                <select name="tingkat" id="tingkat" class="form-select">
                    <option value="">-- Semua Tingkat --</option>
                    <?php foreach ($tingkat_options as $tingkat): ?>
                        <option value="<?= $tingkat; ?>" <?= ($filter_tingkat == $tingkat) ? 'selected' : ''; ?>><?= strtoupper($tingkat); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="kelas" class="form-label">Filter Kelas</label>
                <select name="kelas" id="kelas" class="form-select">
                    <option value="0">-- Semua Kelas --</option>
                    <?php foreach ($kelas_list as $kelas): ?>
                        <option value="<?= $kelas['id_kelas']; ?>" <?= ($filter_kelas == $kelas['id_kelas']) ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($kelas['nama_kelas']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex flex-column">
                <button type="submit" class="btn btn-primary w-100 mb-2">Filter</button>
                <a href="mapingsiswa.php" class="btn btn-secondary w-100">Reset</a>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover table-bordered">
            <thead class="table-light">
                <tr class="text-center">
                    <th width="5%">No</th>
                    <th width="35%">Nama Siswa</th>
                    <th width="20%">Kelas</th>
                    <th width="20%">Tanggal Mulai PKL</th>
                    <th width="20%">Tanggal Akhir PKL</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($all_data)): ?>
                    <?php $no = 1; ?>
                    <?php foreach ($all_data as $row): ?>
                        <tr>
                            <td class="text-center"><?= $no++; ?></td>
                            <td><?= htmlspecialchars($row['nama_siswa']); ?></td>
                            <td class="text-center"><?= htmlspecialchars($row['nama_kelas'] ?? '-'); ?></td>
                            <td class="text-center">
                                <?= htmlspecialchars(date('d F Y', strtotime($row['mulai']))); ?>
                            </td>
                            <td class="text-center">
                                <?= htmlspecialchars(date('d F Y', strtotime($row['akhir']))); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center">Tidak ada data pemetaan PKL yang ditemukan.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ctx = document.getElementById('pklChart');
    if (!ctx) return;

    const labels = <?= json_encode($chart_labels) ?>;
    const startData = <?= json_encode($chart_start_data) ?>;
    const endData = <?= json_encode($chart_end_data) ?>;

    if (labels.length > 0) {
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Siswa Mulai PKL',
                        data: startData,
                        backgroundColor: 'rgba(40, 167, 69, 0.7)',
                        borderColor: 'rgba(40, 167, 69, 1)',
                        borderWidth: 1
                    },
                    {
                        label: 'Siswa Selesai PKL',
                        data: endData,
                        backgroundColor: 'rgba(220, 53, 69, 0.7)',
                        borderColor: 'rgba(220, 53, 69, 1)',
                        borderWidth: 1
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1,
                            callback: function(value) { if (Number.isInteger(value)) { return value; } }
                        },
                        title: {
                            display: true,
                            text: 'Jumlah Siswa'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Tanggal'
                        }
                    }
                },
                plugins: {
                    legend: { position: 'top' },
                    title: { display: true, text: 'Jumlah Siswa yang Memulai dan Menyelesaikan PKL per Hari' }
                }
            }
        });
    } else {
        ctx.parentElement.innerHTML = '<p class="text-center text-muted my-5">Tidak ada data untuk ditampilkan pada grafik.</p>';
    }
});
</script>
<?php hubin_render_layout_end(); ?>