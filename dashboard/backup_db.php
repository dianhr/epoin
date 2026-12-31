<?php
date_default_timezone_set('Asia/Jakarta');
session_start();

// Proteksi: hanya admin yang boleh mengunduh backup database
if (!isset($_SESSION['level']) || $_SESSION['level'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../config/koneksi.php';

if (empty($_SESSION['csrf_backup_db'])) {
    $_SESSION['csrf_backup_db'] = bin2hex(random_bytes(24));
}
$csrf_token = $_SESSION['csrf_backup_db'];

function bdb_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Ambil nama database aktif
$dbNameRes = $conn->query("SELECT DATABASE() AS db_name");
$dbNameRow = $dbNameRes ? $dbNameRes->fetch_assoc() : null;
$dbName = (string)($dbNameRow['db_name'] ?? ($db ?? 'database'));

$errorMsg     = '';
$successMsg   = '';
$restoreStats = null;
$activeTab    = 'backup';

/**
 * Streaming SQL/GZ restore parser (aman terhadap ';' di dalam string, escape \', komentar, & file besar)
 */
function bdb_restore_sql_file(mysqli $conn, string $filePath, bool $isGzip, bool $continueOnError = false): array
{
    if ($isGzip && !function_exists('gzopen')) {
        return ['ok' => false, 'message' => 'Ekstensi zlib/gzopen tidak tersedia di PHP untuk membaca file .gz. Ekstrak menjadi .sql terlebih dahulu.'];
    }

    $fp = $isGzip ? @gzopen($filePath, 'rb') : @fopen($filePath, 'rb');
    if (!$fp) {
        return ['ok' => false, 'message' => 'Gagal membuka file backup untuk dibaca.'];
    }

    @set_time_limit(0);
    @ini_set('memory_limit', '512M');
    $conn->set_charset('utf8mb4');
    @$conn->query('SET FOREIGN_KEY_CHECKS = 0');
    @$conn->query('SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO"');

    $startedAt = microtime(true);
    $executed  = 0;
    $failed    = 0;
    $errors    = [];

    $buffer     = '';
    $delimiter  = ';';
    $inSingle   = false;
    $inDouble   = false;
    $inBacktick = false;
    $inBlockCmt = false;
    $lineNo     = 0;
    $aborted    = false;

    $execStatement = static function (string $sql) use ($conn, &$executed, &$failed, &$errors, $continueOnError, &$aborted, &$lineNo): void {
        $sqlTrim = trim($sql);
        if ($sqlTrim === '') return;

        // Bersihkan DEFINER agar import lintas server/user tidak gagal
        if (stripos($sqlTrim, 'DEFINER=') !== false) {
            $sqlTrim = (string)preg_replace('/DEFINER\s*=\s*`[^`]+`@`[^`]+`\s+/i', '', $sqlTrim);
        }

        if ($conn->query($sqlTrim)) {
            $executed++;
            // Habiskan hasil tambahan jika ada
            while ($conn->more_results() && $conn->next_result()) {
                if ($rExtra = $conn->store_result()) $rExtra->free();
            }
        } else {
            $failed++;
            if (count($errors) < 15) {
                $errors[] = 'Baris ~' . $lineNo . ': ' . $conn->error . ' (' . mb_substr(preg_replace('/\s+/', ' ', $sqlTrim), 0, 110) . '...)';
            }
            if (!$continueOnError) {
                $aborted = true;
            }
        }
    };

    try {
        while (!($isGzip ? gzeof($fp) : feof($fp))) {
            $line = $isGzip ? gzgets($fp, 65536) : fgets($fp, 65536);
            if ($line === false) break;
            $lineNo++;

            // Hapus UTF-8 BOM di baris pertama
            if ($lineNo === 1 && strncmp($line, "\xEF\xBB\xBF", 3) === 0) {
                $line = substr($line, 3);
            }

            $trimmedLine = trim($line);

            // Deteksi perintah DELIMITER saat di luar string/komentar
            if (!$inSingle && !$inDouble && !$inBacktick && !$inBlockCmt && $buffer === '' && preg_match('/^DELIMITER\s+(\S+)/i', $trimmedLine, $dm)) {
                $delimiter = $dm[1];
                continue;
            }

            // Lewati baris komentar murni bila buffer kosong
            if (!$inSingle && !$inDouble && !$inBacktick && !$inBlockCmt && $buffer === '') {
                if ($trimmedLine === '' || strpos($trimmedLine, '--') === 0 || strpos($trimmedLine, '#') === 0) {
                    continue;
                }
            }

            $len = strlen($line);
            $delimLen = strlen($delimiter);
            for ($i = 0; $i < $len; $i++) {
                $ch   = $line[$i];
                $next = ($i + 1 < $len) ? $line[$i + 1] : '';

                if ($inBlockCmt) {
                    if ($ch === '*' && $next === '/') {
                        $inBlockCmt = false;
                        $i++;
                    }
                    continue;
                }

                if ($inSingle) {
                    $buffer .= $ch;
                    if ($ch === '\\' && $next !== '') {
                        $buffer .= $next;
                        $i++;
                    } elseif ($ch === "'") {
                        if ($next === "'") {
                            $buffer .= $next;
                            $i++;
                        } else {
                            $inSingle = false;
                        }
                    }
                    continue;
                }

                if ($inDouble) {
                    $buffer .= $ch;
                    if ($ch === '\\' && $next !== '') {
                        $buffer .= $next;
                        $i++;
                    } elseif ($ch === '"') {
                        if ($next === '"') {
                            $buffer .= $next;
                            $i++;
                        } else {
                            $inDouble = false;
                        }
                    }
                    continue;
                }

                if ($inBacktick) {
                    $buffer .= $ch;
                    if ($ch === '`') {
                        $inBacktick = false;
                    }
                    continue;
                }

                // Cek mulai komentar baris (-- atau #)
                if (($ch === '-' && $next === '-' && ($i + 2 >= $len || $line[$i + 2] === ' ' || $line[$i + 2] === "\t" || $line[$i + 2] === "\r" || $line[$i + 2] === "\n")) || $ch === '#') {
                    break;
                }
                // Cek mulai komentar blok /* ... */ (kecuali MySQL conditional /*! ... */)
                if ($ch === '/' && $next === '*' && ($i + 2 >= $len || $line[$i + 2] !== '!')) {
                    $inBlockCmt = true;
                    $i++;
                    continue;
                }

                if ($ch === "'") {
                    $inSingle = true;
                    $buffer .= $ch;
                    continue;
                }
                if ($ch === '"') {
                    $inDouble = true;
                    $buffer .= $ch;
                    continue;
                }
                if ($ch === '`') {
                    $inBacktick = true;
                    $buffer .= $ch;
                    continue;
                }

                // Cek delimiter akhir statement
                if ($delimLen === 1 && $ch === $delimiter) {
                    $execStatement($buffer);
                    $buffer = '';
                    if ($aborted) break 2;
                    continue;
                } elseif ($delimLen > 1 && substr($line, $i, $delimLen) === $delimiter) {
                    $execStatement($buffer);
                    $buffer = '';
                    $i += $delimLen - 1;
                    if ($aborted) break 2;
                    continue;
                }

                $buffer .= $ch;
            }
            if ($buffer !== '') {
                $buffer .= "\n";
            }
        }

        if (!$aborted && trim($buffer) !== '') {
            $execStatement($buffer);
        }
    } finally {
        if ($isGzip) {
            @gzclose($fp);
        } else {
            @fclose($fp);
        }
        @$conn->query('SET FOREIGN_KEY_CHECKS = 1');
        @$conn->query('SET AUTOCOMMIT = 1');
    }

    $elapsed = round(microtime(true) - $startedAt, 2);
    return [
        'ok'       => (!$aborted && ($failed === 0 || $continueOnError)),
        'executed' => $executed,
        'failed'   => $failed,
        'errors'   => $errors,
        'elapsed'  => $elapsed,
        'aborted'  => $aborted,
        'message'  => $aborted
            ? "Restore dihentikan pada error pertama setelah {$executed} query berhasil ({$elapsed} detik)."
            : ($failed > 0
                ? "Restore selesai dengan catatan: {$executed} query berhasil, {$failed} gagal ({$elapsed} detik)."
                : "Restore database berhasil! {$executed} query dieksekusi dalam {$elapsed} detik."),
    ];
}

// =====================
// PROSES RESTORE DATABASE (.sql / .sql.gz)
// =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_database'])) {
    $activeTab = 'restore';
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    $confirmText = strtoupper(trim((string)($_POST['confirm_restore'] ?? '')));
    $continueErr = isset($_POST['continue_on_error']) && $_POST['continue_on_error'] === '1';

    if (!hash_equals($csrf_token, $postedToken)) {
        $errorMsg = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } elseif ($confirmText !== 'RESTORE') {
        $errorMsg = 'Konfirmasi tidak cocok. Ketik kata RESTORE dengan benar untuk melanjutkan.';
    } elseif (empty($_FILES['sql_file']['name']) || ($_FILES['sql_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $uErr = (int)($_FILES['sql_file']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uErr === UPLOAD_ERR_INI_SIZE || $uErr === UPLOAD_ERR_FORM_SIZE) {
            $errorMsg = 'Ukuran file melebihi batas upload PHP (' . ini_get('upload_max_filesize') . '). Gunakan format .sql.gz atau naikkan upload_max_filesize di php.ini.';
        } else {
            $errorMsg = 'Pilih file backup .sql atau .sql.gz yang valid terlebih dahulu.';
        }
    } else {
        $origName = (string)$_FILES['sql_file']['name'];
        $lowerNm  = strtolower($origName);
        $isGzip   = (substr($lowerNm, -3) === '.gz');
        $isSql    = (substr($lowerNm, -4) === '.sql') || (substr($lowerNm, -7) === '.sql.gz');
        if (!$isSql && !$isGzip) {
            $errorMsg = 'Format file tidak didukung. Hanya menerima file .sql atau .sql.gz.';
        } else {
            $resRestore = bdb_restore_sql_file($conn, $_FILES['sql_file']['tmp_name'], $isGzip, $continueErr);
            $restoreStats = $resRestore;
            if (!empty($resRestore['ok'])) {
                $successMsg = $resRestore['message'];
            } else {
                $errorMsg = $resRestore['message'];
            }
        }
    }
}

// Ambil daftar semua tabel & view beserta estimasi baris dan ukuran
$tablesMeta = [];
$viewsMeta  = [];
$totalSizeBytes = 0;
$totalRowsEst   = 0;

try {
    $resStatus = $conn->query("SHOW TABLE STATUS");
    if ($resStatus) {
        while ($row = $resStatus->fetch_assoc()) {
            $isView = (empty($row['Engine']) && strtoupper((string)($row['Comment'] ?? '')) === 'VIEW');
            $item = [
                'TABLE_NAME'  => (string)$row['Name'],
                'TABLE_TYPE'  => $isView ? 'VIEW' : 'BASE TABLE',
                'ENGINE'      => (string)($row['Engine'] ?? '-'),
                'TABLE_ROWS'  => (int)($row['Rows'] ?? 0),
                'TOTAL_BYTES' => (int)($row['Data_length'] ?? 0) + (int)($row['Index_length'] ?? 0),
            ];
            if ($isView) {
                $viewsMeta[] = $item;
            } else {
                $tablesMeta[] = $item;
                $totalSizeBytes += $item['TOTAL_BYTES'];
                $totalRowsEst   += $item['TABLE_ROWS'];
            }
        }
        $resStatus->free();
    }
} catch (Throwable $e) {
    $errorMsg = 'Gagal membaca daftar tabel: ' . $e->getMessage();
}

$validTables = [];
foreach ($tablesMeta as $t) {
    $validTables[$t['TABLE_NAME']] = true;
}
$validViews = [];
foreach ($viewsMeta as $v) {
    $validViews[$v['TABLE_NAME']] = true;
}

// =====================
// PROSES DOWNLOAD BACKUP
// =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['download_backup'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf_token, $postedToken)) {
        $errorMsg = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $format = ($_POST['format'] ?? 'gzip') === 'sql' ? 'sql' : 'gzip';
        $canStreamGzip = function_exists('deflate_init') && defined('ZLIB_ENCODING_GZIP');
        $canFileGzip   = function_exists('gzopen');
        if ($format === 'gzip' && !$canStreamGzip && !$canFileGzip) {
            $format = 'sql';
        }
        $includeDrop = isset($_POST['include_drop']) && $_POST['include_drop'] === '1';
        $includeData = isset($_POST['include_data']) && $_POST['include_data'] === '1';
        $scope       = ($_POST['scope'] ?? 'all') === 'selected' ? 'selected' : 'all';

        $selectedTables = [];
        $selectedViews  = [];

        if ($scope === 'all') {
            $selectedTables = array_keys($validTables);
            $selectedViews  = array_keys($validViews);
        } else {
            $postedTables = is_array($_POST['tables'] ?? null) ? $_POST['tables'] : [];
            foreach ($postedTables as $tbl) {
                $tbl = (string)$tbl;
                if (isset($validTables[$tbl])) {
                    $selectedTables[] = $tbl;
                } elseif (isset($validViews[$tbl])) {
                    $selectedViews[] = $tbl;
                }
            }
        }

        if (empty($selectedTables) && empty($selectedViews)) {
            $errorMsg = 'Pilih minimal satu tabel atau view untuk diunduh.';
        } else {
            // Siapkan mode penulisan SEBELUM mengirim HTTP header
            $gzipMode   = 'none'; // 'deflate' | 'tmpfile' | 'none'
            $deflateCtx = null;
            $tmpGzPath  = '';
            $tmpGzFp    = null;

            if ($format === 'gzip') {
                if ($canStreamGzip) {
                    $deflateCtx = @deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
                    if ($deflateCtx !== false && $deflateCtx !== null) {
                        $gzipMode = 'deflate';
                    }
                }
                if ($gzipMode === 'none' && $canFileGzip) {
                    $tmpGzPath = tempnam(sys_get_temp_dir(), 'epoin_db_');
                    if ($tmpGzPath !== false) {
                        $tmpGzFp = @gzopen($tmpGzPath, 'wb6');
                        if ($tmpGzFp !== false) {
                            $gzipMode = 'tmpfile';
                        } else {
                            @unlink($tmpGzPath);
                            $tmpGzPath = '';
                        }
                    }
                }
                if ($gzipMode === 'none') {
                    // Fallback aman ke plain SQL jika kompresi tidak tersedia
                    $format = 'sql';
                }
            }

            // Lepaskan session lock agar tab lain tidak menunggu selama proses download
            session_write_close();

            @set_time_limit(0);
            @ini_set('memory_limit', '512M');
            @ini_set('zlib.output_compression', 'Off');
            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
            $conn->set_charset('utf8mb4');

            // Bersihkan semua output buffer jika ada
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            $timestamp = date('Ymd_His');
            $safeDb    = preg_replace('/[^A-Za-z0-9_-]+/', '_', $dbName);
            $ext       = ($format === 'gzip') ? 'sql.gz' : 'sql';
            $filename  = "backup_{$safeDb}_{$timestamp}.{$ext}";

            // Jika streaming langsung (deflate atau plain sql), kirim header sekarang
            if ($gzipMode !== 'tmpfile') {
                header('Content-Type: ' . ($format === 'gzip' ? 'application/gzip' : 'application/sql; charset=utf-8'));
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Content-Transfer-Encoding: binary');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                header('Pragma: no-cache');
                header('X-Content-Type-Options: nosniff');
            }

            $writeOut = static function (string $chunk) use ($gzipMode, $deflateCtx, $tmpGzFp) {
                if ($gzipMode === 'deflate') {
                    $compressed = deflate_add($deflateCtx, $chunk, ZLIB_NO_FLUSH);
                    if ($compressed !== '' && $compressed !== false) {
                        echo $compressed;
                        flush();
                    }
                } elseif ($gzipMode === 'tmpfile') {
                    gzwrite($tmpGzFp, $chunk);
                } else {
                    echo $chunk;
                    flush();
                }
            };

            $serverInfo = $conn->server_info ?? 'MySQL/MariaDB';
            $writeOut("-- =========================================================\n");
            $writeOut("-- Backup Database: `{$dbName}`\n");
            $writeOut("-- Waktu Export   : " . date('Y-m-d H:i:s') . " WIB\n");
            $writeOut("-- Server         : {$serverInfo}\n");
            $writeOut("-- Jumlah Tabel   : " . count($selectedTables) . " tabel, " . count($selectedViews) . " view\n");
            $writeOut("-- =========================================================\n\n");
            $writeOut("SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n");
            $writeOut("SET AUTOCOMMIT = 0;\n");
            $writeOut("START TRANSACTION;\n");
            $writeOut("SET time_zone = \"+07:00\";\n");
            $writeOut("SET NAMES utf8mb4;\n");
            $writeOut("SET FOREIGN_KEY_CHECKS = 0;\n\n");

            // Tipe kolom numerik & biner dari mysqli_fetch_field
            $numericTypes = [
                MYSQLI_TYPE_TINY, MYSQLI_TYPE_SHORT, MYSQLI_TYPE_LONG,
                MYSQLI_TYPE_LONGLONG, MYSQLI_TYPE_INT24, MYSQLI_TYPE_YEAR,
                MYSQLI_TYPE_FLOAT, MYSQLI_TYPE_DOUBLE, MYSQLI_TYPE_DECIMAL, MYSQLI_TYPE_NEWDECIMAL,
            ];
            $binaryTypes = [
                MYSQLI_TYPE_TINY_BLOB, MYSQLI_TYPE_MEDIUM_BLOB,
                MYSQLI_TYPE_LONG_BLOB, MYSQLI_TYPE_BLOB, MYSQLI_TYPE_BIT,
            ];

            // 1. Export semua BASE TABLE
            foreach ($selectedTables as $tableName) {
                $escapedTable = '`' . str_replace('`', '``', $tableName) . '`';

                $writeOut("-- ---------------------------------------------------------\n");
                $writeOut("-- Struktur tabel {$escapedTable}\n");
                $writeOut("-- ---------------------------------------------------------\n");

                if ($includeDrop) {
                    $writeOut("DROP TABLE IF EXISTS {$escapedTable};\n");
                }

                $resCreate = $conn->query("SHOW CREATE TABLE {$escapedTable}");
                if ($resCreate && ($rowCreate = $resCreate->fetch_assoc())) {
                    $createSql = $rowCreate['Create Table'] ?? array_values($rowCreate)[1] ?? '';
                    $writeOut($createSql . ";\n\n");
                    $resCreate->free();
                } else {
                    $writeOut("-- Gagal membaca struktur tabel {$escapedTable}: " . $conn->error . "\n\n");
                    continue;
                }

                if (!$includeData) {
                    continue;
                }

                // Gunakan unbuffered query (MYSQLI_USE_RESULT) agar hemat RAM untuk tabel besar
                $resData = $conn->query("SELECT * FROM {$escapedTable}", MYSQLI_USE_RESULT);
                if (!$resData) {
                    $writeOut("-- Gagal membaca data tabel {$escapedTable}: " . $conn->error . "\n\n");
                    continue;
                }

                $fields     = $resData->fetch_fields();
                $colNames   = [];
                $colIsNum   = [];
                $colIsBin   = [];
                foreach ($fields as $idx => $f) {
                    $colNames[]     = '`' . str_replace('`', '``', $f->name) . '`';
                    $colIsNum[$idx] = in_array($f->type, $numericTypes, true);
                    // Deteksi kolom binary/blob murni (flag BINARY_FLAG + charsetnr 63)
                    $colIsBin[$idx] = (in_array($f->type, $binaryTypes, true) && ((int)$f->charsetnr === 63));
                }
                $colListSql = implode(', ', $colNames);

                $batchSize   = 200;
                $batchRows   = [];
                $rowCounter  = 0;

                while ($row = $resData->fetch_row()) {
                    $vals = [];
                    foreach ($row as $i => $val) {
                        if ($val === null) {
                            $vals[] = 'NULL';
                        } elseif ($colIsBin[$i]) {
                            $vals[] = ($val === '') ? "''" : ('0x' . bin2hex($val));
                        } elseif ($colIsNum[$i] && is_numeric($val)) {
                            $vals[] = $val;
                        } else {
                            $vals[] = "'" . $conn->real_escape_string((string)$val) . "'";
                        }
                    }
                    $batchRows[] = '(' . implode(', ', $vals) . ')';
                    $rowCounter++;

                    if (count($batchRows) >= $batchSize) {
                        $writeOut("INSERT INTO {$escapedTable} ({$colListSql}) VALUES\n" . implode(",\n", $batchRows) . ";\n");
                        $batchRows = [];
                    }
                }

                if (!empty($batchRows)) {
                    $writeOut("INSERT INTO {$escapedTable} ({$colListSql}) VALUES\n" . implode(",\n", $batchRows) . ";\n");
                }
                $resData->free();

                if ($rowCounter > 0) {
                    $writeOut("-- Total baris {$escapedTable}: {$rowCounter}\n\n");
                } else {
                    $writeOut("-- (Tabel {$escapedTable} kosong)\n\n");
                }
            }

            // 2. Export semua VIEW (diletakkan setelah tabel agar tidak gagal saat import)
            foreach ($selectedViews as $viewName) {
                $escapedView = '`' . str_replace('`', '``', $viewName) . '`';
                $writeOut("-- ---------------------------------------------------------\n");
                $writeOut("-- Struktur view {$escapedView}\n");
                $writeOut("-- ---------------------------------------------------------\n");
                if ($includeDrop) {
                    $writeOut("DROP VIEW IF EXISTS {$escapedView};\n");
                }
                $resView = $conn->query("SHOW CREATE VIEW {$escapedView}");
                if ($resView && ($rowView = $resView->fetch_assoc())) {
                    $viewSql = $rowView['Create View'] ?? array_values($rowView)[1] ?? '';
                    // Hapus DEFINER=`user`@`host` agar mudah di-import di localhost dengan user berbeda
                    $viewSql = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s+/i', '', $viewSql);
                    $writeOut($viewSql . ";\n\n");
                    $resView->free();
                }
            }

            $writeOut("SET FOREIGN_KEY_CHECKS = 1;\n");
            $writeOut("COMMIT;\n");

            if ($gzipMode === 'deflate') {
                $finalChunk = deflate_add($deflateCtx, '', ZLIB_FINISH);
                if ($finalChunk !== '' && $finalChunk !== false) {
                    echo $finalChunk;
                }
                flush();
            } elseif ($gzipMode === 'tmpfile') {
                gzclose($tmpGzFp);
                $fsize = @filesize($tmpGzPath);
                header('Content-Type: application/gzip');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Content-Transfer-Encoding: binary');
                if ($fsize !== false) {
                    header('Content-Length: ' . $fsize);
                }
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                header('Pragma: no-cache');
                header('X-Content-Type-Options: nosniff');
                readfile($tmpGzPath);
                @unlink($tmpGzPath);
                flush();
            } else {
                flush();
            }
            exit;
        }
    }
}

function bdb_format_bytes(int $bytes): string
{
    if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
    if ($bytes >= 1048576)    return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024)       return number_format($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Backup &amp; Restore Database - <?= bdb_h($dbName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f1f5f9; }
        .hero-box {
            background: linear-gradient(120deg, #0f172a 0%, #1d4ed8 60%, #0ea5e9 100%);
            color: #fff;
            border-radius: 16px;
            padding: 22px 26px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, .14);
        }
        .card-clean {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, .04);
        }
        .table-scroll { max-height: 460px; overflow-y: auto; }
    </style>
</head>
<body class="py-4">
<div class="container" style="max-width: 1040px;">
    <div class="hero-box mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h4 class="mb-1 fw-bold"><i class="fas fa-database me-2"></i>Backup &amp; Restore Database</h4>
            <div class="small opacity-75">
                Database: <strong><?= bdb_h($dbName) ?></strong> &bull;
                <?= count($tablesMeta) ?> tabel, <?= count($viewsMeta) ?> view &bull;
                Estimasi total: <?= number_format($totalRowsEst) ?> baris (<?= bdb_format_bytes($totalSizeBytes) ?>)
            </div>
        </div>
        <a href="admin.php" class="btn btn-light btn-sm fw-semibold">
            <i class="fas fa-arrow-left me-1"></i> Kembali ke Dashboard
        </a>
    </div>

    <?php if ($successMsg !== ''): ?>
    <div class="alert alert-success d-flex align-items-center gap-2">
        <i class="fas fa-check-circle"></i>
        <div><?= bdb_h($successMsg) ?></div>
    </div>
    <?php endif; ?>

    <?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2">
        <i class="fas fa-exclamation-triangle"></i>
        <div><?= bdb_h($errorMsg) ?></div>
    </div>
    <?php endif; ?>

    <?php if (is_array($restoreStats) && !empty($restoreStats['errors'])): ?>
    <div class="card-clean p-3 mb-4 border-danger">
        <div class="fw-bold small text-danger mb-2"><i class="fas fa-bug me-1"></i>Catatan Error Query (maks 15 pertama):</div>
        <ul class="small font-monospace mb-0 text-danger">
            <?php foreach ($restoreStats['errors'] as $erLine): ?>
                <li><?= bdb_h($erLine) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <!-- TAB SWITCHER: BACKUP vs RESTORE -->
    <ul class="nav nav-pills gap-2 mb-3">
        <li class="nav-item">
            <button type="button" class="nav-link rounded-pill px-4 fw-semibold <?= $activeTab === 'backup' ? 'active' : 'bg-white border text-dark' ?>" id="btnTabBackup" onclick="switchDbTab('backup')">
                <i class="fas fa-download me-1"></i> Backup / Download Database
            </button>
        </li>
        <li class="nav-item">
            <button type="button" class="nav-link rounded-pill px-4 fw-semibold <?= $activeTab === 'restore' ? 'active bg-danger text-white' : 'bg-white border text-danger' ?>" id="btnTabRestore" onclick="switchDbTab('restore')">
                <i class="fas fa-upload me-1"></i> Restore Database (.sql / .sql.gz)
            </button>
        </li>
    </ul>

    <!-- PANEL 1: BACKUP -->
    <div id="panelBackup" class="<?= $activeTab === 'backup' ? '' : 'd-none' ?>">
    <form method="POST" id="backupForm">
        <input type="hidden" name="csrf_token" value="<?= bdb_h($csrf_token) ?>">
        <input type="hidden" name="download_backup" value="1">

        <div class="card-clean p-4 mb-4">
            <h6 class="fw-bold mb-3"><i class="fas fa-sliders-h me-2 text-primary"></i>Pengaturan Export</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold small">Cakupan Export</label>
                    <select name="scope" id="scopeSelect" class="form-select">
                        <option value="all" selected>Semua Tabel &amp; View (<?= count($tablesMeta) + count($viewsMeta) ?>)</option>
                        <option value="selected">Hanya Tabel yang Dicentang</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold small">Format File</label>
                    <select name="format" class="form-select">
                        <?php if ((function_exists('deflate_init') && defined('ZLIB_ENCODING_GZIP')) || function_exists('gzopen')): ?>
                        <option value="gzip" selected>Kompresi GZIP (.sql.gz) — Disarankan</option>
                        <?php endif; ?>
                        <option value="sql">SQL Biasa (.sql)</option>
                    </select>
                </div>
                <div class="col-md-4 d-flex flex-column justify-content-end gap-1">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="include_drop" value="1" id="chkDrop" checked>
                        <label class="form-check-label small" for="chkDrop">Sertakan <code>DROP TABLE IF EXISTS</code></label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="include_data" value="1" id="chkData" checked>
                        <label class="form-check-label small" for="chkData">Sertakan isi data (<code>INSERT INTO</code>)</label>
                    </div>
                </div>
            </div>

            <div class="mt-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="small text-muted">
                    <i class="fas fa-info-circle me-1"></i>
                    File <code>.sql.gz</code> dapat langsung di-import melalui <strong>phpMyAdmin localhost</strong> (tab <em>Import</em>) tanpa perlu diekstrak terlebih dahulu.
                </div>
                <button type="submit" class="btn btn-primary fw-bold px-4">
                    <i class="fas fa-download me-2"></i>Download Backup Database
                </button>
            </div>
        </div>

        <div class="card-clean p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h6 class="fw-bold mb-0"><i class="fas fa-table me-2 text-primary"></i>Daftar Tabel &amp; View</h6>
                <div class="d-flex align-items-center gap-2">
                    <input type="text" id="filterTable" class="form-control form-control-sm" placeholder="Cari nama tabel..." style="width: 220px;">
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="toggleAllTables(true)">Centang Semua</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="toggleAllTables(false)">Kosongkan</button>
                </div>
            </div>

            <div class="table-responsive table-scroll border rounded">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th style="width:42px" class="text-center">#</th>
                            <th>Nama Tabel / View</th>
                            <th>Tipe</th>
                            <th>Engine</th>
                            <th class="text-end">Est. Baris</th>
                            <th class="text-end">Ukuran</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($tablesMeta as $t): ?>
                        <tr class="tbl-row" data-name="<?= bdb_h(strtolower($t['TABLE_NAME'])) ?>">
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input tbl-chk" name="tables[]" value="<?= bdb_h($t['TABLE_NAME']) ?>" checked>
                            </td>
                            <td class="fw-semibold font-monospace small"><?= bdb_h($t['TABLE_NAME']) ?></td>
                            <td><span class="badge bg-primary-subtle text-primary">TABLE</span></td>
                            <td class="small text-muted"><?= bdb_h($t['ENGINE'] ?? '-') ?></td>
                            <td class="text-end small"><?= number_format((int)$t['TABLE_ROWS']) ?></td>
                            <td class="text-end small"><?= bdb_format_bytes((int)$t['TOTAL_BYTES']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ($viewsMeta as $v): ?>
                        <tr class="tbl-row" data-name="<?= bdb_h(strtolower($v['TABLE_NAME'])) ?>">
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input tbl-chk" name="tables[]" value="<?= bdb_h($v['TABLE_NAME']) ?>" checked>
                            </td>
                            <td class="fw-semibold font-monospace small"><?= bdb_h($v['TABLE_NAME']) ?></td>
                            <td><span class="badge bg-info-subtle text-info">VIEW</span></td>
                            <td class="small text-muted">-</td>
                            <td class="text-end small">-</td>
                            <td class="text-end small">-</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </form>
    </div>

    <!-- PANEL 2: RESTORE DATABASE -->
    <div id="panelRestore" class="<?= $activeTab === 'restore' ? '' : 'd-none' ?>">
        <div class="card-clean p-4" style="border-left: 5px solid #dc2626;">
            <h5 class="fw-bold text-danger mb-2"><i class="fas fa-history me-2"></i>Restore Database dari File Backup</h5>
            <div class="alert alert-warning small py-2 px-3 mb-3">
                <strong><i class="fas fa-exclamation-triangle me-1"></i>Peringatan Penting:</strong>
                Proses restore akan mengeksekusi seluruh perintah SQL di dalam file ke database aktif <strong><?= bdb_h($dbName) ?></strong> (dan dapat menimpa data tabel yang ada jika file mengandung <code>DROP TABLE</code>). <strong>Sangat disarankan mengunduh backup terbaru terlebih dahulu sebelum melakukan restore.</strong>
            </div>

            <form method="POST" enctype="multipart/form-data" id="restoreForm" onsubmit="return confirmRestoreSubmit()">
                <input type="hidden" name="csrf_token" value="<?= bdb_h($csrf_token) ?>">
                <input type="hidden" name="restore_database" value="1">

                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label fw-semibold small">Pilih File Backup (<code>.sql</code> atau <code>.sql.gz</code>) <span class="text-danger">*</span></label>
                        <input type="file" name="sql_file" id="sqlFileInput" class="form-control" accept=".sql,.gz,.sql.gz" required>
                        <div class="form-text">
                            Batas upload PHP saat ini: <strong>upload_max_filesize = <?= bdb_h(ini_get('upload_max_filesize')) ?></strong>,
                            <strong>post_max_size = <?= bdb_h(ini_get('post_max_size')) ?></strong>.
                            Gunakan format <code>.sql.gz</code> agar ukuran file jauh lebih kecil.
                        </div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold small">Ketik <code>RESTORE</code> untuk Konfirmasi <span class="text-danger">*</span></label>
                        <input type="text" name="confirm_restore" id="confirmRestoreInput" class="form-control font-monospace" placeholder="Ketik RESTORE" autocomplete="off" required>
                        <div class="form-text">Pengaman agar tidak menimpa database secara tidak sengaja.</div>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="continue_on_error" value="1" id="chkContinueErr">
                            <label class="form-check-label small" for="chkContinueErr">
                                Lanjutkan proses jika ada query yang error (<em>Continue on error</em> — berguna untuk restore parsial)
                            </label>
                        </div>
                    </div>
                    <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                        <div class="small text-muted">
                            <i class="fas fa-shield-alt me-1"></i>Mendukung pembacaan <em>streaming</em> (hemat RAM) &amp; otomatis menonaktifkan <code>FOREIGN_KEY_CHECKS</code> selama restore.
                        </div>
                        <button type="submit" class="btn btn-danger fw-bold px-4" id="btnRunRestore">
                            <i class="fas fa-upload me-2"></i>Mulai Restore Database
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function switchDbTab(tab) {
    const isRestore = (tab === 'restore');
    document.getElementById('panelBackup').classList.toggle('d-none', isRestore);
    document.getElementById('panelRestore').classList.toggle('d-none', !isRestore);
    const b1 = document.getElementById('btnTabBackup');
    const b2 = document.getElementById('btnTabRestore');
    if (b1) b1.className = 'nav-link rounded-pill px-4 fw-semibold ' + (!isRestore ? 'active' : 'bg-white border text-dark');
    if (b2) b2.className = 'nav-link rounded-pill px-4 fw-semibold ' + (isRestore ? 'active bg-danger text-white' : 'bg-white border text-danger');
}

function confirmRestoreSubmit() {
    const val = (document.getElementById('confirmRestoreInput')?.value || '').trim().toUpperCase();
    if (val !== 'RESTORE') {
        alert('Ketik kata RESTORE dengan benar untuk mengonfirmasi.');
        return false;
    }
    if (!confirm('Yakin ingin me-restore database aktif dengan file yang dipilih? Data lama pada tabel terkait akan tertimpa.')) {
        return false;
    }
    const btn = document.getElementById('btnRunRestore');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Sedang Restore Database... Jangan Tutup Halaman';
    }
    return true;
}

function toggleAllTables(checked) {
    document.querySelectorAll('.tbl-chk').forEach(cb => {
        if (cb.closest('tr').style.display !== 'none') cb.checked = checked;
    });
    document.getElementById('scopeSelect').value = 'selected';
}

document.querySelectorAll('.tbl-chk').forEach(cb => {
    cb.addEventListener('change', () => {
        document.getElementById('scopeSelect').value = 'selected';
    });
});

document.getElementById('filterTable').addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('.tbl-row').forEach(tr => {
        tr.style.display = (q === '' || tr.dataset.name.includes(q)) ? '' : 'none';
    });
});
</script>
</body>
</html>
