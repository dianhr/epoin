            <div class="kr-panel">
                <div class="kr-panel-head flex-wrap gap-2">
                    <div>
                        <h5 class="mb-0"><i class="bi bi-collection-fill text-success me-2"></i>Pengaturan Mapel per Tingkat Kelas (<?= count($tingkat_jurusan_groups) ?> Grup)</h5>
                        <div class="text-muted" style="font-size:12px;">Atur mata pelajaran &amp; urutan tampil rapor untuk setiap grup tingkat-jurusan (terhubung langsung dengan <code>mapel_tingkat_jurusan</code> &amp; <code>pages/data_pelajaran.php</code>).</div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <input type="search" id="cariGrupTingkat" class="form-control form-control-sm" style="width:220px;" placeholder="Cari grup (mis. XI-TEI, X-TKL)...">
                        <?php if ($is_admin): ?>
                            <a href="../../pages/data_pelajaran.php" target="_blank" class="btn btn-light border btn-sm fw-semibold rounded-pill px-3">
                                <i class="bi bi-box-arrow-up-right me-1"></i>Data Pelajaran
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="p-3 p-md-4">
                    <?php if (empty($tingkat_jurusan_groups)): ?>
                        <div class="text-center py-5 text-muted">
                            <i class="bi bi-collection fs-1 d-block mb-2 opacity-50"></i>
                            Belum ada grup tingkat-jurusan yang terdeteksi. Pastikan nama kelas berformat seperti <code>X-TKL1</code>, <code>XI-TEI1</code>, atau <code>XII-TOI1</code> dan sudah memiliki jurusan.
                        </div>
                    <?php else: ?>
                        <div class="accordion" id="krTingkatAccordion">
                            <?php $mtj_acc_idx = 0; ?>
                            <?php foreach ($tingkat_jurusan_groups as $group_key => $group): ?>
                                <?php
                                $selected_mapel_with_order = $mtj_selected_by_group[$group_key] ?? [];
                                $selected_ids = array_column($selected_mapel_with_order, 'id_mapel');

                                $terpilih_umum    = [];
                                $terpilih_jurusan = [];
                                $terpilih_pilihan = [];
                                foreach ($selected_mapel_with_order as $sm) {
                                    $k_sm = $kategori_by_id[(int)$sm['id_mapel']] ?? 'umum';
                                    if ($k_sm === 'jurusan') {
                                        $terpilih_jurusan[] = $sm;
                                    } elseif ($k_sm === 'pilihan') {
                                        $terpilih_pilihan[] = $sm;
                                    } else {
                                        $terpilih_umum[] = $sm;
                                    }
                                }
                                $is_open_acc = ($open_mtj_group !== '' && $open_mtj_group === $group_key);
                                $def_grup_mtj = [
                                    'umum'    => ['judul' => 'Mata Pelajaran Umum',    'icon' => 'bi-book-fill',      'warna' => 'text-primary', 'terpilih' => $terpilih_umum,    'semua' => $kat_semua_umum],
                                    'jurusan' => ['judul' => 'Mata Pelajaran Jurusan', 'icon' => 'bi-cpu-fill',       'warna' => 'text-success', 'terpilih' => $terpilih_jurusan, 'semua' => $kat_semua_jurusan],
                                    'pilihan' => ['judul' => 'Mata Pelajaran Pilihan', 'icon' => 'bi-star-fill',      'warna' => 'text-warning', 'terpilih' => $terpilih_pilihan, 'semua' => $kat_semua_pilihan],
                                ];
                                ?>
                                <div class="accordion-item mb-3 border rounded-3 overflow-hidden kr-mtj-acc-item" data-search="<?= htmlspecialchars(strtolower($group_key . ' ' . implode(' ', $group['kelas_list']))) ?>">
                                    <h2 class="accordion-header" id="krMtjHead<?= $mtj_acc_idx ?>">
                                        <button class="accordion-button <?= $is_open_acc ? '' : 'collapsed' ?> py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#krMtjCollapse<?= $mtj_acc_idx ?>" aria-expanded="<?= $is_open_acc ? 'true' : 'false' ?>" aria-controls="krMtjCollapse<?= $mtj_acc_idx ?>">
                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 w-100 pe-3">
                                                <div class="d-flex flex-wrap align-items-center gap-2">
                                                    <span class="fw-bold text-dark"><?= htmlspecialchars($group_key) ?></span>
                                                    <span class="badge bg-light text-secondary border" style="font-size:11.5px;">
                                                        Kelas: <?= htmlspecialchars(implode(', ', $group['kelas_list'])) ?>
                                                    </span>
                                                </div>
                                                <div class="d-flex flex-wrap align-items-center gap-1" style="font-size:11.5px;">
                                                    <span class="badge rounded-pill" style="background:#e3f2fd;color:#0d47a1;">Umum: <?= count($terpilih_umum) ?></span>
                                                    <span class="badge rounded-pill" style="background:#d4edda;color:#155724;">Jurusan: <?= count($terpilih_jurusan) ?></span>
                                                    <span class="badge rounded-pill" style="background:#fff3cd;color:#856404;">Pilihan: <?= count($terpilih_pilihan) ?></span>
                                                    <span class="badge rounded-pill bg-success text-white">Total: <?= count($terpilih_umum) + count($terpilih_jurusan) + count($terpilih_pilihan) ?></span>
                                                </div>
                                            </div>
                                        </button>
                                    </h2>
                                    <div id="krMtjCollapse<?= $mtj_acc_idx ?>" class="accordion-collapse collapse <?= $is_open_acc ? 'show' : '' ?>" aria-labelledby="krMtjHead<?= $mtj_acc_idx ?>" data-bs-parent="#krTingkatAccordion">
                                        <div class="accordion-body bg-light bg-opacity-50">
                                            <form method="POST" class="kr-mtj-form" data-group-key="<?= htmlspecialchars($group_key) ?>">
                                                <input type="hidden" name="action" value="simpan_mapel_tingkat">
                                                <input type="hidden" name="group_key" value="<?= htmlspecialchars($group_key) ?>">
                                                <input type="hidden" name="id_jurusan" value="<?= (int)$group['id_jurusan'] ?>">
                                                <input type="hidden" name="tingkat" value="<?= htmlspecialchars($group['tingkat']) ?>">

                                                <?php foreach ($def_grup_mtj as $kat_k => $g_mtj): ?>
                                                <div class="card mb-3 border">
                                                    <div class="card-header bg-white py-2">
                                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                            <h6 class="<?= $g_mtj['warna'] ?> fw-bold mb-0 small">
                                                                <i class="bi <?= $g_mtj['icon'] ?> me-1"></i><?= $g_mtj['judul'] ?>
                                                            </h6>
                                                            <div class="d-flex gap-2">
                                                                <select class="form-select form-select-sm mapel-add" style="max-width:290px;" data-kategori="<?= $kat_k ?>">
                                                                    <option value="">+ Pilih mapel untuk ditambahkan…</option>
                                                                    <?php foreach ($g_mtj['semua'] as $mk):
                                                                        $sudah = in_array((int)$mk['id_mapel'], $selected_ids, true); ?>
                                                                    <option value="<?= (int)$mk['id_mapel'] ?>" data-name="<?= htmlspecialchars($mk['nama_mapel']) ?>" <?= $sudah ? 'disabled' : '' ?>>
                                                                        <?= htmlspecialchars($mk['nama_mapel']) ?><?= $sudah ? ' (sudah dipakai)' : '' ?>
                                                                    </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="button" class="btn btn-sm btn-outline-success add-mapel-btn">
                                                                    <i class="bi bi-plus-lg"></i> Tambah
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="card-body py-2">
                                                        <ul class="list-group list-group-flush mapel-urutan" data-kategori="<?= $kat_k ?>">
                                                            <?php if (empty($g_mtj['terpilih'])): ?>
                                                            <li class="list-group-item text-muted small placeholder">Belum ada mapel pada grup ini. Gunakan dropdown "Tambah" di atas.</li>
                                                            <?php else: foreach ($g_mtj['terpilih'] as $mk): ?>
                                                            <li class="list-group-item px-2 py-1 mapel-row" data-id="<?= (int)$mk['id_mapel'] ?>">
                                                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                                                    <span class="no-mapel fw-bold small text-secondary" style="min-width:30px;"></span>
                                                                    <input type="hidden" name="mapel_ids[]" value="<?= (int)$mk['id_mapel'] ?>" class="mapel-order-input">
                                                                    <select class="form-select form-select-sm mapel-swap" style="max-width:360px;" data-kategori="<?= $kat_k ?>">
                                                                        <?php foreach ($g_mtj['semua'] as $mk2):
                                                                            $used_ = in_array((int)$mk2['id_mapel'], $selected_ids, true) && (int)$mk2['id_mapel'] !== (int)$mk['id_mapel']; ?>
                                                                        <option value="<?= (int)$mk2['id_mapel'] ?>" <?= (int)$mk2['id_mapel'] === (int)$mk['id_mapel'] ? 'selected' : '' ?> <?= $used_ ? 'disabled' : '' ?>>
                                                                            <?= htmlspecialchars($mk2['nama_mapel']) ?>
                                                                        </option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                    <div class="btn-group btn-group-sm" role="group">
                                                                        <button type="button" class="btn btn-outline-secondary move-up-mapel" title="Geser ke atas"><i class="bi bi-arrow-up"></i></button>
                                                                        <button type="button" class="btn btn-outline-secondary move-down-mapel" title="Geser ke bawah"><i class="bi bi-arrow-down"></i></button>
                                                                    </div>
                                                                    <button type="button" class="btn btn-sm btn-outline-danger remove-mapel" data-id="<?= (int)$mk['id_mapel'] ?>">
                                                                        <i class="bi bi-x-lg"></i> Hapus
                                                                    </button>
                                                                </div>
                                                            </li>
                                                            <?php endforeach; endif; ?>
                                                        </ul>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>

                                                <div class="d-flex justify-content-end">
                                                    <button type="submit" class="btn btn-success btn-sm fw-bold rounded-pill px-4 py-2">
                                                        <i class="bi bi-save me-1"></i>Simpan Pengaturan &amp; Urutan (<?= htmlspecialchars($group_key) ?>)
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php $mtj_acc_idx++; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
