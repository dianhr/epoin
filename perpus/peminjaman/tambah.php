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

if ($_SESSION['level_perpus'] !== 'admin_perpus') {
    die('Akses ditolak');
}

$err = '';
$success = '';

function h($v){
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Ambil data untuk dropdown
$pustakawan = [];
$siswa = [];

try {
    $stmtP = $conn->prepare('SELECT id_pustakawan, nama FROM pustakawan ORDER BY nama ASC');
    $stmtP->execute();
    $resP = $stmtP->get_result();
    while ($row = $resP->fetch_assoc()) { $pustakawan[] = $row; }
    $stmtP->close();

    $stmtS = $conn->prepare('SELECT id_siswa, nama_siswa FROM tb_siswa ORDER BY nama_siswa ASC');
    $stmtS->execute();
    $resS = $stmtS->get_result();
    while ($row = $resS->fetch_assoc()) { $siswa[] = $row; }
    $stmtS->close();
} catch (Throwable $e) {
    $err = $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($err)) {
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $id_pustakawan = (int)($_POST['id_pustakawan'] ?? 0);

    $id_buku = (int)($_POST['id_buku'] ?? 0);
    $id_buku_list_raw = $_POST['id_buku_list'] ?? [];
    if (is_string($id_buku_list_raw)) {
        $id_buku_list_raw = explode(',', $id_buku_list_raw);
    } elseif (!is_array($id_buku_list_raw)) {
        $id_buku_list_raw = [];
    }
    $id_buku_list = array_values(array_filter(array_map('intval', $id_buku_list_raw), function ($x) {
        return $x > 0;
    }));
    if (empty($id_buku_list) && $id_buku > 0) {
        // backward compatible: kalau frontend masih mengirim id_buku tunggal
        $id_buku_list = [$id_buku];
    }

    // Normalisasi jika ada duplicate
    $id_buku_list = array_values(array_unique($id_buku_list));

    $tanggal_pinjam = $_POST['tanggal_pinjam'] ?? '';
    $tanggal_kembali = $_POST['tanggal_kembali'] ?? null;
    $status = $_POST['status'] ?? 'dipinjam';

    if ($id_siswa <= 0 || $id_pustakawan <= 0 || empty($id_buku_list)) {
        $err = 'Pilih siswa, pustakawan, dan minimal 1 judul buku.';

    } elseif (empty($tanggal_pinjam)) {
        $err = 'Tanggal pinjam wajib diisi.';
    } elseif (!in_array($status, ['dipinjam', 'dikembalikan'], true)) {
        $err = 'Status tidak valid.';
    } else {
        // Kosongkan tanggal_kembali jika tidak diisi
        $tanggal_kembali_val = '';
        if (!empty($tanggal_kembali)) {
            $tanggal_kembali_val = $tanggal_kembali;
        } else {
            $tanggal_kembali_val = null;
        }

        try {
            // status default: dipinjam
            if ($status === 'dipinjam') {
                $tanggal_kembali_val = null;
            }

            // INSERT: setiap id_buku_list akan dibuat 1 baris peminjaman.
            $ok = true;

            if ($tanggal_kembali_val === null) {
                $stmt = $conn->prepare('INSERT INTO peminjaman (id_siswa, id_pustakawan, id_buku, tanggal_pinjam, tanggal_kembali, status) VALUES (?,?,?, ?, NULL, ?)');
                foreach ($id_buku_list as $singleIdBuku) {
                    $stmt->bind_param('iiiss', $id_siswa, $id_pustakawan, $singleIdBuku, $tanggal_pinjam, $status);
                    if (!$stmt->execute()) {
                        $ok = false;
                        break;
                    }
                }
            } else {
                $stmt = $conn->prepare('INSERT INTO peminjaman (id_siswa, id_pustakawan, id_buku, tanggal_pinjam, tanggal_kembali, status) VALUES (?,?,?, ?, ?, ?)');
                foreach ($id_buku_list as $singleIdBuku) {
                    $stmt->bind_param('iiisss', $id_siswa, $id_pustakawan, $singleIdBuku, $tanggal_pinjam, $tanggal_kembali_val, $status);
                    if (!$stmt->execute()) {
                        $ok = false;
                        break;
                    }
                }
            }

            $stmt->close();

            if ($ok) {
                header('Location: index.php?ok=1');
                exit;
            } else {
                $err = 'Gagal menyimpan peminjaman: ' . $conn->error;
            }
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
    }
}
require_once __DIR__ . '/../_layout.php';
$extraHead = '<style>.autocomplete-wrap{position:relative;}.autocomplete-list{position:absolute;top:100%;left:0;right:0;z-index:1050;max-height:240px;overflow-y:auto;box-shadow:0 10px 24px rgba(15,23,42,.12);border-radius:10px;}</style>';
perpus_render_layout_start('Tambah Peminjaman', 'peminjaman', '../', $extraHead);
?>

    <div class="perpus-card">
        <div class="perpus-card-header">
            <h5><i class="bi bi-journal-plus text-primary me-2"></i>Form Tambah Peminjaman</h5>
            <a href="index.php" class="btn btn-outline-secondary btn-sm px-3"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
        </div>
        <div class="p-4">
            <?php if ($err): ?>
                <div class="alert alert-danger rounded-3"><?= h($err) ?></div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success rounded-3"><?= h($success) ?></div>
            <?php endif; ?>

            <form method="POST" class="row g-3">
                <div class="col-md-6 autocomplete-wrap">
                    <label class="form-label fw-semibold" for="siswa_search">Siswa</label>
                    <input id="siswa_search" name="siswa_search" class="form-control" type="text" placeholder="Ketik minimal 3 huruf nama siswa / NIS..." autocomplete="off" value="<?= h($_POST['siswa_search'] ?? '') ?>" />
                    <input id="id_siswa" name="id_siswa" type="hidden" value="<?= h($_POST['id_siswa'] ?? '') ?>" />
                    <div id="siswa_suggestions" class="list-group autocomplete-list mt-1" style="display:none;"></div>
                    <div class="form-text" id="siswa_hint">Ketik minimal 3 huruf untuk menampilkan pilihan nama siswa.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label fw-semibold">Pustakawan</label>
                    <select name="id_pustakawan" class="form-select" required>
                        <option value="">-- Pilih pustakawan --</option>
                        <?php $selectedPustakawan = (int)($_POST['id_pustakawan'] ?? ($_SESSION['id_pustakawan'] ?? 0)); ?>
                        <?php foreach ($pustakawan as $p): ?>
                            <option value="<?= (int)$p['id_pustakawan'] ?>" <?= $selectedPustakawan === (int)$p['id_pustakawan'] ? 'selected' : '' ?>><?= h($p['nama'] ?? $p['id_pustakawan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-12 autocomplete-wrap">
                    <label class="form-label fw-semibold" for="buku_search">Judul Buku</label>
                    <input id="buku_search" class="form-control" type="text" placeholder="Ketik minimal 2 huruf judul / kode buku... (boleh pilih lebih dari 1)" autocomplete="off" />
                    <input id="id_buku" name="id_buku" type="hidden" value="<?= h($_POST['id_buku'] ?? '') ?>" />
                    <div id="buku_suggestions" class="list-group autocomplete-list mt-1" style="display:none;"></div>

                    <input id="id_buku_list" name="id_buku_list" type="hidden" value="" />

                    <div class="mt-2">
                        <div class="small text-muted fw-semibold">Buku yang dipilih:</div>
                        <ul id="buku_selected" class="list-group mt-1"></ul>
                        <div class="form-text">Klik judul buku dari daftar untuk menambah ke pilihan (bisa lebih dari 1 buku).</div>
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Tanggal Pinjam</label>
                    <input type="date" name="tanggal_pinjam" class="form-control" required value="<?= h($_POST['tanggal_pinjam'] ?? date('Y-m-d')) ?>">
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Tanggal Kembali (opsional)</label>
                    <input type="date" name="tanggal_kembali" class="form-control" value="<?= h($_POST['tanggal_kembali'] ?? '') ?>">
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold">Status</label>
                    <select name="status" class="form-select" required>
                        <?php $curStatus = $_POST['status'] ?? 'dipinjam'; ?>
                        <option value="dipinjam" <?= $curStatus === 'dipinjam' ? 'selected' : '' ?>>dipinjam</option>
                        <option value="dikembalikan" <?= $curStatus === 'dikembalikan' ? 'selected' : '' ?>>dikembalikan</option>
                    </select>
                </div>

                <div class="col-md-12 d-flex gap-2 pt-2">
                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Simpan Peminjaman</button>
                    <a href="index.php" class="btn btn-outline-secondary px-4">Batal</a>
                </div>
            </form>
        </div>
    </div>

<script>
(function(){
  const input = document.getElementById('siswa_search');
  const hidden = document.getElementById('id_siswa');
  const box = document.getElementById('siswa_suggestions');
  const hint = document.getElementById('siswa_hint');

  const bukuInput = document.getElementById('buku_search');
  const bukuHidden = document.getElementById('id_buku');
  const bukuBox = document.getElementById('buku_suggestions');

  if(!input || !hidden || !box) return;

  let t = null;
  let siswaController = null;

  function setBox(items){
    box.innerHTML = '';
    if(!items || items.length === 0){
      const empty = document.createElement('div');
      empty.className = 'list-group-item text-muted small';
      empty.textContent = 'Siswa tidak ditemukan.';
      box.appendChild(empty);
      box.style.display = 'block';
      return;
    }
    items.forEach(it => {
      const a = document.createElement('button');
      a.type = 'button';
      a.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center';
      const nama = it.nama_siswa || it.nama || '';
      const kelas = it.nama_kelas ? it.nama_kelas : '';
      const nis = it.nis ? it.nis : '';
      const id = it.id_siswa ?? it.id ?? it.value;

      const labelLeft = document.createElement('span');
      labelLeft.className = 'fw-semibold';
      labelLeft.textContent = nama + (nis ? ' (' + nis + ')' : '');

      a.appendChild(labelLeft);
      if (kelas) {
        const badge = document.createElement('span');
        badge.className = 'badge bg-primary-subtle text-primary rounded-pill';
        badge.textContent = kelas;
        a.appendChild(badge);
      }

      a.onclick = () => {
        hidden.value = id;
        input.value = nama + (kelas ? ' - ' + kelas : '') + (nis ? ' (' + nis + ')' : '');
        box.style.display = 'none';
        if (hint) {
          hint.textContent = 'Siswa terpilih: ' + nama + (kelas ? ' (' + kelas + ')' : '');
          hint.className = 'form-text text-success fw-semibold';
        }
      };

      box.appendChild(a);
    });
    box.style.display = 'block';
  }

  input.addEventListener('input', () => {
    const q = input.value.trim();
    hidden.value = '';
    if (hint) {
      hint.className = 'form-text';
    }
    if (q.length < 3) {
      box.style.display = 'none';
      if (hint) {
        hint.textContent = q.length === 0
          ? 'Ketik minimal 3 huruf untuk menampilkan pilihan nama siswa.'
          : 'Ketik ' + (3 - q.length) + ' huruf lagi untuk mencari siswa...';
      }
      return;
    }
    clearTimeout(t);
    t = setTimeout(() => {
      if (siswaController) siswaController.abort();
      siswaController = new AbortController();
      const url = '../ajax/cari_siswa.php?q=' + encodeURIComponent(q);

      fetch(url, { signal: siswaController.signal })
        .then(r => {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.json();
        })
        .then(setBox)
        .catch(err => {
          if (err && err.name === 'AbortError') return;
          box.style.display = 'none';
        });
    }, 220);
  });

  document.addEventListener('click', (e) => {
    if (box && !box.contains(e.target) && e.target !== input) {
      box.style.display = 'none';
    }
    if (bukuBox && !bukuBox.contains(e.target) && e.target !== bukuInput) {
      bukuBox.style.display = 'none';
    }
  });

  function setBukuBox(items){
    if(!bukuBox || !bukuInput || !bukuHidden) return;
    bukuBox.innerHTML = '';
    if(!items || items.length === 0){
      const empty = document.createElement('div');
      empty.className = 'list-group-item text-muted small';
      empty.textContent = 'Buku tidak ditemukan.';
      bukuBox.appendChild(empty);
      bukuBox.style.display = 'block';
      return;
    }

    items.forEach(it => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center';

      const judul = it.judul || it.nama || '';
      const kode = it.kode_buku ? ('[' + it.kode_buku + '] ') : '';
      const id = it.id_buku ?? it.id ?? it.value;
      btn.textContent = kode + judul;

      btn.onclick = () => {
        const selectedList = document.getElementById('buku_selected');
        const hiddenList = document.getElementById('id_buku_list');
        if(!selectedList || !hiddenList) return;

        const current = hiddenList.value ? hiddenList.value.split(',').map(x=>parseInt(x,10)).filter(x=>x>0) : [];
        if(!current.includes(parseInt(id,10))){
          current.push(parseInt(id,10));

          const li = document.createElement('li');
          li.className = 'list-group-item d-flex justify-content-between align-items-center';
          li.dataset.id_buku = id;

          const span = document.createElement('span');
          span.className = 'me-2';
          span.textContent = kode + judul;

          const rmBtn = document.createElement('button');
          rmBtn.type = 'button';
          rmBtn.className = 'btn btn-sm btn-outline-danger';
          rmBtn.textContent = '×';
          rmBtn.addEventListener('click', () => {
            const idInt = parseInt(id,10);
            const next = (hiddenList.value ? hiddenList.value.split(',') : [])
              .map(x=>parseInt(x,10))
              .filter(x=>x>0 && x !== idInt);
            hiddenList.value = next.join(',');
            li.remove();
          });

          li.appendChild(span);
          li.appendChild(rmBtn);
          selectedList.appendChild(li);
          hiddenList.value = current.join(',');
        }

        bukuHidden.value = id;
        bukuInput.value = '';
        bukuBox.style.display = 'none';
      };

      bukuBox.appendChild(btn);
    });

    bukuBox.style.display = 'block';
  }

  let tb = null;
  if(bukuInput && bukuHidden && bukuBox){
    bukuInput.addEventListener('input', () => {
      const q = bukuInput.value.trim();
      if(q.length < 2){
        bukuBox.style.display = 'none';
        return;
      }
      clearTimeout(tb);
      tb = setTimeout(() => {
        const url = '../buku/cari.php?q=' + encodeURIComponent(q);
        fetch(url)
          .then(r => r.json())
          .then(setBukuBox)
          .catch(() => { bukuBox.style.display = 'none'; });
      }, 220);
    });
  }
})();
</script>

<?php perpus_render_layout_end(); ?>


