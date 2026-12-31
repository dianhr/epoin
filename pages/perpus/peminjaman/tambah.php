<?php
session_start();
require __DIR__ . '/../../config/koneksi.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    die('Koneksi database tidak tersedia. Pastikan path config/koneksi.php benar dan variabel $conn dibuat di sana.');
}

if (!isset($_SESSION['perpus_login'])) {
    header('Location: login.php');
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
    if (!is_array($id_buku_list_raw)) {
        $id_buku_list_raw = [];
    }
    $id_buku_list = array_values(array_filter(array_map('intval', $id_buku_list_raw), fn($x) => $x > 0));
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Peminjaman</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#f5f5f5;">
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <span class="navbar-brand">Tambah Peminjaman</span>
        <div>
            <a href="index.php" class="btn btn-secondary btn-sm">Kembali</a>
            <a href="../dashboard.php" class="btn btn-outline-light btn-sm ms-2">Dashboard</a>
            <a href="../logout.php" class="btn btn-danger btn-sm ms-2">Logout</a>
        </div>
    </div>
</nav>

<div class="container mt-4">
    <div class="card shadow">
        <div class="card-body">
            <?php if ($err): ?>
                <div class="alert alert-danger"><?= h($err) ?></div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success"><?= h($success) ?></div>
            <?php endif; ?>

            <form method="POST" class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Siswa</label>
                    <input id="siswa_search" class="form-control" type="text" placeholder="Cari nama siswa..." autocomplete="off" />
                    <input id="id_siswa" name="id_siswa" type="hidden" value="<?= h($_POST['id_siswa'] ?? '') ?>" />
                    <div id="siswa_suggestions" class="list-group mt-2" style="display:none; max-height:200px; overflow:auto;"></div>
                    <div class="small-note">Pilih dari autocomplete.</div>
                </div>


                <div class="col-md-6">
                    <label class="form-label">Pustakawan</label>
                    <select name="id_pustakawan" class="form-select" required>
                        <option value="">-- Pilih pustakawan --</option>
                        <?php foreach ($pustakawan as $p): ?>
                            <option value="<?= (int)$p['id_pustakawan'] ?>"><?= h($p['nama'] ?? $p['id_pustakawan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-12">
                    <label class="form-label">Judul Buku</label>
                    <input id="buku_search" class="form-control" type="text" placeholder="Cari judul buku... (boleh pilih lebih dari 1)" autocomplete="off" />
                    <input id="id_buku" name="id_buku" type="hidden" value="<?= h($_POST['id_buku'] ?? '') ?>" />
                    <div id="buku_suggestions" class="list-group mt-2" style="display:none; max-height:200px; overflow:auto;"></div>

                    <input id="id_buku_list" name="id_buku_list" type="hidden" value="" />

                    <div class="mt-2">
                        <div class="small text-muted">Yang dipilih:</div>
                        <ul id="buku_selected" class="list-group mt-1"></ul>
                        <div class="small-note mt-2">Pilih judul buku lebih dari satu, setiap klik akan menambah pilihan.</div>
                    </div>
                </div>



                <div class="col-md-6">
                    <label class="form-label">Tanggal Pinjam</label>
                    <input type="date" name="tanggal_pinjam" class="form-control" required value="<?= h($_POST['tanggal_pinjam'] ?? '') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Tanggal Kembali (opsional)</label>
                    <input type="date" name="tanggal_kembali" class="form-control" value="<?= h($_POST['tanggal_kembali'] ?? '') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select" required>
                        <?php
                        $curStatus = $_POST['status'] ?? 'dipinjam';
                        ?>
                        <option value="dipinjam" <?= $curStatus === 'dipinjam' ? 'selected' : '' ?>>dipinjam</option>
                        <option value="dikembalikan" <?= $curStatus === 'dikembalikan' ? 'selected' : '' ?>>dikembalikan</option>
                    </select>
                </div>

                <div class="col-md-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Simpan</button>
                    <a href="index.php" class="btn btn-secondary">Batal</a>
                </div>

                <div class="col-md-12">
                    <div class="alert alert-secondary mb-0">
                        PK tabel: <b>id_pinjam</b> (otomatis via INSERT). Kolom: <b>id_siswa</b>, <b>id_pustakawan</b>, <b>tanggal_pinjam</b>, <b>tanggal_kembali</b>, <b>status</b>.
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function(){
  const input = document.getElementById('siswa_search');
  const hidden = document.getElementById('id_siswa');
  const box = document.getElementById('siswa_suggestions');

  const bukuInput = document.getElementById('buku_search');
  const bukuHidden = document.getElementById('id_buku');
  const bukuBox = document.getElementById('buku_suggestions');

  if(!input || !hidden || !box) return;

  let t = null;

  function setBox(items){
    box.innerHTML = '';
    if(!items || items.length === 0){
      box.style.display = 'none';
      return;
    }
    items.forEach(it =>{
      const a = document.createElement('button');
      a.type = 'button';
      a.className = 'list-group-item list-group-item-action';
      const nama = it.nama_siswa || it.nama || '';
      const nis = it.nis ? (' ('+it.nis+')') : '';
      const nisText = it.nis ? (' ('+it.nis+')') : '';
      const txt = it.nama_siswa ? (it.nama_siswa + nisText) : (it.nama + nisText);
      
      // fallback jika API mengirim key berbeda
      const id = it.id_siswa ?? it.id ?? it.value;

      a.textContent = nama + nis;
      a.onclick = () =>{
        hidden.value = id;
        input.value = nama + nis;
        box.style.display = 'none';
      };

      box.appendChild(a);
    });
    box.style.display = 'block';
  }

  input.addEventListener('input', () =>{
    const q = input.value.trim();
    hidden.value = hidden.value; // keep
    if(q.length < 2){
      box.style.display = 'none';
      return;
    }
    clearTimeout(t);
    t = setTimeout(() =>{
      const url = '/epoin2025/autocomplete/siswa_leger_search.php?q=' + encodeURIComponent(q);

      fetch(url)
        .then(r => r.json())
        .then(setBox)
        .catch(()=>{ box.style.display='none'; });
    }, 250);
  });

  document.addEventListener('click', (e) =>{
    // tutup dropdown hanya jika klik di luar keduanya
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
      bukuBox.style.display = 'none';
      return;
    }

    items.forEach(it =>{
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'list-group-item list-group-item-action';

      const judul = it.judul || it.nama || '';
      const id = it.id_buku ?? it.id ?? it.value;
      btn.textContent = judul;

      btn.onclick = () =>{
        // multi-select: tambahkan ke list
        const selectedList = document.getElementById('buku_selected');
        const hiddenList = document.getElementById('id_buku_list');
        if(!selectedList || !hiddenList) return;

        const current = hiddenList.value ? hiddenList.value.split(',').map(x=>parseInt(x,10)).filter(x=>x>0) : [];
        if(!current.includes(parseInt(id,10))){
          current.push(parseInt(id,10));

          const li = document.createElement('li');
          li.className = 'list-group-item d-flex justify-content-between align-items-center';
          li.dataset.id_buku = id;
          li.innerHTML = `<span class="me-2">${judul}</span><button type="button" class="btn btn-sm btn-outline-danger">x</button>`;

          li.querySelector('button').addEventListener('click', () =>{
            const idInt = parseInt(id,10);
            const next = (hiddenList.value ? hiddenList.value.split(',') : [])
              .map(x=>parseInt(x,10))
              .filter(x=>x>0 && x !== idInt);
            hiddenList.value = next.join(',');
            li.remove();
          });

          selectedList.appendChild(li);
          hiddenList.value = current.join(',');
        }

        // tetap update input single untuk kompatibilitas
        bukuHidden.value = id;
        bukuInput.value = judul;
        bukuBox.style.display = 'none';
      };

      bukuBox.appendChild(btn);
    });

    bukuBox.style.display = 'block';
  }

  let tb = null;
  if(bukuInput && bukuHidden && bukuBox){
    bukuInput.addEventListener('input', () =>{
      const q = bukuInput.value.trim();
      if(q.length < 2){
        bukuBox.style.display = 'none';
        return;
      }
      clearTimeout(tb);
      tb = setTimeout(()=>{
        const url = '/epoin2025/autocomplete/judul_buku_search.php?q=' + encodeURIComponent(q);
        fetch(url)
          .then(r => r.json())
          .then(setBukuBox)
          .catch(()=>{ bukuBox.style.display='none'; });
      },250);
    });
  }
})();

</script>
</body>
</html>


