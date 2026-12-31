<?php
session_start();
include __DIR__ . '/../config/koneksi.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode_buku = trim($_POST['kode_buku'] ?? '');
    $judul = trim($_POST['judul'] ?? '');
    $pengarang = trim($_POST['pengarang'] ?? '');
    $penerbit = trim($_POST['penerbit'] ?? '');
    $tahun_terbit = trim($_POST['tahun_terbit'] ?? '');
    $stok = (int)($_POST['stok'] ?? 0);
    $lokasi_rak = trim($_POST['lokasi_rak'] ?? '');
    $status = trim($_POST['status'] ?? 'tersedia');

    // cover upload (khusus foto hasil capture kamera)
    $cover = null;
    if (!empty($_FILES['cover']['name']) && ($_FILES['cover']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $tmpFile = $_FILES['cover']['tmp_name'];
        $imgInfo = @getimagesize($tmpFile);
        $allowedMime = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];
        $mime = $imgInfo['mime'] ?? '';
        if ($imgInfo !== false && isset($allowedMime[$mime])) {
            $ext = $allowedMime[$mime];
            $dir = __DIR__ . '/uploads/buku/'; // perpus/uploads/buku

            // fallback: bila folder belum ada di server, gunakan root uploads/buku
            if (!is_dir($dir)) {
                $dirFallback = __DIR__ . '/../../uploads/buku/';
                if (!is_dir($dirFallback)) {
                    @mkdir($dirFallback, 0777, true);
                }
                $dir = $dirFallback;
            }
            if (!is_dir($dir)) mkdir($dir, 0777, true);

            $filename = 'cover_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $target = $dir . $filename;

            if (move_uploaded_file($tmpFile, $target)) {
                $cover = $filename;
            }
        } else {
            $error = 'File cover tidak valid. Ambil foto langsung dari kamera HP (JPG/PNG/WEBP).';
        }
    }

    if ($error === '' && ($judul === '' || $pengarang === '' || $tahun_terbit === '')) {
        $error = 'Judul, Pengarang, dan Tahun Terbit wajib diisi.';
    } elseif ($error === '') {
        // tersedia otomatis dari stok
        $tersedia = $stok;

        $stmt = $conn->prepare(
            'INSERT INTO buku (kode_buku, judul, pengarang, penerbit, tahun_terbit, stok, tersedia, lokasi_rak, cover, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        if ($stmt) {
            $stmt->bind_param(
                'sssssiisss',
                $kode_buku,
                $judul,
                $pengarang,
                $penerbit,
                $tahun_terbit,
                $stok,
                $tersedia,
                $lokasi_rak,
                $cover,
                $status
            );

            if ($stmt->execute()) {
                $success = 'Buku berhasil ditambahkan.';
            } else {
                $error = 'Gagal menambahkan buku: ' . $stmt->error;
            }

            $stmt->close();
        } else {
            $error = 'Prepare statement gagal. Cek struktur tabel `buku`.';
        }
    }
}

function h($v)
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Buku</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root{
            --bg1:#0b1220;
            --card: rgba(255,255,255,.08);
            --text:#eaf1ff;
            --muted: rgba(234,241,255,.72);
            --primary:#4f8cff;
            --primary2:#2e6bf6;
        }
        body{
            background: radial-gradient(1200px 600px at 20% -10%, #20345a 0%, var(--bg1) 45%, #070b14 100%);
            min-height:100vh;
            color: var(--text);
        }
        .phone-shell{
            max-width: 430px;
            margin: 18px auto;
            padding: 0 14px;
        }
        .topbar .bar{
            display:flex;
            align-items:center;
            justify-content:space-between;
            padding: 14px 12px;
            border-radius: 18px;
            background: rgba(255,255,255,.06);
            border: 1px solid rgba(255,255,255,.10);
            box-shadow: 0 10px 30px rgba(0,0,0,.25);
        }
        .brand{display:flex;align-items:center;gap:10px;}
        .brand .logo{
            width: 34px;height: 34px;border-radius: 12px;
            background: linear-gradient(135deg, var(--primary) 0%, #7a5cff 100%);
            display:flex;align-items:center;justify-content:center;
            font-weight:800;
        }
        .brand .title{font-size: 15px;font-weight: 700;margin:0;}
        .brand .sub{font-size: 12px;margin:0;color: var(--muted);}
        .glass{
            background: var(--card);
            border: 1px solid rgba(255,255,255,.10);
            border-radius: 18px;
        }
        .form-card{ padding: 14px; }
        .btn-primary{
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary2) 100%);
            border: 0;
        }
        .btn-ghost{
            background: rgba(255,255,255,.06);
            border: 1px solid rgba(255,255,255,.12);
            color: var(--text);
        }
        .form-label{ color: var(--muted); font-size: 12px; margin-bottom: 6px; }
        .form-control, .form-select{
            background: rgba(255,255,255,.06);
            color: var(--text);
            border: 1px solid rgba(255,255,255,.14);
            border-radius: 14px;
        }
        .form-select option{ background: #0f172a; color: #eaf1ff; }
        .cover-preview-wrap{
            display: none;
            margin-top: 10px;
            padding: 10px;
            border-radius: 14px;
            background: rgba(255,255,255,.05);
            border: 1px solid rgba(255,255,255,.12);
            text-align: center;
        }
        .cover-preview-wrap img{
            max-width: 100%;
            max-height: 220px;
            border-radius: 10px;
            object-fit: cover;
        }
        .form-control:focus, .form-select:focus{
            box-shadow: 0 0 0 .25rem rgba(79,140,255,.25);
            border-color: rgba(79,140,255,.6);
            background: rgba(255,255,255,.08);
            color: var(--text);
        }
        .toast-like{border-radius:16px;padding:10px 12px;margin-bottom:12px;}
        .toast-like.success{ background: rgba(46, 200, 122, .16); border: 1px solid rgba(46, 200, 122, .35); }
        .toast-like.error{ background: rgba(255, 90, 106, .16); border: 1px solid rgba(255, 90, 106, .35); }
        .toast-like .t-title{ font-weight: 800; font-size: 13px; }
        .toast-like .t-body{ color: var(--muted); font-size: 12px; margin-top: 2px; }
        .footer-actions{ display:flex; gap:10px; }
        .footer-actions .btn{ flex:1; padding: 12px 10px; border-radius: 14px; font-weight: 700; }
        .small-note{ color: var(--muted); font-size: 12px; margin-top: 10px; }
    </style>
</head>
<body>
<div class="phone-shell">
    <div class="topbar">
        <div class="bar">
            <div class="brand">
                <div class="logo">P</div>
                <div>
                    <p class="title">Tambah Buku</p>
                    <p class="sub">Tanpa login • Input cepat</p>
                </div>
            </div>
            <a class="btn btn-ghost btn-sm" href="buku/index.php" style="padding:10px 12px; border-radius:14px;">Kembali</a>
        </div>
    </div>

    <div class="glass form-card mt-3">
        <?php if ($error): ?>
            <div class="toast-like error">
                <div class="t-title">Gagal</div>
                <div class="t-body"><?= h($error) ?></div>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="toast-like success">
                <div class="t-title">Berhasil</div>
                <div class="t-body"><?= h($success) ?></div>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <div class="row g-3">
                <div class="col-12">
                    <div class="form-label">Kode Buku</div>
                    <input class="form-control" name="kode_buku" value="<?= h($_POST['kode_buku'] ?? '') ?>" placeholder="(opsional)">
                </div>

                <div class="col-12">
                    <div class="form-label">Judul *</div>
                    <input class="form-control" name="judul" required value="<?= h($_POST['judul'] ?? '') ?>" placeholder="Masukkan judul">
                </div>

                <div class="col-12">
                    <div class="form-label">Pengarang *</div>
                    <input class="form-control" name="pengarang" required value="<?= h($_POST['pengarang'] ?? '') ?>" placeholder="Nama pengarang">
                </div>

                <div class="col-12">
                    <div class="form-label">Penerbit</div>
                    <input class="form-control" name="penerbit" value="<?= h($_POST['penerbit'] ?? '') ?>" placeholder="(opsional)">
                </div>

                <div class="col-12">
                    <div class="form-label">Tahun Terbit *</div>
                    <input class="form-control" name="tahun_terbit" required value="<?= h($_POST['tahun_terbit'] ?? '') ?>" placeholder="contoh: 2023">
                </div>

                <div class="col-12">
                    <div class="form-label">Stok</div>
                    <input class="form-control" type="number" min="0" name="stok" value="<?= h($_POST['stok'] ?? 0) ?>" placeholder="0">
                </div>

                <div class="col-12">
                    <div class="form-label">Lokasi Rak</div>
                    <input class="form-control" name="lokasi_rak" value="<?= h($_POST['lokasi_rak'] ?? '') ?>" placeholder="mis: Rak A / Lantai 2">
                </div>

                <div class="col-12">
                    <div class="form-label">Status</div>
                    <select class="form-select" name="status" required>
                        <?php
                        $st = $_POST['status'] ?? 'tersedia';
                        foreach (['tersedia','dipinjam','rusak','hilang'] as $opt):
                            $sel = ($st === $opt) ? 'selected' : '';
                            echo "<option value=\"{$opt}\" {$sel}>{$opt}</option>";
                        endforeach;
                        ?>
                    </select>
                </div>

                <div class="col-12">
                    <div class="form-label">Cover (opsional &bull; Kamera HP)</div>

                    <label class="d-block" style="cursor:pointer;" for="coverInput">
                        <div class="d-flex align-items-center justify-content-between" style="gap:10px; border-radius:14px; padding:12px 12px; border:1px solid rgba(79,140,255,.35); background:rgba(79,140,255,.10);">
                            <div style="display:flex; align-items:center; gap:10px;">
                                <span style="width:36px;height:36px;border-radius:12px; display:flex; align-items:center; justify-content:center; background:rgba(79,140,255,.22); border:1px solid rgba(79,140,255,.45); font-size:17px;">📷</span>
                                <div>
                                    <div style="font-weight:800; font-size:13px;" id="coverBtnTitle">Ambil Foto dari Kamera HP</div>
                                    <div style="color:rgba(234,241,255,.72); font-size:12px;" id="coverBtnSub">Langsung buka kamera belakang (tidak dari galeri)</div>
                                </div>
                            </div>
                            <div style="color:#93c5fd; font-size:12px; font-weight:700;" id="coverBtnAction">Kamera</div>
                        </div>
                    </label>

                    <input id="coverInput" type="file" name="cover" accept="image/*" capture="environment" style="display:none;" />

                    <div id="coverPreviewWrap" class="cover-preview-wrap">
                        <img id="coverPreviewImg" src="" alt="Preview Cover">
                        <div class="d-flex justify-content-center gap-2 mt-2">
                            <button type="button" class="btn btn-ghost btn-sm" style="border-radius:10px;" onclick="document.getElementById('coverInput').click()">Foto Ulang</button>
                            <button type="button" class="btn btn-outline-danger btn-sm" style="border-radius:10px;" id="clearCoverBtn">Hapus Foto</button>
                        </div>
                    </div>

                    <div class="small-note">Catatan: foto cover diambil langsung menggunakan kamera HP.</div>
                </div>

            </div>

            <div class="mt-4 footer-actions">
                <button type="submit" class="btn btn-primary">Simpan</button>
                <a href="buku/index.php" class="btn btn-ghost" style="text-decoration:none; display:flex; align-items:center; justify-content:center;">Batal</a>
            </div>
        </form>
    </div>

    <div class="small-note text-center">
        UI dibuat mirip aplikasi Android untuk input cepat.
    </div>
</div>
<script>
(function () {
    const input = document.getElementById('coverInput');
    const previewWrap = document.getElementById('coverPreviewWrap');
    const previewImg = document.getElementById('coverPreviewImg');
    const titleEl = document.getElementById('coverBtnTitle');
    const subEl = document.getElementById('coverBtnSub');
    const actionEl = document.getElementById('coverBtnAction');
    const clearBtn = document.getElementById('clearCoverBtn');
    let previewUrl = null;

    if (!input) return;

    input.addEventListener('change', function () {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }
        const file = this.files && this.files[0];
        if (!file) {
            previewWrap.style.display = 'none';
            titleEl.textContent = 'Ambil Foto dari Kamera HP';
            subEl.textContent = 'Langsung buka kamera belakang (tidak dari galeri)';
            actionEl.textContent = 'Kamera';
            return;
        }
        if (!file.type || !file.type.startsWith('image/')) {
            alert('Hanya file foto dari kamera yang diperbolehkan.');
            this.value = '';
            return;
        }
        previewUrl = URL.createObjectURL(file);
        previewImg.src = previewUrl;
        previewWrap.style.display = 'block';
        titleEl.textContent = 'Foto Cover Siap Disimpan';
        subEl.textContent = file.name;
        actionEl.textContent = 'Ganti';
    });

    clearBtn?.addEventListener('click', function () {
        input.value = '';
        input.dispatchEvent(new Event('change'));
    });
})();
</script>
</body>
</html>

