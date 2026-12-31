<?php
/**
 * Data Loader Modular untuk Dashboard Wakasek Kesiswaan (SPA).
 * Hanya menjalankan query sesuai $ks_load_tabs agar initial load cepat & ringan.
 */
$ks_need = static function (array $tabs) use ($ks_load_tabs): bool {
    if (!isset($ks_load_tabs) || !is_array($ks_load_tabs)) return true;
    return !empty(array_intersect($tabs, $ks_load_tabs));
};

$today = date('Y-m-d');
$tgl_guru = isset($tgl_guru) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$tgl_guru)
    ? (string)$tgl_guru
    : (isset($_GET['tgl_guru']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['tgl_guru']) ? (string)$_GET['tgl_guru'] : $today);
$tgl_siswa = isset($tgl_siswa) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$tgl_siswa)
    ? (string)$tgl_siswa
    : (isset($_GET['tgl_siswa']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['tgl_siswa']) ? (string)$_GET['tgl_siswa'] : $today);
$filter_kelas_siswa = isset($filter_kelas_siswa)
    ? (int)$filter_kelas_siswa
    : (isset($_GET['kelas_siswa']) ? (int)$_GET['kelas_siswa'] : 0);
$selected_ekstra_id = isset($selected_ekstra_id)
    ? (int)$selected_ekstra_id
    : (isset($_GET['id_ekstra']) ? (int)$_GET['id_ekstra'] : 0);

// Default shell KPI counters
$stat_guru  = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'lainnya' => 0, 'total' => 0];
$stat_siswa = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alfa' => 0, 'total' => 0, 'persen' => 0];
$cnt_osis = 0; $cnt_mpk = 0; $cnt_satgas = 0;
$kegiatan_aktif_count = 0; $cnt_kegiatan_total = 0;
$jumlah_jp_aktif = 0; $cnt_ekstra = 0; $cnt_saran_baru = 0;

// =================================================================
// 0. SHELL KPI COUNTERS (RINGAN, TANPA FETCH DETAIL BARIS)
// =================================================================
if ($ks_need(['shell'])) {
    if ($stG = @$conn->prepare("
        SELECT
            SUM(CASE WHEN LOWER(TRIM(status_kehadiran)) = 'hadir' THEN 1 ELSE 0 END) AS hadir,
            SUM(CASE WHEN LOWER(TRIM(status_kehadiran)) = 'izin' THEN 1 ELSE 0 END) AS izin,
            SUM(CASE WHEN LOWER(TRIM(status_kehadiran)) = 'sakit' THEN 1 ELSE 0 END) AS sakit,
            COUNT(*) AS total
        FROM absensi_guru WHERE tanggal = ?
    ")) {
        $stG->bind_param('s', $tgl_guru);
        if ($stG->execute() && ($r = $stG->get_result()->fetch_assoc())) {
            $stat_guru['hadir']   = (int)($r['hadir'] ?? 0);
            $stat_guru['izin']    = (int)($r['izin'] ?? 0);
            $stat_guru['sakit']   = (int)($r['sakit'] ?? 0);
            $stat_guru['total']   = (int)($r['total'] ?? 0);
            $stat_guru['lainnya'] = max(0, $stat_guru['total'] - $stat_guru['hadir'] - $stat_guru['izin'] - $stat_guru['sakit']);
        }
        $stG->close();
    }

    if ($stS = @$conn->prepare("
        SELECT
            SUM(CASE WHEN LOWER(status) = 'hadir' THEN 1 ELSE 0 END) AS hadir,
            SUM(CASE WHEN LOWER(status) = 'izin' THEN 1 ELSE 0 END) AS izin,
            SUM(CASE WHEN LOWER(status) = 'sakit' THEN 1 ELSE 0 END) AS sakit,
            SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') THEN 1 ELSE 0 END) AS alfa,
            COUNT(*) AS total
        FROM absensi WHERE tanggal = ?
    ")) {
        $stS->bind_param('s', $tgl_siswa);
        if ($stS->execute() && ($r = $stS->get_result()->fetch_assoc())) {
            $stat_siswa['hadir']  = (int)($r['hadir'] ?? 0);
            $stat_siswa['izin']   = (int)($r['izin'] ?? 0);
            $stat_siswa['sakit']  = (int)($r['sakit'] ?? 0);
            $stat_siswa['alfa']   = (int)($r['alfa'] ?? 0);
            $stat_siswa['total']  = (int)($r['total'] ?? 0);
            $stat_siswa['persen'] = $stat_siswa['total'] > 0 ? round(($stat_siswa['hadir'] / $stat_siswa['total']) * 100, 1) : 0;
        }
        $stS->close();
    }

    if ($r = @$conn->query("SELECT SUM(organisasi='osis') AS osis, SUM(organisasi='mpk') AS mpk FROM kesiswaan_pengurus")) {
        if ($row = $r->fetch_assoc()) {
            $cnt_osis = (int)($row['osis'] ?? 0);
            $cnt_mpk  = (int)($row['mpk'] ?? 0);
        }
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS c FROM satgas_anggota")) {
        $cnt_satgas = (int)($r->fetch_assoc()['c'] ?? 0);
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS tot, SUM(status IN ('direncanakan','berlangsung')) AS aktif FROM kesiswaan_kegiatan")) {
        if ($row = $r->fetch_assoc()) {
            $cnt_kegiatan_total   = (int)($row['tot'] ?? 0);
            $kegiatan_aktif_count = (int)($row['aktif'] ?? 0);
        }
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS c FROM kesiswaan_jenis_pelanggaran WHERE status = 'aktif'")) {
        $jumlah_jp_aktif = (int)($r->fetch_assoc()['c'] ?? 0);
    }
    if ($r = @$conn->query("SELECT COUNT(*) AS c FROM tb_ekstrakurikuler")) {
        $cnt_ekstra = (int)($r->fetch_assoc()['c'] ?? 0);
    }
    require_once dirname(__DIR__, 3) . '/includes/bk_kotak_saran_db.php';
    bk_kotak_saran_ensure_tables($conn);
    $cnt_saran_baru = bk_saran_count_unit_new($conn, 'kesiswaan');
}

// =================================================================
// 1. TAB KEHADIRAN GURU
// =================================================================
$kehadiran_guru = [];
if ($ks_need(['guru'])) {
    $stat_guru = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'lainnya' => 0, 'total' => 0];
    $st_g = @$conn->prepare("
        SELECT ag.*, g.nama_guru, g.nip, k.nama_kelas, m.nama_mapel
        FROM absensi_guru ag
        LEFT JOIN guru g ON g.id_guru = ag.id_guru
        LEFT JOIN tb_kelas k ON k.id_kelas = ag.id_kelas
        LEFT JOIN mapel m ON m.id_mapel = ag.id_mapel
        WHERE ag.tanggal = ?
        ORDER BY ag.jam_mulai ASC, g.nama_guru ASC
    ");
    if ($st_g) {
        $st_g->bind_param('s', $tgl_guru);
        if ($st_g->execute()) {
            $res_g = $st_g->get_result();
            while ($rg = $res_g->fetch_assoc()) {
                $kehadiran_guru[] = $rg;
                $stat_guru['total']++;
                $st_low = strtolower(trim((string)($rg['status_kehadiran'] ?? '')));
                if ($st_low === 'hadir') $stat_guru['hadir']++;
                elseif ($st_low === 'izin') $stat_guru['izin']++;
                elseif ($st_low === 'sakit') $stat_guru['sakit']++;
                else $stat_guru['lainnya']++;
            }
        }
        $st_g->close();
    }
}

// =================================================================
// 2. TAB KEHADIRAN SISWA
// =================================================================
$daftar_kelas = [];
$rekap_kelas_siswa = [];
$siswa_tidak_hadir = [];
if ($ks_need(['siswa'])) {
    $res_k = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
    if ($res_k) {
        while ($rk = $res_k->fetch_assoc()) $daftar_kelas[] = $rk;
    }

    $stat_siswa = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alfa' => 0, 'total' => 0, 'persen' => 0];
    $sql_rk = "
        SELECT k.id_kelas, k.nama_kelas,
               SUM(CASE WHEN LOWER(a.status) = 'hadir' THEN 1 ELSE 0 END) AS hadir,
               SUM(CASE WHEN LOWER(a.status) = 'izin' THEN 1 ELSE 0 END) AS izin,
               SUM(CASE WHEN LOWER(a.status) = 'sakit' THEN 1 ELSE 0 END) AS sakit,
               SUM(CASE WHEN LOWER(a.status) IN ('alfa','alpa') THEN 1 ELSE 0 END) AS alfa,
               COUNT(a.id_siswa) AS total
        FROM tb_kelas k
        LEFT JOIN tb_siswa s ON s.id_kelas = k.id_kelas
        LEFT JOIN absensi a ON a.id_siswa = s.id_siswa AND a.tanggal = ?
    ";
    if ($filter_kelas_siswa > 0) {
        $sql_rk .= " WHERE k.id_kelas = " . (int)$filter_kelas_siswa;
    }
    $sql_rk .= " GROUP BY k.id_kelas, k.nama_kelas ORDER BY k.nama_kelas ASC";

    $st_rk = $conn->prepare($sql_rk);
    if ($st_rk) {
        $st_rk->bind_param('s', $tgl_siswa);
        if ($st_rk->execute()) {
            $res_rk = $st_rk->get_result();
            while ($row = $res_rk->fetch_assoc()) {
                $rekap_kelas_siswa[] = $row;
                $stat_siswa['hadir'] += (int)$row['hadir'];
                $stat_siswa['izin']  += (int)$row['izin'];
                $stat_siswa['sakit'] += (int)$row['sakit'];
                $stat_siswa['alfa']  += (int)$row['alfa'];
                $stat_siswa['total'] += (int)$row['total'];
            }
        }
        $st_rk->close();
    }
    $stat_siswa['persen'] = $stat_siswa['total'] > 0
        ? round(($stat_siswa['hadir'] / $stat_siswa['total']) * 100, 1)
        : 0;

    $sql_th = "
        SELECT a.tanggal, a.status, s.nama_siswa, s.nis, k.nama_kelas
        FROM absensi a
        INNER JOIN tb_siswa s ON s.id_siswa = a.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        WHERE a.tanggal = ? AND LOWER(a.status) != 'hadir'
    ";
    if ($filter_kelas_siswa > 0) {
        $sql_th .= " AND s.id_kelas = " . (int)$filter_kelas_siswa;
    }
    $sql_th .= " ORDER BY k.nama_kelas ASC, s.nama_siswa ASC LIMIT 120";
    $st_th = $conn->prepare($sql_th);
    if ($st_th) {
        $st_th->bind_param('s', $tgl_siswa);
        if ($st_th->execute()) {
            $res_th = $st_th->get_result();
            while ($rth = $res_th->fetch_assoc()) $siswa_tidak_hadir[] = $rth;
        }
        $st_th->close();
    }
}

// =================================================================
// 3 & 4. TAB OSIS & MPK
// =================================================================
$pengurus_osis = [];
$pengurus_mpk = [];
if ($ks_need(['osis', 'mpk'])) {
    $orgFilter = '';
    if ($ks_need(['osis']) && !$ks_need(['mpk'])) $orgFilter = "WHERE kp.organisasi = 'osis'";
    elseif ($ks_need(['mpk']) && !$ks_need(['osis'])) $orgFilter = "WHERE kp.organisasi = 'mpk'";

    $res_org = $conn->query("
        SELECT kp.*, s.nama_siswa, s.nis, k.nama_kelas, j.nama_jurusan
        FROM kesiswaan_pengurus kp
        LEFT JOIN tb_siswa s ON s.id_siswa = kp.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
        {$orgFilter}
        ORDER BY kp.status ASC, kp.id_pengurus DESC
    ");
    if ($res_org) {
        while ($ro = $res_org->fetch_assoc()) {
            if ($ro['organisasi'] === 'osis') $pengurus_osis[] = $ro;
            elseif ($ro['organisasi'] === 'mpk') $pengurus_mpk[] = $ro;
        }
    }
}

// =================================================================
// 5. TAB SATGAS
// =================================================================
$anggota_satgas = [];
$log_satgas_terbaru = [];
if ($ks_need(['satgas'])) {
    $res_sg = $conn->query("
        SELECT sa.*, s.nama_siswa, s.nis, k.nama_kelas,
               (SELECT COUNT(*) FROM satgas_pelanggaran sp WHERE sp.id_siswa_satgas = sa.id_siswa AND sp.status_verifikasi != 'dibatalkan') AS total_catat
        FROM satgas_anggota sa
        LEFT JOIN tb_siswa s ON s.id_siswa = sa.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        ORDER BY sa.status ASC, k.nama_kelas ASC, s.nama_siswa ASC
    ");
    if ($res_sg) {
        while ($rsg = $res_sg->fetch_assoc()) $anggota_satgas[] = $rsg;
    }

    $res_lsg = $conn->query("
        SELECT sp.*, s.nama_siswa AS nama_pelanggar, k.nama_kelas AS kelas_pelanggar
        FROM satgas_pelanggaran sp
        LEFT JOIN tb_siswa s ON s.id_siswa = sp.id_siswa_pelanggar
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
        ORDER BY sp.tanggal DESC, sp.id_log DESC
        LIMIT 15
    ");
    if ($res_lsg) {
        while ($rls = $res_lsg->fetch_assoc()) $log_satgas_terbaru[] = $rls;
    }
}

// =================================================================
// 6. TAB KEGIATAN KESISWAAN
// =================================================================
$daftar_kegiatan = [];
if ($ks_need(['kegiatan'])) {
    $res_keg = $conn->query("SELECT * FROM kesiswaan_kegiatan ORDER BY tanggal_mulai DESC, id_kegiatan DESC LIMIT 150");
    if ($res_keg) {
        while ($rkeg = $res_keg->fetch_assoc()) $daftar_kegiatan[] = $rkeg;
    }
}

// =================================================================
// 7. TAB JENIS & BOBOT PELANGGARAN
// =================================================================
$daftar_jenis_pelanggaran = [];
if ($ks_need(['pelanggaran'])) {
    $res_jp = $conn->query("SELECT * FROM kesiswaan_jenis_pelanggaran ORDER BY status ASC, kategori ASC, bobot ASC, nama_pelanggaran ASC");
    if ($res_jp) {
        $jumlah_jp_aktif = 0;
        while ($rjp = $res_jp->fetch_assoc()) {
            $daftar_jenis_pelanggaran[] = $rjp;
            if ($rjp['status'] === 'aktif') $jumlah_jp_aktif++;
        }
    }
}

// =================================================================
// 8. TAB MANAJEMEN EKSTRAKURIKULER
// =================================================================
$daftar_guru_pembina = [];
$daftar_ekstra = [];
$daftar_anggota_ekstra = [];
if ($ks_need(['ekstra'])) {
    $res_gp = @$conn->query("SELECT nama_guru FROM guru ORDER BY nama_guru ASC");
    if ($res_gp) {
        while ($rgp = $res_gp->fetch_assoc()) $daftar_guru_pembina[] = $rgp['nama_guru'];
    }

    $res_ek = @$conn->query("
        SELECT e.*,
               (SELECT COUNT(*) FROM kesiswaan_ekstra_anggota kea WHERE kea.id_ekstra = e.id AND kea.status = 'aktif') AS jml_anggota
        FROM tb_ekstrakurikuler e
        ORDER BY e.nama_ekstra ASC
    ");
    if ($res_ek) {
        while ($rek = $res_ek->fetch_assoc()) $daftar_ekstra[] = $rek;
    }

    $sql_ae = "
        SELECT kea.*, e.nama_ekstra, s.nama_siswa, s.nis, k.nama_kelas
        FROM kesiswaan_ekstra_anggota kea
        INNER JOIN tb_ekstrakurikuler e ON e.id = kea.id_ekstra
        LEFT JOIN tb_siswa s ON s.id_siswa = kea.id_siswa
        LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    ";
    if ($selected_ekstra_id > 0) {
        $sql_ae .= " WHERE kea.id_ekstra = " . (int)$selected_ekstra_id;
    }
    $sql_ae .= " ORDER BY e.nama_ekstra ASC, kea.status ASC, s.nama_siswa ASC LIMIT 200";
    $res_ae = @$conn->query($sql_ae);
    if ($res_ae) {
        while ($rae = $res_ae->fetch_assoc()) $daftar_anggota_ekstra[] = $rae;
    }
}

// =================================================================
// 9. TAB DETEKSI DINI (ML / EWS)
// =================================================================
$daftar_kelas_ews = [];
$ews_result = ['summary' => [], 'items' => []];
$ews_weekly_history = [];
if ($ks_need(['ews'])) {
    require_once dirname(__DIR__, 3) . '/includes/bk_ews_ml_helper.php';
    if ($rke = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
        while ($r = $rke->fetch_assoc()) $daftar_kelas_ews[] = $r;
    }
    $ews_result = bk_ews_analyze($conn);
    $ews_weekly_history = bk_ews_get_weekly_history($conn, 8);
}
