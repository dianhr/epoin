<?php
/**
 * Modul SPA: Rekap Kehadiran Kumulatif Siswa
 */
function kajur_render_modul_rekap_absen(mysqli $conn, array $ctx): array
{
    $id_jurusan   = (int)$ctx['id_jurusan'];
    $nama_jurusan = (string)$ctx['nama_jurusan'];
    $tgl_mulai    = (string)$ctx['tgl_mulai'];
    $tgl_selesai  = (string)$ctx['tgl_selesai'];

    $rekap_absen = [];
    if ($id_jurusan > 0) {
        $kelas_query = $conn->prepare("SELECT id_kelas, nama_kelas FROM tb_kelas WHERE id_jurusan = ? ORDER BY nama_kelas");
        $kelas_list = [];
        if ($kelas_query) {
            $kelas_query->bind_param("i", $id_jurusan);
            $kelas_query->execute();
            $kelas_result = $kelas_query->get_result();
            while ($k = $kelas_result->fetch_assoc()) {
                $kelas_list[] = (int)$k['id_kelas'];
            }
            $kelas_query->close();

            if (!empty($kelas_list)) {
                $in_clause = implode(',', $kelas_list);
                $absen_stmt = $conn->prepare("
                    SELECT
                        k.nama_kelas,
                        COUNT(DISTINCT s.id_siswa) AS total_siswa,
                        SUM(CASE WHEN UPPER(TRIM(a.status)) IN ('H', 'HADIR') THEN 1 ELSE 0 END) AS hadir,
                        SUM(CASE WHEN UPPER(TRIM(a.status)) IN ('S', 'SAKIT') THEN 1 ELSE 0 END) AS sakit,
                        SUM(CASE WHEN UPPER(TRIM(a.status)) IN ('I', 'IZIN') THEN 1 ELSE 0 END) AS izin,
                        SUM(CASE WHEN UPPER(TRIM(a.status)) IN ('A', 'ALPA', 'ALPHA') THEN 1 ELSE 0 END) AS alpha
                    FROM tb_kelas k
                    JOIN tb_siswa s ON k.id_kelas = s.id_kelas
                    LEFT JOIN absensi a ON s.id_siswa = a.id_siswa AND DATE(a.tanggal) BETWEEN ? AND ?
                    WHERE k.id_kelas IN ($in_clause)
                    GROUP BY k.id_kelas, k.nama_kelas
                    ORDER BY k.nama_kelas
                ");
                if ($absen_stmt) {
                    $absen_stmt->bind_param("ss", $tgl_mulai, $tgl_selesai);
                    $absen_stmt->execute();
                    $absen_result = $absen_stmt->get_result();
                    while ($row = $absen_result->fetch_assoc()) {
                        $rekap_absen[] = $row;
                    }
                    $absen_stmt->close();
                }
            }
        }
    }

    $total_siswa_jurusan   = 0;
    $total_hadir_kumulatif = 0;
    $total_sakit_kumulatif = 0;
    $total_izin_kumulatif  = 0;
    $total_alpha_kumulatif = 0;
    foreach ($rekap_absen as $ra) {
        $total_siswa_jurusan   += (int)($ra['total_siswa'] ?? 0);
        $total_hadir_kumulatif += (int)($ra['hadir'] ?? 0);
        $total_sakit_kumulatif += (int)($ra['sakit'] ?? 0);
        $total_izin_kumulatif  += (int)($ra['izin'] ?? 0);
        $total_alpha_kumulatif += (int)($ra['alpha'] ?? 0);
    }
    $total_catatan_absen    = $total_hadir_kumulatif + $total_sakit_kumulatif + $total_izin_kumulatif + $total_alpha_kumulatif;
    $persen_hadir_kumulatif = $total_catatan_absen > 0 ? round(($total_hadir_kumulatif / $total_catatan_absen) * 100, 1) : 0;

    ob_start();
    ?>
    <section id="rekap" class="mb-4">
        <div class="kj-card">
            <div class="kj-card-header">
                <div>
                    <h5 class="mb-0 fw-bold"><i class="bi bi-bar-chart-fill text-primary me-2"></i>Rekap Kehadiran Kumulatif</h5>
                    <div class="small text-muted">
                        Jurusan <?= htmlspecialchars($nama_jurusan ?: '-') ?> &bull;
                        Periode: <strong><?= date('d/m/Y', strtotime($tgl_mulai)) ?></strong> s/d <strong><?= date('d/m/Y', strtotime($tgl_selesai)) ?></strong>
                    </div>
                </div>
                <form id="kjDateRangeForm" class="d-flex flex-wrap align-items-center gap-2">
                    <div class="d-flex align-items-center gap-1">
                        <label for="tgl_mulai" class="small text-muted fw-semibold mb-0">Dari</label>
                        <input type="date" id="tgl_mulai" name="tgl_mulai" class="form-control form-control-sm rounded-3" value="<?= htmlspecialchars($tgl_mulai) ?>" required>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <label for="tgl_selesai" class="small text-muted fw-semibold mb-0">s/d</label>
                        <input type="date" id="tgl_selesai" name="tgl_selesai" class="form-control form-control-sm rounded-3" value="<?= htmlspecialchars($tgl_selesai) ?>" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold">
                        <i class="bi bi-funnel me-1"></i>Tampilkan
                    </button>
                </form>
            </div>
            <div class="table-responsive">
                <?php if (!empty($rekap_absen)): ?>
                <table class="table kj-table mb-0">
                    <thead>
                        <tr>
                            <th style="width:55px">No</th>
                            <th>Nama Kelas</th>
                            <th class="text-center">Total Siswa</th>
                            <th class="text-center">Hadir</th>
                            <th class="text-center">Sakit</th>
                            <th class="text-center">Izin</th>
                            <th class="text-center">Alpha</th>
                            <th class="text-center">% Hadir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $no = 1; foreach ($rekap_absen as $row):
                            $h = (int)$row['hadir'];
                            $s = (int)$row['sakit'];
                            $i = (int)$row['izin'];
                            $a = (int)$row['alpha'];
                            $totRow = $h + $s + $i + $a;
                            $pctRow = $totRow > 0 ? round(($h / $totRow) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td class="text-muted fw-semibold"><?= $no++ ?></td>
                            <td class="fw-semibold"><?= htmlspecialchars($row['nama_kelas']) ?></td>
                            <td class="text-center fw-bold"><?= (int)$row['total_siswa'] ?></td>
                            <td class="text-center"><span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3"><?= $h ?></span></td>
                            <td class="text-center"><span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3"><?= $s ?></span></td>
                            <td class="text-center"><span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill px-3"><?= $i ?></span></td>
                            <td class="text-center"><span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3"><?= $a ?></span></td>
                            <td class="text-center fw-bold <?= $pctRow >= 85 ? 'text-success' : ($pctRow >= 70 ? 'text-warning' : 'text-danger') ?>"><?= $totRow > 0 ? ($pctRow . '%') : '-' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td colspan="2" class="text-end">Total Kumulatif</td>
                            <td class="text-center"><?= number_format($total_siswa_jurusan) ?></td>
                            <td class="text-center text-success"><?= number_format($total_hadir_kumulatif) ?></td>
                            <td class="text-center text-warning"><?= number_format($total_sakit_kumulatif) ?></td>
                            <td class="text-center text-info"><?= number_format($total_izin_kumulatif) ?></td>
                            <td class="text-center text-danger"><?= number_format($total_alpha_kumulatif) ?></td>
                            <td class="text-center text-primary"><?= $total_catatan_absen > 0 ? ($persen_hadir_kumulatif . '%') : '-' ?></td>
                        </tr>
                    </tfoot>
                </table>
                <?php else: ?>
                <div class="text-center text-muted py-5">
                    <i class="bi bi-calendar-x fs-2 d-block mb-2 opacity-50"></i>
                    Belum ada data kelas/absensi pada rentang tanggal yang dipilih.
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
    return ['html' => ob_get_clean(), 'meta' => []];
}
