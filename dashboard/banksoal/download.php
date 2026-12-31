<?php
session_start();
require_once __DIR__ . '/../../config/koneksi.php';

$level   = $_SESSION['level'] ?? '';
$isAdmin = ($level === 'admin');
$isGuru  = in_array($level, ['guru', 'walas'], true) && !empty($_SESSION['id_guru']);
if (!$isAdmin && !$isGuru) {
    header('Location: ../../login.php');
    exit;
}

$id_paket   = (int)($_GET['id_paket'] ?? 0);
$show_kunci = isset($_GET['kunci']) && $_GET['kunci'] === '1';

if ($id_paket <= 0) {
    die('ID Paket tidak valid.');
}

if ($isAdmin) {
    $stmtP = $conn->prepare("
        SELECT p.*, g.nama_guru, m.nama_mapel, j.nama_jurusan
        FROM paket_soal p
        LEFT JOIN guru g ON p.id_guru = g.id_guru
        LEFT JOIN mapel m ON p.id_mapel = m.id_mapel
        LEFT JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        WHERE p.id_paket = ?
        LIMIT 1
    ");
    $stmtP->bind_param('i', $id_paket);
} else {
    require_once __DIR__ . '/../../guru/banksoal/_akses.php';
    $sessGuruId = (int)$_SESSION['id_guru'];
    if (!banksoal_can_access_paket($conn, $id_paket, $sessGuruId)) {
        die('Anda tidak memiliki akses untuk mengunduh paket soal ini.');
    }
    $stmtP = $conn->prepare("
        SELECT p.*, g.nama_guru, m.nama_mapel, j.nama_jurusan
        FROM paket_soal p
        LEFT JOIN guru g ON p.id_guru = g.id_guru
        LEFT JOIN mapel m ON p.id_mapel = m.id_mapel
        LEFT JOIN jurusan j ON m.id_jurusan = j.id_jurusan
        WHERE p.id_paket = ?
        LIMIT 1
    ");
    $stmtP->bind_param('i', $id_paket);
}
$stmtP->execute();
$paket = $stmtP->get_result()->fetch_assoc();
$stmtP->close();

if (!$paket) {
    die('Paket soal tidak ditemukan.');
}

$sekolah = 'SMK Negeri 1 Cikampek';
$resSek = @$conn->query("SELECT nama_sekolah FROM tb_sekolah LIMIT 1");
if ($resSek && ($rSek = $resSek->fetch_assoc()) && !empty($rSek['nama_sekolah'])) {
    $sekolah = $rSek['nama_sekolah'];
}

$soal_list = [];
$stmtS = $conn->prepare("SELECT * FROM soal WHERE id_paket = ? ORDER BY nomor ASC, id_soal ASC");
$stmtS->bind_param('i', $id_paket);
$stmtS->execute();
$resS = $stmtS->get_result();
while ($r = $resS->fetch_assoc()) {
    $soal_list[] = $r;
}
$stmtS->close();

$slug = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)($paket['nama_paket'] ?? 'paket_soal'));
$suffix = $show_kunci ? '_dengan_kunci' : '_naskah';
$filename = 'Soal_' . $slug . $suffix . '.doc';

header('Content-Type: application/msword; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
    body { font-family: "Times New Roman", serif; font-size: 11pt; color: #000; }
    .kop { text-align: center; border-bottom: 2px solid #000; padding-bottom: 8px; margin-bottom: 12px; }
    .kop h3 { margin: 0; text-transform: uppercase; }
    table.meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 10.5pt; }
    table.meta td { padding: 2px 4px; vertical-align: top; }
    .soal { margin-bottom: 12px; }
    .opsi { margin-left: 22px; margin-top: 4px; }
    .kunci { margin-left: 22px; margin-top: 4px; font-weight: bold; color: #0b5e20; }
</style>
</head>
<body>
<div class="kop">
    <h3><?= htmlspecialchars($sekolah) ?></h3>
    <div><strong><?= htmlspecialchars($paket['nama_paket'] ?? '-') ?></strong></div>
</div>

<table class="meta">
    <tr>
        <td style="width:18%;"><b>Mata Pelajaran</b></td>
        <td style="width:2%;">:</td>
        <td style="width:30%;"><?= htmlspecialchars($paket['nama_mapel'] ?? '-') ?></td>
        <td style="width:18%;"><b>Guru Pembuat</b></td>
        <td style="width:2%;">:</td>
        <td style="width:30%;"><?= htmlspecialchars($paket['nama_guru'] ?? '-') ?></td>
    </tr>
    <tr>
        <td><b>Jurusan</b></td>
        <td>:</td>
        <td><?= htmlspecialchars($paket['nama_jurusan'] ?? '-') ?></td>
        <td><b>Semester</b></td>
        <td>:</td>
        <td><?= htmlspecialchars((string)($paket['semester'] ?? '-')) ?></td>
    </tr>
    <tr>
        <td><b>Jumlah Soal</b></td>
        <td>:</td>
        <td><?= count($soal_list) ?> butir</td>
        <td><b>Tanggal Dibuat</b></td>
        <td>:</td>
        <td><?= !empty($paket['created_at']) ? date('d-m-Y', strtotime($paket['created_at'])) : '-' ?></td>
    </tr>
</table>

<?php foreach ($soal_list as $idx => $s): ?>
<div class="soal">
    <div><strong><?= (int)($s['nomor'] ?: ($idx + 1)) ?>.</strong> <?= nl2br(htmlspecialchars((string)$s['pertanyaan'])) ?></div>
    <?php
    if (!empty($s['gambar'])) {
        $imgPath = __DIR__ . '/../../assets/uploads/soal/' . basename($s['gambar']);
        if (is_file($imgPath)) {
            $ext = strtolower(pathinfo($imgPath, PATHINFO_EXTENSION));
            $mime = ($ext === 'png') ? 'image/png' : (($ext === 'gif') ? 'image/gif' : 'image/jpeg');
            $b64 = base64_encode(file_get_contents($imgPath));
            echo '<div style="margin:6px 0 6px 22px;"><img src="data:' . $mime . ';base64,' . $b64 . '" style="max-width:360px;"></div>';
        }
    }
    ?>
    <?php if ($s['tipe_soal'] === 'multichoice'): ?>
        <div class="opsi">
            <?php foreach (['A' => 'opsi_a', 'B' => 'opsi_b', 'C' => 'opsi_c', 'D' => 'opsi_d', 'E' => 'opsi_e'] as $huruf => $col): ?>
                <?php if (trim((string)($s[$col] ?? '')) !== ''): ?>
                <div><strong><?= $huruf ?>.</strong> <?= nl2br(htmlspecialchars((string)$s[$col])) ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php if ($show_kunci): ?>
        <div class="kunci">Kunci Jawaban: <?= htmlspecialchars((string)($s['jawaban'] ?? '-')) ?> (Skor: <?= htmlspecialchars((string)($s['skor'] ?? '1')) ?>)</div>
        <?php endif; ?>
    <?php elseif ($s['tipe_soal'] === 'truefalse'): ?>
        <div class="opsi">
            <div><strong>A.</strong> Benar</div>
            <div><strong>B.</strong> Salah</div>
        </div>
        <?php if ($show_kunci): ?>
        <div class="kunci">Kunci Jawaban: <?= htmlspecialchars((string)($s['jawaban'] ?? '-')) ?> (Skor: <?= htmlspecialchars((string)($s['skor'] ?? '1')) ?>)</div>
        <?php endif; ?>
    <?php else: ?>
        <?php if ($show_kunci): ?>
        <div class="kunci">Tipe: Essay (Skor: <?= htmlspecialchars((string)($s['skor'] ?? '1')) ?>)</div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php endforeach; ?>
</body>
</html>
