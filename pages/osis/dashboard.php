<?php
date_default_timezone_set('Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include '../../config/koneksi.php';
include '../../includes/pkl_monitoring_db.php';
include '../../includes/bk_kotak_saran_db.php';
include '../../includes/bk_saran_assistant_helper.php';
include '../../includes/tka_abm_db.php';
include '../../includes/bkk_tracer_db.php';
include '../../includes/lab_bahasa_db.php';
require_once __DIR__ . '/../../includes/pengumuman_kegiatan_db.php';
if (is_file(__DIR__ . '/../../exam_node/client.php')) {
    require_once __DIR__ . '/../../exam_node/client.php';
}
include '../../dashboard/satgas/_init.php';
pkl_monitoring_ensure_tables($conn);
bk_kotak_saran_ensure_tables($conn);
bkk_tracer_ensure_tables($conn);
lab_bahasa_ensure_tables($conn);
satgas_ensure_tables($conn);

// Hitung jumlah lowongan BKK aktif untuk badge menu Alumni
$bkk_lowongan_aktif_cnt = 0;
if ($rBkkCnt = @$conn->query("SELECT COUNT(*) AS c FROM bkk_lowongan WHERE status = 'aktif'")) {
    $bkk_lowongan_aktif_cnt = (int)($rBkkCnt->fetch_assoc()['c'] ?? 0);
}

// Ambil pengumuman kegiatan aktif (H-2 s.d. Hari H, otomatis hilang pada H+1) untuk badge sidebar + tab pengumuman
$pengumuman_kegiatan_siswa = pengumuman_kegiatan_get_active($conn, 'siswa');
$pengumuman_kegiatan_count = count($pengumuman_kegiatan_siswa);

if(!isset($_SESSION['login_siswa'])){
    header("Location: ../../login_siswa.php");
    exit;
}

// AJAX Autocomplete Select2 untuk Guru Favorit Bulan Ini (minimal 3 huruf)
if (isset($_GET['ajax_guru_fav']) && $_GET['ajax_guru_fav'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $q = trim((string)($_GET['q'] ?? ''));
    $results = [];
    if (mb_strlen($q, 'UTF-8') >= 3) {
        $like = '%' . $q . '%';
        if ($stG = $conn->prepare("SELECT id_guru, nama_guru FROM guru WHERE nama_guru IS NOT NULL AND TRIM(nama_guru) != '' AND nama_guru LIKE ? ORDER BY nama_guru ASC LIMIT 25")) {
            $stG->bind_param('s', $like);
            if ($stG->execute()) {
                $resG = $stG->get_result();
                while ($rg = $resG->fetch_assoc()) {
                    $results[] = [
                        'id' => (int)$rg['id_guru'],
                        'text' => (string)$rg['nama_guru'],
                    ];
                }
            }
            $stG->close();
        }
    }
    echo json_encode(['results' => $results], JSON_UNESCAPED_UNICODE);
    exit;
}

$id_siswa = (int)($_SESSION['siswa_id'] ?? $_SESSION['id_siswa'] ?? 0);
$nama_siswa = $_SESSION['nama_siswa'] ?? 'Siswa';

// Jumlah jadwal asesmen BP/BK yang berlaku untuk siswa ini (badge sidebar)
$jadwal_asesmen_count = 0;
$nama_kelas_siswa = '';
$stmt_k = $conn->prepare("
    SELECT s.id_kelas, k.nama_kelas
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    WHERE s.id_siswa = ?
");
$stmt_k->bind_param("i", $id_siswa);
$stmt_k->execute();
$kelas_row = $stmt_k->get_result()->fetch_assoc();
$stmt_k->close();
$id_kelas_siswa = $kelas_row['id_kelas'] ?? null;
$nama_kelas_siswa = $kelas_row['nama_kelas'] ?? '';
$quiz_kelas_list = [];
$quiz_belum_count = 0;
$lab_bahasa_aktif_count = 0;
$lab_live_rooms_siswa = [];
if ($id_kelas_siswa) {
    $cutoffLiveHost = date('Y-m-d H:i:s', time() - 90);
    if ($stLive = @$conn->prepare("
        SELECT id_room, nama_guru, nama_kelas, judul, bahasa
        FROM lms_lab_live_room
        WHERE is_active = 1 AND host_heartbeat >= ?
          AND (id_kelas = 0 OR id_kelas = ?)
        ORDER BY created_at DESC
    ")) {
        $stLive->bind_param("si", $cutoffLiveHost, $id_kelas_siswa);
        if ($stLive->execute()) {
            $resLive = $stLive->get_result();
            while ($rlv = $resLive->fetch_assoc()) $lab_live_rooms_siswa[] = $rlv;
        }
        $stLive->close();
    }
    if ($stLabCnt = @$conn->prepare("
        SELECT COUNT(DISTINCT s.id_sesi) AS total
        FROM lms_lab_sesi s
        LEFT JOIN lms_lab_sesi_kelas sk ON sk.id_sesi = s.id_sesi
        LEFT JOIN lms_lab_hasil h ON h.id_sesi = s.id_sesi AND h.id_siswa = ?
        WHERE s.status = 'aktif'
          AND h.id_hasil IS NULL
          AND (sk.id_kelas = ? OR NOT EXISTS (SELECT 1 FROM lms_lab_sesi_kelas sk2 WHERE sk2.id_sesi = s.id_sesi))
    ")) {
        $stLabCnt->bind_param("ii", $id_siswa, $id_kelas_siswa);
        if ($stLabCnt->execute()) {
            $lab_bahasa_aktif_count = (int)($stLabCnt->get_result()->fetch_assoc()['total'] ?? 0);
        }
        $stLabCnt->close();
    }
    $stmt_j = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM bk_jadwal_asesmen
        WHERE status = 'aktif'
          AND tanggal_mulai <= CURDATE()
          AND (tanggal_selesai IS NULL OR tanggal_selesai >= CURDATE())
          AND (target_kelas IS NULL OR target_kelas = '' OR FIND_IN_SET(?, target_kelas))
    ");
    $stmt_j->bind_param("i", $id_kelas_siswa);
    $stmt_j->execute();
    $jadwal_asesmen_count = (int)($stmt_j->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt_j->close();

    // Ambil daftar Evaluasi / Quiz yang dibagikan guru ke kelas siswa ini
    $stmt_q = @$conn->prepare("
        SELECT
            q.id_quiz,
            q.judul_quiz,
            q.deskripsi,
            q.durasi_menit,
            q.waktu_mulai,
            q.waktu_selesai,
            q.tampilkan_nilai,
            q.status,
            q.share_token,
            m.nama_mapel,
            g.nama_guru,
            (SELECT COUNT(*) FROM soal s WHERE s.id_paket = q.id_paket) AS jumlah_soal,
            h.id_hasil,
            h.nilai,
            h.selesai_at
        FROM evaluasi_quiz q
        INNER JOIN evaluasi_quiz_kelas qk ON qk.id_quiz = q.id_quiz AND qk.id_kelas = ?
        LEFT JOIN paket_soal p ON p.id_paket = q.id_paket
        LEFT JOIN mapel m ON m.id_mapel = p.id_mapel
        LEFT JOIN guru g ON g.id_guru = q.id_guru
        LEFT JOIN evaluasi_hasil h ON h.id_quiz = q.id_quiz AND h.id_siswa = ?
        WHERE q.status IN ('aktif', 'selesai')
        ORDER BY (h.id_hasil IS NULL AND q.status = 'aktif') DESC, q.created_at DESC
    ");
    if ($stmt_q) {
        $stmt_q->bind_param("ii", $id_kelas_siswa, $id_siswa);
        if ($stmt_q->execute()) {
            $res_q = $stmt_q->get_result();
            $now_ts = time();
            while ($rq = $res_q->fetch_assoc()) {
                $mulai_ok = empty($rq['waktu_mulai']) || $now_ts >= strtotime($rq['waktu_mulai']);
                $selesai_ok = empty($rq['waktu_selesai']) || $now_ts <= strtotime($rq['waktu_selesai']);
                $rq['bisa_dikerjakan'] = ($rq['status'] === 'aktif' && empty($rq['id_hasil']) && $mulai_ok && $selesai_ok);
                if ($rq['bisa_dikerjakan']) {
                    $quiz_belum_count++;
                }
                $quiz_kelas_list[] = $rq;
            }
        }
        $stmt_q->close();
    }
}

$stmt = $conn->prepare("SELECT osis, mpk, satgas FROM tb_pemilihan WHERE id_siswa = ?");
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$already_voted_osis = !empty($row['osis']);
$already_voted_mpk  = !empty($row['mpk']);
$already_voted_satgas = !empty($row['satgas']);

// Form kondisi fisik wajib diisi sebelum siswa dapat membuka pemilihan.
$stmt_fisik = $conn->prepare("SELECT * FROM fisik_siswa WHERE id_siswa = ? LIMIT 1");
$stmt_fisik->bind_param("i", $id_siswa);
$stmt_fisik->execute();
$fisik_row = $stmt_fisik->get_result()->fetch_assoc();
$already_filled_fisik = !empty($fisik_row);

$imt_score = null;
$imt_status = 'Belum mengisi data fisik';
if ($already_filled_fisik && !empty($fisik_row['tinggi_badan']) && !empty($fisik_row['berat_badan'])) {
    $tinggi_meter = (float) $fisik_row['tinggi_badan'] / 100;
    $imt_score = $tinggi_meter > 0
        ? (float) $fisik_row['berat_badan'] / ($tinggi_meter * $tinggi_meter)
        : null;

    if ($imt_score !== null) {
        if ($imt_score < 18.5) {
            $imt_status = 'Berat badan kurang';
        } elseif ($imt_score < 25) {
            $imt_status = 'Berat badan normal';
        } elseif ($imt_score < 30) {
            $imt_status = 'Berat badan berlebih';
        } else {
            $imt_status = 'Obesitas';
        }
    }
}

$osis_url = $already_filled_fisik ? 'pemilihan.php?kategori=osis' : 'cek_fisik.php';
$mpk_url = $already_filled_fisik ? 'pemilihan.php?kategori=mpk' : 'cek_fisik.php';
$satgas_url = $already_filled_fisik ? 'pemilihan.php?kategori=satgas' : 'cek_fisik.php';

// Logika Upload Foto Profile
$message = '';
$foto_siswa = '';
// Ambil foto profile siswa saat ini
$stmt = $conn->prepare("SELECT foto_siswa FROM tb_siswa WHERE id_siswa = ?");
if (!$stmt) {
    $message = "❌ Error prepare statement: " . $conn->error;
    $foto_siswa = '';
} else {
    $stmt->bind_param("i", $id_siswa);
    $stmt->execute();
    $foto_siswa = $stmt->get_result()->fetch_assoc()['foto_siswa'] ?? '';
    $stmt->close();
}

// Cek apakah siswa ini adalah KM (Ketua Murid)
$is_km = false;
$stmt_km = $conn->prepare("SELECT id FROM tb_kelas_km WHERE id_siswa = ?");
$stmt_km->bind_param("i", $id_siswa);
$stmt_km->execute();
$is_km = $stmt_km->get_result()->num_rows > 0;
$stmt_km->close();

// Cek apakah siswa ini memiliki tugas tambahan Satgas Kedisiplinan
$satgas_member = satgas_is_student_member($conn, $id_siswa);
$is_satgas = !empty($satgas_member);
$satgas_catat_hari_ini = 0;
$satgas_msg = '';
$satgas_msg_type = 'success';
$satgas_master_poin = [];
$satgas_kelas_list = [];

if ($is_satgas) {
    // Proses form cepat input pelanggaran dari dashboard siswa Satgas
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_satgas_cepat'])) {
        $id_pelanggar = (int)($_POST['id_siswa_pelanggar'] ?? 0);
        $tgl_sg = trim((string)($_POST['tanggal_satgas'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_sg)) {
            $tgl_sg = date('Y-m-d');
        }
        $lokasi_sg = trim((string)($_POST['lokasi_satgas'] ?? ''));
        $catatan_sg = trim((string)($_POST['catatan_satgas'] ?? ''));
        $foto_b64_sg = trim((string)($_POST['foto_bukti_base64'] ?? ''));
        $waktu_sg = date('H:i:s');

        $ket_items = isset($_POST['keterangan_item']) && is_array($_POST['keterangan_item']) ? $_POST['keterangan_item'] : [];
        $poin_items = isset($_POST['poin_item']) && is_array($_POST['poin_item']) ? $_POST['poin_item'] : [];
        $valid_items = [];
        foreach ($ket_items as $idx => $ket_val) {
            $k_clean = trim((string)$ket_val);
            $p_clean = satgas_resolve_bobot($conn, $k_clean, (int)($poin_items[$idx] ?? 0));
            if ($k_clean !== '') {
                $valid_items[] = ['keterangan' => $k_clean, 'poin' => $p_clean];
            }
        }

        if ($id_pelanggar <= 0 || empty($valid_items)) {
            $satgas_msg = 'Silakan pilih siswa pelanggar dan isi minimal 1 jenis pelanggaran.';
            $satgas_msg_type = 'danger';
        } elseif ($lokasi_sg === '') {
            $satgas_msg = 'Tempat / lokasi kejadian wajib diisi.';
            $satgas_msg_type = 'danger';
        } elseif ($foto_b64_sg === '') {
            $satgas_msg = 'Foto bukti wajib diambil langsung menggunakan kamera HP (tidak bisa tanpa foto).';
            $satgas_msg_type = 'danger';
        } elseif ($id_pelanggar === $id_siswa) {
            $satgas_msg = 'Tidak dapat mencatat pelanggaran untuk diri sendiri.';
            $satgas_msg_type = 'danger';
        } else {
            $upload_sg = satgas_save_bukti_photo($foto_b64_sg, $id_pelanggar, dirname(__DIR__, 2));
            if (!$upload_sg['ok'] || empty($upload_sg['path'])) {
                $satgas_msg = $upload_sg['error'] ?: 'Gagal menyimpan foto bukti kamera.';
                $satgas_msg_type = 'danger';
            } else {
                $foto_path_sg = $upload_sg['path'];
                $conn->begin_transaction();
                try {
                    $pencatat_lbl = $nama_siswa . ' (' . ($satgas_member['jabatan'] ?? 'Satgas') . ')';
                    $total_poin_added = 0;

                    $stP = $conn->prepare("INSERT INTO poin (id_siswa, keterangan, poin, tanggal) VALUES (?, ?, ?, ?)");
                    $stL = $conn->prepare("
                        INSERT INTO satgas_pelanggaran
                            (id_poin, id_siswa_pelanggar, id_siswa_satgas, nama_pencatat, keterangan, poin, tanggal, waktu, lokasi, catatan_kejadian, foto_bukti, status_verifikasi)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'tercatat')
                    ");

                    foreach ($valid_items as $it) {
                        $ket_poin = '[Satgas] ' . $it['keterangan'];
                        $p_val = (int)$it['poin'];
                        $stP->bind_param('isis', $id_pelanggar, $ket_poin, $p_val, $tgl_sg);
                        $stP->execute();
                        $new_id_poin = (int)$conn->insert_id;

                        $stL->bind_param('iiississsss', $new_id_poin, $id_pelanggar, $id_siswa, $pencatat_lbl, $it['keterangan'], $p_val, $tgl_sg, $waktu_sg, $lokasi_sg, $catatan_sg, $foto_path_sg);
                        $stL->execute();

                        $total_poin_added += $p_val;
                    }
                    $stP->close();
                    $stL->close();

                    if ($total_poin_added > 0) {
                        $stU = $conn->prepare("UPDATE tb_siswa SET catatan_pelanggaran = COALESCE(catatan_pelanggaran, 0) + ? WHERE id_siswa = ?");
                        if ($stU) {
                            $stU->bind_param('ii', $total_poin_added, $id_pelanggar);
                            $stU->execute();
                            $stU->close();
                        }
                    }

                    $conn->commit();
                    $satgas_msg = count($valid_items) . ' item pelanggaran (Total +' . $total_poin_added . ' poin) berhasil dicatat & foto bukti tersimpan!';
                    $satgas_msg_type = 'success';
                } catch (Exception $e) {
                    $conn->rollback();
                    $satgas_msg = 'Gagal menyimpan laporan pelanggaran: ' . $e->getMessage();
                    $satgas_msg_type = 'danger';
                }
            }
        }
    }

    $today_sg = date('Y-m-d');
    $st_sg = $conn->prepare("SELECT COUNT(*) AS total FROM satgas_pelanggaran WHERE id_siswa_satgas = ? AND tanggal = ? AND status_verifikasi != 'dibatalkan'");
    if ($st_sg) {
        $st_sg->bind_param("is", $id_siswa, $today_sg);
        $st_sg->execute();
        $satgas_catat_hari_ini = (int)($st_sg->get_result()->fetch_assoc()['total'] ?? 0);
        $st_sg->close();
    }

    $satgas_master_poin = satgas_get_master_pelanggaran($conn);
    $res_kl = $conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC");
    if ($res_kl) {
        while ($rkl = $res_kl->fetch_assoc()) $satgas_kelas_list[] = $rkl;
    }
}

// Hitung statistik kehadiran siswa
$stat_hadir = 0;
$stat_izin = 0;
$stat_sakit = 0;
$stat_alpa = 0;
$total_hari = 0;

$start_of_month = date('Y-m-01');
$today = date('Y-m-d');
$stmt_absen = $conn->prepare("SELECT status FROM absensi WHERE id_siswa = ? AND tanggal >= ? AND tanggal <= ?");
$stmt_absen->bind_param("iss", $id_siswa, $start_of_month, $today);
$stmt_absen->execute();
$result_absen = $stmt_absen->get_result();
while ($row_absen = $result_absen->fetch_assoc()) {
    $total_hari++;
    $status = strtolower($row_absen['status']);
    if ($status === 'hadir') {
        $stat_hadir++;
    } elseif ($status === 'izin') {
        $stat_izin++;
    } elseif ($status === 'sakit') {
        $stat_sakit++;
    } elseif ($status === 'alpa') {
        $stat_alpa++;
    }
}
$stmt_absen->close();

$persentase_hadir = $total_hari > 0 ? round(($stat_hadir / $total_hari) * 100, 1) : 0;

// Ambil Status Presensi Hari Ini
$today_date_str = date('Y-m-d');
$presensi_hari_ini = null;
if ($stmt_today = @$conn->prepare("SELECT status, waktu_kirim FROM absensi WHERE id_siswa = ? AND tanggal = ? LIMIT 1")) {
    $stmt_today->bind_param("is", $id_siswa, $today_date_str);
    if ($stmt_today->execute()) {
        $presensi_hari_ini = $stmt_today->get_result()->fetch_assoc() ?: null;
    }
    $stmt_today->close();
}

// Ambil data PKL siswa
$pkl_tempat = '';
$pkl_periode = '';
$pkl_pembimbing_sekolah = '';
$pkl_pembimbing_industri = '';
$has_pkl = false;

$stmt_pkl = $conn->prepare("
    SELECT dp.*, p.nama_perusahaan, g.nama_guru 
    FROM data_pkl dp
    JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
    JOIN guru g ON dp.id_guru = g.id_guru
    WHERE dp.id_siswa = ?
    LIMIT 1
");
$stmt_pkl->bind_param("i", $id_siswa);
$stmt_pkl->execute();
$result_pkl = $stmt_pkl->get_result();
if ($row_pkl = $result_pkl->fetch_assoc()) {
    $has_pkl = true;
    $pkl_tempat = $row_pkl['nama_perusahaan'];
    $pkl_periode = date('d M Y', strtotime($row_pkl['mulai'])) . ' - ' . date('d M Y', strtotime($row_pkl['akhir']));
    $pkl_pembimbing_sekolah = $row_pkl['nama_guru'];
    $pkl_pembimbing_industri = $row_pkl['pembimbing_industri'] ?? '-';
}
$stmt_pkl->close();

// Status fitur Monitoring PKL (Absen Selfie & Jurnal Harian) untuk siswa Kelas XII / peserta PKL
$is_kelas_xii = pkl_is_kelas_xii($nama_kelas_siswa);
$is_pkl_eligible = $is_kelas_xii || $has_pkl;
$pkl_absen_today = null;
$pkl_jurnal_count = 0;
if ($is_pkl_eligible) {
    $stmt_pa = $conn->prepare("SELECT status, waktu_absen FROM pkl_absensi WHERE id_siswa = ? AND tanggal = ? LIMIT 1");
    if ($stmt_pa) {
        $stmt_pa->bind_param("is", $id_siswa, $today);
        $stmt_pa->execute();
        $pkl_absen_today = $stmt_pa->get_result()->fetch_assoc();
        $stmt_pa->close();
    }
    $stmt_pj = $conn->prepare("SELECT COUNT(*) AS total FROM pkl_jurnal WHERE id_siswa = ?");
    if ($stmt_pj) {
        $stmt_pj->bind_param("i", $id_siswa);
        $stmt_pj->execute();
        $pkl_jurnal_count = (int)($stmt_pj->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt_pj->close();
    }
}

// Proses & Riwayat Kotak Saran Multi-Unit + Survei Pembelajaran Aman
$saran_bk_msg = '';
$saran_bk_type = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_bk_saran'])) {
    $tujuan_unit = bk_saran_normalize_unit($_POST['tujuan_unit'] ?? 'bk');
    $unit_meta = bk_saran_unit_meta($tujuan_unit);
    $skor_kelas_aman = max(1, min(5, (int)($_POST['skor_kelas_aman'] ?? 4)));
    $skor_tanpa_hukuman = max(1, min(5, (int)($_POST['skor_tanpa_hukuman'] ?? 4)));
    $skor_berani_bertanya = max(1, min(5, (int)($_POST['skor_berani_bertanya'] ?? 4)));
    $skor_respon_guru = max(1, min(5, (int)($_POST['skor_respon_guru'] ?? 4)));
    $mapel_terkait = trim((string)($_POST['mapel_terkait'] ?? ''));
    if (strlen($mapel_terkait) > 120) {
        $mapel_terkait = substr($mapel_terkait, 0, 120);
    }
    $id_guru_favorit = max(0, (int)($_POST['id_guru_favorit'] ?? 0));
    $nama_guru_favorit = '';
    if ($id_guru_favorit > 0) {
        if ($st_gf = $conn->prepare("SELECT nama_guru FROM guru WHERE id_guru = ? LIMIT 1")) {
            $st_gf->bind_param("i", $id_guru_favorit);
            if ($st_gf->execute() && ($row_gf = $st_gf->get_result()->fetch_assoc())) {
                $nama_guru_favorit = trim((string)($row_gf['nama_guru'] ?? ''));
            }
            $st_gf->close();
        }
        if ($nama_guru_favorit === '') {
            $id_guru_favorit = 0;
        }
    }
    $saran_masukan = trim((string)($_POST['saran_masukan'] ?? ''));
    $is_anonim = !empty($_POST['is_anonim']) ? 1 : 0;
    $kelas_int = $id_kelas_siswa ? (int)$id_kelas_siswa : 0;

    // Analisis otomatis oleh Smart Assistant sesuai unit tujuan
    $aiRes = bk_saran_analyze_and_reply($saran_masukan, [
        'skor_kelas_aman'      => $skor_kelas_aman,
        'skor_tanpa_hukuman'   => $skor_tanpa_hukuman,
        'skor_berani_bertanya' => $skor_berani_bertanya,
        'skor_respon_guru'     => $skor_respon_guru,
    ], $mapel_terkait, false, $tujuan_unit);
    $kategori_ai = (string)($aiRes['kategori_ai'] ?? 'umum');
    $urgensi_ai  = (string)($aiRes['urgensi'] ?? 'normal');
    $auto_reply  = (string)($aiRes['reply'] ?? '');

    $stmt_ins_saran = $conn->prepare("
        INSERT INTO bk_kotak_saran
            (id_siswa, id_kelas, tujuan_unit, is_anonim, skor_kelas_aman, skor_tanpa_hukuman, skor_berani_bertanya, skor_respon_guru, mapel_terkait, id_guru_favorit, nama_guru_favorit, saran_masukan, kategori_ai, urgensi, auto_reply, status_tindak_lanjut)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, 0), NULLIF(?, ''), ?, ?, ?, ?, 'baru')
    ");
    if ($stmt_ins_saran) {
        $stmt_ins_saran->bind_param(
            "iisiiiiisisssss",
            $id_siswa,
            $kelas_int,
            $tujuan_unit,
            $is_anonim,
            $skor_kelas_aman,
            $skor_tanpa_hukuman,
            $skor_berani_bertanya,
            $skor_respon_guru,
            $mapel_terkait,
            $id_guru_favorit,
            $nama_guru_favorit,
            $saran_masukan,
            $kategori_ai,
            $urgensi_ai,
            $auto_reply
        );
        if ($stmt_ins_saran->execute()) {
            $new_id_saran = (int)$stmt_ins_saran->insert_id;
            if ($new_id_saran > 0 && $auto_reply !== '') {
                bk_saran_save_message($conn, $new_id_saran, 'sistem', $unit_meta['asisten'], $auto_reply);
            }
            $saran_bk_msg = 'Terima kasih! Kotak saran kamu sudah terkirim ke ' . $unit_meta['label'] . ' dan ' . $unit_meta['asisten'] . ' sudah memberikan balasan di riwayat bawah.';
            $saran_bk_type = 'success';
        } else {
            $saran_bk_msg = 'Gagal mengirim kotak saran: ' . $stmt_ins_saran->error;
            $saran_bk_type = 'danger';
        }
        $stmt_ins_saran->close();
    } else {
        $saran_bk_msg = 'Gagal mempersiapkan penyimpanan kotak saran.';
        $saran_bk_type = 'danger';
    }
}

// Proses balasan 2 arah dari siswa pada thread Kotak Saran
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['balas_saran_siswa'])) {
    $id_saran_balas = (int)($_POST['id_saran_balas'] ?? 0);
    $pesan_balas    = trim((string)($_POST['pesan_balas_siswa'] ?? ''));
    if ($id_saran_balas > 0 && $pesan_balas !== '') {
        $stChk = $conn->prepare("SELECT id_saran, COALESCE(NULLIF(tujuan_unit, ''), 'bk') AS tujuan_unit, is_anonim, urgensi, catatan_bk FROM bk_kotak_saran WHERE id_saran = ? AND id_siswa = ? LIMIT 1");
        if ($stChk) {
            $stChk->bind_param("ii", $id_saran_balas, $id_siswa);
            $stChk->execute();
            $rowOwn = $stChk->get_result()->fetch_assoc();
            $stChk->close();
            if ($rowOwn) {
                $rowUnit = bk_saran_normalize_unit($rowOwn['tujuan_unit'] ?? 'bk');
                $rowUnitMeta = bk_saran_unit_meta($rowUnit);
                $labelPengirim = !empty($rowOwn['is_anonim']) ? 'Siswa (Anonim)' : 'Kamu';
                bk_saran_save_message($conn, $id_saran_balas, 'siswa', $labelPengirim, $pesan_balas);

                // Analisis lanjutan untuk eskalasi urgensi & balasan konfirmasi otomatis
                $aiFollow = bk_saran_analyze_and_reply($pesan_balas, [], '', true, $rowUnit);
                $urgRank = ['normal' => 0, 'tinggi' => 1, 'darurat' => 2];
                $curUrg  = (string)($rowOwn['urgensi'] ?? 'normal');
                $newUrg  = (($urgRank[$aiFollow['urgensi']] ?? 0) > ($urgRank[$curUrg] ?? 0)) ? $aiFollow['urgensi'] : $curUrg;

                $stUpd = $conn->prepare("UPDATE bk_kotak_saran SET urgensi = ?, status_tindak_lanjut = IF(status_tindak_lanjut = 'dibaca', 'baru', status_tindak_lanjut), updated_at = NOW() WHERE id_saran = ?");
                if ($stUpd) {
                    $stUpd->bind_param("si", $newUrg, $id_saran_balas);
                    $stUpd->execute();
                    $stUpd->close();
                }

                // Jika staf unit belum merespon manual, berikan balasan hangat otomatis
                if (empty($rowOwn['catatan_bk']) && !empty($aiFollow['reply'])) {
                    bk_saran_save_message($conn, $id_saran_balas, 'sistem', $rowUnitMeta['asisten'], $aiFollow['reply']);
                }
                $saran_bk_msg = 'Balasan kamu sudah terkirim ke ruang percakapan ' . $rowUnitMeta['label'] . '.';
                $saran_bk_type = 'success';
            }
        }
    }
}

// Tentukan menu aktif pada dashboard siswa/KM ('beranda', 'pengumuman', 'kotak_saran', 'tka_abm', 'quiz', 'pkl', 'kbm_daring')
$req_siswa_menu = isset($_GET['menu']) ? strtolower(trim((string)$_GET['menu'])) : '';
if (isset($_POST['submit_bk_saran']) || isset($_POST['balas_saran_siswa']) || isset($_POST['mark_saran_read']) || isset($_POST['hapus_saran_siswa'])) {
    $active_siswa_menu = 'kotak_saran';
} elseif (isset($_POST['submit_kbm_daring_siswa'])) {
    $active_siswa_menu = 'kbm_daring';
} elseif (in_array($req_siswa_menu, ['pengumuman', 'kotak_saran', 'tka_abm', 'quiz', 'pkl', 'kbm_daring', 'eperpus'], true)) {
    $active_siswa_menu = $req_siswa_menu;
} else {
    $active_siswa_menu = 'beranda';
}

// Hitung pinjaman buku aktif siswa untuk badge menu ePerpus
$eperpus_aktif_count = 0;
$idSiswaPerpus = (int)($id_siswa ?? ($_SESSION['siswa_id'] ?? ($_SESSION['id_siswa'] ?? 0)));
if ($idSiswaPerpus > 0 && ($chkPrp = @$conn->query("SHOW TABLES LIKE 'peminjaman'")) && $chkPrp->num_rows > 0) {
    if ($stPrpCnt = @$conn->prepare("SELECT COUNT(*) AS c FROM peminjaman WHERE id_siswa = ? AND status = 'dipinjam'")) {
        $stPrpCnt->bind_param('i', $idSiswaPerpus);
        if ($stPrpCnt->execute()) {
            $eperpus_aktif_count = (int)($stPrpCnt->get_result()->fetch_assoc()['c'] ?? 0);
        }
        $stPrpCnt->close();
    }
}

// Hapus histori masing-masing kotak saran dari tampilan siswa (data arsip unit tetap aman)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_saran_siswa'])) {
    $id_saran_hapus = (int)($_POST['id_saran_hapus'] ?? 0);
    if ($id_saran_hapus > 0) {
        $stmt_hs = $conn->prepare("UPDATE bk_kotak_saran SET hidden_by_siswa = 1, is_read_siswa = 1 WHERE id_saran = ? AND id_siswa = ?");
        if ($stmt_hs) {
            $stmt_hs->bind_param("ii", $id_saran_hapus, $id_siswa);
            if ($stmt_hs->execute()) {
                $saran_bk_msg = 'Histori kotak saran berhasil dihapus dari daftar kamu.';
                $saran_bk_type = 'success';
            }
            $stmt_hs->close();
        }
    }
}

// Tandai balasan sudah dibaca siswa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_saran_read'])) {
    $id_saran_read = (int)($_POST['id_saran_read'] ?? 0);
    if ($id_saran_read > 0) {
        $stmt_mr = $conn->prepare("UPDATE bk_kotak_saran SET is_read_siswa = 1 WHERE id_saran = ? AND id_siswa = ?");
        if ($stmt_mr) {
            $stmt_mr->bind_param("ii", $id_saran_read, $id_siswa);
            $stmt_mr->execute();
            $stmt_mr->close();
        }
    } else {
        $stmt_mr_all = $conn->prepare("UPDATE bk_kotak_saran SET is_read_siswa = 1 WHERE id_siswa = ? AND COALESCE(hidden_by_siswa, 0) = 0 AND catatan_bk IS NOT NULL AND catatan_bk != ''");
        if ($stmt_mr_all) {
            $stmt_mr_all->bind_param("i", $id_siswa);
            $stmt_mr_all->execute();
            $stmt_mr_all->close();
        }
    }
}

$riwayat_saran_bk = [];
$unread_respon_bk = [];
$saran_threads_map = [];
$unread_respon_bk_count = 0;

if ($active_siswa_menu === 'kotak_saran') {
    $stmt_rsb = $conn->prepare("
        SELECT id_saran, COALESCE(NULLIF(tujuan_unit, ''), 'bk') AS tujuan_unit, is_anonim, skor_kelas_aman, skor_tanpa_hukuman, skor_berani_bertanya, skor_respon_guru,
               mapel_terkait, id_guru_favorit, nama_guru_favorit, saran_masukan, kategori_ai, urgensi, auto_reply,
               status_tindak_lanjut, catatan_bk, respon_oleh, respon_at, is_read_siswa, created_at
        FROM bk_kotak_saran
        WHERE id_siswa = ? AND COALESCE(hidden_by_siswa, 0) = 0
        ORDER BY created_at DESC
        LIMIT 20
    ");
    if ($stmt_rsb) {
        $stmt_rsb->bind_param("i", $id_siswa);
        $stmt_rsb->execute();
        $res_rsb = $stmt_rsb->get_result();
        while ($row_sb = $res_rsb->fetch_assoc()) {
            $riwayat_saran_bk[] = $row_sb;
            $saran_threads_map[(int)$row_sb['id_saran']] = bk_saran_get_thread($conn, (int)$row_sb['id_saran']);
            if (!empty($row_sb['catatan_bk']) && empty($row_sb['is_read_siswa'])) {
                $unread_respon_bk[] = $row_sb;
            }
        }
        $stmt_rsb->close();
    }
    $unread_respon_bk_count = count($unread_respon_bk);
} else {
    if ($stUnc = @$conn->prepare("SELECT COUNT(*) AS c FROM bk_kotak_saran WHERE id_siswa = ? AND COALESCE(hidden_by_siswa, 0) = 0 AND catatan_bk IS NOT NULL AND catatan_bk != '' AND COALESCE(is_read_siswa, 0) = 0")) {
        $stUnc->bind_param("i", $id_siswa);
        if ($stUnc->execute()) {
            $unread_respon_bk_count = (int)($stUnc->get_result()->fetch_assoc()['c'] ?? 0);
        }
        $stUnc->close();
    }
}

// Ambil dokumen PDF Hasil ABM (Kelas XI) & Nilai TKA (Kelas XII) milik siswa ini
tka_abm_ensure_tables($conn);
$siswa_tka_abm_docs = [];
if ($st_ta = @$conn->prepare("SELECT id, jenis, tahun_ajaran, nama_file_asli, file_size, updated_at FROM tb_hasil_tka_abm WHERE id_siswa = ? ORDER BY FIELD(jenis, 'TKA', 'ABM'), updated_at DESC")) {
    $st_ta->bind_param("i", $id_siswa);
    if ($st_ta->execute()) {
        $res_ta = $st_ta->get_result();
        while ($rta = $res_ta->fetch_assoc()) {
            $jk = strtoupper((string)$rta['jenis']);
            if (!isset($siswa_tka_abm_docs[$jk])) {
                $siswa_tka_abm_docs[$jk] = $rta;
            }
        }
    }
    $st_ta->close();
}

$siswa_nilai_tka = null;
if ($st_nt = @$conn->prepare("SELECT * FROM tb_nilai_tka WHERE id_siswa = ? ORDER BY updated_at DESC, id DESC LIMIT 1")) {
    $st_nt->bind_param("i", $id_siswa);
    if ($st_nt->execute()) {
        $siswa_nilai_tka = $st_nt->get_result()->fetch_assoc() ?: null;
    }
    $st_nt->close();
}
// Catat statistik bahwa siswa telah membuka halaman Hasil TKA
if ($siswa_nilai_tka !== null && $active_siswa_menu === 'tka_abm') {
    $id_tka_log = (int)$siswa_nilai_tka['id'];
    if ($st_tv = @$conn->prepare("UPDATE tb_nilai_tka SET view_count = view_count + 1, last_viewed_at = NOW() WHERE id = ?")) {
        $st_tv->bind_param("i", $id_tka_log);
        $st_tv->execute();
        $st_tv->close();
    }
}
$has_tka_or_abm = ($siswa_nilai_tka !== null || !empty($siswa_tka_abm_docs));
$cnt_tka_abm_items = ($siswa_nilai_tka !== null ? 1 : 0) + count($siswa_tka_abm_docs);

// ===== KBM DARING (TUGAS PENGGANTI TATAP MUKA UNTUK KELAS SISWA) =====
@$conn->query("
    CREATE TABLE IF NOT EXISTS tb_kbm_daring_tugas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_guru INT NOT NULL,
        id_kelas INT NOT NULL,
        id_mapel INT NOT NULL,
        tanggal DATE NOT NULL,
        judul_tugas VARCHAR(200) NOT NULL,
        instruksi_tugas TEXT NOT NULL,
        alasan_berhalangan VARCHAR(150) DEFAULT NULL,
        batas_waktu DATETIME DEFAULT NULL,
        lampiran_file VARCHAR(255) DEFAULT NULL,
        lampiran_nama VARCHAR(255) DEFAULT NULL,
        tautan_materi VARCHAR(500) DEFAULT NULL,
        status ENUM('aktif','selesai') NOT NULL DEFAULT 'aktif',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_kbm_guru_tgl (id_guru, tanggal),
        INDEX idx_kbm_kelas_mapel (id_kelas, id_mapel)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
@$conn->query("
    CREATE TABLE IF NOT EXISTS tb_kbm_daring_pengumpulan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        id_tugas INT NOT NULL,
        id_siswa INT NOT NULL,
        catatan_siswa TEXT DEFAULT NULL,
        file_jawaban VARCHAR(255) DEFAULT NULL,
        file_nama VARCHAR(255) DEFAULT NULL,
        nilai DECIMAL(5,2) DEFAULT NULL,
        catatan_guru VARCHAR(255) DEFAULT NULL,
        id_nilai_harian INT DEFAULT NULL,
        submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_kbm_tugas_siswa (id_tugas, id_siswa),
        INDEX idx_kbm_sub_tugas (id_tugas),
        INDEX idx_kbm_sub_siswa (id_siswa)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
if ($active_siswa_menu === 'kbm_daring') {
    foreach ([
        'nilai'           => "ALTER TABLE tb_kbm_daring_pengumpulan ADD COLUMN nilai DECIMAL(5,2) DEFAULT NULL AFTER file_nama",
        'catatan_guru'    => "ALTER TABLE tb_kbm_daring_pengumpulan ADD COLUMN catatan_guru VARCHAR(255) DEFAULT NULL AFTER nilai",
        'id_nilai_harian' => "ALTER TABLE tb_kbm_daring_pengumpulan ADD COLUMN id_nilai_harian INT DEFAULT NULL AFTER catatan_guru",
    ] as $_kcol => $_kalter) {
        $_kchk = @$conn->query("SHOW COLUMNS FROM tb_kbm_daring_pengumpulan LIKE '{$_kcol}'");
        if ($_kchk && $_kchk->num_rows === 0) {
            @$conn->query($_kalter);
        }
    }
}

$kbm_daring_msg = '';
$kbm_daring_type = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_kbm_daring_siswa']) && $id_kelas_siswa) {
    $id_tugas_sub = (int)($_POST['id_tugas_kbm'] ?? 0);
    $catatan_sub  = trim((string)($_POST['catatan_siswa'] ?? ''));

    // Pastikan tugas memang untuk kelas siswa ini
    $valid_tugas = false;
    if ($id_tugas_sub > 0 && ($stChkT = @$conn->prepare("SELECT id FROM tb_kbm_daring_tugas WHERE id = ? AND id_kelas = ? LIMIT 1"))) {
        $stChkT->bind_param('ii', $id_tugas_sub, $id_kelas_siswa);
        if ($stChkT->execute() && $stChkT->get_result()->fetch_assoc()) {
            $valid_tugas = true;
        }
        $stChkT->close();
    }

    if (!$valid_tugas) {
        $kbm_daring_msg = 'Tugas tidak ditemukan untuk kelas kamu.';
        $kbm_daring_type = 'danger';
    } else {
        require_once __DIR__ . '/../../includes/kbm_daring_compress.php';
        $file_jwb = null;
        $file_nm  = null;
        $up_err   = '';
        $cmp_note = '';
        if (!empty($_FILES['file_jawaban']['name']) && (int)($_FILES['file_jawaban']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $dirJ = __DIR__ . '/../../uploads/kbm_daring/jawaban';
            // Kompres otomatis & konversi foto menjadi PDF agar guru bisa langsung melihat inline di browser
            $upRes = kbm_daring_save_uploaded_file($_FILES['file_jawaban'], $dirJ, 'jwb_' . $id_tugas_sub . '_' . $id_siswa, true);
            if (!$upRes['ok']) {
                $up_err = $upRes['error'] ?: 'Gagal mengunggah file jawaban.';
            } else {
                $file_jwb = $upRes['file_name'];
                $file_nm  = $upRes['orig_name'];
                if ($upRes['size_after'] > 0) {
                    $pdfLabel = !empty($upRes['converted_pdf']) ? 'PDF ' : '';
                    if ($upRes['compressed']) {
                        $hemat = (int)round((1 - ($upRes['size_after'] / max(1, $upRes['size_before']))) * 100);
                        $cmp_note = ' (' . $pdfLabel . 'Terkompresi: ' . kbm_daring_fmt_bytes($upRes['size_before']) . ' → ' . kbm_daring_fmt_bytes($upRes['size_after']) . ', hemat ' . $hemat . '%)';
                    } else {
                        $cmp_note = ' (' . $pdfLabel . 'Ukuran: ' . kbm_daring_fmt_bytes($upRes['size_after']) . ')';
                    }
                }
            }
        }

        if ($up_err !== '') {
            $kbm_daring_msg = $up_err;
            $kbm_daring_type = 'danger';
        } elseif ($catatan_sub === '' && $file_jwb === null) {
            $kbm_daring_msg = 'Isi catatan jawaban atau unggah foto/file tugas terlebih dahulu.';
            $kbm_daring_type = 'danger';
        } else {
            if ($stSub = @$conn->prepare("
                INSERT INTO tb_kbm_daring_pengumpulan (id_tugas, id_siswa, catatan_siswa, file_jawaban, file_nama)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    catatan_siswa = VALUES(catatan_siswa),
                    file_jawaban = COALESCE(VALUES(file_jawaban), file_jawaban),
                    file_nama = COALESCE(VALUES(file_nama), file_nama),
                    submitted_at = CURRENT_TIMESTAMP
            ")) {
                $stSub->bind_param('iisss', $id_tugas_sub, $id_siswa, $catatan_sub, $file_jwb, $file_nm);
                if ($stSub->execute()) {
                    $kbm_daring_msg = 'Jawaban tugas KBM Daring berhasil dikumpulkan!' . $cmp_note;
                    $kbm_daring_type = 'success';
                } else {
                    $kbm_daring_msg = 'Gagal menyimpan jawaban tugas.';
                    $kbm_daring_type = 'danger';
                }
                $stSub->close();
            }
        }
    }
}

$kbm_daring_list = [];
$kbm_daring_belum_count = 0;
if ($id_kelas_siswa) {
    if ($active_siswa_menu === 'kbm_daring') {
        if ($stKbm = @$conn->prepare("
            SELECT t.*, m.nama_mapel, g.nama_guru,
                   p.id AS pengumpulan_id, p.catatan_siswa, p.file_jawaban, p.file_nama, p.submitted_at, p.nilai AS nilai_kbm, p.catatan_guru
            FROM tb_kbm_daring_tugas t
            LEFT JOIN mapel m ON m.id_mapel = t.id_mapel
            LEFT JOIN guru g ON g.id_guru = t.id_guru
            LEFT JOIN tb_kbm_daring_pengumpulan p ON p.id_tugas = t.id AND p.id_siswa = ?
            WHERE t.id_kelas = ?
            ORDER BY t.status ASC, t.tanggal DESC, t.id DESC
        ")) {
            $stKbm->bind_param('ii', $id_siswa, $id_kelas_siswa);
            if ($stKbm->execute()) {
                $resKbm = $stKbm->get_result();
                while ($rkbm = $resKbm->fetch_assoc()) {
                    $kbm_daring_list[] = $rkbm;
                    if (($rkbm['status'] ?? 'aktif') === 'aktif' && empty($rkbm['pengumpulan_id'])) {
                        $kbm_daring_belum_count++;
                    }
                }
            }
            $stKbm->close();
        }
    } else {
        if ($stKbmCnt = @$conn->prepare("
            SELECT COUNT(*) AS c
            FROM tb_kbm_daring_tugas t
            LEFT JOIN tb_kbm_daring_pengumpulan p ON p.id_tugas = t.id AND p.id_siswa = ?
            WHERE t.id_kelas = ? AND t.status = 'aktif' AND p.id IS NULL
        ")) {
            $stKbmCnt->bind_param('ii', $id_siswa, $id_kelas_siswa);
            if ($stKbmCnt->execute()) {
                $kbm_daring_belum_count = (int)($stKbmCnt->get_result()->fetch_assoc()['c'] ?? 0);
            }
            $stKbmCnt->close();
        }
    }
}

// Proses upload foto baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['foto_profile'])) {
    $upload_dir = '../../uploads/foto_siswa/';
    // Buat folder jika belum ada
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $file = $_FILES['foto_profile'];
    $file_error = $file['error'];
    
    // Cek error upload
    if ($file_error !== UPLOAD_ERR_OK) {
        $upload_errors = [
            UPLOAD_ERR_INI_SIZE => 'File terlalu besar',
            UPLOAD_ERR_FORM_SIZE => 'File terlalu besar',
            UPLOAD_ERR_PARTIAL => 'File hanya terupload sebagian',
            UPLOAD_ERR_NO_FILE => 'Tidak ada file yang dipilih',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder temporary tidak ditemukan',
            UPLOAD_ERR_CANT_WRITE => 'Gagal menulis file ke disk',
            UPLOAD_ERR_EXTENSION => 'Upload dihentikan oleh extension'
        ];
        $message = "❌ Gagal upload: " . ($upload_errors[$file_error] ?? 'Error tidak diketahui');
    } else {
        // Validasi tipe file
        $allowed_types = ['image/jpeg', 'image/png', 'image/webp'];
        $file_type = mime_content_type($file['tmp_name']);
        if (!in_array($file_type, $allowed_types)) {
            $message = "❌ Format file tidak didukung. Hanya JPG, PNG, dan WEBP yang diizinkan.";
        } else {
            // Generate nama file unik
            $file_ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $new_filename = 'siswa_' . $id_siswa . '_' . time() . '.' . $file_ext;
            $upload_path = $upload_dir . $new_filename;
            $db_path = 'uploads/foto_siswa/' . $new_filename;
            
            // Pindahkan file
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                // Hapus foto lama jika ada
                if (!empty($foto_siswa) && file_exists('../../' . $foto_siswa)) {
                    unlink('../../' . $foto_siswa);
                }
                // Update database
                $stmt_update = $conn->prepare("UPDATE tb_siswa SET foto_siswa = ? WHERE id_siswa = ?");
                if ($stmt_update) {
                    $stmt_update->bind_param("si", $db_path, $id_siswa);
                    if ($stmt_update->execute()) {
                        $message = ""; // Pesan sukses dihilangkan
                        $foto_siswa = $db_path;
                    } else {
                        $message = "❌ Gagal update database: " . $stmt_update->error;
                    }
                    $stmt_update->close();
                } else {
                    $message = "❌ Error prepare update: " . $conn->error;
                }
            } else {
                $message = "❌ Gagal memindahkan file. Periksa permission folder uploads/foto_siswa/";
            }
        }
    }
}

// SPA Modular Mode: kembalikan HANYA konten modul aktif tanpa shell HTML/sidebar/CSS
if (!empty($_GET['spa']) && $_GET['spa'] === '1') {
    $modFile = __DIR__ . '/modules/tab_' . $active_siswa_menu . '.php';
    if (is_file($modFile)) {
        include $modFile;
    } else {
        include __DIR__ . '/modules/tab_beranda.php';
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard OSIS</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<link rel="stylesheet" href="../../assets/css/siswa-dashboard.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/siswa-dashboard.css') ?: time() ?>">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
</head>
<body>
     <div class="status-bar"></div>
     <button class="sidebar-toggle" id="sidebarToggle" type="button" aria-controls="sidebar" aria-expanded="false" aria-label="Buka menu" style="position: fixed; left: 195px; top: 85px; z-index: 1003; pointer-events: auto;">
         <span class="sidebar-toggle-symbol" aria-hidden="true">
             <span class="sidebar-toggle-divider"></span>
             <i class="bi bi-chevron-double-left"></i>
         </span>
         <i class="sidebar-toggle-mobile-icon bi bi-list" aria-hidden="true"></i>
     </button>
     <aside class="sidebar" id="sidebar">
         <div class="brand" style="margin-bottom: 20px; padding: 0;">
         </div>
         <form method="POST" enctype="multipart/form-data">
             <input type="file" id="foto_profile_sidebar" name="foto_profile" accept="image/jpeg,image/png,image/webp" onchange="this.form.submit();" style="display: none;">
         </form>
         <nav class="nav-group">
            <a href="dashboard.php" class="nav-item <?= $active_siswa_menu === 'beranda' ? 'active' : '' ?>" <?= $active_siswa_menu === 'beranda' ? 'aria-current="page"' : '' ?>><i class="bi bi-speedometer2" aria-hidden="true"></i><span class="nav-label">Dashboard</span></a>
            <a href="dashboard.php?menu=pengumuman" class="nav-item <?= $active_siswa_menu === 'pengumuman' ? 'active' : '' ?>" <?= $active_siswa_menu === 'pengumuman' ? 'aria-current="page"' : '' ?>>
                <i class="bi bi-megaphone-fill" aria-hidden="true"></i><span class="nav-label">Pengumuman</span>
                <?php if ($pengumuman_kegiatan_count > 0): ?>
                    <span class="nav-badge" title="Ada <?= $pengumuman_kegiatan_count ?> pengumuman kegiatan sekolah"><?= $pengumuman_kegiatan_count ?></span>
                <?php endif; ?>
            </a>
            <div class="nav-item has-submenu" style="display: flex; align-items: center; cursor: pointer;">
                <i class="bi bi-box2-heart" aria-hidden="true"></i>
                <span class="nav-label">Pemilihan</span>
                <i class="bi bi-chevron-down submenu-arrow" aria-hidden="true" style="margin-left: auto; transition: transform 0.2s;"></i>
            </div>
            <div class="submenu" style="display: none; flex-direction: column; padding-left: 40px; margin-bottom: 5px;">
                <a href="<?= $osis_url ?>" class="nav-item" style="padding: 8px 12px;"><i class="bi bi-person-badge" aria-hidden="true"></i><span class="nav-label">OSIS</span></a>
                <a href="<?= $mpk_url ?>" class="nav-item" style="padding: 8px 12px;"><i class="bi bi-people" aria-hidden="true"></i><span class="nav-label">MPK</span></a>
                <a href="<?= $satgas_url ?>" class="nav-item" style="padding: 8px 12px;"><i class="bi bi-shield-check" aria-hidden="true"></i><span class="nav-label">Satgas</span></a>
            </div>
            <a href="cek_fisik.php" class="nav-item"><i class="bi bi-heart-pulse" aria-hidden="true"></i><span class="nav-label">Cek Kondisi Fisik</span></a>
            <a href="asesmen_bpbk.php" class="nav-item">
                <i class="bi bi-clipboard2-pulse" aria-hidden="true"></i><span class="nav-label">Asesmen BP BK</span>
                <?php if ($jadwal_asesmen_count > 0): ?>
                    <span class="nav-badge" title="Ada sebuah jadwal asesmen"><?= $jadwal_asesmen_count ?></span>
                <?php endif; ?>
            </a>
            <?php if ($has_tka_or_abm): ?>
            <a href="dashboard.php?menu=tka_abm" class="nav-item <?= $active_siswa_menu === 'tka_abm' ? 'active' : '' ?>" <?= $active_siswa_menu === 'tka_abm' ? 'aria-current="page"' : '' ?>>
                <i class="bi bi-file-earmark-pdf-fill" aria-hidden="true"></i><span class="nav-label">Hasil TKA &amp; ABM</span>
                <span class="nav-badge" title="Hasil TKA/ABM tersedia"><?= $cnt_tka_abm_items ?></span>
            </a>
            <?php endif; ?>
            <a href="dashboard.php?menu=kotak_saran" class="nav-item <?= $active_siswa_menu === 'kotak_saran' ? 'active' : '' ?>" <?= $active_siswa_menu === 'kotak_saran' ? 'aria-current="page"' : '' ?>>
                <i class="bi bi-chat-heart-fill" aria-hidden="true"></i><span class="nav-label">Kotak Saran</span>
                <?php if ($unread_respon_bk_count > 0): ?>
                    <span class="nav-badge" title="Ada balasan baru"><?= $unread_respon_bk_count ?></span>
                <?php endif; ?>
            </a>
            <a href="dashboard.php?menu=kbm_daring" class="nav-item <?= $active_siswa_menu === 'kbm_daring' ? 'active' : '' ?>" <?= $active_siswa_menu === 'kbm_daring' ? 'aria-current="page"' : '' ?>>
                <i class="bi bi-laptop-fill" aria-hidden="true"></i><span class="nav-label">KBM Daring</span>
                <?php if ($kbm_daring_belum_count > 0): ?>
                    <span class="nav-badge" title="Ada tugas KBM Daring belum dikumpulkan"><?= $kbm_daring_belum_count ?></span>
                <?php endif; ?>
            </a>
            <?php if (!empty($quiz_kelas_list)): ?>
            <a href="dashboard.php?menu=quiz" class="nav-item <?= $active_siswa_menu === 'quiz' ? 'active' : '' ?>" <?= $active_siswa_menu === 'quiz' ? 'aria-current="page"' : '' ?>>
                <i class="bi bi-ui-checks-grid" aria-hidden="true"></i><span class="nav-label">Evaluasi / Quiz</span>
                <?php if ($quiz_belum_count > 0): ?>
                    <span class="nav-badge" title="Ada quiz yang belum dikerjakan"><?= $quiz_belum_count ?></span>
                <?php endif; ?>
            </a>
            <?php endif; ?>
            <a href="dashboard.php?menu=pkl" class="nav-item <?= $active_siswa_menu === 'pkl' ? 'active' : '' ?>" <?= $active_siswa_menu === 'pkl' ? 'aria-current="page"' : '' ?>>
                <i class="bi bi-briefcase-fill" aria-hidden="true"></i><span class="nav-label">Informasi PKL</span>
            </a>
            <a href="dashboard.php?menu=eperpus" class="nav-item <?= $active_siswa_menu === 'eperpus' ? 'active' : '' ?>" <?= $active_siswa_menu === 'eperpus' ? 'aria-current="page"' : '' ?>>
                <i class="bi bi-book-half" aria-hidden="true"></i><span class="nav-label">ePerpus</span>
                <?php if ($eperpus_aktif_count > 0): ?>
                    <span class="nav-badge" title="Kamu memiliki <?= $eperpus_aktif_count ?> buku yang sedang dipinjam"><?= $eperpus_aktif_count ?></span>
                <?php endif; ?>
            </a>
            <a href="../../lab_bahasa.php" class="nav-item" id="navLabBahasaLink">
                <i class="bi bi-headphones" aria-hidden="true"></i><span class="nav-label">Virtual Lab Bahasa</span>
                <?php if (!empty($lab_live_rooms_siswa)): ?>
                    <span class="nav-badge" id="navLabLiveBadge" style="background:#ef4444;color:#fff;" title="Siaran Audio Live Guru sedang berlangsung">LIVE</span>
                <?php elseif ($lab_bahasa_aktif_count > 0): ?>
                    <span class="nav-badge" id="navLabLiveBadge" title="Ada sesi Virtual Lab Bahasa yang belum dikerjakan"><?= $lab_bahasa_aktif_count ?></span>
                <?php else: ?>
                    <span class="nav-badge" id="navLabLiveBadge" style="display:none;background:#ef4444;color:#fff;">LIVE</span>
                <?php endif; ?>
            </a>
            <a href="test_koran.php" class="nav-item"><i class="bi bi-journal-check" aria-hidden="true"></i><span class="nav-label">Test Kraepelin</span></a>
            <div class="nav-item has-submenu" style="display: flex; align-items: center; cursor: pointer;">
                <i class="bi bi-mortarboard-fill" aria-hidden="true"></i>
                <span class="nav-label">Alumni</span>
                <?php if ($bkk_lowongan_aktif_cnt > 0): ?>
                    <span class="nav-badge" title="Ada lowongan BKK aktif"><?= $bkk_lowongan_aktif_cnt ?></span>
                <?php endif; ?>
                <i class="bi bi-chevron-down submenu-arrow" aria-hidden="true" style="margin-left: auto; transition: transform 0.2s;"></i>
            </div>
            <div class="submenu" style="display: none; flex-direction: column; padding-left: 40px; margin-bottom: 5px;">
                <a href="bkk.php" class="nav-item" style="padding: 8px 12px;"><i class="bi bi-briefcase-fill" aria-hidden="true"></i><span class="nav-label">BKK</span></a>
                <a href="tracer_study.php" class="nav-item" style="padding: 8px 12px;"><i class="bi bi-clipboard2-data-fill" aria-hidden="true"></i><span class="nav-label">Tracer Study</span></a>
            </div>
            <?php if ($is_pkl_eligible): ?>
            <div class="nav-item has-submenu" style="display: flex; align-items: center; cursor: pointer;">
                <i class="bi bi-briefcase-fill" aria-hidden="true"></i>
                <span class="nav-label">PKL</span>
                <?php if (!$pkl_absen_today): ?>
                    <span class="nav-badge" title="Belum absen PKL hari ini">!</span>
                <?php endif; ?>
                <i class="bi bi-chevron-down submenu-arrow" aria-hidden="true" style="margin-left: auto; transition: transform 0.2s;"></i>
            </div>
            <div class="submenu" style="display: none; flex-direction: column; padding-left: 40px; margin-bottom: 5px;">
                <a href="pkl_monitoring.php" class="nav-item" style="padding: 8px 12px;">
                    <i class="bi bi-camera-fill" aria-hidden="true"></i><span class="nav-label">Absensi &amp; Jurnal PKL</span>
                    <?php if (!$pkl_absen_today): ?>
                        <span class="nav-badge" title="Belum absen PKL hari ini">!</span>
                    <?php endif; ?>
                </a>
                <a href="pkl_laporan.php" class="nav-item" style="padding: 8px 12px;">
                    <i class="bi bi-file-earmark-arrow-up-fill" aria-hidden="true"></i><span class="nav-label">Upload Laporan PKL</span>
                </a>
            </div>
            <?php endif; ?>
            <?php if ($is_satgas): ?>
            <a href="../../dashboard/satgas/index.php" class="nav-item">
                <i class="bi bi-shield-fill-check" aria-hidden="true"></i><span class="nav-label">Tugas Satgas</span>
                <span class="nav-badge" title="Tugas Tambahan Satgas Kedisiplinan">SATGAS</span>
            </a>
            <?php endif; ?>
            <?php if ($is_km): ?>
            <a href="../../dashboard/siswa.php" class="nav-item"><i class="bi bi-calendar-check" aria-hidden="true"></i><span class="nav-label">Kelola Absensi</span></a>
            <?php endif; ?>
            <a href="../../dashboard/logout.php" class="nav-item logout"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span class="nav-label">Logout</span></a>
        </nav>
        <script>
            // Fungsi untuk membuka/tutup submenu
            document.querySelectorAll('.has-submenu').forEach(item => {
                item.addEventListener('click', function() {
                    // Cari submenu yang berada tepat setelah elemen has-submenu
                    const submenu = this.nextElementSibling;
                    const arrow = this.querySelector('.submenu-arrow');
                    if (submenu && submenu.classList.contains('submenu')) {
                        if (submenu.style.display === 'none' || submenu.style.display === '') {
                            submenu.style.display = 'flex';
                            arrow.style.transform = 'rotate(180deg)';
                        } else {
                            submenu.style.display = 'none';
                            arrow.style.transform = 'rotate(0deg)';
                        }
                    }
                });
            });
        </script>
    </aside>
    <div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>

        <main class="main" id="siswaMainContent">
        <?php
            $modFile = __DIR__ . '/modules/tab_' . $active_siswa_menu . '.php';
            if (is_file($modFile)) {
                include $modFile;
            } else {
                include __DIR__ . '/modules/tab_beranda.php';
            }
        ?>
    </main>
    <script src="../../assets/js/siswa-dashboard-spa.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/siswa-dashboard-spa.js') ?: time() ?>"></script>
</body>
</html>