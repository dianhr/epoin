<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_nilai_us'])) {
        $id_siswa = intval($_POST['id_siswa']);
        $id_mapel = intval($_POST['id_mapel']);
        $nilai_us = intval($_POST['nilai_us']);
        $tahun_pelajaran = $_POST['tahun_pelajaran'];
        
        if ($id_siswa == 0 || $id_mapel == 0 || empty($tahun_pelajaran)) {
            $message = "Error: Data input tidak lengkap";
        } else {
            $check = $conn->prepare("SELECT id FROM tb_nilai_us WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
            $check->bind_param("iis", $id_siswa, $id_mapel, $tahun_pelajaran);
            $check->execute();
            $result = $check->get_result();
            
            if ($result->num_rows > 0) {
                $update = $conn->prepare("UPDATE tb_nilai_us SET nilai_us = ? WHERE id_siswa = ? AND id_mapel = ? AND tahun_pelajaran = ?");
                $update->bind_param("iiis", $nilai_us, $id_siswa, $id_mapel, $tahun_pelajaran);
            } else {
                $update = $conn->prepare("INSERT INTO tb_nilai_us (id_siswa, id_mapel, tahun_pelajaran, nilai_us) VALUES (?, ?, ?, ?)");
                $update->bind_param("iisi", $id_siswa, $id_mapel, $tahun_pelajaran, $nilai_us);
            }
            
            if ($update->execute()) {
                $message = "Nilai US berhasil disimpan!";
            } else {
                $message = "Gagal menyimpan nilai US: " . $conn->error;
            }
        }
    } elseif (isset($_POST['bulk_import'])) {
        // Bulk import logic bisa ditambahkan di sini
        $message = "Fitur import dalam pengembangan";
    }
}

// Filter values
$filter_tingkat = isset($_GET['filter_tingkat']) ? $_GET['filter_tingkat'] : 'XII';
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '2024/2025';
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// Available options
$tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];
$tingkat_options = ['', 'X', 'XI', 'XII'];

// Get classes filtered by tingkat
$where_kelas = "";
if (!empty($filter_tingkat)) {
    $where_kelas = " WHERE nama_kelas LIKE '" . $conn->real_escape_string($filter_tingkat) . "%'";
}
$kelas_result = $conn->query("SELECT * FROM tb_kelas" . $where_kelas . " ORDER BY nama_kelas");
$kelas_ids = [];
$kelas_map = [];
while ($k = $kelas_result->fetch_assoc()) {
    $kelas_ids[] = $k['id_kelas'];
    $kelas_map[$k['id_kelas']] = $k['nama_kelas'];
}

// Get mapel untuk US (hanya mapel yang memiliki US)
$id_jurusan_kelas = 0;
if ($filter_kelas > 0) {
    $kelas_stmt = $conn->prepare("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = ?");
    $kelas_stmt->bind_param("i", $filter_kelas);
    $kelas_stmt->execute();
    $kelas_result = $kelas_stmt->get_result();
    if ($kelas_row = $kelas_result->fetch_assoc()) {
        $id_jurusan_kelas = intval($kelas_row['id_jurusan']);
    }
    $kelas_stmt->close();
}
$jurusan_filter_sql = $id_jurusan_kelas > 0 ? "(id_jurusan IS NULL OR id_jurusan = $id_jurusan_kelas)" : "1=1";
$mapel_result = $conn->query("SELECT id_mapel, nama_mapel FROM mapel WHERE $jurusan_filter_sql ORDER BY nama_mapel");
$mapel_array = [];
while ($m = $mapel_result->fetch_assoc()) {
    $mapel_array[] = $m;
}

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$offset = ($page - 1) * $limit;

// Count total students
$count_sql = "SELECT COUNT(*) as total FROM tb_siswa s";
$where_conditions = [];
if (!empty($search_query)) {
    $where_conditions[] = "s.nama_siswa LIKE '%" . $conn->real_escape_string($search_query) . "%'";
}
if (!empty($filter_tingkat) && !empty($kelas_ids)) {
    $where_conditions[] = "s.id_kelas IN (" . implode(',', $kelas_ids) . ")";
} elseif ($filter_kelas > 0) {
    $where_conditions[] = "s.id_kelas = " . intval($filter_kelas);
}
if (!empty($where_conditions)) {
    $count_sql .= " WHERE " . implode(' AND ', $where_conditions);
}
$count_result = $conn->query($count_sql);
$total_siswa = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_siswa / $limit);

// Get students
if (!empty($kelas_ids) && $filter_kelas == 0) {
    $types = str_repeat('i', count($kelas_ids)) . 'ii';
    $params = array_merge($kelas_ids, [$limit, $offset]);
    $where_search = !empty($search_query) ? " AND s.nama_siswa LIKE '%" . $conn->real_escape_string($search_query) . "%'" : "";
    $siswa_query = $conn->prepare("SELECT s.*, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas WHERE s.id_kelas IN (" . implode(',', array_fill(0, count($kelas_ids), '?')) . ") $where_search ORDER BY k.nama_kelas, s.nama_siswa LIMIT ? OFFSET ?");
    $siswa_query->bind_param($types, ...$params);
    $siswa_query->execute();
    $siswa_result = $siswa_query->get_result();
} elseif ($filter_kelas > 0) {
    $where_search = !empty($search_query) ? " AND s.nama_siswa LIKE '%" . $conn->real_escape_string($search_query) . "%'" : "";
    $siswa_query = $conn->prepare("SELECT s.*, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas WHERE s.id_kelas = ? $where_search ORDER BY k.nama_kelas, s.nama_siswa LIMIT ? OFFSET ?");
    $siswa_query->bind_param("iii", $filter_kelas, $limit, $offset);
    $siswa_query->execute();
    $siswa_result = $siswa_query->get_result();
} else {
    $where_search = !empty($search_query) ? " WHERE s.nama_siswa LIKE '%" . $conn->real_escape_string($search_query) . "%'" : "";
    $siswa_result = $conn->query("SELECT s.*, k.nama_kelas FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas $where_search ORDER BY k.nama_kelas, s.nama_siswa LIMIT $limit OFFSET $offset");
}
$siswa_data = [];
if ($siswa_result) {
    $siswa_data = $siswa_result->fetch_all(MYSQLI_ASSOC);
}

// Load existing nilai US
$us_data = [];
$tahun_esc = $conn->real_escape_string($filter_tahun);
$us_query = "SELECT id_siswa, id_mapel, nilai_us FROM tb_nilai_us WHERE tahun_pelajaran = '$tahun_esc'";
$us_result = $conn->query($us_query);
while ($row = $us_result->fetch_assoc()) {
    $us_data[$row['id_siswa']][$row['id_mapel']] = $row['nilai_us'];
}

// Function to build pagination URL
function getPaginationUrl($page) {
    $params = $_GET;
    $params['page'] = $page;
    return '?' . http_build_query($params);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Nilai US - EPOIN</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .nilai-input { width: 70px; text-align: center; }
        .nilai-rendah { background-color: #f8d7da !important; border-color: #f5c6cb !important; }
        .table-responsive { overflow-x: auto; }
        .autocomplete-dropdown { position: absolute; z-index: 1000; background: white; border: 1px solid #ddd; border-radius: 4px; max-height: 300px; overflow-y: auto; width: 100%; display: none; }
        .autocomplete-item { padding: 10px; cursor: pointer; border-bottom: 1px solid #eee; }
        .autocomplete-item:hover, .autocomplete-item.active { background-color: #f8f9fa; }
        .search-container { position: relative; }
    </style>
</head>
<body>
    <div class="container-fluid py-4">
        <h2 class="mb-4">📊 Manajemen Nilai Ujian Sekolah (US)</h2>
        
        <?php if ($message): ?>
            <div class="alert alert-info"><?= $message ?></div>
        <?php endif; ?>

        <!-- Filter Section -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label">Tingkat</label>
                        <select name="filter_tingkat" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($tingkat_options as $t): ?>
                                <option value="<?= $t ?>" <?= $filter_tingkat == $t ? 'selected' : '' ?>><?= $t ?: 'Semua Tingkat' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Kelas</label>
                        <select name="filter_kelas" class="form-select" onchange="this.form.submit()">
                            <option value="0">Semua Kelas</option>
                            <?php foreach ($kelas_map as $id => $nama): ?>
                                <option value="<?= $id ?>" <?= $filter_kelas == $id ? 'selected' : '' ?>><?= $nama ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Tahun Pelajaran</label>
                        <select name="filter_tahun" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($tahun_pelajaran_options as $t): ?>
                                <option value="<?= $t ?>" <?= $filter_tahun == $t ? 'selected' : '' ?>><?= $t ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 search-container">
                        <label class="form-label">Cari Siswa</label>
                        <input type="text" id="search" name="search" class="form-control" value="<?= htmlspecialchars($search_query) ?>" placeholder="Nama siswa...">
                        <div id="autocomplete-dropdown" class="autocomplete-dropdown"></div>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">&nbsp;</label>
                        <button type="submit" class="btn btn-primary w-100">Cari</button>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">&nbsp;</label>
                        <a href="../leger/index.php" class="btn btn-secondary w-100">Kembali ke Leger</a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Table Nilai US -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th class="text-center">No</th>
                                <th>NIS</th>
                                <th>Nama Siswa</th>
                                <th>Kelas</th>
                                <?php foreach ($mapel_array as $mapel): ?>
                                    <th class="text-center bg-warning text-dark"><?= htmlspecialchars($mapel['nama_mapel']) ?></th>
                                <?php endforeach; ?>
                                <th class="text-center bg-info text-white">Rata-rata US</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = $offset + 1;
                            foreach ($siswa_data as $siswa): 
                                $total_us = 0;
                                $count_us = 0;
                            ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= htmlspecialchars($siswa['nis']) ?></td>
                                <td><?= htmlspecialchars($siswa['nama_siswa']) ?></td>
                                <td><?= htmlspecialchars($siswa['nama_kelas']) ?></td>
                                <?php foreach ($mapel_array as $mapel): 
                                    $nilai = isset($us_data[$siswa['id_siswa']][$mapel['id_mapel']]) ? $us_data[$siswa['id_siswa']][$mapel['id_mapel']] : '';
                                    if ($nilai > 0) {
                                        $total_us += $nilai;
                                        $count_us++;
                                    }
                                ?>
                                    <td class="text-center p-1">
                                        <input type="text" 
                                            class="nilai-input form-control form-control-sm us-input" 
                                            value="<?= $nilai ?>"
                                            data-id-siswa="<?= $siswa['id_siswa'] ?>"
                                            data-id-mapel="<?= $mapel['id_mapel'] ?>"
                                            data-nama="<?= htmlspecialchars($siswa['nama_siswa'] . ' - US ' . $mapel['nama_mapel']) ?>"
                                            placeholder="-"
                                            onchange="updateNilaiUS(this)"
                                            onblur="updateNilaiUS(this)">
                                    </td>
                                <?php endforeach; ?>
                                <td class="text-center fw-bold bg-info text-white">
                                    <?= $count_us > 0 ? number_format($total_us / $count_us, 2) : '-' ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <nav aria-label="Page navigation" class="mt-3">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                            <li class="page-item"><a class="page-link" href="<?= getPaginationUrl($page - 1) ?>">Previous</a></li>
                        <?php endif; ?>
                        <?php
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        if ($start_page > 1): ?>
                            <li class="page-item"><a class="page-link" href="<?= getPaginationUrl(1) ?>">1</a></li>
                            <?php if ($start_page > 2): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                        <?php endif; ?>
                        <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= getPaginationUrl($i) ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <?php if ($end_page < $total_pages): ?>
                            <?php if ($end_page < $total_pages - 1): ?><li class="page-item disabled"><span class="page-link">...</span></li><?php endif; ?>
                            <li class="page-item"><a class="page-link" href="<?= getPaginationUrl($total_pages) ?>"><?= $total_pages ?></a></li>
                        <?php endif; ?>
                        <?php if ($page < $total_pages): ?>
                            <li class="page-item"><a class="page-link" href="<?= getPaginationUrl($page + 1) ?>">Next</a></li>
                        <?php endif; ?>
                    </ul>
                    <div class="pagination-info text-center mt-2">
                        Menampilkan <?= $offset + 1 ?> - <?= min($offset + $limit, $total_siswa) ?> dari <?= number_format($total_siswa) ?> siswa
                    </div>
                </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Update nilai US via AJAX
        function updateNilaiUS(input) {
            const nilai = parseInt(input.value) || 0;
            if (nilai < 0 || nilai > 100) {
                alert('Nilai harus 0-100');
                input.value = '';
                return;
            }

            const formData = new FormData();
            formData.append('update_nilai_us', '1');
            formData.append('id_siswa', input.dataset.idSiswa);
            formData.append('id_mapel', input.dataset.idMapel);
            formData.append('nilai_us', nilai);
            formData.append('tahun_pelajaran', '<?= $filter_tahun ?>');

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            }).then(response => response.text())
            .then(data => {
                input.style.backgroundColor = '#d4edda';
                setTimeout(() => {
                    input.style.backgroundColor = '';
                    highlightLowGrades();
                    recalcRataRata(input.closest('tr'));
                }, 500);
            }).catch(err => {
                alert('Save failed: ' + err);
            });
        }

        function recalcRataRata(row) {
            const inputs = row.querySelectorAll('.us-input');
            let total = 0;
            let count = 0;
            inputs.forEach(input => {
                const val = parseInt(input.value) || 0;
                if (val > 0) {
                    total += val;
                    count++;
                }
            });
            const rataCell = row.querySelector('.bg-info');
            rataCell.textContent = count > 0 ? (total / count).toFixed(2) : '-';
        }

        function highlightLowGrades() {
            const inputs = document.querySelectorAll('.us-input');
            inputs.forEach(input => {
                const val = parseInt(input.value) || 0;
                if (val > 0 && val < 70) {
                    input.classList.add('nilai-rendah');
                } else {
                    input.classList.remove('nilai-rendah');
                }
            });
        }

        // Autocomplete search
        let currentFocus = -1;
        let searchTimeout;
        const searchInput = document.getElementById('search');
        const autocompleteDropdown = document.getElementById('autocomplete-dropdown');

        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const query = this.value;
                clearTimeout(searchTimeout);
                if (query.length < 2) {
                    autocompleteDropdown.style.display = 'none';
                    return;
                }
                const filterTahun = document.querySelector('select[name="filter_tahun"]').value;
                const filterTingkat = document.querySelector('select[name="filter_tingkat"]').value;
                const filterKelas = document.querySelector('select[name="filter_kelas"]').value;
                
                searchTimeout = setTimeout(() => {
                    fetch(`../../autocomplete/siswa_leger_search.php?q=${encodeURIComponent(query)}&tahun=${encodeURIComponent(filterTahun)}&tingkat=${encodeURIComponent(filterTingkat)}&kelas=${encodeURIComponent(filterKelas)}`)
                        .then(response => response.json())
                        .then(data => {
                            autocompleteDropdown.innerHTML = '';
                            currentFocus = -1;
                            if (data.length > 0) {
                                autocompleteDropdown.style.display = 'block';
                                data.forEach((item, index) => {
                                    const div = document.createElement('div');
                                    div.className = 'autocomplete-item';
                                    div.innerHTML = `<strong>${item.nama_siswa}</strong><br><small class="text-muted">${item.nama_kelas} • ${item.nis}</small>`;
                                    div.addEventListener('click', function() {
                                        searchInput.value = item.nama_siswa;
                                        autocompleteDropdown.style.display = 'none';
                                        searchInput.form.submit();
                                    });
                                    autocompleteDropdown.appendChild(div);
                                });
                            } else {
                                autocompleteDropdown.style.display = 'none';
                            }
                        });
                }, 300);
            });

            searchInput.addEventListener('keydown', function(e) {
                const items = autocompleteDropdown.querySelectorAll('.autocomplete-item');
                if (e.key === 'ArrowDown') {
                    currentFocus++;
                    addActive(items);
                    e.preventDefault();
                } else if (e.key === 'ArrowUp') {
                    currentFocus--;
                    addActive(items);
                    e.preventDefault();
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    if (currentFocus > -1 && items[currentFocus]) items[currentFocus].click();
                    else this.form.submit();
                } else if (e.key === 'Escape') {
                    autocompleteDropdown.style.display = 'none';
                }
            });

            function addActive(items) {
                if (!items.length) return false;
                removeActive(items);
                if (currentFocus >= items.length) currentFocus = 0;
                if (currentFocus < 0) currentFocus = items.length - 1;
                if (items[currentFocus]) items[currentFocus].classList.add('active');
            }

            function removeActive(items) {
                items.forEach(item => item.classList.remove('active'));
            }

            document.addEventListener('click', function(e) {
                if (!searchInput.contains(e.target) && !autocompleteDropdown.contains(e.target)) {
                    autocompleteDropdown.style.display = 'none';
                }
            });
        }

        // Init on load
        document.addEventListener('DOMContentLoaded', () => {
            highlightLowGrades();
        });
    </script>
</body>
</html>
