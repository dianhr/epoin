<?php
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_akses.php';

if (!isset($_SESSION['id_guru'])) {
    header("Location: ../../login.php");
    exit;
}

$id_guru = (int)$_SESSION['id_guru'];
$id_paket = (int)($_GET['id_paket'] ?? 0);

if ($id_paket <= 0) {
    die("ID Paket tidak ditemukan");
}

if (!banksoal_can_access_paket($conn, $id_paket, $id_guru)) {
    die("Anda tidak memiliki akses ke paket soal ini (hanya pembuat atau guru mata pelajaran yang sama).");
}

// Download contoh template Blackboard TXT
if (isset($_GET['contoh']) && $_GET['contoh'] === '1') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="contoh_blackboard.txt"');
    echo "MC\tIbu kota Negara Kesatuan Republik Indonesia adalah...\tBandung\tincorrect\tJakarta\tcorrect\tSurabaya\tincorrect\tMedan\tincorrect\tSemarang\tincorrect\r\n";
    echo "TF\tPHP merupakan bahasa pemrograman sisi server (server-side).\ttrue\r\n";
    echo "ESS\tJelaskan perbedaan jaringan LAN dan WAN!\r\n";
    exit;
}

// Ambil info paket
$stmtP = $conn->prepare("SELECT p.*, m.nama_mapel FROM paket_soal p LEFT JOIN mapel m ON p.id_mapel = m.id_mapel WHERE p.id_paket = ? LIMIT 1");
$stmtP->bind_param('i', $id_paket);
$stmtP->execute();
$paket = $stmtP->get_result()->fetch_assoc();
$stmtP->close();

if (!$paket) {
    die("Paket soal tidak ditemukan.");
}

function bb_clean_text(string $html): string
{
    $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('#<\s*br\s*/?\s*>#i', "\n", $text);
    $text = preg_replace('#</p\s*>#i', "\n", $text);
    $text = strip_tags($text);
    $text = preg_replace("/\r\n|\r/", "\n", $text);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);
    return trim($text);
}

/**
 * Parse Blackboard Tab-Delimited TXT (MC, TF, ESS)
 */
function bb_parse_tab_txt(string $content): array
{
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    $content = str_replace(["\r\n", "\r"], "\n", $content);
    $lines = explode("\n", $content);
    $parsed = [];
    $errors = [];

    foreach ($lines as $idx => $line) {
        $line = trim($line);
        if ($line === '') continue;

        $cols = explode("\t", $line);
        $type = strtoupper(trim($cols[0] ?? ''));
        $question = trim($cols[1] ?? '');

        if ($question === '') {
            $errors[] = "Baris " . ($idx + 1) . ": pertanyaan kosong.";
            continue;
        }

        if ($type === 'MC' || $type === 'MA') {
            $opsi = ['', '', '', '', ''];
            $huruf = ['A', 'B', 'C', 'D', 'E'];
            $jawaban = '';
            $optIdx = 0;

            for ($c = 2; $c < count($cols) && $optIdx < 5; $c += 2) {
                $optText = trim($cols[$c] ?? '');
                $optFlag = strtolower(trim($cols[$c + 1] ?? ''));
                if ($optText === '' && $optFlag === '') continue;

                $opsi[$optIdx] = $optText;
                if ($optFlag === 'correct' || $optFlag === 'benar' || $optFlag === '1' || $optFlag === 'true') {
                    if ($jawaban === '') {
                        $jawaban = $huruf[$optIdx];
                    }
                }
                $optIdx++;
            }

            if ($optIdx < 2 || $jawaban === '') {
                $errors[] = "Baris " . ($idx + 1) . ": soal MC harus punya minimal 2 opsi dan 1 penanda 'correct'.";
                continue;
            }

            $parsed[] = [
                'tipe_soal'  => 'multichoice',
                'pertanyaan' => $question,
                'opsi_a'     => $opsi[0],
                'opsi_b'     => $opsi[1],
                'opsi_c'     => $opsi[2],
                'opsi_d'     => $opsi[3],
                'opsi_e'     => $opsi[4],
                'jawaban'    => $jawaban,
                'skor'       => 1.0,
                'gambar'     => '',
            ];
        } elseif ($type === 'TF') {
            $ansRaw = strtolower(trim($cols[2] ?? ''));
            if (!in_array($ansRaw, ['true', 'false', 'benar', 'salah', 't', 'f', '1', '0'], true)) {
                $errors[] = "Baris " . ($idx + 1) . ": jawaban TF harus true/false atau benar/salah.";
                continue;
            }
            $ans = in_array($ansRaw, ['true', 'benar', 't', '1'], true) ? 'Benar' : 'Salah';
            $parsed[] = [
                'tipe_soal'  => 'truefalse',
                'pertanyaan' => $question,
                'opsi_a'     => '',
                'opsi_b'     => '',
                'opsi_c'     => '',
                'opsi_d'     => '',
                'opsi_e'     => '',
                'jawaban'    => $ans,
                'skor'       => 1.0,
                'gambar'     => '',
            ];
        } elseif (in_array($type, ['ESS', 'SR', 'FIB'], true)) {
            $parsed[] = [
                'tipe_soal'  => 'essay',
                'pertanyaan' => $question,
                'opsi_a'     => '',
                'opsi_b'     => '',
                'opsi_c'     => '',
                'opsi_d'     => '',
                'opsi_e'     => '',
                'jawaban'    => '',
                'skor'       => 1.0,
                'gambar'     => '',
            ];
        } else {
            $errors[] = "Baris " . ($idx + 1) . ": tipe '$type' tidak dikenali (gunakan MC, TF, atau ESS dipisahkan TAB).";
        }
    }

    return ['items' => $parsed, 'errors' => $errors];
}

/**
 * Parse Blackboard QTI XML (dari file .xml / .dat atau dari dalam .zip Blackboard Pool)
 */
function bb_parse_qti_xml(string $xmlContent, array $zipImages = []): array
{
    $parsed = [];
    $errors = [];

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    if (!$dom->loadXML($xmlContent, LIBXML_NOCDATA | LIBXML_NONET)) {
        $errors[] = 'File XML/DAT Blackboard tidak dapat dibaca.';
        return ['items' => $parsed, 'errors' => $errors];
    }

    $xpath = new DOMXPath($dom);
    $itemNodes = $xpath->query('//*[local-name()="item"]');
    if (!$itemNodes || $itemNodes->length === 0) {
        $errors[] = 'Tidak ditemukan elemen <item> soal di dalam file Blackboard XML.';
        return ['items' => $parsed, 'errors' => $errors];
    }

    foreach ($itemNodes as $idx => $item) {
        // Ambil teks pertanyaan dari presentation -> flow -> material -> mattext
        $qText = '';
        $qHtml = '';
        $matNodes = $xpath->query('.//*[local-name()="presentation"]//*[local-name()="material"]/*[local-name()="mattext" or local-name()="mat_formattedtext"]', $item);
        if ($matNodes && $matNodes->length > 0) {
            // Ambil mattext pertama yang bukan di dalam response_label
            foreach ($matNodes as $mn) {
                $parent = $mn->parentNode;
                $inChoice = false;
                while ($parent && $parent !== $item) {
                    if ($parent->localName === 'response_label') {
                        $inChoice = true;
                        break;
                    }
                    $parent = $parent->parentNode;
                }
                if (!$inChoice && trim($mn->textContent) !== '') {
                    $qHtml = $mn->textContent;
                    $qText = bb_clean_text($qHtml);
                    break;
                }
            }
        }

        if ($qText === '') {
            $errors[] = 'Item #' . ($idx + 1) . ': teks pertanyaan kosong.';
            continue;
        }

        // Cek apakah ada gambar referensi di dalam HTML pertanyaan yang cocok dengan $zipImages
        $savedImage = '';
        if (!empty($zipImages) && preg_match('/src=["\']([^"\']+)["\']/i', $qHtml, $mImg)) {
            $imgBase = basename($mImg[1]);
            if (isset($zipImages[$imgBase])) {
                $savedImage = $zipImages[$imgBase];
            }
        }

        // Ambil skor maksimal bila tersedia
        $skor = 1.0;
        $maxScoreNode = $xpath->query('.//*[local-name()="qmd_maximumscore"] | .//*[local-name()="fieldlabel"][text()="qmd_maximumscore"]/following-sibling::*[local-name()="fieldentry"]', $item);
        if ($maxScoreNode && $maxScoreNode->length > 0) {
            $valSkor = (float)trim($maxScoreNode->item(0)->textContent);
            if ($valSkor > 0) $skor = $valSkor;
        }

        // Ambil pilihan jawaban (response_label)
        $choiceNodes = $xpath->query('.//*[local-name()="response_label"]', $item);
        $choicesByIdent = [];
        $choiceOrder = [];
        if ($choiceNodes && $choiceNodes->length > 0) {
            foreach ($choiceNodes as $cn) {
                $ident = $cn->getAttribute('ident');
                $txtNode = $xpath->query('.//*[local-name()="mattext" or local-name()="mat_formattedtext"]', $cn);
                $cText = ($txtNode && $txtNode->length > 0) ? bb_clean_text($txtNode->item(0)->textContent) : trim($cn->textContent);
                if ($ident !== '') {
                    $choicesByIdent[$ident] = $cText;
                    $choiceOrder[] = $ident;
                }
            }
        }

        // Cari jawaban benar di resprocessing -> respcondition -> conditionvar -> varequal
        $correctIdent = '';
        $condNodes = $xpath->query('.//*[local-name()="resprocessing"]//*[local-name()="respcondition"]', $item);
        if ($condNodes && $condNodes->length > 0) {
            foreach ($condNodes as $cond) {
                $titleAttr = strtolower($cond->getAttribute('title'));
                $setVarNodes = $xpath->query('.//*[local-name()="setvar"]', $cond);
                $isPositive = false;
                if ($titleAttr === 'correct') {
                    $isPositive = true;
                } elseif ($setVarNodes && $setVarNodes->length > 0) {
                    foreach ($setVarNodes as $sv) {
                        if ((float)trim($sv->textContent) > 0) {
                            $isPositive = true;
                            break;
                        }
                    }
                }

                if ($isPositive) {
                    $varEq = $xpath->query('.//*[local-name()="varequal"]', $cond);
                    if ($varEq && $varEq->length > 0) {
                        $correctIdent = trim($varEq->item(0)->textContent);
                        break;
                    }
                }
            }
        }

        // Tentukan tipe soal
        if (empty($choiceOrder)) {
            // Essay / isian
            $parsed[] = [
                'tipe_soal'  => 'essay',
                'pertanyaan' => $qText,
                'opsi_a'     => '',
                'opsi_b'     => '',
                'opsi_c'     => '',
                'opsi_d'     => '',
                'opsi_e'     => '',
                'jawaban'    => '',
                'skor'       => $skor,
                'gambar'     => $savedImage,
            ];
            continue;
        }

        // Cek apakah True/False
        $lowerChoices = array_map(function ($k) use ($choicesByIdent) {
            return strtolower(trim($choicesByIdent[$k]));
        }, $choiceOrder);

        if (count($choiceOrder) === 2 && (in_array('true', $lowerChoices, true) || in_array('benar', $lowerChoices, true))) {
            $ansText = isset($choicesByIdent[$correctIdent]) ? strtolower(trim($choicesByIdent[$correctIdent])) : strtolower($correctIdent);
            $ans = in_array($ansText, ['true', 'benar', 't', '1'], true) ? 'Benar' : 'Salah';
            $parsed[] = [
                'tipe_soal'  => 'truefalse',
                'pertanyaan' => $qText,
                'opsi_a'     => '',
                'opsi_b'     => '',
                'opsi_c'     => '',
                'opsi_d'     => '',
                'opsi_e'     => '',
                'jawaban'    => $ans,
                'skor'       => $skor,
                'gambar'     => $savedImage,
            ];
            continue;
        }

        // Pilihan Ganda (maks 5 opsi A-E)
        $huruf = ['A', 'B', 'C', 'D', 'E'];
        $opsi = ['', '', '', '', ''];
        $jawaban = '';
        foreach ($choiceOrder as $i => $ident) {
            if ($i >= 5) break;
            $opsi[$i] = $choicesByIdent[$ident];
            if ($correctIdent !== '' && ($ident === $correctIdent || strcasecmp($choicesByIdent[$ident], $correctIdent) === 0)) {
                $jawaban = $huruf[$i];
            }
        }
        if ($jawaban === '' && in_array(strtoupper($correctIdent), $huruf, true)) {
            $jawaban = strtoupper($correctIdent);
        }
        if ($jawaban === '') {
            $jawaban = 'A';
        }

        $parsed[] = [
            'tipe_soal'  => 'multichoice',
            'pertanyaan' => $qText,
            'opsi_a'     => $opsi[0],
            'opsi_b'     => $opsi[1],
            'opsi_c'     => $opsi[2],
            'opsi_d'     => $opsi[3],
            'opsi_e'     => $opsi[4],
            'jawaban'    => $jawaban,
            'skor'       => $skor,
            'gambar'     => $savedImage,
        ];
    }

    return ['items' => $parsed, 'errors' => $errors];
}

$berhasil = 0;
$gagal = 0;
$detail_errors = [];
$sudah_proses = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sudah_proses = true;
    $itemsToInsert = [];

    $pastedText = trim($_POST['teks_blackboard'] ?? '');
    $hasUpload = !empty($_FILES['file_blackboard']['name']) && ($_FILES['file_blackboard']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

    if ($hasUpload) {
        $origName = $_FILES['file_blackboard']['name'];
        $tmpPath = $_FILES['file_blackboard']['tmp_name'];
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        if ($ext === 'zip') {
            if (!class_exists('ZipArchive')) {
                $detail_errors[] = 'Ekstensi PHP ZipArchive tidak aktif di server.';
            } else {
                $zip = new ZipArchive();
                if ($zip->open($tmpPath) === true) {
                    $uploadDir = __DIR__ . '/../../assets/uploads/soal/';
                    if (!is_dir($uploadDir)) {
                        @mkdir($uploadDir, 0777, true);
                    }

                    // Ekstrak gambar dari dalam ZIP jika ada
                    $zipImages = [];
                    $allowedImg = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $entryName = $zip->getNameIndex($i);
                        $entryExt = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                        if (in_array($entryExt, $allowedImg, true)) {
                            $imgBytes = $zip->getFromIndex($i);
                            if ($imgBytes !== false && strlen($imgBytes) > 0) {
                                $newImgName = 'bb_' . time() . '_' . mt_rand(1000, 9999) . '.' . $entryExt;
                                if (@file_put_contents($uploadDir . $newImgName, $imgBytes) !== false) {
                                    $zipImages[basename($entryName)] = $newImgName;
                                }
                            }
                        }
                    }

                    // Parse semua file .dat / .xml yang mengandung <item
                    $foundXml = false;
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $entryName = $zip->getNameIndex($i);
                        $entryExt = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                        if (in_array($entryExt, ['dat', 'xml'], true) && stripos(basename($entryName), 'imsmanifest') === false) {
                            $raw = $zip->getFromIndex($i);
                            if ($raw !== false && stripos($raw, '<item') !== false) {
                                $foundXml = true;
                                $resParse = bb_parse_qti_xml($raw, $zipImages);
                                $itemsToInsert = array_merge($itemsToInsert, $resParse['items']);
                                $detail_errors = array_merge($detail_errors, $resParse['errors']);
                            }
                        }
                    }
                    $zip->close();

                    if (!$foundXml) {
                        $detail_errors[] = 'Tidak ditemukan file soal Blackboard (.dat / .xml) di dalam arsip ZIP.';
                    }
                } else {
                    $detail_errors[] = 'Gagal membuka file ZIP Blackboard.';
                }
            }
        } elseif (in_array($ext, ['xml', 'dat'], true)) {
            $raw = file_get_contents($tmpPath);
            $resParse = bb_parse_qti_xml($raw ?: '');
            $itemsToInsert = $resParse['items'];
            $detail_errors = $resParse['errors'];
        } elseif (in_array($ext, ['txt', 'tsv'], true)) {
            $raw = file_get_contents($tmpPath);
            $resParse = bb_parse_tab_txt($raw ?: '');
            $itemsToInsert = $resParse['items'];
            $detail_errors = $resParse['errors'];
        } else {
            $detail_errors[] = 'Format file tidak didukung. Gunakan file .txt, .tsv, .zip, .dat, atau .xml Blackboard.';
        }
    } elseif ($pastedText !== '') {
        if (stripos($pastedText, '<item') !== false) {
            $resParse = bb_parse_qti_xml($pastedText);
        } else {
            $resParse = bb_parse_tab_txt($pastedText);
        }
        $itemsToInsert = $resParse['items'];
        $detail_errors = $resParse['errors'];
    } else {
        $detail_errors[] = 'Pilih file Blackboard atau tempel teks soal Blackboard terlebih dahulu.';
    }

    if (!empty($itemsToInsert)) {
        // Lanjutkan nomor soal dari MAX(nomor) + 1
        $qMax = $conn->prepare("SELECT IFNULL(MAX(nomor), 0) AS max_no FROM soal WHERE id_paket = ?");
        $qMax->bind_param('i', $id_paket);
        $qMax->execute();
        $nomor = (int)($qMax->get_result()->fetch_assoc()['max_no'] ?? 0) + 1;
        $qMax->close();

        $stmtIns = $conn->prepare("
            INSERT INTO soal
            (id_paket, nomor, tipe_soal, pertanyaan, gambar, opsi_a, opsi_b, opsi_c, opsi_d, opsi_e, jawaban, skor)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($itemsToInsert as $item) {
            $stmtIns->bind_param(
                'iisssssssssd',
                $id_paket,
                $nomor,
                $item['tipe_soal'],
                $item['pertanyaan'],
                $item['gambar'],
                $item['opsi_a'],
                $item['opsi_b'],
                $item['opsi_c'],
                $item['opsi_d'],
                $item['opsi_e'],
                $item['jawaban'],
                $item['skor']
            );
            if ($stmtIns->execute()) {
                $berhasil++;
                $nomor++;
            } else {
                $gagal++;
            }
        }
        $stmtIns->close();
    }

    $gagal += count($detail_errors);
}

require_once __DIR__ . '/_layout.php';
banksoal_render_layout_start($conn, 'Import Format Blackboard');
?>

<div class="card shadow-sm border-0 rounded-4 overflow-hidden">
    <div class="card-header bg-dark text-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="mb-0 fw-bold"><i class="fas fa-file-import text-warning me-2"></i>Import Soal Format Blackboard</h5>
            <small class="opacity-75">
                Paket: <?= htmlspecialchars($paket['nama_paket'], ENT_QUOTES, 'UTF-8') ?>
                <?= !empty($paket['nama_mapel']) ? ' (' . htmlspecialchars($paket['nama_mapel'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
            </small>
        </div>
        <div class="d-flex gap-2">
            <a href="?id_paket=<?= $id_paket ?>&contoh=1" class="btn btn-outline-warning btn-sm">
                <i class="fas fa-download me-1"></i> Contoh Blackboard (.txt)
            </a>
            <a href="soal.php?id_paket=<?= $id_paket ?>" class="btn btn-light btn-sm fw-semibold">
                <i class="fas fa-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>

    <div class="card-body p-4">
        <?php if ($sudah_proses): ?>
            <div class="alert <?= $berhasil > 0 ? 'alert-success' : 'alert-warning' ?> rounded-3">
                <div class="fw-bold mb-1">
                    <i class="fas fa-info-circle me-1"></i>
                    Hasil Import Blackboard: <strong><?= $berhasil ?></strong> berhasil masuk, <strong><?= $gagal ?></strong> dilewati/gagal.
                </div>
                <?php if ($berhasil > 0): ?>
                    <a href="soal.php?id_paket=<?= $id_paket ?>" class="btn btn-success btn-sm mt-2">
                        <i class="fas fa-list me-1"></i> Lihat Daftar Soal
                    </a>
                <?php endif; ?>
                <?php if (!empty($detail_errors)): ?>
                    <ul class="small mb-0 mt-2">
                        <?php foreach (array_slice($detail_errors, 0, 10) as $e): ?>
                            <li><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="row g-3">
            <div class="col-12">
                <label class="form-label fw-semibold">Upload File Blackboard (.txt / .tsv / .zip / .dat / .xml)</label>
                <input type="file" name="file_blackboard" class="form-control" accept=".txt,.tsv,.zip,.dat,.xml">
                <div class="form-text">
                    Mendukung <strong>Blackboard Tab-Delimited (.txt/.tsv)</strong> dan <strong>Blackboard / ExamView Export Package (.zip / .dat / .xml QTI)</strong> beserta gambar di dalam ZIP.
                </div>
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold">Atau Tempel (Paste) Teks Format Blackboard Langsung</label>
                <textarea name="teks_blackboard" rows="5" class="form-control font-monospace" placeholder="MC&#9;Pertanyaan...&#9;Opsi A&#9;incorrect&#9;Opsi B&#9;correct"></textarea>
                <div class="form-text">Opsional jika tidak mengupload file. Gunakan pemisah <strong>TAB</strong> antar kolom.</div>
            </div>

            <div class="col-12">
                <div class="alert alert-light border rounded-3 mb-0">
                    <div class="fw-bold mb-2"><i class="fas fa-book-open text-primary me-1"></i> Panduan Format Blackboard yang Didukung:</div>
                    <div class="small mb-2"><strong>1. Blackboard Tab-Delimited (.txt / .tsv)</strong> — dipisahkan karakter <code>TAB</code>:</div>
                    <pre class="bg-dark text-light p-2 rounded-3 small mb-2">MC	Ibu kota Indonesia?	Bandung	incorrect	Jakarta	correct	Surabaya	incorrect	Medan	incorrect
TF	PHP berjalan di sisi server.	true
ESS	Jelaskan perbedaan LAN dan WAN!</pre>
                    <div class="small mb-0"><strong>2. Blackboard / ExamView Pool Export (.zip / .dat / .xml)</strong> — langsung upload file hasil export <em>Blackboard 6.0-7.0 / 7.1+</em> dari ExamView atau Blackboard LMS (mendukung Pilihan Ganda, True/False, Essay, dan gambar).</div>
                </div>
            </div>

            <div class="col-12 d-flex justify-content-between pt-2">
                <a href="soal.php?id_paket=<?= $id_paket ?>" class="btn btn-outline-secondary px-4">
                    <i class="fas fa-arrow-left me-1"></i> Kembali
                </a>
                <button type="submit" class="btn btn-dark px-4 fw-semibold">
                    <i class="fas fa-file-import me-1 text-warning"></i> Proses Import Blackboard
                </button>
            </div>
        </form>
    </div>
</div>

<?php banksoal_render_layout_end(); ?>
