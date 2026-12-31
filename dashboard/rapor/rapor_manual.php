<?php
session_start();
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../kurikulum/_init.php';
require_once __DIR__ . '/../../includes/rapor_manual_db.php';

if (!kurikulum_is_authorized()) {
    header('Location: ../../login.php');
    exit;
}

rapor_manual_ensure_table($conn);

// Endpoint AJAX: Kirim rapor manual ke Wali Kelas terkait
if (isset($_GET['ajax_kirim_walas']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $body = json_decode(file_get_contents('php://input'), true);
    $id_kelas = (int)($body['id_kelas'] ?? 0);
    $payload = $body['payload'] ?? null;

    if ($id_kelas <= 0 || !is_array($payload)) {
        echo json_encode(['ok' => false, 'error' => 'Pilih kelas / wali kelas tujuan terlebih dahulu.']);
        exit;
    }

    // Cari Wali Kelas untuk kelas yang dipilih
    $stW = $conn->prepare("
        SELECT k.nama_kelas, w.id_guru, g.nama_guru
        FROM tb_kelas k
        LEFT JOIN tb_walas w ON w.id_kelas = k.id_kelas
        LEFT JOIN guru g ON g.id_guru = w.id_guru
        WHERE k.id_kelas = ?
        LIMIT 1
    ");
    if (!$stW) {
        echo json_encode(['ok' => false, 'error' => 'Gagal memeriksa wali kelas: ' . $conn->error]);
        exit;
    }
    $stW->bind_param('i', $id_kelas);
    $stW->execute();
    $wRow = $stW->get_result()->fetch_assoc();
    $stW->close();

    if (!$wRow || empty($wRow['id_guru'])) {
        echo json_encode(['ok' => false, 'error' => 'Kelas ini belum memiliki Wali Kelas yang terpetakan di tb_walas.']);
        exit;
    }

    $id_guru_walas = (int)$wRow['id_guru'];
    $nama_kelas = trim((string)($wRow['nama_kelas'] ?? ''));
    $nama_walas = trim((string)($wRow['nama_guru'] ?? 'Wali Kelas'));
    $fields = is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
    $nama_siswa = trim((string)($fields['nama_siswa'] ?? ''));
    if ($nama_siswa === '') $nama_siswa = 'Rapor Kosong (' . $nama_kelas . ')';
    $nis_nisn = trim((string)($fields['nis_nisn'] ?? ''));
    $jenis_rapor = ($payload['jenis'] ?? 'akhir') === 'tengah' ? 'tengah' : 'akhir';
    $payload_json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $sent_by = trim((string)($_SESSION['nama_user'] ?? ($_SESSION['username'] ?? 'Kurikulum')));

    $stIns = $conn->prepare("
        INSERT INTO tb_rapor_manual_walas (id_kelas, id_guru_walas, nama_kelas, nama_siswa, nis_nisn, jenis_rapor, payload_json, is_active, sent_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)
    ");
    if (!$stIns) {
        echo json_encode(['ok' => false, 'error' => 'Gagal menyimpan kiriman: ' . $conn->error]);
        exit;
    }
    $stIns->bind_param('iissssss', $id_kelas, $id_guru_walas, $nama_kelas, $nama_siswa, $nis_nisn, $jenis_rapor, $payload_json, $sent_by);
    if ($stIns->execute()) {
        $stIns->close();
        $cntRes = $conn->query("SELECT COUNT(*) AS c FROM tb_rapor_manual_walas WHERE is_active = 1");
        $active_count = $cntRes ? (int)$cntRes->fetch_assoc()['c'] : 0;
        echo json_encode([
            'ok'           => true,
            'message'      => "Rapor manual berhasil dikirim ke {$nama_walas} (Wali Kelas {$nama_kelas}). Menu Rapor Manual kini aktif di akun Walas tersebut.",
            'active_count' => $active_count,
        ]);
    } else {
        $err = $stIns->error;
        $stIns->close();
        echo json_encode(['ok' => false, 'error' => 'Gagal mengirim rapor: ' . $err]);
    }
    exit;
}

// Endpoint AJAX: Daftar kiriman aktif di menu Walas
if (isset($_GET['ajax_list_kiriman'])) {
    header('Content-Type: application/json; charset=utf-8');
    $rows = [];
    $res = @$conn->query("
        SELECT rm.id, rm.id_kelas, rm.nama_kelas, rm.nama_siswa, rm.nis_nisn, rm.jenis_rapor, rm.sent_by, rm.created_at,
               g.nama_guru AS nama_walas
        FROM tb_rapor_manual_walas rm
        LEFT JOIN guru g ON g.id_guru = rm.id_guru_walas
        WHERE rm.is_active = 1
        ORDER BY rm.created_at DESC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) $rows[] = $r;
    }
    echo json_encode(['ok' => true, 'rows' => $rows]);
    exit;
}

// Endpoint AJAX: Muat payload kiriman ke editor
if (isset($_GET['ajax_get_kiriman'])) {
    header('Content-Type: application/json; charset=utf-8');
    $id_rm = (int)($_GET['id'] ?? 0);
    $st = $conn->prepare("SELECT payload_json FROM tb_rapor_manual_walas WHERE id = ? LIMIT 1");
    if ($st) {
        $st->bind_param('i', $id_rm);
        $st->execute();
        $r = $st->get_result()->fetch_assoc();
        $st->close();
        if ($r && !empty($r['payload_json'])) {
            echo json_encode(['ok' => true, 'payload' => json_decode($r['payload_json'], true)]);
            exit;
        }
    }
    echo json_encode(['ok' => false, 'error' => 'Data tidak ditemukan.']);
    exit;
}

// Endpoint AJAX: Reset / Tarik kiriman dari menu Walas (1 item atau semua)
if (isset($_GET['ajax_reset_kiriman']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $body = json_decode(file_get_contents('php://input'), true);
    if (!empty($body['reset_all'])) {
        $conn->query("UPDATE tb_rapor_manual_walas SET is_active = 0 WHERE is_active = 1");
        echo json_encode(['ok' => true, 'message' => 'Seluruh rapor manual sementara telah ditarik/direset dari semua akun Wali Kelas.', 'active_count' => 0]);
        exit;
    }
    $id_rm = (int)($body['id'] ?? 0);
    if ($id_rm <= 0) {
        echo json_encode(['ok' => false, 'error' => 'ID kiriman tidak valid.']);
        exit;
    }
    $st = $conn->prepare("UPDATE tb_rapor_manual_walas SET is_active = 0 WHERE id = ?");
    if ($st) {
        $st->bind_param('i', $id_rm);
        $st->execute();
        $st->close();
    }
    $cntRes = $conn->query("SELECT COUNT(*) AS c FROM tb_rapor_manual_walas WHERE is_active = 1");
    $active_count = $cntRes ? (int)$cntRes->fetch_assoc()['c'] : 0;
    echo json_encode(['ok' => true, 'message' => 'Rapor manual berhasil direset/ditarik dari menu Wali Kelas.', 'active_count' => $active_count]);
    exit;
}

// Ambil pengaturan sekolah & kepala sekolah dari tabel settings (fallback aman)
$nama_sekolah   = 'SMK NEGERI 1 CIKAMPEK';
$alamat_sekolah = 'Jl. Sukamanah Timur, Cikampek Baru, Kec. Jatisari, Kab. Karawang';
$jabatan_kepala = 'Kepala SMK Negeri 1 Cikampek';
$nama_kepala    = '............................................';
$nip_kepala     = '............................................';
$tahun_aktif    = kurikulum_get_tahun_aktif($conn);
$tanggal_rapor  = date('Y-m-d');

try {
    $chkSek = @$conn->query("SHOW TABLES LIKE 'dapodik_sekolah'");
    if ($chkSek && $chkSek->num_rows > 0) {
        if ($resSek = @$conn->query("SELECT nama_sekolah, alamat_sekolah, nama_kepala, nip_kepala FROM dapodik_sekolah LIMIT 1")) {
            if ($rowSek = $resSek->fetch_assoc()) {
                if (!empty($rowSek['nama_sekolah']))   $nama_sekolah   = trim((string)$rowSek['nama_sekolah']);
                if (!empty($rowSek['alamat_sekolah'])) $alamat_sekolah = trim((string)$rowSek['alamat_sekolah']);
                if (!empty($rowSek['nama_kepala']))    $nama_kepala    = trim((string)$rowSek['nama_kepala']);
                if (!empty($rowSek['nip_kepala']))     $nip_kepala     = trim((string)$rowSek['nip_kepala']);
            }
        }
    }
} catch (Throwable $e) {
    // Fallback default
}

try {
    $chkSetRapor = @$conn->query("SHOW TABLES LIKE 'tb_setting_rapor'");
    if ($chkSetRapor && $chkSetRapor->num_rows > 0) {
        if ($resSr = @$conn->query("SELECT * FROM tb_setting_rapor LIMIT 1")) {
            if ($rowSr = $resSr->fetch_assoc()) {
                if (!empty($rowSr['kepala_sekolah'])) $nama_kepala   = trim((string)$rowSr['kepala_sekolah']);
                if (!empty($rowSr['nip_kepala']))     $nip_kepala    = trim((string)$rowSr['nip_kepala']);
                if (!empty($rowSr['tanggal_rapor']))  $tanggal_rapor = trim((string)$rowSr['tanggal_rapor']);
            }
        }
    }
} catch (Throwable $e) {
    // Fallback default
}

try {
    $chkSettings = @$conn->query("SHOW TABLES LIKE 'settings'");
    if ($chkSettings && $chkSettings->num_rows > 0) {
        if ($resSet = @$conn->query("SELECT setting_key, setting_value FROM settings")) {
            $cfg = [];
            while ($rs = $resSet->fetch_assoc()) $cfg[$rs['setting_key']] = trim((string)$rs['setting_value']);
            if (!empty($cfg['nama_sekolah']))   $nama_sekolah   = $cfg['nama_sekolah'];
            if (!empty($cfg['alamat_sekolah'])) $alamat_sekolah = $cfg['alamat_sekolah'];
            if (!empty($cfg['nama_kepsek']))    $nama_kepala    = $cfg['nama_kepsek'];
            elseif (!empty($cfg['kepala_sekolah'])) $nama_kepala = $cfg['kepala_sekolah'];
            if (!empty($cfg['nip_kepsek']))     $nip_kepala     = $cfg['nip_kepsek'];
            elseif (!empty($cfg['nip_kepala_sekolah'])) $nip_kepala = $cfg['nip_kepala_sekolah'];
            if (!empty($cfg['tanggal_rapor']))  $tanggal_rapor  = $cfg['tanggal_rapor'];
        }
    }
} catch (Throwable $e) {
    // Fallback default bila tabel settings tidak tersedia
}

function rm_tanggal_id($tgl) {
    static $bulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $ts = strtotime((string)$tgl);
    if (!$ts) return date('d') . ' ' . $bulan[(int)date('n')] . ' ' . date('Y');
    return date('d', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

// Endpoint AJAX opsional: ambil daftar siswa & template mapel suatu kelas untuk mempermudah isi manual
if (isset($_GET['ajax_kelas'])) {
    header('Content-Type: application/json; charset=utf-8');
    $id_kls = (int)$_GET['ajax_kelas'];
    if ($id_kls <= 0) {
        echo json_encode(['ok' => false]);
        exit;
    }

    $kInfo = ['nama_kelas' => '', 'walas_nama' => '', 'walas_nip' => ''];
    $stK = $conn->prepare("
        SELECT k.nama_kelas, g.nama_guru AS walas_nama, g.nip AS walas_nip
        FROM tb_kelas k
        LEFT JOIN tb_walas w ON w.id_kelas = k.id_kelas
        LEFT JOIN guru g ON g.id_guru = w.id_guru
        WHERE k.id_kelas = ?
        LIMIT 1
    ");
    if ($stK) {
        $stK->bind_param('i', $id_kls);
        if ($stK->execute() && ($rk = $stK->get_result()->fetch_assoc())) {
            $kInfo = $rk;
        }
        $stK->close();
    }

    // Deteksi kolom nisn pada tb_siswa
    $has_nisn = false;
    if ($chkN = @$conn->query("SHOW COLUMNS FROM tb_siswa LIKE 'nisn'")) {
        $has_nisn = ($chkN->num_rows > 0);
    }
    $sel_nisn = $has_nisn ? 's.nisn' : "'' AS nisn";

    $siswa_arr = [];
    $stS = $conn->prepare("SELECT s.id_siswa, s.nis, $sel_nisn, s.nama_siswa FROM tb_siswa s WHERE s.id_kelas = ? ORDER BY s.nama_siswa ASC");
    if ($stS) {
        $stS->bind_param('i', $id_kls);
        if ($stS->execute()) {
            $resS = $stS->get_result();
            while ($rs = $resS->fetch_assoc()) $siswa_arr[] = $rs;
        }
        $stS->close();
    }

    // Ambil mapel terkonfigurasi untuk kelas ini (mapel_tingkat_jurusan -> fallback mapel umum)
    $mapel_arr = ['umum' => [], 'jurusan' => [], 'pilihan' => []];
    $group_key = '';
    if (preg_match('/^(XII|XI|X)[\s\-_]+([A-Za-z]+)/i', trim((string)$kInfo['nama_kelas']), $m)) {
        $group_key = strtoupper($m[1]) . '-' . strtoupper($m[2]);
    }
    $has_kat = false;
    if ($chkKat = @$conn->query("SHOW COLUMNS FROM mapel LIKE 'kategori'")) {
        $has_kat = ($chkKat->num_rows > 0);
    }
    $sel_kat = $has_kat ? 'm.kategori' : "'umum' AS kategori";
    if ($group_key !== '') {
        $stM = @$conn->prepare("
            SELECT m.nama_mapel, $sel_kat
            FROM mapel_tingkat_jurusan mtj
            INNER JOIN mapel m ON m.id_mapel = mtj.id_mapel
            WHERE mtj.group_key = ?
            ORDER BY mtj.urutan ASC, m.nama_mapel ASC
        ");
        if ($stM) {
            $stM->bind_param('s', $group_key);
            if ($stM->execute()) {
                $resM = $stM->get_result();
                while ($rm = $resM->fetch_assoc()) {
                    $kat = in_array($rm['kategori'], ['umum', 'jurusan', 'pilihan'], true) ? $rm['kategori'] : 'umum';
                    $mapel_arr[$kat][] = $rm['nama_mapel'];
                }
            }
            $stM->close();
        }
    }

    // Tentukan Fase otomatis dari tingkat kelas
    $fase = 'E';
    $nkUp = strtoupper(trim((string)$kInfo['nama_kelas']));
    if (strpos($nkUp, 'XI') === 0 || strpos($nkUp, '11') === 0 || strpos($nkUp, '12') === 0) {
        $fase = 'F';
    }

    echo json_encode([
        'ok'         => true,
        'nama_kelas' => $kInfo['nama_kelas'] ?? '',
        'fase'       => $fase,
        'walas_nama' => $kInfo['walas_nama'] ?? '',
        'walas_nip'  => $kInfo['walas_nip'] ?? '',
        'siswa'      => $siswa_arr,
        'mapel'      => $mapel_arr,
    ]);
    exit;
}

// Daftar kelas beserta Wali Kelasnya untuk dropdown "Tarik Template" & "Kirim ke Walas"
$kelas_list = [];
if ($resK = @$conn->query("
    SELECT k.id_kelas, k.nama_kelas, w.id_guru AS walas_id, g.nama_guru AS walas_nama
    FROM tb_kelas k
    LEFT JOIN tb_walas w ON w.id_kelas = k.id_kelas
    LEFT JOIN guru g ON g.id_guru = w.id_guru
    ORDER BY k.nama_kelas ASC
")) {
    while ($rk = $resK->fetch_assoc()) $kelas_list[] = $rk;
}

$active_kiriman_count = 0;
if ($resCnt = @$conn->query("SELECT COUNT(*) AS c FROM tb_rapor_manual_walas WHERE is_active = 1")) {
    $active_kiriman_count = (int)($resCnt->fetch_assoc()['c'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapor Kosong / Manual — Kurikulum SMKN 1 Cikampek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <style>
        /* === Toolbar Layar (Pancawaluya, tidak ikut tercetak) === */
        body {
            background: #eef3f0;
            margin: 0;
            padding: 0;
        }
        .pw-ribbon {
            height: 4px;
            background: linear-gradient(90deg, #065f46 0%, #10b981 35%, #f59e0b 70%, #0284c7 100%);
        }
        .rm-toolbar {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            background: rgba(255,255,255,0.96);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid #d9e4de;
            position: sticky;
            top: 0;
            z-index: 1030;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
        }
        .rm-helper-bar {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            background: #f8fbf9;
            border-bottom: 1px solid #dce6e0;
        }
        .rm-sheet-wrap {
            max-width: 215mm;
            margin: 20px auto 40px auto;
            background: #ffffff;
            padding: 16mm 14mm;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
            border-radius: 6px;
            position: relative;
        }

        /* === Editable Highlight (Hanya tampil di layar) === */
        [contenteditable="true"] {
            outline: none;
            border-radius: 3px;
            transition: background-color 0.15s, box-shadow 0.15s;
            min-height: 16px;
        }
        [contenteditable="true"]:hover {
            background-color: rgba(16, 185, 129, 0.08);
        }
        [contenteditable="true"]:focus {
            background-color: rgba(16, 185, 129, 0.13);
            box-shadow: inset 0 0 0 1px #10b981;
        }
        .row-del-btn {
            border: 0;
            background: #fee2e2;
            color: #b91c1c;
            border-radius: 4px;
            width: 20px;
            height: 20px;
            line-height: 18px;
            padding: 0;
            font-size: 11px;
            cursor: pointer;
            margin-left: 3px;
        }
        .row-del-btn:hover { background: #ef4444; color: #fff; }
        .add-row-strip {
            margin: 6px 0 4px 0;
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
        }

        /* === Gaya Resmi Cetak Rapor (Identik dengan dashboard/rapor/cetak.php) === */
        .rapor-sheet {
            font-family: 'Times New Roman', Times, serif;
            color: #000;
            position: relative;
        }
        .watermark-rapor {
            display: none;
        }
        .kop-rapor {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 6px;
            margin-bottom: 10px;
            border-bottom: 3px solid #000;
            position: relative;
        }
        .kop-rapor::after {
            content: '';
            position: absolute;
            left: 0;
            right: 0;
            bottom: -5px;
            border-bottom: 1px solid #000;
        }
        .kop-rapor-spacer { width: 82px; flex-shrink: 0; }
        .kop-rapor-logo {
            width: 82px;
            height: 82px;
            object-fit: contain;
            flex-shrink: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .kop-rapor-text { flex: 1; text-align: center; line-height: 1.25; }
        .kop-rapor-sekolah { font-size: 16pt; font-weight: bold; letter-spacing: 0.4px; text-transform: uppercase; }
        .kop-rapor-judul { font-size: 16pt; font-weight: bold; letter-spacing: 0.8px; margin-top: 1px; }
        .kop-rapor-ta { font-size: 13pt; font-weight: normal; margin-top: 1px; }

        table.info { width: 100%; border-collapse: collapse; margin: 0 auto 8px auto; font-size: 13px; }
        table.info td { padding: 2px 4px; vertical-align: top; }
        table.info td.kiri { width: 92px; }
        table.info td.kolom { width: 12px; text-align: center; }
        table.info td.kanan { width: 102px; }
        table.info td.isi { width: 34%; }

        table.rapor-table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
        table.rapor-table th, table.rapor-table td { border: 1px solid #000; padding: 4px 6px; vertical-align: top; }
        table.rapor-table th { font-weight: bold; text-align: center; }
        table.rapor-table td.no { width: 4%; text-align: center; }
        table.rapor-table td.mapelcol { width: 22%; text-align: left; }
        table.rapor-table td.nilai { width: 8%; text-align: center; }
        table.rapor-table td.capaian { width: 66%; text-align: justify; }
        .group-baris td { font-weight: bold; padding: 3px 7px; font-size: 12px; background: #f8f9fa; }

        .seksi-h2 { font-size: 14px; font-weight: bold; text-align: center; margin: 14px 0 6px 0; }
        table.ekskul { width: 100%; border-collapse: collapse; font-size: 11.5px; }
        table.ekskul th, table.ekskul td { border: 1px solid #000; padding: 4px 6px; vertical-align: top; text-align: left; }
        table.ekskul td.no { width: 4%; text-align: center; }

        .catatan { margin-top: 16px; font-size: 13px; width: 100%; border-collapse: collapse; }
        .catatan td { padding: 2px 4px; vertical-align: top; }
        .label-catatan { font-weight: bold; border-bottom: 1px solid #000; padding-bottom: 1px; }
        .kotak-catatan { border: 1px solid #000; min-height: 68px; padding: 6px 8px; }

        .ttd { margin-top: 26px; font-size: 13px; page-break-inside: avoid; break-inside: avoid; }
        .ttd .kolom { display: table; width: 100%; table-layout: fixed; }
        .ttd .kolom .isi-ttd { display: table-cell; width: 50%; text-align: center; vertical-align: top; padding: 0 12px; }
        .ttd .kolom .isi-ttd .atas { text-align: center; margin-bottom: 4px; }
        .ttd .kolom .isi-ttd .jabatan { text-align: center; font-weight: bold; }
        .ttd .kolom .isi-ttd .nama { margin-top: 72px; font-weight: bold; text-decoration: underline; white-space: nowrap; }
        .ttd .kolom .isi-ttd .nip { margin-top: 2px; white-space: nowrap; }
        .ttd .ttd-kepsek-row { margin-top: 24px; text-align: center; page-break-inside: avoid; break-inside: avoid; }
        .ttd .ttd-kepsek-row .atas { margin-bottom: 4px; }
        .ttd .ttd-kepsek-row .jabatan { font-weight: bold; }
        .ttd .ttd-kepsek-row .nama { margin-top: 72px; font-weight: bold; text-decoration: underline; white-space: nowrap; }
        .ttd .ttd-kepsek-row .nip { margin-top: 2px; white-space: nowrap; }

        .page-break-hint {
            border-top: 2px dashed #94a3b8;
            margin: 20px 0 10px 0;
            text-align: center;
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            font-size: 11px;
            color: #64748b;
            padding-top: 4px;
        }

        @page {
            size: A4 portrait;
            margin: 12mm 12mm 14mm 12mm;
        }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .rm-sheet-wrap {
                max-width: none;
                margin: 0;
                padding: 0;
                box-shadow: none;
                border-radius: 0;
            }
            [contenteditable="true"] {
                background: transparent !important;
                box-shadow: none !important;
            }
            .group-baris td { background: transparent !important; }
            .page-break-print { page-break-before: always; break-before: page; }
            .watermark-rapor {
                display: block;
                position: fixed;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                width: 115mm;
                opacity: 0.08;
                z-index: 0;
                pointer-events: none;
            }
            .rapor-sheet > * { position: relative; z-index: 1; }
        }
    </style>
</head>
<body>
    <div class="pw-ribbon no-print"></div>
    <header class="rm-toolbar py-2 px-3 px-lg-4 no-print">
        <div class="container-fluid px-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <img src="../../assets/jabar.png" alt="Jabar" style="height:34px;width:auto;">
                <img src="../../assets/logo.png" alt="SMK" style="height:34px;width:auto;">
                <div class="ms-1">
                    <div class="fw-bold text-success" style="font-size:0.95rem;line-height:1.2;">Rapor Kosong / Rapor Manual</div>
                    <div class="text-muted" style="font-size:0.72rem;font-weight:600;">Kurikulum SMKN 1 Cikampek &bull; Klik langsung di kolom rapor untuk mengetik</div>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="../kurikulum/index.php" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold">
                    <i class="bi bi-arrow-left me-1"></i>Kembali ke Kurikulum
                </a>
                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold" onclick="bukaModalKirimWalas()">
                    <i class="bi bi-send-fill me-1"></i>Kirim ke Walas
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold" onclick="bukaModalKelolaKiriman()">
                    <i class="bi bi-inbox-fill me-1"></i>Kiriman Walas
                    <span class="badge rounded-pill text-bg-primary ms-1" id="badgeKirimanCount"><?= $active_kiriman_count ?></span>
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold" onclick="kosongkanRapor()">
                    <i class="bi bi-eraser me-1"></i>Kosongkan
                </button>
                <button type="button" class="btn btn-sm btn-success rounded-pill px-4 fw-bold" onclick="window.print()">
                    <i class="bi bi-printer-fill me-1"></i>Cetak / PDF
                </button>
            </div>
        </div>
    </header>

    <!-- Bar Bantuan Opsional: Tarik Template Kelas / Identitas Siswa (tanpa mengubah DB) -->
    <div class="rm-helper-bar py-2 px-3 px-lg-4 no-print">
        <div class="container-fluid px-0 d-flex flex-wrap align-items-center gap-2 small">
            <span class="fw-bold text-success"><i class="bi bi-magic me-1"></i>Bantu Isi Cepat (Opsional):</span>
            <select id="rmJenisRapor" class="form-select form-select-sm" style="width:auto;" onchange="ubahJenisRapor(this.value)">
                <option value="akhir">Laporan Hasil Belajar (Akhir Semester)</option>
                <option value="tengah">Rapor Tengah Semester</option>
            </select>
            <select id="rmPilihKelas" class="form-select form-select-sm" style="width:auto;" onchange="tarikTemplateKelas(this.value)">
                <option value="">-- Tarik Daftar Mapel &amp; Walas dari Kelas --</option>
                <?php foreach ($kelas_list as $kl): ?>
                    <option value="<?= (int)$kl['id_kelas'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="rmPilihSiswa" class="form-select form-select-sm d-none" style="width:auto;max-width:260px;" onchange="isiIdentitasSiswa(this)">
                <option value="">-- Tarik Identitas Siswa --</option>
            </select>
            <span class="ms-auto text-muted" id="rmDraftStatus"><i class="bi bi-cloud-check text-success me-1"></i>Draft tersimpan otomatis di browser</span>
        </div>
    </div>

    <div class="rm-sheet-wrap">
        <img class="watermark-rapor" src="../../assets/logosmknrapor.jpg" alt="" aria-hidden="true">

        <div class="rapor-sheet" id="raporManualSheet">
            <!-- KOP RAPOR -->
            <div class="kop-rapor">
                <div class="kop-rapor-spacer" aria-hidden="true"></div>
                <div class="kop-rapor-text">
                    <div class="kop-rapor-sekolah" contenteditable="true" data-field="kop_sekolah"><?= htmlspecialchars($nama_sekolah) ?></div>
                    <div class="kop-rapor-judul" contenteditable="true" id="rmJudulKop" data-field="kop_judul">LAPORAN HASIL BELAJAR</div>
                    <div class="kop-rapor-ta">Tahun Pelajaran <span contenteditable="true" id="rmTahunKop" data-field="kop_tahun"><?= htmlspecialchars($tahun_aktif) ?></span></div>
                </div>
                <img class="kop-rapor-logo" src="../../assets/logo.png" alt="Logo SMKN 1 Cikampek" onerror="this.style.display='none'">
            </div>

            <!-- IDENTITAS MURID & SEKOLAH -->
            <table class="info">
                <tr>
                    <td class="kiri">Nama Murid</td><td class="kolom">:</td>
                    <td class="isi"><div contenteditable="true" id="rmNamaSiswa" data-field="nama_siswa"></div></td>
                    <td class="kanan">Sekolah</td><td class="kolom">:</td>
                    <td class="isi"><div contenteditable="true" data-field="nama_sekolah"><?= htmlspecialchars($nama_sekolah) ?></div></td>
                </tr>
                <tr>
                    <td class="kiri">NIS/NISN</td><td class="kolom">:</td>
                    <td class="isi"><div contenteditable="true" id="rmNisNisn" data-field="nis_nisn"></div></td>
                    <td class="kanan">Semester</td><td class="kolom">:</td>
                    <td class="isi"><div contenteditable="true" id="rmSemester" data-field="semester">1 (Ganjil)</div></td>
                </tr>
                <tr>
                    <td class="kiri">Kelas</td><td class="kolom">:</td>
                    <td class="isi"><div contenteditable="true" id="rmKelas" data-field="kelas"></div></td>
                    <td class="kanan">Tahun Ajaran</td><td class="kolom">:</td>
                    <td class="isi"><div contenteditable="true" id="rmTahunAjaran" data-field="tahun_ajaran"><?= htmlspecialchars($tahun_aktif) ?></div></td>
                </tr>
                <tr>
                    <td class="kiri">Fase</td><td class="kolom">:</td>
                    <td class="isi"><div contenteditable="true" id="rmFase" data-field="fase"></div></td>
                    <td class="kanan">Alamat</td><td class="kolom">:</td>
                    <td class="isi"><div contenteditable="true" data-field="alamat_sekolah"><?= htmlspecialchars($alamat_sekolah) ?></div></td>
                </tr>
            </table>

            <!-- TABEL NILAI -->
            <div class="add-row-strip no-print">
                <button type="button" class="btn btn-xs btn-sm btn-outline-success py-0 px-2" onclick="tambahBarisMapel('umum')">+ Mapel Umum</button>
                <button type="button" class="btn btn-xs btn-sm btn-outline-primary py-0 px-2" onclick="tambahBarisMapel('jurusan')">+ Mapel Jurusan</button>
                <button type="button" class="btn btn-xs btn-sm btn-outline-secondary py-0 px-2" onclick="tambahBarisMapel('pilihan')">+ Mapel Pilihan</button>
            </div>
            <table class="rapor-table" id="rmTabelNilai">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Mata Pelajaran</th>
                        <th>Nilai Akhir</th>
                        <th>Capaian Kompetensi</th>
                    </tr>
                </thead>
                <tbody id="rmTbodyUmum">
                    <tr class="group-baris"><td colspan="4">Mata Pelajaran Umum</td></tr>
                </tbody>
                <tbody id="rmTbodyJurusan">
                    <tr class="group-baris"><td colspan="4">Mata Pelajaran Jurusan</td></tr>
                </tbody>
                <tbody id="rmTbodyPilihan">
                    <tr class="group-baris"><td colspan="4">Mata Pelajaran Pilihan</td></tr>
                </tbody>
            </table>

            <!-- KOKURIKULER -->
            <div class="seksi-h2">Kokurikuler</div>
            <div class="add-row-strip no-print">
                <button type="button" class="btn btn-sm btn-outline-success py-0 px-2" onclick="tambahBarisKoku()">+ Baris Kokurikuler</button>
            </div>
            <table class="ekskul">
                <thead>
                    <tr>
                        <th style="width:4%; text-align:center;">No</th>
                        <th style="width:27%; text-align:left;">Nama Kegiatan</th>
                        <th style="width:69%; text-align:left;">Keterangan</th>
                    </tr>
                </thead>
                <tbody id="rmTbodyKoku"></tbody>
            </table>

            <!-- KEORGANISASIAN DAN EKSTRAKURIKULER -->
            <div class="seksi-h2">Keorganisasian dan Ekstrakurikuler</div>
            <div class="add-row-strip no-print">
                <button type="button" class="btn btn-sm btn-outline-success py-0 px-2" onclick="tambahBarisEkskul()">+ Baris Ekstrakurikuler</button>
            </div>
            <table class="ekskul">
                <thead>
                    <tr>
                        <th style="width:4%; text-align:center;">No</th>
                        <th style="width:27%; text-align:left;">Keorganisasian / Ekstrakurikuler</th>
                        <th style="width:15%; text-align:center;">Nilai</th>
                        <th style="width:54%; text-align:left;">Keterangan</th>
                    </tr>
                </thead>
                <tbody id="rmTbodyEkskul"></tbody>
            </table>

            <!-- HALAMAN 2: CATATAN & TANDA TANGAN -->
            <div class="page-break-hint no-print">--- Batas Halaman 2 saat Dicetak ---</div>
            <div class="page-break-print"></div>

            <table class="catatan">
                <tr>
                    <td style="width:100%;">
                        <div class="label-catatan">Ketidakhadiran</div>
                        <table style="margin-top:6px;">
                            <tr><td style="width:130px">&nbsp;&nbsp;Sakit</td><td style="width:16px;text-align:center">:</td><td>&nbsp;&nbsp;<span contenteditable="true" data-field="absen_sakit" style="display:inline-block;min-width:24px;">0</span> &nbsp; hari</td></tr>
                            <tr><td>&nbsp;&nbsp;Izin</td><td style="text-align:center">:</td><td>&nbsp;&nbsp;<span contenteditable="true" data-field="absen_izin" style="display:inline-block;min-width:24px;">0</span> &nbsp; hari</td></tr>
                            <tr><td>&nbsp;&nbsp;Tanpa Keterangan</td><td style="text-align:center">:</td><td>&nbsp;&nbsp;<span contenteditable="true" data-field="absen_alfa" style="display:inline-block;min-width:24px;">0</span> &nbsp; hari</td></tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding-top:16px;width:100%;">
                        <div class="label-catatan">Catatan Wali Kelas</div>
                        <div class="kotak-catatan" contenteditable="true" data-field="catatan_walas" style="margin-top:6px;min-height:80px;"></div>
                    </td>
                </tr>
                <tr>
                    <td style="width:100%;padding-top:16px;">
                        <div class="label-catatan">Keterangan Kenaikan Kelas</div>
                        <div class="kotak-catatan" contenteditable="true" data-field="keterangan_naik" style="margin-top:6px;min-height:60px;"></div>
                    </td>
                </tr>
                <tr>
                    <td style="width:100%;padding-top:16px;">
                        <div class="label-catatan">Tanggapan Orang Tua/Wali Murid</div>
                        <div class="kotak-catatan" contenteditable="true" data-field="tanggapan_ortu" style="margin-top:6px;min-height:76px;"></div>
                    </td>
                </tr>
            </table>

            <!-- TANDA TANGAN -->
            <div class="ttd">
                <div class="kolom">
                    <div class="isi-ttd" id="rmTtdOrtu">
                        <div class="atas">Mengetahui,</div>
                        <div class="jabatan">Orang Tua Murid</div>
                        <div class="nama" contenteditable="true" data-field="ttd_ortu">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</div>
                    </div>
                    <div class="isi-ttd">
                        <div class="atas" contenteditable="true" data-field="ttd_tanggal">Karawang, <?= htmlspecialchars(rm_tanggal_id($tanggal_rapor)) ?></div>
                        <div class="jabatan">Wali Kelas</div>
                        <div class="nama" contenteditable="true" id="rmWalasNama" data-field="walas_nama">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</div>
                        <div class="nip" contenteditable="true" id="rmWalasNip" data-field="walas_nip">NIP. ............................................</div>
                    </div>
                </div>
                <div class="ttd-kepsek-row" id="rmTtdKepsek">
                    <div class="atas">Mengetahui,</div>
                    <div class="jabatan" contenteditable="true" data-field="jabatan_kepala"><?= htmlspecialchars($jabatan_kepala) ?></div>
                    <div class="nama" contenteditable="true" data-field="nama_kepala"><?= htmlspecialchars($nama_kepala) ?></div>
                    <div class="nip" contenteditable="true" data-field="nip_kepala">NIP. <?= htmlspecialchars($nip_kepala) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Kirim Rapor Manual ke Wali Kelas -->
    <div class="modal fade no-print" id="modalKirimWalas" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header text-white" style="background:linear-gradient(125deg,#043326,#065f46);">
                    <h5 class="modal-title fw-bold"><i class="bi bi-send-fill me-2"></i>Kirim Rapor Manual ke Wali Kelas</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4" style="font-family:'Plus Jakarta Sans',system-ui,sans-serif;">
                    <p class="small text-muted mb-3">
                        Rapor manual ini akan muncul sebagai <strong>menu sementara (Rapor Manual)</strong> di akun Wali Kelas tujuan, dan dapat Anda tarik/reset kapan saja setelah selesai dicetak.
                    </p>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Pilih Kelas &amp; Wali Kelas Tujuan <span class="text-danger">*</span></label>
                        <select id="rmTargetKelasKirim" class="form-select">
                            <option value="">-- Pilih Kelas / Wali Kelas --</option>
                            <?php foreach ($kelas_list as $kl): ?>
                                <option value="<?= (int)$kl['id_kelas'] ?>" <?= empty($kl['walas_id']) ? 'disabled' : '' ?>>
                                    <?= htmlspecialchars($kl['nama_kelas']) ?> — <?= !empty($kl['walas_nama']) ? htmlspecialchars($kl['walas_nama']) : '(Belum ada Walas)' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="p-2 rounded-3 bg-light border small">
                        <div><strong>Siswa:</strong> <span id="rmPreviewSiswaKirim">-</span></div>
                        <div><strong>Jenis:</strong> <span id="rmPreviewJenisKirim">-</span></div>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="font-family:'Plus Jakarta Sans',system-ui,sans-serif;">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary btn-sm rounded-pill px-4 fw-bold" id="btnKonfirmasiKirimWalas" onclick="kirimKeWalas()">
                        <i class="bi bi-send-check me-1"></i>Kirim Sekarang
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Kelola / Reset Kiriman Rapor Manual di Akun Walas -->
    <div class="modal fade no-print" id="modalKelolaKiriman" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header text-white" style="background:linear-gradient(125deg,#043326,#065f46);">
                    <h5 class="modal-title fw-bold"><i class="bi bi-inbox-fill me-2"></i>Rapor Manual Aktif di Menu Wali Kelas</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3" style="font-family:'Plus Jakarta Sans',system-ui,sans-serif;">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <small class="text-muted">Menu <strong>Rapor Manual</strong> di akun Wali Kelas hanya tampil selama masih ada kiriman aktif di bawah ini.</small>
                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 fw-semibold" onclick="resetSemuaKiriman()">
                            <i class="bi bi-trash3 me-1"></i>Reset Semua Kiriman
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Kelas &amp; Wali Kelas</th>
                                    <th>Nama Siswa</th>
                                    <th>Dikirim</th>
                                    <th class="text-center text-nowrap">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyKirimanWalas">
                                <tr><td colspan="4" class="text-center text-muted py-3">Memuat data...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light" style="font-family:'Plus Jakarta Sans',system-ui,sans-serif;">
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    const DRAFT_KEY = 'epoin_rapor_manual_draft_v1';
    let cachedSiswaKelas = [];

    function buatBarisMapel(nama = '', nilai = '', capaian = '') {
        const tr = document.createElement('tr');
        tr.className = 'mapel-row';
        tr.innerHTML = `
            <td class="no"><span class="row-num">1</span><button type="button" class="row-del-btn no-print" title="Hapus baris" onclick="hapusBaris(this)">&times;</button></td>
            <td class="mapelcol" contenteditable="true"></td>
            <td class="nilai" contenteditable="true"></td>
            <td class="capaian" contenteditable="true"></td>
        `;
        tr.querySelector('.mapelcol').textContent = nama;
        tr.querySelector('.nilai').textContent = nilai;
        tr.querySelector('.capaian').textContent = capaian;
        return tr;
    }

    function tambahBarisMapel(grup, nama = '', nilai = '', capaian = '') {
        const mapId = { umum: 'rmTbodyUmum', jurusan: 'rmTbodyJurusan', pilihan: 'rmTbodyPilihan' };
        const tb = document.getElementById(mapId[grup] || 'rmTbodyUmum');
        if (!tb) return;
        tb.appendChild(buatBarisMapel(nama, nilai, capaian));
        renumberAll();
        simpanDraft();
    }

    function tambahBarisKoku(keg = '', ket = '') {
        const tb = document.getElementById('rmTbodyKoku');
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="no"><span class="row-num">1</span><button type="button" class="row-del-btn no-print" title="Hapus baris" onclick="hapusBaris(this)">&times;</button></td>
            <td contenteditable="true"></td>
            <td contenteditable="true"></td>
        `;
        tr.children[1].textContent = keg;
        tr.children[2].textContent = ket;
        tb.appendChild(tr);
        renumberAll();
        simpanDraft();
    }

    function tambahBarisEkskul(nama = '', nilai = '', ket = '') {
        const tb = document.getElementById('rmTbodyEkskul');
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="no"><span class="row-num">1</span><button type="button" class="row-del-btn no-print" title="Hapus baris" onclick="hapusBaris(this)">&times;</button></td>
            <td contenteditable="true"></td>
            <td style="text-align:center;" contenteditable="true"></td>
            <td contenteditable="true"></td>
        `;
        tr.children[1].textContent = nama;
        tr.children[2].textContent = nilai;
        tr.children[3].textContent = ket;
        tb.appendChild(tr);
        renumberAll();
        simpanDraft();
    }

    function hapusBaris(btn) {
        const tr = btn.closest('tr');
        if (tr) tr.remove();
        renumberAll();
        simpanDraft();
    }

    function renumberAll() {
        let noM = 1;
        document.querySelectorAll('#rmTabelNilai tr.mapel-row').forEach(tr => {
            const sp = tr.querySelector('.row-num');
            if (sp) sp.textContent = noM++;
        });
        let noK = 1;
        document.querySelectorAll('#rmTbodyKoku tr').forEach(tr => {
            const sp = tr.querySelector('.row-num');
            if (sp) sp.textContent = noK++;
        });
        let noE = 1;
        document.querySelectorAll('#rmTbodyEkskul tr').forEach(tr => {
            const sp = tr.querySelector('.row-num');
            if (sp) sp.textContent = noE++;
        });
    }

    function ubahJenisRapor(jenis) {
        const judul = document.getElementById('rmJudulKop');
        const ortu = document.getElementById('rmTtdOrtu');
        const kepsek = document.getElementById('rmTtdKepsek');
        if (jenis === 'tengah') {
            judul.textContent = 'RAPOR TENGAH SEMESTER';
            ortu.style.display = 'none';
            kepsek.style.display = 'none';
        } else {
            judul.textContent = 'LAPORAN HASIL BELAJAR';
            ortu.style.display = '';
            kepsek.style.display = '';
        }
        simpanDraft();
    }

    async function tarikTemplateKelas(idKelas) {
        const selSiswa = document.getElementById('rmPilihSiswa');
        cachedSiswaKelas = [];
        if (!idKelas) {
            selSiswa.classList.add('d-none');
            return;
        }
        try {
            const resp = await fetch('rapor_manual.php?ajax_kelas=' + encodeURIComponent(idKelas));
            const data = await resp.json();
            if (!data.ok) return;

            document.getElementById('rmKelas').textContent = data.nama_kelas || '';
            document.getElementById('rmFase').textContent = data.fase || '';
            if (data.walas_nama) document.getElementById('rmWalasNama').textContent = data.walas_nama;
            if (data.walas_nip) document.getElementById('rmWalasNip').textContent = 'NIP. ' + data.walas_nip;

            // Isi daftar mapel kelas jika ada
            const m = data.mapel || {};
            if ((m.umum && m.umum.length) || (m.jurusan && m.jurusan.length) || (m.pilihan && m.pilihan.length)) {
                if (confirm('Isi tabel Mata Pelajaran dengan daftar mapel kelas ' + data.nama_kelas + '? (Isian tabel mapel saat ini akan diganti)')) {
                    ['rmTbodyUmum', 'rmTbodyJurusan', 'rmTbodyPilihan'].forEach(id => {
                        const tb = document.getElementById(id);
                        tb.querySelectorAll('tr.mapel-row').forEach(r => r.remove());
                    });
                    (m.umum || []).forEach(nm => tambahBarisMapel('umum', nm, '', ''));
                    (m.jurusan || []).forEach(nm => tambahBarisMapel('jurusan', nm, '', ''));
                    (m.pilihan || []).forEach(nm => tambahBarisMapel('pilihan', nm, '', ''));
                }
            }

            // Isi dropdown siswa
            cachedSiswaKelas = Array.isArray(data.siswa) ? data.siswa : [];
            selSiswa.innerHTML = '<option value="">-- Tarik Identitas Siswa (' + cachedSiswaKelas.length + ') --</option>';
            cachedSiswaKelas.forEach((s, idx) => {
                const opt = document.createElement('option');
                opt.value = idx;
                opt.textContent = s.nama_siswa + (s.nis ? ' (' + s.nis + ')' : '');
                selSiswa.appendChild(opt);
            });
            selSiswa.classList.remove('d-none');
            simpanDraft();
        } catch (err) {
            alert('Gagal mengambil template kelas.');
        }
    }

    function isiIdentitasSiswa(sel) {
        const idx = sel.value;
        if (idx === '' || !cachedSiswaKelas[idx]) return;
        const s = cachedSiswaKelas[idx];
        document.getElementById('rmNamaSiswa').textContent = s.nama_siswa || '';
        document.getElementById('rmNisNisn').textContent = (s.nis || '-') + ' / ' + (s.nisn || '-');
        simpanDraft();
    }

    function initDefaultRows() {
        for (let i = 0; i < 6; i++) tambahBarisMapel('umum', '', '', '');
        for (let i = 0; i < 4; i++) tambahBarisMapel('jurusan', '', '', '');
        tambahBarisMapel('pilihan', '', '', '');
        tambahBarisKoku('', '');
        tambahBarisKoku('', '');
        tambahBarisEkskul('', '', '');
        tambahBarisEkskul('', '', '');
    }

    function kumpulkanPayloadRapor() {
        const fields = {};
        document.querySelectorAll('[data-field]').forEach(el => {
            fields[el.getAttribute('data-field')] = el.innerText;
        });
        const readMapel = (tbId) => Array.from(document.querySelectorAll('#' + tbId + ' tr.mapel-row')).map(tr => ({
            n: tr.querySelector('.mapelcol').innerText,
            v: tr.querySelector('.nilai').innerText,
            c: tr.querySelector('.capaian').innerText,
        }));
        const koku = Array.from(document.querySelectorAll('#rmTbodyKoku tr')).map(tr => ({
            k: tr.children[1].innerText,
            d: tr.children[2].innerText,
        }));
        const ekskul = Array.from(document.querySelectorAll('#rmTbodyEkskul tr')).map(tr => ({
            n: tr.children[1].innerText,
            v: tr.children[2].innerText,
            d: tr.children[3].innerText,
        }));
        return {
            jenis: document.getElementById('rmJenisRapor').value,
            fields,
            umum: readMapel('rmTbodyUmum'),
            jurusan: readMapel('rmTbodyJurusan'),
            pilihan: readMapel('rmTbodyPilihan'),
            koku,
            ekskul,
        };
    }

    function terapkanPayloadKeEditor(d) {
        if (!d) return;
        ['rmTbodyUmum', 'rmTbodyJurusan', 'rmTbodyPilihan'].forEach(id => {
            document.querySelectorAll('#' + id + ' tr.mapel-row').forEach(r => r.remove());
        });
        document.getElementById('rmTbodyKoku').innerHTML = '';
        document.getElementById('rmTbodyEkskul').innerHTML = '';

        if (d.jenis) {
            document.getElementById('rmJenisRapor').value = d.jenis;
            ubahJenisRapor(d.jenis);
        }
        if (d.fields) {
            Object.keys(d.fields).forEach(k => {
                const el = document.querySelector('[data-field="' + k + '"]');
                if (el) el.innerText = d.fields[k];
            });
        }
        (d.umum || []).forEach(r => tambahBarisMapel('umum', r.n, r.v, r.c));
        (d.jurusan || []).forEach(r => tambahBarisMapel('jurusan', r.n, r.v, r.c));
        (d.pilihan || []).forEach(r => tambahBarisMapel('pilihan', r.n, r.v, r.c));
        (d.koku || []).forEach(r => tambahBarisKoku(r.k, r.d));
        (d.ekskul || []).forEach(r => tambahBarisEkskul(r.n, r.v, r.d));
        if (!document.querySelectorAll('#rmTabelNilai tr.mapel-row').length) initDefaultRows();
        simpanDraft();
    }

    function simpanDraft() {
        try {
            localStorage.setItem(DRAFT_KEY, JSON.stringify(kumpulkanPayloadRapor()));
        } catch (e) {}
    }

    function bukaModalKirimWalas() {
        const selTop = document.getElementById('rmPilihKelas');
        const selTarget = document.getElementById('rmTargetKelasKirim');
        if (selTop && selTop.value) {
            selTarget.value = selTop.value;
        }
        const namaSw = (document.getElementById('rmNamaSiswa').innerText || '').trim();
        document.getElementById('rmPreviewSiswaKirim').textContent = namaSw || '(Rapor Kosong / Belum diisi nama)';
        document.getElementById('rmPreviewJenisKirim').textContent = document.getElementById('rmJudulKop').innerText;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalKirimWalas')).show();
    }

    async function kirimKeWalas() {
        const idKelas = document.getElementById('rmTargetKelasKirim').value;
        if (!idKelas) {
            alert('Silakan pilih Kelas / Wali Kelas tujuan terlebih dahulu.');
            return;
        }
        const btn = document.getElementById('btnKonfirmasiKirimWalas');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Mengirim...';
        try {
            const resp = await fetch('rapor_manual.php?ajax_kirim_walas=1', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id_kelas: idKelas, payload: kumpulkanPayloadRapor() })
            });
            const res = await resp.json();
            if (!res.ok) {
                alert(res.error || 'Gagal mengirim rapor ke Wali Kelas.');
                return;
            }
            document.getElementById('badgeKirimanCount').textContent = res.active_count ?? 0;
            bootstrap.Modal.getInstance(document.getElementById('modalKirimWalas')).hide();
            alert(res.message);
        } catch (e) {
            alert('Terjadi kesalahan jaringan saat mengirim ke Wali Kelas.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-send-check me-1"></i>Kirim Sekarang';
        }
    }

    async function bukaModalKelolaKiriman() {
        const tbody = document.getElementById('tbodyKirimanWalas');
        tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">Memuat daftar kiriman aktif...</td></tr>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalKelolaKiriman')).show();
        await muatDaftarKiriman();
    }

    async function muatDaftarKiriman() {
        const tbody = document.getElementById('tbodyKirimanWalas');
        try {
            const resp = await fetch('rapor_manual.php?ajax_list_kiriman=1');
            const res = await resp.json();
            const rows = (res && res.rows) ? res.rows : [];
            document.getElementById('badgeKirimanCount').textContent = rows.length;
            if (!rows.length) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4">Tidak ada rapor manual aktif di menu Wali Kelas saat ini.</td></tr>';
                return;
            }
            const esc = (s) => String(s || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
            tbody.innerHTML = rows.map(r => `
                <tr>
                    <td>
                        <div class="fw-bold">${esc(r.nama_kelas)}</div>
                        <div class="text-muted">${esc(r.nama_walas || '-')}</div>
                    </td>
                    <td>
                        <div class="fw-semibold">${esc(r.nama_siswa)}</div>
                        <div class="text-muted">${esc(r.nis_nisn || '-')}</div>
                    </td>
                    <td class="text-muted">${esc(r.created_at)}</td>
                    <td class="text-center text-nowrap">
                        <div class="d-inline-flex gap-1">
                            <button type="button" class="btn btn-sm btn-outline-primary" title="Muat ke Editor" onclick="muatKirimanKeEditor(${r.id})">
                                <i class="bi bi-pencil-square me-1"></i>Muat
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger" title="Reset / Tarik dari Menu Walas" onclick="resetSatuKiriman(${r.id})">
                                <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
                            </button>
                        </div>
                    </td>
                </tr>
            `).join('');
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center text-danger py-3">Gagal memuat data kiriman.</td></tr>';
        }
    }

    async function muatKirimanKeEditor(id) {
        try {
            const resp = await fetch('rapor_manual.php?ajax_get_kiriman=1&id=' + encodeURIComponent(id));
            const res = await resp.json();
            if (!res.ok || !res.payload) {
                alert(res.error || 'Gagal memuat rapor.');
                return;
            }
            terapkanPayloadKeEditor(res.payload);
            bootstrap.Modal.getInstance(document.getElementById('modalKelolaKiriman')).hide();
        } catch (e) {
            alert('Gagal memuat data kiriman.');
        }
    }

    async function resetSatuKiriman(id) {
        if (!confirm('Reset/tarik rapor manual ini dari menu Wali Kelas? Menu Rapor Manual di akun Walas terkait akan hilang jika tidak ada kiriman aktif lainnya.')) return;
        try {
            const resp = await fetch('rapor_manual.php?ajax_reset_kiriman=1', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id })
            });
            const res = await resp.json();
            if (res.ok) {
                await muatDaftarKiriman();
            } else {
                alert(res.error || 'Gagal mereset kiriman.');
            }
        } catch (e) {
            alert('Terjadi kesalahan jaringan.');
        }
    }

    async function resetSemuaKiriman() {
        if (!confirm('Reset/tarik SEMUA rapor manual sementara dari seluruh akun Wali Kelas?')) return;
        try {
            const resp = await fetch('rapor_manual.php?ajax_reset_kiriman=1', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ reset_all: true })
            });
            const res = await resp.json();
            if (res.ok) {
                await muatDaftarKiriman();
                alert(res.message);
            }
        } catch (e) {
            alert('Terjadi kesalahan jaringan.');
        }
    }

    function muatDraft() {
        try {
            const raw = localStorage.getItem(DRAFT_KEY);
            if (!raw) { initDefaultRows(); return; }
            const d = JSON.parse(raw);
            if (d.jenis) {
                document.getElementById('rmJenisRapor').value = d.jenis;
                ubahJenisRapor(d.jenis);
            }
            if (d.fields) {
                Object.keys(d.fields).forEach(k => {
                    const el = document.querySelector('[data-field="' + k + '"]');
                    if (el) el.innerText = d.fields[k];
                });
            }
            (d.umum || []).forEach(r => tambahBarisMapel('umum', r.n, r.v, r.c));
            (d.jurusan || []).forEach(r => tambahBarisMapel('jurusan', r.n, r.v, r.c));
            (d.pilihan || []).forEach(r => tambahBarisMapel('pilihan', r.n, r.v, r.c));
            (d.koku || []).forEach(r => tambahBarisKoku(r.k, r.d));
            (d.ekskul || []).forEach(r => tambahBarisEkskul(r.n, r.v, r.d));
            if (!document.querySelectorAll('#rmTabelNilai tr.mapel-row').length) initDefaultRows();
        } catch (e) {
            initDefaultRows();
        }
    }

    function kosongkanRapor() {
        if (!confirm('Kosongkan seluruh isian Rapor Manual dan kembali ke blangko kosong?')) return;
        localStorage.removeItem(DRAFT_KEY);
        location.reload();
    }

    document.getElementById('raporManualSheet').addEventListener('input', simpanDraft);
    muatDraft();
    </script>
</body>
</html>
