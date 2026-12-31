<div class="row g-4">
    <div class="col-lg-7">
        <div class="ks-panel h-100">
            <div class="ks-panel-head">
                <div>
                    <h5><i class="bi bi-people-fill text-primary me-2"></i>Rekap Kehadiran Siswa per Kelas</h5>
                    <small class="text-muted">Tanggal <?= date('d M Y', strtotime($tgl_siswa)) ?> &bull; Hadir: <strong><?= $stat_siswa['hadir'] ?></strong> (<?= $stat_siswa['persen'] ?>%)</small>
                </div>
                <form method="GET" class="d-flex flex-wrap gap-2" id="formFilterSiswaKs" onsubmit="event.preventDefault(); activateKsTab('siswa', {tgl_siswa: this.tgl_siswa.value, kelas_siswa: this.kelas_siswa.value}, true);">
                    <input type="hidden" name="tab" value="siswa">
                    <input type="date" name="tgl_siswa" value="<?= htmlspecialchars($tgl_siswa) ?>" class="form-control form-control-sm" style="width:auto;" onchange="activateKsTab('siswa', {tgl_siswa: this.value, kelas_siswa: this.form.kelas_siswa.value}, true)">
                    <select name="kelas_siswa" class="form-select form-select-sm" style="width:auto;" onchange="activateKsTab('siswa', {tgl_siswa: this.form.tgl_siswa.value, kelas_siswa: this.value}, true)">
                        <option value="0">Semua Kelas</option>
                        <?php foreach ($daftar_kelas as $k): ?>
                            <option value="<?= (int)$k['id_kelas'] ?>" <?= $filter_kelas_siswa === (int)$k['id_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_kelas']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <div class="table-responsive" style="max-height:480px;">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr>
                            <th>Kelas</th>
                            <th class="text-center">Hadir</th>
                            <th class="text-center">Izin</th>
                            <th class="text-center">Sakit</th>
                            <th class="text-center">Alfa</th>
                            <th class="text-center">% Hadir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rekap_kelas_siswa as $rk):
                            $tot = (int)$rk['total'];
                            $pct = $tot > 0 ? round(((int)$rk['hadir'] / $tot) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td class="fw-semibold"><?= htmlspecialchars($rk['nama_kelas']) ?></td>
                            <td class="text-center"><span class="badge bg-success-subtle text-success"><?= (int)$rk['hadir'] ?></span></td>
                            <td class="text-center"><span class="badge bg-info-subtle text-info"><?= (int)$rk['izin'] ?></span></td>
                            <td class="text-center"><span class="badge bg-warning-subtle text-warning"><?= (int)$rk['sakit'] ?></span></td>
                            <td class="text-center"><span class="badge bg-danger-subtle text-danger"><?= (int)$rk['alfa'] ?></span></td>
                            <td class="text-center fw-bold <?= $tot === 0 ? 'text-muted' : 'text-success' ?>"><?= $tot > 0 ? $pct . '%' : '-' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="ks-panel h-100">
            <div class="ks-panel-head">
                <h5><i class="bi bi-exclamation-circle-fill text-danger me-2"></i>Siswa Tidak Hadir (<?= count($siswa_tidak_hadir) ?>)</h5>
            </div>
            <div class="table-responsive" style="max-height:480px;">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase">
                        <tr><th>Siswa</th><th>Kelas</th><th class="text-center">Status</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($siswa_tidak_hadir)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-4">Tidak ada catatan siswa izin/sakit/alfa pada tanggal ini.</td></tr>
                        <?php else: ?>
                            <?php foreach ($siswa_tidak_hadir as $th):
                                $sl = strtolower($th['status']);
                                $cls = ($sl === 'alfa' || $sl === 'alpa') ? 'danger' : ($sl === 'sakit' ? 'warning' : 'info');
                            ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($th['nama_siswa']) ?></strong><div class="small text-muted">NIS <?= htmlspecialchars($th['nis'] ?: '-') ?></div></td>
                                <td class="small"><?= htmlspecialchars($th['nama_kelas'] ?? '-') ?></td>
                                <td class="text-center"><span class="badge text-bg-<?= $cls ?>"><?= htmlspecialchars(ucfirst($th['status'])) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
