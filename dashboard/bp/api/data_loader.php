<?php
/**
 * Data Loader Modular untuk Dashboard BK/BP.
 * Hanya menjalankan query sesuai $bk_load_tabs.
 */
$bk_need = static function (array $tabs) use ($bk_load_tabs): bool {
    if (!isset($bk_load_tabs) || !is_array($bk_load_tabs)) return true;
    return !empty(array_intersect($tabs, $bk_load_tabs));
};

$total_siswa = 0; $jumlah_perhatian_khusus = 0; $jumlah_pemantauan = 0; $jumlah_kasus_aktif = 0;
$data_siswa_poin_tertinggi = []; $all_students_with_points = []; $page_poin = 1; $limit_poin = 10; $total_poin_pages = 1; $offset_poin = 0;
if ($bk_need(["shell", "ringkasan"])) {
// =================================================================
// 1. KPI UTAMA BK
// =================================================================
$total_siswa_query = $conn->query("SELECT COUNT(*) AS total FROM tb_siswa");
$total_siswa = $total_siswa_query ? (int)($total_siswa_query->fetch_assoc()['total'] ?? 0) : 0;

$jumlah_perhatian_khusus = 0;
$jumlah_pemantauan = 0;
$data_siswa_poin_tertinggi = [];
$all_students_with_points = [];

$siswa_poin_query = "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        s.nis,
        k.nama_kelas,
        j.nama_jurusan,
        COALESCE(g.nama_guru, g2.nama_guru) AS nama_walas,
        s.catatan_walas,
        COALESCE(a.jml_hadir, 0) AS jml_hadir,
        COALESCE(a.jml_izin, 0) AS jml_izin,
        COALESCE(a.jml_sakit, 0) AS jml_sakit,
        COALESCE(a.jml_alfa, 0) AS jml_alfa,
        (COALESCE(p.total_poin_pelanggaran, 0) + COALESCE(a.total_poin_absen, 0)) AS total_poin_gabungan
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN jurusan j ON k.id_jurusan = j.id_jurusan
    LEFT JOIN tb_walas w ON k.id_kelas = w.id_kelas
    LEFT JOIN guru g ON w.id_guru = g.id_guru
    LEFT JOIN guru g2 ON g2.id_kelas = k.id_kelas
    LEFT JOIN (
        SELECT id_siswa, SUM(poin) AS total_poin_pelanggaran
        FROM poin
        GROUP BY id_siswa
    ) p ON s.id_siswa = p.id_siswa
    LEFT JOIN (
        SELECT id_siswa,
               SUM(CASE WHEN LOWER(status) = 'hadir' THEN 1 ELSE 0 END) AS jml_hadir,
               SUM(CASE WHEN LOWER(status) = 'izin' THEN 1 ELSE 0 END) AS jml_izin,
               SUM(CASE WHEN LOWER(status) = 'sakit' THEN 1 ELSE 0 END) AS jml_sakit,
               SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') THEN 1 ELSE 0 END) AS jml_alfa,
               SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') THEN 2 WHEN LOWER(status) = 'izin' THEN 1 ELSE 0 END) AS total_poin_absen
        FROM absensi
        GROUP BY id_siswa
    ) a ON s.id_siswa = a.id_siswa
    WHERE (COALESCE(p.total_poin_pelanggaran, 0) + COALESCE(a.total_poin_absen, 0)) > 0
    ORDER BY total_poin_gabungan DESC
";

$page_poin = max(1, isset($_GET['page_poin']) ? (int)$_GET['page_poin'] : 1);
$limit_poin = 10;
$total_poin_pages = 1;
$offset_poin = 0;

$res_siswa_poin = $conn->query($siswa_poin_query);
if ($res_siswa_poin) {
    while ($row = $res_siswa_poin->fetch_assoc()) {
        $all_students_with_points[] = $row;
        $total_poin = (int)$row['total_poin_gabungan'];
        if ($total_poin >= 30) $jumlah_perhatian_khusus++;
        if ($total_poin >= 10 && $total_poin <= 29) $jumlah_pemantauan++;
    }
    $top_50_students = array_slice($all_students_with_points, 0, 50);
    $total_poin_records = count($top_50_students);
    $total_poin_pages = max(1, (int)ceil($total_poin_records / $limit_poin));
    if ($page_poin > $total_poin_pages) $page_poin = $total_poin_pages;
    $offset_poin = ($page_poin - 1) * $limit_poin;
    $data_siswa_poin_tertinggi = array_slice($top_50_students, $offset_poin, $limit_poin);
}

$kasus_aktif_query = $conn->query("SELECT COUNT(*) AS total FROM konseling WHERE status = 'Proses'");
$jumlah_kasus_aktif = $kasus_aktif_query ? (int)($kasus_aktif_query->fetch_assoc()['total'] ?? 0) : 0;
}

$tren_masalah = []; $total_masalah = 0; $data_pelanggaran_jurusan = []; $max_poin_jurusan = 0; $data_aktivitas_terbaru = []; $agenda = [];
if ($bk_need(["ringkasan"])) {
// =================================================================
// 2. VISUALISASI TREN MASALAH & PELANGGARAN PER JURUSAN
// =================================================================
$tren_masalah_query = $conn->query("
    SELECT kategori, COUNT(*) AS jumlah
    FROM konseling
    WHERE tanggal >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY kategori
");
$tren_masalah_data = [];
$total_masalah = 0;
if ($tren_masalah_query) {
    while ($row = $tren_masalah_query->fetch_assoc()) {
        $tren_masalah_data[$row['kategori']] = (int)$row['jumlah'];
        $total_masalah += (int)$row['jumlah'];
    }
}
$kategori_colors = [
    'Pribadi' => 'primary',
    'Akademik' => 'info',
    'Karir' => 'success',
    'Sosial' => 'warning',
];
$tren_masalah = [];
foreach ($kategori_colors as $kategori => $color) {
    $jumlah = $tren_masalah_data[$kategori] ?? 0;
    $persentase = ($total_masalah > 0) ? (int)round(($jumlah / $total_masalah) * 100) : 0;
    $tren_masalah[] = ['kategori' => $kategori, 'jumlah' => $jumlah, 'persentase' => $persentase, 'color' => $color];
}

$pelanggaran_jurusan_query = "
    SELECT
        j.id_jurusan,
        j.nama_jurusan,
        COUNT(DISTINCT CASE WHEN (COALESCE(p.total_poin_pelanggaran, 0) + COALESCE(a.total_poin_absen, 0)) > 0 THEN s.id_siswa END) AS jml_siswa_berpoin,
        COALESCE(SUM(COALESCE(p.total_poin_pelanggaran, 0) + COALESCE(a.total_poin_absen, 0)), 0) AS total_poin
    FROM jurusan j
    LEFT JOIN tb_kelas k ON k.id_jurusan = j.id_jurusan
    LEFT JOIN tb_siswa s ON s.id_kelas = k.id_kelas
    LEFT JOIN (
        SELECT id_siswa, SUM(poin) AS total_poin_pelanggaran
        FROM poin
        GROUP BY id_siswa
    ) p ON s.id_siswa = p.id_siswa
    LEFT JOIN (
        SELECT id_siswa, SUM(CASE WHEN LOWER(status) IN ('alfa','alpa') THEN 2 WHEN LOWER(status) = 'izin' THEN 1 ELSE 0 END) AS total_poin_absen
        FROM absensi
        GROUP BY id_siswa
    ) a ON s.id_siswa = a.id_siswa
    GROUP BY j.id_jurusan, j.nama_jurusan
    ORDER BY total_poin DESC, j.nama_jurusan ASC
";
$res_pelanggaran_jurusan = $conn->query($pelanggaran_jurusan_query);
$data_pelanggaran_jurusan = [];
$max_poin_jurusan = 0;
if ($res_pelanggaran_jurusan && $res_pelanggaran_jurusan->num_rows > 0) {
    while ($row = $res_pelanggaran_jurusan->fetch_assoc()) {
        $data_pelanggaran_jurusan[] = $row;
        if ((int)$row['total_poin'] > $max_poin_jurusan) {
            $max_poin_jurusan = (int)$row['total_poin'];
        }
    }
}

// =================================================================
// 3. AKTIVITAS KONSELING TERBARU & AGENDA HOME VISIT
// =================================================================
$data_aktivitas_terbaru = [];
$res_aktivitas_terbaru = $conn->query("
    SELECT c.tanggal, s.id_siswa, s.nama_siswa, k.nama_kelas, COALESCE(g.nama_guru, g2.nama_guru) AS nama_walas, c.permasalahan, c.status
    FROM konseling c
    JOIN tb_siswa s ON c.id_siswa = s.id_siswa
    JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN tb_walas w ON k.id_kelas = w.id_kelas
    LEFT JOIN guru g ON w.id_guru = g.id_guru
    LEFT JOIN guru g2 ON g2.id_kelas = k.id_kelas
    ORDER BY c.tanggal DESC
    LIMIT 5
");
if ($res_aktivitas_terbaru) {
    while ($row = $res_aktivitas_terbaru->fetch_assoc()) {
        $data_aktivitas_terbaru[] = $row;
    }
}

$agenda = [];
$agenda_query_check = $conn->query("SHOW TABLES LIKE 'bk_agenda'");
if ($agenda_query_check && $agenda_query_check->num_rows > 0) {
    $res_agenda = $conn->query("
        SELECT a.tanggal_visit, s.id_siswa, s.nama_siswa, k.nama_kelas, a.keterangan
        FROM bk_agenda a
        JOIN tb_siswa s ON a.id_siswa = s.id_siswa
        JOIN tb_kelas k ON s.id_kelas = k.id_kelas
        WHERE a.status = 'Dijadwalkan' AND a.tanggal_visit >= CURDATE()
        ORDER BY a.tanggal_visit ASC
        LIMIT 5
    ");
    if ($res_agenda) {
        while ($row = $res_agenda->fetch_assoc()) {
            $agenda[] = [
                'id_siswa' => (int)$row['id_siswa'],
                'tanggal' => date('d M Y', strtotime($row['tanggal_visit'])),
                'nama_siswa' => $row['nama_siswa'],
                'nama_kelas' => $row['nama_kelas'],
                'keterangan' => $row['keterangan'] ?? '',
            ];
        }
    }
}

}

$daftar_kelas_ews = [];
$ews_result = ['summary' => [], 'items' => []];
$ews_weekly_history = [];
if ($bk_need(["ews"])) {
    require_once dirname(__DIR__, 3) . '/includes/bk_ews_ml_helper.php';
    $res_kl_ews = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
    if ($res_kl_ews) {
        while ($rke = $res_kl_ews->fetch_assoc()) {
            $daftar_kelas_ews[] = $rke;
        }
    }
    $ews_result = bk_ews_analyze($conn);
    $ews_weekly_history = bk_ews_get_weekly_history($conn, 8);
} elseif ($bk_need(["ringkasan"])) {
    require_once dirname(__DIR__, 3) . '/includes/bk_ews_ml_helper.php';
    $ews_weekly_history = bk_ews_get_weekly_history($conn, 8);
    // Jika snapshot minggu berjalan belum tercatat, jalankan analisis sekali agar data minggu ini terisi
    $lastWk = !empty($ews_weekly_history) ? $ews_weekly_history[count($ews_weekly_history) - 1] : null;
    if (!$lastWk || (int)($lastWk['total_dianalisis'] ?? 0) === 0) {
        bk_ews_analyze($conn);
        $ews_weekly_history = bk_ews_get_weekly_history($conn, 8);
    }
}

$daftar_kelas = [];
if ($bk_need(["alamat"])) {
// 4. DAFTAR KELAS UNTUK FILTER DIREKTORI ALAMAT & PRESENSI SISWA
// =================================================================
$res_kelas = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
if ($res_kelas) {
    while ($rk = $res_kelas->fetch_assoc()) {
        $daftar_kelas[] = $rk;
    }
}

// Direktori Alamat & Presensi Siswa dimuat dinamis (AJAX + pagination) dari ajax_bk_dashboard.php
}

$rekap_saran = ["total"=>0,"baru"=>0,"avg_aman"=>0,"avg_tanpa_hukuman"=>0,"avg_bertanya"=>0,"avg_respon"=>0]; $daftar_saran = [];
if ($bk_need(["shell", "saran"])) {
// =================================================================
// 5. REKAPITULASI KOTAK SARAN & SURVEI KELAS AMAN (DARI SISWA)
// =================================================================
$rekap_saran = [
    'total' => 0,
    'baru' => 0,
    'avg_aman' => 0,
    'avg_tanpa_hukuman' => 0,
    'avg_bertanya' => 0,
    'avg_respon' => 0,
];
$res_rs = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status_tindak_lanjut = 'baru' THEN 1 ELSE 0 END) AS baru,
        ROUND(AVG(skor_kelas_aman), 2) AS avg_aman,
        ROUND(AVG(skor_tanpa_hukuman), 2) AS avg_tanpa_hukuman,
        ROUND(AVG(skor_berani_bertanya), 2) AS avg_bertanya,
        ROUND(AVG(skor_respon_guru), 2) AS avg_respon
    FROM bk_kotak_saran
    WHERE COALESCE(NULLIF(tujuan_unit, ''), 'bk') = 'bk'
");
if ($res_rs && $rs_row = $res_rs->fetch_assoc()) {
    $rekap_saran['total'] = (int)($rs_row['total'] ?? 0);
    $rekap_saran['baru'] = (int)($rs_row['baru'] ?? 0);
    $rekap_saran['avg_aman'] = (float)($rs_row['avg_aman'] ?? 0);
    $rekap_saran['avg_tanpa_hukuman'] = (float)($rs_row['avg_tanpa_hukuman'] ?? 0);
    $rekap_saran['avg_bertanya'] = (float)($rs_row['avg_bertanya'] ?? 0);
    $rekap_saran['avg_respon'] = (float)($rs_row['avg_respon'] ?? 0);
}
}
if ($bk_need(["saran"])) {

$daftar_saran = [];
$res_ds = $conn->query("
    SELECT ks.*, s.nama_siswa, s.nis, k.nama_kelas,
           (SELECT COUNT(*) FROM bk_kotak_saran_pesan p WHERE p.id_saran = ks.id_saran) AS jml_pesan
    FROM bk_kotak_saran ks
    LEFT JOIN tb_siswa s ON s.id_siswa = ks.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = COALESCE(ks.id_kelas, s.id_kelas)
    WHERE COALESCE(NULLIF(ks.tujuan_unit, ''), 'bk') = 'bk'
    ORDER BY FIELD(COALESCE(ks.urgensi, 'normal'), 'darurat', 'tinggi', 'normal') ASC, ks.updated_at DESC
    LIMIT 150
");
if ($res_ds) {
    while ($row_ds = $res_ds->fetch_assoc()) {
        $daftar_saran[] = $row_ds;
    }
}
}
