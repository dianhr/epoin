<?php
session_start();
include '../../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] != 'admin') {
    header('Location: ../../login.php');
    exit;
}

$message = '';
$message_type = '';

// Proses Tambah, Edit, Hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        if ($action === 'add') {
            $nama_ekstra = $_POST['nama_ekstra'] ?? '';
            $pembina = $_POST['pembina'] ?? '';
            $jadwal = $_POST['jadwal'] ?? '';
            $deskripsi = $_POST['deskripsi'] ?? '';

            if (!empty($nama_ekstra)) {
                $stmt = $conn->prepare("INSERT INTO tb_ekstrakurikuler (nama_ekstra, pembina, jadwal, deskripsi) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("ssss", $nama_ekstra, $pembina, $jadwal, $deskripsi);
                if ($stmt->execute()) {
                    $message = "Ekstrakurikuler berhasil ditambahkan!";
                    $message_type = 'success';
                } else {
                    if (strpos($stmt->error, 'Duplicate entry') !== false) {
                        $message = "Gagal menambahkan: Ekstrakurikuler '" . htmlspecialchars($nama_ekstra) . "' sudah ada.";
                    } else {
                        $message = "Gagal menambahkan: " . $stmt->error;
                    }
                    $message_type = 'danger';
                }
                $stmt->close();
            }
        } elseif ($action === 'edit') {
            $id = (int)($_POST['edit_id'] ?? 0);
            $nama_ekstra = $_POST['edit_nama_ekstra'] ?? '';
            $pembina = $_POST['edit_pembina'] ?? '';
            $jadwal = $_POST['edit_jadwal'] ?? '';
            $deskripsi = $_POST['edit_deskripsi'] ?? '';
            $sync_siswa = isset($_POST['sync_deskripsi_siswa']) && $_POST['sync_deskripsi_siswa'] === '1';

            if ($id > 0 && !empty($nama_ekstra)) {
                $stmt = $conn->prepare("UPDATE tb_ekstrakurikuler SET nama_ekstra = ?, pembina = ?, jadwal = ?, deskripsi = ? WHERE id = ?");
                $stmt->bind_param("ssssi", $nama_ekstra, $pembina, $jadwal, $deskripsi, $id);
                if ($stmt->execute()) {
                    $sync_msg = '';
                    if ($sync_siswa) {
                        $stmtSync = $conn->prepare("UPDATE siswa_ekstrakurikuler SET deskripsi = ? WHERE id_ekstrakurikuler = ?");
                        if ($stmtSync) {
                            $stmtSync->bind_param("si", $deskripsi, $id);
                            if ($stmtSync->execute()) {
                                $affected = $stmtSync->affected_rows;
                                $sync_msg = " Deskripsi juga disinkronkan ke {$affected} data rapor siswa.";
                            }
                            $stmtSync->close();
                        }
                    }
                    $message = "Data berhasil diperbarui!" . $sync_msg;
                    $message_type = 'success';
                } else {
                    if (strpos($stmt->error, 'Duplicate entry') !== false) {
                        $message = "Gagal memperbarui: Nama ekstrakurikuler '" . htmlspecialchars($nama_ekstra) . "' sudah digunakan.";
                    } else {
                        $message = "Gagal memperbarui: " . $stmt->error;
                    }
                    $message_type = 'danger';
                }
                $stmt->close();
            }
        } elseif ($action === 'delete') {
            $id = $_POST['delete_id'] ?? 0;
            if ($id > 0) {
                $stmt = $conn->prepare("DELETE FROM tb_ekstrakurikuler WHERE id = ?");
                $stmt->bind_param("i", $id);
                if ($stmt->execute()) {
                    $message = "Ekstrakurikuler berhasil dihapus!";
                    $message_type = 'success';
                } else {
                    $message = "Gagal menghapus: " . $stmt->error;
                    $message_type = 'danger';
                }
                $stmt->close();
            }
        }
    }
}

// Ambil semua data ekstrakurikuler
$ekstra_list = [];
$result = $conn->query("SELECT * FROM tb_ekstrakurikuler ORDER BY nama_ekstra ASC");
if ($result) {
    $ekstra_list = $result->fetch_all(MYSQLI_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Ekstrakurikuler</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .autocomplete-container {
            position: relative;
        }
        .autocomplete-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            z-index: 999;
            border: 1px solid rgba(0,0,0,.15);
            border-top: none;
            max-height: 200px;
            overflow-y: auto;
        }
        .autocomplete-item {
            padding: .5rem .75rem;
            background-color: #fff;
            cursor: pointer;
        }
        .autocomplete-item:hover {
            background-color: #e9ecef;
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container">
        <a class="navbar-brand" href="../admin.php">Dashboard Admin</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a class="nav-link" href="../admin.php"><i class="bi bi-arrow-left"></i> Kembali</a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container mt-4">
    <h2 class="mb-4">Manajemen Ekstrakurikuler</h2>

    <?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($message) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <?php endif; ?>

    <!-- Form Tambah Ekstrakurikuler -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="card-title mb-0"><i class="bi bi-plus-circle-fill"></i> Tambah Ekstrakurikuler Baru</h5>
        </div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="nama_ekstra" class="form-label">Nama Ekstrakurikuler</label>
                        <input type="text" class="form-control" id="nama_ekstra" name="nama_ekstra" required>
                    </div>
                    <div class="col-md-6 autocomplete-container">
                        <label for="pembina" class="form-label">Nama Pembina</label>
                        <input type="text" class="form-control" id="pembina" name="pembina" autocomplete="off">
                    </div>
                    <div class="col-md-12">
                        <label for="jadwal" class="form-label">Jadwal (Hari & Jam)</label>
                        <input type="text" class="form-control" id="jadwal" name="jadwal" placeholder="Contoh: Sabtu, 10:00 - 12:00">
                    </div>
                    <div class="col-md-12">
                        <label for="deskripsi" class="form-label">Deskripsi Singkat</label>
                        <textarea class="form-control" id="deskripsi" name="deskripsi" rows="2"></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary">Simpan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Daftar Ekstrakurikuler -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0"><i class="bi bi-list-ul"></i> Daftar Ekstrakurikuler</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered">
                    <thead class="table-primary">
                        <tr>
                            <th>No</th>
                            <th>Nama Ekstrakurikuler</th>
                            <th>Pembina</th>
                            <th>Jadwal</th>
                            <th>Deskripsi</th>
                            <th class="text-center text-nowrap" style="min-width: 155px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($ekstra_list)): ?>
                            <?php $no = 1; foreach ($ekstra_list as $ekstra): ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= htmlspecialchars($ekstra['nama_ekstra']) ?></td>
                                <td><?= htmlspecialchars($ekstra['pembina']) ?></td>
                                <td><?= htmlspecialchars($ekstra['jadwal']) ?></td>
                                <td><?= htmlspecialchars($ekstra['deskripsi']) ?></td>
                                <td class="text-center text-nowrap">
                                    <div class="d-inline-flex align-items-center gap-1 flex-nowrap">
                                        <button type="button" class="btn btn-warning btn-sm text-nowrap d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#editModal" 
                                            data-id="<?= $ekstra['id'] ?>"
                                            data-nama="<?= htmlspecialchars($ekstra['nama_ekstra'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-pembina="<?= htmlspecialchars($ekstra['pembina'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-jadwal="<?= htmlspecialchars($ekstra['jadwal'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-deskripsi="<?= htmlspecialchars($ekstra['deskripsi'], ENT_QUOTES, 'UTF-8') ?>">
                                            <i class="bi bi-pencil-fill"></i><span>Edit</span>
                                        </button>
                                        <button type="button" class="btn btn-danger btn-sm text-nowrap d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#deleteModal" data-id="<?= $ekstra['id'] ?>">
                                            <i class="bi bi-trash-fill"></i><span>Hapus</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center">Belum ada data ekstrakurikuler.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal Edit -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editModalLabel">Edit Ekstrakurikuler</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="edit_id" id="edit_id">
                    <div class="mb-3">
                        <label for="edit_nama_ekstra" class="form-label">Nama Ekstrakurikuler</label>
                        <input type="text" class="form-control" id="edit_nama_ekstra" name="edit_nama_ekstra" required>
                    </div>
                    <div class="mb-3 autocomplete-container">
                        <label for="edit_pembina" class="form-label">Nama Pembina</label>
                        <input type="text" class="form-control" id="edit_pembina" name="edit_pembina" autocomplete="off">
                    </div>
                    <div class="mb-3">
                        <label for="edit_jadwal" class="form-label">Jadwal</label>
                        <input type="text" class="form-control" id="edit_jadwal" name="edit_jadwal">
                    </div>
                    <div class="mb-3">
                        <label for="edit_deskripsi" class="form-label">Deskripsi</label>
                        <textarea class="form-control" id="edit_deskripsi" name="edit_deskripsi" rows="3"></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="1" id="sync_deskripsi_siswa" name="sync_deskripsi_siswa" checked>
                        <label class="form-check-label small" for="sync_deskripsi_siswa">
                            Sinkronkan deskripsi baru ini ke seluruh data rapor siswa yang mengikuti ekstrakurikuler ini
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Hapus -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteModalLabel">Konfirmasi Hapus</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                Apakah Anda yakin ingin menghapus ekstrakurikuler ini?
            </div>
            <div class="modal-footer">
                <form method="POST">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="delete_id" id="delete_id">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {

    function createAutocomplete(inputId) {
        const input = document.getElementById(inputId);
        if (!input) {
            console.error('Autocomplete input not found:', inputId);
            return;
        }
        const container = input.parentElement;
        let resultsContainer = container.querySelector('.autocomplete-results');
        if (!resultsContainer) {
            resultsContainer = document.createElement('div');
            resultsContainer.className = 'autocomplete-results list-group';
            container.appendChild(resultsContainer);
        }

        input.addEventListener('input', function() {
            const query = input.value;

            if (query.length < 1) {
                resultsContainer.innerHTML = '';
                resultsContainer.style.display = 'none';
                return;
            }

            console.log(`Fetching for query: ${query}`);
            fetch(`search_guru.php?term=${encodeURIComponent(query)}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Data received:', data);
                    if (data.error) {
                        console.error('API Error:', data.error);
                        return;
                    }

                    resultsContainer.innerHTML = '';
                    if (data.length > 0) {
                        resultsContainer.style.display = 'block';
                        data.forEach(item => {
                            const div = document.createElement('div');
                            div.className = 'autocomplete-item list-group-item list-group-item-action';
                            div.textContent = item.label;
                            div.addEventListener('click', function() {
                                input.value = item.value;
                                resultsContainer.innerHTML = '';
                                resultsContainer.style.display = 'none';
                            });
                            resultsContainer.appendChild(div);
                        });
                    } else {
                        resultsContainer.style.display = 'none';
                    }
                })
                .catch(error => {
                    console.error('Fetch Error:', error);
                    resultsContainer.innerHTML = '<div class="list-group-item text-danger">Gagal memuat data.</div>';
                    resultsContainer.style.display = 'block';
                });
        });

        document.addEventListener('click', function(e) {
            if (!container.contains(e.target)) {
                resultsContainer.innerHTML = '';
                resultsContainer.style.display = 'none';
            }
        });
    }

    createAutocomplete('pembina');
    createAutocomplete('edit_pembina');

    // Script untuk modal edit
    var editModal = document.getElementById('editModal');
    editModal.addEventListener('show.bs.modal', function (event) {
        var button = event.relatedTarget;
        var id = button.getAttribute('data-id');
        var nama = button.getAttribute('data-nama');
        var pembina = button.getAttribute('data-pembina');
        var jadwal = button.getAttribute('data-jadwal');
        var deskripsi = button.getAttribute('data-deskripsi');

        var modalBody = editModal.querySelector('.modal-body');
        modalBody.querySelector('#edit_id').value = id;
        modalBody.querySelector('#edit_nama_ekstra').value = nama;
        modalBody.querySelector('#edit_pembina').value = pembina;
        modalBody.querySelector('#edit_jadwal').value = jadwal;
        modalBody.querySelector('#edit_deskripsi').value = deskripsi;
    });

    // Script untuk modal hapus
    var deleteModal = document.getElementById('deleteModal');
    deleteModal.addEventListener('show.bs.modal', function (event) {
        var button = event.relatedTarget;
        var id = button.getAttribute('data-id');
        deleteModal.querySelector('#delete_id').value = id;
    });
});
</script>
</body>
</html>