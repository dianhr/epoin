<?php
header('Content-Type: application/json');

// Koneksi ke database
include "../config/koneksi.php";

$tanggal = date("Y-m-d");

// ===================== FOTO KELAS =====================
// Hanya tampilkan foto dari 1 hari terakhir yang ada kiriman foto.
// Pola nama file: <id_kelas>_<Y-m-d>_<H-i-s>_<nama>.<ext>
// (mengikuti cara dashboard/piket.php & guru/index_baru.php menyaring foto)
$folder = "../uploads/fotokelas/";
$fotoPerTanggal = [];

if (is_dir($folder)) {
    $files = scandir($folder);
    foreach ($files as $file) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) continue;

        $parts = explode('_', $file);
        if (!isset($parts[1])) continue;

        $tglFoto = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', substr($parts[1], 0, 10))) {
            // Format baru: 12_2026-09-25_07-31-37_smkn1ckp.jpg
            $tglFoto = substr($parts[1], 0, 10);
        } elseif (preg_match('/^\d{8}$/', $parts[1])) {
            // Format lama: fotokelas_20250812_050322.jpg
            $tglFoto = substr($parts[1], 0, 4) . '-' . substr($parts[1], 4, 2) . '-' . substr($parts[1], 6, 2);
        }

        if ($tglFoto === null) continue; // nama file tanpa tanggal -> diabaikan

        $fotoPerTanggal[$tglFoto][] = $file;
    }
}

// Tentukan tanggal foto yang ditampilkan:
// hari ini kalau sudah ada kiriman, kalau belum -> hari terakhir yang ada kiriman foto
$tanggalFoto = $tanggal;
if (empty($fotoPerTanggal[$tanggal])) {
    $kandidat = [];
    foreach (array_keys($fotoPerTanggal) as $tgl) {
        if ($tgl <= $tanggal) $kandidat[] = $tgl;
    }
    if (!empty($kandidat)) {
        rsort($kandidat);
        $tanggalFoto = $kandidat[0];
    }
}

// Path yang dikirim ke React (terbaru di belakang, foto 1 kelas berurutan)
$photos = [];
if (!empty($fotoPerTanggal[$tanggalFoto])) {
    $fotoTerpilih = $fotoPerTanggal[$tanggalFoto];
    sort($fotoTerpilih);
    foreach ($fotoTerpilih as $file) {
        $photos[] = 'uploads/fotokelas/' . $file;
    }
}

// Rekapitulasi absensi
$sqlRekap = "
    SELECT 
        SUM(status='Hadir') AS hadir,
        SUM(status='Izin') AS izin,
        SUM(status='Sakit') AS sakit,
        SUM(status='Alfa') AS alfa,
        SUM(status='PKL') AS pkl
    FROM absensi
    WHERE tanggal = '$tanggal'
";
$rekap = $conn->query($sqlRekap)->fetch_assoc();

$rekapData = [
    'hadir' => (int)($rekap['hadir'] ?? 0),
    'izin' => (int)($rekap['izin'] ?? 0),
    'sakit' => (int)($rekap['sakit'] ?? 0),
    'alfa' => (int)($rekap['alfa'] ?? 0),
    'pkl' => (int)($rekap['pkl'] ?? 0),
];

$total = array_sum($rekapData);
// Siswa PKL dianggap HADIR, jadi persentase kehadiran memakai hadir efektif (Hadir + PKL)
$hadirEfektif = $rekapData['hadir'] + $rekapData['pkl'];
$persen = $total > 0 ? round(($hadirEfektif / $total) * 100, 1) : 0;

// Kelas yang belum absen
$sqlBelum = "
    SELECT 
        k.id_kelas,
        k.nama_kelas,
        COUNT(s.id_siswa) AS jumlah_siswa,
        g.nama_guru AS wali_kelas
    FROM tb_kelas k
    LEFT JOIN guru g ON g.id_kelas = k.id_kelas
    JOIN tb_siswa s ON s.id_kelas = k.id_kelas
    WHERE k.id_kelas NOT IN (
        SELECT DISTINCT tb_siswa.id_kelas
        FROM absensi
        JOIN tb_siswa ON tb_siswa.id_siswa = absensi.id_siswa
        WHERE absensi.tanggal = '$tanggal'
    )
    GROUP BY k.id_kelas
    ORDER BY k.nama_kelas ASC
";

$qBelum = $conn->query($sqlBelum);
$kelasBelum = [];
while($row = $qBelum->fetch_assoc()) {
    $kelasBelum[] = [
        'nama_kelas' => $row['nama_kelas'],
        'wali_kelas' => $row['wali_kelas'] ?? 'Tidak terdaftar',
        'jumlah_siswa' => $row['jumlah_siswa']
    ];
}

// Kirim data format JSON
echo json_encode([
    'tanggal' => $tanggal,
    'fotoTanggal' => $tanggalFoto,
    'totalFoto' => count($photos),
    'photos' => $photos,
    'rekap' => $rekapData,
    'hadirEfektif' => $hadirEfektif,
    'persen' => $persen,
    'kelasBelum' => $kelasBelum
]);
?>