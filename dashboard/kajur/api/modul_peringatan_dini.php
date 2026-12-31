<?php
/**
 * Modul SPA: Peringatan Dini Siswa Bermasalah (Alpha & Poin Pelanggaran)
 */
function kajur_render_modul_peringatan_dini(mysqli $conn, array $ctx): array
{
    $id_jurusan  = (int)$ctx['id_jurusan'];
    $tgl_mulai   = (string)$ctx['tgl_mulai'];
    $tgl_selesai = (string)$ctx['tgl_selesai'];

    $siswa_alpha_tinggi = [];
    $siswa_poin_tinggi  = [];

    if ($id_jurusan > 0) {
        $stmtAlpha = @$conn->prepare("
            SELECT
                s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas,
                SUM(CASE WHEN UPPER(TRIM(a.status)) IN ('A', 'ALPA', 'ALPHA') THEN 1 ELSE 0 END) AS jml_alpha,
                SUM(CASE WHEN UPPER(TRIM(a.status)) IN ('S', 'SAKIT') THEN 1 ELSE 0 END) AS jml_sakit,
                SUM(CASE WHEN UPPER(TRIM(a.status)) IN ('I', 'IZIN') THEN 1 ELSE 0 END) AS jml_izin
            FROM tb_siswa s
            JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            JOIN absensi a ON a.id_siswa = s.id_siswa AND DATE(a.tanggal) BETWEEN ? AND ?
            WHERE k.id_jurusan = ?
            GROUP BY s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas
            HAVING jml_alpha > 0
            ORDER BY jml_alpha DESC, s.nama_siswa ASC
            LIMIT 10
        ");
        if ($stmtAlpha) {
            $stmtAlpha->bind_param("ssi", $tgl_mulai, $tgl_selesai, $id_jurusan);
            if ($stmtAlpha->execute()) {
                $resA = $stmtAlpha->get_result();
                while ($ra = $resA->fetch_assoc()) {
                    $siswa_alpha_tinggi[] = $ra;
                }
            }
            $stmtAlpha->close();
        }

        $stmtPoin = @$conn->prepare("
            SELECT
                s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas,
                COALESCE(SUM(p.poin), 0) AS total_poin,
                COUNT(p.id_poin) AS jml_catatan
            FROM tb_siswa s
            JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            JOIN poin p ON p.id_siswa = s.id_siswa
            WHERE k.id_jurusan = ?
            GROUP BY s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas
            HAVING total_poin > 0
            ORDER BY total_poin DESC, s.nama_siswa ASC
            LIMIT 10
        ");
        if ($stmtPoin) {
            $stmtPoin->bind_param("i", $id_jurusan);
            if ($stmtPoin->execute()) {
                $resP = $stmtPoin->get_result();
                while ($rp = $resP->fetch_assoc()) {
                    $siswa_poin_tinggi[] = $rp;
                }
            }
            $stmtPoin->close();
        }
    }

    ob_start();
    ?>
    <section id="peringatan-dini" class="mb-4">
        <div class="d-flex flex-wrap justify-content-end mb-3">
            <form id="kjDateRangeForm" class="d-flex flex-wrap align-items-center gap-2 bg-white border rounded-pill px-3 py-1">
                <span class="small text-muted fw-semibold">Periode Alpha:</span>
                <input type="date" name="tgl_mulai" class="form-control form-control-sm border-0 bg-transparent p-0" style="width:auto;" value="<?= htmlspecialchars($tgl_mulai) ?>" required>
                <span class="small text-muted">s/d</span>
                <input type="date" name="tgl_selesai" class="form-control form-control-sm border-0 bg-transparent p-0" style="width:auto;" value="<?= htmlspecialchars($tgl_selesai) ?>" required>
                <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 py-0 fw-semibold">Terapkan</button>
            </form>
        </div>

        <div class="row g-3">
            <div class="col-lg-6">
                <div class="kj-card h-100">
                    <div class="kj-card-header">
                        <div>
                            <h5 class="mb-0 fw-bold"><i class="bi bi-exclamation-octagon-fill text-danger me-2"></i>Peringatan Dini: Alpha Tertinggi</h5>
                            <div class="small text-muted">Periode <?= date('d/m/Y', strtotime($tgl_mulai)) ?> s/d <?= date('d/m/Y', strtotime($tgl_selesai)) ?></div>
                        </div>
                        <span class="badge bg-danger-subtle text-danger rounded-pill px-3"><?= count($siswa_alpha_tinggi) ?> Siswa</span>
                    </div>
                    <div class="table-responsive">
                        <?php if (!empty($siswa_alpha_tinggi)): ?>
                        <table class="table kj-table mb-0">
                            <thead>
                                <tr>
                                    <th>Siswa</th>
                                    <th>Kelas</th>
                                    <th class="text-center">Alpha</th>
                                    <th class="text-center">S / I</th>
                                    <th class="text-end">Detail</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($siswa_alpha_tinggi as $sa): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= htmlspecialchars($sa['nama_siswa']) ?></div>
                                        <div class="small text-muted"><?= htmlspecialchars($sa['nis'] ?? '-') ?></div>
                                    </td>
                                    <td><span class="badge bg-secondary-subtle text-dark border rounded-pill"><?= htmlspecialchars($sa['nama_kelas']) ?></span></td>
                                    <td class="text-center"><span class="badge bg-danger rounded-pill px-3"><?= (int)$sa['jml_alpha'] ?></span></td>
                                    <td class="text-center small text-muted"><?= (int)$sa['jml_sakit'] ?> / <?= (int)$sa['jml_izin'] ?></td>
                                    <td class="text-end">
                                        <a href="../detail_siswa.php?id=<?= (int)$sa['id_siswa'] ?>" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill px-2"><i class="bi bi-eye"></i></a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <div class="text-center text-muted py-4 small">
                            <i class="bi bi-check-circle text-success fs-4 d-block mb-1"></i>
                            Tidak ada catatan Alpha pada rentang tanggal ini.
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="kj-card h-100">
                    <div class="kj-card-header">
                        <div>
                            <h5 class="mb-0 fw-bold"><i class="bi bi-shield-exclamation text-warning me-2"></i>Peringatan Dini: Poin Pelanggaran</h5>
                            <div class="small text-muted">Akumulasi poin pelanggaran tertinggi di jurusan</div>
                        </div>
                        <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-3"><?= count($siswa_poin_tinggi) ?> Siswa</span>
                    </div>
                    <div class="table-responsive">
                        <?php if (!empty($siswa_poin_tinggi)): ?>
                        <table class="table kj-table mb-0">
                            <thead>
                                <tr>
                                    <th>Siswa</th>
                                    <th>Kelas</th>
                                    <th class="text-center">Total Poin</th>
                                    <th class="text-center">Catatan</th>
                                    <th class="text-end">Detail</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($siswa_poin_tinggi as $sp): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= htmlspecialchars($sp['nama_siswa']) ?></div>
                                        <div class="small text-muted"><?= htmlspecialchars($sp['nis'] ?? '-') ?></div>
                                    </td>
                                    <td><span class="badge bg-secondary-subtle text-dark border rounded-pill"><?= htmlspecialchars($sp['nama_kelas']) ?></span></td>
                                    <td class="text-center"><span class="badge bg-warning text-dark rounded-pill px-3 fw-bold"><?= (int)$sp['total_poin'] ?></span></td>
                                    <td class="text-center small text-muted"><?= (int)$sp['jml_catatan'] ?>x</td>
                                    <td class="text-end">
                                        <a href="../detail_siswa.php?id=<?= (int)$sp['id_siswa'] ?>" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill px-2"><i class="bi bi-eye"></i></a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <div class="text-center text-muted py-4 small">
                            <i class="bi bi-check-circle text-success fs-4 d-block mb-1"></i>
                            Belum ada catatan poin pelanggaran siswa di jurusan ini.
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <?php
    return [
        'html' => ob_get_clean(),
        'meta' => [
            'badges' => ['alert' => count($siswa_alpha_tinggi) + count($siswa_poin_tinggi)],
        ],
    ];
}
