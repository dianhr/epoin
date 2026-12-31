<?php
/**
 * JSON API Beranda Guru (SPA Ringan)
 * Memuat KPI, Guru Favorit Bulan Ini, Foto Kondisi Kelas, Warta Sekolah,
 * Daftar Guru Asesi (Asesor PBM), dan Riwayat Self-Assessment PBM secara asinkron.
 */
date_default_timezone_set('Asia/Jakarta');
error_reporting(0);
ini_set('display_errors', '0');
ob_start();
session_start();
header('Content-Type: application/json; charset=utf-8');

include '../config/koneksi.php';

$sess_level = strtolower(trim((string)($_SESSION['level'] ?? '')));
if (!in_array($sess_level, ['guru', 'walas'], true)) {
    if (ob_get_length()) ob_clean();
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Sesi tidak valid. Silakan login kembali.']);
    exit;
}

$id_guru = (int)($_SESSION['id_guru'] ?? 0);
session_write_close();
$tanggal_today = date('Y-m-d');
$bulanIndo = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$blnShort = [1=>'Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];

// 1. KPI Kehadiran & Poin
$total_siswa = 0;
if ($rTs = @$conn->query("SELECT COUNT(*) AS total FROM tb_siswa")) {
    $total_siswa = (int)($rTs->fetch_assoc()['total'] ?? 0);
}

$hadir_pct = 0.0;
$alfa_pct = 0.0;
$total_checked = 0;
if ($stAtt = @$conn->prepare("
    SELECT
        COUNT(CASE WHEN status = 'Hadir' THEN 1 END) AS hadir_count,
        COUNT(CASE WHEN status = 'Alfa' THEN 1 END) AS alfa_count,
        COUNT(DISTINCT id_siswa) AS total_checked
    FROM absensi
    WHERE tanggal = ?
")) {
    $stAtt->bind_param('s', $tanggal_today);
    if ($stAtt->execute() && ($ra = $stAtt->get_result()->fetch_assoc())) {
        $hadir_count = (int)($ra['hadir_count'] ?? 0);
        $alfa_count = (int)($ra['alfa_count'] ?? 0);
        $total_checked = (int)($ra['total_checked'] ?? 0);
        if ($total_siswa > 0) {
            $hadir_pct = round(($hadir_count / $total_siswa) * 100, 1);
            $alfa_pct = round(($alfa_count / $total_siswa) * 100, 1);
        }
    }
    $stAtt->close();
}
$pending_attend = max(0, $total_siswa - $total_checked);

$total_poin = 0;
$avg_poin = 0.0;
if ($rPoin = @$conn->query("
    SELECT COALESCE(SUM(poin), 0) AS total_poin, COUNT(DISTINCT id_siswa) AS sw_cnt
    FROM poin
    WHERE tanggal >= DATE_SUB(NOW(), INTERVAL 7 DAY)
")) {
    if ($rp = $rPoin->fetch_assoc()) {
        $total_poin = (int)($rp['total_poin'] ?? 0);
        $sw_cnt = (int)($rp['sw_cnt'] ?? 0);
        $avg_poin = $sw_cnt > 0 ? round($total_poin / $sw_cnt, 1) : 0.0;
    }
}

// 2. Apresiasi Guru Favorit Bulan Ini
$guru_fav_bulan_siswa = 0;
$guru_fav_total_siswa = 0;
$guru_fav_ym = date('Y-m');
if (file_exists(__DIR__ . '/../includes/bk_kotak_saran_db.php')) {
    require_once __DIR__ . '/../includes/bk_kotak_saran_db.php';
    if (function_exists('bk_kotak_saran_ensure_tables')) {
        bk_kotak_saran_ensure_tables($conn);
    }
}
if ($id_guru > 0) {
    if ($stGfB = @$conn->prepare("SELECT COUNT(DISTINCT id_siswa) AS jml FROM bk_kotak_saran WHERE id_guru_favorit = ? AND DATE_FORMAT(created_at, '%Y-%m') = ?")) {
        $stGfB->bind_param('is', $id_guru, $guru_fav_ym);
        if ($stGfB->execute() && ($rg = $stGfB->get_result()->fetch_assoc())) {
            $guru_fav_bulan_siswa = (int)($rg['jml'] ?? 0);
        }
        $stGfB->close();
    }
    if ($stGfT = @$conn->prepare("SELECT COUNT(DISTINCT id_siswa) AS jml FROM bk_kotak_saran WHERE id_guru_favorit = ?")) {
        $stGfT->bind_param('i', $id_guru);
        if ($stGfT->execute() && ($rg = $stGfT->get_result()->fetch_assoc())) {
            $guru_fav_total_siswa = (int)($rg['jml'] ?? 0);
        }
        $stGfT->close();
    }
}

// 3. Foto Kondisi Kelas (Hari ini + fallback terbaru, caption Nama Kelas + Jam Kirim)
$kelasNamaById = [];
if ($resK = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas")) {
    while ($rk = $resK->fetch_assoc()) {
        $kelasNamaById[(int)$rk['id_kelas']] = (string)$rk['nama_kelas'];
    }
}

$fotoFiles = [];
$fotoMetaByFile = [];
$dir = '../uploads/fotokelas/';
if (is_dir($dir)) {
    try {
        $stFp = $conn->prepare("
            SELECT a.foto_kondisi, MAX(k.nama_kelas) AS nama_kelas, MAX(a.tanggal) AS tgl_absen
            FROM absensi a
            LEFT JOIN tb_siswa s ON s.id_siswa = a.id_siswa
            LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE a.tanggal = ? AND a.foto_kondisi IS NOT NULL AND a.foto_kondisi != ''
            GROUP BY a.foto_kondisi
            ORDER BY a.foto_kondisi DESC
        ");
        if ($stFp) {
            $stFp->bind_param('s', $tanggal_today);
            $stFp->execute();
            $resFp = $stFp->get_result();
            while ($rf = $resFp->fetch_assoc()) {
                $fn = (string)$rf['foto_kondisi'];
                if (file_exists($dir . $fn)) {
                    $fotoFiles[] = $fn;
                    $fotoMetaByFile[$fn] = [
                        'nama_kelas' => trim((string)($rf['nama_kelas'] ?? '')),
                        'tanggal' => trim((string)($rf['tgl_absen'] ?? '')),
                    ];
                }
            }
            $stFp->close();
        }
    } catch (Throwable $e) {
        error_log('api_beranda todayPhotos: ' . $e->getMessage());
    }

    // Fallback cepat berbasis DB (hindari glob + filemtime ribuan file di Windows NTFS)
    if (empty($fotoFiles)) {
        try {
            $resFb = @$conn->query("
                SELECT a.foto_kondisi, MAX(k.nama_kelas) AS nama_kelas, MAX(a.tanggal) AS tgl_absen
                FROM absensi a
                LEFT JOIN tb_siswa s ON s.id_siswa = a.id_siswa
                LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
                WHERE a.foto_kondisi IS NOT NULL AND a.foto_kondisi != ''
                GROUP BY a.foto_kondisi
                ORDER BY MAX(a.tanggal) DESC, a.foto_kondisi DESC
                LIMIT 16
            ");
            if ($resFb) {
                while ($rf = $resFb->fetch_assoc()) {
                    $fn = (string)$rf['foto_kondisi'];
                    if (is_file($dir . $fn)) {
                        $fotoFiles[] = $fn;
                        $fotoMetaByFile[$fn] = [
                            'nama_kelas' => trim((string)($rf['nama_kelas'] ?? '')),
                            'tanggal' => trim((string)($rf['tgl_absen'] ?? '')),
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('api_beranda fallbackPhotos: ' . $e->getMessage());
        }
    }
}

$foto_kelas = [];
foreach ($fotoFiles as $fn) {
    $base = pathinfo($fn, PATHINFO_FILENAME);
    $parts = explode('_', $base);
    $idk = isset($parts[0]) && ctype_digit($parts[0]) ? (int)$parts[0] : 0;

    $namaKelas = !empty($fotoMetaByFile[$fn]['nama_kelas'])
        ? $fotoMetaByFile[$fn]['nama_kelas']
        : ($idk > 0 && isset($kelasNamaById[$idk]) ? $kelasNamaById[$idk] : ($idk > 0 ? 'Kelas #' . $idk : 'Foto Kelas'));

    $tglFoto = '';
    $jamFoto = '';
    if (preg_match('/^(\d+)_(\d{4}-\d{2}-\d{2})_(\d{2})-(\d{2})(?:-(\d{2}))?/', $base, $m)) {
        $tglFoto = $m[2];
        $jamFoto = $m[3] . ':' . $m[4];
    } else {
        $mtime = @filemtime($dir . $fn);
        if ($mtime) {
            $tglFoto = date('Y-m-d', $mtime);
            $jamFoto = date('H:i', $mtime);
        }
    }

    $waktuLabel = $jamFoto !== '' ? ($jamFoto . ' WIB') : '';
    if ($tglFoto !== '' && $tglFoto !== $tanggal_today) {
        $ts = strtotime($tglFoto);
        if ($ts) {
            $tglShort = date('d', $ts) . ' ' . ($blnShort[(int)date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
            $waktuLabel = trim($tglShort . ($waktuLabel !== '' ? ', ' . $waktuLabel : ''));
        }
    }

    $foto_kelas[] = [
        'file' => $fn,
        'src' => '../uploads/fotokelas/' . $fn,
        'nama_kelas' => $namaKelas,
        'jam' => $jamFoto !== '' ? ($jamFoto . ' WIB') : '',
        'waktu_label' => $waktuLabel,
        'caption_plain' => $namaKelas . ($waktuLabel !== '' ? ' • ' . $waktuLabel : ''),
    ];
}

// 4. Warta Sekolah (Berita terbaru)
$berita = [];
if ($resBr = @$conn->query("SELECT judul, created_at FROM berita WHERE status = 'publish' ORDER BY created_at DESC LIMIT 4")) {
    while ($rb = $resBr->fetch_assoc()) {
        $berita[] = [
            'judul' => (string)($rb['judul'] ?? '-'),
            'tanggal' => !empty($rb['created_at']) ? date('d M Y', strtotime($rb['created_at'])) : '-',
        ];
    }
}

// 5. Self-Assessment & Daftar Guru Asesi (Observasi PBM)
$self_obs = [];
$asesi_obs = [];
if (file_exists(__DIR__ . '/../dashboard/observasipbm/observasi_db.php')) {
    require_once __DIR__ . '/../dashboard/observasipbm/observasi_db.php';
    try {
        obs_ensure_tables($conn);
        $rawSelf = obs_list($conn, 5, 'self_assessment', $id_guru);
        $rawSup  = obs_list($conn, 20, 'observasi', $id_guru);
        $rawAsesi = obs_asesor_dashboard_list($conn, $id_guru);

        foreach ($rawSelf as $obs) {
            $obsMapelLow = strtolower(trim((string)($obs['mapel'] ?? '')));
            $obsTp       = trim((string)($obs['tahun_pelajaran'] ?? ''));
            $matchedSup  = null;
            foreach ($rawSup as $so) {
                $soMapelLow = strtolower(trim((string)($so['mapel'] ?? '')));
                $soTp       = trim((string)($so['tahun_pelajaran'] ?? ''));
                if (($obsTp === '' || $soTp === '' || $obsTp === $soTp) && ($obsMapelLow === '' || $soMapelLow === '' || $obsMapelLow === $soMapelLow)) {
                    $matchedSup = $so;
                    break;
                }
            }
            if ($matchedSup === null) {
                foreach ($rawSup as $so) {
                    if ($obsTp === '' || trim((string)($so['tahun_pelajaran'] ?? '')) === $obsTp) {
                        $matchedSup = $so;
                        break;
                    }
                }
            }
            $self_obs[] = [
                'id_observasi' => (int)$obs['id_observasi'],
                'mapel' => (string)($obs['mapel'] ?: '-'),
                'tanggal_observasi' => (string)($obs['tanggal_observasi'] ?: '-'),
                'tahun_pelajaran' => (string)($obs['tahun_pelajaran'] ?: '-'),
                'nilai_rata' => round((float)$obs['nilai_rata'], 2),
                'predikat' => (string)($obs['predikat'] ?: '-'),
                'sudah_diobservasi' => $matchedSup !== null,
                'sup_info' => $matchedSup
                    ? ('Nilai Observasi Supervisor: ' . number_format((float)$matchedSup['nilai_rata'], 2) . ' (' . ($matchedSup['predikat'] ?: '-') . ')')
                    : '',
            ];
        }

        foreach ($rawAsesi as $as) {
            $sf = $as['self_last'];
            $ob = $as['obs_last'];
            $asesi_obs[] = [
                'id_guru' => (int)$as['id_guru'],
                'nama_guru' => (string)$as['nama_guru'],
                'nip' => (string)($as['nip'] ?: '-'),
                'mapel' => (string)($as['mapel'] ?: '-'),
                'self_last' => $sf ? [
                    'nilai_rata' => round((float)$sf['nilai_rata'], 1),
                    'predikat' => (string)($sf['predikat'] ?: '-'),
                ] : null,
                'obs_last' => $ob ? [
                    'id_observasi' => (int)$ob['id_observasi'],
                    'nilai_rata' => round((float)$ob['nilai_rata'], 1),
                    'predikat' => (string)($ob['predikat'] ?: '-'),
                    'tanggal_observasi' => (string)($ob['tanggal_observasi'] ?: ''),
                ] : null,
            ];
        }
    } catch (Throwable $e) {
        error_log('api_beranda observasi: ' . $e->getMessage());
    }
}

if (ob_get_length()) ob_clean();
echo json_encode([
    'status' => 'success',
    'tanggal_label' => date('d:m:Y'),
    'kpi' => [
        'hadir_pct' => $hadir_pct,
        'alfa_pct' => $alfa_pct,
        'total_checked' => $total_checked,
        'total_siswa' => $total_siswa,
        'pending_attend' => $pending_attend,
        'total_poin' => $total_poin,
        'avg_poin' => $avg_poin,
        'self_obs_count' => count($self_obs),
    ],
    'guru_favorit' => [
        'bulan_label' => ($bulanIndo[(int)date('n')] ?? date('M')) . ' ' . date('Y'),
        'bulan_siswa' => $guru_fav_bulan_siswa,
        'total_siswa' => $guru_fav_total_siswa,
    ],
    'foto_kelas' => $foto_kelas,
    'berita' => $berita,
    'asesi_obs' => $asesi_obs,
    'self_obs' => $self_obs,
], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
