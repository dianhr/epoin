<?php
// =====================
// PROSES RESET NILAI SEMESTER (MODE PER SISWA)
// =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_nilai_semester'])) {
    if ($inw_is_locked) {
        $flash_err = $inw_lock_msg;
    } elseif ($selected_siswa <= 0 || !isset($valid_siswa_ids[$selected_siswa])) {
        $flash_err = 'Siswa tidak valid untuk kelas ini.';
    } else {
        $semInt = (int)$selected_semester;
        $conn->begin_transaction();
        try {
            $del = $conn->prepare("DELETE FROM tb_leger_nilai WHERE id_siswa = ? AND semester = ? AND tahun_pelajaran = ?");
            if (!$del) {
                throw new RuntimeException($conn->error);
            }
            $del->bind_param('iis', $selected_siswa, $semInt, $selected_tahun);
            if (!$del->execute()) {
                $err = $del->error;
                $del->close();
                throw new RuntimeException($err);
            }
            $deletedRows = (int)$del->affected_rows;
            $del->close();
            $conn->commit();

            $namaSw = $valid_siswa_ids[$selected_siswa];
            if ($deletedRows > 0) {
                $flash_ok = 'Berhasil mereset ' . $deletedRows . ' nilai mata pelajaran untuk ' . $namaSw . ' pada Semester ' . $selected_semester . ' (TP ' . $selected_tahun . ').';
            } else {
                $flash_ok = 'Tidak ada nilai tersimpan untuk ' . $namaSw . ' pada Semester ' . $selected_semester . ' (TP ' . $selected_tahun . ').';
            }
        } catch (Throwable $e) {
            $conn->rollback();
            $flash_err = 'Gagal mereset nilai semester: ' . $e->getMessage();
        }
    }
}

// =====================
// PROSES SIMPAN NILAI
// =====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_nilai'])) {
    if ($inw_is_locked) {
        $flash_err = $inw_lock_msg;
    } else {
    $semInt = (int)$selected_semester;
    $nilai_post = $_POST['nilai'] ?? [];
    if (!is_array($nilai_post)) $nilai_post = [];

    if ($mode === 'per_mapel') {
        if ($selected_mapel <= 0 || !isset($valid_mapel_ids[$selected_mapel])) {
            $flash_err = 'Mata pelajaran tidak valid.';
        } else {
            // Cek langsung di DB siswa mana saja yang saat ini punya nilai pada mapel+semester+tahun ini
            $dbExistingSiswa = [];
            if ($stDbM = $conn->prepare("
                SELECT ln.id_siswa
                FROM tb_leger_nilai ln
                INNER JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
                WHERE s.id_kelas = ? AND ln.id_pelajaran = ? AND ln.semester = ? AND ln.tahun_pelajaran = ?
            ")) {
                $stDbM->bind_param('iiis', $id_kelas, $selected_mapel, $semInt, $selected_tahun);
                if ($stDbM->execute()) {
                    $rDbM = $stDbM->get_result();
                    while ($rwM = $rDbM->fetch_assoc()) {
                        $dbExistingSiswa[(int)$rwM['id_siswa']] = true;
                    }
                }
                $stDbM->close();
            }

            $toSave = [];
            $toDelete = [];
            foreach ($siswa_list as $sw) {
                $sid = (int)$sw['id_siswa'];
                if (!array_key_exists($sid, $nilai_post)) continue;
                $raw = trim((string)$nilai_post[$sid]);
                if ($raw === '') {
                    if (isset($dbExistingSiswa[$sid])) {
                        $toDelete[] = $sid;
                    }
                    continue;
                }
                $val = filter_var($raw, FILTER_VALIDATE_INT);
                if ($val === false || $val < 0 || $val > 100) {
                    $flash_err = 'Nilai untuk ' . $sw['nama_siswa'] . ' harus bilangan bulat 0 sampai 100.';
                    break;
                }
                $toSave[$sid] = (int)$val;
            }

            if ($flash_err === '' && empty($toSave) && empty($toDelete)) {
                $flash_err = 'Tidak ada nilai yang berubah untuk disimpan atau direset.';
            } elseif ($flash_err === '') {
                $conn->begin_transaction();
                try {
                    foreach ($toSave as $sid => $val) {
                        inw_upsert_nilai($conn, $sid, $selected_mapel, $semInt, $selected_tahun, $val);
                    }
                    if (!empty($toDelete)) {
                        $stDel = $conn->prepare("DELETE FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                        if (!$stDel) throw new RuntimeException($conn->error);
                        foreach ($toDelete as $delSid) {
                            $stDel->bind_param('iiis', $delSid, $selected_mapel, $semInt, $selected_tahun);
                            if (!$stDel->execute()) {
                                $err = $stDel->error;
                                $stDel->close();
                                throw new RuntimeException($err);
                            }
                        }
                        $stDel->close();
                    }
                    $conn->commit();
                    $parts = [];
                    if (!empty($toSave)) $parts[] = 'menyimpan ' . count($toSave) . ' nilai';
                    if (!empty($toDelete)) $parts[] = 'menghapus ' . count($toDelete) . ' nilai';
                    $flash_ok = 'Berhasil ' . implode(' & ', $parts) . ' siswa pada mapel ' . $valid_mapel_ids[$selected_mapel] . ' (Semester ' . $selected_semester . ', TP ' . $selected_tahun . ').';
                } catch (Throwable $e) {
                    $conn->rollback();
                    $flash_err = 'Gagal menyimpan nilai: ' . $e->getMessage();
                }
            }
        }
    } elseif ($mode === 'per_siswa') {
        if ($selected_siswa <= 0 || !isset($valid_siswa_ids[$selected_siswa])) {
            $flash_err = 'Siswa tidak valid untuk kelas ini.';
        } else {
            // Cek langsung di DB mapel mana saja yang saat ini tersimpan untuk siswa+semester+tahun ini
            $dbExistingMapels = [];
            if ($stDbS = $conn->prepare("SELECT id_pelajaran FROM tb_leger_nilai WHERE id_siswa = ? AND semester = ? AND tahun_pelajaran = ?")) {
                $stDbS->bind_param('iis', $selected_siswa, $semInt, $selected_tahun);
                if ($stDbS->execute()) {
                    $rDbS = $stDbS->get_result();
                    while ($rwS = $rDbS->fetch_assoc()) {
                        $dbExistingMapels[(int)$rwS['id_pelajaran']] = true;
                    }
                }
                $stDbS->close();
            }

            $toSave = [];
            $toDelete = [];
            foreach ($mapel_list as $mp) {
                $mid = (int)$mp['id_mapel'];
                if (!array_key_exists($mid, $nilai_post)) continue;
                $raw = trim((string)$nilai_post[$mid]);
                if ($raw === '') {
                    // Jika sebelumnya ada nilai di DB lalu dikosongkan user, hapus dari DB
                    if (isset($dbExistingMapels[$mid])) {
                        $toDelete[] = $mid;
                    }
                    continue;
                }
                $val = filter_var($raw, FILTER_VALIDATE_INT);
                if ($val === false || $val < 0 || $val > 100) {
                    $flash_err = 'Nilai untuk mapel ' . $mp['nama_mapel'] . ' harus bilangan bulat 0 sampai 100.';
                    break;
                }
                $toSave[$mid] = (int)$val;
            }

            if ($flash_err === '' && empty($toSave) && empty($toDelete)) {
                if (isset($_POST['simpan_lanjut'])) {
                    $curIdx = -1;
                    foreach ($siswa_list as $idx => $sw) {
                        if ((int)$sw['id_siswa'] === $selected_siswa) {
                            $curIdx = $idx;
                            break;
                        }
                    }
                    if ($curIdx >= 0 && isset($siswa_list[$curIdx + 1])) {
                        $selected_siswa = (int)$siswa_list[$curIdx + 1]['id_siswa'];
                    }
                } else {
                    $flash_err = 'Tidak ada nilai yang berubah untuk disimpan atau direset.';
                }
            } elseif ($flash_err === '') {
                $conn->begin_transaction();
                try {
                    foreach ($toSave as $mid => $val) {
                        inw_upsert_nilai($conn, $selected_siswa, $mid, $semInt, $selected_tahun, $val);
                    }
                    if (!empty($toDelete)) {
                        $stDel = $conn->prepare("DELETE FROM tb_leger_nilai WHERE id_siswa = ? AND id_pelajaran = ? AND semester = ? AND tahun_pelajaran = ?");
                        if (!$stDel) {
                            throw new RuntimeException($conn->error);
                        }
                        foreach ($toDelete as $delMid) {
                            $stDel->bind_param('iiis', $selected_siswa, $delMid, $semInt, $selected_tahun);
                            if (!$stDel->execute()) {
                                $err = $stDel->error;
                                $stDel->close();
                                throw new RuntimeException($err);
                            }
                        }
                        $stDel->close();
                    }
                    $conn->commit();
                    $savedNama = $valid_siswa_ids[$selected_siswa];
                    $parts = [];
                    if (!empty($toSave)) $parts[] = 'menyimpan ' . count($toSave) . ' nilai';
                    if (!empty($toDelete)) $parts[] = 'mereset/menghapus ' . count($toDelete) . ' nilai';
                    $flash_ok = 'Berhasil ' . implode(' & ', $parts) . ' mata pelajaran untuk ' . $savedNama . ' (Semester ' . $selected_semester . ', TP ' . $selected_tahun . ').';

                    // Jika klik "Simpan & Siswa Berikutnya"
                    if (isset($_POST['simpan_lanjut'])) {
                        $curIdx = -1;
                        foreach ($siswa_list as $idx => $sw) {
                            if ((int)$sw['id_siswa'] === $selected_siswa) {
                                $curIdx = $idx;
                                break;
                            }
                        }
                        if ($curIdx >= 0 && isset($siswa_list[$curIdx + 1])) {
                            $selected_siswa = (int)$siswa_list[$curIdx + 1]['id_siswa'];
                        }
                    }
                } catch (Throwable $e) {
                    $conn->rollback();
                    $flash_err = 'Gagal menyimpan nilai: ' . $e->getMessage();
                }
            }
        }
    } elseif ($mode === 'matriks') {
        $rawJson = (string)($_POST['matrix_json'] ?? '[]');
        $entries = json_decode($rawJson, true);
        if (!is_array($entries) || empty($entries)) {
            $flash_err = 'Tidak ada perubahan nilai pada matriks untuk disimpan.';
        } else {
            $toSave = [];
            foreach ($entries as $ent) {
                if (!is_array($ent)) continue;
                $sid = (int)($ent['s'] ?? 0);
                $mid = (int)($ent['m'] ?? 0);
                $sm  = (string)($ent['sm'] ?? '');
                $raw = trim((string)($ent['v'] ?? ''));
                if ($raw === '') continue;
                if (!isset($valid_siswa_ids[$sid]) || !isset($valid_mapel_ids[$mid]) || !in_array($sm, $semester_list, true)) {
                    continue;
                }
                $val = filter_var($raw, FILTER_VALIDATE_INT);
                if ($val === false || $val < 0 || $val > 100) {
                    $flash_err = 'Nilai untuk ' . $valid_siswa_ids[$sid] . ' (' . $valid_mapel_ids[$mid] . ' Sem ' . $sm . ') harus bilangan bulat 0 sampai 100.';
                    break;
                }
                $toSave[] = [$sid, $mid, (int)$sm, (int)$val];
            }

            if ($flash_err === '' && empty($toSave)) {
                $flash_err = 'Tidak ada nilai valid yang perlu disimpan.';
            } elseif ($flash_err === '') {
                $conn->begin_transaction();
                try {
                    foreach ($toSave as $item) {
                        inw_upsert_nilai($conn, $item[0], $item[1], $item[2], $selected_tahun, $item[3]);
                    }
                    $conn->commit();
                    $flash_ok = 'Berhasil menyimpan ' . count($toSave) . ' entri nilai pada Matriks Semua Siswa & Semua Mapel (TP ' . $selected_tahun . ').';
                } catch (Throwable $e) {
                    $conn->rollback();
                    $flash_err = 'Gagal menyimpan nilai matriks: ' . $e->getMessage();
                }
            }
        }
    }
    }
}
