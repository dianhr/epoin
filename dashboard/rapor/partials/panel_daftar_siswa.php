        <div class="rapor-card">
            <div class="rapor-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="fw-bold mb-0"><i class="bi bi-list-ul text-primary me-2"></i>Daftar Siswa &mdash; <?= htmlspecialchars($nama_kelas_terpilih) ?></h5>
                    <div class="small text-muted">Atur absensi (S/I/A) lalu simpan sekaligus, atau cetak dokumen rapor per siswa.</div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="cetak_semua_rapor.php?<?= htmlspecialchars(http_build_query([
                        'tahun_pelajaran' => $selected_tahun,
                        'semester'        => $selected_semester,
                        'kelas'           => $selected_kelas,
                    ])) ?>" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold" target="_blank">
                        <i class="bi bi-printer-fill me-1"></i>Cetak Semua Rapor
                    </a>
                    <a href="cetak_semua_biodata.php?<?= htmlspecialchars(http_build_query([
                        'tahun_pelajaran' => $selected_tahun,
                        'semester'        => $selected_semester,
                        'kelas'           => $selected_kelas,
                    ])) ?>" class="btn btn-outline-warning text-dark btn-sm rounded-pill px-3 fw-semibold" target="_blank">
                        <i class="bi bi-person-vcard me-1"></i>Cetak Semua Biodata
                    </a>
                </div>
            </div>

            <div class="p-3 p-md-4">
                <!-- Toolbar filter mapel + cari siswa -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3 pb-3 border-bottom">
                    <?php if (!empty($mapel_list)): ?>
                    <form method="GET" class="d-flex flex-wrap align-items-center gap-2 flex-grow-1">
                        <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($selected_tahun) ?>">
                        <input type="hidden" name="semester" value="<?= (int) $selected_semester ?>">
                    <input type="hidden" name="semester_aktual" value="<?= (int) $semester_aktual ?>">
                        <input type="hidden" name="kelas" value="<?= (int) $selected_kelas ?>">
                        <input type="hidden" name="tampil" value="1">
                        <label class="small fw-bold text-secondary mb-0 text-nowrap">
                            <i class="bi bi-sliders2 me-1 text-primary"></i>Capaian Mapel:
                        </label>
                        <select name="id_mapel" class="form-select form-select-sm rounded-3" style="max-width:340px;" onchange="this.form.submit()">
                            <option value="">-- Pilih Mata Pelajaran --</option>
                            <?php foreach ($mapel_list as $mapel):
                                $punya_capaian = isset($capaian_mapel[$mapel['id_mapel']]);
                            ?>
                            <option value="<?= (int) $mapel['id_mapel'] ?>" <?= $selected_id_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($mapel['nama_mapel']) ?><?= $punya_capaian ? '' : ' (belum ada capaian)' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($selected_id_mapel > 0): ?>
                        <a href="index.php?<?= htmlspecialchars(http_build_query([
                            'tahun_pelajaran' => $selected_tahun,
                            'semester'        => $selected_semester,
                            'kelas'           => $selected_kelas,
                            'tampil'          => 1,
                        ])) ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Reset</a>
                        <?php endif; ?>
                    </form>
                    <?php else: ?>
                    <div class="alert alert-warning py-2 px-3 mb-0 small flex-grow-1 rounded-3">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        <strong>Peringatan:</strong> Belum ada mata pelajaran yang di-mapping untuk kelas ini. Silakan mapping di <a href="../../pages/data_pelajaran.php" target="_blank" class="fw-semibold">Data Pelajaran</a>.
                    </div>
                    <?php endif; ?>

                    <div class="input-group input-group-sm" style="max-width:250px;">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                        <input type="search" id="cariSiswaRapor" class="form-control border-start-0" placeholder="Cari nama / NIS siswa...">
                    </div>
                </div>

                <!-- SATU form POST untuk seluruh tabel (name array per baris) -->
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="tahun_pelajaran" value="<?= htmlspecialchars($selected_tahun) ?>">
                    <input type="hidden" name="semester" value="<?= (int) $selected_semester ?>">
                    <input type="hidden" name="semester_aktual" value="<?= (int) $semester_aktual ?>">
                    <input type="hidden" name="kelas" value="<?= (int) $selected_kelas ?>">
                    <input type="hidden" name="id_mapel" value="<?= (int) $selected_id_mapel ?>">

                    <?php
                    $rapor_inactive_map = siswa_status_inactive_by_kelas($conn, $selected_kelas);
                    echo siswa_status_banner_html($rapor_inactive_map);
                    ?>
                    <div class="table-responsive">
                        <table class="table rapor-table align-middle mb-0" id="tabelSiswaRapor">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width:44px;">No</th>
                                    <th style="min-width:190px;">Nama Siswa</th>
                                    <th class="text-center" style="width:66px;">Sakit<div class="fw-normal text-muted" style="font-size:0.65rem;">(hari)</div></th>
                                    <th class="text-center" style="width:66px;">Izin<div class="fw-normal text-muted" style="font-size:0.65rem;">(hari)</div></th>
                                    <th class="text-center" style="width:66px;">Alfa<div class="fw-normal text-muted" style="font-size:0.65rem;">(hari)</div></th>
                                    <th style="min-width:220px;">
                                        Capaian Kompetensi
                                        <?php if (!empty($filtered_mapel_list)): ?>
                                        <div class="fw-normal text-primary text-none" style="font-size:0.72rem; text-transform:none;"><?= htmlspecialchars($filtered_mapel_list[0]['nama_mapel']) ?></div>
                                        <?php endif; ?>
                                    </th>
                                    <th class="text-center" style="width:80px;">Nilai</th>
                                    <th style="min-width:300px;">Cetak Dokumen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($siswa_list)): ?>
                                    <?php $no = 1; foreach ($siswa_list as $siswa):
                                        $id_siswa  = (int) $siswa['id_siswa'];
                                        $siswa_nis = $siswa['nis'] ?? '';
                                        $absensi   = isset($absensi_list[$id_siswa]) ? $absensi_list[$id_siswa] : ['sakit' => 0, 'izin' => 0, 'alfa' => 0];
                                        $qBase = [
                                            'id_siswa'        => $id_siswa,
                                            'tahun_pelajaran' => $selected_tahun,
                                            'semester'        => $selected_semester,
                                            'kelas'           => $selected_kelas,
                                        ];
                                    ?>
                                    <?php
                                        $inactRapor = $rapor_inactive_map[$id_siswa] ?? null;
                                    ?>
                                    <tr class="row-siswa-rapor <?= $inactRapor ? 'table-danger bg-opacity-10' : '' ?>">
                                        <td class="text-center text-muted small"><?= $no++ ?></td>
                                        <td>
                                            <div class="fw-semibold text-dark">
                                                <?= htmlspecialchars($siswa['nama_siswa']) ?>
                                                <?php if ($inactRapor): ?>
                                                    <div><?= siswa_status_badge_html($inactRapor['keterangan']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($siswa_nis !== ''): ?>
                                                <div class="text-muted" style="font-size:0.74rem;">NIS: <?= htmlspecialchars($siswa_nis) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <?php
                                            $jml_s = (int)$absensi['sakit'];
                                            $jml_i = (int)$absensi['izin'];
                                            $jml_a = (int)$absensi['alfa'];
                                            $cls_s = $jml_s > 0 ? 'bg-warning-subtle text-warning-emphasis border border-warning' : 'bg-light text-muted border';
                                            $cls_i = $jml_i > 0 ? 'bg-info-subtle text-info-emphasis border border-info' : 'bg-light text-muted border';
                                            $cls_a = $jml_a > 0 ? 'bg-danger-subtle text-danger border border-danger' : 'bg-light text-muted border';
                                        ?>
                                        <td class="text-center">
                                            <button type="button" class="badge rounded-pill <?= $cls_s ?> px-3 py-2 fw-bold" style="cursor:pointer;font-size:0.82rem;" title="Klik untuk melihat rincian tanggal Sakit"
                                                data-id-siswa="<?= $id_siswa ?>"
                                                data-nama="<?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="sakit"
                                                onclick="lihatDetailAbsenRapor(this)">
                                                <?= $jml_s ?>
                                            </button>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="badge rounded-pill <?= $cls_i ?> px-3 py-2 fw-bold" style="cursor:pointer;font-size:0.82rem;" title="Klik untuk melihat rincian tanggal Izin"
                                                data-id-siswa="<?= $id_siswa ?>"
                                                data-nama="<?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="izin"
                                                onclick="lihatDetailAbsenRapor(this)">
                                                <?= $jml_i ?>
                                            </button>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="badge rounded-pill <?= $cls_a ?> px-3 py-2 fw-bold" style="cursor:pointer;font-size:0.82rem;" title="Klik untuk melihat rincian tanggal Alfa"
                                                data-id-siswa="<?= $id_siswa ?>"
                                                data-nama="<?= htmlspecialchars($siswa['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="alfa"
                                                onclick="lihatDetailAbsenRapor(this)">
                                                <?= $jml_a ?>
                                            </button>
                                        </td>
                                        <td>
                                            <?php if (!empty($filtered_mapel_list)):
                                                  foreach ($filtered_mapel_list as $mapel):
                                                      if ($mapel['id_mapel'] == $selected_id_mapel && isset($nilai_siswa[$id_siswa])):
                                                          $nilai_siswa_mapel = $nilai_siswa[$id_siswa];
                                                          $teks_capaian = isset($capaian_mapel[$mapel['id_mapel']])
                                                              ? format_capaian_text($capaian_mapel[$mapel['id_mapel']], $nilai_siswa_mapel)
                                                              : '';
                                                          if ($teks_capaian !== ''): ?>
                                                              <div class="small text-secondary lh-sm"><?= $teks_capaian ?></div>
                                                          <?php else: ?>
                                                              <span class="small text-muted fst-italic">Belum ada data capaian</span>
                                                          <?php endif;
                                                      else: ?>
                                                          <span class="small text-muted">-</span>
                                                      <?php endif;
                                                  endforeach;
                                              else: ?>
                                                  <span class="small text-muted fst-italic">Pilih mapel pada filter di atas.</span>
                                              <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if (!empty($filtered_mapel_list) && isset($nilai_siswa[$id_siswa])):
                                                $nv = (float)$nilai_siswa[$id_siswa];
                                                $nvCls = $nv >= 85 ? 'bg-success-subtle text-success' : ($nv >= 75 ? 'bg-primary-subtle text-primary' : 'bg-danger-subtle text-danger');
                                            ?>
                                                <span class="badge <?= $nvCls ?> rounded-pill px-2 py-1 fw-bold" style="font-size:0.82rem;"><?= number_format($nv, 2) ?></span>
                                            <?php else: ?>
                                                <span class="small text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-wrap gap-1">
                                                <a href="cetak.php?<?= htmlspecialchars(http_build_query($qBase)) ?>" class="btn-doc btn-doc-rapor" target="_blank" title="Cetak Rapor Akhir Semester">
                                                    <i class="bi bi-file-earmark-text"></i>Rapor
                                                </a>
                                                <a href="cetak.php?<?= htmlspecialchars(http_build_query(array_merge($qBase, ['jenis_rapor' => 'tengah_semester']))) ?>" class="btn-doc btn-doc-sts" target="_blank" title="Cetak Rapor Tengah Semester">
                                                    <i class="bi bi-file-earmark-bar-graph"></i>STS
                                                </a>
                                                <a href="cetak_biodata.php?<?= htmlspecialchars(http_build_query($qBase)) ?>" class="btn-doc btn-doc-bio" target="_blank" title="Cetak Biodata Siswa">
                                                    <i class="bi bi-person-vcard"></i>Biodata
                                                </a>
                                                <a href="cetak_cover.php?<?= htmlspecialchars(http_build_query($qBase)) ?>" class="btn-doc btn-doc-cover" target="_blank" title="Cetak Cover Rapor">
                                                    <i class="bi bi-book"></i>Cover
                                                </a>
                                                <a href="cetak_pkl.php?<?= htmlspecialchars(http_build_query($qBase)) ?>" class="btn-doc btn-doc-pkl" target="_blank" title="Cetak Rapor PKL">
                                                    <i class="bi bi-briefcase"></i>PKL
                                                </a>
                                                <a href="../../pages/leger/cetak_transkrip.php?<?= htmlspecialchars(http_build_query(['nis' => $siswa_nis, 'tahun' => $selected_tahun])) ?>" class="btn-doc btn-doc-leger" target="_blank" title="Cetak Transkrip Nilai">
                                                    <i class="bi bi-award"></i>Transkrip
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="<?= (int) $jumlah_kolom_total ?>" class="text-center text-muted py-4">Tidak ada siswa yang ditemukan untuk kelas yang dipilih.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (!empty($siswa_list)): ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-3 border-top">
                        <div class="small text-muted">
                            <i class="bi bi-info-circle text-primary me-1"></i>Data kehadiran (Sakit/Izin/Alfa) disinkronkan otomatis dari presensi harian. <strong>Klik badge angka</strong> untuk melihat rincian tanggal ketidakhadiran siswa.
                        </div>
                    </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
