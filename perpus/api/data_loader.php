<?php
/**
 * Selective Modular Data Loader — Perpustakaan SPA
 */
$prp_load_tabs = isset($prp_load_tabs) && is_array($prp_load_tabs) ? $prp_load_tabs : ['shell', $active_tab];
$needShell  = in_array('shell', $prp_load_tabs, true);
$needBer    = in_array('beranda', $prp_load_tabs, true);
$needBuku   = in_array('buku', $prp_load_tabs, true);
$needFlip   = in_array('flipbook', $prp_load_tabs, true);
$needPinjam = in_array('peminjaman', $prp_load_tabs, true);
$needKemb   = in_array('pengembalian', $prp_load_tabs, true);
$needLap    = in_array('laporan', $prp_load_tabs, true);
$needPst    = in_array('pustakawan', $prp_load_tabs, true);

// 1. KPI Ringkas (sangat ringan)
$prp_stat = [
    'total_judul'    => 0,
    'total_eksemplar'=> 0,
    'buku_tersedia'  => 0,
    'sedang_dipinjam'=> 0,
    'terlambat'      => 0,
    'total_transaksi'=> 0,
    'flipbook_total' => 0,
    'flipbook_pending'=> 0,
];
if ($needShell || $needBer || $needBuku || $needFlip || $needPinjam || $needKemb) {
    if ($r = @$conn->query("SELECT COUNT(*) AS jdl, COALESCE(SUM(stok),0) AS stk, COALESCE(SUM(tersedia),0) AS tsd FROM buku")) {
        $rw = $r->fetch_assoc();
        $prp_stat['total_judul']     = (int)($rw['jdl'] ?? 0);
        $prp_stat['total_eksemplar'] = (int)($rw['stk'] ?? 0);
        $prp_stat['buku_tersedia']   = (int)($rw['tsd'] ?? 0);
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS tot, SUM(status='dipinjam') AS akt, SUM(status='dipinjam' AND tanggal_kembali IS NOT NULL AND tanggal_kembali < CURDATE()) AS telat FROM peminjaman")) {
        $rw = $r->fetch_assoc();
        $prp_stat['total_transaksi'] = (int)($rw['tot'] ?? 0);
        $prp_stat['sedang_dipinjam'] = (int)($rw['akt'] ?? 0);
        $prp_stat['terlambat']       = (int)($rw['telat'] ?? 0);
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS tot, SUM(status='pending') AS pnd FROM perpus_flipbook")) {
        $rw = $r->fetch_assoc();
        $prp_stat['flipbook_total']   = (int)($rw['tot'] ?? 0);
        $prp_stat['flipbook_pending'] = (int)($rw['pnd'] ?? 0);
    }
}

// 2. Data Beranda (Transaksi terbaru + Buku terpopuler)
$prp_recent_pinjam = [];
$prp_top_buku = [];
if ($needBer) {
    if ($r = @$conn->query("
        SELECT p.id_pinjam, p.tanggal_pinjam, p.tanggal_kembali, p.status,
               s.nama_siswa, s.nis, COALESCE(k.nama_kelas, '-') AS nama_kelas,
               b.judul AS judul_buku, b.kode_buku
        FROM peminjaman p
        LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN buku b ON b.id_buku = p.id_buku
        ORDER BY p.id_pinjam DESC
        LIMIT 8
    ")) {
        while ($w = $r->fetch_assoc()) $prp_recent_pinjam[] = $w;
    }
    if ($r = @$conn->query("
        SELECT b.id_buku, b.kode_buku, b.judul, b.pengarang, b.tersedia, b.stok, COUNT(p.id_pinjam) AS jml_pinjam
        FROM buku b
        LEFT JOIN peminjaman p ON p.id_buku = b.id_buku
        GROUP BY b.id_buku
        ORDER BY jml_pinjam DESC, b.id_buku DESC
        LIMIT 5
    ")) {
        while ($w = $r->fetch_assoc()) $prp_top_buku[] = $w;
    }
}

// 3. Daftar Buku (untuk tab Buku & dropdown Modal Peminjaman)
$prp_buku_list = [];
$prp_buku_tersedia_opts = [];
if ($needShell || $needBuku || $needPinjam) {
    if ($r = @$conn->query("SELECT * FROM buku ORDER BY id_buku DESC")) {
        while ($w = $r->fetch_assoc()) {
            $prp_buku_list[] = $w;
            if ((int)($w['tersedia'] ?? 0) > 0 && ($w['status'] ?? 'tersedia') !== 'rusak' && ($w['status'] ?? 'tersedia') !== 'hilang') {
                $prp_buku_tersedia_opts[] = $w;
            }
        }
    }
}

// 4. Daftar Peminjaman (semua transaksi)
$prp_pinjam_list = [];
if ($needPinjam) {
    if ($r = @$conn->query("
        SELECT p.*, s.nama_siswa, s.nis, COALESCE(k.nama_kelas, '-') AS nama_kelas,
               b.judul AS judul_buku, b.kode_buku,
               COALESCE(pt.nama, 'Admin') AS nama_petugas
        FROM peminjaman p
        LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN buku b ON b.id_buku = p.id_buku
        LEFT JOIN pustakawan pt ON pt.id_pustakawan = p.id_pustakawan
        ORDER BY (p.status = 'dipinjam') DESC, p.id_pinjam DESC
        LIMIT 300
    ")) {
        while ($w = $r->fetch_assoc()) $prp_pinjam_list[] = $w;
    }
}

// 5. Daftar Pengembalian (hanya yang sedang dipinjam)
$prp_aktif_pinjam = [];
if ($needKemb) {
    if ($r = @$conn->query("
        SELECT p.*, s.nama_siswa, s.nis, COALESCE(k.nama_kelas, '-') AS nama_kelas,
               b.judul AS judul_buku, b.kode_buku, b.lokasi_rak
        FROM peminjaman p
        LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN buku b ON b.id_buku = p.id_buku
        WHERE p.status = 'dipinjam'
        ORDER BY p.tanggal_kembali ASC, p.id_pinjam DESC
    ")) {
        while ($w = $r->fetch_assoc()) $prp_aktif_pinjam[] = $w;
    }
}

// 6. Laporan Sirkulasi (filter tanggal & status)
$prp_lap_dari   = trim((string)($_GET['dari'] ?? date('Y-m-01')));
$prp_lap_sampai = trim((string)($_GET['sampai'] ?? date('Y-m-d')));
$prp_lap_status = trim((string)($_GET['status'] ?? 'semua'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $prp_lap_dari)) $prp_lap_dari = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $prp_lap_sampai)) $prp_lap_sampai = date('Y-m-d');
$prp_lap_rows = [];
if ($needLap) {
    $sqlLap = "
        SELECT p.*, s.nama_siswa, s.nis, COALESCE(k.nama_kelas, '-') AS nama_kelas,
               b.judul AS judul_buku, b.kode_buku
        FROM peminjaman p
        LEFT JOIN tb_siswa s ON s.id_siswa = p.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN buku b ON b.id_buku = p.id_buku
        WHERE p.tanggal_pinjam BETWEEN ? AND ?
    ";
    if (in_array($prp_lap_status, ['dipinjam', 'dikembalikan'], true)) {
        $sqlLap .= " AND p.status = ?";
    }
    $sqlLap .= " ORDER BY p.tanggal_pinjam DESC, p.id_pinjam DESC";

    if ($stL = $conn->prepare($sqlLap)) {
        if (in_array($prp_lap_status, ['dipinjam', 'dikembalikan'], true)) {
            $stL->bind_param('sss', $prp_lap_dari, $prp_lap_sampai, $prp_lap_status);
        } else {
            $stL->bind_param('ss', $prp_lap_dari, $prp_lap_sampai);
        }
        if ($stL->execute()) {
            $resL = $stL->get_result();
            while ($w = $resL->fetch_assoc()) $prp_lap_rows[] = $w;
        }
        $stL->close();
    }
}

// 7. Manajemen Petugas / Pustakawan
$prp_pustakawan_list = [];
if ($needPst && $prp_is_admin) {
    if ($r = @$conn->query("SELECT id_pustakawan, nama, username, level, created_at FROM pustakawan ORDER BY id_pustakawan ASC")) {
        while ($w = $r->fetch_assoc()) $prp_pustakawan_list[] = $w;
    }
}

// 8. Daftar Flipbook Digital (termasuk pengajuan guru yang menunggu approve)
$prp_flipbook_list = [];
if ($needFlip) {
    if ($r = @$conn->query("SELECT * FROM perpus_flipbook ORDER BY (status = 'pending') DESC, id DESC")) {
        while ($w = $r->fetch_assoc()) $prp_flipbook_list[] = $w;
    }
}
