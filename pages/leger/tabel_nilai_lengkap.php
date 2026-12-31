
<?php
include '../../config/koneksi.php';
session_start();

if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['admin', 'guru'])) {
    header("Location: ../../login.php");
    exit;
}

$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '2024/2025';
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_tingkat = isset($_GET['filter_tingkat']) ? $_GET['filter_tingkat'] : '';
$siswa_id = isset($_GET['siswa_id']) ? intval($_GET['siswa_id']) : 0;
$tingkat_safe = $filter_tingkat ? $conn->real_escape_string($filter_tingkat) : '';
$filter_tingkat_esc = $filter_tingkat ? $conn->real_escape_string($filter_tingkat) : '';
$filter_tahun_esc = $conn->real_escape_string($filter_tahun);
$siswa_id_safe = $siswa_id ? $conn->real_escape_string($siswa_id) : '';
?>
<!DOCTYPE html>

<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tabel Nilai Lengkap - Leger</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .table-section { margin-bottom: 3rem; }
        .section-header { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white; 
            margin-top: 2rem;
            padding: 1rem;
            border-radius: 0.5rem;
        }
        .table-container { max-height: 60vh; overflow-y: auto; }
        th { position: sticky; top: 0; z-index: 10; background: white; }
        .nilai-cell { text-align: center; font-weight: 500; }
        .no-data { color: #6c757d; font-style: italic; }
        @media (max-width: 768px) {
            .table { font-size: 0.85rem; }
        }
    </style>
</head>
<body>
<div class="container-fluid mt-4">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-grid-3x3-gap"></i> Tabel Nilai Lengkap - Tahun <?= htmlspecialchars($filter_tahun) ?></h2>
        <a href="index.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Kembali</a>
    </div>

    <?php
    // Ambil tahun pelajaran dari tabel tb_tahun_ajaran (dinamis)
    $tahun_pelajaran_options = [];
    $tahun_query = $conn->query("SELECT tahun_ajaran FROM tb_tahun_ajaran ORDER BY tahun_ajaran DESC");
    while ($row = $tahun_query->fetch_assoc()) {
        $tahun_pelajaran_options[] = $row['tahun_ajaran'];
    }
    // Jika tabel kosong, set default
    if (empty($tahun_pelajaran_options)) {
        $tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];
    }
    ?>
    <!-- Filter Form -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET">
                <div class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label">Tahun Pelajaran</label>
                        <select name="filter_tahun" class="form-select" onchange="this.form.submit()">
                            <?php foreach($tahun_pelajaran_options as $th): ?>
                                <option value="<?= $th ?>" <?= $filter_tahun == $th ? 'selected' : '' ?>><?= $th ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Tingkat</label>
                        <select name="filter_tingkat" class="form-select" onchange="this.form.submit()">
                            <option value="" <?= empty($filter_tingkat) ? 'selected' : '' ?>>Semua Tingkat</option>
                            <option value="X" <?= $filter_tingkat == 'X' ? 'selected' : '' ?>>X</option>
                            <option value="XI" <?= $filter_tingkat == 'XI' ? 'selected' : '' ?>>XI</option>
                            <option value="XII" <?= $filter_tingkat == 'XII' ? 'selected' : '' ?>>XII</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Kelas</label>
                        <?php
                        $kelas_query = "SELECT * FROM tb_kelas";
                        if ($filter_tingkat) {
                            $kelas_query .= " WHERE nama_kelas LIKE '$tingkat_safe%'";
                        }
                        $kelas_query .= " ORDER BY nama_kelas";
                        $kelas_result = $conn->query($kelas_query);
                        ?>
                        <select name="filter_kelas" class="form-select" onchange="this.form.submit()">
                            <option value="0" <?= $filter_kelas == 0 ? 'selected' : '' ?>>Semua Kelas<?= $filter_tingkat ? ' ' . $filter_tingkat : '' ?></option>
                            <?php while ($k = $kelas_result->fetch_assoc()): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Nama Siswa <small class="text-muted">(Autocomplete)</small></label>
                        <input type="text" class="form-control" id="search_siswa_nama" name="siswa_nama" placeholder="Cari nama siswa..." value="<?= htmlspecialchars(isset($_GET['siswa_nama']) ? $_GET['siswa_nama'] : '') ?>" autocomplete="off">
                        <input type="hidden" id="siswa_id" name="siswa_id" value="<?= $siswa_id ?>">
            <div id="siswa-results" class="position-absolute border bg-white shadow-sm" style="z-index: 1050; max-height: 200px; overflow-y: auto; width: 100%; display: none;"></div>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary me-2">Filter</button>
                        <a href="?filter_tahun=<?= $filter_tahun ?>" class="btn btn-outline-secondary">Reset Semua</a>
                    </div>
                </div>
            </form>
        </div>
    </div>
            </form>
        </div>
    </div>

    <!-- 1. Tabel Nilai Reguler Semua Semester (tb_leger_nilai) -->
    <div class="table-section">
        <div class="section-header">
            <h4><i class="bi bi-book-half"></i> 1. Nilai Reguler - Semua Semester (tb_leger_nilai)</h4>
<small>Tahun: <?= htmlspecialchars($filter_tahun) ?> | Tingkat: <?= $filter_tingkat ?: 'Semua' ?> | Kelas: <?= $filter_kelas == 0 ? 'Semua' : 'Kelas ' . $filter_kelas ?></small>
        </div>

        <div class="table-responsive table-container">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>NIS</th>
                        <th>Nama Siswa</th>
                        <th>Kelas</th>
                        <th>Semester</th>
                        <th>Mapel</th>
                        <th>Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
$where_reg_parts = ["ln.tahun_pelajaran = '$filter_tahun_esc'"];
    if ($filter_kelas > 0) $where_reg_parts[] = "s.id_kelas = " . intval($filter_kelas);
    if ($filter_tingkat) $where_reg_parts[] = "k.nama_kelas LIKE '$filter_tingkat_esc%'";
    if ($siswa_id) $where_reg_parts[] = "ln.id_siswa = $siswa_id_safe";
    $where_reg = implode(' AND ', $where_reg_parts);
    $sql_reg = "SELECT s.nis, s.nama_siswa, k.nama_kelas, ln.semester, m.nama_mapel, ln.nilai
                                FROM tb_leger_nilai ln 
                                JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
                                JOIN tb_kelas k ON k.id_kelas = s.id_kelas
                                JOIN mapel m ON m.id_mapel = ln.id_pelajaran
                                WHERE $where_reg 
                                ORDER BY k.nama_kelas, s.nama_siswa, ln.semester, m.nama_mapel";

                    $result_reg = $conn->query($sql_reg);
                    $no = 1;
                    if ($result_reg && $result_reg->num_rows > 0) {
                        while ($row = $result_reg->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= htmlspecialchars($row['nis']) ?></td>
                            <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                            <td><?= htmlspecialchars($row['nama_kelas']) ?></td>
                            <td class="text-center fw-bold"><?= $row['semester'] ?></td>
                            <td><?= htmlspecialchars($row['nama_mapel']) ?></td>
                            <td class="nilai-cell fw-bold"><?= $row['nilai'] ? $row['nilai'] : '-' ?></td>
                        </tr>
                        <?php endwhile;
                    } else { ?>
                        <tr>
                            <td colspan="7" class="text-center no-data py-4">Belum ada data nilai reguler</td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 2. Tabel Nilai US (tb_nilai_us) -->
    <div class="table-section">
        <div class="section-header">
            <h4><i class="bi bi-clipboard-check"></i> 2. Nilai US / Ujian Sekolah (tb_nilai_us)</h4>
        </div>
        <div class="table-responsive table-container">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>NIS</th>
                        <th>Nama Siswa</th>
                        <th>Kelas</th>
                        <th>Mapel</th>
                        <th>Nilai US</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
$where_us_parts = ["nu.tahun_pelajaran = '$filter_tahun_esc'", "nu.nilai_us IS NOT NULL"];
    if ($filter_kelas > 0) $where_us_parts[] = "s.id_kelas = " . intval($filter_kelas);
    if ($filter_tingkat) $where_us_parts[] = "k.nama_kelas LIKE '$filter_tingkat_esc%'";
    if ($siswa_id) $where_us_parts[] = "nu.id_siswa = $siswa_id_safe";
    $where_us = implode(' AND ', $where_us_parts);
    $sql_us = "SELECT s.nis, s.nama_siswa, k.nama_kelas, m.nama_mapel, nu.nilai_us
                               FROM tb_nilai_us nu
                               JOIN tb_siswa s ON s.id_siswa = nu.id_siswa
                               JOIN tb_kelas k ON k.id_kelas = s.id_kelas
                               JOIN mapel m ON m.id_mapel = nu.id_mapel
                               WHERE $where_us
                               ORDER BY k.nama_kelas, s.nama_siswa, m.nama_mapel";

                    $result_us = $conn->query($sql_us);
                    $no = 1;
                    if ($result_us && $result_us->num_rows > 0) {
                        while ($row = $result_us->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= htmlspecialchars($row['nis']) ?></td>
                            <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                            <td><?= htmlspecialchars($row['nama_kelas']) ?></td>
                            <td><?= htmlspecialchars($row['nama_mapel']) ?></td>
                            <td class="nilai-cell fw-bold"><?= $row['nilai_us'] ?></td>
                        </tr>
                        <?php endwhile;
                    } else { ?>
                        <tr>
                            <td colspan="6" class="text-center no-data py-4">Belum ada data nilai US</td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 3. Tabel Nilai PKL (data_pkl) -->
    <div class="table-section">
        <div class="section-header">
            <h4><i class="bi bi-briefcase"></i> 3. Nilai PKL (data_pkl)</h4>
        </div>
        <div class="table-responsive table-container">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>NIS</th>
                        <th>Nama Siswa</th>
                        <th>Kelas</th>
                        <th>Nilai PKL</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
$where_pkl_parts = ["dp.nilai_pkl IS NOT NULL", "dp.nilai_pkl != ''"];
    if ($filter_kelas > 0) $where_pkl_parts[] = "s.id_kelas = " . intval($filter_kelas);
    if ($filter_tingkat) $where_pkl_parts[] = "k.nama_kelas LIKE '$filter_tingkat_esc%'";
    if ($siswa_id) $where_pkl_parts[] = "dp.id_siswa = $siswa_id_safe";
    $where_pkl = implode(' AND ', $where_pkl_parts);
    $sql_pkl = "SELECT s.nis, s.nama_siswa, k.nama_kelas, dp.nilai_pkl
                                FROM data_pkl dp
                                JOIN tb_siswa s ON s.id_siswa = dp.id_siswa
                                JOIN tb_kelas k ON k.id_kelas = s.id_kelas
                                WHERE $where_pkl
                                ORDER BY k.nama_kelas, s.nama_siswa";

                    $result_pkl = $conn->query($sql_pkl);
                    $no = 1;
                    if ($result_pkl && $result_pkl->num_rows > 0) {
                        while ($row = $result_pkl->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= htmlspecialchars($row['nis']) ?></td>
                            <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                            <td><?= htmlspecialchars($row['nama_kelas']) ?></td>
                            <td class="nilai-cell fw-bold"><?= $row['nilai_pkl'] ?></td>
                        </tr>
                        <?php endwhile;
                    } else { ?>
                        <tr>
                            <td colspan="5" class="text-center no-data py-4">Belum ada data nilai PKL</td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 4. Tabel Nilai Akhir -->
    <div class="table-section">
        <div class="section-header">
            <h4><i class="bi bi-award"></i> 4. Ringkasan Nilai Akhir Per Siswa</h4>
        </div>
        <div class="table-responsive table-container">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>Nama Siswa</th>
                        <th>Kelas</th>
                        <th>Rata-rata Reguler (1-6)</th>
                        <th>Rata-rata US</th>
                        <th>Nilai Akhir (70% Reg + 30% US)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
$where_final_parts = ["1=1"];
    $params_final = [];
    $types_final = '';
    if ($filter_kelas > 0) {
        $where_final_parts[] = "s.id_kelas = ?";
        $params_final[] = $filter_kelas;
        $types_final .= 'i';
    }
    if ($filter_tingkat) {
        $where_final_parts[] = "k.nama_kelas LIKE '$filter_tingkat_esc%'";
    }
    if ($siswa_id) {
        $where_final_parts[] = "s.id_siswa = $siswa_id_safe";
    }
    $where_final = implode(' AND ', $where_final_parts);
    $sql_final = "SELECT s.id_siswa, s.nama_siswa, k.nama_kelas,
                                  AVG(ln.nilai) as rata_reguler,
                                  AVG(nu.nilai_us) as rata_us
                                  FROM tb_siswa s 
                                  JOIN tb_kelas k ON s.id_kelas = k.id_kelas
                                  LEFT JOIN tb_leger_nilai ln ON ln.id_siswa = s.id_siswa AND ln.tahun_pelajaran = '$filter_tahun_esc'
                                  LEFT JOIN tb_nilai_us nu ON nu.id_siswa = s.id_siswa AND nu.tahun_pelajaran = '$filter_tahun_esc'
                                  WHERE $where_final
                                  GROUP BY s.id_siswa
                                  HAVING rata_reguler IS NOT NULL OR rata_us IS NOT NULL
                                  ORDER BY k.nama_kelas, s.nama_siswa";
                    
                    $stmt_final = $conn->prepare($sql_final);
                    if (!empty($params_final)) {
                        $stmt_final->bind_param($types_final, ...$params_final);
                    }
                    $stmt_final->execute();
                    $result_final = $stmt_final->get_result();
                    
                    $no = 1;
                    if ($result_final && $result_final->num_rows > 0) {
                        while ($row = $result_final->fetch_assoc()): 
                            $rata_reg = $row['rata_reguler'] ? number_format($row['rata_reguler'], 2) : '-';
                            $rata_us = $row['rata_us'] ? number_format($row['rata_us'], 2) : '-';
// Load dynamic bobot
$bobot_query = $conn->prepare("SELECT bobot_reguler, bobot_us FROM tb_bobot_nilai WHERE tahun_pelajaran = ?");
$bobot_query->bind_param("s", $filter_tahun);
$bobot_query->execute();
$bobot_result = $bobot_query->get_result();
$bobot_row = $bobot_result->fetch_assoc();
$bobot_reg = $bobot_row ? floatval($bobot_row['bobot_reguler']) : 0.70;
$bobot_us = $bobot_row ? floatval($bobot_row['bobot_us']) : 0.30;

$nilai_akhir = ($row['rata_reguler'] && $row['rata_us']) ?
    number_format(($row['rata_reguler'] * $bobot_reg + $row['rata_us'] * $bobot_us), 2) : '-';
                        ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= htmlspecialchars($row['nama_siswa']) ?></td>
                            <td><?= htmlspecialchars($row['nama_kelas']) ?></td>
                            <td class="nilai-cell"><?= $rata_reg ?></td>
                            <td class="nilai-cell fw-bold"><?= $rata_us ?></td>
                            <td class="nilai-cell fw-bold text-success"><?= $nilai_akhir ?></td>
                        </tr>
                        <?php endwhile;
                    } else { ?>
                        <tr>
                            <td colspan="6" class="text-center no-data py-4">Belum ada data nilai akhir</td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Export Buttons -->
    <div class="card bg-light">
        <div class="card-body">
            <h6><i class="bi bi-download"></i> Export Data</h6>
            <div class="btn-group" role="group">
                <a href="export_nilai_lengkap.php?filter_tahun=<?= $filter_tahun ?>&filter_tingkat=<?= $filter_tingkat ?>&filter_kelas=<?= $filter_kelas ?>" class="btn btn-success">
                    <i class="bi bi-file-earmark-excel"></i> Excel
                </a>
                <a href="export_nilai_lengkap_pdf.php?filter_tahun=<?= $filter_tahun ?>&filter_tingkat=<?= $filter_tingkat ?>&filter_kelas=<?= $filter_kelas ?>" class="btn btn-primary" target="_blank">
                    <i class="bi bi-file-earmark-pdf"></i> PDF
                </a>

                <button onclick="printTable()" class="btn btn-outline-secondary">
                    <i class="bi bi-printer"></i> Print
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function printTable() {
    window.print();
}

let autocompleteActive = false;

// Autocomplete Nama Siswa
document.getElementById('search_siswa_nama').addEventListener('input', function() {
    const query = this.value;
    const resultsDiv = document.getElementById('siswa-results');
    
    if (query.length < 2) {
        resultsDiv.style.display = 'none';
        return;
    }
    
    fetch(`../../autocomplete/siswa_search.php?q=${encodeURIComponent(query)}`)
        .then(response => response.json())
        .then(data => {
            resultsDiv.innerHTML = '';
            if (data.length > 0) {
                data.forEach(siswa => {
                    const div = document.createElement('div');
                    div.className = 'dropdown-item';
                    div.innerHTML = `<strong>${siswa.nis}</strong> - ${siswa.nama_siswa}<br><small>${siswa.nama_kelas} ${siswa.nama_jurusan || ''}</small>`;
                    div.onclick = () => selectSiswa(siswa);
                    resultsDiv.appendChild(div);
                });
                resultsDiv.style.display = 'block';
                autocompleteActive = true;
            } else {
                resultsDiv.style.display = 'none';
            }
        })
        .catch(error => console.error('Autocomplete error:', error));
});

document.addEventListener('click', function(e) {
    if (!autocompleteActive || e.target.closest('#siswa-results')) return;
    document.getElementById('siswa-results').style.display = 'none';
    autocompleteActive = false;
});

function selectSiswa(siswa) {
    document.getElementById('search_siswa_nama').value = siswa.nama_siswa;
    document.getElementById('siswa_id').value = siswa.id_siswa;
    document.getElementById('siswa-results').style.display = 'none';
    autocompleteActive = false;
    document.querySelector('form').submit(); // Auto-submit form
}

</script>
</body>
</html>