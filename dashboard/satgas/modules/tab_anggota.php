<?php
/**
 * Modul Tab: Kelola Anggota Satgas (Khusus Admin / BK / Kesiswaan) — Satgas SPA
 */
if (!$is_manager) {
    echo '<div class="alert alert-warning rounded-4">Halaman ini khusus untuk Admin, BK, atau Kesiswaan.</div>';
    return;
}
?>
<div class="sg-tab-view" data-tab="anggota"
     data-hari-ini="<?= (int)$kpi_hari_ini ?>"
     data-total="<?= (int)$kpi_total ?>"
     data-menunggu="<?= (int)$kpi_menunggu ?>"
     data-anggota="<?= (int)$kpi_anggota_aktif ?>">

    <div class="row g-3">
        <!-- Form Tambah Anggota -->
        <div class="col-12 col-lg-5">
            <div class="sg-card h-100">
                <div class="sg-card-header">
                    <h5 class="mb-0 fw-bold fs-6"><i class="bi bi-person-plus-fill text-success me-2"></i>Tambah Anggota Satgas</h5>
                    <small class="text-muted">Menu Satgas otomatis aktif di akun siswa terpilih.</small>
                </div>
                <div class="sg-card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Cari Siswa</label>
                        <select id="filterKelasAnggota" class="form-select form-select-sm mb-2">
                            <option value="0">Semua Kelas</option>
                            <?php foreach ($daftar_kelas as $k): ?>
                                <option value="<?= (int)$k['id_kelas'] ?>"><?= sg_h($k['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="input-group input-group-sm">
                            <input type="search" id="cariAnggotaInput" class="form-control" placeholder="Ketik nama atau NIS siswa...">
                            <button type="button" class="btn btn-emerald" onclick="sgApp.cariSiswa('anggota')"><i class="bi bi-search"></i></button>
                        </div>
                        <div id="hasilAnggotaBox" class="sg-result-box d-none mt-2"></div>
                    </div>

                    <form id="formTambahAnggota">
                        <input type="hidden" name="action" value="tambah_anggota">
                        <input type="hidden" name="csrf_token" value="<?= sg_h($sg_csrf_token) ?>">
                        <input type="hidden" name="id_siswa_satgas" id="id_siswa_satgas">
                        <div id="selectedAnggotaBadge" class="alert alert-success py-2 px-3 small rounded-3 d-none"></div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold">Jabatan Satgas</label>
                            <select name="jabatan" class="form-select form-select-sm">
                                <option value="Anggota Satgas">Anggota Satgas</option>
                                <option value="Ketua Satgas">Ketua Satgas</option>
                                <option value="Wakil Ketua Satgas">Wakil Ketua Satgas</option>
                                <option value="Koordinator Lapangan">Koordinator Lapangan</option>
                                <option value="Sekretaris Satgas">Sekretaris Satgas</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Regu / Seksi (Opsional)</label>
                            <input type="text" name="regu" class="form-control form-control-sm" placeholder="Contoh: Regu Gerbang Pagi / Patroli">
                        </div>
                        <button type="submit" id="btnSubmitAnggota" class="btn btn-emerald btn-sm rounded-pill w-100 py-2 fw-bold">
                            <i class="bi bi-check2-circle me-1"></i>Tetapkan Sebagai Satgas
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Daftar Anggota Satgas -->
        <div class="col-12 col-lg-7">
            <div class="sg-card h-100">
                <div class="sg-card-header d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
                    <div>
                        <h5 class="mb-0 fw-bold fs-6"><i class="bi bi-people-fill text-primary me-2"></i>Daftar Anggota Satgas (<?= count($daftar_anggota) ?>)</h5>
                        <small class="text-muted"><?= (int)$kpi_anggota_aktif ?> aktif bertugas</small>
                    </div>
                    <input type="search" id="filterAnggotaCari" class="form-control form-control-sm sg-search-sm" placeholder="Cari anggota...">
                </div>
                <div class="sg-card-body">
                    <?php if (empty($daftar_anggota)): ?>
                        <div class="sg-empty">
                            <i class="bi bi-people"></i>
                            <p class="mb-0">Belum ada siswa yang ditetapkan sebagai Anggota Satgas.</p>
                        </div>
                    <?php else: ?>
                        <!-- Desktop Table -->
                        <div class="table-responsive d-none d-md-block">
                            <table class="table table-hover align-middle sg-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Siswa &amp; Kelas</th>
                                        <th>Jabatan / Regu</th>
                                        <th class="text-center">Laporan</th>
                                        <th class="text-center">Status</th>
                                        <th class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($daftar_anggota as $ag):
                                        $isAktif = ($ag['status'] === 'aktif');
                                        $aKey = strtolower(($ag['nama_siswa'] ?? '') . ' ' . ($ag['nama_kelas'] ?? '') . ' ' . ($ag['jabatan'] ?? '') . ' ' . ($ag['regu'] ?? ''));
                                    ?>
                                    <tr class="sg-ag-item" data-search="<?= sg_h($aKey) ?>">
                                        <td>
                                            <div class="fw-semibold text-dark"><?= sg_h($ag['nama_siswa'] ?? '-') ?></div>
                                            <div class="small text-muted"><?= sg_h($ag['nama_kelas'] ?? '-') ?> &bull; NIS <?= sg_h($ag['nis'] ?? '-') ?></div>
                                        </td>
                                        <td>
                                            <div class="small fw-semibold text-dark"><?= sg_h($ag['jabatan']) ?></div>
                                            <?php if (!empty($ag['regu'])): ?>
                                                <div class="small text-muted"><?= sg_h($ag['regu']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center"><span class="badge bg-light text-dark border rounded-pill"><?= (int)$ag['total_catat'] ?></span></td>
                                        <td class="text-center">
                                            <span class="badge rounded-pill <?= $isAktif ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>">
                                                <?= $isAktif ? 'Aktif' : 'Nonaktif' ?>
                                            </span>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-sm btn-light border me-1" onclick="sgApp.toggleAnggota(<?= (int)$ag['id_satgas'] ?>, '<?= $isAktif ? 'nonaktif' : 'aktif' ?>')" title="<?= $isAktif ? 'Nonaktifkan' : 'Aktifkan' ?>">
                                                <i class="bi <?= $isAktif ? 'bi-pause-circle text-warning' : 'bi-play-circle text-success' ?>"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-light border text-danger" onclick="sgApp.hapusAnggota(<?= (int)$ag['id_satgas'] ?>, <?= htmlspecialchars(json_encode((string)($ag['nama_siswa'] ?? 'Anggota')), ENT_QUOTES, 'UTF-8') ?>)" title="Hapus">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Mobile Modern Cards -->
                        <div class="d-md-none d-flex flex-column gap-2">
                            <?php foreach ($daftar_anggota as $ag):
                                $isAktif = ($ag['status'] === 'aktif');
                                $aKey = strtolower(($ag['nama_siswa'] ?? '') . ' ' . ($ag['nama_kelas'] ?? '') . ' ' . ($ag['jabatan'] ?? '') . ' ' . ($ag['regu'] ?? ''));
                            ?>
                            <div class="sg-m-card sg-ag-item" data-search="<?= sg_h($aKey) ?>">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div class="min-w-0 flex-grow-1">
                                        <div class="fw-bold text-dark text-truncate"><?= sg_h($ag['nama_siswa'] ?? '-') ?></div>
                                        <div class="small text-muted text-truncate"><?= sg_h($ag['nama_kelas'] ?? '-') ?> &bull; <?= sg_h($ag['jabatan']) ?></div>
                                    </div>
                                    <span class="badge rounded-pill <?= $isAktif ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?> flex-shrink-0">
                                        <?= $isAktif ? 'Aktif' : 'Nonaktif' ?>
                                    </span>
                                </div>
                                <div class="d-flex gap-2 mt-2 pt-2 border-top align-items-center">
                                    <span class="badge bg-light text-dark border"><?= (int)$ag['total_catat'] ?> laporan</span>
                                    <button type="button" class="btn btn-sm btn-light border ms-auto" onclick="sgApp.toggleAnggota(<?= (int)$ag['id_satgas'] ?>, '<?= $isAktif ? 'nonaktif' : 'aktif' ?>')">
                                        <?= $isAktif ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light border text-danger" onclick="sgApp.hapusAnggota(<?= (int)$ag['id_satgas'] ?>, <?= htmlspecialchars(json_encode((string)($ag['nama_siswa'] ?? 'Anggota')), ENT_QUOTES, 'UTF-8') ?>)">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
