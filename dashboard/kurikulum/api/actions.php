<?php
// =================================================================
// PROSES POST CRUD
// =================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // PANTUN PENYEMANGAT SMK (SHARED KESISWAAN & KURIKULUM)
    if (in_array($action, ['pantun_add', 'pantun_edit', 'pantun_toggle', 'pantun_delete'], true)) {
        require_once dirname(__DIR__, 3) . '/includes/pantun_smk_helper.php';
        $active_tab = 'pantun';
        $resP = pantun_smk_handle_post($conn, 'Kurikulum', $nama_user);
        if (is_array($resP)) {
            $flash_type = $resP['type'];
            $flash_msg  = $resP['msg'];
        }
    }

    // 0. KUNCI PENGIRIMAN NILAI WALAS (3 OPSI)
    if ($action === 'kunci_walas_simpan_mode') {
        $active_tab = 'eval_kunci_walas';
        $mode_kunci = trim((string)($_POST['kunci_mode'] ?? 'semua_dibuka'));
        if (!in_array($mode_kunci, ['dikunci_semua', 'tertentu', 'semua_dibuka'], true)) {
            $mode_kunci = 'semua_dibuka';
        }
        $alasan_lock = trim((string)($_POST['alasan'] ?? ''));
        $allowed_kelas_post = isset($_POST['allowed_kelas']) && is_array($_POST['allowed_kelas'])
            ? array_map('intval', $_POST['allowed_kelas'])
            : [];
        if (kunci_nilai_walas_save_config($conn, $mode_kunci, $allowed_kelas_post, $alasan_lock, $nama_user)) {
            if ($mode_kunci === 'dikunci_semua') {
                $flash_msg = 'Pengiriman nilai wali kelas berhasil diatur ke mode: WALAS DIKUNCI (Semua kelas terkunci).';
            } elseif ($mode_kunci === 'tertentu') {
                $jml_buka = count(array_unique(array_filter($allowed_kelas_post, function ($v) { return $v > 0; })));
                $flash_msg = "Pengiriman nilai wali kelas diatur ke mode: DIBUKA UNTUK WALAS TERTENTU ({$jml_buka} kelas dibuka, lainnya dikunci).";
            } else {
                $flash_msg = 'Pengiriman nilai wali kelas berhasil diatur ke mode: WALAS SEMUA DIBUKA.';
            }
            $flash_type = 'success';
        } else {
            $flash_msg = 'Gagal menyimpan pengaturan kunci pengiriman nilai wali kelas.';
            $flash_type = 'danger';
        }
    }

    // 0B. KUNCI PENGIRIMAN NILAI GURU MAPEL (3 OPSI)
    if ($action === 'kunci_guru_simpan_mode') {
        $active_tab = 'eval_kunci_guru';
        $mode_kunci_g = trim((string)($_POST['kunci_mode_guru'] ?? 'semua_dibuka'));
        if (!in_array($mode_kunci_g, ['dikunci_semua', 'tertentu', 'semua_dibuka'], true)) {
            $mode_kunci_g = 'semua_dibuka';
        }
        $alasan_lock_g = trim((string)($_POST['alasan_guru'] ?? ''));
        $allowed_guru_post = isset($_POST['allowed_guru']) && is_array($_POST['allowed_guru'])
            ? array_map('intval', $_POST['allowed_guru'])
            : [];
        if (kunci_nilai_guru_save_config($conn, $mode_kunci_g, $allowed_guru_post, $alasan_lock_g, $nama_user)) {
            if ($mode_kunci_g === 'dikunci_semua') {
                $flash_msg = 'Pengiriman nilai guru berhasil diatur ke mode: SEMUA GURU DIKUNCI.';
            } elseif ($mode_kunci_g === 'tertentu') {
                $jml_buka_g = count(array_unique(array_filter($allowed_guru_post, function ($v) { return $v > 0; })));
                $flash_msg = "Pengiriman nilai guru diatur ke mode: DIBUKA UNTUK GURU TERTENTU ({$jml_buka_g} guru dibuka, lainnya dikunci).";
            } else {
                $flash_msg = 'Pengiriman nilai guru berhasil diatur ke mode: SEMUA GURU DIBUKA.';
            }
            $flash_type = 'success';
        } else {
            $flash_msg = 'Gagal menyimpan pengaturan kunci pengiriman nilai guru.';
            $flash_type = 'danger';
        }
    }

    // 1. SPMI
    if ($action === 'simpan_semester_pkl_leger') {
        $active_tab = 'eval_rapor';
        $pkl_sem_post = trim((string)($_POST['pkl_leger_semester'] ?? 'auto'));
        if (pkl_save_leger_semester_setting($conn, $pkl_sem_post, $nama_user)) {
            $lblPklSem = ($pkl_sem_post === 'auto') ? 'Otomatis (Sesuai Tingkat & Bulan)' : ('Semester ' . $pkl_sem_post);
            $flash_msg = 'Pengaturan semester tujuan nilai PKL di leger berhasil disimpan: ' . $lblPklSem . '.';
            $flash_type = 'success';
        } else {
            $flash_msg = 'Gagal menyimpan pengaturan semester nilai PKL.';
            $flash_type = 'danger';
        }
    } elseif ($action === 'sinkron_semua_pkl_leger') {
        $active_tab = 'eval_rapor';
        $resSyncAllPkl = pkl_sync_all_to_leger($conn, '', 0, 'dashboard/kurikulum/index.php');
        $curPklSemLbl = pkl_get_leger_semester_setting($conn);
        $semInfoTxt = ($curPklSemLbl === 'auto') ? 'semester otomatis' : ('Semester ' . $curPklSemLbl);
        $flash_msg = 'Sinkronisasi massal selesai! ' . (int)$resSyncAllPkl['synced'] . ' nilai rata-rata PKL siswa berhasil dimasukkan ke leger (' . $semInfoTxt . ').' . ((int)$resSyncAllPkl['skipped'] > 0 ? ' (' . (int)$resSyncAllPkl['skipped'] . ' siswa belum punya nilai dilewati).' : '');
        $flash_type = 'success';
    }

    if ($action === 'simpan_spmi') {
        $active_tab = 'spmi';
        $id_spmi = (int)($_POST['id_spmi'] ?? 0);
        $snp = trim((string)($_POST['standar_snp'] ?? $standar_snp_list[0]));
        $siklus = $_POST['siklus_ppepp'] ?? 'Penetapan';
        if (!in_array($siklus, $siklus_ppepp_list, true)) $siklus = 'Penetapan';
        $indikator = trim((string)($_POST['indikator'] ?? ''));
        $target = trim((string)($_POST['target_mutu'] ?? ''));
        $capaian = max(0, min(100, (int)($_POST['capaian_persen'] ?? 0)));
        $bukti = trim((string)($_POST['bukti_dokumen'] ?? ''));
        $pj = trim((string)($_POST['penanggung_jawab'] ?? ''));
        $status_s = $_POST['status_spmi'] ?? 'proses';
        if (!in_array($status_s, ['belum', 'proses', 'tercapai', 'tindak_lanjut'], true)) $status_s = 'proses';
        $catatan = trim((string)($_POST['catatan'] ?? ''));
        $ta_s = trim((string)($_POST['tahun_ajaran'] ?? $tahun_aktif));

        if ($indikator === '') {
            $flash_msg = 'Indikator mutu SPMI wajib diisi.';
            $flash_type = 'danger';
        } elseif ($id_spmi > 0) {
            $st = $conn->prepare("
                UPDATE kurikulum_spmi
                SET standar_snp=?, siklus_ppepp=?, indikator=?, target_mutu=?, capaian_persen=?, bukti_dokumen=?, penanggung_jawab=?, status=?, catatan=?, tahun_ajaran=?
                WHERE id_spmi=?
            ");
            if ($st) {
                $st->bind_param('ssssisssssi', $snp, $siklus, $indikator, $target, $capaian, $bukti, $pj, $status_s, $catatan, $ta_s, $id_spmi);
                $st->execute();
                $st->close();
                $flash_msg = 'Indikator SPMI berhasil diperbarui.';
            }
        } else {
            $st = $conn->prepare("
                INSERT INTO kurikulum_spmi
                    (standar_snp, siklus_ppepp, indikator, target_mutu, capaian_persen, bukti_dokumen, penanggung_jawab, status, catatan, tahun_ajaran)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($st) {
                $st->bind_param('ssssisssss', $snp, $siklus, $indikator, $target, $capaian, $bukti, $pj, $status_s, $catatan, $ta_s);
                $st->execute();
                $st->close();
                $flash_msg = 'Indikator mutu SPMI baru berhasil ditambahkan.';
            }
        }
    } elseif ($action === 'hapus_spmi') {
        $active_tab = 'spmi';
        $id_spmi = (int)($_POST['id_spmi'] ?? 0);
        if ($id_spmi > 0) {
            $st = $conn->prepare("DELETE FROM kurikulum_spmi WHERE id_spmi = ?");
            if ($st) {
                $st->bind_param('i', $id_spmi);
                $st->execute();
                $st->close();
                $flash_msg = 'Data SPMI berhasil dihapus.';
            }
        }
    }

    // 2. MANAJEMEN PELAJARAN (mapel + kurikulum_mapel_jp)
    elseif ($action === 'simpan_kokurikuler') {
        $active_tab = 'kokurikuler';
        $id_koku = (int)($_POST['id_kokurikuler'] ?? 0);
        $nama_keg = trim((string)($_POST['nama_kegiatan'] ?? ''));
        $desk_def = trim((string)($_POST['deskripsi_default'] ?? ''));
        $is_act = isset($_POST['is_active']) ? 1 : 0;

        if ($nama_keg === '') {
            $flash_msg = 'Nama kegiatan kokurikuler wajib diisi.';
            $flash_type = 'danger';
        } elseif ($id_koku > 0) {
            $stK = $conn->prepare("UPDATE tb_kokurikuler SET nama_kegiatan = ?, deskripsi_default = ?, is_active = ? WHERE id = ?");
            if ($stK) {
                $stK->bind_param('ssii', $nama_keg, $desk_def, $is_act, $id_koku);
                if ($stK->execute()) {
                    $flash_msg = 'Jenis kokurikuler berhasil diperbarui.';
                    $flash_type = 'success';
                } else {
                    $flash_msg = 'Gagal memperbarui kokurikuler: ' . $stK->error;
                    $flash_type = 'danger';
                }
                $stK->close();
            }
        } else {
            $stK = $conn->prepare("INSERT INTO tb_kokurikuler (nama_kegiatan, deskripsi_default, is_active) VALUES (?, ?, ?)");
            if ($stK) {
                $stK->bind_param('ssi', $nama_keg, $desk_def, $is_act);
                if ($stK->execute()) {
                    $flash_msg = 'Jenis kokurikuler baru berhasil ditambahkan.';
                    $flash_type = 'success';
                } else {
                    $flash_msg = 'Gagal menambahkan kokurikuler: ' . $stK->error;
                    $flash_type = 'danger';
                }
                $stK->close();
            }
        }
    }
    elseif ($action === 'toggle_kokurikuler') {
        $active_tab = 'kokurikuler';
        $id_koku = (int)($_POST['id_kokurikuler'] ?? 0);
        if ($id_koku > 0) {
            $stK = $conn->prepare("UPDATE tb_kokurikuler SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?");
            if ($stK) {
                $stK->bind_param('i', $id_koku);
                $stK->execute();
                $stK->close();
                $flash_msg = 'Status aktif kokurikuler berhasil diubah.';
                $flash_type = 'success';
            }
        }
    }
    elseif ($action === 'hapus_kokurikuler') {
        $active_tab = 'kokurikuler';
        $id_koku = (int)($_POST['id_kokurikuler'] ?? 0);
        if ($id_koku > 0) {
            $stDel1 = $conn->prepare("DELETE FROM siswa_kokurikuler WHERE id_kokurikuler = ?");
            if ($stDel1) {
                $stDel1->bind_param('i', $id_koku);
                $stDel1->execute();
                $stDel1->close();
            }
            $stDel2 = $conn->prepare("DELETE FROM tb_kokurikuler WHERE id = ?");
            if ($stDel2) {
                $stDel2->bind_param('i', $id_koku);
                $stDel2->execute();
                $stDel2->close();
            }
            $flash_msg = 'Jenis kokurikuler berhasil dihapus.';
            $flash_type = 'warning';
        }
    }
    elseif ($action === 'simpan_kategori_mapel') {
        $active_tab = 'kategori_mapel';
        $res_kol = @$conn->query("SHOW COLUMNS FROM mapel LIKE 'kategori'");
        if (!$res_kol || $res_kol->num_rows === 0) {
            @$conn->query("ALTER TABLE mapel ADD COLUMN kategori VARCHAR(20) DEFAULT 'umum' AFTER nama_mapel");
            $res_kol = @$conn->query("SHOW COLUMNS FROM mapel LIKE 'kategori'");
        }
        if ($res_kol && $res_kol->num_rows > 0) {
            $has_kategori_col = true;
            $GLOBALS['has_kategori_col'] = true;
            $list_kat = isset($_POST['kategori']) && is_array($_POST['kategori']) ? $_POST['kategori'] : [];
            $stKat = $conn->prepare("UPDATE mapel SET kategori = ? WHERE id_mapel = ?");
            $ok_kat = 0;
            if ($stKat) {
                foreach ($list_kat as $id_m => $kat_val) {
                    $id_m_int = (int)$id_m;
                    $kat_clean = in_array($kat_val, ['umum', 'jurusan', 'pilihan'], true) ? $kat_val : 'umum';
                    if ($id_m_int > 0) {
                        $stKat->bind_param('si', $kat_clean, $id_m_int);
                        if ($stKat->execute()) $ok_kat++;
                    }
                }
                $stKat->close();
            }
            $flash_msg = "Kategori untuk {$ok_kat} mata pelajaran berhasil disimpan.";
            $flash_type = 'success';
        } else {
            $flash_msg = "Kolom 'kategori' belum tersedia di tabel mapel dan gagal dibuat otomatis: " . $conn->error;
            $flash_type = 'danger';
        }
    }
    elseif ($action === 'simpan_mapel') {
        $active_tab = 'mapel';
        $id_mapel = (int)($_POST['id_mapel'] ?? 0);
        $nama_mapel = trim((string)($_POST['nama_mapel'] ?? ''));
        $jp_minggu = max(1, min(12, (int)($_POST['jp_per_minggu'] ?? 2)));

        if ($nama_mapel === '') {
            $flash_msg = 'Nama mata pelajaran wajib diisi.';
            $flash_type = 'danger';
        } elseif ($id_mapel > 0) {
            $st = $conn->prepare("UPDATE mapel SET nama_mapel = ? WHERE id_mapel = ?");
            if ($st) {
                $st->bind_param('si', $nama_mapel, $id_mapel);
                $st->execute();
                $st->close();
            }
            $stJ = $conn->prepare("INSERT INTO kurikulum_mapel_jp (id_mapel, jp_per_minggu) VALUES (?, ?) ON DUPLICATE KEY UPDATE jp_per_minggu = VALUES(jp_per_minggu)");
            if ($stJ) {
                $stJ->bind_param('ii', $id_mapel, $jp_minggu);
                $stJ->execute();
                $stJ->close();
            }
            $flash_msg = 'Mata pelajaran & JP/Minggu berhasil diperbarui.';
        } else {
            $st = $conn->prepare("INSERT INTO mapel (nama_mapel) VALUES (?)");
            if ($st) {
                $st->bind_param('s', $nama_mapel);
                if ($st->execute()) {
                    $new_mid = (int)$conn->insert_id;
                    $stJ = $conn->prepare("INSERT INTO kurikulum_mapel_jp (id_mapel, jp_per_minggu) VALUES (?, ?) ON DUPLICATE KEY UPDATE jp_per_minggu = VALUES(jp_per_minggu)");
                    if ($stJ) {
                        $stJ->bind_param('ii', $new_mid, $jp_minggu);
                        $stJ->execute();
                        $stJ->close();
                    }
                    $flash_msg = 'Mata pelajaran baru berhasil ditambahkan.';
                } else {
                    $flash_msg = 'Gagal menambah mata pelajaran: ' . $st->error;
                    $flash_type = 'danger';
                }
                $st->close();
            }
        }
    } elseif ($action === 'hapus_mapel') {
        $active_tab = 'mapel';
        $id_mapel = (int)($_POST['id_mapel'] ?? 0);
        if ($id_mapel > 0) {
            $st = $conn->prepare("DELETE FROM mapel WHERE id_mapel = ?");
            if ($st) {
                $st->bind_param('i', $id_mapel);
                if ($st->execute()) {
                    $conn->query("DELETE FROM kurikulum_mapel_jp WHERE id_mapel = " . $id_mapel);
                    $flash_msg = 'Mata pelajaran berhasil dihapus.';
                } else {
                    $flash_msg = 'Tidak dapat menghapus mapel yang masih digunakan pada data nilai/absensi.';
                    $flash_type = 'danger';
                }
                $st->close();
            }
        }
    }

    // 3. MANAJEMEN KELAS (tb_kelas)
    elseif ($action === 'simpan_kelas') {
        $active_tab = 'kelas';
        $id_kelas = (int)($_POST['id_kelas'] ?? 0);
        $nama_kelas = trim((string)($_POST['nama_kelas'] ?? ''));
        $id_jurusan = (int)($_POST['id_jurusan'] ?? 0);

        if ($nama_kelas === '' || $id_jurusan <= 0) {
            $flash_msg = 'Nama kelas dan jurusan wajib diisi.';
            $flash_type = 'danger';
        } elseif ($id_kelas > 0) {
            $st = $conn->prepare("UPDATE tb_kelas SET nama_kelas = ?, id_jurusan = ? WHERE id_kelas = ?");
            if ($st) {
                $st->bind_param('sii', $nama_kelas, $id_jurusan, $id_kelas);
                $st->execute();
                $st->close();
                $flash_msg = 'Data kelas berhasil diperbarui.';
            }
        } else {
            $st = $conn->prepare("INSERT INTO tb_kelas (nama_kelas, id_jurusan) VALUES (?, ?)");
            if ($st) {
                $st->bind_param('si', $nama_kelas, $id_jurusan);
                if ($st->execute()) {
                    $flash_msg = 'Kelas baru berhasil ditambahkan.';
                } else {
                    $flash_msg = 'Gagal menambah kelas: ' . $st->error;
                    $flash_type = 'danger';
                }
                $st->close();
            }
        }
    } elseif ($action === 'hapus_kelas') {
        $active_tab = 'kelas';
        $id_kelas = (int)($_POST['id_kelas'] ?? 0);
        if ($id_kelas > 0) {
            $cek = $conn->query("SELECT COUNT(*) AS c FROM tb_siswa WHERE id_kelas = " . $id_kelas);
            if ($cek && (int)$cek->fetch_assoc()['c'] > 0) {
                $flash_msg = 'Kelas masih memiliki siswa. Pindahkan siswa terlebih dahulu di Tab Mapping Kelas.';
                $flash_type = 'danger';
            } else {
                $st = $conn->prepare("DELETE FROM tb_kelas WHERE id_kelas = ?");
                if ($st) {
                    $st->bind_param('i', $id_kelas);
                    $st->execute();
                    $st->close();
                    $flash_msg = 'Kelas berhasil dihapus.';
                }
            }
        }
    }

    // 4. MAPPING KELAS (WALI KELAS & PENEMPATAN SISWA)
    elseif ($action === 'simpan_walas') {
        $active_tab = 'mapping_kelas';
        $id_kelas = (int)($_POST['id_kelas'] ?? 0);
        $id_guru = (int)($_POST['id_guru'] ?? 0);
        if ($id_kelas > 0) {
            $conn->query("DELETE FROM tb_walas WHERE id_kelas = " . $id_kelas);
            if ($id_guru > 0) {
                $st = $conn->prepare("INSERT INTO tb_walas (id_kelas, id_guru) VALUES (?, ?)");
                if ($st) {
                    $st->bind_param('ii', $id_kelas, $id_guru);
                    $st->execute();
                    $st->close();
                }
                $flash_msg = 'Mapping Wali Kelas berhasil disimpan.';
            } else {
                $flash_msg = 'Wali Kelas untuk kelas tersebut dikosongkan.';
            }
        }
    } elseif ($action === 'pindah_kelas_siswa') {
        $active_tab = 'mapping_kelas';
        $kelas_tujuan = (int)($_POST['kelas_tujuan'] ?? 0);
        $siswa_ids = isset($_POST['siswa_ids']) && is_array($_POST['siswa_ids']) ? array_filter(array_map('intval', $_POST['siswa_ids'])) : [];
        if ($kelas_tujuan <= 0 || empty($siswa_ids)) {
            $flash_msg = 'Pilih minimal 1 siswa dan kelas tujuan terlebih dahulu.';
            $flash_type = 'danger';
        } else {
            $in = implode(',', $siswa_ids);
            if ($conn->query("UPDATE tb_siswa SET id_kelas = $kelas_tujuan WHERE id_siswa IN ($in)")) {
                $flash_msg = count($siswa_ids) . ' siswa berhasil dipetakan ke kelas tujuan.';
            } else {
                $flash_msg = 'Gagal memindahkan siswa: ' . $conn->error;
                $flash_type = 'danger';
            }
        }
    }

    // 5. MAPPING PENGAMPU (guru_mapel_kelas + guru_mapel)
    elseif ($action === 'simpan_pengampu') {
        $active_tab = 'pengampu';
        $id_guru = (int)($_POST['id_guru'] ?? 0);
        $id_mapel = (int)($_POST['id_mapel'] ?? 0);
        $kelas_ids = isset($_POST['kelas_ids']) && is_array($_POST['kelas_ids']) ? array_filter(array_map('intval', $_POST['kelas_ids'])) : [];

        if ($id_guru <= 0 || $id_mapel <= 0 || empty($kelas_ids)) {
            $flash_msg = 'Pilih Guru, Mata Pelajaran, dan minimal 1 Kelas.';
            $flash_type = 'danger';
        } else {
            $added = 0;
            $stCek = $conn->prepare("SELECT COUNT(*) AS c FROM guru_mapel_kelas WHERE id_guru = ? AND id_kelas = ? AND id_mapel = ?");
            $stIns = $conn->prepare("INSERT INTO guru_mapel_kelas (id_guru, id_kelas, id_mapel) VALUES (?, ?, ?)");
            foreach ($kelas_ids as $kid) {
                $stCek->bind_param('iii', $id_guru, $kid, $id_mapel);
                $stCek->execute();
                $exists = (int)($stCek->get_result()->fetch_assoc()['c'] ?? 0);
                if ($exists === 0) {
                    $stIns->bind_param('iii', $id_guru, $kid, $id_mapel);
                    if ($stIns->execute()) $added++;
                }
            }
            $stCek->close();
            $stIns->close();

            // Sinkronkan juga ke tabel guru_mapel jika tabel ada
            $cekGm = @$conn->query("SHOW TABLES LIKE 'guru_mapel'");
            if ($cekGm && $cekGm->num_rows > 0) {
                $stGmCek = @$conn->prepare("SELECT COUNT(*) AS c FROM guru_mapel WHERE id_guru = ? AND id_mapel = ?");
                if ($stGmCek) {
                    $stGmCek->bind_param('ii', $id_guru, $id_mapel);
                    $stGmCek->execute();
                    if ((int)($stGmCek->get_result()->fetch_assoc()['c'] ?? 0) === 0) {
                        $stGmIns = @$conn->prepare("INSERT INTO guru_mapel (id_guru, id_mapel) VALUES (?, ?)");
                        if ($stGmIns) {
                            $stGmIns->bind_param('ii', $id_guru, $id_mapel);
                            $stGmIns->execute();
                            $stGmIns->close();
                        }
                    }
                    $stGmCek->close();
                }
            }

            $flash_msg = $added > 0
                ? "$added mapping pengampu baru berhasil disimpan."
                : "Mapping pengampu yang dipilih sudah terdaftar sebelumnya.";
        }
    } elseif ($action === 'hapus_pengampu') {
        $active_tab = 'pengampu';
        $id_gmk = (int)($_POST['id_gmk'] ?? 0);
        if ($id_gmk > 0) {
            $st = $conn->prepare("DELETE FROM guru_mapel_kelas WHERE id = ?");
            if ($st) {
                $st->bind_param('i', $id_gmk);
                $st->execute();
                $st->close();
                $flash_msg = 'Mapping pengampu berhasil dihapus.';
            }
        }
    } elseif ($action === 'sinkron_pengampu_datapelajaran') {
        $active_tab = 'pengampu';
        $total_gmk = 0;
        $synced_gm = 0;

        $rTot = @$conn->query("SELECT COUNT(*) AS c FROM guru_mapel_kelas");
        if ($rTot && ($rowTot = $rTot->fetch_assoc())) {
            $total_gmk = (int)$rowTot['c'];
        }

        // Sinkronkan seluruh pasangan (id_guru, id_mapel) dari guru_mapel_kelas (pages/data_pelajaran.php) ke guru_mapel
        $cekGm = @$conn->query("SHOW TABLES LIKE 'guru_mapel'");
        if ($cekGm && $cekGm->num_rows > 0) {
            $rPairs = @$conn->query("
                SELECT DISTINCT gmk.id_guru, gmk.id_mapel
                FROM guru_mapel_kelas gmk
                INNER JOIN guru g ON g.id_guru = gmk.id_guru
                INNER JOIN mapel m ON m.id_mapel = gmk.id_mapel
            ");
            if ($rPairs) {
                $stGmCek = @$conn->prepare("SELECT COUNT(*) AS c FROM guru_mapel WHERE id_guru = ? AND id_mapel = ?");
                $stGmIns = @$conn->prepare("INSERT INTO guru_mapel (id_guru, id_mapel) VALUES (?, ?)");
                if ($stGmCek && $stGmIns) {
                    while ($pr = $rPairs->fetch_assoc()) {
                        $gid = (int)$pr['id_guru'];
                        $mid = (int)$pr['id_mapel'];
                        $stGmCek->bind_param('ii', $gid, $mid);
                        $stGmCek->execute();
                        $ada = (int)($stGmCek->get_result()->fetch_assoc()['c'] ?? 0);
                        if ($ada === 0) {
                            $stGmIns->bind_param('ii', $gid, $mid);
                            if ($stGmIns->execute()) {
                                $synced_gm++;
                            }
                        }
                    }
                    $stGmCek->close();
                    $stGmIns->close();
                }
            }
        }

        $flash_msg = "Sinkronisasi selesai: $total_gmk data mapping dari Data Pelajaran terhubung langsung"
            . ($synced_gm > 0 ? " dan $synced_gm mapel guru baru berhasil disinkronkan ke akun guru." : " (seluruh akun guru sudah sinkron).");
        $flash_type = 'success';
    } elseif ($action === 'simpan_mapel_tingkat') {
        $active_tab = 'mapel_tingkat';
        $group_key = strtoupper(trim((string)($_POST['group_key'] ?? '')));
        $id_jurusan = (int)($_POST['id_jurusan'] ?? 0);
        $tingkat = strtoupper(trim((string)($_POST['tingkat'] ?? '')));
        $selected_mapel = isset($_POST['mapel_ids']) && is_array($_POST['mapel_ids'])
            ? array_values(array_unique(array_filter(array_map('intval', $_POST['mapel_ids']), function ($v) { return $v > 0; })))
            : [];
        $open_mtj_group = $group_key;

        if ($group_key === '' || $id_jurusan <= 0 || $tingkat === '') {
            $flash_msg = 'Gagal menyimpan: data grup tingkat-jurusan tidak lengkap.';
            $flash_type = 'danger';
        } else {
            // Pastikan tabel mapel_tingkat_jurusan tersedia
            @$conn->query("
                CREATE TABLE IF NOT EXISTS mapel_tingkat_jurusan (
                    id INT NOT NULL AUTO_INCREMENT,
                    id_mapel INT NOT NULL,
                    id_jurusan INT NOT NULL,
                    tingkat VARCHAR(10) NOT NULL,
                    group_key VARCHAR(30) NOT NULL,
                    urutan INT NOT NULL DEFAULT 1,
                    PRIMARY KEY (id),
                    KEY idx_mtj_group (group_key),
                    KEY idx_mtj_mapel (id_mapel)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            $delStmt = $conn->prepare("DELETE FROM mapel_tingkat_jurusan WHERE group_key = ?");
            if (!$delStmt) {
                $flash_msg = 'Gagal menyiapkan penghapusan data lama: ' . $conn->error;
                $flash_type = 'danger';
            } else {
                $delStmt->bind_param('s', $group_key);
                if (!$delStmt->execute()) {
                    $flash_msg = 'Gagal menghapus data lama: ' . $delStmt->error;
                    $flash_type = 'danger';
                } else {
                    $insOk = true;
                    if (!empty($selected_mapel)) {
                        $insStmt = $conn->prepare("INSERT INTO mapel_tingkat_jurusan (id_mapel, id_jurusan, tingkat, group_key, urutan) VALUES (?, ?, ?, ?, ?)");
                        if ($insStmt) {
                            foreach ($selected_mapel as $idx => $mid) {
                                $urutan = $idx + 1;
                                $insStmt->bind_param('iissi', $mid, $id_jurusan, $tingkat, $group_key, $urutan);
                                if (!$insStmt->execute()) {
                                    $flash_msg = "Gagal menyimpan mapel ID $mid: " . $insStmt->error;
                                    $flash_type = 'danger';
                                    $insOk = false;
                                    break;
                                }
                            }
                            $insStmt->close();
                        } else {
                            $flash_msg = 'Gagal menyiapkan penyimpanan mapel: ' . $conn->error;
                            $flash_type = 'danger';
                            $insOk = false;
                        }
                    }
                    if ($insOk) {
                        $jmlSimpan = count($selected_mapel);
                        $flash_msg = $jmlSimpan > 0
                            ? "Pengaturan & urutan $jmlSimpan mata pelajaran untuk grup $group_key berhasil disimpan!"
                            : "Pengaturan mata pelajaran untuk grup $group_key berhasil diperbarui (kosong).";
                        $flash_type = 'success';
                    }
                }
                $delStmt->close();
            }
        }
    } elseif ($action === 'simpan_rkas') {
        $active_tab = 'rkas';
        $id_rkas = (int)($_POST['id_rkas'] ?? 0);
        $th_rapor = trim((string)($_POST['tahun_rapor'] ?? '2025'));
        $th_agg   = trim((string)($_POST['tahun_anggaran'] ?? (string)((int)$th_rapor + 1)));
        $kode_ind = trim((string)($_POST['kode_indikator'] ?? ''));
        $snp_r    = trim((string)($_POST['standar_snp'] ?? $standar_snp_list[0]));
        $masalah  = trim((string)($_POST['masalah_prioritas'] ?? ''));
        $akar     = trim((string)($_POST['akar_masalah'] ?? ''));
        $benahi   = trim((string)($_POST['kegiatan_benahi'] ?? ''));
        $arkas    = trim((string)($_POST['kegiatan_arkas'] ?? ''));
        $uraian   = trim((string)($_POST['uraian_belanja'] ?? ''));
        $sumber   = trim((string)($_POST['sumber_dana'] ?? 'BOS Reguler'));
        $vol      = max(1, (int)($_POST['volume'] ?? 1));
        $satuan   = trim((string)($_POST['satuan'] ?? 'Kegiatan'));
        $harga    = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['harga_satuan'] ?? '0')));
        $total    = $vol * $harga;
        $tw       = trim((string)($_POST['triwulan'] ?? 'TW 1'));
        $pj_r     = trim((string)($_POST['penanggung_jawab'] ?? ''));
        $st_r     = $_POST['status_rkas'] ?? 'draft';
        if (!in_array($st_r, ['draft', 'diajukan', 'disetujui', 'terealisasi'], true)) $st_r = 'draft';

        if ($masalah === '' || ($benahi === '' && $arkas === '')) {
            $flash_msg = 'Identifikasi Masalah dan Kegiatan Benahi / ARKAS wajib diisi.';
            $flash_type = 'danger';
        } else {
            if ($arkas === '') $arkas = $benahi;
            if ($benahi === '') $benahi = $arkas;
            if ($id_rkas > 0) {
                $st = $conn->prepare("
                    UPDATE kurikulum_rkas
                    SET tahun_rapor=?, tahun_anggaran=?, kode_indikator=?, standar_snp=?, masalah_prioritas=?,
                        akar_masalah=?, kegiatan_benahi=?, kegiatan_arkas=?, uraian_belanja=?, sumber_dana=?,
                        volume=?, satuan=?, harga_satuan=?, total_anggaran=?, triwulan=?, penanggung_jawab=?, status=?
                    WHERE id_rkas=?
                ");
                if ($st) {
                    $st->bind_param('ssssssssssisiisssi', $th_rapor, $th_agg, $kode_ind, $snp_r, $masalah, $akar, $benahi, $arkas, $uraian, $sumber, $vol, $satuan, $harga, $total, $tw, $pj_r, $st_r, $id_rkas);
                    $st->execute();
                    $st->close();
                    $flash_msg = 'Rencana kegiatan RKAS berhasil diperbarui.';
                }
            } else {
                $st = $conn->prepare("
                    INSERT INTO kurikulum_rkas
                        (tahun_rapor, tahun_anggaran, kode_indikator, standar_snp, masalah_prioritas,
                         akar_masalah, kegiatan_benahi, kegiatan_arkas, uraian_belanja, sumber_dana,
                         volume, satuan, harga_satuan, total_anggaran, triwulan, penanggung_jawab, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if ($st) {
                    $st->bind_param('ssssssssssisiisss', $th_rapor, $th_agg, $kode_ind, $snp_r, $masalah, $akar, $benahi, $arkas, $uraian, $sumber, $vol, $satuan, $harga, $total, $tw, $pj_r, $st_r);
                    $st->execute();
                    $st->close();
                    $flash_msg = 'Rencana kegiatan RKAS berhasil ditambahkan.';
                }
            }
        }
    } elseif ($action === 'hapus_rkas') {
        $active_tab = 'rkas';
        $id_rkas = (int)($_POST['id_rkas'] ?? 0);
        if ($id_rkas > 0) {
            $st = $conn->prepare("DELETE FROM kurikulum_rkas WHERE id_rkas = ?");
            if ($st) {
                $st->bind_param('i', $id_rkas);
                $st->execute();
                $st->close();
                $flash_msg = 'Item Rencana RKAS berhasil dihapus.';
            }
        }
    } elseif ($action === 'generate_rkas_rapor') {
        $active_tab = 'rkas';
        $th_rapor = trim((string)($_POST['tahun_rapor'] ?? '2025'));
        $th_agg   = trim((string)($_POST['tahun_anggaran'] ?? (string)((int)$th_rapor + 1)));
        $inserted = 0;

        // Indeks Rekomendasi Prioritas PBD berdasarkan kode indikator agar dapat memperkaya data RKAS
        $rek_by_kode = [];
        $stRek = $conn->prepare("SELECT * FROM kurikulum_rapor_rekomendasi WHERE tahun_rapor = ? ORDER BY no_urut ASC, id_rek ASC");
        if ($stRek) {
            $stRek->bind_param('s', $th_rapor);
            $stRek->execute();
            $resRek = $stRek->get_result();
            while ($r = $resRek->fetch_assoc()) {
                if (preg_match('/^([A-E]\.\d+(?:\.\d+)?)/i', trim((string)$r['identifikasi']), $mm)) {
                    $kd_r = strtoupper($mm[1]);
                    if (!isset($rek_by_kode[$kd_r])) $rek_by_kode[$kd_r] = $r;
                }
            }
            $stRek->close();
        }

        // Ambil SEMUA indikator Rapor Pendidikan (Kurang/Merah, Sedang/Kuning, Baik/Hijau, dan Lainnya)
        $stInd = $conn->prepare("
            SELECT * FROM kurikulum_rapor_pendidikan
            WHERE tahun_rapor = ?
            ORDER BY FIELD(kategori_capaian,'Kurang','Sedang','Baik','Lainnya'), id_rapor ASC
        ");
        if ($stInd) {
            $stInd->bind_param('s', $th_rapor);
            $stInd->execute();
            $resInd = $stInd->get_result();
            $idx_tw = 0;
            $tw_cycle = ['TW 1', 'TW 2', 'TW 3', 'TW 4'];

            while ($ri = $resInd->fetch_assoc()) {
                $kode_m = strtoupper(trim((string)$ri['kode_indikator']));
                $nama_m = trim((string)$ri['nama_indikator']);
                $kat_m  = trim((string)$ri['kategori_capaian']);
                $skor_m = trim((string)($ri['skor_sekarang'] ?? ''));
                $arah_m = trim((string)($ri['arah_perubahan'] ?? ''));
                $masalah = trim($kode_m . ' ' . $nama_m);
                $snp_m = kurikulum_map_kode_ke_snp($kode_m);

                // Cek duplikat berdasarkan kode indikator atau judul masalah
                $stCek = $conn->prepare("
                    SELECT id_rkas FROM kurikulum_rkas
                    WHERE tahun_rapor = ? AND ((kode_indikator <> '' AND kode_indikator = ?) OR masalah_prioritas = ?)
                    LIMIT 1
                ");
                $exists = false;
                if ($stCek) {
                    $stCek->bind_param('sss', $th_rapor, $kode_m, $masalah);
                    $stCek->execute();
                    $exists = (bool)$stCek->get_result()->fetch_assoc();
                    $stCek->close();
                }
                if ($exists) continue;

                // Tentukan jenis kegiatan berdasarkan kategori capaian (Merah, Kuning, Hijau, Lainnya) & domain kode
                if (isset($rek_by_kode[$kode_m])) {
                    $rk = $rek_by_kode[$kode_m];
                    $akar_m   = 'Capaian ' . $kat_m . ($skor_m !== '' ? ' (' . $skor_m . ')' : '') . ' | L1: ' . ($rk['akar_level1'] ?: '-') . ' | L2: ' . ($rk['akar_level2'] ?: '-');
                    $benahi_m = trim((string)($rk['kegiatan_benahi'] ?: 'Penguatan ' . $nama_m));
                    $arkas_m  = trim((string)($rk['kegiatan_arkas'] ?: $benahi_m));
                    $uraian_m = trim((string)($rk['inspirasi_benahi'] ?: 'Pelaksanaan ' . $arkas_m . ' berbasis Rapor Pendidikan ' . $th_rapor));
                } else {
                    $akar_m = 'Capaian ' . ($kat_m ?: 'Lainnya') . ($skor_m !== '' ? ' (Skor: ' . $skor_m . ')' : '') . ($arah_m !== '' && $arah_m !== 'Tidak Tersedia' ? ' — Tren: ' . $arah_m : '');

                    // Padanan kegiatan ARKAS sesuai rumpun indikator Rapor Pendidikan SMK
                    if (strpos($kode_m, 'A.1') === 0) {
                        $arkas_base = 'Pengembangan Kegiatan Literasi dan Pengadaan Bahan Bacaan Siswa';
                        $uraian_base = 'Pengadaan buku bacaan/literasi, pelatihan guru literasi lintas mapel, dan pojok baca kelas';
                    } elseif (strpos($kode_m, 'A.2') === 0) {
                        $arkas_base = 'Peningkatan Kompetensi Numerasi & Pengadaan Media Pembelajaran Matematika/Sains';
                        $uraian_base = 'IHT numerasi kontekstual, modul latihan numerasi, alat peraga, dan klinik belajar siswa';
                    } elseif (strpos($kode_m, 'A.3') === 0) {
                        $arkas_base = 'Penguatan Pendidikan Karakter & Proyek Penguatan Profil Pelajar Pancasila (P5)';
                        $uraian_base = 'Pelaksanaan proyek P5, pembinaan karakter, kegiatan OSIS/ekstrakurikuler, dan sosialisasi anti-perundungan';
                    } elseif (strpos($kode_m, 'A.4') === 0 || strpos($kode_m, 'D.17') === 0) {
                        $arkas_base = 'Penguatan Link & Match DUDI, BKK, PKL, dan Sertifikasi Kompetensi (LSP/UKK)';
                        $uraian_base = 'Sinkronisasi kurikulum dengan industri, guru tamu DUDI, uji sertifikasi kompetensi, dan tracer study BKK';
                    } elseif (strpos($kode_m, 'C.') === 0) {
                        $arkas_base = 'Pengembangan Profesi Pendidik dan Tenaga Kependidikan (IHT/Workshop/Kombel)';
                        $uraian_base = 'Workshop peningkatan kompetensi guru/tendik, magang guru ke industri, dan penguatan Komunitas Belajar';
                    } elseif (strpos($kode_m, 'D.1') === 0 || strpos($kode_m, 'D.2') === 0 || strpos($kode_m, 'D.3') === 0) {
                        $arkas_base = 'Peningkatan Kualitas Pembelajaran, Supervisi Akademik & Refleksi Guru';
                        $uraian_base = 'Penyusunan modul ajar/ATP, supervisi kelas, pengadaan bahan praktik pembelajaran, dan refleksi Kombel';
                    } elseif (strpos($kode_m, 'D.4') === 0 || strpos($kode_m, 'D.6') === 0 || strpos($kode_m, 'D.8') === 0 || strpos($kode_m, 'D.10') === 0) {
                        $arkas_base = 'Penguatan Iklim Keamanan, Kebinekaan, Kesetaraan & Layanan BK/TPPK Sekolah';
                        $uraian_base = 'Sosialisasi pencegahan kekerasan (TPPK), pembinaan layanan BK, edukasi toleransi, dan sarana ramah siswa';
                    } elseif (strpos($kode_m, 'E.') === 0) {
                        $arkas_base = 'Optimalisasi Pengelolaan Sekolah, Partisipasi Warga & Digitalisasi Layanan';
                        $uraian_base = 'Rapat koordinasi komite/orang tua, penyusunan RKJM/RKT berbasis data, dan pemeliharaan sistem informasi sekolah';
                    } else {
                        $arkas_base = 'Program Peningkatan Mutu & Tata Kelola Satuan Pendidikan (' . $kode_m . ')';
                        $uraian_base = 'Pelaksanaan rapat koordinasi, pendampingan, bahan operasional kegiatan, dan evaluasi capaian indikator';
                    }

                    if ($kat_m === 'Kurang') {
                        $benahi_m = '[Prioritas Merah] Intervensi Perbaikan Mendesak: ' . $nama_m;
                        $arkas_m  = $arkas_base;
                        $uraian_m = 'Prioritas utama perbaikan capaian Kurang: ' . $uraian_base . '.';
                        $tw_val   = 'TW 1';
                    } elseif ($kat_m === 'Sedang') {
                        $benahi_m = '[Prioritas Kuning] Penguatan & Peningkatan: ' . $nama_m;
                        $arkas_m  = $arkas_base;
                        $uraian_m = 'Program percepatan capaian Sedang menuju Baik: ' . $uraian_base . '.';
                        $tw_val   = ($idx_tw % 2 === 0) ? 'TW 1' : 'TW 2';
                    } elseif ($kat_m === 'Baik') {
                        $benahi_m = '[Pemeliharaan Hijau] Keberlanjutan & Pengimbasan: ' . $nama_m;
                        $arkas_m  = 'Pemeliharaan Mutu & Pengimbasan — ' . $arkas_base;
                        $uraian_m = 'Menjaga keberlanjutan capaian Baik dan pengimbasan praktik baik: ' . $uraian_base . '.';
                        $tw_val   = ($idx_tw % 2 === 0) ? 'TW 3' : 'TW 4';
                    } else {
                        $benahi_m = '[Pemetaan] Penguatan Data & Program: ' . $nama_m;
                        $arkas_m  = $arkas_base;
                        $uraian_m = 'Pemetaan kondisi awal dan pendampingan program: ' . $uraian_base . '.';
                        $tw_val   = $tw_cycle[$idx_tw % 4];
                    }
                }

                if (!isset($tw_val)) {
                    $tw_val = ($kat_m === 'Kurang') ? 'TW 1' : (($kat_m === 'Sedang') ? 'TW 2' : $tw_cycle[$idx_tw % 4]);
                }
                $idx_tw++;

                $sumber_def = 'BOS Reguler';
                $vol_def = 1;
                $sat_def = 'Kegiatan';
                $harga_def = 0;
                $tot_def = 0;
                $pj_def = 'Wakasek Kurikulum';
                $st_def = 'draft';

                $stIns = $conn->prepare("
                    INSERT INTO kurikulum_rkas
                        (tahun_rapor, tahun_anggaran, kode_indikator, standar_snp, masalah_prioritas,
                         akar_masalah, kegiatan_benahi, kegiatan_arkas, uraian_belanja, sumber_dana,
                         volume, satuan, harga_satuan, total_anggaran, triwulan, penanggung_jawab, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if ($stIns) {
                    $stIns->bind_param('ssssssssssisiisss', $th_rapor, $th_agg, $kode_m, $snp_m, $masalah, $akar_m, $benahi_m, $arkas_m, $uraian_m, $sumber_def, $vol_def, $sat_def, $harga_def, $tot_def, $tw_val, $pj_def, $st_def);
                    if ($stIns->execute()) $inserted++;
                    $stIns->close();
                }
                unset($tw_val);
            }
            $stInd->close();
        }

        if ($inserted > 0) {
            $flash_msg = "Berhasil menyusun $inserted item Rencana RKAS untuk seluruh indikator Rapor Pendidikan Tahun $th_rapor (Merah/Kurang, Kuning/Sedang, Hijau/Baik, dan Lainnya). Silakan lengkapi volume & harga satuan.";
        } else {
            $flash_msg = "Seluruh indikator Rapor Pendidikan Tahun $th_rapor sudah masuk ke daftar Rencana RKAS (atau data Rapor Pendidikan belum diimport).";
            $flash_type = 'danger';
        }
    } elseif ($action === 'ubah_tahun_rapor') {
        $th_lama = trim((string)($_POST['tahun_lama'] ?? ''));
        $th_baru = trim((string)($_POST['tahun_baru'] ?? ''));
        $ret_tab = trim((string)($_POST['return_tab'] ?? 'rkas'));
        if (in_array($ret_tab, $allowed_tabs, true)) $active_tab = $ret_tab;

        if (preg_match('/^\d{4}$/', $th_lama) && preg_match('/^\d{4}$/', $th_baru) && $th_lama !== $th_baru) {
            $th_agg_baru = (string)((int)$th_baru + 1);
            // Jika tahun tujuan sudah punya data indikator, hapus data tahun lama agar tidak bentrok UNIQUE KEY
            $stCekNew = $conn->prepare("SELECT COUNT(*) AS c FROM kurikulum_rapor_pendidikan WHERE tahun_rapor = ?");
            $has_new = 0;
            if ($stCekNew) {
                $stCekNew->bind_param('s', $th_baru);
                $stCekNew->execute();
                $has_new = (int)($stCekNew->get_result()->fetch_assoc()['c'] ?? 0);
                $stCekNew->close();
            }

            if ($has_new > 0) {
                $st1 = $conn->prepare("DELETE FROM kurikulum_rapor_pendidikan WHERE tahun_rapor = ?");
                if ($st1) { $st1->bind_param('s', $th_lama); $st1->execute(); $st1->close(); }
                $st2 = $conn->prepare("DELETE FROM kurikulum_rapor_rekomendasi WHERE tahun_rapor = ?");
                if ($st2) { $st2->bind_param('s', $th_lama); $st2->execute(); $st2->close(); }
            } else {
                $st1 = $conn->prepare("UPDATE kurikulum_rapor_pendidikan SET tahun_rapor = ? WHERE tahun_rapor = ?");
                if ($st1) { $st1->bind_param('ss', $th_baru, $th_lama); $st1->execute(); $st1->close(); }
                $st2 = $conn->prepare("UPDATE kurikulum_rapor_rekomendasi SET tahun_rapor = ? WHERE tahun_rapor = ?");
                if ($st2) { $st2->bind_param('ss', $th_baru, $th_lama); $st2->execute(); $st2->close(); }
            }
            $st3 = $conn->prepare("UPDATE kurikulum_rkas SET tahun_rapor = ?, tahun_anggaran = ? WHERE tahun_rapor = ?");
            if ($st3) { $st3->bind_param('sss', $th_baru, $th_agg_baru, $th_lama); $st3->execute(); $st3->close(); }

            $_GET['rp_tahun'] = $th_baru;
            $flash_msg = "Data Rapor Pendidikan, Rekomendasi PBD, dan Rencana RKAS Tahun $th_lama berhasil diperbaiki menjadi Tahun $th_baru.";
        }
    }
}

