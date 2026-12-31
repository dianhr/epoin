<?php
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/_akses.php';

$isAdmin = isset($_SESSION['level']) && $_SESSION['level'] === 'admin';
if (!isset($_SESSION['id_guru']) && !$isAdmin) {
    header('Location: ../../login.php');
    exit;
}

$id_guru  = (int)($_SESSION['id_guru'] ?? 0);
$id_paket = (int)($_GET['id_paket'] ?? 0);

if ($id_paket <= 0) {
    die('ID Paket tidak ditemukan.');
}

if (!$isAdmin && !banksoal_can_access_paket($conn, $id_paket, $id_guru)) {
    die('Anda tidak memiliki akses ke paket soal ini (hanya pembuat atau guru mata pelajaran yang sama).');
}

// Download contoh template TXT / XML Moodle
if (isset($_GET['contoh'])) {
    $cType = $_GET['contoh'];
    if ($cType === 'txt_bintang') {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="contoh_soal_bintang.txt"');
        echo "1. Ibu kota Negara Kesatuan Republik Indonesia adalah...\r\n";
        echo "A. Bandung\r\n";
        echo "*B. Jakarta\r\n";
        echo "C. Surabaya\r\n";
        echo "D. Medan\r\n";
        echo "E. Semarang\r\n\r\n";
        echo "2. Bahasa pemrograman yang berjalan di sisi server (server-side) adalah...\r\n";
        echo "*A. PHP\r\n";
        echo "B. HTML\r\n";
        echo "C. CSS\r\n";
        echo "D. Bootstrap\r\n";
        exit;
    }
    if ($cType === 'txt_aiken') {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="contoh_soal_aiken.txt"');
        echo "Ibu kota Negara Kesatuan Republik Indonesia adalah...\r\n";
        echo "A. Bandung\r\n";
        echo "B. Jakarta\r\n";
        echo "C. Surabaya\r\n";
        echo "D. Medan\r\n";
        echo "ANSWER: B\r\n\r\n";
        echo "Protokol standar untuk mengamankan halaman web adalah...\r\n";
        echo "A. HTTP\r\n";
        echo "B. FTP\r\n";
        echo "C. HTTPS\r\n";
        echo "D. Telnet\r\n";
        echo "ANSWER: C\r\n";
        exit;
    }
    if ($cType === 'moodle_xml') {
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="contoh_moodle_xml.xml"');
        echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<quiz>\n";
        echo "  <question type=\"multichoice\">\n";
        echo "    <name><text>Soal 1</text></name>\n";
        echo "    <questiontext format=\"html\"><text><![CDATA[<p>Ibu kota Indonesia adalah...</p>]]></text></questiontext>\n";
        echo "    <defaultgrade>1</defaultgrade>\n";
        echo "    <answer fraction=\"0\" format=\"html\"><text><![CDATA[Bandung]]></text></answer>\n";
        echo "    <answer fraction=\"100\" format=\"html\"><text><![CDATA[Jakarta]]></text></answer>\n";
        echo "    <answer fraction=\"0\" format=\"html\"><text><![CDATA[Surabaya]]></text></answer>\n";
        echo "    <answer fraction=\"0\" format=\"html\"><text><![CDATA[Medan]]></text></answer>\n";
        echo "  </question>\n";
        echo "  <question type=\"truefalse\">\n";
        echo "    <name><text>Soal 2</text></name>\n";
        echo "    <questiontext format=\"html\"><text><![CDATA[<p>PHP adalah bahasa pemrograman sisi server.</p>]]></text></questiontext>\n";
        echo "    <defaultgrade>1</defaultgrade>\n";
        echo "    <answer fraction=\"100\"><text>true</text></answer>\n";
        echo "    <answer fraction=\"0\"><text>false</text></answer>\n";
        echo "  </question>\n";
        echo "  <question type=\"essay\">\n";
        echo "    <name><text>Soal 3</text></name>\n";
        echo "    <questiontext format=\"html\"><text><![CDATA[<p>Jelaskan perbedaan jaringan LAN dan WAN!</p>]]></text></questiontext>\n";
        echo "    <defaultgrade>5</defaultgrade>\n";
        echo "  </question>\n";
        echo "</quiz>\n";
        exit;
    }
}

// Ambil info paket
$stmtP = $conn->prepare("SELECT p.*, m.nama_mapel FROM paket_soal p LEFT JOIN mapel m ON p.id_mapel = m.id_mapel WHERE p.id_paket = ? LIMIT 1");
$stmtP->bind_param('i', $id_paket);
$stmtP->execute();
$paket = $stmtP->get_result()->fetch_assoc();
$stmtP->close();

if (!$paket) {
    die('Paket soal tidak ditemukan.');
}

$uploadDir = __DIR__ . '/../../assets/uploads/soal/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}

// =====================
// HELPER FUNCTIONS
// =====================
function imp_clean_text(string $html): string
{
    $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('#<\s*br\s*/?\s*>#i', "\n", $text);
    $text = preg_replace('#</(p|div|li|tr)\s*>#i', "\n", $text);
    $text = strip_tags($text);
    $text = preg_replace("/\r\n|\r/", "\n", $text);
    $text = preg_replace("/[ \t]+\n/", "\n", $text);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);
    return trim($text);
}

function imp_save_base64_image(string $b64, string $ext, string $uploadDir, string $prefix = 'imp'): string
{
    $ext = strtolower(preg_replace('/[^a-z0-9]/', '', $ext));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
        $ext = 'png';
    }
    $bytes = base64_decode(preg_replace('/\s+/', '', $b64), true);
    if ($bytes === false || strlen($bytes) === 0) {
        return '';
    }
    $newName = $prefix . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
    if (@file_put_contents($uploadDir . $newName, $bytes) !== false) {
        return $newName;
    }
    return '';
}

function imp_extract_data_uri_image(string $html, string $uploadDir, string $prefix = 'imp'): string
{
    if (preg_match('/data:image\/(png|jpe?g|gif|webp);base64,([A-Za-z0-9+\/=\r\n]+)/i', $html, $m)) {
        $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
        return imp_save_base64_image($m[2], $ext, $uploadDir, $prefix);
    }
    return '';
}

// =====================
// 1. PARSER BLACKBOARD QTI XML / ZIP
// =====================
function imp_parse_blackboard_qti(string $xmlContent, array $zipImages = [], string $uploadDir = ''): array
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
        $errors[] = 'Tidak ditemukan elemen <item> soal di dalam file Blackboard QTI.';
        return ['items' => $parsed, 'errors' => $errors];
    }

    foreach ($itemNodes as $idx => $item) {
        $qHtmlParts = [];
        $matNodes = $xpath->query('.//*[local-name()="presentation"]//*[local-name()="material"]/*[local-name()="mattext" or local-name()="mat_formattedtext"]', $item);
        if ($matNodes && $matNodes->length > 0) {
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
                    $qHtmlParts[] = $mn->textContent;
                }
            }
        }

        $qHtml = implode("\n", $qHtmlParts);
        $qText = imp_clean_text($qHtml);

        if ($qText === '') {
            $errors[] = 'Item #' . ($idx + 1) . ': teks pertanyaan kosong.';
            continue;
        }

        // Cari gambar: dari <img src="...">, <matimage uri="...">, atau data URI base64
        $savedImage = '';
        if (!empty($zipImages)) {
            $candidates = [];
            if (preg_match_all('/src=["\']([^"\']+)["\']/i', $qHtml, $mImgs)) {
                foreach ($mImgs[1] as $src) $candidates[] = $src;
            }
            $matImgs = $xpath->query('.//*[local-name()="presentation"]//*[local-name()="matimage"]', $item);
            if ($matImgs && $matImgs->length > 0) {
                foreach ($matImgs as $mi) {
                    $uri = $mi->getAttribute('uri');
                    if ($uri !== '') $candidates[] = $uri;
                }
            }
            foreach ($candidates as $cand) {
                $decoded = urldecode($cand);
                $baseLow = strtolower(basename($decoded));
                $baseRaw = strtolower(basename($cand));
                if (isset($zipImages[$baseLow])) {
                    $savedImage = $zipImages[$baseLow];
                    break;
                }
                if (isset($zipImages[$baseRaw])) {
                    $savedImage = $zipImages[$baseRaw];
                    break;
                }
            }
        }
        if ($savedImage === '' && $uploadDir !== '') {
            $savedImage = imp_extract_data_uri_image($qHtml, $uploadDir, 'bb');
        }

        // Skor maksimal
        $skor = 1.0;
        $maxScoreNode = $xpath->query('.//*[local-name()="qmd_maximumscore"] | .//*[local-name()="fieldlabel"][text()="qmd_maximumscore"]/following-sibling::*[local-name()="fieldentry"]', $item);
        if ($maxScoreNode && $maxScoreNode->length > 0) {
            $valSkor = (float)trim($maxScoreNode->item(0)->textContent);
            if ($valSkor > 0) $skor = $valSkor;
        }

        // Pilihan jawaban
        $choiceNodes = $xpath->query('.//*[local-name()="response_label"]', $item);
        $choicesByIdent = [];
        $choiceOrder = [];
        if ($choiceNodes && $choiceNodes->length > 0) {
            foreach ($choiceNodes as $cn) {
                $ident = $cn->getAttribute('ident');
                $txtNode = $xpath->query('.//*[local-name()="mattext" or local-name()="mat_formattedtext"]', $cn);
                $cText = ($txtNode && $txtNode->length > 0) ? imp_clean_text($txtNode->item(0)->textContent) : trim($cn->textContent);
                if ($ident !== '') {
                    $choicesByIdent[$ident] = $cText;
                    $choiceOrder[] = $ident;
                }
            }
        }

        // Kunci jawaban
        $correctIdent = '';
        $condNodes = $xpath->query('.//*[local-name()="resprocessing"]//*[local-name()="respcondition"]', $item);
        if ($condNodes && $condNodes->length > 0) {
            foreach ($condNodes as $cond) {
                $titleAttr = strtolower($cond->getAttribute('title'));
                $setVarNodes = $xpath->query('.//*[local-name()="setvar"]', $cond);
                $isPositive = ($titleAttr === 'correct');
                if (!$isPositive && $setVarNodes && $setVarNodes->length > 0) {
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

        if (empty($choiceOrder)) {
            $parsed[] = [
                'tipe_soal'  => 'essay',
                'pertanyaan' => $qText,
                'opsi_a'     => '', 'opsi_b' => '', 'opsi_c' => '', 'opsi_d' => '', 'opsi_e' => '',
                'jawaban'    => '',
                'skor'       => $skor,
                'gambar'     => $savedImage,
            ];
            continue;
        }

        $lowerChoices = array_map(function ($k) use ($choicesByIdent) {
            return strtolower(trim($choicesByIdent[$k]));
        }, $choiceOrder);

        if (count($choiceOrder) === 2 && (in_array('true', $lowerChoices, true) || in_array('benar', $lowerChoices, true))) {
            $ansText = isset($choicesByIdent[$correctIdent]) ? strtolower(trim($choicesByIdent[$correctIdent])) : strtolower($correctIdent);
            $ans = in_array($ansText, ['true', 'benar', 't', '1'], true) ? 'Benar' : 'Salah';
            $parsed[] = [
                'tipe_soal'  => 'truefalse',
                'pertanyaan' => $qText,
                'opsi_a'     => '', 'opsi_b' => '', 'opsi_c' => '', 'opsi_d' => '', 'opsi_e' => '',
                'jawaban'    => $ans,
                'skor'       => $skor,
                'gambar'     => $savedImage,
            ];
            continue;
        }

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
        if ($jawaban === '') $jawaban = 'A';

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

// =====================
// 2. PARSER TXT (Bintang *A., Aiken ANSWER:, & Blackboard Tab-Delimited)
// =====================
function imp_parse_txt(string $content): array
{
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    $content = str_replace(["\r\n", "\r"], "\n", $content);
    $content = trim($content);
    $parsed = [];
    $errors = [];

    if ($content === '') {
        return ['items' => [], 'errors' => ['Isi file TXT kosong.']];
    }

    // Deteksi apakah Blackboard Tab-Delimited (baris diawali MC\t, MA\t, TF\t, ESS\t, SR\t, FIB\t)
    if (preg_match('/^(MC|MA|TF|ESS|SR|FIB)\t/im', $content)) {
        $lines = explode("\n", $content);
        $huruf = ['A', 'B', 'C', 'D', 'E'];
        foreach ($lines as $idx => $line) {
            $line = trim($line);
            if ($line === '') continue;
            $cols = explode("\t", $line);
            $type = strtoupper(trim($cols[0] ?? ''));
            $q = trim($cols[1] ?? '');
            if ($q === '') {
                $errors[] = 'Baris ' . ($idx + 1) . ': pertanyaan kosong.';
                continue;
            }
            if ($type === 'MC' || $type === 'MA') {
                $opsi = ['', '', '', '', ''];
                $jawaban = '';
                $optIdx = 0;
                for ($c = 2; $c < count($cols) && $optIdx < 5; $c += 2) {
                    $ot = trim($cols[$c] ?? '');
                    $of = strtolower(trim($cols[$c + 1] ?? ''));
                    if ($ot === '' && $of === '') continue;
                    $opsi[$optIdx] = $ot;
                    if (in_array($of, ['correct', 'benar', '1', 'true'], true) && $jawaban === '') {
                        $jawaban = $huruf[$optIdx];
                    }
                    $optIdx++;
                }
                if ($optIdx < 2 || $jawaban === '') {
                    $errors[] = 'Baris ' . ($idx + 1) . ': soal MC harus punya minimal 2 opsi dan 1 penanda correct.';
                    continue;
                }
                $parsed[] = [
                    'tipe_soal' => 'multichoice', 'pertanyaan' => $q,
                    'opsi_a' => $opsi[0], 'opsi_b' => $opsi[1], 'opsi_c' => $opsi[2], 'opsi_d' => $opsi[3], 'opsi_e' => $opsi[4],
                    'jawaban' => $jawaban, 'skor' => 1.0, 'gambar' => '',
                ];
            } elseif ($type === 'TF') {
                $ansRaw = strtolower(trim($cols[2] ?? ''));
                if (!in_array($ansRaw, ['true', 'false', 'benar', 'salah', 't', 'f', '1', '0'], true)) {
                    $errors[] = 'Baris ' . ($idx + 1) . ': jawaban TF harus true/false atau benar/salah.';
                    continue;
                }
                $parsed[] = [
                    'tipe_soal' => 'truefalse', 'pertanyaan' => $q,
                    'opsi_a' => '', 'opsi_b' => '', 'opsi_c' => '', 'opsi_d' => '', 'opsi_e' => '',
                    'jawaban' => in_array($ansRaw, ['true', 'benar', 't', '1'], true) ? 'Benar' : 'Salah',
                    'skor' => 1.0, 'gambar' => '',
                ];
            } elseif (in_array($type, ['ESS', 'SR', 'FIB'], true)) {
                $parsed[] = [
                    'tipe_soal' => 'essay', 'pertanyaan' => $q,
                    'opsi_a' => '', 'opsi_b' => '', 'opsi_c' => '', 'opsi_d' => '', 'opsi_e' => '',
                    'jawaban' => '', 'skor' => 1.0, 'gambar' => '',
                ];
            } else {
                $errors[] = 'Baris ' . ($idx + 1) . ": tipe '$type' tidak dikenali.";
            }
        }
        return ['items' => $parsed, 'errors' => $errors];
    }

    // Format Bintang (*A. / A.) atau Format Aiken (A. ... + ANSWER: B)
    // Pecah per blok soal secara cerdas:
    // - Jika ada penomoran "1. " / "2. ", pecah di awal nomor soal
    // - Jika tidak ada penomoran (Aiken murni), pecah per blok setelah "ANSWER:" atau baris kosong ganda
    $lines = explode("\n", $content);
    $blocks = [];
    $cur = [];
    $seenOption = false;

    foreach ($lines as $rawLine) {
        $line = trim($rawLine);
        if ($line === '') {
            if ($seenOption && !empty($cur)) {
                $blocks[] = $cur;
                $cur = [];
                $seenOption = false;
            }
            continue;
        }

        // Jika sudah melihat opsi pada blok saat ini dan menemukan awal soal baru ("1. " atau teks biasa bukan opsi & bukan ANSWER)
        $isOptionLine = (bool)preg_match('/^\*?[A-Ea-e][\.\)]\s*/', $line);
        $isAnswerLine = (bool)preg_match('/^(ANSWER|KUNCI|JAWABAN)\s*[:=]\s*[A-Ea-e]/i', $line);
        $isNumberedStart = (bool)preg_match('/^\d+[\.\)]\s+/', $line);

        if ($seenOption && !$isOptionLine && !$isAnswerLine) {
            $blocks[] = $cur;
            $cur = [$line];
            $seenOption = false;
            continue;
        }
        if ($isNumberedStart && $seenOption) {
            $blocks[] = $cur;
            $cur = [$line];
            $seenOption = false;
            continue;
        }

        $cur[] = $line;
        if ($isOptionLine) $seenOption = true;
        if ($isAnswerLine) {
            $blocks[] = $cur;
            $cur = [];
            $seenOption = false;
        }
    }
    if (!empty($cur)) {
        $blocks[] = $cur;
    }

    foreach ($blocks as $bIdx => $bLines) {
        $qLines = [];
        $opsi = ['A' => '', 'B' => '', 'C' => '', 'D' => '', 'E' => ''];
        $jawaban = '';
        $inOptions = false;

        foreach ($bLines as $row) {
            if (preg_match('/^(ANSWER|KUNCI|JAWABAN)\s*[:=]\s*([A-Ea-e])/i', $row, $mAns)) {
                $jawaban = strtoupper($mAns[2]);
                continue;
            }
            if (preg_match('/^(\*?)([A-Ea-e])[\.\)]\s*(.+)$/', $row, $mOpt)) {
                $inOptions = true;
                $letter = strtoupper($mOpt[2]);
                $opsi[$letter] = trim($mOpt[3]);
                if ($mOpt[1] === '*') {
                    $jawaban = $letter;
                }
                continue;
            }
            if (!$inOptions) {
                $qLines[] = $row;
            }
        }

        $pertanyaan = trim(implode("\n", $qLines));
        $pertanyaan = preg_replace('/^\d+[\.\)]\s*/', '', $pertanyaan);

        $filledOpts = array_filter($opsi, function ($v) { return $v !== ''; });
        if ($pertanyaan === '' || count($filledOpts) < 2) {
            $errors[] = 'Blok soal #' . ($bIdx + 1) . ': pertanyaan kosong atau pilihan jawaban kurang dari 2.';
            continue;
        }
        if ($jawaban === '') {
            $errors[] = 'Blok soal #' . ($bIdx + 1) . ' ("' . mb_substr($pertanyaan, 0, 40) . '..."): kunci jawaban tidak ditemukan (gunakan tanda * di depan opsi benar atau baris ANSWER: X).';
            continue;
        }

        $parsed[] = [
            'tipe_soal'  => 'multichoice',
            'pertanyaan' => $pertanyaan,
            'opsi_a'     => $opsi['A'],
            'opsi_b'     => $opsi['B'],
            'opsi_c'     => $opsi['C'],
            'opsi_d'     => $opsi['D'],
            'opsi_e'     => $opsi['E'],
            'jawaban'    => $jawaban,
            'skor'       => 1.0,
            'gambar'     => '',
        ];
    }

    return ['items' => $parsed, 'errors' => $errors];
}

// =====================
// 3. PARSER MOODLE XML (<quiz><question type="...">)
// =====================
function imp_parse_moodle_xml(string $xmlContent, string $uploadDir): array
{
    $parsed = [];
    $errors = [];

    $xmlContent = preg_replace('/^\xEF\xBB\xBF/', '', $xmlContent);
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    if (!$dom->loadXML($xmlContent, LIBXML_NOCDATA | LIBXML_NONET)) {
        $errors[] = 'File XML Moodle tidak valid atau rusak.';
        return ['items' => $parsed, 'errors' => $errors];
    }

    $xpath = new DOMXPath($dom);
    $qNodes = $xpath->query('//question');
    if (!$qNodes || $qNodes->length === 0) {
        $errors[] = 'Tidak ditemukan elemen <question> di dalam file XML Moodle.';
        return ['items' => $parsed, 'errors' => $errors];
    }

    $huruf = ['A', 'B', 'C', 'D', 'E'];

    foreach ($qNodes as $idx => $qn) {
        $type = strtolower(trim($qn->getAttribute('type')));
        if ($type === '' || $type === 'category' || $type === 'description') {
            continue;
        }

        // Ambil teks pertanyaan
        $qtNode = $xpath->query('./questiontext/text', $qn);
        $qHtml = ($qtNode && $qtNode->length > 0) ? (string)$qtNode->item(0)->textContent : '';
        $qText = imp_clean_text($qHtml);

        if ($qText === '') {
            $errors[] = 'Question #' . ($idx + 1) . ' (' . $type . '): teks pertanyaan kosong.';
            continue;
        }

        // Ekstrak gambar embedded (<file encoding="base64"> di dalam <questiontext> atau <img src="data:image/...">)
        $savedImage = '';
        $fileNodes = $xpath->query('./questiontext/file', $qn);
        if ($fileNodes && $fileNodes->length > 0) {
            foreach ($fileNodes as $fn) {
                $fname = $fn->getAttribute('name');
                $enc = strtolower($fn->getAttribute('encoding'));
                $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
                if (($enc === 'base64' || $enc === '') && in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                    $savedImage = imp_save_base64_image($fn->textContent, $ext, $uploadDir, 'moodle');
                    if ($savedImage !== '') break;
                }
            }
        }
        if ($savedImage === '') {
            $savedImage = imp_extract_data_uri_image($qHtml, $uploadDir, 'moodle');
        }

        // Default grade / skor
        $skor = 1.0;
        $dgNode = $xpath->query('./defaultgrade', $qn);
        if ($dgNode && $dgNode->length > 0) {
            $v = (float)trim($dgNode->item(0)->textContent);
            if ($v > 0) $skor = $v;
        }

        if ($type === 'essay' || $type === 'shortanswer' || $type === 'numerical') {
            $parsed[] = [
                'tipe_soal'  => 'essay',
                'pertanyaan' => $qText,
                'opsi_a'     => '', 'opsi_b' => '', 'opsi_c' => '', 'opsi_d' => '', 'opsi_e' => '',
                'jawaban'    => '',
                'skor'       => $skor,
                'gambar'     => $savedImage,
            ];
            continue;
        }

        if ($type === 'truefalse') {
            $ansNodes = $xpath->query('./answer', $qn);
            $ans = 'Benar';
            if ($ansNodes && $ansNodes->length > 0) {
                foreach ($ansNodes as $an) {
                    $frac = (float)$an->getAttribute('fraction');
                    if ($frac > 0) {
                        $tNode = $xpath->query('./text', $an);
                        $tVal = strtolower(trim($tNode && $tNode->length > 0 ? $tNode->item(0)->textContent : ''));
                        $ans = in_array($tVal, ['true', 'benar', '1'], true) ? 'Benar' : 'Salah';
                        break;
                    }
                }
            }
            $parsed[] = [
                'tipe_soal'  => 'truefalse',
                'pertanyaan' => $qText,
                'opsi_a'     => '', 'opsi_b' => '', 'opsi_c' => '', 'opsi_d' => '', 'opsi_e' => '',
                'jawaban'    => $ans,
                'skor'       => $skor,
                'gambar'     => $savedImage,
            ];
            continue;
        }

        if ($type === 'multichoice') {
            $ansNodes = $xpath->query('./answer', $qn);
            $opsi = ['', '', '', '', ''];
            $jawaban = '';
            $bestFrac = -1.0;
            $optIdx = 0;

            if ($ansNodes && $ansNodes->length > 0) {
                foreach ($ansNodes as $an) {
                    if ($optIdx >= 5) break;
                    $tNode = $xpath->query('./text', $an);
                    $aText = ($tNode && $tNode->length > 0) ? imp_clean_text($tNode->item(0)->textContent) : '';
                    if ($aText === '') continue;
                    $frac = (float)$an->getAttribute('fraction');
                    $opsi[$optIdx] = $aText;
                    if ($frac > 0 && $frac > $bestFrac) {
                        $bestFrac = $frac;
                        $jawaban = $huruf[$optIdx];
                    }
                    $optIdx++;
                }
            }

            if ($optIdx < 2) {
                $errors[] = 'Question #' . ($idx + 1) . ': pilihan ganda memiliki kurang dari 2 opsi.';
                continue;
            }
            if ($jawaban === '') $jawaban = 'A';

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
            continue;
        }

        $errors[] = 'Question #' . ($idx + 1) . ": tipe soal Moodle '$type' belum didukung (dilewati).";
    }

    return ['items' => $parsed, 'errors' => $errors];
}

// =====================
// PROSES SUBMIT IMPORT
// =====================
$berhasil = 0;
$gagal = 0;
$detail_errors = [];
$detected_format = '';
$sudah_proses = false;

$defaultFormat = $_GET['format'] ?? 'auto';
if (!in_array($defaultFormat, ['auto', 'blackboard', 'txt', 'moodle'], true)) {
    $defaultFormat = 'auto';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sudah_proses = true;
    $chosenFormat = $_POST['format_import'] ?? 'auto';
    $pastedText   = trim((string)($_POST['teks_manual'] ?? ''));
    $hasUpload    = !empty($_FILES['file_soal']['name']) && ($_FILES['file_soal']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
    $itemsToInsert = [];

    if ($hasUpload) {
        $origName = $_FILES['file_soal']['name'];
        $tmpPath  = $_FILES['file_soal']['tmp_name'];
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        if ($ext === 'zip' || $chosenFormat === 'blackboard' && $ext === 'zip') {
            $detected_format = 'Blackboard (ZIP)';
            if (!class_exists('ZipArchive')) {
                $detail_errors[] = 'Ekstensi PHP ZipArchive tidak aktif di server.';
            } else {
                $zip = new ZipArchive();
                if ($zip->open($tmpPath) === true) {
                    // Ekstrak seluruh gambar dari dalam ZIP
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
                                    $zipImages[strtolower(basename($entryName))] = $newImgName;
                                    $zipImages[strtolower(basename(urldecode($entryName)))] = $newImgName;
                                }
                            }
                        }
                    }

                    $foundXml = false;
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $entryName = $zip->getNameIndex($i);
                        $entryExt = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                        if (in_array($entryExt, ['dat', 'xml'], true) && stripos(basename($entryName), 'imsmanifest') === false) {
                            $raw = $zip->getFromIndex($i);
                            if ($raw === false) continue;
                            if (stripos($raw, '<item') !== false) {
                                $foundXml = true;
                                $resP = imp_parse_blackboard_qti($raw, $zipImages, $uploadDir);
                                $itemsToInsert = array_merge($itemsToInsert, $resP['items']);
                                $detail_errors = array_merge($detail_errors, $resP['errors']);
                            } elseif (stripos($raw, '<question') !== false && stripos($raw, '<quiz') !== false) {
                                $foundXml = true;
                                $resP = imp_parse_moodle_xml($raw, $uploadDir);
                                $itemsToInsert = array_merge($itemsToInsert, $resP['items']);
                                $detail_errors = array_merge($detail_errors, $resP['errors']);
                            }
                        }
                    }
                    $zip->close();

                    if (!$foundXml) {
                        $detail_errors[] = 'Tidak ditemukan file soal (.dat / .xml) di dalam arsip ZIP.';
                    }
                } else {
                    $detail_errors[] = 'Gagal membuka file ZIP.';
                }
            }
        } elseif (in_array($ext, ['xml', 'dat'], true)) {
            $raw = (string)file_get_contents($tmpPath);
            $isMoodle = ($chosenFormat === 'moodle') || (stripos($raw, '<quiz') !== false && stripos($raw, '<question') !== false);
            if ($isMoodle && $chosenFormat !== 'blackboard') {
                $detected_format = 'XML Moodle';
                $resP = imp_parse_moodle_xml($raw, $uploadDir);
            } else {
                $detected_format = 'Blackboard QTI (XML/DAT)';
                $resP = imp_parse_blackboard_qti($raw, [], $uploadDir);
            }
            $itemsToInsert = $resP['items'];
            $detail_errors = $resP['errors'];
        } elseif (in_array($ext, ['txt', 'tsv'], true)) {
            $detected_format = 'TXT (Aiken / Bintang / Tab)';
            $raw = (string)file_get_contents($tmpPath);
            $resP = imp_parse_txt($raw);
            $itemsToInsert = $resP['items'];
            $detail_errors = $resP['errors'];
        } else {
            $detail_errors[] = 'Ekstensi file .' . $ext . ' tidak didukung. Gunakan file .zip (Blackboard), .txt, atau .xml (Moodle).';
        }
    } elseif ($pastedText !== '') {
        if ($chosenFormat === 'moodle' || (stripos($pastedText, '<quiz') !== false && stripos($pastedText, '<question') !== false)) {
            $detected_format = 'XML Moodle (Teks)';
            $resP = imp_parse_moodle_xml($pastedText, $uploadDir);
        } elseif ($chosenFormat === 'blackboard' && stripos($pastedText, '<item') !== false) {
            $detected_format = 'Blackboard QTI (Teks)';
            $resP = imp_parse_blackboard_qti($pastedText, [], $uploadDir);
        } else {
            $detected_format = 'TXT (Teks)';
            $resP = imp_parse_txt($pastedText);
        }
        $itemsToInsert = $resP['items'];
        $detail_errors = $resP['errors'];
    } else {
        $detail_errors[] = 'Silakan pilih file (.zip / .txt / .xml) atau tempel teks soal terlebih dahulu.';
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
                $detail_errors[] = 'Gagal menyimpan soal nomor ' . $nomor . ': ' . $stmtIns->error;
            }
        }
        $stmtIns->close();
    }
    $gagal += count($detail_errors) > 0 && $berhasil === 0 ? 0 : 0;
}

require_once __DIR__ . '/_layout.php';
banksoal_render_layout_start($conn, 'Import Soal (Blackboard ZIP / TXT / XML Moodle)');
?>

<div class="card shadow-sm border-0 rounded-4 overflow-hidden">
    <div class="card-header bg-primary text-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-0 fw-bold"><i class="fas fa-file-import me-2"></i>Import Soal Terpadu</h5>
            <small class="opacity-75">
                Paket: <strong><?= htmlspecialchars($paket['nama_paket'], ENT_QUOTES, 'UTF-8') ?></strong>
                (<?= htmlspecialchars($paket['nama_mapel'] ?? '-', ENT_QUOTES, 'UTF-8') ?>)
            </small>
        </div>
        <a href="soal.php?id_paket=<?= $id_paket ?>" class="btn btn-light btn-sm fw-semibold">
            <i class="fas fa-arrow-left me-1"></i> Kembali ke Daftar Soal
        </a>
    </div>

    <div class="card-body p-4">
        <?php if ($sudah_proses): ?>
            <div class="alert <?= $berhasil > 0 ? 'alert-success' : 'alert-danger' ?> rounded-3">
                <div class="fw-bold mb-1">
                    <i class="fas <?= $berhasil > 0 ? 'fa-check-circle' : 'fa-exclamation-triangle' ?> me-1"></i>
                    Hasil Import <?= $detected_format !== '' ? '(' . htmlspecialchars($detected_format, ENT_QUOTES, 'UTF-8') . ')' : '' ?>
                </div>
                <div>Berhasil masuk ke paket soal: <strong><?= $berhasil ?></strong> soal.</div>
                <?php if (!empty($detail_errors)): ?>
                    <hr class="my-2">
                    <div class="small fw-semibold mb-1">Catatan / Baris dilewati (<?= count($detail_errors) ?>):</div>
                    <ul class="small mb-0 ps-3">
                        <?php foreach (array_slice($detail_errors, 0, 15) as $err): ?>
                            <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                        <?php if (count($detail_errors) > 15): ?>
                            <li><em>... dan <?= count($detail_errors) - 15 ?> catatan lainnya.</em></li>
                        <?php endif; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($berhasil > 0): ?>
                    <div class="mt-3">
                        <a href="soal.php?id_paket=<?= $id_paket ?>" class="btn btn-success btn-sm fw-semibold">
                            <i class="fas fa-list me-1"></i> Lihat Daftar Soal Sekarang
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- 3 Kartu Format Didukung -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                    <div class="fw-bold text-dark mb-1"><i class="fas fa-file-archive text-warning me-2"></i>1. Blackboard (ZIP)</div>
                    <div class="small text-muted">Mendukung arsip <code>.zip</code> ekspor Blackboard Learn / ExamView QTI beserta gambar di dalamnya (PG, Benar/Salah, Essay).</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                    <div class="fw-bold text-dark mb-1"><i class="fas fa-file-alt text-primary me-2"></i>2. Format TXT</div>
                    <div class="small text-muted">Mendukung <strong>Format Bintang</strong> (<code>*B.</code>), <strong>Format Aiken</strong> (<code>ANSWER: B</code>), dan <strong>Blackboard Tab-Delimited</strong> (<code>MC\t...</code>).</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 border rounded-3 bg-light h-100">
                    <div class="fw-bold text-dark mb-1"><i class="fas fa-file-code text-success me-2"></i>3. XML Moodle</div>
                    <div class="small text-muted">Mendukung file <code>.xml</code> standar Moodle (termasuk hasil Export XML dari aplikasi ini) beserta gambar Base64 (PG, Benar/Salah, Essay).</div>
                </div>
            </div>
        </div>

        <form method="post" enctype="multipart/form-data">
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Mode Format Import</label>
                    <select name="format_import" class="form-select">
                        <option value="auto" <?= $defaultFormat === 'auto' ? 'selected' : '' ?>>Deteksi Otomatis (Disarankan)</option>
                        <option value="blackboard" <?= $defaultFormat === 'blackboard' ? 'selected' : '' ?>>Blackboard (.zip / .dat / .xml)</option>
                        <option value="txt" <?= $defaultFormat === 'txt' ? 'selected' : '' ?>>TXT (Bintang / Aiken / Tab)</option>
                        <option value="moodle" <?= $defaultFormat === 'moodle' ? 'selected' : '' ?>>XML Moodle (.xml)</option>
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-semibold">Upload File Soal (<code>.zip</code>, <code>.txt</code>, <code>.xml</code>, <code>.dat</code>)</label>
                    <input type="file" name="file_soal" class="form-control" accept=".zip,.txt,.tsv,.xml,.dat">
                    <div class="form-text">Nomor soal baru otomatis melanjutkan dari nomor terakhir di paket ini.</div>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Atau Tempel Teks Soal Langsung <span class="text-muted fw-normal">(opsional jika tidak upload file)</span></label>
                <textarea name="teks_manual" rows="6" class="form-control font-monospace small" placeholder="Tempel teks format TXT (Bintang / Aiken / Tab) atau XML Moodle di sini..."></textarea>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap gap-2">
                    <a href="import_soal.php?id_paket=<?= $id_paket ?>&contoh=txt_bintang" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-download me-1"></i> Contoh TXT Bintang
                    </a>
                    <a href="import_soal.php?id_paket=<?= $id_paket ?>&contoh=txt_aiken" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-download me-1"></i> Contoh TXT Aiken
                    </a>
                    <a href="import_soal.php?id_paket=<?= $id_paket ?>&contoh=moodle_xml" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-download me-1"></i> Contoh XML Moodle
                    </a>
                </div>
                <button type="submit" class="btn btn-primary fw-bold px-4">
                    <i class="fas fa-upload me-1"></i> Mulai Import Soal
                </button>
            </div>
        </form>
    </div>
</div>

<?php banksoal_render_layout_end(); ?>
