<?php
session_start();
require_once __DIR__ . '/../../config/koneksi.php';

if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../../login.php');
    exit;
}

$id_paket = (int)($_GET['id_paket'] ?? 0);
if ($id_paket <= 0) {
    die('ID Paket tidak valid.');
}

// Ambil info paket + guru + mapel + jurusan
$stmtP = $conn->prepare("
    SELECT p.*, g.nama_guru, g.nip AS nip_guru, m.nama_mapel, j.nama_jurusan
    FROM paket_soal p
    LEFT JOIN guru g ON p.id_guru = g.id_guru
    LEFT JOIN mapel m ON p.id_mapel = m.id_mapel
    LEFT JOIN jurusan j ON m.id_jurusan = j.id_jurusan
    WHERE p.id_paket = ?
    LIMIT 1
");
$stmtP->bind_param('i', $id_paket);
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

$show_kunci = isset($_GET['kunci']) && $_GET['kunci'] === '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cetak Soal - <?= htmlspecialchars($paket['nama_paket']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #f3f6fb; color: #111; }
        .sheet { max-width: 210mm; margin: 20px auto; background: #fff; padding: 24px 30px; border-radius: 12px; box-shadow: 0 4px 16px rgba(0,0,0,.07); }
        .kop { border-bottom: 2px solid #111; padding-bottom: 10px; margin-bottom: 14px; text-align: center; }
        .kop h4 { margin: 0; font-weight: 700; text-transform: uppercase; }
        .info-table { width: 100%; font-size: 13px; margin-bottom: 16px; border-collapse: collapse; }
        .info-table td { padding: 2px 4px; vertical-align: top; }
        .soal-item { margin-bottom: 16px; page-break-inside: avoid; break-inside: avoid; }
        .soal-pertanyaan { display: flex; gap: 8px; }
        .soal-no { font-weight: 700; min-width: 24px; }
        .soal-opsi { margin-left: 32px; margin-top: 6px; }
        .soal-opsi div { margin-bottom: 3px; }
        .soal-img { max-width: 420px; max-height: 260px; border: 1px solid #ddd; padding: 3px; margin: 8px 0 6px 32px; display: block; }
        .kunci-box { margin-left: 32px; margin-top: 6px; padding: 4px 10px; background: #e8f5e9; border-left: 3px solid #198754; font-size: 13px; display: <?= $show_kunci ? 'block' : 'none' ?>; }
        @media print {
            @page { size: A4 portrait; margin: 14mm; }
            body { background: #fff; font-size: 11pt; }
            .no-print { display: none !important; }
            .sheet { max-width: 100%; margin: 0; padding: 0; box-shadow: none; border-radius: 0; }
        }
    </style>
</head>
<body>
    <!-- Toolbar Cetak -->
    <div class="no-print bg-dark text-white py-2 px-3 sticky-top shadow-sm">
        <div class="container d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
                <span class="small text-white-50 d-none d-md-inline"><?= htmlspecialchars($paket['nama_paket']) ?> (<?= count($soal_list) ?> soal)</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="form-check form-switch text-white mb-0 me-2">
                    <input class="form-check-input" type="checkbox" id="toggleKunci" <?= $show_kunci ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="toggleKunci">Tampilkan Kunci Jawaban</label>
                </div>
                <button onclick="window.print()" class="btn btn-primary btn-sm"><i class="bi bi-printer me-1"></i>Cetak / PDF</button>
                <a id="btnDownloadDoc" href="download.php?id_paket=<?= $id_paket ?>&kunci=<?= $show_kunci ? '1' : '0' ?>" class="btn btn-success btn-sm">
                    <i class="bi bi-file-earmark-word me-1"></i>Download Word
                </a>
                <a href="../../guru/banksoal/export_xml.php?id_paket=<?= $id_paket ?>" class="btn btn-warning btn-sm">
                    <i class="bi bi-filetype-xml me-1"></i>Moodle XML
                </a>
            </div>
        </div>
    </div>

    <div class="sheet">
        <div class="kop">
            <h4><?= htmlspecialchars($sekolah) ?></h4>
            <div class="fw-semibold"><?= htmlspecialchars($paket['nama_paket']) ?></div>
        </div>

        <table class="info-table">
            <tr>
                <td style="width:18%;"><strong>Mata Pelajaran</strong></td>
                <td style="width:2%;">:</td>
                <td style="width:32%;"><?= htmlspecialchars($paket['nama_mapel'] ?? '-') ?></td>
                <td style="width:18%;"><strong>Guru Pembuat</strong></td>
                <td style="width:2%;">:</td>
                <td style="width:28%;"><?= htmlspecialchars($paket['nama_guru'] ?? '-') ?></td>
            </tr>
            <tr>
                <td><strong>Jurusan</strong></td>
                <td>:</td>
                <td><?= htmlspecialchars($paket['nama_jurusan'] ?? '-') ?></td>
                <td><strong>Semester</strong></td>
                <td>:</td>
                <td><?= htmlspecialchars((string)($paket['semester'] ?? '-')) ?></td>
            </tr>
            <tr>
                <td><strong>Jumlah Soal</strong></td>
                <td>:</td>
                <td><?= count($soal_list) ?> butir</td>
                <td><strong>Tanggal Dibuat</strong></td>
                <td>:</td>
                <td><?= !empty($paket['created_at']) ? date('d-m-Y', strtotime($paket['created_at'])) : '-' ?></td>
            </tr>
        </table>

        <?php if (empty($soal_list)): ?>
            <div class="alert alert-warning text-center">Belum ada butir soal di dalam paket ini.</div>
        <?php else: ?>
            <?php foreach ($soal_list as $idx => $s): ?>
            <div class="soal-item">
                <div class="soal-pertanyaan">
                    <div class="soal-no"><?= (int)($s['nomor'] ?: ($idx + 1)) ?>.</div>
                    <div class="flex-grow-1"><?= nl2br(htmlspecialchars((string)$s['pertanyaan'])) ?></div>
                </div>

                <?php if (!empty($s['gambar'])): ?>
                    <img src="../../assets/uploads/soal/<?= htmlspecialchars($s['gambar']) ?>" alt="Gambar Soal" class="soal-img">
                <?php endif; ?>

                <?php if ($s['tipe_soal'] === 'multichoice'): ?>
                    <div class="soal-opsi">
                        <?php foreach (['A' => 'a', 'B' => 'b', 'C' => 'c', 'D' => 'd', 'E' => 'e'] as $huruf => $k): ?>
                            <?php
                                $teksOpsi = trim((string)($s['opsi_' . $k] ?? ''));
                                $gbrOpsi  = trim((string)($s['gambar_' . $k] ?? ''));
                                $hasGbrOpsi = ($gbrOpsi !== '' && file_exists(__DIR__ . '/../../assets/uploads/soal/' . $gbrOpsi));
                            ?>
                            <?php if ($teksOpsi !== '' || $hasGbrOpsi): ?>
                            <div class="mb-2">
                                <strong><?= $huruf ?>.</strong> <?= nl2br(htmlspecialchars((string)($s['opsi_' . $k] ?? ''))) ?>
                                <?php if ($hasGbrOpsi): ?>
                                    <div class="mt-1">
                                        <img src="../../assets/uploads/soal/<?= htmlspecialchars($gbrOpsi) ?>" alt="Gambar Opsi <?= $huruf ?>" class="soal-img" style="max-height:180px;">
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    <div class="kunci-box"><strong>Kunci Jawaban:</strong> <?= htmlspecialchars((string)($s['jawaban'] ?? '-')) ?> (Skor: <?= htmlspecialchars((string)($s['skor'] ?? '1')) ?>)</div>
                <?php elseif ($s['tipe_soal'] === 'truefalse'): ?>
                    <div class="soal-opsi">
                        <div><strong>A.</strong> Benar</div>
                        <div><strong>B.</strong> Salah</div>
                    </div>
                    <div class="kunci-box"><strong>Kunci Jawaban:</strong> <?= htmlspecialchars((string)($s['jawaban'] ?? '-')) ?> (Skor: <?= htmlspecialchars((string)($s['skor'] ?? '1')) ?>)</div>
                <?php else: ?>
                    <div class="kunci-box"><strong>Tipe:</strong> Essay (Skor: <?= htmlspecialchars((string)($s['skor'] ?? '1')) ?>)</div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <script>
        const toggle = document.getElementById('toggleKunci');
        const btnDoc = document.getElementById('btnDownloadDoc');
        if (toggle) {
            toggle.addEventListener('change', function () {
                const show = this.checked;
                document.querySelectorAll('.kunci-box').forEach(el => {
                    el.style.display = show ? 'block' : 'none';
                });
                if (btnDoc) {
                    btnDoc.href = 'download.php?id_paket=<?= $id_paket ?>&kunci=' + (show ? '1' : '0');
                }
            });
        }
    </script>
</body>
</html>
