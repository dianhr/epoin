<?php
require '../../vendor/autoload.php';
include '../../config/koneksi.php';
session_start();

// Cek autentikasi admin
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Handle delete single
$message = '';
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $id_leger = intval($_GET['id']);
    $delete = $conn->prepare("DELETE FROM tb_leger_nilai WHERE id_leger = ?");
    $delete->bind_param("i", $id_leger);
    if ($delete->execute()) {
        $message = "Data nilai berhasil dihapus!";
    }
}

// Handle bulk delete
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_delete'])) {
    if (isset($_POST['selected_ids']) && is_array($_POST['selected_ids']) && count($_POST['selected_ids']) > 0) {
        $selected_ids = array_map('intval', $_POST['selected_ids']);
        $ids_string = implode(',', $selected_ids);
        
        $bulk_delete = $conn->query("DELETE FROM tb_leger_nilai WHERE id_leger IN ($ids_string)");
        if ($bulk_delete) {
            $deleted_count = $conn->affected_rows;
            $message = "$deleted_count data nilai berhasil dihapus!";
        }
    }
}

// Handle update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_nilai'])) {
    $id_leger = intval($_POST['id_leger']);
    $nilai = intval($_POST['nilai']);
    
    if ($nilai < 0 || $nilai > 100) {
        $message = "Nilai harus antara 0-100!";
    } else {
        $update = $conn->prepare("UPDATE tb_leger_nilai SET nilai = ? WHERE id_leger = ?");
        $update->bind_param("ii", $nilai, $id_leger);
        if ($update->execute()) {
            $message = "Nilai berhasil diupdate!";
        }
    }
}

// Get filter values
$filter_kelas = isset($_GET['filter_kelas']) ? intval($_GET['filter_kelas']) : 0;
$filter_mapel = isset($_GET['filter_mapel']) ? intval($_GET['filter_mapel']) : 0;
$filter_semester = isset($_GET['filter_semester']) ? intval($_GET['filter_semester']) : 1;
$filter_tahun = isset($_GET['filter_tahun']) ? $_GET['filter_tahun'] : '2024/2025';
$filter_siswa = isset($_GET['filter_siswa']) ? intval($_GET['filter_siswa']) : 0;

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 50;
$offset = ($page - 1) * $limit;

// Available options
$tahun_pelajaran_options = ['2023/2024', '2024/2025', '2025/2026'];

// Get id_jurusan from selected class
$id_jurusan_kelas = null;
if ($filter_kelas > 0) {
    $kelas_query = $conn->query("SELECT id_jurusan FROM tb_kelas WHERE id_kelas = $filter_kelas");
    if ($kelas_row = $kelas_query->fetch_assoc()) {
        $id_jurusan_kelas = $kelas_row['id_jurusan'];
    }
}

// Get mapel options
if ($Id_jurusan_kelas) {
    $mapel_query = "SELECT * FROM mapel WHERE id_jurusan IS NULL OR id_jurusan = $id_jurusan_kelas ORDER BY COALESCE(urutan, 999), id_jurusan, nama_mapel";
} else {
    $mapel_query = "SELECT * FROM mapel ORDER BY COALESCE(urutan, 999), id_jurusan, nama_mapel";
}
$mapel_result = $conn->query($mapel_query);
$mapel_array = [];
while ($row = $mapel_result->fetch_assoc()) {
    $mapel_array[] = $row;
}

// Build WHERE clause
$where_conditions = [];
if ($filter_kelas > 0) {
    $where_conditions[] = "s.id_kelas = " . intval($filter_kelas);
}
if ($filter_mapel > 0) {
    $where_conditions[] = "ln.id_pelajaran = " . intval($filter_mapel);
}
if ($filter_siswa > 0) {
    $where_conditions[] = "ln.id_siswa = " . intval($filter_siswa);
}
$where_conditions[] = "ln.semester = " . intval($filter_semester);
$where_conditions[] = "ln.tahun_pelajaran = '" . $conn->real_escape_string($filter_tahun) . "'";

$where_clause = " WHERE " . implode(" AND ", $where_conditions);

// Count total
$count_sql = "SELECT COUNT(*) as total FROM tb_leger_nilai ln 
              INNER JOIN tb_siswa s ON ln.id_siswa = s.id_siswa" . $where_clause;
$count_result = $conn->query($count_sql);
$total_data = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_data / $limit);

// Get data
$sql = "SELECT ln.*, s.nis, s.nama_siswa, k.nama_kelas, m.nama_mapel 
        FROM tb_leger_nilai ln
        INNER JOIN tb_siswa s ON ln.id_siswa = s.id_siswa
        LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        INNER JOIN mapel m ON ln.id_pelajaran = m.id_mapel
        $where_clause
        ORDER BY k.nama_kelas, s.nama_siswa, m.nama_mapel
        LIMIT $limit OFFSET $offset";
$result = $conn->query($sql);

$siswa_list = [];
while ($row = $result->fetch_assoc()) {
    $siswa_list[] = $row;
}

// Get selected student info for display
$selected_siswa_name = '';
if ($filter_siswa > 0) {
    $siswa_info = $conn->query("SELECT nama_siswa FROM tb_siswa WHERE id_siswa = " . intval($filter_siswa));
    if ($row = $siswa_info->fetch_assoc()) {
        $selected_siswa_name = $row['nama_siswa'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Leger Nilai</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .autocomplete-suggestions {
            position: absolute;
            border: 1px solid #ccc;
            background: white;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            width: 100%;
            display: none;
        }
        .autocomplete-suggestion {
            padding: 10px;
            cursor: pointer;
            border-bottom: 1px solid #eee;
        }
        .autocomplete-suggestion:hover {
            background-color: #f8f9fa;
        }
        .selected-siswa {
            background-color: #d1e7dd;
            padding: 5px 10px;
            border-radius: 5px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2><i class="fas fa-list"></i> Data Leger Nilai</h2>
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Kembali ke Leger
            </a>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Filters -->
        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label">Tahun Pelajaran</label>
                        <select name="filter_tahun" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($tahun_pelajaran_options as $tahun): ?>
                            <option value="<?= $tahun ?>" <?= $filter_tahun == $tahun ? 'selected' : '' ?>>
                                <?= $tahun ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Kelas</label>
                        <select name="filter_kelas" class="form-select" onchange="this.form.submit()">
                            <option value="0">-- Semua Kelas --</option>
                            <?php 
                            $kelas_result_filter = $conn->query("SELECT * FROM tb_kelas ORDER BY nama_kelas");
                            while ($k = $kelas_result_filter->fetch_assoc()): 
                            ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas == $k['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['nama_kelas']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Mata Pelajaran</label>
                        <select name="filter_mapel" class="form-select" onchange="this.form.submit()">
                            <option value="0">-- Semua Mapel --</option>
                            <?php foreach ($mapel_array as $mapel): ?>
                            <option value="<?= $mapel['id_mapel'] ?>" <?= $filter_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($mapel['nama_mapel']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Semester</label>
                        <select name="filter_semester" class="form-select" onchange="this.form.submit()">
                            <?php for ($i = 1; $i <= 6; $i++): ?>
                            <option value="<?= $i ?>" <?= $filter_semester == $i ? 'selected' : '' ?>>
                                Semester <?= $i ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">&nbsp;</label>
                        <a href="data_leger_nilai.php" class="btn btn-outline-secondary d-block">
                            <i class="fas fa-undo"></i> Reset Filter
                        </a>
                    </div>
                </form>

                <!-- Search Form -->
                <form method="GET" class="row g-3 mt-2" id="searchForm">
                    <input type="hidden" name="filter_tahun" value="<?= $filter_tahun ?>">
                    <input type="hidden" name="filter_kelas" value="<?= $filter_kelas ?>">
                    <input type="hidden" name="filter_mapel" value="<?= $filter_mapel ?>">
                    <input type="hidden" name="filter_semester" value="<?= $filter_semester ?>">
                    <input type="hidden" name="filter_siswa" id="filter_siswa" value="<?= $filter_siswa ?>">
                    
                    <div class="col-md-4">
                        <label class="form-label">Cari Siswa (Nama/NIS)</label>
                        <div class="position-relative">
                            <input type="text" class="form-control" id="search_siswa" 
                                   placeholder="Ketik nama atau NIS siswa..." 
                                   value="<?= htmlspecialchars($selected_siswa_name) ?>"
                                   autocomplete="off">
                            <div id="suggestions" class="autocomplete-suggestions"></div>
                        </div>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Cari
                        </button>
                    </div>
                </form>

                <!-- Selected Student Badge -->
                <?php if ($filter_siswa > 0 && $selected_siswa_name): ?>
                <div class="mt-2">
                    <span class="selected-siswa">
                        <i class="fas fa-user"></i> <?= htmlspecialchars($selected_siswa_name) ?>
                        <a href="?filter_tahun=<?= $filter_tahun ?>&filter_kelas=<?= $filter_kelas ?>&filter_mapel=<?= $filter_mapel ?>&filter_semester=<?= $filter_semester ?>" class="text-danger ms-2">
                            <i class="fas fa-times"></i>
                        </a>
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Info -->
        <div class="alert alert-info mb-3">
            <strong>Total Data:</strong> <?= $total_data ?> |
            <strong>Semester:</strong> <?= $filter_semester ?> |
            <strong>Tahun:</strong> <?= $filter_tahun ?>
        </div>

        <!-- Data Table -->
        <div class="card">
            <div class="card-body">
                <form method="POST" id="bulkForm">
                    <input type="hidden" name="bulk_delete" value="1">
                    
                    <!-- Bulk Actions -->
                    <div class="mb-3">
                        <button type="button" class="btn btn-danger" onclick="bulkDelete()" id="btnBulkDelete" disabled>
                            <i class="fas fa-trash"></i> Hapus Terpilih (<span id="selectedCount">0</span>)
                        </button>
                    </div>

                    <table class="table table-bordered table-striped table-sm">
                        <thead class="table-dark">
                            <tr>
                                <th style="width: 50px;">
                                    <input type="checkbox" id="selectAll" onchange="toggleSelectAll()">
                                </th>
                                <th style="width: 50px;">No</th>
                                <th>NIS</th>
                                <th>Nama Siswa</th>
                                <th>Kelas</th>
                                <th>Mata Pelajaran</th>
                                <th style="width: 100px;">Nilai</th>
                                <th style="width: 150px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = $offset + 1;
                            foreach ($siswa_list as $data): 
                            ?>
                            <tr>
                                <td class="text-center">
                                    <input type="checkbox" name="selected_ids[]" value="<?= $data['id_leger'] ?>" class="row-checkbox" onchange="updateSelectedCount()">
                                </td>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= htmlspecialchars($data['nis']) ?></td>
                                <td><?= htmlspecialchars($data['nama_siswa']) ?></td>
                                <td><?= htmlspecialchars($data['nama_kelas'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($data['nama_mapel']) ?></td>
                                <td class="text-center">
                                    <span id="nilai_display_<?= $data['id_leger'] ?>"><?= $data['nilai'] ?? '-' ?></span>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-primary" onclick="editNilai(<?= $data['id_leger'] ?>, '<?= $data['nilai'] ?? '' ?>')">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <a href="?delete=1&id=<?= $data['id_leger'] ?>&filter_kelas=<?= $filter_kelas ?>&filter_mapel=<?= $filter_mapel ?>&filter_semester=<?= $filter_semester ?>&filter_tahun=<?= $filter_tahun ?>&filter_siswa=<?= $filter_siswa ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin hapus nilai ini?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            
                            <?php if (count($siswa_list) == 0): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    <em>Tidak ada data nilai</em>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </form>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation" class="mt-3">
            <ul class="pagination justify-content-center">
                <?php if ($page > 1): ?>
                <li class="page-item">
                    <a class="page-link" href="?page=<?= $page-1 ?>&filter_kelas=<?= $filter_kelas ?>&filter_mapel=<?= $filter_mapel ?>&filter_semester=<?= $filter_semester ?>&filter_tahun=<?= $filter_tahun ?>&filter_siswa=<?= $filter_siswa ?>">Previous</a>
                </li>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?>&filter_kelas=<?= $filter_kelas ?>&filter_mapel=<?= $filter_mapel ?>&filter_semester=<?= $filter_semester ?>&filter_tahun=<?= $filter_tahun ?>&filter_siswa=<?= $filter_siswa ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
                
                <?php if ($page < $total_pages): ?>
                <li class="page-item">
                    <a class="page-link" href="?page=<?= $page+1 ?>&filter_kelas=<?= $filter_kelas ?>&filter_mapel=<?= $filter_mapel ?>&filter_semester=<?= $filter_semester ?>&filter_tahun=<?= $filter_tahun ?>&filter_siswa=<?= $filter_siswa ?>">Next</a>
                </li>
                <?php endif; ?>
            </ul>
        </nav>
        <?php endif; ?>
    </div>

    <!-- Edit Modal -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Nilai</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="update_nilai" value="1">
                        <input type="hidden" name="id_leger" id="edit_id_leger">
                        <div class="mb-3">
                            <label class="form-label">Nilai (0-100)</label>
                            <input type="number" class="form-control" name="nilai" id="edit_nilai" min="0" max="100" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editNilai(id, nilai) {
            document.getElementById('edit_id_leger').value = id;
            document.getElementById('edit_nilai').value = nilai || '';
            var modal = new bootstrap.Modal(document.getElementById('editModal'));
            modal.show();
        }

        // Bulk delete function
        function bulkDelete() {
            var checkboxes = document.querySelectorAll('.row-checkbox:checked');
            if (checkboxes.length === 0) {
                alert('Pilih至少 satu data untuk dihapus!');
                return;
            }
            
            if (confirm('Yakin hapus ' + checkboxes.length + ' data yang dipilih?')) {
                document.getElementById('bulkForm').submit();
            }
        }

        // Toggle select all
        function toggleSelectAll() {
            var selectAll = document.getElementById('selectAll');
            var checkboxes = document.querySelectorAll('.row-checkbox');
            checkboxes.forEach(function(checkbox) {
                checkbox.checked = selectAll.checked;
            });
            updateSelectedCount();
        }

        // Update selected count
        function updateSelectedCount() {
            var checkboxes = document.querySelectorAll('.row-checkbox:checked');
            document.getElementById('selectedCount').textContent = checkboxes.length;
            document.getElementById('btnBulkDelete').disabled = checkboxes.length === 0;
        }

        // Autocomplete functionality
        const searchInput = document.getElementById('search_siswa');
        const suggestionsBox = document.getElementById('suggestions');
        const filterSiswaInput = document.getElementById('filter_siswa');
        let debounceTimer;

        searchInput.addEventListener('input', function() {
            const query = this.value;
            clearTimeout(debounceTimer);
            
            if (query.length < 2) {
                suggestionsBox.style.display = 'none';
                return;
            }
            
            debounceTimer = setTimeout(function() {
                fetch('api_siswa_search.php?q=' + encodeURIComponent(query))
                    .then(function(response) { return response.json(); })
                    .then(function(data) {
                        if (data.length > 0) {
                            suggestionsBox.innerHTML = data.map(function(siswa) {
                                return '<div class="autocomplete-suggestion" data-id="' + siswa.id + '" data-nama="' + siswa.nama + '">' +
                                    '<strong>' + siswa.nama + '</strong> (' + siswa.nis + ') - ' + siswa.kelas +
                                '</div>';
                            }).join('');
                            suggestionsBox.style.display = 'block';
                        } else {
                            suggestionsBox.style.display = 'none';
                        }
                    })
                    .catch(function(error) {
                        console.error('Error:', error);
                        suggestionsBox.style.display = 'none';
                    });
            }, 300);
        });

        suggestionsBox.addEventListener('click', function(e) {
            if (e.target.classList.contains('autocomplete-suggestion')) {
                var id = e.target.dataset.id;
                var nama = e.target.dataset.nama;
                
                filterSiswaInput.value = id;
                searchInput.value = nama;
                suggestionsBox.style.display = 'none';
                
                document.getElementById('searchForm').submit();
            }
        });

        document.addEventListener('click', function(e) {
            if (!searchInput.contains(e.target) && !suggestionsBox.contains(e.target)) {
                suggestionsBox.style.display = 'none';
            }
        });
    </script>
</body>
</html>
