<?php
session_start();
include '../config/koneksi.php';

// Security: Check if user is admin or hubin
require_once __DIR__ . '/_auth.php';
hubin_require_auth();

$success = $error = "";

// Handle POST requests for add, edit, delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        if ($action === 'add') {
            $nama_perusahaan = trim($_POST['nama_perusahaan']);
            $alamat = trim($_POST['alamat']);
            $pembimbing_industri = trim($_POST['pembimbing_industri']);
            
            $stmt = $conn->prepare("INSERT INTO perusahaan (nama_perusahaan, alamat, pembimbing_industri) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $nama_perusahaan, $alamat, $pembimbing_industri);
            if ($stmt->execute()) {
                $success = "Perusahaan berhasil ditambahkan.";
            } else {
                $error = "Gagal menambahkan perusahaan: " . $stmt->error;
            }
            $stmt->close();
        } elseif ($action === 'edit') {
            $id_perusahaan = intval($_POST['id_perusahaan']);
            $nama_perusahaan = trim($_POST['nama_perusahaan']);
            $alamat = trim($_POST['alamat']);
            $pembimbing_industri = trim($_POST['pembimbing_industri']);

            $stmt = $conn->prepare("UPDATE perusahaan SET nama_perusahaan=?, alamat=?, pembimbing_industri=? WHERE id_perusahaan=?");
            $stmt->bind_param("sssi", $nama_perusahaan, $alamat, $pembimbing_industri, $id_perusahaan);
            if ($stmt->execute()) {
                $success = "Perusahaan berhasil diperbarui.";
            } else {
                $error = "Gagal memperbarui perusahaan: " . $stmt->error;
            }
            $stmt->close();
        } elseif ($action === 'delete') {
            $id_perusahaan = intval($_POST['id_perusahaan']);
            
            $stmt = $conn->prepare("DELETE FROM perusahaan WHERE id_perusahaan=?");
            $stmt->bind_param("i", $id_perusahaan);
            if ($stmt->execute()) {
                $success = "Perusahaan berhasil dihapus.";
            } else {
                $error = "Gagal menghapus perusahaan: " . $stmt->error;
            }
            $stmt->close();
        } elseif ($action === 'bulk_delete') {
            if (isset($_POST['selected_ids']) && is_array($_POST['selected_ids']) && count($_POST['selected_ids']) > 0) {
                $ids = array_map('intval', $_POST['selected_ids']);
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $types = str_repeat('i', count($ids));
                
                $stmt = $conn->prepare("DELETE FROM perusahaan WHERE id_perusahaan IN ($placeholders)");
                $stmt->bind_param($types, ...$ids);
                if ($stmt->execute()) {
                    $success = count($ids) . " perusahaan berhasil dihapus.";
                } else {
                    $error = "Gagal menghapus perusahaan: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $error = "Tidak ada perusahaan yang dipilih.";
            }
        } elseif ($action === 'import_excel') {
            if (isset($_FILES['file_excel']) && $_FILES['file_excel']['error'] === UPLOAD_ERR_OK) {
                require_once '../vendor/autoload.php';
                
                $file_tmp = $_FILES['file_excel']['tmp_name'];
                $file_ext = strtolower(pathinfo($_FILES['file_excel']['name'], PATHINFO_EXTENSION));
                
                if (!in_array($file_ext, ['xlsx', 'xls'])) {
                    $error = "Format file harus .xlsx atau .xls";
                } else {
                    try {
                        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file_tmp);
                        $worksheet = $spreadsheet->getActiveSheet();
                        $rows = $worksheet->toArray();
                        
                        $imported = 0;
                        $skipped = 0;
                        
                        // Remove header row
                        array_shift($rows);
                        
                        $stmt = $conn->prepare("INSERT INTO perusahaan (nama_perusahaan, alamat, pembimbing_industri) VALUES (?, ?, ?)");
                        
                        foreach ($rows as $index => $row) {
                            $nama = trim($row[0] ?? '');
                            $alamat = trim($row[1] ?? '');
                            $pembimbing = trim($row[2] ?? '');
                            
                            if (empty($nama)) {
                                $skipped++;
                                continue;
                            }
                            
                            $stmt->bind_param("sss", $nama, $alamat, $pembimbing);
                            if ($stmt->execute()) {
                                $imported++;
                            } else {
                                $skipped++;
                            }
                        }
                        $stmt->close();
                        
                        if ($imported > 0) {
                            $success = "Berhasil mengimpor $imported perusahaan.";
                            if ($skipped > 0) {
                                $success .= " $skipped baris dilewati (kosong atau gagal).";
                            }
                        } else {
                            $error = "Tidak ada data yang diimpor. Pastikan format file sesuai template.";
                        }
                        
                    } catch (Exception $e) {
                        $error = "Gagal membaca file Excel: " . $e->getMessage();
                    }
                }
            } else {
                $error = "Silakan pilih file Excel terlebih dahulu.";
            }
        }
    }
}

// Fetch all perusahaan with search filter
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$sql = "SELECT * FROM perusahaan";
if (!empty($search_query)) {
    $search_term = $conn->real_escape_string($search_query);
    $sql .= " WHERE nama_perusahaan LIKE '%$search_term%'";
}
$sql .= " ORDER BY nama_perusahaan";
$result = $conn->query($sql);
require_once __DIR__ . '/_layout.php';
$perusahaanExtraHead = '<style>
    .modal-content { border-radius: 14px; }
    .modal-header { background: linear-gradient(125deg, #042f24, #065f46); color: #fff; border-bottom: none; border-radius: 14px 14px 0 0; }
    .modal-footer { border-top: none; }
    #btnBulkDelete { display: none; transition: all 0.3s ease; }
    #btnBulkDelete.show { display: inline-block; }
    .select-all-wrapper { display: flex; align-items: center; gap: 8px; }
    .select-all-wrapper input[type="checkbox"], .select-item { width: 17px; height: 17px; cursor: pointer; accent-color: #065f46; }
    .action-bar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .table td.checkbox-cell, .table th.checkbox-cell { text-align: center; vertical-align: middle; width: 40px; }
    tr.selected-row { background-color: #ecfdf5 !important; }
    #selectedCount { font-size: 0.9rem; font-weight: 600; color: #065f46; }
    .btn-file-import { position: relative; overflow: hidden; }
    .btn-file-import input[type="file"] { position: absolute; left: 0; top: 0; opacity: 0; width: 100%; height: 100%; cursor: pointer; }
    #namaFileImport { font-size: 0.85rem; color: #6c757d; }
    .search-container { position: relative; }
    .autocomplete-dropdown { position: absolute; top: 100%; left: 0; right: 0; background: white; border: 1px solid #dee2e6; border-top: none; border-radius: 0 0 8px 8px; max-height: 250px; overflow-y: auto; display: none; z-index: 1000; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
    .autocomplete-item { padding: 10px 15px; cursor: pointer; border-bottom: 1px solid #f8f9fa; }
    .autocomplete-item:hover, .autocomplete-item.active { background-color: #ecfdf5; color: #065f46; }
    .autocomplete-item strong { color: #065f46; }
    .search-input.has-results { border-radius: 8px 8px 0 0; }
    .search-wrapper { display: flex; align-items: center; gap: 10px; flex: 1; min-width: 250px; }
    .search-wrapper .form-label { margin-bottom: 0; white-space: nowrap; }
</style>';
hubin_render_layout_start('Perusahaan / DUDI Mitra', 'perusahaan.php', $perusahaanExtraHead);
?>
<div class="hubin-card p-3 p-md-4">
    <h2>Manajemen Perusahaan</h2>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= $success ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php elseif ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= $error ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="action-bar mb-3">
        <button class="btn btn-primary" id="btnAdd">
            <i class="fas fa-plus me-1"></i> Tambah Perusahaan
        </button>
        <button class="btn btn-success" id="btnImport">
            <i class="fas fa-file-excel me-1"></i> Import Excel
        </button>
        <button class="btn btn-danger" id="btnBulkDelete">
            <i class="fas fa-trash-alt me-1"></i> Hapus Terpilih
        </button>
        <span id="selectedCount"></span>
    </div>

    <!-- Form Pencarian Autocomplete -->
    <div class="row mb-3">
        <div class="col-md-6">
            <form method="GET" class="d-flex align-items-center gap-2">
                <div class="search-container flex-grow-1">
                    <input type="text" class="form-control search-input" id="searchPerusahaan" name="search" 
                           placeholder="Cari nama perusahaan..." 
                           value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>">
                    <div class="autocomplete-dropdown" id="autocomplete-dropdown"></div>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i>
                </button>
                <?php if (isset($_GET['search']) && !empty($_GET['search'])): ?>
                    <a href="perusahaan.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Reset
                    </a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="table-responsive">
        <form id="bulkDeleteForm" method="POST" action="">
            <input type="hidden" name="action" value="bulk_delete">
            <table class="table table-hover table-bordered">
                <thead class="table-light">
                    <tr>
                        <th class="checkbox-cell">
                            <div class="select-all-wrapper">
                                <input type="checkbox" id="selectAll">
                            </div>
                        </th>
                        <th>Nama Perusahaan</th>
                        <th>Alamat</th>
                        <th>Pembimbing Industri</th>
                        <th style="width: 1%; white-space: nowrap;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr data-id="<?= $row['id_perusahaan'] ?>">
                                <td class="checkbox-cell">
                                    <input type="checkbox" class="select-item" name="selected_ids[]" value="<?= $row['id_perusahaan'] ?>">
                                </td>
                                <td><?= htmlspecialchars($row['nama_perusahaan']) ?></td>
                                <td><?= htmlspecialchars($row['alamat']) ?></td>
                                <td><?= htmlspecialchars($row['pembimbing_industri']) ?></td>
                                <td class="text-center">
                                    <div class="btn-group" role="group">
                                        <button type="button" class="btn btn-sm btn-outline-primary btn-edit" 
                                            data-id="<?= $row['id_perusahaan'] ?>"
                                            data-nama="<?= htmlspecialchars($row['nama_perusahaan']) ?>"
                                            data-alamat="<?= htmlspecialchars($row['alamat']) ?>"
                                            data-pembimbing="<?= htmlspecialchars($row['pembimbing_industri']) ?>"
                                            title="Edit Data"
                                        ><i class="fas fa-edit"></i></button>
                                        <button type="button" class="btn btn-sm btn-outline-danger btn-delete" 
                                            data-id="<?= $row['id_perusahaan'] ?>"
                                            title="Hapus Data"
                                        ><i class="fas fa-trash"></i></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center">Tidak ada data perusahaan.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </form>
    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form id="importForm" method="POST" action="" enctype="multipart/form-data">
      <input type="hidden" name="action" value="import_excel">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="importModalLabel">Import Perusahaan dari Excel</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-info">
            <i class="fas fa-info-circle me-1"></i> Format file Excel:
            <ul class="mb-0 mt-1">
              <li><strong>Kolom A</strong>: Nama Perusahaan (wajib)</li>
              <li><strong>Kolom B</strong>: Alamat (opsional)</li>
              <li><strong>Kolom C</strong>: Pembimbing Industri (opsional)</li>
              <li>Baris pertama akan dilewati sebagai header</li>
            </ul>
          </div>
          <div class="mb-3">
            <label for="file_excel" class="form-label">Pilih File Excel</label>
            <input type="file" class="form-control" id="file_excel" name="file_excel" accept=".xlsx,.xls" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-success" id="btnImportSubmit">
            <i class="fas fa-upload me-1"></i> Import Data
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal fade" id="perusahaanModal" tabindex="-1" aria-labelledby="perusahaanModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form id="perusahaanForm" method="POST" action="">
      <input type="hidden" name="id_perusahaan" id="id_perusahaan" value="">
      <input type="hidden" name="action" id="form_action" value="add">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="perusahaanModalLabel">Tambah Perusahaan</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label for="nama_perusahaan" class="form-label">Nama Perusahaan</label>
            <input type="text" class="form-control" id="nama_perusahaan" name="nama_perusahaan" required>
          </div>
          <div class="mb-3">
            <label for="alamat" class="form-label">Alamat</label>
            <textarea class="form-control" id="alamat" name="alamat" rows="2" required></textarea>
          </div>
          <div class="mb-3">
            <label for="pembimbing_industri" class="form-label">Pembimbing Industri</label>
            <input type="text" class="form-control" id="pembimbing_industri" name="pembimbing_industri" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="submitBtn">Simpan</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Delete Modal (Single) -->
<div class="modal fade" id="deletePerusahaanModal" tabindex="-1" aria-labelledby="deletePerusahaanModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form id="deletePerusahaanForm" method="POST" action="">
      <input type="hidden" name="id_perusahaan" id="delete_id_perusahaan" value="">
      <input type="hidden" name="action" value="delete">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="deletePerusahaanModalLabel">Hapus Perusahaan</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          Apakah Anda yakin ingin menghapus perusahaan ini?
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-danger">Hapus</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  var perusahaanModal = new bootstrap.Modal(document.getElementById('perusahaanModal'));
  var deletePerusahaanModal = new bootstrap.Modal(document.getElementById('deletePerusahaanModal'));
  var importModal = new bootstrap.Modal(document.getElementById('importModal'));

  // ----- ADD / EDIT -----
  document.getElementById('btnAdd').addEventListener('click', function() {
    document.getElementById('perusahaanModalLabel').textContent = 'Tambah Perusahaan';
    document.getElementById('form_action').value = 'add';
    document.getElementById('id_perusahaan').value = '';
    document.getElementById('nama_perusahaan').value = '';
    document.getElementById('alamat').value = '';
    document.getElementById('pembimbing_industri').value = '';
    perusahaanModal.show();
  });

  document.querySelectorAll('.btn-edit').forEach(function(button) {
    button.addEventListener('click', function() {
      document.getElementById('perusahaanModalLabel').textContent = 'Edit Perusahaan';
      document.getElementById('form_action').value = 'edit';
      document.getElementById('id_perusahaan').value = this.dataset.id;
      document.getElementById('nama_perusahaan').value = this.dataset.nama;
      document.getElementById('alamat').value = this.dataset.alamat;
      document.getElementById('pembimbing_industri').value = this.dataset.pembimbing;
      perusahaanModal.show();
    });
  });

  document.querySelectorAll('.btn-delete').forEach(function(button) {
    button.addEventListener('click', function() {
      document.getElementById('delete_id_perusahaan').value = this.dataset.id;
      deletePerusahaanModal.show();
    });
  });

  // ----- IMPORT EXCEL -----
  document.getElementById('btnImport').addEventListener('click', function() {
    importModal.show();
  });

  document.getElementById('importForm').addEventListener('submit', function() {
    var btn = document.getElementById('btnImportSubmit');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mengimpor...';
  });

  // ===== BULK DELETE FUNCTIONALITY =====
  const selectAllCheckbox = document.getElementById('selectAll');
  const itemCheckboxes = document.querySelectorAll('.select-item');
  const bulkDeleteBtn = document.getElementById('btnBulkDelete');
  const selectedCountSpan = document.getElementById('selectedCount');

  // Bulk Delete Modal
  const bulkDeleteModalHtml = `
    <div class="modal fade" id="bulkDeleteModal" tabindex="-1" aria-labelledby="bulkDeleteModalLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="bulkDeleteModalLabel">Hapus Perusahaan Terpilih</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <p>Apakah Anda yakin ingin menghapus <strong id="bulkDeleteCount">0</strong> perusahaan berikut?</p>
            <ul id="bulkDeleteList" class="list-group list-group-flush" style="max-height: 200px; overflow-y: auto;"></ul>
            <div class="alert alert-warning mt-3 mb-0">
              <i class="fas fa-exclamation-triangle me-1"></i> Tindakan ini tidak dapat dibatalkan.
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="button" class="btn btn-danger" id="confirmBulkDelete">
              <i class="fas fa-trash-alt me-1"></i> Hapus Semua
            </button>
          </div>
        </div>
      </div>
    </div>
  `;
  document.body.insertAdjacentHTML('beforeend', bulkDeleteModalHtml);
  const bulkDeleteModal = new bootstrap.Modal(document.getElementById('bulkDeleteModal'));

  function updateBulkDeleteUI() {
    const checked = document.querySelectorAll('.select-item:checked');
    const count = checked.length;
    
    if (count > 0) {
      bulkDeleteBtn.classList.add('show');
      selectedCountSpan.textContent = count + ' perusahaan dipilih';
    } else {
      bulkDeleteBtn.classList.remove('show');
      selectedCountSpan.textContent = '';
    }

    // Highlight selected rows
    document.querySelectorAll('tr[data-id]').forEach(function(row) {
      const checkbox = row.querySelector('.select-item');
      if (checkbox && checkbox.checked) {
        row.classList.add('selected-row');
      } else {
        row.classList.remove('selected-row');
      }
    });
  }

  // Select All
  if (selectAllCheckbox) {
    selectAllCheckbox.addEventListener('change', function() {
      itemCheckboxes.forEach(function(cb) {
        cb.checked = selectAllCheckbox.checked;
      });
      updateBulkDeleteUI();
    });
  }

  // Individual checkboxes
  itemCheckboxes.forEach(function(cb) {
    cb.addEventListener('change', function() {
      const allChecked = document.querySelectorAll('.select-item:checked').length === itemCheckboxes.length;
      if (selectAllCheckbox) {
        selectAllCheckbox.checked = allChecked;
      }
      updateBulkDeleteUI();
    });
  });

  // Click row to toggle checkbox
  document.querySelectorAll('tr[data-id]').forEach(function(row) {
    row.addEventListener('click', function(e) {
      // Skip if click is on a button, link, or checkbox itself
      if (e.target.closest('button') || e.target.closest('a') || e.target.closest('input')) {
        return;
      }
      const checkbox = this.querySelector('.select-item');
      if (checkbox) {
        checkbox.checked = !checkbox.checked;
        // Trigger change event
        const event = new Event('change', { bubbles: true });
        checkbox.dispatchEvent(event);
      }
    });
  });

  // Bulk Delete Button Click
  bulkDeleteBtn.addEventListener('click', function() {
    const checked = document.querySelectorAll('.select-item:checked');
    if (checked.length === 0) return;
    
    const list = document.getElementById('bulkDeleteList');
    list.innerHTML = '';
    
    checked.forEach(function(cb) {
      const row = cb.closest('tr');
      const namaCell = row ? row.querySelector('td:nth-child(2)') : null;
      const nama = namaCell ? namaCell.textContent.trim() : 'ID: ' + cb.value;
      const li = document.createElement('li');
      li.className = 'list-group-item';
      li.innerHTML = '<i class="fas fa-building text-danger me-2"></i>' + escapeHtml(nama);
      list.appendChild(li);
    });
    
    document.getElementById('bulkDeleteCount').textContent = checked.length;
    bulkDeleteModal.show();
  });

  // Confirm Bulk Delete
  document.getElementById('confirmBulkDelete').addEventListener('click', function() {
    document.getElementById('bulkDeleteForm').submit();
  });

  function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  // ===== AUTOCOMPLETE SEARCH =====
  let searchTimeout;
  let currentFocus = -1;
  const searchInput = document.getElementById('searchPerusahaan');
  const autocompleteDropdown = document.getElementById('autocomplete-dropdown');

  if (searchInput) {
    searchInput.addEventListener('input', function() {
      clearTimeout(searchTimeout);
      const query = this.value.trim();
      
      if (query.length < 2) {
        autocompleteDropdown.style.display = 'none';
        this.classList.remove('has-results');
        return;
      }

      searchTimeout = setTimeout(() => {
        fetch(`../autocomplete/perusahaan_search.php?q=${encodeURIComponent(query)}`)
          .then(response => response.json())
          .then(data => {
            autocompleteDropdown.innerHTML = '';
            currentFocus = -1;
            
            if (data.length > 0) {
              data.forEach((item, index) => {
                const div = document.createElement('div');
                div.className = 'autocomplete-item';
                div.innerHTML = `<strong>${escapeHtml(item.nama_perusahaan)}</strong>`;
                div.addEventListener('click', function() {
                  searchInput.value = item.nama_perusahaan;
                  autocompleteDropdown.style.display = 'none';
                  searchInput.classList.remove('has-results');
                  // Submit form
                  searchInput.form.submit();
                });
                autocompleteDropdown.appendChild(div);
              });
              autocompleteDropdown.style.display = 'block';
              searchInput.classList.add('has-results');
            } else {
              autocompleteDropdown.style.display = 'none';
              searchInput.classList.remove('has-results');
            }
          })
          .catch(error => {
            console.error('Error fetching autocomplete data:', error);
            autocompleteDropdown.style.display = 'none';
            searchInput.classList.remove('has-results');
          });
      }, 300);
    });

    // Keyboard navigation
    searchInput.addEventListener('keydown', function(e) {
      const items = autocompleteDropdown.getElementsByClassName('autocomplete-item');
      
      if (e.keyCode === 40) { // Arrow Down
        currentFocus++;
        addActive(items);
        e.preventDefault();
      } else if (e.keyCode === 38) { // Arrow Up
        currentFocus--;
        addActive(items);
        e.preventDefault();
      } else if (e.keyCode === 13) { // Enter
        e.preventDefault();
        if (currentFocus > -1 && items[currentFocus]) {
          items[currentFocus].click();
        } else {
          this.form.submit();
        }
      } else if (e.keyCode === 27) { // Escape
        autocompleteDropdown.style.display = 'none';
        searchInput.classList.remove('has-results');
        currentFocus = -1;
      }
    });

    function addActive(items) {
      if (!items) return false;
      removeActive(items);
      if (currentFocus >= items.length) currentFocus = 0;
      if (currentFocus < 0) currentFocus = (items.length - 1);
      if (items[currentFocus]) {
        items[currentFocus].classList.add('active');
      }
    }

    function removeActive(items) {
      for (let i = 0; i < items.length; i++) {
        items[i].classList.remove('active');
      }
    }

    // Close dropdown when clicking outside
    document.addEventListener('click', function(e) {
      if (!searchInput.contains(e.target) && !autocompleteDropdown.contains(e.target)) {
        autocompleteDropdown.style.display = 'none';
        searchInput.classList.remove('has-results');
      }
    });
  }
</script>
<?php hubin_render_layout_end(); ?>
