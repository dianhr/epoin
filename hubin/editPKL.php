<?php
session_start();
include '../config/koneksi.php';

// Security: Check if user is admin or hubin
require_once __DIR__ . '/_auth.php';
hubin_require_auth();

$success = $error = "";
$id_pkl = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id_pkl <= 0) {
    header("Location: prosesPKL.php");
    exit;
}

// Handle POST request to update PKL data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_siswa = intval($_POST['id_siswa']);
    $id_perusahaan = intval($_POST['id_perusahaan']);
    $id_guru = intval($_POST['id_guru']);
    $mulai = $conn->real_escape_string($_POST['mulai']);
    $akhir = $conn->real_escape_string($_POST['akhir']);
    $pembimbing_industri = $conn->real_escape_string($_POST['pembimbing_industri']);

    $sql = "UPDATE data_pkl SET id_siswa = ?, id_perusahaan = ?, id_guru = ?, mulai = ?, akhir = ?, pembimbing_industri = ? WHERE id_pkl = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iissssi", $id_siswa, $id_perusahaan, $id_guru, $mulai, $akhir, $pembimbing_industri, $id_pkl);

    if ($stmt->execute()) {
        // Sinkronisasi: Update is_pembimbing menjadi 1 agar guru tampil di bimbingan_guru.php
        if ($id_guru > 0) {
            $stmt_update_pembimbing = $conn->prepare("UPDATE guru SET is_pembimbing = 1 WHERE id_guru = ?");
            $stmt_update_pembimbing->bind_param("i", $id_guru);
            $stmt_update_pembimbing->execute();
            $stmt_update_pembimbing->close();
        }
        
        $_SESSION['success_message'] = "Data PKL berhasil diperbarui.";
        header("Location: prosesPKL.php");
        exit;
    } else {
        $error = "Gagal memperbarui data PKL: " . $stmt->error;
    }
    $stmt->close();
}

// Fetch existing PKL data
$query = "
    SELECT 
        dp.*,
        s.nama_siswa,
        s.nis,
        p.nama_perusahaan,
        g.nama_guru
    FROM data_pkl dp
    JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
    LEFT JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
    LEFT JOIN guru g ON dp.id_guru = g.id_guru
    WHERE dp.id_pkl = ?
";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id_pkl);
$stmt->execute();
$result = $stmt->get_result();
$pkl_data = $result->fetch_assoc();
$stmt->close();

if (!$pkl_data) {
    $_SESSION['error_message'] = "Data PKL tidak ditemukan.";
    header("Location: prosesPKL.php");
    exit;
}
require_once __DIR__ . '/_layout.php';
$editExtraHead = '<style>
    .search-container { position: relative; }
    .autocomplete-dropdown { position: absolute; top: 100%; left: 0; right: 0; background: white; border: 1px solid #dee2e6; border-top: none; border-radius: 0 0 8px 8px; max-height: 250px; overflow-y: auto; display: none; z-index: 1000; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
    .autocomplete-item { padding: 10px 15px; cursor: pointer; border-bottom: 1px solid #f8f9fa; }
    .autocomplete-item:hover, .autocomplete-item.active { background-color: #ecfdf5; }
    .autocomplete-item strong { color: #065f46; }
    .search-input.has-results { border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
</style>';
hubin_render_layout_start('Edit Data PKL Siswa', 'prosesPKL.php', $editExtraHead);
?>
<div class="hubin-card p-3 p-md-4 mx-auto" style="max-width: 860px;">
    <h4 class="fw-bold mb-3"><i class="bi bi-pencil-square text-success me-2"></i>Edit Data PKL Siswa</h4>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="editPKL.php?id=<?= $id_pkl ?>">
        <div class="mb-3">
            <label for="search_siswa" class="form-label">Nama Siswa</label>
            <div class="search-container">
                <input type="text" class="form-control search-input" id="search_siswa" placeholder="Ketik nama atau NIS siswa..." required autocomplete="off" value="<?= htmlspecialchars($pkl_data['nama_siswa']) ?>">
                <input type="hidden" id="id_siswa" name="id_siswa" required value="<?= $pkl_data['id_siswa'] ?>">
                <div class="autocomplete-dropdown" id="autocomplete-dropdown"></div>
            </div>
        </div>

        <div class="mb-3">
            <label for="id_perusahaan" class="form-label">Nama Perusahaan</label>
            <div class="search-container">
                <input type="text" class="form-control search-input" id="search_perusahaan" placeholder="Ketik nama perusahaan..." required autocomplete="off" value="<?= htmlspecialchars($pkl_data['nama_perusahaan']) ?>">
                <input type="hidden" id="id_perusahaan" name="id_perusahaan" required value="<?= $pkl_data['id_perusahaan'] ?>">
                <div class="autocomplete-dropdown" id="autocomplete-dropdown-perusahaan"></div>
            </div>
        </div>

        <div class="mb-3">
            <label for="id_guru" class="form-label">Guru Pembimbing</label>
            <div class="search-container">
                <input type="text" class="form-control search-input" id="search_guru" placeholder="Ketik nama guru..." required autocomplete="off" value="<?= htmlspecialchars($pkl_data['nama_guru']) ?>">
                <input type="hidden" id="id_guru" name="id_guru" required value="<?= $pkl_data['id_guru'] ?>">
                <div class="autocomplete-dropdown" id="autocomplete-dropdown-guru"></div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="mulai" class="form-label">Tanggal Mulai PKL</label>
                <input type="date" class="form-control" id="mulai" name="mulai" required value="<?= htmlspecialchars($pkl_data['mulai']) ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label for="akhir" class="form-label">Tanggal Akhir PKL</label>
                <input type="date" class="form-control" id="akhir" name="akhir" required value="<?= htmlspecialchars($pkl_data['akhir']) ?>">
            </div>
        </div>

        <div class="mb-3">
            <label for="pembimbing_industri" class="form-label">Pembimbing Industri</label>
            <input type="text" class="form-control" id="pembimbing_industri" name="pembimbing_industri" placeholder="Akan terisi otomatis jika perusahaan dipilih" required value="<?= htmlspecialchars($pkl_data['pembimbing_industri'] ?? '') ?>">
        </div>

        <div class="d-flex justify-content-between mt-4">
            <a href="prosesPKL.php" class="btn btn-secondary">Batal</a>
            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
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
</script>
<?php hubin_render_layout_end(); ?>