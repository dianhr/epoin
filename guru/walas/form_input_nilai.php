            <!-- FORM INPUT NILAI -->
            <?php if ($mode === 'matriks'): ?>
            <form method="post" action="input_nilai_walas.php?mode=matriks&tahun_pelajaran=<?= urlencode($selected_tahun) ?>" id="matrixForm" onsubmit="return prepareMatrixSubmit()">
                <input type="hidden" name="mode" value="matriks">
                <input type="hidden" name="tahun_pelajaran" value="<?= inw_h($selected_tahun) ?>">
                <input type="hidden" name="matrix_json" id="matrixJson" value="[]">

                <div class="inw-card">
                    <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2 bg-light">
                        <div>
                            <h6 class="mb-0 fw-bold text-dark">
                                <i class="fas fa-th text-primary me-2"></i>Matriks Leger Nilai &mdash; Kelas <?= inw_h($nama_kelas) ?> (TP <?= inw_h($selected_tahun) ?>)
                            </h6>
                            <div class="small text-muted">
                                <?= count($siswa_list) ?> siswa &times; <?= count($mapel_list) ?> mapel &times; 6 semester &bull; Geser ke kanan untuk melihat seluruh mapel.
                            </div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3 py-2" id="dirtyBadge">
                                0 perubahan
                            </span>
                            <button type="submit" name="simpan_nilai" value="1" class="btn btn-primary btn-sm fw-bold px-4">
                                <i class="fas fa-save me-1"></i> Simpan Perubahan Matriks
                            </button>
                        </div>
                    </div>

                    <div class="matriks-wrap">
                        <?php if (empty($siswa_list) || empty($mapel_list)): ?>
                            <div class="text-center text-muted py-5">Data siswa atau mata pelajaran belum tersedia untuk kelas ini.</div>
                        <?php else: ?>
                        <table class="matriks-table" id="matrixTable">
                            <thead>
                                <tr>
                                    <th rowspan="2" class="col-sticky-no">No</th>
                                    <th rowspan="2" class="col-sticky-nama">Nama Siswa</th>
                                    <?php foreach ($mapel_list as $mIdx => $mp):
                                        $mhCls = ($mIdx % 2 === 0) ? 'mapel-head-a' : 'mapel-head-b';
                                    ?>
                                    <th colspan="6" class="text-center mapel-group-th mapel-sep <?= $mhCls ?>" data-mid="<?= (int)$mp['id_mapel'] ?>">
                                        <?= inw_h($mp['nama_mapel']) ?>
                                    </th>
                                    <?php endforeach; ?>
                                </tr>
                                <tr>
                                    <?php foreach ($mapel_list as $mp): ?>
                                        <?php foreach ($semester_list as $sm): ?>
                                        <th class="sem-col sem-col-<?= $sm ?> <?= $sm === '6' ? 'mapel-sep' : '' ?>">S<?= $sm ?></th>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = 1; foreach ($siswa_list as $sw):
                                    $sid = (int)$sw['id_siswa'];
                                    $hay = strtolower(($sw['nama_siswa'] ?? '') . ' ' . ($sw['nis'] ?? ''));
                                ?>
                                <tr class="mx-siswa-row" data-search="<?= inw_h($hay) ?>">
                                    <td class="col-sticky-no text-muted"><?= $no++ ?></td>
                                    <td class="col-sticky-nama">
                                        <div class="fw-semibold text-truncate" title="<?= inw_h($sw['nama_siswa']) ?>"><?= inw_h($sw['nama_siswa']) ?></div>
                                        <div style="font-size:11px;" class="text-muted"><?= inw_h($sw['nis'] ?: '-') ?></div>
                                    </td>
                                    <?php foreach ($mapel_list as $mp):
                                        $mid = (int)$mp['id_mapel'];
                                        foreach ($semester_list as $sm):
                                            $v = $existing_nilai[$sid][$mid][$sm] ?? '';
                                            $hasV = ($v !== '' && $v !== null);
                                            $cls = $hasV ? ((int)$v < 75 ? 'is-low' : 'is-ok') : '';
                                    ?>
                                    <td class="text-center sem-col sem-col-<?= $sm ?> <?= $sm === '6' ? 'mapel-sep' : '' ?>">
                                        <input type="number"
                                               class="mx-input <?= $cls ?>"
                                               min="0" max="100" step="1"
                                               data-s="<?= $sid ?>"
                                               data-m="<?= $mid ?>"
                                               data-sm="<?= $sm ?>"
                                               data-orig="<?= $hasV ? (int)$v : '' ?>"
                                               value="<?= $hasV ? (int)$v : '' ?>">
                                    </td>
                                    <?php endforeach; endforeach; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>
                    </div>

                    <div class="p-3 bg-light border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small text-muted">
                            <i class="fas fa-keyboard me-1"></i> Tekan <strong>Enter</strong> untuk turun ke siswa berikutnya di kolom mapel &amp; semester yang sama. Sel berubah ditandai kuning.
                        </div>
                        <button type="submit" name="simpan_nilai" value="1" class="btn btn-primary fw-bold px-4">
                            <i class="fas fa-save me-1"></i> Simpan Perubahan Matriks
                        </button>
                    </div>
                </div>
            </form>
            <?php else: ?>
            <form method="post" action="input_nilai_walas.php?mode=<?= urlencode($mode) ?>&semester=<?= urlencode($selected_semester) ?>&tahun_pelajaran=<?= urlencode($selected_tahun) ?>&<?= $mode === 'per_mapel' ? 'mapel=' . $selected_mapel : 'siswa=' . $selected_siswa ?>">
                <input type="hidden" name="mode" value="<?= inw_h($mode) ?>">
                <input type="hidden" name="semester" value="<?= inw_h($selected_semester) ?>">
                <input type="hidden" name="tahun_pelajaran" value="<?= inw_h($selected_tahun) ?>">
                <?php if ($mode === 'per_mapel'): ?>
                    <input type="hidden" name="id_mapel" value="<?= $selected_mapel ?>">
                <?php else: ?>
                    <input type="hidden" name="id_siswa" value="<?= $selected_siswa ?>">
                <?php endif; ?>

                <div class="inw-card">
                    <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2 bg-light">
                        <div>
                            <?php if ($mode === 'per_mapel'): ?>
                                <h6 class="mb-0 fw-bold text-dark">
                                    <i class="fas fa-book text-primary me-2"></i><?= inw_h($valid_mapel_ids[$selected_mapel] ?? '-') ?>
                                </h6>
                                <div class="small text-muted">Input nilai seluruh siswa kelas <?= inw_h($nama_kelas) ?> &bull; Semester <?= inw_h($selected_semester) ?> (<?= inw_h($selected_tahun) ?>)</div>
                            <?php else: ?>
                                <h6 class="mb-0 fw-bold text-dark">
                                    <i class="fas fa-user-graduate text-primary me-2"></i><?= inw_h($valid_siswa_ids[$selected_siswa] ?? '-') ?>
                                </h6>
                                <div class="small text-muted">Input nilai banyak mata pelajaran sekaligus &bull; Semester <?= inw_h($selected_semester) ?> (<?= inw_h($selected_tahun) ?>)</div>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="input-group input-group-sm" style="width:205px;">
                                <input type="number" id="massFillVal" class="form-control" min="0" max="100" placeholder="Isi kosong dgn...">
                                <button type="button" class="btn btn-outline-secondary" onclick="fillEmptyInputs()" title="Isi semua kolom yang masih kosong">Isi Kosong</button>
                            </div>
                            <?php if ($mode === 'per_siswa' && $selected_siswa > 0): ?>
                            <button type="button" id="btnResetNilaiSem" class="btn btn-outline-danger btn-sm fw-semibold px-3"
                                    data-bs-toggle="modal" data-bs-target="#modalConfirmResetNilai"
                                    <?= ($inw_is_locked || $stat_terisi <= 0) ? 'disabled' : '' ?>
                                    title="Hapus seluruh nilai siswa ini khusus pada Semester <?= inw_h($selected_semester) ?>">
                                <i class="fas fa-trash-restore me-1"></i> Reset Sem <?= inw_h($selected_semester) ?>
                            </button>
                            <?php endif; ?>
                            <button type="submit" name="simpan_nilai" value="1" class="btn btn-primary btn-sm fw-bold px-3">
                                <i class="fas fa-save me-1"></i> Simpan Nilai
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <?php if ($mode === 'per_mapel'): ?>
                        <table class="table table-hover inw-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width:55px;">No</th>
                                    <th style="width:130px;">NIS</th>
                                    <th>Nama Siswa</th>
                                    <th class="text-center" style="width:150px;">Nilai Sem <?= inw_h($selected_semester) ?></th>
                                    <th class="text-center" style="width:120px;">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($siswa_list)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada siswa terdaftar pada kelas ini.</td></tr>
                            <?php else: ?>
                                <?php $no = 1;
                                    if (!isset($inw_inactive_map)) $inw_inactive_map = siswa_status_inactive_by_kelas($conn, $id_kelas);
                                    foreach ($siswa_list as $sw):
                                    $sid = (int)$sw['id_siswa'];
                                    $val = $existing_nilai[$sid][$selected_mapel][$selected_semester] ?? '';
                                    $hasVal = ($val !== '' && $val !== null);
                                    $cls = $hasVal ? ((int)$val < 75 ? 'is-low' : 'is-ok') : '';
                                    $inactInfo = $inw_inactive_map[$sid] ?? null;
                                ?>
                                <tr class="<?= $inactInfo ? 'table-danger bg-opacity-10' : '' ?>">
                                    <td class="text-muted"><?= $no++ ?></td>
                                    <td class="small text-muted"><?= inw_h($sw['nis'] ?: '-') ?></td>
                                    <td class="fw-semibold">
                                        <?= inw_h($sw['nama_siswa']) ?>
                                        <?php if ($inactInfo): ?>
                                            <div><?= siswa_status_badge_html($inactInfo['keterangan']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <input type="number"
                                               name="nilai[<?= $sid ?>]"
                                               class="form-control form-control-sm mx-auto nilai-input <?= $cls ?>"
                                               min="0" max="100" step="1"
                                               placeholder="-"
                                               value="<?= $hasVal ? (int)$val : '' ?>">
                                    </td>
                                    <td class="text-center">
                                        <?php if ($hasVal): ?>
                                            <span class="badge bg-success-subtle text-success rounded-pill px-2">Tersimpan</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border rounded-pill px-2">Kosong</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <table class="table table-hover inw-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width:55px;">No</th>
                                    <th>Mata Pelajaran</th>
                                    <th class="text-center" style="width:150px;">Nilai Sem <?= inw_h($selected_semester) ?></th>
                                    <th class="text-center d-none d-md-table-cell">Nilai Semester Lain</th>
                                    <th class="text-center" style="width:120px;">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($mapel_list)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada mata pelajaran terkonfigurasi untuk kelas ini.</td></tr>
                            <?php else: ?>
                                <?php $no = 1; foreach ($mapel_list as $mp):
                                    $mid = (int)$mp['id_mapel'];
                                    $val = $existing_nilai[$selected_siswa][$mid][$selected_semester] ?? '';
                                    $hasVal = ($val !== '' && $val !== null);
                                    $cls = $hasVal ? ((int)$val < 75 ? 'is-low' : 'is-ok') : '';

                                    $otherSems = [];
                                    foreach ($semester_list as $sm) {
                                        if ($sm === $selected_semester) continue;
                                        $ov = $existing_nilai[$selected_siswa][$mid][$sm] ?? null;
                                        if ($ov !== null && $ov !== '') {
                                            $otherSems[] = 'S' . $sm . ':' . (int)$ov;
                                        }
                                    }
                                ?>
                                <tr>
                                    <td class="text-muted"><?= $no++ ?></td>
                                    <td class="fw-semibold"><?= inw_h($mp['nama_mapel']) ?></td>
                                    <td class="text-center">
                                        <input type="hidden" name="orig_nilai[<?= $mid ?>]" value="<?= $hasVal ? (int)$val : '' ?>">
                                        <input type="number"
                                               name="nilai[<?= $mid ?>]"
                                               class="form-control form-control-sm mx-auto nilai-input <?= $cls ?>"
                                               min="0" max="100" step="1"
                                               placeholder="-"
                                               value="<?= $hasVal ? (int)$val : '' ?>">
                                    </td>
                                    <td class="text-center small text-muted d-none d-md-table-cell">
                                        <?= !empty($otherSems) ? inw_h(implode(' | ', $otherSems)) : '-' ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($hasVal): ?>
                                            <span class="badge bg-success-subtle text-success rounded-pill px-2">Tersimpan</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border rounded-pill px-2">Kosong</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>
                    </div>

                    <div class="p-3 bg-light border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small text-muted">
                            <i class="fas fa-info-circle me-1"></i> Nilai valid: <strong>0 &ndash; 100</strong>.
                            <?php if ($mode === 'per_siswa'): ?>
                                Mengosongkan kolom nilai yang sudah tersimpan lalu klik <strong>Simpan</strong> akan menghapus nilai mapel tersebut, atau gunakan <strong>Reset Sem <?= inw_h($selected_semester) ?></strong> untuk mereset seluruh mapel di semester ini.
                            <?php else: ?>
                                Kolom kosong tidak akan menimpa nilai yang sudah tersimpan.
                            <?php endif; ?>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" name="simpan_nilai" value="1" class="btn btn-primary fw-bold px-4">
                                <i class="fas fa-save me-1"></i> Simpan Semua Nilai
                            </button>
                            <?php if ($mode === 'per_siswa' && $next_siswa_id > 0): ?>
                            <button type="submit" name="simpan_nilai" value="1" onclick="this.form.insertAdjacentHTML('beforeend','<input type=hidden name=simpan_lanjut value=1>')" class="btn btn-success fw-bold px-4">
                                <i class="fas fa-forward me-1"></i> Simpan &amp; Siswa Berikutnya
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </form>

            <?php if ($mode === 'per_siswa' && $selected_siswa > 0): ?>
            <!-- Modal Konfirmasi Reset Nilai Semester -->
            <div class="modal fade" id="modalConfirmResetNilai" tabindex="-1" aria-labelledby="modalConfirmResetNilaiLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                        <form method="post" action="input_nilai_walas.php?mode=per_siswa&semester=<?= urlencode($selected_semester) ?>&tahun_pelajaran=<?= urlencode($selected_tahun) ?>&siswa=<?= $selected_siswa ?>">
                            <input type="hidden" name="mode" value="per_siswa">
                            <input type="hidden" name="semester" value="<?= inw_h($selected_semester) ?>">
                            <input type="hidden" name="tahun_pelajaran" value="<?= inw_h($selected_tahun) ?>">
                            <input type="hidden" name="id_siswa" value="<?= $selected_siswa ?>">
                            <div class="modal-header bg-danger text-white">
                                <h6 class="modal-title fw-bold" id="modalConfirmResetNilaiLabel">
                                    <i class="fas fa-exclamation-triangle me-2"></i>Konfirmasi Reset Nilai Semester <?= inw_h($selected_semester) ?>
                                </h6>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                            </div>
                            <div class="modal-body">
                                <p class="small mb-2">Anda akan menghapus seluruh nilai tersimpan untuk:</p>
                                <div class="p-3 rounded-3 bg-light border small mb-3">
                                    <div><span class="text-muted">Siswa:</span> <strong class="text-dark"><?= inw_h($valid_siswa_ids[$selected_siswa] ?? '-') ?></strong></div>
                                    <div><span class="text-muted">Kelas:</span> <strong><?= inw_h($nama_kelas) ?></strong></div>
                                    <div><span class="text-muted">Target Reset:</span> <strong class="text-danger">Semester <?= inw_h($selected_semester) ?> (TP <?= inw_h($selected_tahun) ?>)</strong></div>
                                    <div><span class="text-muted">Jumlah Nilai Terisi:</span> <strong><?= $stat_terisi ?> mata pelajaran</strong></div>
                                </div>
                                <div class="alert alert-warning py-2 px-3 small mb-0">
                                    <i class="fas fa-info-circle me-1"></i>Hanya nilai pada <strong>Semester <?= inw_h($selected_semester) ?></strong> yang akan dihapus permanen. Nilai pada semester lain tidak akan terpengaruh.
                                </div>
                            </div>
                            <div class="modal-footer bg-light">
                                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" name="reset_nilai_semester" value="1" class="btn btn-sm btn-danger rounded-pill px-4 fw-bold">
                                    <i class="fas fa-trash-alt me-1"></i>Ya, Reset Nilai Sem <?= inw_h($selected_semester) ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <?php endif; ?>
