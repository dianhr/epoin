<div class="ks-panel">
    <div class="ks-panel-head">
        <div>
            <h5><i class="bi bi-person-workspace text-success me-2"></i>Rekap Kehadiran Mengajar Guru</h5>
            <small class="text-muted">Hadir: <strong><?= $stat_guru['hadir'] ?></strong> &bull; Izin: <strong><?= $stat_guru['izin'] ?></strong> &bull; Sakit: <strong><?= $stat_guru['sakit'] ?></strong> &bull; Lainnya: <strong><?= $stat_guru['lainnya'] ?></strong></small>
        </div>
        <form method="GET" class="d-flex flex-wrap gap-2 align-items-center" onsubmit="event.preventDefault(); activateKsTab('guru', {tgl_guru: this.tgl_guru.value}, true);">
            <input type="hidden" name="tab" value="guru">
            <input type="date" name="tgl_guru" value="<?= htmlspecialchars($tgl_guru) ?>" class="form-control form-control-sm" style="width:auto;" onchange="activateKsTab('guru', {tgl_guru: this.value}, true)">
            <input type="search" id="cariGuruTbl" class="form-control form-control-sm" style="width:210px;" placeholder="Cari guru / mapel / kelas...">
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="tabelKehadiranGuru">
            <thead class="table-light small text-uppercase">
                <tr>
                    <th>Jam</th>
                    <th>Nama Guru</th>
                    <th>Kelas</th>
                    <th>Mata Pelajaran</th>
                    <th>Status</th>
                    <th>Materi Pembahasan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($kehadiran_guru)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada catatan kehadiran guru pada tanggal <?= date('d M Y', strtotime($tgl_guru)) ?>.</td></tr>
                <?php else: ?>
                    <?php foreach ($kehadiran_guru as $kg):
                        $st = strtolower(trim((string)($kg['status_kehadiran'] ?? '')));
                        $bcls = $st === 'hadir' ? 'success' : ($st === 'izin' ? 'info' : ($st === 'sakit' ? 'warning' : 'danger'));
                    ?>
                    <tr>
                        <td class="text-nowrap small fw-semibold"><?= htmlspecialchars(substr((string)$kg['jam_mulai'], 0, 5)) ?> &ndash; <?= htmlspecialchars(substr((string)$kg['jam_selesai'], 0, 5)) ?></td>
                        <td>
                            <strong><?= htmlspecialchars($kg['nama_guru'] ?? '-') ?></strong>
                            <?php if (!empty($kg['nip'])): ?><div class="small text-muted">NIP <?= htmlspecialchars($kg['nip']) ?></div><?php endif; ?>
                        </td>
                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($kg['nama_kelas'] ?? '-') ?></span></td>
                        <td class="small"><?= htmlspecialchars($kg['nama_mapel'] ?? '-') ?></td>
                        <td><span class="badge text-bg-<?= $bcls ?>"><?= htmlspecialchars(ucfirst($kg['status_kehadiran'] ?? '-')) ?></span></td>
                        <td class="small text-muted" style="max-width:300px;"><?= htmlspecialchars($kg['materi_pembahasan'] ?? '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
