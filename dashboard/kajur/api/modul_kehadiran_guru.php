<?php
/**
 * Modul SPA: Rekap Kehadiran Guru Produktif & Guru Umum
 */
function kajur_render_modul_kehadiran_guru(mysqli $conn, array $ctx): array
{
    $id_jurusan   = (int)$ctx['id_jurusan'];
    $nama_jurusan = (string)$ctx['nama_jurusan'];
    $tgl_mulai    = (string)$ctx['tgl_mulai'];
    $tgl_selesai  = (string)$ctx['tgl_selesai'];

    $rekap_guru_kelas = [];
    $kelas_guru_list  = [];
    if ($id_jurusan > 0) {
        $stmtAg = @$conn->prepare("
            SELECT
                k.nama_kelas,
                g.nama_guru,
                COALESCE(m.nama_mapel, '-') AS nama_mapel,
                CASE WHEN m.id_jurusan IS NOT NULL AND m.id_jurusan > 0 THEN 'Produktif' ELSE 'Umum' END AS kategori_guru,
                COUNT(*) AS total_pertemuan,
                SUM(CASE WHEN UPPER(TRIM(ag.status_kehadiran)) IN ('H', 'HADIR') THEN 1 ELSE 0 END) AS hadir,
                SUM(CASE WHEN UPPER(TRIM(ag.status_kehadiran)) IN ('I', 'IZIN') THEN 1 ELSE 0 END) AS izin,
                SUM(CASE WHEN UPPER(TRIM(ag.status_kehadiran)) IN ('S', 'SAKIT') THEN 1 ELSE 0 END) AS sakit,
                SUM(CASE WHEN UPPER(TRIM(ag.status_kehadiran)) IN ('A', 'ALPA', 'ALPHA', 'TIDAK HADIR') THEN 1 ELSE 0 END) AS alpha,
                MAX(ag.tanggal) AS terakhir_mengajar
            FROM absensi_guru ag
            JOIN tb_kelas k ON k.id_kelas = ag.id_kelas
            JOIN guru g ON g.id_guru = ag.id_guru
            LEFT JOIN mapel m ON m.id_mapel = ag.id_mapel
            WHERE k.id_jurusan = ?
              AND DATE(ag.tanggal) BETWEEN ? AND ?
            GROUP BY k.id_kelas, k.nama_kelas, g.id_guru, g.nama_guru, m.id_mapel, m.nama_mapel, m.id_jurusan
            ORDER BY k.nama_kelas ASC, kategori_guru ASC, g.nama_guru ASC
        ");
        if ($stmtAg) {
            $stmtAg->bind_param("iss", $id_jurusan, $tgl_mulai, $tgl_selesai);
            if ($stmtAg->execute()) {
                $resAg = $stmtAg->get_result();
                while ($rag = $resAg->fetch_assoc()) {
                    $rekap_guru_kelas[] = $rag;
                    $kelas_guru_list[$rag['nama_kelas']] = true;
                }
            }
            $stmtAg->close();
        }
    }
    $kelas_guru_opts = array_keys($kelas_guru_list);
    sort($kelas_guru_opts, SORT_NATURAL | SORT_FLAG_CASE);

    ob_start();
    ?>
    <section id="kehadiran-guru" class="mb-4">
        <div class="kj-card">
            <div class="kj-card-header">
                <div>
                    <h5 class="mb-0 fw-bold"><i class="bi bi-person-workspace text-info me-2"></i>Rekap Kehadiran Guru Produktif &amp; Umum</h5>
                    <div class="small text-muted">
                        Kelas di jurusan <?= htmlspecialchars($nama_jurusan ?: '-') ?> &bull;
                        Periode <?= date('d/m/Y', strtotime($tgl_mulai)) ?> s/d <?= date('d/m/Y', strtotime($tgl_selesai)) ?>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <form id="kjDateRangeForm" class="d-flex flex-wrap align-items-center gap-1">
                        <input type="date" name="tgl_mulai" class="form-control form-control-sm rounded-3" value="<?= htmlspecialchars($tgl_mulai) ?>" required title="Tanggal Mulai">
                        <span class="small text-muted">s/d</span>
                        <input type="date" name="tgl_selesai" class="form-control form-control-sm rounded-3" value="<?= htmlspecialchars($tgl_selesai) ?>" required title="Tanggal Selesai">
                        <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 fw-semibold"><i class="bi bi-funnel"></i></button>
                    </form>
                    <?php if (!empty($rekap_guru_kelas)): ?>
                    <select id="filter-kategori-guru" class="form-select form-select-sm rounded-pill px-3" style="width: auto;">
                        <option value="">Semua Kategori (Produktif &amp; Umum)</option>
                        <option value="Produktif">Guru Produktif</option>
                        <option value="Umum">Guru Umum</option>
                    </select>
                    <select id="filter-kelas-guru" class="form-select form-select-sm rounded-pill px-3" style="width: auto;">
                        <option value="">Semua Kelas</option>
                        <?php foreach ($kelas_guru_opts as $kg): ?>
                            <option value="<?= htmlspecialchars($kg, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($kg) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <?php if (!empty($rekap_guru_kelas)): ?>
                <table class="table kj-table mb-0" id="tabel-kehadiran-guru">
                    <thead>
                        <tr>
                            <th style="width:50px">No</th>
                            <th>Kelas</th>
                            <th>Kategori</th>
                            <th>Nama Guru</th>
                            <th>Mata Pelajaran</th>
                            <th class="text-center">Hadir</th>
                            <th class="text-center">Izin</th>
                            <th class="text-center">Sakit</th>
                            <th class="text-center">Alpha</th>
                            <th class="text-center">Terakhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $noG = 1; foreach ($rekap_guru_kelas as $rg):
                            $isProd = ($rg['kategori_guru'] === 'Produktif');
                        ?>
                        <tr data-kategori="<?= htmlspecialchars($rg['kategori_guru'], ENT_QUOTES, 'UTF-8') ?>" data-kelas="<?= htmlspecialchars($rg['nama_kelas'], ENT_QUOTES, 'UTF-8') ?>">
                            <td class="text-muted fw-semibold"><?= $noG++ ?></td>
                            <td><span class="badge bg-secondary-subtle text-dark border rounded-pill"><?= htmlspecialchars($rg['nama_kelas']) ?></span></td>
                            <td>
                                <span class="badge <?= $isProd ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-info-subtle text-info-emphasis border border-info-subtle' ?> rounded-pill px-3">
                                    <?= htmlspecialchars($rg['kategori_guru']) ?>
                                </span>
                            </td>
                            <td class="fw-semibold"><?= htmlspecialchars($rg['nama_guru']) ?></td>
                            <td class="text-muted"><?= htmlspecialchars($rg['nama_mapel']) ?></td>
                            <td class="text-center"><span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3"><?= (int)$rg['hadir'] ?></span></td>
                            <td class="text-center"><span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill px-3"><?= (int)$rg['izin'] ?></span></td>
                            <td class="text-center"><span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3"><?= (int)$rg['sakit'] ?></span></td>
                            <td class="text-center"><span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3"><?= (int)$rg['alpha'] ?></span></td>
                            <td class="text-center small text-muted"><?= !empty($rg['terakhir_mengajar']) ? date('d/m/Y', strtotime($rg['terakhir_mengajar'])) : '-' ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr id="tidak-ada-hasil-guru" class="d-none">
                            <td colspan="10" class="text-center text-muted py-4">Tidak ada data kehadiran guru yang sesuai filter.</td>
                        </tr>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="text-center text-muted py-4 small">
                    <i class="bi bi-person-x fs-4 d-block mb-1 opacity-50"></i>
                    Belum ada data absensi guru (<code>absensi_guru</code>) di kelas jurusan ini pada periode terpilih.
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
    return ['html' => ob_get_clean(), 'meta' => []];
}
