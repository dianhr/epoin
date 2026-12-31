<?php
/**
 * PHP JSON Front Controller — Aplikasi Pra-ARKAS & Mapping Mata Anggaran
 * Kompatibel penuh PHP 7.4 & PHP 8.1+.
 */
session_start();
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/pra_arkas_db.php';

pra_arkas_ensure_tables($conn);
$access = pra_arkas_get_access();

if (!$access['can_access']) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'Akses ditolak.']);
    exit;
}

$action = trim((string)($_REQUEST['action'] ?? 'bootstrap'));
$bulanNames = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

function pra_json($ok, $msg = '', $data = [])
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['ok' => (bool)$ok, 'message' => (string)$msg], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function pra_resolve_tahun($conn, $reqTahunId)
{
    $tid = (int)$reqTahunId;
    if ($tid > 0) {
        if ($r = @$conn->query("SELECT * FROM pra_tahun_anggaran WHERE id = {$tid} LIMIT 1")) {
            if ($w = $r->fetch_assoc()) return $w;
        }
    }
    if ($r = @$conn->query("SELECT * FROM pra_tahun_anggaran ORDER BY status_aktif DESC, tahun DESC LIMIT 1")) {
        if ($w = $r->fetch_assoc()) return $w;
    }
    return ['id' => 0, 'tahun' => (int)date('Y'), 'pagu_bosp_reguler' => 0, 'pagu_bopd' => 0, 'pagu_lainnya' => 0, 'status_aktif' => 1];
}

// =========================================================================
// EKSPOR CSV SIAP INPUT ARKAS (Urut: Bulan -> Sumber Dana -> Kode Keg -> Kode Rek)
// =========================================================================
if ($action === 'export_csv') {
    $tahun = pra_resolve_tahun($conn, $_GET['tahun_id'] ?? 0);
    $tid = (int)$tahun['id'];
    $onlyFinal = !empty($_GET['only_final']);

    $whereStatus = $onlyFinal ? "AND h.status = 'siap_input_arkas'" : "AND h.status NOT IN ('draft','ditunda')";
    $sql = "
        SELECT i.bulan_target, i.sumber_dana,
               COALESCE(rk.kode, '-') AS kode_kegiatan, COALESCE(rk.nama_kegiatan, '-') AS nama_kegiatan,
               COALESCE(rr.kode, '-') AS kode_rekening, COALESCE(rr.nama_rekening, '-') AS nama_rekening,
               COALESCE(rr.jenis_belanja, '-') AS jenis_belanja,
               h.bidang, h.judul_kegiatan, h.akar_masalah_pbd, h.status AS status_usulan,
               i.nama_item, i.spesifikasi, i.volume, i.satuan, i.harga_satuan,
               (i.volume * i.harga_satuan) AS subtotal, i.status_mapping
        FROM pra_usulan_item i
        INNER JOIN pra_usulan_header h ON h.id = i.header_id
        LEFT JOIN pra_ref_kegiatan rk ON rk.id = i.ref_kegiatan_id
        LEFT JOIN pra_ref_rekening rr ON rr.id = i.ref_rekening_id
        WHERE h.tahun_id = {$tid} {$whereStatus}
        ORDER BY i.bulan_target ASC, i.sumber_dana ASC, rk.kode ASC, rr.kode ASC, h.bidang ASC, i.id ASC
    ";

    $filename = 'Pra_ARKAS_' . (int)$tahun['tahun'] . ($onlyFinal ? '_Final' : '_Semua') . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM agar rapi dibuka di Microsoft Excel

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Bulan', 'Sumber Dana', 'Kode Kegiatan', 'Nama Kegiatan (ARKAS)',
        'Kode Rekening', 'Nama Rekening Belanja', 'Jenis Belanja',
        'Bidang Pengusul', 'Judul Rencana Kegiatan', 'Akar Masalah PBD',
        'Uraian Item', 'Spesifikasi', 'Volume', 'Satuan', 'Harga Satuan', 'Subtotal',
        'Status Mapping', 'Status Usulan'
    ]);

    if ($res = @$conn->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $bNum = (int)$row['bulan_target'];
            fputcsv($out, [
                $bulanNames[$bNum] ?? ('Bulan ' . $bNum),
                $row['sumber_dana'],
                $row['kode_kegiatan'],
                $row['nama_kegiatan'],
                $row['kode_rekening'],
                $row['nama_rekening'],
                $row['jenis_belanja'],
                $row['bidang'],
                $row['judul_kegiatan'],
                $row['akar_masalah_pbd'],
                $row['nama_item'],
                $row['spesifikasi'],
                (float)$row['volume'],
                $row['satuan'],
                (int)$row['harga_satuan'],
                (float)$row['subtotal'],
                $row['status_mapping'],
                $row['status_usulan'],
            ]);
        }
    }
    fclose($out);
    exit;
}

// =========================================================================
// DATA JSON UNTUK EKSPOR EXCEL (.XLSX) VIA SHEETJS CDN
// =========================================================================
if ($action === 'export_data') {
    $tahun = pra_resolve_tahun($conn, $_GET['tahun_id'] ?? 0);
    $tid = (int)$tahun['id'];
    $onlyFinal = !empty($_GET['only_final']);

    $whereStatus = $onlyFinal ? "AND h.status = 'siap_input_arkas'" : "AND h.status NOT IN ('draft','ditunda')";
    $sql = "
        SELECT i.bulan_target, i.sumber_dana,
               COALESCE(rk.kode, '-') AS kode_kegiatan, COALESCE(rk.nama_kegiatan, '-') AS nama_kegiatan,
               COALESCE(rr.kode, '-') AS kode_rekening, COALESCE(rr.nama_rekening, '-') AS nama_rekening,
               COALESCE(rr.jenis_belanja, '-') AS jenis_belanja,
               h.bidang, h.judul_kegiatan, h.akar_masalah_pbd, h.status AS status_usulan,
               i.nama_item, i.spesifikasi, i.volume, i.satuan, i.harga_satuan,
               (i.volume * i.harga_satuan) AS subtotal, i.status_mapping
        FROM pra_usulan_item i
        INNER JOIN pra_usulan_header h ON h.id = i.header_id
        LEFT JOIN pra_ref_kegiatan rk ON rk.id = i.ref_kegiatan_id
        LEFT JOIN pra_ref_rekening rr ON rr.id = i.ref_rekening_id
        WHERE h.tahun_id = {$tid} {$whereStatus}
        ORDER BY i.bulan_target ASC, i.sumber_dana ASC, rk.kode ASC, rr.kode ASC, h.bidang ASC, i.id ASC
    ";

    $rows = [];
    if ($res = @$conn->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $bNum = (int)$row['bulan_target'];
            $row['bulan_nama'] = $bulanNames[$bNum] ?? ('Bulan ' . $bNum);
            $row['volume'] = (float)$row['volume'];
            $row['harga_satuan'] = (int)$row['harga_satuan'];
            $row['subtotal'] = (float)$row['subtotal'];
            $rows[] = $row;
        }
    }

    pra_json(true, 'OK', [
        'tahun'      => (int)$tahun['tahun'],
        'only_final' => $onlyFinal,
        'rows'       => $rows,
    ]);
}

// =========================================================================
// BOOTSTRAP DATA SPA
// =========================================================================
if ($action === 'bootstrap') {
    $tahun = pra_resolve_tahun($conn, $_GET['tahun_id'] ?? 0);
    $tid = (int)$tahun['id'];

    $tahunList = [];
    if ($r = @$conn->query("SELECT * FROM pra_tahun_anggaran ORDER BY tahun DESC")) {
        while ($w = $r->fetch_assoc()) $tahunList[] = $w;
    }

    $refKeg = [];
    if ($r = @$conn->query("SELECT * FROM pra_ref_kegiatan WHERE tahun_id = {$tid} ORDER BY kode ASC")) {
        while ($w = $r->fetch_assoc()) $refKeg[] = $w;
    }

    $refRek = [];
    if ($r = @$conn->query("SELECT * FROM pra_ref_rekening WHERE tahun_id = {$tid} ORDER BY kode ASC")) {
        while ($w = $r->fetch_assoc()) $refRek[] = $w;
    }

    $kamus = [];
    if ($r = @$conn->query("
        SELECT k.*, rk.kode AS keg_kode, rk.nama_kegiatan, rr.kode AS rek_kode, rr.nama_rekening, rr.jenis_belanja
        FROM pra_kamus_mapping k
        LEFT JOIN pra_ref_kegiatan rk ON rk.id = k.ref_kegiatan_id
        LEFT JOIN pra_ref_rekening rr ON rr.id = k.ref_rekening_id
        ORDER BY k.dipakai_count DESC, k.id DESC
    ")) {
        while ($w = $r->fetch_assoc()) $kamus[] = $w;
    }

    // Filter usulan: Operator & Approver melihat semua bidang; Tim Bidang melihat bidangnya sendiri
    $whereBidang = '';
    if (!$access['is_operator'] && !$access['is_approver']) {
        $escB = $conn->real_escape_string($access['default_bidang']);
        $whereBidang = " AND h.bidang = '{$escB}'";
    }

    $usulanList = [];
    if ($r = @$conn->query("
        SELECT h.*,
               (SELECT COUNT(*) FROM pra_usulan_item i WHERE i.header_id = h.id) AS jml_item,
               (SELECT COUNT(*) FROM pra_usulan_item i WHERE i.header_id = h.id AND i.status_mapping = 'terpetakan') AS jml_mapped,
               (SELECT COALESCE(SUM(i.volume * i.harga_satuan), 0) FROM pra_usulan_item i WHERE i.header_id = h.id) AS total_biaya
        FROM pra_usulan_header h
        WHERE h.tahun_id = {$tid} {$whereBidang}
        ORDER BY FIELD(h.status, 'perlu_revisi', 'menunggu_mapping', 'menunggu_persetujuan', 'siap_input_arkas', 'draft', 'ditunda'), h.id DESC
    ")) {
        while ($w = $r->fetch_assoc()) {
            $w['jml_item'] = (int)$w['jml_item'];
            $w['jml_mapped'] = (int)$w['jml_mapped'];
            $w['total_biaya'] = (float)$w['total_biaya'];
            $usulanList[] = $w;
        }
    }

    $isStaffArkas = ($access['is_operator'] || $access['is_approver']);

    // Untuk Tim Bidang: kembalikan ringkasan bidangnya sendiri saja tanpa data pagu sekolah / bidang lain
    if (!$isStaffArkas) {
        $bTotal = 0.0;
        $bRevisi = 0;
        $bSiap = 0;
        foreach ($usulanList as $uItem) {
            if ($uItem['status'] !== 'ditunda') $bTotal += (float)$uItem['total_biaya'];
            if ($uItem['status'] === 'perlu_revisi') $bRevisi++;
            if ($uItem['status'] === 'siap_input_arkas') $bSiap++;
        }
        pra_json(true, 'OK', [
            'access'         => $access,
            'tahun'          => ['id' => (int)$tahun['id'], 'tahun' => (int)$tahun['tahun'], 'status_aktif' => (int)$tahun['status_aktif']],
            'tahun_list'     => array_map(static function ($t) {
                return ['id' => (int)$t['id'], 'tahun' => (int)$t['tahun'], 'status_aktif' => (int)$t['status_aktif']];
            }, $tahunList),
            'usulan'         => $usulanList,
            'bidang_summary' => [
                'bidang'       => $access['default_bidang'],
                'jml_usulan'   => count($usulanList),
                'total_biaya'  => $bTotal,
                'perlu_revisi' => $bRevisi,
                'siap_arkas'   => $bSiap,
            ],
        ]);
    }

    // Ringkasan Pagu, per Bidang, per Sumber Dana, & Arus Kas per Bulan (khusus Operator / Approver)
    $perBidang = [];
    if ($r = @$conn->query("
        SELECT h.bidang, COUNT(DISTINCT h.id) AS jml_kegiatan,
               COALESCE(SUM(i.volume * i.harga_satuan), 0) AS total_usulan,
               COALESCE(SUM(CASE WHEN h.status = 'siap_input_arkas' THEN i.volume * i.harga_satuan ELSE 0 END), 0) AS total_final
        FROM pra_usulan_header h
        LEFT JOIN pra_usulan_item i ON i.header_id = h.id
        WHERE h.tahun_id = {$tid} AND h.status != 'ditunda'
        GROUP BY h.bidang
        ORDER BY total_usulan DESC
    ")) {
        while ($w = $r->fetch_assoc()) {
            $w['jml_kegiatan'] = (int)$w['jml_kegiatan'];
            $w['total_usulan'] = (float)$w['total_usulan'];
            $w['total_final'] = (float)$w['total_final'];
            $perBidang[] = $w;
        }
    }

    $perBulan = [];
    for ($b = 1; $b <= 12; $b++) {
        $perBulan[$b] = ['bulan' => $b, 'nama' => $bulanNames[$b], 'total' => 0.0, 'bosp' => 0.0, 'bopd' => 0.0, 'lainnya' => 0.0];
    }
    $totalSemua = 0.0;
    $totalBosp = 0.0;
    $totalBopd = 0.0;
    $totalLain = 0.0;
    $totalFinal = 0.0;

    if ($r = @$conn->query("
        SELECT i.bulan_target, i.sumber_dana, h.status,
               COALESCE(SUM(i.volume * i.harga_satuan), 0) AS sub
        FROM pra_usulan_item i
        INNER JOIN pra_usulan_header h ON h.id = i.header_id
        WHERE h.tahun_id = {$tid} AND h.status != 'ditunda'
        GROUP BY i.bulan_target, i.sumber_dana, h.status
    ")) {
        while ($w = $r->fetch_assoc()) {
            $b = max(1, min(12, (int)$w['bulan_target']));
            $sub = (float)$w['sub'];
            $sd = strtolower((string)$w['sumber_dana']);
            $perBulan[$b]['total'] += $sub;
            $totalSemua += $sub;
            if ($w['status'] === 'siap_input_arkas') $totalFinal += $sub;
            if (strpos($sd, 'bosp') !== false) {
                $perBulan[$b]['bosp'] += $sub;
                $totalBosp += $sub;
            } elseif (strpos($sd, 'bopd') !== false) {
                $perBulan[$b]['bopd'] += $sub;
                $totalBopd += $sub;
            } else {
                $perBulan[$b]['lainnya'] += $sub;
                $totalLain += $sub;
            }
        }
    }

    $paguBosp = (float)($tahun['pagu_bosp_reguler'] ?? 0);
    $paguBopd = (float)($tahun['pagu_bopd'] ?? 0);
    $paguLain = (float)($tahun['pagu_lainnya'] ?? 0);
    $paguTotal = $paguBosp + $paguBopd + $paguLain;

    pra_json(true, 'OK', [
        'access'     => $access,
        'tahun'      => $tahun,
        'tahun_list' => $tahunList,
        'ref_kegiatan' => $refKeg,
        'ref_rekening' => $refRek,
        'kamus'      => $kamus,
        'usulan'     => $usulanList,
        'summary'    => [
            'pagu_total'   => $paguTotal,
            'pagu_bosp'    => $paguBosp,
            'pagu_bopd'    => $paguBopd,
            'pagu_lainnya' => $paguLain,
            'total_usulan' => $totalSemua,
            'total_final'  => $totalFinal,
            'total_bosp'   => $totalBosp,
            'total_bopd'   => $totalBopd,
            'total_lain'   => $totalLain,
            'sisa_pagu'    => $paguTotal - $totalSemua,
            'over_bosp'    => ($paguBosp > 0 && $totalBosp > $paguBosp),
            'over_bopd'    => ($paguBopd > 0 && $totalBopd > $paguBopd),
            'per_bidang'   => $perBidang,
            'per_bulan'    => array_values($perBulan),
        ],
    ]);
}

// =========================================================================
// DETAIL USULAN + SMART MAPPING SUGGESTIONS (UNTUK SPLIT-VIEW OPERATOR)
// =========================================================================
if ($action === 'get_usulan_detail') {
    $hid = (int)($_GET['id'] ?? 0);
    if ($hid <= 0) pra_json(false, 'ID usulan tidak valid.');

    $header = null;
    if ($st = $conn->prepare("SELECT * FROM pra_usulan_header WHERE id = ? LIMIT 1")) {
        $st->bind_param('i', $hid);
        if ($st->execute()) $header = $st->get_result()->fetch_assoc();
        $st->close();
    }
    if (!$header) pra_json(false, 'Usulan tidak ditemukan.');

    // Muat kamus untuk Smart Mapping
    $kamusAll = [];
    if ($rk = @$conn->query("
        SELECT k.*, g.kode AS keg_kode, g.nama_kegiatan, r.kode AS rek_kode, r.nama_rekening, r.jenis_belanja
        FROM pra_kamus_mapping k
        LEFT JOIN pra_ref_kegiatan g ON g.id = k.ref_kegiatan_id
        LEFT JOIN pra_ref_rekening r ON r.id = k.ref_rekening_id
        ORDER BY k.dipakai_count DESC
    ")) {
        while ($w = $rk->fetch_assoc()) $kamusAll[] = $w;
    }

    $items = [];
    if ($stI = $conn->prepare("
        SELECT i.*, g.kode AS keg_kode, g.nama_kegiatan, r.kode AS rek_kode, r.nama_rekening, r.jenis_belanja
        FROM pra_usulan_item i
        LEFT JOIN pra_ref_kegiatan g ON g.id = i.ref_kegiatan_id
        LEFT JOIN pra_ref_rekening r ON r.id = i.ref_rekening_id
        WHERE i.header_id = ?
        ORDER BY i.id ASC
    ")) {
        $stI->bind_param('i', $hid);
        if ($stI->execute()) {
            $resI = $stI->get_result();
            while ($it = $resI->fetch_assoc()) {
                // Smart Mapping: cari kemiripan kata kunci dari kamus internal
                $haystack = strtolower(trim($it['nama_item'] . ' ' . ($it['spesifikasi'] ?? '') . ' ' . ($header['judul_kegiatan'] ?? '')));
                $tokens = array_filter(preg_split('/[^a-z0-9]+/i', $haystack), static function ($t) { return strlen($t) >= 3; });
                $suggestions = [];
                foreach ($kamusAll as $km) {
                    $kwTokens = array_filter(preg_split('/[^a-z0-9]+/i', strtolower((string)$km['kata_kunci'])), static function ($t) { return strlen($t) >= 3; });
                    $hits = count(array_intersect($tokens, $kwTokens));
                    if ($hits > 0) {
                        $km['match_score'] = $hits;
                        $suggestions[] = $km;
                    }
                }
                usort($suggestions, static function ($a, $b) { return $b['match_score'] <=> $a['match_score']; });
                $it['suggestions'] = array_slice($suggestions, 0, 3);
                $items[] = $it;
            }
        }
        $stI->close();
    }

    pra_json(true, 'OK', ['header' => $header, 'items' => $items]);
}

// =========================================================================
// SIMPAN USULAN BIDANG (KARTU RENCANA + RINCIAN ITEM)
// =========================================================================
if ($action === 'save_usulan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) $payload = $_POST;

    $id       = (int)($payload['id'] ?? 0);
    $tahunId  = (int)($payload['tahun_id'] ?? 0);
    $bidang   = trim((string)($payload['bidang'] ?? $access['default_bidang']));
    $judul    = trim((string)($payload['judul_kegiatan'] ?? ''));
    $pbd      = trim((string)($payload['akar_masalah_pbd'] ?? ''));
    $jenisKeb = trim((string)($payload['jenis_kebutuhan'] ?? 'Habis Pakai/ATK'));
    $statusIn = trim((string)($payload['status'] ?? 'menunggu_mapping'));
    $items    = isset($payload['items']) && is_array($payload['items']) ? $payload['items'] : [];

    if (!$access['is_operator'] && !$access['is_approver']) {
        $bidang = $access['default_bidang'];
    }
    if (!in_array($statusIn, ['draft', 'menunggu_mapping'], true)) $statusIn = 'menunggu_mapping';
    if ($tahunId <= 0) {
        $tRow = pra_resolve_tahun($conn, 0);
        $tahunId = (int)$tRow['id'];
    }
    if ($judul === '' || empty($items)) {
        pra_json(false, 'Judul kegiatan dan minimal 1 rincian item wajib diisi.');
    }

    // Kumpulkan target bulan unik dari items
    $bulanSet = [];
    foreach ($items as $it) {
        $b = max(1, min(12, (int)($it['bulan_target'] ?? 1)));
        $bulanSet[$b] = $bulanNames[$b];
    }
    ksort($bulanSet);
    $targetBulanStr = implode(', ', array_values($bulanSet));

    $conn->begin_transaction();
    try {
        if ($id > 0) {
            $stU = $conn->prepare("UPDATE pra_usulan_header SET bidang=?, judul_kegiatan=?, akar_masalah_pbd=?, jenis_kebutuhan=?, target_bulan=?, status=? WHERE id=?");
            $stU->bind_param('ssssssi', $bidang, $judul, $pbd, $jenisKeb, $targetBulanStr, $statusIn, $id);
            $stU->execute();
            $stU->close();
            @$conn->query("DELETE FROM pra_usulan_item WHERE header_id = {$id}");
            $headerId = $id;
        } else {
            $createdBy = $access['nama_user'];
            $stI = $conn->prepare("INSERT INTO pra_usulan_header (tahun_id, bidang, judul_kegiatan, akar_masalah_pbd, jenis_kebutuhan, target_bulan, status, created_by) VALUES (?,?,?,?,?,?,?,?)");
            $stI->bind_param('isssssss', $tahunId, $bidang, $judul, $pbd, $jenisKeb, $targetBulanStr, $statusIn, $createdBy);
            $stI->execute();
            $headerId = (int)$conn->insert_id;
            $stI->close();
        }

        $stIt = $conn->prepare("INSERT INTO pra_usulan_item (header_id, nama_item, spesifikasi, volume, satuan, harga_satuan, bulan_target, sumber_dana, status_mapping) VALUES (?,?,?,?,?,?,?,?,'belum')");
        foreach ($items as $it) {
            $nm = trim((string)($it['nama_item'] ?? ''));
            if ($nm === '') continue;
            $sp = trim((string)($it['spesifikasi'] ?? ''));
            $vl = max(0.01, (float)($it['volume'] ?? 1));
            $st = trim((string)($it['satuan'] ?? 'Unit'));
            $hg = max(0, (int)preg_replace('/[^0-9]/', '', (string)($it['harga_satuan'] ?? '0')));
            $bl = max(1, min(12, (int)($it['bulan_target'] ?? 1)));
            $sd = trim((string)($it['sumber_dana'] ?? 'BOSP Reguler'));
            $stIt->bind_param('issdsiis', $headerId, $nm, $sp, $vl, $st, $hg, $bl, $sd);
            $stIt->execute();
        }
        $stIt->close();

        $conn->commit();
        pra_json(true, 'Kartu Rencana Usulan berhasil disimpan.', ['header_id' => $headerId]);
    } catch (Exception $e) {
        $conn->rollback();
        pra_json(false, 'Gagal menyimpan usulan: ' . $e->getMessage());
    }
}

if ($action === 'delete_usulan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        @$conn->query("DELETE FROM pra_usulan_item WHERE header_id = {$id}");
        @$conn->query("DELETE FROM pra_usulan_header WHERE id = {$id}");
    }
    pra_json(true, 'Usulan kegiatan berhasil dihapus.');
}

// =========================================================================
// MEJA KERJA OPERATOR: MAPPING ITEM, SPLIT ITEM, & STATUS / APPROVAL
// =========================================================================
if ($action === 'save_item_mapping' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$access['is_operator']) pra_json(false, 'Hanya Operator ARKAS / Admin yang dapat melakukan mapping.');
    $itemId = (int)($_POST['item_id'] ?? 0);
    $kegId  = (int)($_POST['ref_kegiatan_id'] ?? 0);
    $rekId  = (int)($_POST['ref_rekening_id'] ?? 0);
    $sd     = trim((string)($_POST['sumber_dana'] ?? 'BOSP Reguler'));
    $bln    = max(1, min(12, (int)($_POST['bulan_target'] ?? 1)));
    $vol    = max(0.01, (float)($_POST['volume'] ?? 1));
    $harga  = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['harga_satuan'] ?? '0')));
    $cat    = trim((string)($_POST['catatan_item'] ?? ''));
    $saveKm = !empty($_POST['simpan_kamus']);
    $kwKm   = trim((string)($_POST['kata_kunci_kamus'] ?? ''));

    if ($itemId <= 0 || $kegId <= 0 || $rekId <= 0) {
        pra_json(false, 'Pilih Kode Kegiatan dan Kode Rekening terlebih dahulu.');
    }

    $st = $conn->prepare("UPDATE pra_usulan_item SET ref_kegiatan_id=?, ref_rekening_id=?, sumber_dana=?, bulan_target=?, volume=?, harga_satuan=?, status_mapping='terpetakan', catatan_item=? WHERE id=?");
    $st->bind_param('iisidisi', $kegId, $rekId, $sd, $bln, $vol, $harga, $cat, $itemId);
    $st->execute();
    $st->close();

    if ($saveKm && $kwKm !== '') {
        $stKm = $conn->prepare("INSERT INTO pra_kamus_mapping (kata_kunci, ref_kegiatan_id, ref_rekening_id, sumber_dana, catatan_aturan) VALUES (?,?,?,?,?)");
        if ($stKm) {
            $stKm->bind_param('siiss', $kwKm, $kegId, $rekId, $sd, $cat);
            $stKm->execute();
            $stKm->close();
        }
    }

    pra_json(true, 'Mapping mata anggaran item berhasil disimpan' . ($saveKm ? ' & ditambahkan ke Kamus.' : '.'));
}

if ($action === 'split_item' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$access['is_operator']) pra_json(false, 'Hanya Operator ARKAS yang dapat memecah item.');
    $itemId = (int)($_POST['item_id'] ?? 0);
    $nama2  = trim((string)($_POST['nama_item_baru'] ?? ''));
    $vol2   = max(0.01, (float)($_POST['volume_baru'] ?? 1));
    $sat2   = trim((string)($_POST['satuan_baru'] ?? 'Paket'));
    $hrg2   = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['harga_baru'] ?? '0')));
    $hrg1   = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['harga_asal_baru'] ?? '0')));

    if ($itemId <= 0 || $nama2 === '') pra_json(false, 'Nama pecahan item baru wajib diisi.');

    $orig = null;
    if ($r = @$conn->query("SELECT * FROM pra_usulan_item WHERE id = {$itemId} LIMIT 1")) {
        $orig = $r->fetch_assoc();
    }
    if (!$orig) pra_json(false, 'Item asal tidak ditemukan.');

    // Update harga item asal bila disesuaikan
    if ($hrg1 > 0) {
        $stU = $conn->prepare("UPDATE pra_usulan_item SET harga_satuan = ? WHERE id = ?");
        $stU->bind_param('ii', $hrg1, $itemId);
        $stU->execute();
        $stU->close();
    }

    // Insert pecahan item kedua di header yang sama
    $stI = $conn->prepare("INSERT INTO pra_usulan_item (header_id, nama_item, spesifikasi, volume, satuan, harga_satuan, bulan_target, sumber_dana, status_mapping) VALUES (?, ?, 'Pecahan item oleh Operator', ?, ?, ?, ?, ?, 'belum')");
    $hid = (int)$orig['header_id'];
    $bln = (int)$orig['bulan_target'];
    $sd  = (string)$orig['sumber_dana'];
    $stI->bind_param('isdsiis', $hid, $nama2, $vol2, $sat2, $hrg2, $bln, $sd);
    $stI->execute();
    $stI->close();

    pra_json(true, 'Item berhasil dipecah menjadi 2 baris mata anggaran.');
}

if ($action === 'set_status_usulan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $hid = (int)($_POST['id'] ?? 0);
    $stVal = trim((string)($_POST['status'] ?? ''));
    $cat = trim((string)($_POST['catatan'] ?? ''));

    $validSt = ['menunggu_mapping', 'perlu_revisi', 'menunggu_persetujuan', 'siap_input_arkas', 'ditunda'];
    if ($hid <= 0 || !in_array($stVal, $validSt, true)) pra_json(false, 'Status tidak valid.');

    if ($stVal === 'siap_input_arkas' && !$access['is_approver'] && !$access['is_operator']) {
        pra_json(false, 'Anda tidak memiliki hak untuk mengunci/menyetujui usulan.');
    }
    if ($stVal === 'perlu_revisi' || $stVal === 'menunggu_persetujuan') {
        $st = $conn->prepare("UPDATE pra_usulan_header SET status = ?, catatan_operator = ? WHERE id = ?");
        $st->bind_param('ssi', $stVal, $cat, $hid);
    } else {
        $st = $conn->prepare("UPDATE pra_usulan_header SET status = ?, catatan_approver = ? WHERE id = ?");
        $st->bind_param('ssi', $stVal, $cat, $hid);
    }
    $st->execute();
    $st->close();
    pra_json(true, 'Status usulan berhasil diubah menjadi ' . str_replace('_', ' ', $stVal) . '.');
}

// =========================================================================
// MASTER DATA & IMPOR CSV (TAHUN, REF KEGIATAN, REF REKENING, KAMUS)
// =========================================================================
if ($action === 'save_tahun' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($access['can_set_pagu'])) pra_json(false, 'Setting pagu anggaran hanya diizinkan untuk Admin, Operator ARKAS, atau Bendahara.');
    $thn  = (int)($_POST['tahun'] ?? date('Y'));
    $bosp = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['pagu_bosp_reguler'] ?? '0')));
    $bopd = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['pagu_bopd'] ?? '0')));
    $lain = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['pagu_lainnya'] ?? '0')));
    $aktif = !empty($_POST['status_aktif']) ? 1 : 0;

    if ($aktif === 1) @$conn->query("UPDATE pra_tahun_anggaran SET status_aktif = 0");
    $st = $conn->prepare("
        INSERT INTO pra_tahun_anggaran (tahun, pagu_bosp_reguler, pagu_bopd, pagu_lainnya, status_aktif)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            pagu_bosp_reguler = VALUES(pagu_bosp_reguler),
            pagu_bopd = VALUES(pagu_bopd),
            pagu_lainnya = VALUES(pagu_lainnya),
            status_aktif = VALUES(status_aktif)
    ");
    $st->bind_param('iiiii', $thn, $bosp, $bopd, $lain, $aktif);
    $st->execute();
    $st->close();
    pra_json(true, 'Tahun anggaran & pagu ' . $thn . ' berhasil disimpan.');
}

if ($action === 'save_ref_kegiatan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($access['can_set_pagu'])) pra_json(false, 'Khusus Admin, Operator ARKAS, atau Bendahara.');
    $id   = (int)($_POST['id'] ?? 0);
    $tid  = (int)($_POST['tahun_id'] ?? 0);
    $sd   = trim((string)($_POST['sumber_dana'] ?? 'BOSP Reguler'));
    $kode = trim((string)($_POST['kode'] ?? ''));
    $nama = trim((string)($_POST['nama_kegiatan'] ?? ''));
    $kat  = trim((string)($_POST['kategori'] ?? ''));
    if ($tid <= 0 || $kode === '' || $nama === '') pra_json(false, 'Kode dan Nama Kegiatan wajib diisi.');
    if ($id > 0) {
        $st = $conn->prepare("UPDATE pra_ref_kegiatan SET sumber_dana=?, kode=?, nama_kegiatan=?, kategori=? WHERE id=?");
        $st->bind_param('ssssi', $sd, $kode, $nama, $kat, $id);
        $st->execute();
        $st->close();
        pra_json(true, 'Referensi kode kegiatan berhasil diperbarui.');
    }
    $st = $conn->prepare("INSERT INTO pra_ref_kegiatan (tahun_id, sumber_dana, kode, nama_kegiatan, kategori) VALUES (?,?,?,?,?)");
    $st->bind_param('issss', $tid, $sd, $kode, $nama, $kat);
    $st->execute();
    $st->close();
    pra_json(true, 'Referensi kode kegiatan ditambahkan.');
}

if ($action === 'save_ref_rekening' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($access['can_set_pagu'])) pra_json(false, 'Khusus Admin, Operator ARKAS, atau Bendahara.');
    $id   = (int)($_POST['id'] ?? 0);
    $tid  = (int)($_POST['tahun_id'] ?? 0);
    $sd   = trim((string)($_POST['sumber_dana'] ?? 'BOSP Reguler'));
    $kode = trim((string)($_POST['kode'] ?? ''));
    $nama = trim((string)($_POST['nama_rekening'] ?? ''));
    $jns  = ($_POST['jenis_belanja'] ?? '') === 'MODAL' ? 'MODAL' : 'BARANG_JASA';
    if ($tid <= 0 || $kode === '' || $nama === '') pra_json(false, 'Kode dan Nama Rekening wajib diisi.');
    if ($id > 0) {
        $st = $conn->prepare("UPDATE pra_ref_rekening SET sumber_dana=?, kode=?, nama_rekening=?, jenis_belanja=? WHERE id=?");
        $st->bind_param('ssssi', $sd, $kode, $nama, $jns, $id);
        $st->execute();
        $st->close();
        pra_json(true, 'Referensi kode rekening berhasil diperbarui.');
    }
    $st = $conn->prepare("INSERT INTO pra_ref_rekening (tahun_id, sumber_dana, kode, nama_rekening, jenis_belanja) VALUES (?,?,?,?,?)");
    $st->bind_param('issss', $tid, $sd, $kode, $nama, $jns);
    $st->execute();
    $st->close();
    pra_json(true, 'Referensi kode rekening ditambahkan.');
}

if ($action === 'import_ref_excel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($access['can_set_pagu'])) pra_json(false, 'Khusus Admin, Operator ARKAS, atau Bendahara.');
    $payload = json_decode(file_get_contents('php://input'), true);
    if (!is_array($payload)) pra_json(false, 'Payload data Excel tidak valid.');
    $target = trim((string)($payload['target'] ?? 'kegiatan'));
    $tid    = (int)($payload['tahun_id'] ?? 0);
    $rows   = isset($payload['rows']) && is_array($payload['rows']) ? $payload['rows'] : [];
    if ($tid <= 0 || empty($rows)) pra_json(false, 'Tidak ada baris data yang terbaca dari file Excel.');

    $imported = 0;
    foreach ($rows as $r) {
        $c0 = trim((string)($r['kode'] ?? ''));
        $c1 = trim((string)($r['nama'] ?? ''));
        $c2 = trim((string)($r['extra'] ?? ''));
        $c3 = trim((string)($r['sumber_dana'] ?? 'BOSP Reguler'));
        if ($c0 === '' || $c1 === '') continue;
        $sd = $c3 !== '' ? $c3 : 'BOSP Reguler';

        if ($target === 'rekening') {
            $jns = (stripos($c2, 'modal') !== false) ? 'MODAL' : 'BARANG_JASA';
            $st = $conn->prepare("INSERT INTO pra_ref_rekening (tahun_id, sumber_dana, kode, nama_rekening, jenis_belanja) VALUES (?,?,?,?,?)");
            $st->bind_param('issss', $tid, $sd, $c0, $c1, $jns);
            $st->execute();
            $st->close();
            $imported++;
        } else {
            $st = $conn->prepare("INSERT INTO pra_ref_kegiatan (tahun_id, sumber_dana, kode, nama_kegiatan, kategori) VALUES (?,?,?,?,?)");
            $st->bind_param('issss', $tid, $sd, $c0, $c1, $c2);
            $st->execute();
            $st->close();
            $imported++;
        }
    }
    pra_json(true, "Berhasil mengimpor {$imported} baris referensi " . ($target === 'rekening' ? 'kode rekening dari Excel.' : 'kode kegiatan dari Excel.'));
}

if ($action === 'import_ref_csv' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($access['can_set_pagu'])) pra_json(false, 'Khusus Admin, Operator ARKAS, atau Bendahara.');
    $target = trim((string)($_POST['target'] ?? 'kegiatan'));
    $tid    = (int)($_POST['tahun_id'] ?? 0);
    if ($tid <= 0 || empty($_FILES['csv_file']['tmp_name'])) pra_json(false, 'Pilih file CSV terlebih dahulu.');

    $fh = @fopen($_FILES['csv_file']['tmp_name'], 'r');
    if (!$fh) pra_json(false, 'Gagal membaca file CSV.');

    $imported = 0;
    $rowIdx = 0;
    while (($cols = fgetcsv($fh, 2000, ',')) !== false) {
        $rowIdx++;
        if (count($cols) === 1 && strpos($cols[0], ';') !== false) {
            $cols = str_getcsv($cols[0], ';');
        }
        if ($rowIdx === 1 && stripos((string)($cols[0] ?? ''), 'kode') !== false) continue; // skip header
        $c0 = trim((string)($cols[0] ?? ''));
        $c1 = trim((string)($cols[1] ?? ''));
        $c2 = trim((string)($cols[2] ?? ''));
        $c3 = trim((string)($cols[3] ?? 'BOSP Reguler'));
        if ($c0 === '' || $c1 === '') continue;

        if ($target === 'rekening') {
            $jns = (stripos($c2, 'modal') !== false) ? 'MODAL' : 'BARANG_JASA';
            $sd = $c3 !== '' ? $c3 : 'BOSP Reguler';
            $st = $conn->prepare("INSERT INTO pra_ref_rekening (tahun_id, sumber_dana, kode, nama_rekening, jenis_belanja) VALUES (?,?,?,?,?)");
            $st->bind_param('issss', $tid, $sd, $c0, $c1, $jns);
            $st->execute();
            $st->close();
            $imported++;
        } else {
            $sd = $c3 !== '' ? $c3 : 'BOSP Reguler';
            $st = $conn->prepare("INSERT INTO pra_ref_kegiatan (tahun_id, sumber_dana, kode, nama_kegiatan, kategori) VALUES (?,?,?,?,?)");
            $st->bind_param('issss', $tid, $sd, $c0, $c1, $c2);
            $st->execute();
            $st->close();
            $imported++;
        }
    }
    fclose($fh);
    pra_json(true, "Berhasil mengimpor {$imported} baris referensi " . ($target === 'rekening' ? 'kode rekening.' : 'kode kegiatan.'));
}

if ($action === 'delete_master' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($access['can_set_pagu'])) pra_json(false, 'Khusus Admin, Operator ARKAS, atau Bendahara.');
    $tblMap = [
        'kegiatan' => 'pra_ref_kegiatan',
        'rekening' => 'pra_ref_rekening',
        'kamus'    => 'pra_kamus_mapping',
    ];
    $tKey = trim((string)($_POST['table'] ?? ''));
    $id   = (int)($_POST['id'] ?? 0);
    if (isset($tblMap[$tKey]) && $id > 0) {
        @$conn->query("DELETE FROM {$tblMap[$tKey]} WHERE id = {$id}");
    }
    pra_json(true, 'Data referensi berhasil dihapus.');
}

pra_json(false, 'Aksi tidak dikenali.');
