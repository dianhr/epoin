<?php
/**
 * Selective Modular Data Loader — Satgas Kedisiplinan SPA
 */
$sg_load_tabs = isset($sg_load_tabs) && is_array($sg_load_tabs) ? $sg_load_tabs : ['shell', $active_tab];
$needShell   = in_array('shell', $sg_load_tabs, true);
$needCatat   = in_array('catat', $sg_load_tabs, true);
$needRiwayat = in_array('riwayat', $sg_load_tabs, true);
$needAnggota = in_array('anggota', $sg_load_tabs, true);

// 1. KPI Ringkas (ringan)
$kpi_hari_ini = 0;
$kpi_total = 0;
$kpi_menunggu = 0;
$kpi_anggota_aktif = 0;

if ($needShell || $needCatat || $needRiwayat || $needAnggota) {
    $kpi_where = $is_manager ? '' : (' WHERE id_siswa_satgas = ' . (int)$id_siswa_login);
    $res_kpi = @$conn->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN tanggal = '" . $conn->real_escape_string($today) . "' AND status_verifikasi != 'dibatalkan' THEN 1 ELSE 0 END) AS hari_ini,
            SUM(CASE WHEN status_verifikasi = 'tercatat' THEN 1 ELSE 0 END) AS menunggu
        FROM satgas_pelanggaran{$kpi_where}
    ");
    if ($res_kpi && ($rk = $res_kpi->fetch_assoc())) {
        $kpi_total    = (int)($rk['total'] ?? 0);
        $kpi_hari_ini = (int)($rk['hari_ini'] ?? 0);
        $kpi_menunggu = (int)($rk['menunggu'] ?? 0);
    }
    if ($is_manager) {
        $res_ka = @$conn->query("SELECT COUNT(*) AS total FROM satgas_anggota WHERE status = 'aktif'");
        if ($res_ka && ($rka = $res_ka->fetch_assoc())) {
            $kpi_anggota_aktif = (int)($rka['total'] ?? 0);
        }
    }
}

// 2. Daftar Kelas & Master Jenis Pelanggaran (hanya saat tab Catat / Anggota)
$daftar_kelas = [];
if ($needCatat || $needAnggota) {
    if ($res_kls = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
        while ($r = $res_kls->fetch_assoc()) $daftar_kelas[] = $r;
    }
}

$master_poin = [];
if ($needCatat) {
    $master_poin = satgas_get_master_pelanggaran($conn);
}

// 3. Riwayat Pelanggaran (hanya saat tab Riwayat)
$riwayat_logs = [];
if ($needRiwayat) {
    $sql_logs = "
        SELECT sp.*, s.nama_siswa AS nama_pelanggar, s.nis AS nis_pelanggar, k.nama_kelas AS kelas_pelanggar
        FROM satgas_pelanggaran sp
        LEFT JOIN tb_siswa s ON s.id_siswa = sp.id_siswa_pelanggar
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    ";
    if (!$is_manager) {
        $sql_logs .= " WHERE sp.id_siswa_satgas = " . (int)$id_siswa_login;
    }
    $sql_logs .= " ORDER BY sp.tanggal DESC, sp.id_log DESC LIMIT 150";
    if ($res_logs = @$conn->query($sql_logs)) {
        while ($rl = $res_logs->fetch_assoc()) $riwayat_logs[] = $rl;
    }
}

// 4. Daftar Anggota Satgas (hanya saat tab Anggota & khusus manager)
$daftar_anggota = [];
if ($needAnggota && $is_manager) {
    $res_ag = @$conn->query("
        SELECT sa.*, s.nama_siswa, s.nis, k.nama_kelas, j.nama_jurusan,
               (SELECT COUNT(*) FROM satgas_pelanggaran sp WHERE sp.id_siswa_satgas = sa.id_siswa AND sp.status_verifikasi != 'dibatalkan') AS total_catat
        FROM satgas_anggota sa
        LEFT JOIN tb_siswa s ON s.id_siswa = sa.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
        ORDER BY sa.status ASC, k.nama_kelas ASC, s.nama_siswa ASC
    ");
    if ($res_ag) {
        while ($ra = $res_ag->fetch_assoc()) $daftar_anggota[] = $ra;
    }
}
