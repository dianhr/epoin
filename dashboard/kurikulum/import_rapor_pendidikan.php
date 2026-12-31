<?php
session_start();
include '../../config/koneksi.php';
include __DIR__ . '/_init.php';

header('Content-Type: application/json; charset=utf-8');

if (!kurikulum_is_authorized()) {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Khusus Wakasek Kurikulum atau Admin.']);
    exit;
}

kurikulum_ensure_tables($conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Metode permintaan tidak valid.']);
    exit;
}

$action = $_POST['action'] ?? 'import';
$tahun_aktif = kurikulum_get_tahun_aktif($conn);

// =================================================================
// HELPER PARSING NILAI RAPOR PENDIDIKAN
// =================================================================
function rp_detect_kategori($capaian)
{
    $c = strtolower(trim((string)$capaian));
    if (strpos($c, 'baik') === 0 || strpos($c, 'di atas') !== false) return 'Baik';
    if (strpos($c, 'sedang') === 0 || strpos($c, 'mencapai') !== false) return 'Sedang';
    if (strpos($c, 'kurang') === 0 || strpos($c, 'di bawah') !== false) return 'Kurang';
    return 'Lainnya';
}

function rp_detect_arah($perubahan)
{
    $p = strtolower(trim((string)$perubahan));
    if (strpos($p, 'naik') !== false) return 'Naik';
    if (strpos($p, 'turun') !== false) return 'Turun';
    if (strpos($p, 'tidak berubah') !== false) return 'Tetap';
    return 'Tidak Tersedia';
}

function rp_parse_skor_num($skor)
{
    $s = trim((string)$skor);
    if ($s === '' || stripos($s, 'tidak tersedia') !== false) return null;
    $s = str_replace(['%', ' '], '', $s);
    $s = str_replace(',', '.', $s);
    if (is_numeric($s)) {
        return round((float)$s, 2);
    }
    return null;
}

function rp_split_indikator($raw)
{
    $text = trim(str_replace(["\r\n", "\r"], "\n", (string)$raw));
    if ($text === '') return ['', ''];
    $lines = explode("\n", $text, 2);
    $nama = trim($lines[0]);
    $desk = isset($lines[1]) ? trim($lines[1]) : '';
    return [$nama, $desk];
}

function rp_extract_rows_from_grid($rows, &$tahun_detected, &$laporan_items, &$rekomendasi_items, $prefer_prioritas = false, &$fallback_keseluruhan = [])
{
    $mode = ''; // 'laporan' | 'rekomendasi'
    $is_prioritas_section = $prefer_prioritas;
    $temp_rek = [];
    $temp_keseluruhan = [];
    $rek_cols = ['no' => 0, 'id' => 1, 'cap' => 2, 'skor' => 3, 'l1' => 4, 'l2' => 5, 'benahi' => 6, 'insp' => 7, 'link' => 8, 'arkas' => 9];

    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $c0 = trim((string)($row[0] ?? ''));
        $c1 = trim((string)($row[1] ?? ''));
        $c2 = trim((string)($row[2] ?? ''));
        $c3 = trim((string)($row[3] ?? ''));
        $c4 = trim((string)($row[4] ?? ''));
        $c5 = trim((string)($row[5] ?? ''));
        $c6 = trim((string)($row[6] ?? ''));
        $c7 = trim((string)($row[7] ?? ''));
        $c8 = trim((string)($row[8] ?? ''));
        $c9 = trim((string)($row[9] ?? ''));

        $row_upper = strtoupper($c0 . ' ' . $c1 . ' ' . $c2 . ' ' . $c3);

        // Deteksi tahun otomatis KHUSUS dari judul Laporan/Rekomendasi Rapor Pendidikan atau header kolom Skor Rapor
        if (preg_match('/(?:LAPORAN\s+RAPOR\s+PENDIDIKAN|REKOMENDASI\s+(?:PRIORITAS|KESELURUHAN))[^\n]*?TAHUN\s+(20\d{2})/i', $row_upper, $mt)) {
            $tahun_detected = $mt[1];
        } elseif (preg_match('/SKOR\s+RAPOR\s+(20\d{2})/i', $c3, $mt2)) {
            $tahun_detected = $mt2[1];
        }

        // Deteksi perpindahan seksi pada CSV gabungan atau sheet
        if (strpos($row_upper, 'LAPORAN RAPOR PENDIDIKAN') !== false) {
            $mode = 'laporan_wait';
            continue;
        }
        if (strpos($row_upper, 'REKOMENDASI PRIORITAS') !== false) {
            $mode = 'rekomendasi_wait';
            $is_prioritas_section = true;
            continue;
        }
        if (strpos($row_upper, 'REKOMENDASI KESELURUHAN') !== false) {
            $mode = 'rekomendasi_wait';
            $is_prioritas_section = false;
            continue;
        }
        if (strpos($row_upper, 'LEMBAR RENCANA KERJA TAHUNAN') !== false || strpos($row_upper, 'LEMBAR KERJA RANCANGAN ARKAS') !== false) {
            $mode = '';
            continue;
        }

        // Deteksi header tabel Laporan Rapor Pendidikan
        if (strtolower($c0) === 'no' && stripos($c1, 'indikator') !== false && stripos($c2, 'capaian') !== false) {
            $mode = 'laporan';
            if ($tahun_detected === '' && preg_match('/(20\d{2})/', $c3, $mt3)) {
                $tahun_detected = $mt3[1];
            }
            continue;
        }

        // Deteksi header tabel Rekomendasi PBD (dinamis mengikuti posisi kolom)
        $has_id_hdr = false;
        $has_akar_hdr = false;
        foreach ($row as $col_idx => $cell_val) {
            $cv = strtolower(trim((string)$cell_val));
            if ($cv === 'no') $rek_cols['no'] = (int)$col_idx;
            if (strpos($cv, 'identifikasi') !== false) { $rek_cols['id'] = (int)$col_idx; $has_id_hdr = true; }
            if (strpos($cv, 'capaian') !== false) $rek_cols['cap'] = (int)$col_idx;
            if (strpos($cv, 'skor') !== false) $rek_cols['skor'] = (int)$col_idx;
            if (strpos($cv, 'akar masalah') !== false) { $rek_cols['l1'] = (int)$col_idx; $rek_cols['l2'] = (int)$col_idx + 1; $has_akar_hdr = true; }
            if (strpos($cv, 'kegiatan benahi') !== false && strpos($cv, 'inspirasi') === false) $rek_cols['benahi'] = (int)$col_idx;
            if (strpos($cv, 'inspirasi kegiatan benahi') !== false) $rek_cols['insp'] = (int)$col_idx;
            if (strpos($cv, 'tautan') !== false || strpos($cv, 'referensi') !== false) $rek_cols['link'] = (int)$col_idx;
            if (strpos($cv, 'arkas') !== false) $rek_cols['arkas'] = (int)$col_idx;
        }
        if ($has_id_hdr && $has_akar_hdr) {
            $mode = 'rekomendasi';
            continue;
        }

        // Parse baris Laporan Rapor Pendidikan
        if ($mode === 'laporan') {
            if ($c0 !== '' && preg_match('/^[A-Z]\.\d+(?:\.[0-9a-zA-Z]+)*$/', $c0) && $c1 !== '') {
                list($nama_ind, $desk_ind) = rp_split_indikator($c1);
                $laporan_items[$c0] = [
                    'kode_indikator' => $c0,
                    'nama_indikator' => mb_substr($nama_ind, 0, 250),
                    'deskripsi_indikator' => $desk_ind,
                    'capaian' => mb_substr($c2, 0, 175),
                    'kategori_capaian' => rp_detect_kategori($c2),
                    'skor_sekarang' => mb_substr($c3, 0, 48),
                    'skor_numerik' => rp_parse_skor_num($c3),
                    'definisi_capaian' => $c4,
                    'perubahan_skor' => mb_substr($c5, 0, 145),
                    'arah_perubahan' => rp_detect_arah($c5),
                    'skor_lalu' => mb_substr($c6, 0, 48),
                    'peringkat_provinsi' => mb_substr($c7, 0, 115),
                    'peringkat_nasional' => mb_substr($c8, 0, 115),
                    'sumber_data' => mb_substr($c9, 0, 145),
                ];
            }
        }

        // Parse baris Rekomendasi PBD (Prioritas & Keseluruhan)
        if ($mode === 'rekomendasi') {
            $v_no = trim((string)($row[$rek_cols['no']] ?? ''));
            $v_id = trim((string)($row[$rek_cols['id']] ?? ''));
            if ($v_no !== '' && is_numeric($v_no) && (int)$v_no > 0 && $v_id !== '') {
                $item_rek = [
                    'no_urut' => (int)$v_no,
                    'identifikasi' => mb_substr($v_id, 0, 250),
                    'capaian' => mb_substr(trim((string)($row[$rek_cols['cap']] ?? '')), 0, 115),
                    'skor' => mb_substr(trim((string)($row[$rek_cols['skor']] ?? '')), 0, 48),
                    'akar_level1' => mb_substr(trim((string)($row[$rek_cols['l1']] ?? '')), 0, 250),
                    'akar_level2' => mb_substr(trim((string)($row[$rek_cols['l2']] ?? '')), 0, 250),
                    'kegiatan_benahi' => trim((string)($row[$rek_cols['benahi']] ?? '')),
                    'inspirasi_benahi' => trim((string)($row[$rek_cols['insp']] ?? '')),
                    'tautan_referensi' => mb_substr(trim((string)($row[$rek_cols['link']] ?? '')), 0, 250),
                    'kegiatan_arkas' => trim((string)($row[$rek_cols['arkas']] ?? '')),
                ];
                if ($is_prioritas_section) {
                    $temp_rek[] = $item_rek;
                } else {
                    $temp_keseluruhan[] = $item_rek;
                }
            }
        }
    }

    if (!empty($temp_rek)) {
        $rekomendasi_items = $temp_rek;
    }
    if (!empty($temp_keseluruhan) && empty($fallback_keseluruhan)) {
        $fallback_keseluruhan = $temp_keseluruhan;
    }
}

function rp_build_rekomendasi_dari_laporan($laporan_rows)
{
    if (empty($laporan_rows)) return [];
    // Kelompokkan indikator utama (mis. A.1, D.1, D.17) dan sub-indikatornya
    $main_map = [];
    foreach ($laporan_rows as $r) {
        $kode = $r['kode_indikator'];
        if (preg_match('/^[A-Z]\.\d+$/', $kode)) {
            $main_map[$kode] = $r;
        }
    }

    // Pilih indikator prioritas: Kurang, Sedang, atau yang skornya Turun (urut dari yang paling perlu dibenahi)
    $candidates = [];
    foreach ($laporan_rows as $r) {
        if ($r['kategori_capaian'] === 'Kurang' || $r['kategori_capaian'] === 'Sedang' || $r['arah_perubahan'] === 'Turun') {
            $prio = $r['kategori_capaian'] === 'Kurang' ? 1 : ($r['kategori_capaian'] === 'Sedang' ? 2 : 3);
            $r['_prio'] = $prio;
            $r['_num'] = $r['skor_numerik'] !== null ? (float)$r['skor_numerik'] : 999;
            $candidates[] = $r;
        }
    }
    usort($candidates, function ($a, $b) {
        if ($a['_prio'] !== $b['_prio']) return $a['_prio'] <=> $b['_prio'];
        return $a['_num'] <=> $b['_num'];
    });
    $candidates = array_slice($candidates, 0, 16);

    $generated = [];
    $no = 1;
    foreach ($candidates as $c) {
        $kode = $c['kode_indikator'];
        $parent_kode = preg_replace('/^([A-Z]\.\d+).*$/', '$1', $kode);
        $parent = $main_map[$parent_kode] ?? $c;
        $snp = kurikulum_map_kode_ke_snp($kode);

        $benahi = 'Satuan pendidikan menyusun program perbaikan pada indikator ' . $kode . ' (' . $c['nama_indikator'] . ') melalui penguatan ' . $snp . ', refleksi komunitas belajar guru, dan monitoring berkala.';
        $arkas = "Kegiatan BOS Reguler\n- Peningkatan kompetensi GTK terkait " . $c['nama_indikator'] . "\n- Pelaksanaan komunitas belajar & supervisi pembelajaran\n- Pengembangan program peningkatan mutu " . $snp;

        $generated[] = [
            'no_urut' => $no++,
            'identifikasi' => mb_substr($parent['kode_indikator'] . ' ' . $parent['nama_indikator'], 0, 250),
            'capaian' => mb_substr($parent['kategori_capaian'] ?: $c['kategori_capaian'], 0, 115),
            'skor' => mb_substr($parent['skor_sekarang'] ?: $c['skor_sekarang'], 0, 48),
            'akar_level1' => mb_substr($parent['kode_indikator'] . ' ' . $parent['nama_indikator'], 0, 250),
            'akar_level2' => mb_substr($kode . ' ' . $c['nama_indikator'], 0, 250),
            'kegiatan_benahi' => $benahi,
            'inspirasi_benahi' => 'Fokus peningkatan ' . $snp . ' berdasarkan capaian Rapor Pendidikan (' . ($c['capaian'] ?: $c['kategori_capaian']) . ', perubahan: ' . ($c['perubahan_skor'] ?: '-') . ').',
            'tautan_referensi' => 'https://raporpendidikan.kemendikdasmen.go.id',
            'kegiatan_arkas' => $arkas,
        ];
    }
    return $generated;
}

// =================================================================
// ACTION 1: IMPORT FILE RAPOR PENDIDIKAN (.xlsx / .xls / .csv)
// =================================================================
if ($action === 'import') {
    if (!isset($_FILES['file_rapor']) || $_FILES['file_rapor']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['status' => 'error', 'message' => 'Silakan pilih file Rapor Pendidikan (.xlsx, .xls, atau .csv) yang valid.']);
        exit;
    }

    $file = $_FILES['file_rapor'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
        echo json_encode(['status' => 'error', 'message' => 'Format file tidak didukung. Gunakan file unduhan asli .xlsx, .xls, atau .csv dari Rapor Pendidikan.']);
        exit;
    }

    $tahun_input = trim((string)($_POST['tahun_rapor'] ?? ''));
    $tahun_detected = '';
    $laporan_items = [];
    $rekomendasi_items = [];
    $fallback_keseluruhan = [];

    try {
        if ($ext === 'csv') {
            $rows = [];
            $fh = fopen($file['tmp_name'], 'r');
            if ($fh) {
                // Hapus UTF-8 BOM jika ada
                $bom = fread($fh, 3);
                if ($bom !== "\xEF\xBB\xBF") {
                    rewind($fh);
                }
                while (($data = fgetcsv($fh, 0, ',')) !== false) {
                    $rows[] = $data;
                }
                fclose($fh);
            }
            rp_extract_rows_from_grid($rows, $tahun_detected, $laporan_items, $rekomendasi_items, false, $fallback_keseluruhan);
        } else {
            $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
            if (!is_file($autoload)) {
                throw new Exception('Library PhpSpreadsheet belum terpasang di vendor/autoload.php.');
            }
            require_once $autoload;
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file['tmp_name']);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($file['tmp_name']);

            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $title = $sheet->getTitle();
                $is_prioritas_sheet = stripos($title, 'prioritas') !== false;
                $rows = $sheet->toArray(null, true, false, false);
                rp_extract_rows_from_grid($rows, $tahun_detected, $laporan_items, $rekomendasi_items, $is_prioritas_sheet, $fallback_keseluruhan);
            }
        }
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => 'Gagal membaca file Rapor Pendidikan: ' . $e->getMessage()]);
        exit;
    }

    // Jika lembar Rekomendasi Prioritas kosong, gunakan fallback Rekomendasi Keseluruhan (16 teratas) atau susun otomatis dari Laporan Rapor Pendidikan
    if (empty($rekomendasi_items)) {
        if (!empty($fallback_keseluruhan)) {
            $rekomendasi_items = array_slice($fallback_keseluruhan, 0, 16);
        } elseif (!empty($laporan_items)) {
            $rekomendasi_items = rp_build_rekomendasi_dari_laporan(array_values($laporan_items));
        }
    }

    if (empty($laporan_items) && empty($rekomendasi_items)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Struktur data Rapor Pendidikan tidak ditemukan di file tersebut. Pastikan file adalah unduhan resmi dari platform Rapor Pendidikan.'
        ]);
        exit;
    }

    $tahun_final = $tahun_input !== '' ? $tahun_input : ($tahun_detected !== '' ? $tahun_detected : date('Y'));
    if (!preg_match('/^\d{4}$/', $tahun_final)) {
        $tahun_final = date('Y');
    }

    $conn->begin_transaction();
    try {
        // Simpan Laporan Rapor Pendidikan
        if (!empty($laporan_items)) {
            $stDel1 = $conn->prepare("DELETE FROM kurikulum_rapor_pendidikan WHERE tahun_rapor = ?");
            $stDel1->bind_param('s', $tahun_final);
            $stDel1->execute();
            $stDel1->close();

            $stIns1 = $conn->prepare("
                INSERT INTO kurikulum_rapor_pendidikan
                    (tahun_rapor, kode_indikator, nama_indikator, deskripsi_indikator, capaian, kategori_capaian,
                     skor_sekarang, skor_numerik, definisi_capaian, perubahan_skor, arah_perubahan,
                     skor_lalu, peringkat_provinsi, peringkat_nasional, sumber_data)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($laporan_items as $it) {
                $stIns1->bind_param(
                    'sssssssdsssssss',
                    $tahun_final,
                    $it['kode_indikator'],
                    $it['nama_indikator'],
                    $it['deskripsi_indikator'],
                    $it['capaian'],
                    $it['kategori_capaian'],
                    $it['skor_sekarang'],
                    $it['skor_numerik'],
                    $it['definisi_capaian'],
                    $it['perubahan_skor'],
                    $it['arah_perubahan'],
                    $it['skor_lalu'],
                    $it['peringkat_provinsi'],
                    $it['peringkat_nasional'],
                    $it['sumber_data']
                );
                $stIns1->execute();
            }
            $stIns1->close();
        }

        // Simpan Rekomendasi Prioritas PBD
        if (!empty($rekomendasi_items)) {
            $stDel2 = $conn->prepare("DELETE FROM kurikulum_rapor_rekomendasi WHERE tahun_rapor = ?");
            $stDel2->bind_param('s', $tahun_final);
            $stDel2->execute();
            $stDel2->close();

            $stIns2 = $conn->prepare("
                INSERT INTO kurikulum_rapor_rekomendasi
                    (tahun_rapor, no_urut, identifikasi, capaian, skor, akar_level1, akar_level2,
                     kegiatan_benahi, inspirasi_benahi, tautan_referensi, kegiatan_arkas)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($rekomendasi_items as $rk) {
                $stIns2->bind_param(
                    'sisssssssss',
                    $tahun_final,
                    $rk['no_urut'],
                    $rk['identifikasi'],
                    $rk['capaian'],
                    $rk['skor'],
                    $rk['akar_level1'],
                    $rk['akar_level2'],
                    $rk['kegiatan_benahi'],
                    $rk['inspirasi_benahi'],
                    $rk['tautan_referensi'],
                    $rk['kegiatan_arkas']
                );
                $stIns2->execute();
            }
            $stIns2->close();
        }

        $conn->commit();
        echo json_encode([
            'status' => 'success',
            'tahun_rapor' => $tahun_final,
            'message' => 'Berhasil mengimpor Rapor Pendidikan Tahun ' . $tahun_final . ': ' . count($laporan_items) . ' indikator laporan & ' . count($rekomendasi_items) . ' rekomendasi prioritas PBD.',
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyimpan ke database: ' . $e->getMessage()]);
    }
    exit;
}

// =================================================================
// ACTION 2: SINKRONKAN SATU INDIKATOR RAPOR KE SPMI (PPEPP)
// =================================================================
if ($action === 'sync_spmi_one') {
    $id_rapor = (int)($_POST['id_rapor'] ?? 0);
    $st = $conn->prepare("SELECT * FROM kurikulum_rapor_pendidikan WHERE id_rapor = ? LIMIT 1");
    $st->bind_param('i', $id_rapor);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$row) {
        echo json_encode(['status' => 'error', 'message' => 'Indikator Rapor Pendidikan tidak ditemukan.']);
        exit;
    }

    $snp = kurikulum_map_kode_ke_snp($row['kode_indikator']);
    $indikator = '[' . $row['kode_indikator'] . '] ' . $row['nama_indikator'];
    $capaian_pct = $row['skor_numerik'] !== null ? min(100, max(0, (int)round((float)$row['skor_numerik']))) : 0;
    $status_spmi = $row['kategori_capaian'] === 'Baik' ? 'tercapai' : ($row['kategori_capaian'] === 'Kurang' ? 'tindak_lanjut' : 'proses');
    $siklus = $row['kategori_capaian'] === 'Kurang' ? 'Pengendalian' : 'Evaluasi';
    $target = 'Meningkatkan capaian ' . $row['kode_indikator'] . ' (Rapor ' . $row['tahun_rapor'] . ': ' . ($row['skor_sekarang'] ?: '-') . ')';
    $bukti = 'Rapor Pendidikan Tahun ' . $row['tahun_rapor'] . ' (' . ($row['sumber_data'] ?: 'Kemendikdasmen') . ')';
    $catatan = trim(($row['capaian'] ? 'Capaian: ' . $row['capaian'] . '. ' : '') . ($row['perubahan_skor'] ? 'Perubahan: ' . $row['perubahan_skor'] . '.' : ''));
    $pj = 'Tim Penjaminan Mutu / Kurikulum';

    $stIns = $conn->prepare("
        INSERT INTO kurikulum_spmi
            (standar_snp, siklus_ppepp, indikator, target_mutu, capaian_persen, bukti_dokumen, penanggung_jawab, status, catatan, tahun_ajaran)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stIns->bind_param('ssssisssss', $snp, $siklus, $indikator, $target, $capaian_pct, $bukti, $pj, $status_spmi, $catatan, $tahun_aktif);
    if ($stIns->execute()) {
        $stIns->close();
        echo json_encode(['status' => 'success', 'message' => 'Indikator ' . $row['kode_indikator'] . ' berhasil dimasukkan ke Tab SPMI (PPEPP).']);
    } else {
        $err = $stIns->error;
        $stIns->close();
        echo json_encode(['status' => 'error', 'message' => 'Gagal sinkronisasi SPMI: ' . $err]);
    }
    exit;
}

// =================================================================
// ACTION 3: SINKRONKAN SEMUA REKOMENDASI PRIORITAS PBD KE SPMI
// =================================================================
if ($action === 'sync_spmi_prioritas') {
    $tahun = trim((string)($_POST['tahun_rapor'] ?? ''));
    $st = $conn->prepare("SELECT * FROM kurikulum_rapor_rekomendasi WHERE tahun_rapor = ? ORDER BY no_urut ASC");
    $st->bind_param('s', $tahun);
    $st->execute();
    $res = $st->get_result();
    $items = [];
    while ($r = $res->fetch_assoc()) $items[] = $r;
    $st->close();

    if (empty($items)) {
        echo json_encode(['status' => 'error', 'message' => 'Belum ada data Rekomendasi Prioritas untuk tahun ' . $tahun . '.']);
        exit;
    }

    $added = 0;
    $stCek = $conn->prepare("SELECT COUNT(*) AS c FROM kurikulum_spmi WHERE indikator = ? AND tahun_ajaran = ?");
    $stIns = $conn->prepare("
        INSERT INTO kurikulum_spmi
            (standar_snp, siklus_ppepp, indikator, target_mutu, capaian_persen, bukti_dokumen, penanggung_jawab, status, catatan, tahun_ajaran)
        VALUES (?, 'Peningkatan', ?, ?, ?, ?, 'Tim PBD & Kurikulum', 'tindak_lanjut', ?, ?)
    ");

    foreach ($items as $rk) {
        $kode_match = '';
        if (preg_match('/^([A-Z]\.\d+(?:\.\d+)*)/', $rk['identifikasi'], $m)) {
            $kode_match = $m[1];
        }
        $snp = kurikulum_map_kode_ke_snp($kode_match);
        $indikator = mb_substr('[PBD ' . $tahun . '] ' . $rk['identifikasi'] . ' — Akar: ' . $rk['akar_level2'], 0, 250);

        $stCek->bind_param('ss', $indikator, $tahun_aktif);
        $stCek->execute();
        if ((int)($stCek->get_result()->fetch_assoc()['c'] ?? 0) > 0) {
            continue;
        }

        $target = mb_substr('Benahi: ' . preg_replace('/\s+/', ' ', (string)$rk['kegiatan_benahi']), 0, 175);
        $skor_num = rp_parse_skor_num($rk['skor']);
        $cap = $skor_num !== null ? min(100, max(0, (int)round($skor_num))) : 0;
        $bukti = mb_substr($rk['tautan_referensi'] ?: ('Rekomendasi Prioritas PBD ' . $tahun), 0, 250);
        $catatan = trim((string)$rk['kegiatan_arkas']);

        $stIns->bind_param('sssisss', $snp, $indikator, $target, $cap, $bukti, $catatan, $tahun_aktif);
        if ($stIns->execute()) $added++;
    }
    $stCek->close();
    $stIns->close();

    echo json_encode([
        'status' => 'success',
        'message' => $added > 0
            ? "$added Rekomendasi Prioritas PBD Tahun $tahun berhasil disinkronkan ke Tab SPMI (PPEPP)!"
            : "Seluruh Rekomendasi Prioritas Tahun $tahun sudah ada di Tab SPMI.",
    ]);
    exit;
}

// =================================================================
// ACTION 4: MAPPING OTOMATIS INDIKATOR RAPOR PENDIDIKAN -> SPMI (8 SNP)
// =================================================================
if ($action === 'sync_spmi_mapping') {
    $tahun = trim((string)($_POST['tahun_rapor'] ?? ''));
    $filter_snp = trim((string)($_POST['standar_snp'] ?? ''));
    $mode = ($_POST['mode'] ?? 'kurang_sedang') === 'semua' ? 'semua' : 'kurang_sedang';

    $st = $conn->prepare("SELECT * FROM kurikulum_rapor_pendidikan WHERE tahun_rapor = ? ORDER BY id_rapor ASC");
    $st->bind_param('s', $tahun);
    $st->execute();
    $res = $st->get_result();
    $rows = [];
    while ($r = $res->fetch_assoc()) $rows[] = $r;
    $st->close();

    if (empty($rows)) {
        echo json_encode(['status' => 'error', 'message' => 'Belum ada indikator Rapor Pendidikan untuk tahun ' . $tahun . '.']);
        exit;
    }

    $added = 0;
    $stCek = $conn->prepare("SELECT COUNT(*) AS c FROM kurikulum_spmi WHERE indikator = ? AND tahun_ajaran = ?");
    $stIns = $conn->prepare("
        INSERT INTO kurikulum_spmi
            (standar_snp, siklus_ppepp, indikator, target_mutu, capaian_persen, bukti_dokumen, penanggung_jawab, status, catatan, tahun_ajaran)
        VALUES (?, ?, ?, ?, ?, ?, 'Tim SPMI / Kurikulum', ?, ?, ?)
    ");

    foreach ($rows as $row) {
        $snp = kurikulum_map_kode_ke_snp($row['kode_indikator']);
        if ($filter_snp !== '' && $snp !== $filter_snp) {
            continue;
        }
        if ($mode === 'kurang_sedang' && !in_array($row['kategori_capaian'], ['Kurang', 'Sedang'], true)) {
            continue;
        }
        $indikator = mb_substr('[' . $row['kode_indikator'] . '] ' . $row['nama_indikator'], 0, 250);
        $stCek->bind_param('ss', $indikator, $tahun_aktif);
        $stCek->execute();
        if ((int)($stCek->get_result()->fetch_assoc()['c'] ?? 0) > 0) {
            continue;
        }

        $cap = $row['skor_numerik'] !== null ? min(100, max(0, (int)round((float)$row['skor_numerik']))) : 0;
        $status_s = $row['kategori_capaian'] === 'Baik' ? 'tercapai' : ($row['kategori_capaian'] === 'Kurang' ? 'tindak_lanjut' : 'proses');
        $siklus = $row['kategori_capaian'] === 'Kurang' ? 'Pengendalian' : ($row['kategori_capaian'] === 'Sedang' ? 'Evaluasi' : 'Peningkatan');
        $target = mb_substr('Meningkatkan ' . $row['kode_indikator'] . ' (Rapor ' . $tahun . ': ' . ($row['skor_sekarang'] ?: '-') . ')', 0, 175);
        $bukti = mb_substr('Rapor Pendidikan ' . $tahun . ' (' . ($row['sumber_data'] ?: 'Kemendikdasmen') . ')', 0, 250);
        $catatan = trim(($row['capaian'] ? 'Capaian: ' . $row['capaian'] . '. ' : '') . ($row['perubahan_skor'] ? 'Perubahan: ' . $row['perubahan_skor'] : ''));

        $stIns->bind_param('ssssissss', $snp, $siklus, $indikator, $target, $cap, $bukti, $status_s, $catatan, $tahun_aktif);
        if ($stIns->execute()) $added++;
    }
    $stCek->close();
    $stIns->close();

    echo json_encode([
        'status' => 'success',
        'message' => $added > 0
            ? "$added indikator Rapor Pendidikan Tahun $tahun berhasil dipetakan ke SPMI!"
            : "Seluruh indikator yang dipilih sudah ada di daftar SPMI.",
    ]);
    exit;
}

// =================================================================
// ACTION 4B: GENERATE REKOMENDASI PRIORITAS PBD DARI DATA RAPOR TERSIMPAN
// =================================================================
if ($action === 'generate_rekomendasi') {
    $tahun = trim((string)($_POST['tahun_rapor'] ?? ''));
    $st = $conn->prepare("SELECT * FROM kurikulum_rapor_pendidikan WHERE tahun_rapor = ? ORDER BY id_rapor ASC");
    $st->bind_param('s', $tahun);
    $st->execute();
    $res = $st->get_result();
    $laporan_rows = [];
    while ($r = $res->fetch_assoc()) $laporan_rows[] = $r;
    $st->close();

    if (empty($laporan_rows)) {
        echo json_encode(['status' => 'error', 'message' => 'Belum ada data Laporan Rapor Pendidikan untuk tahun ' . $tahun . '.']);
        exit;
    }

    $generated = rp_build_rekomendasi_dari_laporan($laporan_rows);
    if (empty($generated)) {
        echo json_encode(['status' => 'error', 'message' => 'Tidak ditemukan indikator Kurang/Sedang/Turun untuk dijadikan Rekomendasi Prioritas.']);
        exit;
    }

    $conn->begin_transaction();
    try {
        $stDel = $conn->prepare("DELETE FROM kurikulum_rapor_rekomendasi WHERE tahun_rapor = ?");
        $stDel->bind_param('s', $tahun);
        $stDel->execute();
        $stDel->close();

        $stIns = $conn->prepare("
            INSERT INTO kurikulum_rapor_rekomendasi
                (tahun_rapor, no_urut, identifikasi, capaian, skor, akar_level1, akar_level2,
                 kegiatan_benahi, inspirasi_benahi, tautan_referensi, kegiatan_arkas)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($generated as $rk) {
            $stIns->bind_param(
                'sisssssssss',
                $tahun,
                $rk['no_urut'],
                $rk['identifikasi'],
                $rk['capaian'],
                $rk['skor'],
                $rk['akar_level1'],
                $rk['akar_level2'],
                $rk['kegiatan_benahi'],
                $rk['inspirasi_benahi'],
                $rk['tautan_referensi'],
                $rk['kegiatan_arkas']
            );
            $stIns->execute();
        }
        $stIns->close();
        $conn->commit();
        echo json_encode([
            'status' => 'success',
            'message' => count($generated) . ' Rekomendasi Prioritas PBD Tahun ' . $tahun . ' berhasil disusun otomatis dari data Rapor Pendidikan!',
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Gagal menyusun rekomendasi: ' . $e->getMessage()]);
    }
    exit;
}

// =================================================================
// ACTION 5: HAPUS DATA RAPOR PENDIDIKAN TAHUN TERTENTU
// =================================================================
if ($action === 'hapus_tahun') {
    $tahun = trim((string)($_POST['tahun_rapor'] ?? ''));
    if ($tahun !== '') {
        $st1 = $conn->prepare("DELETE FROM kurikulum_rapor_pendidikan WHERE tahun_rapor = ?");
        $st1->bind_param('s', $tahun);
        $st1->execute();
        $st1->close();

        $st2 = $conn->prepare("DELETE FROM kurikulum_rapor_rekomendasi WHERE tahun_rapor = ?");
        $st2->bind_param('s', $tahun);
        $st2->execute();
        $st2->close();
        echo json_encode(['status' => 'success', 'message' => "Data Rapor Pendidikan Tahun $tahun berhasil dihapus."]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Tahun rapor tidak valid.']);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenali.']);
