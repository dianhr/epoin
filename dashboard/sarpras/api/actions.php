<?php
/**
 * SPA CRUD Actions Endpoint — Dashboard Sarana & Prasarana (Sarpras)
 * Mengembalikan JSON { ok: bool, message: string, ... }
 * Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../../config/koneksi.php';
require_once __DIR__ . '/../../../includes/sarpras_db.php';
require_once __DIR__ . '/../../../includes/kbm_daring_compress.php';

sarpras_ensure_tables($conn);

if (!sarpras_is_authorized()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Akses ditolak.']);
    exit;
}

$act = trim((string)($_POST['action'] ?? ''));
$petugas = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Sarpras'));

function sp_json_out($ok, $msg, $extra = [])
{
    echo json_encode(array_merge(['ok' => (bool)$ok, 'message' => (string)$msg], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

// 1. RUANGAN
if ($act === 'save_ruangan') {
    $id = (int)($_POST['id'] ?? 0);
    $kode = strtoupper(trim((string)($_POST['kode_ruang'] ?? '')));
    $nama = trim((string)($_POST['nama_ruang'] ?? ''));
    $kat  = trim((string)($_POST['kategori'] ?? 'Kelas'));
    $jur  = trim((string)($_POST['jurusan'] ?? ''));
    $kap  = (int)($_POST['kapasitas'] ?? 36);
    $pj   = trim((string)($_POST['penanggung_jawab'] ?? ''));
    $kond = trim((string)($_POST['kondisi'] ?? 'Baik'));
    $ket  = trim((string)($_POST['keterangan'] ?? ''));

    if ($kode === '' || $nama === '') sp_json_out(false, 'Kode dan Nama Ruangan wajib diisi.');
    if (!in_array($kat, ['Kelas', 'Bengkel', 'Laboratorium', 'Kantor', 'Umum'], true)) $kat = 'Kelas';
    if (!in_array($kond, ['Baik', 'Rusak Ringan', 'Rusak Berat'], true)) $kond = 'Baik';

    if ($id > 0) {
        $st = $conn->prepare("UPDATE sarpras_ruangan SET kode_ruang=?, nama_ruang=?, kategori=?, jurusan=?, kapasitas=?, penanggung_jawab=?, kondisi=?, keterangan=? WHERE id=?");
        $st->bind_param('ssssisssi', $kode, $nama, $kat, $jur, $kap, $pj, $kond, $ket, $id);
    } else {
        $st = $conn->prepare("INSERT INTO sarpras_ruangan (kode_ruang, nama_ruang, kategori, jurusan, kapasitas, penanggung_jawab, kondisi, keterangan) VALUES (?,?,?,?,?,?,?,?)");
        $st->bind_param('ssssisss', $kode, $nama, $kat, $jur, $kap, $pj, $kond, $ket);
    }
    if (!$st || !$st->execute()) {
        sp_json_out(false, 'Gagal menyimpan ruangan (pastikan kode ruangan belum digunakan).');
    }
    $st->close();
    sp_json_out(true, 'Data ruangan berhasil disimpan.');
}

if ($act === 'delete_ruangan') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        @$conn->query("UPDATE sarpras_inventaris SET id_ruangan = NULL WHERE id_ruangan = " . $id);
        @$conn->query("DELETE FROM sarpras_ruangan WHERE id = " . $id);
    }
    sp_json_out(true, 'Data ruangan berhasil dihapus.');
}

// 2. INVENTARIS ASET
if ($act === 'save_inventaris') {
    $id    = (int)($_POST['id'] ?? 0);
    $kode  = strtoupper(trim((string)($_POST['kode_barang'] ?? '')));
    $nama  = trim((string)($_POST['nama_barang'] ?? ''));
    $kat   = trim((string)($_POST['kategori'] ?? 'Peralatan'));
    $idR   = (int)($_POST['id_ruangan'] ?? 0);
    $jml   = max(1, (int)($_POST['jumlah'] ?? 1));
    $sat   = trim((string)($_POST['satuan'] ?? 'Unit'));
    $kond  = trim((string)($_POST['kondisi'] ?? 'Baik'));
    $thn   = (int)($_POST['tahun_perolehan'] ?? date('Y'));
    $dana  = trim((string)($_POST['sumber_dana'] ?? 'BOS'));
    $harga = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['harga_satuan'] ?? '0')));
    $merk  = trim((string)($_POST['merk_spesifikasi'] ?? ''));
    $ket   = trim((string)($_POST['keterangan'] ?? ''));

    if ($kode === '') $kode = 'INV-' . date('ym') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    if ($nama === '') sp_json_out(false, 'Nama barang wajib diisi.');
    if (!in_array($kond, ['Baik', 'Rusak Ringan', 'Rusak Berat'], true)) $kond = 'Baik';

    if ($id > 0) {
        $st = $conn->prepare("UPDATE sarpras_inventaris SET kode_barang=?, nama_barang=?, kategori=?, id_ruangan=NULLIF(?,0), jumlah=?, satuan=?, kondisi=?, tahun_perolehan=?, sumber_dana=?, harga_satuan=?, merk_spesifikasi=?, keterangan=? WHERE id=?");
        $st->bind_param('sssiissisissi', $kode, $nama, $kat, $idR, $jml, $sat, $kond, $thn, $dana, $harga, $merk, $ket, $id);
    } else {
        $st = $conn->prepare("INSERT INTO sarpras_inventaris (kode_barang, nama_barang, kategori, id_ruangan, jumlah, satuan, kondisi, tahun_perolehan, sumber_dana, harga_satuan, merk_spesifikasi, keterangan) VALUES (?,?,?,NULLIF(?,0),?,?,?,?,?,?,?,?)");
        $st->bind_param('sssiissisiss', $kode, $nama, $kat, $idR, $jml, $sat, $kond, $thn, $dana, $harga, $merk, $ket);
    }
    if (!$st || !$st->execute()) {
        sp_json_out(false, 'Gagal menyimpan aset (pastikan kode barang unik).');
    }
    $st->close();
    sp_json_out(true, 'Data inventaris aset berhasil disimpan.');
}

if ($act === 'delete_inventaris') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) @$conn->query("DELETE FROM sarpras_inventaris WHERE id = " . $id);
    sp_json_out(true, 'Data inventaris berhasil dihapus.');
}

// 3. LAPORAN KERUSAKAN & TIKET PERAWATAN
if ($act === 'save_kerusakan') {
    $idR   = (int)($_POST['id_ruangan'] ?? 0);
    $idInv = (int)($_POST['id_inventaris'] ?? 0);
    $lok   = trim((string)($_POST['nama_lokasi'] ?? ''));
    $brg   = trim((string)($_POST['nama_barang_manual'] ?? ''));
    $desk  = trim((string)($_POST['deskripsi'] ?? ''));
    $prio  = trim((string)($_POST['prioritas'] ?? 'Sedang'));
    $tgl   = trim((string)($_POST['tanggal_lapor'] ?? date('Y-m-d')));

    if ($desk === '') sp_json_out(false, 'Deskripsi kerusakan wajib diisi.');
    if (!in_array($prio, ['Rendah', 'Sedang', 'Tinggi', 'Darurat'], true)) $prio = 'Sedang';

    $foto = null;
    if (!empty($_FILES['foto_bukti']['name']) && (int)($_FILES['foto_bukti']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = kbm_daring_save_uploaded_file($_FILES['foto_bukti'], __DIR__ . '/../../../uploads/sarpras_kerusakan', 'rusak');
        if ($up['ok']) $foto = $up['file_name'];
    }

    $tiket = 'TKT-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
    $role  = strtolower((string)($_SESSION['level'] ?? 'sarpras'));
    $st = $conn->prepare("
        INSERT INTO sarpras_kerusakan
            (kode_tiket, id_inventaris, id_ruangan, nama_lokasi, nama_barang_manual, deskripsi, prioritas, foto_bukti, pelapor_nama, pelapor_role, status, tanggal_lapor)
        VALUES (?, NULLIF(?,0), NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, 'dilaporkan', ?)
    ");
    $st->bind_param('siissssssss', $tiket, $idInv, $idR, $lok, $brg, $desk, $prio, $foto, $petugas, $role, $tgl);
    if (!$st->execute()) sp_json_out(false, 'Gagal membuat tiket kerusakan.');
    $st->close();
    sp_json_out(true, 'Tiket kerusakan ' . $tiket . ' berhasil dibuat.');
}

if ($act === 'update_kerusakan_status') {
    $id    = (int)($_POST['id'] ?? 0);
    $stVal = trim((string)($_POST['status'] ?? 'dicek'));
    $cat   = trim((string)($_POST['catatan_sarpras'] ?? ''));
    $tek   = trim((string)($_POST['teknisi'] ?? ''));
    $biaya = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['biaya_perbaikan'] ?? '0')));

    if ($id <= 0 || !in_array($stVal, ['dilaporkan', 'dicek', 'perbaikan', 'selesai'], true)) {
        sp_json_out(false, 'Status tidak valid.');
    }
    $tglSel = ($stVal === 'selesai') ? date('Y-m-d') : null;
    $st = $conn->prepare("UPDATE sarpras_kerusakan SET status=?, catatan_sarpras=?, teknisi=?, biaya_perbaikan=?, tanggal_selesai=? WHERE id=?");
    $st->bind_param('sssisi', $stVal, $cat, $tek, $biaya, $tglSel, $id);
    $st->execute();
    $st->close();
    sp_json_out(true, 'Status tiket perbaikan berhasil diperbarui.');
}

if ($act === 'delete_kerusakan') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) @$conn->query("DELETE FROM sarpras_kerusakan WHERE id = " . $id);
    sp_json_out(true, 'Tiket kerusakan berhasil dihapus.');
}

// 4. PEMINJAMAN ALAT / RUANGAN
if ($act === 'save_peminjaman') {
    $idInv = (int)($_POST['id_inventaris'] ?? 0);
    $idR   = (int)($_POST['id_ruangan'] ?? 0);
    $item  = trim((string)($_POST['nama_item'] ?? ''));
    $jml   = max(1, (int)($_POST['jumlah'] ?? 1));
    $nama  = trim((string)($_POST['peminjam_nama'] ?? ''));
    $unit  = trim((string)($_POST['peminjam_unit'] ?? ''));
    $tglP  = trim((string)($_POST['tanggal_pinjam'] ?? date('Y-m-d')));
    $tglB  = trim((string)($_POST['batas_kembali'] ?? date('Y-m-d')));
    $ket   = trim((string)($_POST['keterangan'] ?? ''));

    if ($item === '' && $idInv > 0) {
        if ($r = @$conn->query("SELECT nama_barang FROM sarpras_inventaris WHERE id = " . $idInv . " LIMIT 1")) {
            if ($w = $r->fetch_assoc()) $item = (string)$w['nama_barang'];
        }
    }
    if ($item === '' || $nama === '') sp_json_out(false, 'Nama barang/ruangan dan nama peminjam wajib diisi.');

    $st = $conn->prepare("INSERT INTO sarpras_peminjaman (id_inventaris, id_ruangan, nama_item, jumlah, peminjam_nama, peminjam_unit, tanggal_pinjam, batas_kembali, status, keterangan) VALUES (NULLIF(?,0), NULLIF(?,0), ?, ?, ?, ?, ?, ?, 'dipinjam', ?)");
    $st->bind_param('iisisssss', $idInv, $idR, $item, $jml, $nama, $unit, $tglP, $tglB, $ket);
    $st->execute();
    $st->close();
    sp_json_out(true, 'Data peminjaman berhasil dicatat.');
}

if ($act === 'kembalikan_peminjaman') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $today = date('Y-m-d');
        $st = $conn->prepare("UPDATE sarpras_peminjaman SET status='dikembalikan', tanggal_kembali=? WHERE id=?");
        $st->bind_param('si', $today, $id);
        $st->execute();
        $st->close();
    }
    sp_json_out(true, 'Barang/ruangan ditandai sudah dikembalikan.');
}

if ($act === 'delete_peminjaman') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) @$conn->query("DELETE FROM sarpras_peminjaman WHERE id = " . $id);
    sp_json_out(true, 'Riwayat peminjaman berhasil dihapus.');
}

// 5. BAHAN HABIS PAKAI (BHP) & USULAN PENGADAAN
if ($act === 'save_bhp') {
    $id   = (int)($_POST['id'] ?? 0);
    $kode = strtoupper(trim((string)($_POST['kode_bhp'] ?? '')));
    $nama = trim((string)($_POST['nama_bahan'] ?? ''));
    $kat  = trim((string)($_POST['kategori'] ?? 'Bahan Praktik'));
    $stok = max(0, (int)($_POST['stok'] ?? 0));
    $min  = max(0, (int)($_POST['stok_minimum'] ?? 5));
    $sat  = trim((string)($_POST['satuan'] ?? 'Pcs'));
    $lok  = trim((string)($_POST['lokasi_simpan'] ?? ''));

    if ($kode === '') $kode = 'BHP-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    if ($nama === '') sp_json_out(false, 'Nama bahan wajib diisi.');

    if ($id > 0) {
        $st = $conn->prepare("UPDATE sarpras_bhp SET kode_bhp=?, nama_bahan=?, kategori=?, stok=?, stok_minimum=?, satuan=?, lokasi_simpan=?, updated_by=? WHERE id=?");
        $st->bind_param('sssiisssi', $kode, $nama, $kat, $stok, $min, $sat, $lok, $petugas, $id);
    } else {
        $st = $conn->prepare("INSERT INTO sarpras_bhp (kode_bhp, nama_bahan, kategori, stok, stok_minimum, satuan, lokasi_simpan, updated_by) VALUES (?,?,?,?,?,?,?,?)");
        $st->bind_param('sssiisss', $kode, $nama, $kat, $stok, $min, $sat, $lok, $petugas);
    }
    if (!$st || !$st->execute()) sp_json_out(false, 'Gagal menyimpan data BHP.');
    $st->close();
    sp_json_out(true, 'Data Bahan Habis Pakai berhasil disimpan.');
}

if ($act === 'adjust_bhp_stok') {
    $id = (int)($_POST['id'] ?? 0);
    $delta = (int)($_POST['delta'] ?? 0);
    if ($id > 0 && $delta !== 0) {
        $st = $conn->prepare("UPDATE sarpras_bhp SET stok = GREATEST(0, stok + ?), updated_by = ? WHERE id = ?");
        $st->bind_param('isi', $delta, $petugas, $id);
        $st->execute();
        $st->close();
    }
    sp_json_out(true, 'Stok BHP berhasil diperbarui.');
}

if ($act === 'delete_bhp') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) @$conn->query("DELETE FROM sarpras_bhp WHERE id = " . $id);
    sp_json_out(true, 'Data BHP berhasil dihapus.');
}

if ($act === 'save_pengadaan') {
    $judul = trim((string)($_POST['judul_usulan'] ?? ''));
    $kat   = trim((string)($_POST['kategori'] ?? 'Aset'));
    $unit  = trim((string)($_POST['unit_pengaju'] ?? ''));
    $jml   = max(1, (int)($_POST['jumlah'] ?? 1));
    $sat   = trim((string)($_POST['satuan'] ?? 'Unit'));
    $biaya = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['estimasi_biaya'] ?? '0')));
    $dana  = trim((string)($_POST['sumber_dana_rencana'] ?? 'BOS'));
    $urg   = trim((string)($_POST['urgensi'] ?? 'Normal'));
    $alas  = trim((string)($_POST['alasan'] ?? ''));
    $tgl   = trim((string)($_POST['tanggal_usulan'] ?? date('Y-m-d')));

    if ($judul === '') sp_json_out(false, 'Judul usulan pengadaan wajib diisi.');
    if (!in_array($kat, ['Aset', 'BHP', 'Perbaikan'], true)) $kat = 'Aset';
    if (!in_array($urg, ['Normal', 'Penting', 'Mendesak'], true)) $urg = 'Normal';

    $st = $conn->prepare("INSERT INTO sarpras_pengadaan (judul_usulan, kategori, unit_pengaju, jumlah, satuan, estimasi_biaya, sumber_dana_rencana, urgensi, alasan, status, tanggal_usulan) VALUES (?,?,?,?,?,?,?,?,?,'diajukan',?)");
    $st->bind_param('sssisiisss', $judul, $kat, $unit, $jml, $sat, $biaya, $dana, $urg, $alas, $tgl);
    $st->execute();
    $st->close();
    sp_json_out(true, 'Usulan pengadaan berhasil dicatat.');
}

if ($act === 'update_pengadaan_status') {
    $id = (int)($_POST['id'] ?? 0);
    $stVal = trim((string)($_POST['status'] ?? 'diajukan'));
    $cat = trim((string)($_POST['catatan_sarpras'] ?? ''));
    if ($id <= 0 || !in_array($stVal, ['diajukan', 'disetujui', 'terealisasi', 'ditolak'], true)) {
        sp_json_out(false, 'Status usulan tidak valid.');
    }
    $st = $conn->prepare("UPDATE sarpras_pengadaan SET status=?, catatan_sarpras=? WHERE id=?");
    $st->bind_param('ssi', $stVal, $cat, $id);
    $st->execute();
    $st->close();
    sp_json_out(true, 'Status usulan pengadaan diperbarui.');
}

if ($act === 'delete_pengadaan') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) @$conn->query("DELETE FROM sarpras_pengadaan WHERE id = " . $id);
    sp_json_out(true, 'Usulan pengadaan berhasil dihapus.');
}

// 6. MUTASI & PENGHAPUSAN ASET
if ($act === 'save_mutasi') {
    $idInv  = (int)($_POST['id_inventaris'] ?? 0);
    $jenis  = ($_POST['jenis'] ?? '') === 'penghapusan' ? 'penghapusan' : 'mutasi';
    $idTuj  = (int)($_POST['id_ruang_tujuan'] ?? 0);
    $jml    = max(1, (int)($_POST['jumlah'] ?? 1));
    $alasan = trim((string)($_POST['alasan'] ?? ''));
    $noBa   = trim((string)($_POST['nomor_ba'] ?? ''));
    $tgl    = trim((string)($_POST['tanggal'] ?? date('Y-m-d')));

    if ($idInv <= 0) sp_json_out(false, 'Pilih aset inventaris terlebih dahulu.');
    if ($jenis === 'mutasi' && $idTuj <= 0) sp_json_out(false, 'Pilih ruangan tujuan mutasi.');

    $idAsal = 0;
    if ($r = @$conn->query("SELECT id_ruangan FROM sarpras_inventaris WHERE id = " . $idInv . " LIMIT 1")) {
        if ($w = $r->fetch_assoc()) $idAsal = (int)($w['id_ruangan'] ?? 0);
    }

    $st = $conn->prepare("INSERT INTO sarpras_mutasi (id_inventaris, jenis, id_ruang_asal, id_ruang_tujuan, jumlah, alasan, nomor_ba, tanggal, petugas) VALUES (?, ?, NULLIF(?,0), NULLIF(?,0), ?, ?, ?, ?, ?)");
    $st->bind_param('isiiissss', $idInv, $jenis, $idAsal, $idTuj, $jml, $alasan, $noBa, $tgl, $petugas);
    if (!$st->execute()) sp_json_out(false, 'Gagal mencatat mutasi/penghapusan.');
    $st->close();

    if ($jenis === 'mutasi') {
        $stU = $conn->prepare("UPDATE sarpras_inventaris SET id_ruangan = ? WHERE id = ?");
        $stU->bind_param('ii', $idTuj, $idInv);
        $stU->execute();
        $stU->close();
        sp_json_out(true, 'Mutasi aset berhasil dicatat & lokasi ruangan diperbarui.');
    } else {
        @$conn->query("UPDATE sarpras_inventaris SET status_aset = 'Dihapuskan', kondisi = 'Rusak Berat' WHERE id = " . $idInv);
        sp_json_out(true, 'Berita acara penghapusan aset berhasil dicatat.');
    }
}

sp_json_out(false, 'Aksi tidak dikenali.');
