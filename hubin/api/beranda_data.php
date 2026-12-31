<?php
/**
 * JSON API untuk SPA Hydrated Dashboard Hubin (hubin/index.php)
 * Mengembalikan statistik KPI PKL/DUDI, daftar serapan DUDI, dan 15 penempatan PKL terbaru.
 */
date_default_timezone_set('Asia/Jakarta');
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../_auth.php';
require_once __DIR__ . '/../_layout.php';

// Cek autentikasi Hubin menggunakan helper resmi (mendukung multi-role) tanpa redirect HTML
if (!hubin_has_access()) {
    http_response_code(401);
    echo json_encode(['status' => 'unauthorized', 'message' => 'Sesi login berakhir atau tidak memiliki akses Hubin.']);
    exit;
}

$today = date('Y-m-d');

// 1. KPI Statistik PKL & DUDI
$total_peserta_pkl = 0;
$pkl_berlangsung   = 0;
$pkl_selesai       = 0;
$total_perusahaan  = 0;
$total_pembimbing  = 0;

if ($r = @$conn->query("SELECT COUNT(*) AS c FROM data_pkl")) {
    $total_peserta_pkl = (int)($r->fetch_assoc()['c'] ?? 0);
}
if ($st = @$conn->prepare("SELECT COUNT(*) AS c FROM data_pkl WHERE mulai IS NOT NULL AND akhir IS NOT NULL AND ? BETWEEN mulai AND akhir")) {
    $st->bind_param('s', $today);
    if ($st->execute()) {
        $pkl_berlangsung = (int)($st->get_result()->fetch_assoc()['c'] ?? 0);
    }
    $st->close();
}
if ($st2 = @$conn->prepare("SELECT COUNT(*) AS c FROM data_pkl WHERE akhir IS NOT NULL AND akhir < ?")) {
    $st2->bind_param('s', $today);
    if ($st2->execute()) {
        $pkl_selesai = (int)($st2->get_result()->fetch_assoc()['c'] ?? 0);
    }
    $st2->close();
}
if ($r = @$conn->query("SELECT COUNT(*) AS c FROM perusahaan")) {
    $total_perusahaan = (int)($r->fetch_assoc()['c'] ?? 0);
}
if ($r = @$conn->query("SELECT COUNT(DISTINCT id_guru) AS c FROM data_pkl WHERE id_guru IS NOT NULL AND id_guru > 0")) {
    $total_pembimbing = (int)($r->fetch_assoc()['c'] ?? 0);
}

// 2. Semua Perusahaan / DUDI berdasarkan serapan siswa PKL
$top_dudi_raw   = [];
$max_dudi_siswa = 1;
if ($rD = @$conn->query("
    SELECT p.id_perusahaan, p.nama_perusahaan, p.alamat, COUNT(dp.id_pkl) AS jml_siswa
    FROM perusahaan p
    LEFT JOIN data_pkl dp ON dp.id_perusahaan = p.id_perusahaan
    GROUP BY p.id_perusahaan, p.nama_perusahaan, p.alamat
    ORDER BY jml_siswa DESC, p.nama_perusahaan ASC
")) {
    while ($row = $rD->fetch_assoc()) {
        $jml = (int)$row['jml_siswa'];
        if ($jml > $max_dudi_siswa) {
            $max_dudi_siswa = $jml;
        }
        $top_dudi_raw[] = [
            'id_perusahaan'   => (int)$row['id_perusahaan'],
            'nama_perusahaan' => (string)($row['nama_perusahaan'] ?? ''),
            'alamat'          => (string)($row['alamat'] ?? ''),
            'jml_siswa'       => $jml,
        ];
    }
}

$top_dudi = [];
foreach ($top_dudi_raw as $d) {
    $d['pct'] = $max_dudi_siswa > 0 ? (int)round(($d['jml_siswa'] / $max_dudi_siswa) * 100) : 0;
    $top_dudi[] = $d;
}

// 3. 15 Peserta PKL Terbaru
$recent_pkl = [];
if ($rP = @$conn->query("
    SELECT dp.id_pkl, dp.mulai, dp.akhir, dp.nilai_pkl,
           s.nama_siswa, s.nis, k.nama_kelas,
           p.nama_perusahaan, g.nama_guru
    FROM data_pkl dp
    LEFT JOIN tb_siswa s ON s.id_siswa = dp.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN perusahaan p ON p.id_perusahaan = dp.id_perusahaan
    LEFT JOIN guru g ON g.id_guru = dp.id_guru
    ORDER BY dp.id_pkl DESC
    LIMIT 15
")) {
    while ($rp = $rP->fetch_assoc()) {
        $stLbl = 'Terjadwal';
        $stCls = 'bg-secondary-subtle text-secondary';
        if (!empty($rp['mulai']) && !empty($rp['akhir'])) {
            if ($today < $rp['mulai']) {
                $stLbl = 'Belum Mulai';
                $stCls = 'bg-info-subtle text-info-emphasis';
            } elseif ($today > $rp['akhir']) {
                $stLbl = 'Selesai';
                $stCls = 'bg-success-subtle text-success';
            } else {
                $stLbl = 'Berlangsung';
                $stCls = 'bg-primary-subtle text-primary';
            }
        }

        $recent_pkl[] = [
            'id_pkl'          => (int)$rp['id_pkl'],
            'nama_siswa'      => (string)($rp['nama_siswa'] ?: '-'),
            'nis'             => (string)($rp['nis'] ?? ''),
            'nama_kelas'      => (string)($rp['nama_kelas'] ?: '-'),
            'nama_perusahaan' => (string)($rp['nama_perusahaan'] ?: '-'),
            'nama_guru'       => (string)($rp['nama_guru'] ?: 'Belum ditentukan'),
            'mulai_indo'      => hubin_tgl_indo($rp['mulai'] ?? null),
            'akhir_indo'      => hubin_tgl_indo($rp['akhir'] ?? null),
            'status_label'    => $stLbl,
            'status_class'    => $stCls,
        ];
    }
}

echo json_encode([
    'status'     => 'success',
    'updated_at' => date('H:i:s'),
    'kpi'        => [
        'total_peserta_pkl' => $total_peserta_pkl,
        'pkl_berlangsung'   => $pkl_berlangsung,
        'pkl_selesai'       => $pkl_selesai,
        'total_perusahaan'  => $total_perusahaan,
        'total_pembimbing'  => $total_pembimbing,
    ],
    'top_dudi'   => $top_dudi,
    'recent_pkl' => $recent_pkl,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if (isset($conn)) {
    $conn->close();
}
