<?php
/**
 * Modul SPA: Rekap Sebaran DUDI / Perusahaan Mitra & Pembimbing PKL
 */
function kajur_render_modul_sebaran_dudi(mysqli $conn, array $ctx): array
{
    $id_jurusan   = (int)$ctx['id_jurusan'];
    $nama_jurusan = (string)$ctx['nama_jurusan'];
    $schema_error = kajur_ensure_pkl_columns($conn);

    $rekap_dudi       = [];
    $rekap_pembimbing = [];

    if ($id_jurusan > 0 && $schema_error === '') {
        $stmtDudi = @$conn->prepare("
            SELECT
                p.id_perusahaan,
                p.nama_perusahaan,
                COUNT(DISTINCT dp.id_siswa) AS jumlah_siswa,
                COUNT(DISTINCT dp.id_guru) AS jumlah_pembimbing,
                SUM(CASE WHEN dp.nilai_pkl IS NOT NULL AND dp.nilai_pkl != '' THEN 1 ELSE 0 END) AS sudah_dinilai,
                GROUP_CONCAT(DISTINCT k.nama_kelas ORDER BY k.nama_kelas SEPARATOR ', ') AS daftar_kelas
            FROM data_pkl dp
            JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
            JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
            WHERE k.id_jurusan = ?
            GROUP BY p.id_perusahaan, p.nama_perusahaan
            ORDER BY jumlah_siswa DESC, p.nama_perusahaan ASC
        ");
        if ($stmtDudi) {
            $stmtDudi->bind_param("i", $id_jurusan);
            if ($stmtDudi->execute()) {
                $resD = $stmtDudi->get_result();
                while ($rd = $resD->fetch_assoc()) {
                    $rekap_dudi[] = $rd;
                }
            }
            $stmtDudi->close();
        }

        $stmtPemb = @$conn->prepare("
            SELECT
                g.id_guru,
                g.nama_guru,
                COUNT(DISTINCT dp.id_siswa) AS jumlah_siswa,
                COUNT(DISTINCT dp.id_perusahaan) AS jumlah_dudi,
                SUM(CASE WHEN dp.nilai_pkl IS NOT NULL AND dp.nilai_pkl != '' THEN 1 ELSE 0 END) AS sudah_dinilai,
                GROUP_CONCAT(DISTINCT p.nama_perusahaan ORDER BY p.nama_perusahaan SEPARATOR ', ') AS daftar_dudi
            FROM data_pkl dp
            JOIN tb_siswa s ON dp.id_siswa = s.id_siswa
            JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            JOIN guru g ON dp.id_guru = g.id_guru
            JOIN perusahaan p ON dp.id_perusahaan = p.id_perusahaan
            WHERE k.id_jurusan = ?
            GROUP BY g.id_guru, g.nama_guru
            ORDER BY jumlah_siswa DESC, g.nama_guru ASC
        ");
        if ($stmtPemb) {
            $stmtPemb->bind_param("i", $id_jurusan);
            if ($stmtPemb->execute()) {
                $resPb = $stmtPemb->get_result();
                while ($rpb = $resPb->fetch_assoc()) {
                    $rekap_pembimbing[] = $rpb;
                }
            }
            $stmtPemb->close();
        }
    }

    ob_start();
    ?>
    <section id="sebaran-dudi" class="mb-4">
        <?php if ($schema_error !== ''): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($schema_error) ?></div>
        <?php endif; ?>
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="kj-card h-100">
                    <div class="kj-card-header">
                        <div>
                            <h5 class="mb-0 fw-bold"><i class="bi bi-building-fill text-primary me-2"></i>Sebaran DUDI / Perusahaan Mitra</h5>
                            <div class="small text-muted">Distribusi siswa PKL jurusan <?= htmlspecialchars($nama_jurusan ?: '-') ?></div>
                        </div>
                        <span class="badge bg-primary-subtle text-primary rounded-pill px-3"><?= count($rekap_dudi) ?> DUDI</span>
                    </div>
                    <div class="table-responsive">
                        <?php if (!empty($rekap_dudi)): ?>
                        <table class="table kj-table mb-0">
                            <thead>
                                <tr>
                                    <th>Perusahaan Mitra</th>
                                    <th>Kelas</th>
                                    <th class="text-center">Siswa</th>
                                    <th class="text-center">Dinilai</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rekap_dudi as $rd): ?>
                                <tr>
                                    <td class="fw-semibold"><?= htmlspecialchars($rd['nama_perusahaan']) ?></td>
                                    <td class="small text-muted"><?= htmlspecialchars($rd['daftar_kelas'] ?? '-') ?></td>
                                    <td class="text-center"><span class="badge bg-primary rounded-pill px-3"><?= (int)$rd['jumlah_siswa'] ?></span></td>
                                    <td class="text-center"><span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2"><?= (int)$rd['sudah_dinilai'] ?>/<?= (int)$rd['jumlah_siswa'] ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <div class="text-center text-muted py-4 small">Belum ada data DUDI / perusahaan mitra di jurusan ini.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="kj-card h-100">
                    <div class="kj-card-header">
                        <div>
                            <h5 class="mb-0 fw-bold"><i class="bi bi-person-badge-fill text-success me-2"></i>Guru Pembimbing PKL</h5>
                            <div class="small text-muted">Rekap beban bimbingan &amp; perusahaan binaan</div>
                        </div>
                        <span class="badge bg-success-subtle text-success rounded-pill px-3"><?= count($rekap_pembimbing) ?> Guru</span>
                    </div>
                    <div class="table-responsive">
                        <?php if (!empty($rekap_pembimbing)): ?>
                        <table class="table kj-table mb-0">
                            <thead>
                                <tr>
                                    <th>Guru Pembimbing</th>
                                    <th>DUDI Binaan</th>
                                    <th class="text-center">Siswa</th>
                                    <th class="text-center">Dinilai</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rekap_pembimbing as $rpb): ?>
                                <tr>
                                    <td class="fw-semibold"><?= htmlspecialchars($rpb['nama_guru']) ?></td>
                                    <td class="small text-muted" style="max-width:220px;"><?= htmlspecialchars($rpb['daftar_dudi'] ?? '-') ?></td>
                                    <td class="text-center"><span class="badge bg-primary rounded-pill px-3"><?= (int)$rpb['jumlah_siswa'] ?></span></td>
                                    <td class="text-center"><span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2"><?= (int)$rpb['sudah_dinilai'] ?>/<?= (int)$rpb['jumlah_siswa'] ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <div class="text-center text-muted py-4 small">Belum ada data guru pembimbing PKL di jurusan ini.</div>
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
            'badges' => ['dudi' => count($rekap_dudi)],
        ],
    ];
}
