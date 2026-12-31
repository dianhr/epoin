<?php
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/_layout.php';
hubin_require_auth();

$success = $error = "";
$from_page = trim((string)($_REQUEST['from'] ?? ''));
$return_url = ($from_page === 'rekap_kehadiran') ? 'rekap_kehadiran.php' : 'prosesPKL.php';

// Prefill data siswa jika dibuka dari tombol Mapping (misal: tambahPKL.php?id_siswa=123)
$prefill_siswa = null;
$prefill_pkl = null;
$req_id_siswa = isset($_GET['id_siswa']) ? intval($_GET['id_siswa']) : 0;
if ($req_id_siswa > 0) {
    if ($stS = $conn->prepare("
        SELECT s.id_siswa, s.nama_siswa, s.nis, k.nama_kelas
        FROM tb_siswa s
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        WHERE s.id_siswa = ?
        LIMIT 1
    ")) {
        $stS->bind_param("i", $req_id_siswa);
        if ($stS->execute()) {
            $prefill_siswa = $stS->get_result()->fetch_assoc() ?: null;
        }
        $stS->close();
    }
    if ($prefill_siswa && ($stP = $conn->prepare("
        SELECT dp.id_perusahaan, p.nama_perusahaan, dp.id_guru, g.nama_guru,
               dp.mulai, dp.akhir, dp.pembimbing_industri
        FROM data_pkl dp
        LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan
        LEFT JOIN guru g ON g.id_guru = dp.id_guru
        WHERE dp.id_siswa = ?
        ORDER BY dp.id_pkl DESC
        LIMIT 1
    "))) {
        $stP->bind_param("i", $req_id_siswa);
        if ($stP->execute()) {
            $prefill_pkl = $stP->get_result()->fetch_assoc() ?: null;
        }
        $stP->close();
    }
}

// Handle POST request to add PKL data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_siswa = intval($_POST['id_siswa'] ?? 0);
    $id_perusahaan = intval($_POST['id_perusahaan'] ?? 0);
    $id_guru = intval($_POST['id_guru'] ?? 0); // Tambahkan ambil id_guru dari POST
    $mulai = $conn->real_escape_string($_POST['mulai'] ?? '');
    $akhir = $conn->real_escape_string($_POST['akhir'] ?? '');
    $pembimbing_industri = $conn->real_escape_string($_POST['pembimbing_industri'] ?? '');

    if ($id_siswa <= 0) {
        $error = "Siswa belum dipilih. Silakan pilih siswa dari daftar.";
    } elseif ($id_perusahaan <= 0) {
        $error = "Perusahaan / DUDI belum dipilih. Silakan pilih dari daftar autocomplete.";
    } elseif ($id_guru <= 0) {
        $error = "Guru pembimbing belum dipilih. Silakan pilih dari daftar autocomplete.";
    } else {
        // Check if PKL data for this student already exists
        $check_sql = "SELECT id_pkl FROM data_pkl WHERE id_siswa = $id_siswa";
        $check_result = $conn->query($check_sql);

        if ($check_result && $check_result->num_rows > 0) {
            // Update existing data
            $sql = "UPDATE data_pkl SET id_perusahaan = ?, id_guru = ?, mulai = ?, akhir = ?, pembimbing_industri = ? WHERE id_siswa = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iisssi", $id_perusahaan, $id_guru, $mulai, $akhir, $pembimbing_industri, $id_siswa);
        } else {
            // Insert new data
            $sql = "INSERT INTO data_pkl (id_siswa, id_perusahaan, id_guru, mulai, akhir, pembimbing_industri) VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iiisss", $id_siswa, $id_perusahaan, $id_guru, $mulai, $akhir, $pembimbing_industri);
        }

        // Sinkronisasi: Update is_pembimbing menjadi 1 agar guru tampil di bimbingan_guru.php
        if ($id_guru > 0) {
            $stmt_update_pembimbing = $conn->prepare("UPDATE guru SET is_pembimbing = 1 WHERE id_guru = ?");
            $stmt_update_pembimbing->bind_param("i", $id_guru);
            $stmt_update_pembimbing->execute();
            $stmt_update_pembimbing->close();
        }

        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Data mapping PKL siswa berhasil disimpan.";
            header("Location: " . $return_url);
            exit;
        } else {
            $error = "Gagal menyimpan data PKL: " . $stmt->error;
        }
        $stmt->close();
    }
}

$tambahExtraHead = '<style>
    .search-container { position: relative; }
    .autocomplete-dropdown { position: absolute; top: 100%; left: 0; right: 0; background: white; border: 1px solid #dee2e6; border-top: none; border-radius: 0 0 8px 8px; max-height: 250px; overflow-y: auto; display: none; z-index: 1000; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
    .autocomplete-item { padding: 10px 15px; cursor: pointer; border-bottom: 1px solid #f8f9fa; }
    .autocomplete-item:hover, .autocomplete-item.active { background-color: #ecfdf5; }
    .autocomplete-item strong { color: #065f46; }
    .search-input.has-results { border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
</style>';
hubin_render_layout_start('Mapping PKL Siswa', $from_page === 'rekap_kehadiran' ? 'rekap_kehadiran.php' : 'tambahPKL.php', $tambahExtraHead);
?>
<div class="hubin-card p-3 p-md-4 mx-auto" style="max-width: 860px;">
    <h4 class="fw-bold mb-3"><i class="bi bi-briefcase-fill text-success me-2"></i><?= $prefill_siswa ? 'Mapping PKL Siswa' : 'Tambah Data PKL Siswa' ?></h4>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <?php if ($from_page !== ''): ?>
            <input type="hidden" name="from" value="<?= htmlspecialchars($from_page, ENT_QUOTES, 'UTF-8') ?>">
        <?php endif; ?>
        <div class="mb-3">
            <label for="search_siswa" class="form-label">Nama Siswa</label>
            <div class="search-container">
                <input type="text" class="form-control search-input" id="search_siswa" placeholder="Ketik nama atau NIS siswa..." value="<?= htmlspecialchars((string)($prefill_siswa['nama_siswa'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required autocomplete="off">
                <input type="hidden" id="id_siswa" name="id_siswa" value="<?= (int)($prefill_siswa['id_siswa'] ?? 0) ?: '' ?>" required>
                <div class="autocomplete-dropdown" id="autocomplete-dropdown"></div>
            </div>
            <?php if ($prefill_siswa): ?>
                <div class="form-text text-success fw-semibold mt-1">
                    <i class="bi bi-person-check-fill me-1"></i>
                    <?= htmlspecialchars((string)$prefill_siswa['nama_siswa']) ?>
                    &bull; Kelas: <?= htmlspecialchars((string)($prefill_siswa['nama_kelas'] ?: '-')) ?>
                    &bull; NIS: <?= htmlspecialchars((string)($prefill_siswa['nis'] ?: '-')) ?>
                    <?php if ($prefill_pkl): ?>
                        <span class="badge bg-info-subtle text-info-emphasis ms-1">Sudah ter-mapping (simpan untuk memperbarui)</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="mb-3">
            <label for="search_perusahaan" class="form-label">Nama Perusahaan</label>
            <div class="search-container">
                <div class="input-group">
                    <input type="text" class="form-control search-input" id="search_perusahaan" placeholder="Ketik nama perusahaan..." value="<?= htmlspecialchars((string)($prefill_pkl['nama_perusahaan'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required autocomplete="off">
                    <button type="button" class="btn btn-outline-danger" id="btnResetPerusahaan" title="Reset perusahaan untuk memilih DUDI baru">
                        <i class="bi bi-x-lg"></i> Reset
                    </button>
                </div>
                <input type="hidden" id="id_perusahaan" name="id_perusahaan" value="<?= (int)($prefill_pkl['id_perusahaan'] ?? 0) ?: '' ?>" required>
                <div class="autocomplete-dropdown" id="autocomplete-dropdown-perusahaan"></div>
            </div>
        </div>

        <div class="mb-3">
            <label for="search_guru" class="form-label">Guru Pembimbing</label>
            <div class="search-container">
                <div class="input-group">
                    <input type="text" class="form-control search-input" id="search_guru" placeholder="Ketik nama guru..." value="<?= htmlspecialchars((string)($prefill_pkl['nama_guru'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required autocomplete="off">
                    <button type="button" class="btn btn-outline-danger" id="btnResetGuru" title="Reset guru pembimbing untuk memilih pembimbing baru">
                        <i class="bi bi-x-lg"></i> Reset
                    </button>
                </div>
                <input type="hidden" id="id_guru" name="id_guru" value="<?= (int)($prefill_pkl['id_guru'] ?? 0) ?: '' ?>" required>
                <div class="autocomplete-dropdown" id="autocomplete-dropdown-guru"></div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="mulai" class="form-label">Tanggal Mulai PKL</label>
                <input type="date" class="form-control" id="mulai" name="mulai" value="<?= htmlspecialchars((string)($prefill_pkl['mulai'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div class="col-md-6 mb-3">
                <label for="akhir" class="form-label">Tanggal Akhir PKL</label>
                <input type="date" class="form-control" id="akhir" name="akhir" value="<?= htmlspecialchars((string)($prefill_pkl['akhir'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
        </div>

        <div class="mb-3">
            <label for="pembimbing_industri" class="form-label">Pembimbing Industri</label>
            <input type="text" class="form-control" id="pembimbing_industri" name="pembimbing_industri" value="<?= htmlspecialchars((string)($prefill_pkl['pembimbing_industri'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Akan terisi otomatis jika perusahaan dipilih" required>
        </div>

        <div class="d-flex justify-content-between mt-4">
            <a href="<?= htmlspecialchars($return_url, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-secondary">Kembali</a>
            <button type="submit" class="btn btn-primary">Simpan Data</button>
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // --- Script untuk autocomplete pencarian siswa ---
    let searchTimeout;
    let currentFocus = -1;
    const searchInput = document.getElementById('search_siswa');
    const hiddenSiswaId = document.getElementById('id_siswa');
    const autocompleteDropdown = document.getElementById('autocomplete-dropdown');
    const supervisorInput = document.getElementById('pembimbing_industri');

    searchInput.addEventListener('input', function() {
        clearTimeout(searchTimeout);
        const query = this.value.trim();
        hiddenSiswaId.value = ''; // Kosongkan ID jika user mengetik lagi

        if (query.length < 2) {
            autocompleteDropdown.style.display = 'none';
            this.classList.remove('has-results');
            return;
        }

        searchTimeout = setTimeout(() => {
            fetch(`../autocomplete/siswa_search.php?q=${encodeURIComponent(query)}`)
                .then(response => response.json())
                .then(data => {
                    autocompleteDropdown.innerHTML = '';
                    currentFocus = -1;

                    if (data.length > 0) {
                        data.forEach((item) => {
                            const div = document.createElement('div');
                            div.className = 'autocomplete-item';
                            div.innerHTML = `
                                <strong>${item.nama_siswa}</strong><br>
                                <small class="text-muted">${item.nama_kelas || 'Belum ada kelas'} • NIS: ${item.nis}</small>
                            `;
                            div.addEventListener('click', function() {
                                searchInput.value = item.nama_siswa;
                                hiddenSiswaId.value = item.id_siswa;
                                autocompleteDropdown.style.display = 'none';
                                searchInput.classList.remove('has-results');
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

    // Navigasi keyboard
    searchInput.addEventListener('keydown', function(e) {
        const items = autocompleteDropdown.getElementsByClassName('autocomplete-item');
        if (items.length === 0) return;

        if (e.keyCode === 40) { // Arrow down
            currentFocus++;
            addActive(items);
        } else if (e.keyCode === 38) { // Arrow up
            currentFocus--;
            addActive(items);
        } else if (e.keyCode === 13) { // Enter
            e.preventDefault();
            if (currentFocus > -1 && items[currentFocus]) {
                items[currentFocus].click();
            }
        }
    });

    function addActive(items) {
        if (!items) return false;
        removeActive(items);
        if (currentFocus >= items.length) currentFocus = 0;
        if (currentFocus < 0) currentFocus = (items.length - 1);
        items[currentFocus].classList.add('active');
    }

    function removeActive(items) {
        for (let i = 0; i < items.length; i++) {
            items[i].classList.remove('active');
        }
    }

    // --- Script untuk autocomplete pencarian PERUSAHAAN ---
    let searchTimeoutPerusahaan;
    let currentFocusPerusahaan = -1;
    const searchInputPerusahaan = document.getElementById('search_perusahaan');
    const hiddenPerusahaanId = document.getElementById('id_perusahaan');
    const autocompleteDropdownPerusahaan = document.getElementById('autocomplete-dropdown-perusahaan');

    searchInputPerusahaan.addEventListener('input', function() {
        clearTimeout(searchTimeoutPerusahaan);
        const query = this.value.trim();
        hiddenPerusahaanId.value = ''; // Kosongkan ID jika user mengetik lagi
        supervisorInput.value = ''; // Kosongkan juga pembimbing

        if (query.length < 2) {
            autocompleteDropdownPerusahaan.style.display = 'none';
            this.classList.remove('has-results');
            return;
        }

        searchTimeoutPerusahaan = setTimeout(() => {
            fetch(`../autocomplete/perusahaan_search.php?q=${encodeURIComponent(query)}`)
                .then(response => response.json())
                .then(data => {
                    autocompleteDropdownPerusahaan.innerHTML = '';
                    currentFocusPerusahaan = -1;

                    if (data.length > 0) {
                        data.forEach((item) => {
                            const div = document.createElement('div');
                            div.className = 'autocomplete-item';
                            div.innerHTML = `<strong>${item.nama_perusahaan}</strong>`;
                            div.addEventListener('click', function() {
                                searchInputPerusahaan.value = item.nama_perusahaan;
                                hiddenPerusahaanId.value = item.id_perusahaan;
                                supervisorInput.value = item.pembimbing_industri || ''; // Isi pembimbing
                                autocompleteDropdownPerusahaan.style.display = 'none';
                                searchInputPerusahaan.classList.remove('has-results');
                            });
                            autocompleteDropdownPerusahaan.appendChild(div);
                        });
                        autocompleteDropdownPerusahaan.style.display = 'block';
                        searchInputPerusahaan.classList.add('has-results');
                    } else {
                        autocompleteDropdownPerusahaan.style.display = 'none';
                        searchInputPerusahaan.classList.remove('has-results');
                    }
                })
                .catch(error => console.error('Error fetching company data:', error));
        }, 300);
    });

    // Navigasi keyboard untuk perusahaan
    searchInputPerusahaan.addEventListener('keydown', function(e) {
        const items = autocompleteDropdownPerusahaan.getElementsByClassName('autocomplete-item');
        if (items.length === 0) return;

        if (e.keyCode === 40) { // Arrow down
            currentFocusPerusahaan++;
            addActivePerusahaan(items);
        } else if (e.keyCode === 38) { // Arrow up
            currentFocusPerusahaan--;
            addActivePerusahaan(items);
        } else if (e.keyCode === 13) { // Enter
            e.preventDefault();
            if (currentFocusPerusahaan > -1 && items[currentFocusPerusahaan]) {
                items[currentFocusPerusahaan].click();
            }
        }
    });

    function addActivePerusahaan(items) {
        for (let i = 0; i < items.length; i++) { items[i].classList.remove('active'); }
        if (currentFocusPerusahaan >= items.length) currentFocusPerusahaan = 0;
        if (currentFocusPerusahaan < 0) currentFocusPerusahaan = (items.length - 1);
        items[currentFocusPerusahaan].classList.add('active');
    }

    // --- Script untuk autocomplete pencarian GURU ---
    let searchTimeoutGuru;
    let currentFocusGuru = -1;
    const searchInputGuru = document.getElementById('search_guru');
    const hiddenGuruId = document.getElementById('id_guru');
    const autocompleteDropdownGuru = document.getElementById('autocomplete-dropdown-guru');

    searchInputGuru.addEventListener('input', function() {
        clearTimeout(searchTimeoutGuru);
        const query = this.value.trim();
        hiddenGuruId.value = ''; // Kosongkan ID jika user mengetik lagi

        if (query.length < 2) {
            autocompleteDropdownGuru.style.display = 'none';
            this.classList.remove('has-results');
            return;
        }

        searchTimeoutGuru = setTimeout(() => {
            fetch(`../autocomplete/guru_search.php?q=${encodeURIComponent(query)}`)
                .then(response => response.json())
                .then(data => {
                    autocompleteDropdownGuru.innerHTML = '';
                    currentFocusGuru = -1;

                    if (data.length > 0) {
                        data.forEach((item) => {
                            const div = document.createElement('div');
                            div.className = 'autocomplete-item';
                            div.innerHTML = `<strong>${item.nama_guru}</strong>`;
                            div.addEventListener('click', function() {
                                searchInputGuru.value = item.nama_guru;
                                hiddenGuruId.value = item.id_guru;
                                autocompleteDropdownGuru.style.display = 'none';
                                searchInputGuru.classList.remove('has-results');
                            });
                            autocompleteDropdownGuru.appendChild(div);
                        });
                        autocompleteDropdownGuru.style.display = 'block';
                        searchInputGuru.classList.add('has-results');
                    } else {
                        autocompleteDropdownGuru.style.display = 'none';
                        searchInputGuru.classList.remove('has-results');
                    }
                })
                .catch(error => console.error('Error fetching guru data:', error));
        }, 300);
    });

    // Navigasi keyboard untuk guru
    searchInputGuru.addEventListener('keydown', function(e) {
        const items = autocompleteDropdownGuru.getElementsByClassName('autocomplete-item');
        if (items.length === 0) return;

        if (e.keyCode === 40) { // Arrow down
            currentFocusGuru++;
            addActiveGuru(items);
        } else if (e.keyCode === 38) { // Arrow up
            currentFocusGuru--;
            addActiveGuru(items);
        } else if (e.keyCode === 13) { // Enter
            e.preventDefault();
            if (currentFocusGuru > -1 && items[currentFocusGuru]) {
                items[currentFocusGuru].click();
            }
        }
    });

    function addActiveGuru(items) {
        for (let i = 0; i < items.length; i++) { items[i].classList.remove('active'); }
        if (currentFocusGuru >= items.length) currentFocusGuru = 0;
        if (currentFocusGuru < 0) currentFocusGuru = (items.length - 1);
        items[currentFocusGuru].classList.add('active');
    }

    // --- Tombol Reset untuk Nama Perusahaan & Guru Pembimbing ---
    const btnResetPerusahaan = document.getElementById('btnResetPerusahaan');
    if (btnResetPerusahaan) {
        btnResetPerusahaan.addEventListener('click', function() {
            searchInputPerusahaan.value = '';
            hiddenPerusahaanId.value = '';
            supervisorInput.value = '';
            autocompleteDropdownPerusahaan.innerHTML = '';
            autocompleteDropdownPerusahaan.style.display = 'none';
            searchInputPerusahaan.classList.remove('has-results');
            searchInputPerusahaan.focus();
        });
    }

    const btnResetGuru = document.getElementById('btnResetGuru');
    if (btnResetGuru) {
        btnResetGuru.addEventListener('click', function() {
            searchInputGuru.value = '';
            hiddenGuruId.value = '';
            autocompleteDropdownGuru.innerHTML = '';
            autocompleteDropdownGuru.style.display = 'none';
            searchInputGuru.classList.remove('has-results');
            searchInputGuru.focus();
        });
    }
</script>
<?php hubin_render_layout_end(); ?>