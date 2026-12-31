<?php
session_start();
if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../../login.php');
    exit;
}
include '../../config/koneksi.php';

// Parameters (same as rekap_ujian_praktek.php for consistency)
$limit = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 20;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$mapel_filter = isset($_GET['mapel']) ? (int)$_GET['mapel'] : 0;
$semester_filter = isset($_GET['semester']) ? (int)$_GET['semester'] : 0;
$tahun_filter = isset($_GET['tahun']) ? trim($_GET['tahun']) : '';
$kelas_filter = isset($_GET['kelas']) ? (int)$_GET['kelas'] : 0;
$jurusan_filter = isset($_GET['jurusan']) ? (int)$_GET['jurusan'] : 0;
$offset = ($page - 1) * $limit;

// Build WHERE clause
$where_conditions = ['1=1'];
$params = [];
$types = '';

if ($search) {
    $where_conditions[] = "(s.nama_lengkap LIKE ? OR s.nis LIKE ? OR m.nama_mapel LIKE ? OR u.nama_user LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
    $types .= 'ssss';
}
if ($mapel_filter) { $where_conditions[] = "up.id_mapel = ?"; $params[] = $mapel_filter; $types .= 'i'; }
if ($semester_filter) { $where_conditions[] = "up.semester = ?"; $params[] = $semester_filter; $types .= 'i'; }
if ($tahun_filter) { $where_conditions[] = "up.tahun_pelajaran = ?"; $params[] = $tahun_filter; $types .= 's'; }
if ($kelas_filter) { $where_conditions[] = "s.id_kelas = ?"; $params[] = $kelas_filter; $types .= 'i'; }
if ($jurusan_filter) { $where_conditions[] = "k.id_jurusan = ?"; $params[] = $jurusan_filter; $types .= 'i'; }
$where = implode(' AND ', $where_conditions);

// Count total - with defensive checks like rekap_ujian_praktek.php
$count_sql = "SELECT COUNT(*) as total FROM tb_ujian_praktek up 
              JOIN tb_siswa s ON up.id_siswa = s.id_siswa 
              JOIN mapel m ON up.id_mapel = m.id_mapel 
              LEFT JOIN tb_user u ON up.input_by = u.id_user 
              WHERE $where";
$stmt_count = $conn->prepare($count_sql);
if (!empty($params)) {
    if (!$stmt_count || !$stmt_count->bind_param($types, ...$params)) {
        error_log("Count bind failed: " . $conn->error);
        $total = 0;
    } else {
        $stmt_count->execute();
    }
} else {
    if ($stmt_count) {
        $stmt_count->execute();
    }
}
if ($stmt_count) {
    $total_result = $stmt_count->get_result();
    $total_row = $total_result->fetch_assoc();
    $total = $total_row['total'] ?? 0;
} else {
    $total = 0;
}
$total_pages = ceil($total / $limit);

// Fetch data - with defensive checks
$data_sql = "SELECT up.*, s.nama_lengkap, s.nis, s.id_kelas, k.nama_kelas, j.nama_jurusan, 
             m.nama_mapel, m.id_mapel, u.nama_user as guru_nama,
             up.total_nilai, up.catatan, up.input_date,
             mi.items_json,
             JSON_EXTRACT(mi.items_json, '$[0]') as item1_name,
             JSON_EXTRACT(mi.items_json, '$[1]') as item2_name,
             JSON_EXTRACT(mi.items_json, '$[2]') as item3_name
             FROM tb_ujian_praktek up 
             JOIN tb_siswa s ON up.id_siswa = s.id_siswa 
             JOIN mapel m ON up.id_mapel = m.id_mapel 
             LEFT JOIN tb_user u ON up.input_by = u.id_user 
             LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
             LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan
             LEFT JOIN mapel_items mi ON m.id_mapel = mi.id_mapel
             WHERE $where ORDER BY up.input_date DESC LIMIT ? OFFSET ?";
$stmt_data = $conn->prepare($data_sql);
if ($stmt_data) {
    $new_params = array_merge($params, [$limit, $offset]);
    $new_types = $types . 'ii';
    if ($stmt_data->bind_param($new_types, ...$new_params)) {
        $stmt_data->execute();
        $result = $stmt_data->get_result();
    } else {
        error_log("Data bind failed: " . $conn->error);
        $result = false;
    }
} else {
    error_log("Data query prepare failed: " . $conn->error);
    $result = false;
}

// Stats - with defensive checks
$stats_sql = "SELECT 
    COUNT(*) as total_ujian,
    AVG(up.total_nilai) as rata_rata,
    COUNT(CASE WHEN up.total_nilai >= 75 THEN 1 END) as lulus_count,
    COUNT(CASE WHEN up.total_nilai IS NULL OR up.total_nilai < 75 THEN 1 END) as belum_lulus
    FROM tb_ujian_praktek up JOIN tb_siswa s ON up.id_siswa = s.id_siswa 
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan
    WHERE $where";
$stmt_stats = $conn->prepare($stats_sql);
if (!empty($params)) {
    if (!$stmt_stats || !$stmt_stats->bind_param($types, ...$params)) {
        error_log("Stats bind failed: " . $conn->error);
    } else {
        $stmt_stats->execute();
    }
} else {
    if ($stmt_stats) {
        $stmt_stats->execute();
    }
}
if ($stmt_stats) {
    $stats_result = $stmt_stats->get_result();
    $stats = $stats_result->fetch_assoc() ?: [];
} else {
    $stats = [];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Manajemen Ujian Praktek - Admin</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
.stats-card { border-radius: 12px; }
.table th { white-space: nowrap; }
.bulk-actions { background: #f8f9fa; border-top: 1px solid #dee2e6; }
.card-hover:hover { transform: translateY(-2px); }
</style>
</head>
<body class="bg-light">
<div class="container mt-4">
    <?php if (isset($db_error)): ?>
    <div class="alert alert-danger">
        <strong>Database Error:</strong> <?= htmlspecialchars($db_error) ?> 
        <br><small>Check <code>C:/xampp/apache/logs/error.log</code> for details.</small>
    </div>
    <?php endif; ?>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1><i class="bi bi-clipboard2-check text-warning"></i> Manajemen Ujian Praktek</h1>
        <a href="../admin.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Dashboard</a>
    </div>

    <!-- Stats Cards -->
    <div class="row mb-4 g-3">
        <div class="col-md-3">
            <div class="card stats-card bg-primary text-white shadow card-hover">
                <div class="card-body text-center">
                    <i class="bi bi-check-circle fs-1 opacity-75"></i>
                    <h3><?= number_format($stats['total_ujian'] ?? 0) ?></h3>
                    <p>Total Ujian</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card bg-success text-white shadow card-hover">
                <div class="card-body text-center">
                    <i class="bi bi-graph-up"></i>
                    <h3><?= round(($stats['rata_rata'] ?? 0), 1) ?>%</h3>
                    <p>Rata-rata Nilai</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card bg-info text-white shadow card-hover">
                <div class="card-body text-center">
                    <i class="bi bi-award"></i>
                    <h3><?= $stats['lulus_count'] ?? 0 ?></h3>
                    <p>Lulus (≥75)</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stats-card bg-warning text-dark shadow card-hover">
                <div class="card-body text-center">
                    <i class="bi bi-exclamation-triangle"></i>
                    <h3><?= $stats['belum_lulus'] ?? 0 ?></h3>
                    <p>Belum Lulus</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Manage Items Button -->
    <div class="text-end mb-4">
        <a href="manage_items.php" class="btn btn-outline-warning">
            <i class="bi bi-gear"></i> Kelola Items Ujian Praktek
        </a>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-header bg-light">
            <h5><i class="bi bi-funnel"></i> Filter & Cari</h5>
        </div>
        <form method="GET" class="card-body">
            <div class="row g-3">
                <div class="col-md-2">
                    <label class="form-label">Tampilkan</label>
                    <select name="limit" class="form-select" onchange="this.form.submit()">
                        <option value="20" <?= $limit==20?'selected':'' ?>>20</option>
                        <option value="50" <?= $limit==50?'selected':'' ?>>50</option>
                        <option value="100" <?= $limit==100?'selected':'' ?>>100</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Mapel</label>
                    <select name="mapel" class="form-select">
                        <option value="0">Semua Mapel</option>
                        <?php
                        $mapels = $conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel");
                        while ($m = $mapels->fetch_assoc()): ?>
                        <option value="<?= $m['id_mapel'] ?>" <?= $mapel_filter==$m['id_mapel']?'selected':'' ?>>
                            <?= htmlspecialchars($m['nama_mapel']) ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Kelas</label>
                    <select name="kelas" class="form-select">
                        <option value="0">Semua Kelas</option>
                        <?php
                        $kelas_list = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas");
                        while ($k = $kelas_list->fetch_assoc()): ?>
                        <option value="<?= $k['id_kelas'] ?>" <?= $kelas_filter==$k['id_kelas']?'selected':'' ?>>
                            <?= htmlspecialchars($k['nama_kelas']) ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label">Semester</label>
<select name="semester" class="form-select">
                        <option value="0">Semua</option>
                        <?php for($s=1; $s<=6; $s++): ?>
                        <option value="<?= $s ?>" <?= $semester_filter==$s ? 'selected' : '' ?>><?= $s ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Tahun</label>
                    <input type="text" name="tahun" class="form-control" value="<?= htmlspecialchars($tahun_filter) ?>" placeholder="2024/2025">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Jurusan</label>
                    <select name="jurusan" class="form-select">
                        <option value="0">Semua</option>
                        <?php
                        $jurusan_list = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan");
                        while ($j = $jurusan_list->fetch_assoc()): ?>
                        <option value="<?= $j['id_jurusan'] ?>" <?= $jurusan_filter==$j['id_jurusan']?'selected':'' ?>>
                            <?= htmlspecialchars($j['nama_jurusan']) ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Cari (Siswa/Mapel/Guru)</label>
                    <div class="input-group">
                        <input type="text" name="search" class="form-control" value="<?= htmlspecialchars($search) ?>">
                        <button type="submit" class="btn btn-primary">Cari</button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Bulk Actions -->
    <form method="POST" action="bulk_actions.php" id="bulkForm" class="mb-3">
        <input type="hidden" name="action" id="bulkAction">
        <?php if ($result && $result->num_rows > 0): ?>
        <div class="bulk-actions p-3 rounded">
            <div class="row align-items-center">
                <div class="col-auto">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="selectAll">
                        <label class="form-check-label" for="selectAll">Pilih Semua (<?= $result->num_rows ?>)</label>
                    </div>
                </div>
                <div class="col">
                    <div class="btn-group" role="group">
                        <button type="button" class="btn btn-danger btn-sm" onclick="bulkAction('delete')">Hapus Terpilih</button>
                        <button type="button" class="btn btn-success btn-sm" onclick="bulkExport('excel')">Export Excel</button>
                        <button type="button" class="btn btn-info btn-sm" onclick="bulkAction('assign_exam')">Assign Ujian</button>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </form>

    <!-- Data Table -->
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover table-striped mb-0">
                <thead class="table-dark">
                    <tr>
                        <th><input type="checkbox" id="selectAll2" onchange="toggleAll()"></th>
                        <th>Siswa / NIS</th>
                        <th>Kelas / Jurusan</th>
                        <?php if ($mapel_filter): 
                            $item_stmt = $conn->prepare("SELECT items_json FROM mapel_items WHERE id_mapel = ?");
                            $item_stmt->bind_param("i", $mapel_filter);
                            $item_stmt->execute();
                            $item_res = $item_stmt->get_result();
                            $items = [];
                            if ($row = $item_res->fetch_assoc()) {
                                $items = json_decode($row['items_json'], true) ?: [];
                            }
                            $items = array_slice($items, 0, 7); // Max 7 items + Total
                            foreach ($items as $i => $item): ?>
                        <th><?= htmlspecialchars($item) ?></th>
                        <?php endforeach; ?>
                        <?php else: ?>
                        <th>Item 1</th>
                        <th>Item 2</th>
                        <th>Item 3</th>
                        <?php endif; ?>
                        <th>Nilai Total</th>
                        <th>Guru Input</th>
                        <th>Tgl Input</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): 
                        while($row = $result->fetch_assoc()): 
                            $status = ($row['total_nilai'] >= 75) ? 'Lulus' : 'Belum';
                            $badge = ($row['total_nilai'] >= 75) ? 'bg-success' : 'bg-warning';
                    ?>
                    <tr>
                        <td><input type="checkbox" name="selected[]" value="<?= $row['id_ujian'] ?>"></td>
                        <td>
                            <strong><?= htmlspecialchars($row['nama_lengkap']) ?></strong><br>
                            <small class="text-muted"><?= htmlspecialchars($row['nis']) ?></small>
                        </td>
                        <td><?= htmlspecialchars($row['nama_kelas'] ?? '-') ?><br>
                            <small><?= htmlspecialchars($row['nama_jurusan'] ?? '-') ?></small></td>
                        <td><?= htmlspecialchars($row['nama_mapel']) ?></td>
<td><?= $row['semester'] ?>/<?= htmlspecialchars($row['tahun_pelajaran']) ?></td>
                        <td><span class="badge <?= $badge ?> fs-6"><?= round($row['total_nilai'],1) ?? '-' ?>%</span>
                            <?php if($row['catatan']): ?><br><small><?= htmlspecialchars(substr($row['catatan'],0,50)) ?>...</small><?php endif; ?></td>
                        <td><?= htmlspecialchars($row['guru_nama'] ?? 'N/A') ?></td>
                        <td><?= date('d/m/Y', strtotime($row['input_date'])) ?></td>
                        <td>
                            <div class="btn-group btn-group-sm">
                                <a href="#" class="btn btn-outline-primary" title="Detail">👁️</a>
                                <a href="../guru/input_ujian_praktek.php?id=<?= $row['id_ujian'] ?>" class="btn btn-outline-warning" title="Edit">✏️</a>
                                <a href="#" class="btn btn-outline-danger bulk-delete" data-id="<?= $row['id_ujian'] ?>" title="Hapus">🗑️</a>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; else: ?>
                    <tr><td colspan="9" class="text-center py-5"><i class="bi bi-inbox fs-1 text-muted"></i><br><strong>Tidak ada data ujian praktek</strong></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Pagination -->
    <?php if($total_pages > 1): ?>
    <nav aria-label="Pagination" class="mt-4">
        <ul class="pagination justify-content-center">
            <?php
            $query = $_GET;
            for($i = max(1, $page-2); $i <= min($total_pages, $page+2); $i++):
                $query['page'] = $i;
                $link = '?' . http_build_query($query);
            ?>
            <li class="page-item <?= $i==$page ? 'active' : '' ?>">
                <a class="page-link" href="<?= $link ?>"><?= $i ?></a>
            </li>
            <?php endfor; ?>
            <li class="page-item disabled"><span class="page-link">/ <?= $total_pages ?></span></li>
        </ul>
    </nav>
    <?php endif; ?>

    <!-- Export All -->
    <div class="text-center mt-4">
        <a href="export_all.php?<?= http_build_query($_GET) ?>" class="btn btn-success me-2">
            <i class="bi bi-file-earmark-excel"></i> Export Semua Excel
        </a>
        <a href="export_pdf.php?<?= http_build_query($_GET) ?>" class="btn btn-danger">
            <i class="bi bi-file-earmark-pdf"></i> Export PDF Rekap
        </a>
    </div>
</div>



<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleAll() {
    document.querySelectorAll('tbody input[type="checkbox"]').forEach(cb => cb.checked = event.target.checked);
}
document.getElementById('selectAll').addEventListener('change', toggleAll);
document.getElementById('selectAll2').addEventListener('change', toggleAll);

function bulkAction(action) {
    if (!confirm(`Yakin ${action == 'delete' ? 'hapus' : 'assign'} data terpilih?`)) return;
    document.getElementById('bulkAction').value = action;
    document.getElementById('bulkForm').submit();
}
function bulkExport(type) {
    const formData = new FormData();
    formData.append('export_type', type);
    document.querySelectorAll('input[name="selected[]"]:checked').forEach(cb => formData.append('ids[]', cb.value));
    window.open(URL.createObjectURL(new Blob([JSON.stringify(Object.fromEntries(formData))])), '_blank');
}


</script>
</body>
</html>

