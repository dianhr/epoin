<?php
/**
 * Router JSON/AJAX untuk SPA Modular Dashboard Kajur.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/api/_init.php';

$ctx = kajur_bootstrap_context($conn, true);

// Aksi POST: Simpan Nilai PKL via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'simpan_nilai_pkl') {
    require_once __DIR__ . '/api/modul_nilai_pkl.php';
    $res = kajur_handle_simpan_nilai_pkl($conn, $ctx);
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (isset($conn)) $conn->close();
    exit;
}

$modul = trim((string)($_GET['modul'] ?? 'beranda'));

$map = [
    'beranda'         => ['file' => 'modul_beranda.php',         'fn' => 'kajur_render_modul_beranda',         'title' => 'Ringkasan Program Keahlian'],
    'nilai-terbaik'   => ['file' => 'modul_nilai_terbaik.php',   'fn' => 'kajur_render_modul_nilai_terbaik',   'title' => 'Nilai Rata-Rata & Siswa Terbaik'],
    'kiriman-absen'   => ['file' => 'modul_kiriman_absen.php',   'fn' => 'kajur_render_modul_kiriman_absen',   'title' => 'Ketertiban Kiriman Absensi Kelas'],
    'rekap'           => ['file' => 'modul_rekap_absen.php',     'fn' => 'kajur_render_modul_rekap_absen',     'title' => 'Rekap Kehadiran Siswa'],
    'kehadiran-guru'  => ['file' => 'modul_kehadiran_guru.php',  'fn' => 'kajur_render_modul_kehadiran_guru',  'title' => 'Rekap Kehadiran Guru'],
    'peringatan-dini' => ['file' => 'modul_peringatan_dini.php', 'fn' => 'kajur_render_modul_peringatan_dini', 'title' => 'Peringatan Dini Siswa'],
    'progres-nilai'   => ['file' => 'modul_progres_nilai.php',   'fn' => 'kajur_render_modul_progres_nilai',   'title' => 'Progres Keterisian Nilai'],
    'sebaran-dudi'    => ['file' => 'modul_sebaran_dudi.php',    'fn' => 'kajur_render_modul_sebaran_dudi',    'title' => 'Sebaran DUDI & Pembimbing PKL'],
    'nilai-pkl'       => ['file' => 'modul_nilai_pkl.php',       'fn' => 'kajur_render_modul_nilai_pkl',       'title' => 'Input & Cetak Nilai PKL'],
];

if (!isset($map[$modul])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Modul tidak dikenal.']);
    if (isset($conn)) $conn->close();
    exit;
}

$entry = $map[$modul];
require_once __DIR__ . '/api/' . $entry['file'];
$payload = call_user_func($entry['fn'], $conn, $ctx);

echo json_encode([
    'status'       => 'success',
    'modul'        => $modul,
    'title'        => $entry['title'],
    'id_jurusan'   => (int)$ctx['id_jurusan'],
    'nama_jurusan' => (string)$ctx['nama_jurusan'],
    'tgl_mulai'    => (string)$ctx['tgl_mulai'],
    'tgl_selesai'  => (string)$ctx['tgl_selesai'],
    'abs_range'    => (string)$ctx['abs_range'],
    'html'         => (string)($payload['html'] ?? ''),
    'meta'         => $payload['meta'] ?? [],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if (isset($conn)) {
    $conn->close();
}
