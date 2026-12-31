<?php
// =====================
// PROSES IMPORT NILAI DARI EXCEL (.xlsx / .xls / .csv)
// =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_excel'])) {
    if ($inw_is_locked) {
        $flash_err = $inw_lock_msg;
    } elseif (empty($_FILES['file_excel']['name']) || ($_FILES['file_excel']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $flash_err = 'Pilih file Excel (.xlsx / .xls / .csv) terlebih dahulu.';
    } else {
        $ext = strtolower(pathinfo($_FILES['file_excel']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            $flash_err = 'Format file tidak didukung. Gunakan file .xlsx, .xls, atau .csv sesuai template.';
        } else {
            try {
                $spreadsheet = IOFactory::load($_FILES['file_excel']['tmp_name']);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray(null, true, true, false);

                // Peta bantu pencocokan siswa & mapel (fallback jika ID kosong)
                $siswaByNis = [];
                $siswaByNama = [];
                foreach ($siswa_list as $sw) {
                    $sid = (int)$sw['id_siswa'];
                    if (!empty($sw['nis'])) $siswaByNis[trim((string)$sw['nis'])] = $sid;
                    $siswaByNama[strtolower(trim((string)$sw['nama_siswa']))] = $sid;
                }
                $mapelByNama = [];
                foreach ($mapel_list as $mp) {
                    $mapelByNama[strtolower(trim((string)$mp['nama_mapel']))] = (int)$mp['id_mapel'];
                }

                $toSave = [];
                $skipped = 0;
                $semInt = (int)$selected_semester;

                if ($mode === 'per_mapel') {
                    // Cari baris header (mengandung ID_SISWA / NAMA_SISWA) atau mulai baris ke-5 (index 4)
                    $startRow = 4;
                    foreach ($rows as $ri => $rv) {
                        if (strtoupper(trim((string)($rv[0] ?? ''))) === 'ID_SISWA') {
                            $startRow = $ri + 1;
                            break;
                        }
                    }
                    for ($ri = $startRow; $ri < count($rows); $ri++) {
                        $rv = $rows[$ri];
                        $sid = (int)trim((string)($rv[0] ?? ''));
                        if ($sid <= 0 || !isset($valid_siswa_ids[$sid])) {
                            $nisKey = trim((string)($rv[2] ?? ''));
                            $nmKey  = strtolower(trim((string)($rv[3] ?? '')));
                            if ($nisKey !== '' && isset($siswaByNis[$nisKey])) $sid = $siswaByNis[$nisKey];
                            elseif ($nmKey !== '' && isset($siswaByNama[$nmKey])) $sid = $siswaByNama[$nmKey];
                            else continue;
                        }
                        $rawVal = trim((string)($rv[4] ?? ''));
                        if ($rawVal === '') continue;
                        $numVal = str_replace(',', '.', $rawVal);
                        if (!is_numeric($numVal)) { $skipped++; continue; }
                        $valInt = (int)round((float)$numVal);
                        if ($valInt < 0 || $valInt > 100) { $skipped++; continue; }
                        $toSave[] = [$sid, $selected_mapel, $semInt, $valInt];
                    }
                } elseif ($mode === 'per_siswa') {
                    $startRow = 4;
                    foreach ($rows as $ri => $rv) {
                        if (strtoupper(trim((string)($rv[0] ?? ''))) === 'ID_MAPEL') {
                            $startRow = $ri + 1;
                            break;
                        }
                    }
                    for ($ri = $startRow; $ri < count($rows); $ri++) {
                        $rv = $rows[$ri];
                        $mid = (int)trim((string)($rv[0] ?? ''));
                        if ($mid <= 0 || !isset($valid_mapel_ids[$mid])) {
                            $nmKey = strtolower(trim((string)($rv[2] ?? '')));
                            if ($nmKey !== '' && isset($mapelByNama[$nmKey])) $mid = $mapelByNama[$nmKey];
                            else continue;
                        }
                        $rawVal = trim((string)($rv[3] ?? ''));
                        if ($rawVal === '') continue;
                        $numVal = str_replace(',', '.', $rawVal);
                        if (!is_numeric($numVal)) { $skipped++; continue; }
                        $valInt = (int)round((float)$numVal);
                        if ($valInt < 0 || $valInt > 100) { $skipped++; continue; }
                        $toSave[] = [$selected_siswa, $mid, $semInt, $valInt];
                    }
                } else {
                    // Mode 3: Matriks (Baris 4 = header Mapel [ID], Baris 5 = S1..S6, Baris 6+ = data siswa)
                    $headerRowIdx = 3;
                    foreach ($rows as $ri => $rv) {
                        if (strtoupper(trim((string)($rv[0] ?? ''))) === 'ID_SISWA') {
                            $headerRowIdx = $ri;
                            break;
                        }
                    }
                    $mapelRow = $rows[$headerRowIdx] ?? [];
                    $semRow   = $rows[$headerRowIdx + 1] ?? [];
                    $colMap   = []; // colIndex => [id_mapel, semester]
                    $curMapelId = 0;

                    $maxCol = max(count($mapelRow), count($semRow));
                    for ($c = 4; $c < $maxCol; $c++) {
                        $mCell = trim((string)($mapelRow[$c] ?? ''));
                        if ($mCell !== '') {
                            if (preg_match('/^\[(\d+)\]/', $mCell, $mm) && isset($valid_mapel_ids[(int)$mm[1]])) {
                                $curMapelId = (int)$mm[1];
                            } else {
                                $mClean = strtolower(trim(preg_replace('/^\[\d+\]\s*/', '', $mCell)));
                                $curMapelId = $mapelByNama[$mClean] ?? 0;
                            }
                        }
                        $sCell = strtoupper(trim((string)($semRow[$c] ?? '')));
                        if ($curMapelId > 0 && preg_match('/^S?([1-6])$/', $sCell, $ms)) {
                            $colMap[$c] = [$curMapelId, (int)$ms[1]];
                        }
                    }

                    if (empty($colMap)) {
                        $flash_err = 'Struktur header Matriks tidak dikenali. Pastikan menggunakan file template Matriks yang diunduh dari halaman ini.';
                    } else {
                        for ($ri = $headerRowIdx + 2; $ri < count($rows); $ri++) {
                            $rv = $rows[$ri];
                            $sid = (int)trim((string)($rv[0] ?? ''));
                            if ($sid <= 0 || !isset($valid_siswa_ids[$sid])) {
                                $nisKey = trim((string)($rv[2] ?? ''));
                                $nmKey  = strtolower(trim((string)($rv[3] ?? '')));
                                if ($nisKey !== '' && isset($siswaByNis[$nisKey])) $sid = $siswaByNis[$nisKey];
                                elseif ($nmKey !== '' && isset($siswaByNama[$nmKey])) $sid = $siswaByNama[$nmKey];
                                else continue;
                            }
                            foreach ($colMap as $c => $meta) {
                                $rawVal = trim((string)($rv[$c] ?? ''));
                                if ($rawVal === '') continue;
                                $numVal = str_replace(',', '.', $rawVal);
                                if (!is_numeric($numVal)) { $skipped++; continue; }
                                $valInt = (int)round((float)$numVal);
                                if ($valInt < 0 || $valInt > 100) { $skipped++; continue; }
                                $toSave[] = [$sid, $meta[0], $meta[1], $valInt];
                            }
                        }
                    }
                }

                if ($flash_err === '') {
                    if (empty($toSave)) {
                        $flash_err = 'Tidak ditemukan nilai valid (0–100) di dalam file Excel yang diunggah.';
                    } else {
                        $conn->begin_transaction();
                        try {
                            foreach ($toSave as $it) {
                                inw_upsert_nilai($conn, $it[0], $it[1], $it[2], $selected_tahun, $it[3]);
                            }
                            $conn->commit();
                            $flash_ok = 'Import Excel berhasil! ' . count($toSave) . ' entri nilai tersimpan ke leger (TP ' . $selected_tahun . ').' . ($skipped > 0 ? ' (' . $skipped . ' sel tidak valid dilewati).' : '');
                        } catch (Throwable $e) {
                            $conn->rollback();
                            $flash_err = 'Gagal menyimpan hasil import Excel: ' . $e->getMessage();
                        }
                    }
                }
            } catch (Throwable $e) {
                $flash_err = 'Gagal membaca file Excel: ' . $e->getMessage();
            }
        }
    }
}

