<?php
/**
 * JSON CRUD API — Perpustakaan SPA Modular
 * Aksi: search_siswa, save_buku, delete_buku, save_pinjam, kembalikan_buku, delete_pinjam, save_pustakawan, delete_pustakawan
 */
header('Content-Type: application/json; charset=utf-8');

$act = trim((string)($_REQUEST['act'] ?? ''));

// 1. Live autocomplete cari siswa (tb_siswa + tb_kelas)
if ($act === 'search_siswa') {
    $q = trim((string)($_GET['q'] ?? ''));
    $items = [];
    if (mb_strlen($q, 'UTF-8') >= 2) {
        $like = '%' . $q . '%';
        if ($st = $conn->prepare("
            SELECT s.id_siswa, s.nis, s.nama_siswa, COALESCE(k.nama_kelas, '-') AS nama_kelas
            FROM tb_siswa s
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE s.nama_siswa LIKE ? OR s.nis LIKE ? OR k.nama_kelas LIKE ?
            ORDER BY s.nama_siswa ASC
            LIMIT 20
        ")) {
            $st->bind_param('sss', $like, $like, $like);
            if ($st->execute()) {
                $res = $st->get_result();
                while ($r = $res->fetch_assoc()) {
                    $items[] = [
                        'id'    => (int)$r['id_siswa'],
                        'nis'   => (string)($r['nis'] ?? ''),
                        'nama'  => (string)($r['nama_siswa'] ?? ''),
                        'kelas' => (string)($r['nama_kelas'] ?? '-'),
                    ];
                }
            }
            $st->close();
        }
    }
    echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
    exit;
}

// 1b. Daftar buku tersedia terbaru (untuk refresh dropdown modal pinjam di SPA)
if ($act === 'buku_tersedia') {
    $items = [];
    if ($r = @$conn->query("SELECT id_buku, kode_buku, judul, tersedia FROM buku WHERE tersedia > 0 AND status NOT IN ('rusak','hilang') ORDER BY judul ASC")) {
        while ($w = $r->fetch_assoc()) {
            $items[] = [
                'id'       => (int)$w['id_buku'],
                'kode'     => (string)$w['kode_buku'],
                'judul'    => (string)$w['judul'],
                'tersedia' => (int)$w['tersedia'],
            ];
        }
    }
    echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Method tidak diizinkan.']);
    exit;
}

// 2. Simpan / Update Buku (+ upload cover opsional)
if ($act === 'save_buku') {
    $id        = (int)($_POST['id_buku'] ?? 0);
    $kode      = trim((string)($_POST['kode_buku'] ?? ''));
    $judul     = trim((string)($_POST['judul'] ?? ''));
    $pengarang = trim((string)($_POST['pengarang'] ?? ''));
    $penerbit  = trim((string)($_POST['penerbit'] ?? ''));
    $tahunRaw  = trim((string)($_POST['tahun_terbit'] ?? ''));
    $tahun     = ($tahunRaw !== '' && preg_match('/^\d{4}$/', $tahunRaw)) ? (int)$tahunRaw : null;
    $stok      = max(0, (int)($_POST['stok'] ?? 1));
    $tersedia  = isset($_POST['tersedia']) && $_POST['tersedia'] !== '' ? max(0, min($stok, (int)$_POST['tersedia'])) : $stok;
    $rak       = trim((string)($_POST['lokasi_rak'] ?? ''));
    $status    = trim((string)($_POST['status'] ?? 'tersedia'));
    if (!in_array($status, ['tersedia', 'dipinjam', 'rusak', 'hilang'], true)) {
        $status = $tersedia > 0 ? 'tersedia' : 'dipinjam';
    }

    if ($judul === '') {
        echo json_encode(['ok' => false, 'error' => 'Judul buku wajib diisi.']);
        exit;
    }
    if ($kode === '') {
        $kode = 'BK-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
    }

    // Upload cover jika ada
    $newCover = null;
    if (!empty($_FILES['cover']['name']) && (int)($_FILES['cover']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        if ((int)($_FILES['cover']['size'] ?? 0) > 5 * 1024 * 1024) {
            echo json_encode(['ok' => false, 'error' => 'Ukuran cover maksimal 5 MB.']);
            exit;
        }
        $ext = strtolower(pathinfo((string)$_FILES['cover']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            echo json_encode(['ok' => false, 'error' => 'Format cover harus JPG, PNG, atau WebP.']);
            exit;
        }
        $dir = __DIR__ . '/../uploads/buku';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $fname = 'cover_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (move_uploaded_file($_FILES['cover']['tmp_name'], $dir . '/' . $fname)) {
            $newCover = $fname;
        }
    }

    if ($id > 0) {
        $oldCover = null;
        if ($stOld = $conn->prepare("SELECT cover FROM buku WHERE id_buku = ? LIMIT 1")) {
            $stOld->bind_param('i', $id);
            $stOld->execute();
            $oldCover = $stOld->get_result()->fetch_assoc()['cover'] ?? null;
            $stOld->close();
        }
        $finalCover = $newCover ?? $oldCover;
        if ($newCover && $oldCover && is_file(__DIR__ . '/../uploads/buku/' . basename($oldCover))) {
            @unlink(__DIR__ . '/../uploads/buku/' . basename($oldCover));
        }

        $st = $conn->prepare("
            UPDATE buku
            SET kode_buku=?, judul=?, pengarang=?, penerbit=?, tahun_terbit=?, stok=?, tersedia=?, lokasi_rak=?, cover=?, status=?
            WHERE id_buku=?
        ");
        $st->bind_param('ssssiiisssi', $kode, $judul, $pengarang, $penerbit, $tahun, $stok, $tersedia, $rak, $finalCover, $status, $id);
        $ok = $st->execute();
        $err = $st->error;
        $st->close();
        echo json_encode($ok ? ['ok' => true, 'message' => 'Data buku berhasil diperbarui.'] : ['ok' => false, 'error' => $err]);
        exit;
    }

    $st = $conn->prepare("
        INSERT INTO buku (kode_buku, judul, pengarang, penerbit, tahun_terbit, stok, tersedia, lokasi_rak, cover, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $st->bind_param('ssssiiisss', $kode, $judul, $pengarang, $penerbit, $tahun, $stok, $tersedia, $rak, $newCover, $status);
    $ok = $st->execute();
    $err = $st->error;
    $st->close();
    echo json_encode($ok ? ['ok' => true, 'message' => 'Buku baru berhasil ditambahkan ke katalog.'] : ['ok' => false, 'error' => $err]);
    exit;
}

// 3. Hapus Buku
if ($act === 'delete_buku') {
    $id = (int)($_POST['id_buku'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'ID buku tidak valid.']);
        exit;
    }
    if ($stCek = $conn->prepare("SELECT COUNT(*) AS c FROM peminjaman WHERE id_buku = ? AND status = 'dipinjam'")) {
        $stCek->bind_param('i', $id);
        $stCek->execute();
        $activeLoans = (int)($stCek->get_result()->fetch_assoc()['c'] ?? 0);
        $stCek->close();
        if ($activeLoans > 0) {
            echo json_encode(['ok' => false, 'error' => 'Buku tidak dapat dihapus karena masih ada ' . $activeLoans . ' peminjaman aktif.']);
            exit;
        }
    }
    if ($stOld = $conn->prepare("SELECT cover FROM buku WHERE id_buku = ? LIMIT 1")) {
        $stOld->bind_param('i', $id);
        $stOld->execute();
        $cv = $stOld->get_result()->fetch_assoc()['cover'] ?? '';
        $stOld->close();
        if ($cv !== '' && is_file(__DIR__ . '/../uploads/buku/' . basename($cv))) {
            @unlink(__DIR__ . '/../uploads/buku/' . basename($cv));
        }
    }
    $st = $conn->prepare("DELETE FROM buku WHERE id_buku = ?");
    $st->bind_param('i', $id);
    $ok = $st->execute();
    $st->close();
    echo json_encode($ok ? ['ok' => true, 'message' => 'Buku berhasil dihapus.'] : ['ok' => false, 'error' => 'Gagal menghapus buku.']);
    exit;
}

// 4. Tambah Peminjaman Baru
if ($act === 'save_pinjam') {
    $id_siswa = (int)($_POST['id_siswa'] ?? 0);
    $id_buku  = (int)($_POST['id_buku'] ?? 0);
    $tgl_p    = trim((string)($_POST['tanggal_pinjam'] ?? date('Y-m-d')));
    $tgl_k    = trim((string)($_POST['tanggal_kembali'] ?? date('Y-m-d', strtotime('+7 days'))));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_p)) $tgl_p = date('Y-m-d');
    if ($tgl_k !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_k)) $tgl_k = date('Y-m-d', strtotime('+7 days'));

    if ($id_siswa <= 0 || $id_buku <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Siswa peminjam dan buku wajib dipilih.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        $stB = $conn->prepare("SELECT judul, tersedia, stok FROM buku WHERE id_buku = ? FOR UPDATE");
        $stB->bind_param('i', $id_buku);
        $stB->execute();
        $bk = $stB->get_result()->fetch_assoc();
        $stB->close();

        if (!$bk) throw new RuntimeException('Data buku tidak ditemukan.');
        if ((int)$bk['tersedia'] <= 0) throw new RuntimeException('Stok buku "' . $bk['judul'] . '" sedang habis / tidak tersedia.');

        $idPst = $prp_id_pustakawan > 0 ? $prp_id_pustakawan : null;
        $stIns = $conn->prepare("
            INSERT INTO peminjaman (id_siswa, id_pustakawan, id_buku, tanggal_pinjam, tanggal_kembali, status)
            VALUES (?, ?, ?, ?, ?, 'dipinjam')
        ");
        $stIns->bind_param('iiiss', $id_siswa, $idPst, $id_buku, $tgl_p, $tgl_k);
        if (!$stIns->execute()) throw new RuntimeException($stIns->error);
        $newPinjamId = (int)$conn->insert_id;
        $stIns->close();

        $newTersedia = max(0, (int)$bk['tersedia'] - 1);
        $newStatus   = $newTersedia > 0 ? 'tersedia' : 'dipinjam';
        $stUpd = $conn->prepare("UPDATE buku SET tersedia = ?, status = ? WHERE id_buku = ?");
        $stUpd->bind_param('isi', $newTersedia, $newStatus, $id_buku);
        $stUpd->execute();
        $stUpd->close();

        $conn->commit();
        echo json_encode(['ok' => true, 'id_pinjam' => $newPinjamId, 'message' => 'Transaksi peminjaman berhasil dicatat.']);
    } catch (Throwable $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 5. Kembalikan Buku (1-klik)
if ($act === 'kembalikan_buku') {
    $id_pinjam = (int)($_POST['id_pinjam'] ?? 0);
    if ($id_pinjam <= 0) {
        echo json_encode(['ok' => false, 'error' => 'ID peminjaman tidak valid.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        $stP = $conn->prepare("SELECT id_buku, status FROM peminjaman WHERE id_pinjam = ? FOR UPDATE");
        $stP->bind_param('i', $id_pinjam);
        $stP->execute();
        $pj = $stP->get_result()->fetch_assoc();
        $stP->close();

        if (!$pj) throw new RuntimeException('Data peminjaman tidak ditemukan.');
        if ($pj['status'] === 'dikembalikan') throw new RuntimeException('Buku ini sudah dikembalikan sebelumnya.');

        $today = date('Y-m-d');
        $stU = $conn->prepare("UPDATE peminjaman SET status = 'dikembalikan', tanggal_kembali = ? WHERE id_pinjam = ?");
        $stU->bind_param('si', $today, $id_pinjam);
        $stU->execute();
        $stU->close();

        $idBuku = (int)$pj['id_buku'];
        $stB = $conn->prepare("UPDATE buku SET tersedia = LEAST(stok, tersedia + 1), status = 'tersedia' WHERE id_buku = ?");
        $stB->bind_param('i', $idBuku);
        $stB->execute();
        $stB->close();

        $conn->commit();
        echo json_encode(['ok' => true, 'message' => 'Buku berhasil dikembalikan dan stok diperbarui.']);
    } catch (Throwable $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 6. Hapus Transaksi Peminjaman
if ($act === 'delete_pinjam') {
    $id_pinjam = (int)($_POST['id_pinjam'] ?? 0);
    if ($id_pinjam <= 0) {
        echo json_encode(['ok' => false, 'error' => 'ID peminjaman tidak valid.']);
        exit;
    }
    $conn->begin_transaction();
    try {
        $stP = $conn->prepare("SELECT id_buku, status FROM peminjaman WHERE id_pinjam = ? FOR UPDATE");
        $stP->bind_param('i', $id_pinjam);
        $stP->execute();
        $pj = $stP->get_result()->fetch_assoc();
        $stP->close();
        if (!$pj) throw new RuntimeException('Data peminjaman tidak ditemukan.');

        if ($pj['status'] === 'dipinjam') {
            $idBuku = (int)$pj['id_buku'];
            $stB = $conn->prepare("UPDATE buku SET tersedia = LEAST(stok, tersedia + 1), status = 'tersedia' WHERE id_buku = ?");
            $stB->bind_param('i', $idBuku);
            $stB->execute();
            $stB->close();
        }
        $stD = $conn->prepare("DELETE FROM peminjaman WHERE id_pinjam = ?");
        $stD->bind_param('i', $id_pinjam);
        $stD->execute();
        $stD->close();

        $conn->commit();
        echo json_encode(['ok' => true, 'message' => 'Transaksi peminjaman berhasil dihapus.']);
    } catch (Throwable $e) {
        $conn->rollback();
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 7. Simpan / Update Pustakawan (khusus admin_perpus / admin)
if ($act === 'save_pustakawan') {
    if (!$prp_is_admin) {
        echo json_encode(['ok' => false, 'error' => 'Akses ditolak. Hanya Admin Perpustakaan yang dapat mengelola petugas.']);
        exit;
    }
    $id       = (int)($_POST['id_pustakawan'] ?? 0);
    $nama     = trim((string)($_POST['nama'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $level    = ($_POST['level'] ?? 'pustakawan') === 'admin_perpus' ? 'admin_perpus' : 'pustakawan';

    if ($nama === '' || $username === '') {
        echo json_encode(['ok' => false, 'error' => 'Nama dan username wajib diisi.']);
        exit;
    }

    if ($id > 0) {
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $st = $conn->prepare("UPDATE pustakawan SET nama=?, username=?, password=?, level=? WHERE id_pustakawan=?");
            $st->bind_param('ssssi', $nama, $username, $hash, $level, $id);
        } else {
            $st = $conn->prepare("UPDATE pustakawan SET nama=?, username=?, level=? WHERE id_pustakawan=?");
            $st->bind_param('sssi', $nama, $username, $level, $id);
        }
        $ok = $st->execute();
        $err = $st->error;
        $st->close();
        echo json_encode($ok ? ['ok' => true, 'message' => 'Data petugas berhasil diperbarui.'] : ['ok' => false, 'error' => $err]);
        exit;
    }

    if (strlen($password) < 4) {
        echo json_encode(['ok' => false, 'error' => 'Password minimal 4 karakter untuk petugas baru.']);
        exit;
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $st = $conn->prepare("INSERT INTO pustakawan (nama, username, password, level) VALUES (?, ?, ?, ?)");
    $st->bind_param('ssss', $nama, $username, $hash, $level);
    $ok = $st->execute();
    $err = $st->error;
    $st->close();
    echo json_encode($ok ? ['ok' => true, 'message' => 'Petugas pustakawan baru berhasil ditambahkan.'] : ['ok' => false, 'error' => $err]);
    exit;
}

// 8. Hapus Pustakawan
if ($act === 'delete_pustakawan') {
    if (!$prp_is_admin) {
        echo json_encode(['ok' => false, 'error' => 'Akses ditolak.']);
        exit;
    }
    $id = (int)($_POST['id_pustakawan'] ?? 0);
    if ($id <= 0 || $id === $prp_id_pustakawan) {
        echo json_encode(['ok' => false, 'error' => 'Tidak dapat menghapus akun sendiri atau ID tidak valid.']);
        exit;
    }
    $st = $conn->prepare("DELETE FROM pustakawan WHERE id_pustakawan = ?");
    $st->bind_param('i', $id);
    $ok = $st->execute();
    $st->close();
    echo json_encode($ok ? ['ok' => true, 'message' => 'Petugas berhasil dihapus.'] : ['ok' => false, 'error' => 'Gagal menghapus petugas.']);
    exit;
}

// 9. Upload Flipbook baru oleh Pustakawan/Admin (otomatis approved)
if ($act === 'save_flipbook') {
    $judul      = trim((string)($_POST['judul'] ?? ''));
    $kategori   = trim((string)($_POST['kategori'] ?? 'Modul Ajar'));
    $pengarang  = trim((string)($_POST['pengarang'] ?? $prp_nama_user));
    $deskripsi  = trim((string)($_POST['deskripsi'] ?? ''));
    $jmlHal     = max(0, (int)($_POST['jumlah_halaman'] ?? 0));
    $allowDl    = !empty($_POST['allow_download']) ? 1 : 0;
    $coverData  = (string)($_POST['cover_data'] ?? '');

    if ($judul === '') {
        echo json_encode(['ok' => false, 'error' => 'Judul flipbook wajib diisi.']);
        exit;
    }
    $up = flipbook_save_uploads($_FILES['file_pdf'] ?? [], $coverData);
    if (!$up['ok']) {
        echo json_encode(['ok' => false, 'error' => $up['error'] ?? 'Gagal upload PDF.']);
        exit;
    }

    $role = $prp_is_admin ? 'admin' : 'pustakawan';
    $now  = date('Y-m-d H:i:s');
    $st = $conn->prepare("
        INSERT INTO perpus_flipbook
            (judul, kategori, pengarang, deskripsi, file_pdf, cover, jumlah_halaman, allow_download, status, created_by_role, created_by_id, created_by_name, approved_by, approved_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved', ?, ?, ?, ?, ?)
    ");
    $st->bind_param('ssssssiisisss', $judul, $kategori, $pengarang, $deskripsi, $up['file_pdf'], $up['cover'], $jmlHal, $allowDl, $role, $prp_id_pustakawan, $prp_nama_user, $prp_nama_user, $now);
    $ok = $st->execute();
    $err = $st->error;
    $st->close();
    echo json_encode($ok ? ['ok' => true, 'message' => 'Flipbook berhasil dipublikasikan ke ePerpus!'] : ['ok' => false, 'error' => $err]);
    exit;
}

// 10. Approve Flipbook kiriman Guru
if ($act === 'approve_flipbook') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'ID flipbook tidak valid.']);
        exit;
    }
    $now = date('Y-m-d H:i:s');
    $st = $conn->prepare("UPDATE perpus_flipbook SET status = 'approved', catatan_moderasi = NULL, approved_by = ?, approved_at = ? WHERE id = ?");
    $st->bind_param('ssi', $prp_nama_user, $now, $id);
    $ok = $st->execute();
    $st->close();
    echo json_encode($ok ? ['ok' => true, 'message' => 'Flipbook disetujui dan sekarang tampil di ePerpus siswa!'] : ['ok' => false, 'error' => 'Gagal menyetujui flipbook.']);
    exit;
}

// 11. Tolak / Kembalikan Flipbook kiriman Guru
if ($act === 'reject_flipbook') {
    $id      = (int)($_POST['id'] ?? 0);
    $catatan = trim((string)($_POST['catatan'] ?? 'Perlu revisi oleh guru.'));
    if ($id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'ID flipbook tidak valid.']);
        exit;
    }
    $st = $conn->prepare("UPDATE perpus_flipbook SET status = 'rejected', catatan_moderasi = ?, approved_by = ?, approved_at = NOW() WHERE id = ?");
    $st->bind_param('ssi', $catatan, $prp_nama_user, $id);
    $ok = $st->execute();
    $st->close();
    echo json_encode($ok ? ['ok' => true, 'message' => 'Flipbook ditandai ditolak dengan catatan untuk guru.'] : ['ok' => false, 'error' => 'Gagal memproses penolakan.']);
    exit;
}

// 12. Hapus Flipbook
if ($act === 'delete_flipbook') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['ok' => false, 'error' => 'ID flipbook tidak valid.']);
        exit;
    }
    if ($stG = $conn->prepare("SELECT file_pdf, cover FROM perpus_flipbook WHERE id = ? LIMIT 1")) {
        $stG->bind_param('i', $id);
        $stG->execute();
        $row = $stG->get_result()->fetch_assoc();
        $stG->close();
        if ($row) flipbook_delete_files($row);
    }
    $st = $conn->prepare("DELETE FROM perpus_flipbook WHERE id = ?");
    $st->bind_param('i', $id);
    $ok = $st->execute();
    $st->close();
    echo json_encode($ok ? ['ok' => true, 'message' => 'Flipbook berhasil dihapus.'] : ['ok' => false, 'error' => 'Gagal menghapus flipbook.']);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Aksi tidak dikenali.']);
exit;
