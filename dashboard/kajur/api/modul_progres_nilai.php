<?php
/**
 * Modul SPA: Progres Keterisian Nilai per Kelas (Sesuai Mapping Mapel Kelas)
 */
function kajur_render_modul_progres_nilai(mysqli $conn, array $ctx): array
{
    $id_jurusan   = (int)$ctx['id_jurusan'];
    $nama_jurusan = (string)$ctx['nama_jurusan'];
    $tahun_aktif  = (string)$ctx['tahun_aktif'];

    $progres_per_kelas          = [];
    $jumlah_kelas_belum_lengkap = 0;

    if ($id_jurusan > 0) {
        $stKlsAll = $conn->prepare("
            SELECT k.id_kelas, k.nama_kelas,
                   (SELECT COUNT(*) FROM tb_siswa s WHERE s.id_kelas = k.id_kelas) AS total_siswa
            FROM tb_kelas k
            WHERE k.id_jurusan = ?
            ORDER BY k.nama_kelas ASC
        ");
        if ($stKlsAll) {
            $stKlsAll->bind_param("i", $id_jurusan);
            $stKlsAll->execute();
            $resKlsAll = $stKlsAll->get_result();
            while ($rk = $resKlsAll->fetch_assoc()) {
                $idk = (int)$rk['id_kelas'];
                $progres_per_kelas[$idk] = [
                    'id_kelas'      => $idk,
                    'nama_kelas'    => $rk['nama_kelas'],
                    'total_siswa'   => (int)$rk['total_siswa'],
                    'total_mapel'   => 0,
                    'mapel_lengkap' => 0,
                    'mapel_belum'   => 0,
                    'total_slot'    => 0,
                    'slot_terisi'   => 0,
                    'persen_kelas'  => 0,
                    'detail_mapel'  => [],
                ];
            }
            $stKlsAll->close();
        }

        $stmtProg = @$conn->prepare("
            SELECT
                k.id_kelas,
                k.nama_kelas,
                m.id_mapel,
                m.nama_mapel,
                g.nama_guru,
                (SELECT COUNT(DISTINCT ln.id_siswa)
                 FROM tb_leger_nilai ln
                 JOIN tb_siswa s2 ON s2.id_siswa = ln.id_siswa
                 WHERE s2.id_kelas = k.id_kelas
                   AND ln.id_pelajaran = m.id_mapel
                   AND ln.nilai IS NOT NULL
                   AND (? = '' OR ln.tahun_pelajaran = ?)) AS nilai_terisi
            FROM guru_mapel_kelas gmk
            JOIN tb_kelas k ON k.id_kelas = gmk.id_kelas
            JOIN mapel m ON m.id_mapel = gmk.id_mapel
            JOIN guru g ON g.id_guru = gmk.id_guru
            WHERE k.id_jurusan = ?
            ORDER BY k.nama_kelas ASC, m.nama_mapel ASC
        ");
        if ($stmtProg) {
            $stmtProg->bind_param("ssi", $tahun_aktif, $tahun_aktif, $id_jurusan);
            if ($stmtProg->execute()) {
                $resProg = $stmtProg->get_result();
                while ($rp = $resProg->fetch_assoc()) {
                    $idk = (int)$rp['id_kelas'];
                    if (!isset($progres_per_kelas[$idk])) continue;

                    $totS      = $progres_per_kelas[$idk]['total_siswa'];
                    $nIsi      = min($totS, (int)$rp['nilai_terisi']);
                    $kurang    = max(0, $totS - $nIsi);
                    $pctM      = $totS > 0 ? round(($nIsi / $totS) * 100) : 0;
                    $isLengkap = ($totS > 0 && $nIsi >= $totS);

                    $progres_per_kelas[$idk]['total_mapel']++;
                    if ($isLengkap) {
                        $progres_per_kelas[$idk]['mapel_lengkap']++;
                    } else {
                        $progres_per_kelas[$idk]['mapel_belum']++;
                    }
                    $progres_per_kelas[$idk]['total_slot']  += $totS;
                    $progres_per_kelas[$idk]['slot_terisi'] += $nIsi;

                    $progres_per_kelas[$idk]['detail_mapel'][] = [
                        'nama_mapel'   => $rp['nama_mapel'],
                        'nama_guru'    => $rp['nama_guru'],
                        'nilai_terisi' => $nIsi,
                        'total_siswa'  => $totS,
                        'kurang'       => $kurang,
                        'persen'       => $pctM,
                        'lengkap'      => $isLengkap,
                    ];
                }
            }
            $stmtProg->close();
        }

        foreach ($progres_per_kelas as &$pk) {
            $pk['persen_kelas'] = ($pk['total_slot'] > 0) ? round(($pk['slot_terisi'] / $pk['total_slot']) * 100, 1) : 0;
            if ($pk['total_mapel'] === 0 || $pk['mapel_belum'] > 0) {
                $jumlah_kelas_belum_lengkap++;
            }
        }
        unset($pk);
    }

    ob_start();
    ?>
    <section id="progres-nilai" class="mb-4">
        <div class="kj-card">
            <div class="kj-card-header">
                <div>
                    <h5 class="mb-0 fw-bold"><i class="bi bi-speedometer2 text-primary me-2"></i>Progres Keterisian Nilai per Kelas</h5>
                    <div class="small text-muted">
                        Tahun Pelajaran: <strong><?= htmlspecialchars($tahun_aktif ?: 'Semua') ?></strong> &bull;
                        Berdasarkan mapel yang dimapping di setiap kelas jurusan <?= htmlspecialchars($nama_jurusan ?: '-') ?>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <?php if ($jumlah_kelas_belum_lengkap > 0): ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3 py-2">
                            <i class="bi bi-exclamation-circle me-1"></i><?= $jumlah_kelas_belum_lengkap ?> Kelas Belum Lengkap
                        </span>
                    <?php elseif (!empty($progres_per_kelas)): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3 py-2">
                            <i class="bi bi-check-circle me-1"></i>Semua Kelas Lengkap
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($progres_per_kelas)): ?>
                    <select id="filter-status-progres-kelas" class="form-select form-select-sm rounded-pill px-3" style="width: auto;">
                        <option value="all">Semua Kelas (<?= count($progres_per_kelas) ?>)</option>
                        <option value="belum">Hanya Belum Lengkap</option>
                        <option value="lengkap">Hanya Sudah Lengkap</option>
                    </select>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <?php if (!empty($progres_per_kelas)): ?>
                <table class="table kj-table mb-0" id="tabel-progres-kelas">
                    <thead>
                        <tr>
                            <th style="width:50px">No</th>
                            <th>Kelas</th>
                            <th class="text-center">Siswa</th>
                            <th class="text-center">Mapel Lengkap</th>
                            <th style="min-width:190px;">Keterisian Nilai</th>
                            <th class="text-center">Status</th>
                            <th class="text-end" style="width:130px;">Rincian</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $noK = 1; foreach ($progres_per_kelas as $pk):
                            $isEmptyMap = ($pk['total_mapel'] === 0);
                            $isAllDone  = (!$isEmptyMap && $pk['mapel_belum'] === 0);
                            $statusKey  = $isAllDone ? 'lengkap' : 'belum';
                            $barCls     = $isAllDone ? 'bg-success' : ($pk['persen_kelas'] > 0 ? 'bg-warning' : 'bg-danger');
                            $collapseId = 'detail-kelas-' . (int)$pk['id_kelas'];
                        ?>
                        <tr class="progres-kelas-row" data-status="<?= $statusKey ?>" data-detail-id="<?= $collapseId ?>">
                            <td class="text-muted fw-semibold"><?= $noK++ ?></td>
                            <td class="fw-bold"><?= htmlspecialchars($pk['nama_kelas']) ?></td>
                            <td class="text-center"><?= (int)$pk['total_siswa'] ?></td>
                            <td class="text-center">
                                <?php if ($isEmptyMap): ?>
                                    <span class="text-muted small">0 mapel</span>
                                <?php else: ?>
                                    <span class="fw-bold <?= $isAllDone ? 'text-success' : 'text-danger' ?>"><?= (int)$pk['mapel_lengkap'] ?> / <?= (int)$pk['total_mapel'] ?></span>
                                    <?php if ($pk['mapel_belum'] > 0): ?>
                                        <div class="small text-danger"><?= (int)$pk['mapel_belum'] ?> belum lengkap</div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="fw-semibold"><?= number_format((int)$pk['slot_terisi']) ?> / <?= number_format((int)$pk['total_slot']) ?> nilai</span>
                                    <span class="fw-bold"><?= $pk['persen_kelas'] ?>%</span>
                                </div>
                                <div class="progress" style="height: 7px;">
                                    <div class="progress-bar <?= $barCls ?>" style="width: <?= min(100, $pk['persen_kelas']) ?>%"></div>
                                </div>
                            </td>
                            <td class="text-center">
                                <?php if ($isEmptyMap): ?>
                                    <span class="badge bg-secondary-subtle text-secondary border rounded-pill px-3">Belum Dimapping</span>
                                <?php elseif ($isAllDone): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3"><i class="bi bi-check-circle-fill me-1"></i>Lengkap</span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-3"><i class="bi bi-exclamation-triangle-fill me-1"></i>Belum Lengkap</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if (!$isEmptyMap): ?>
                                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#<?= $collapseId ?>" aria-expanded="false">
                                        <i class="bi bi-list-ul me-1"></i>Detail
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if (!$isEmptyMap): ?>
                        <tr class="collapse bg-light" id="<?= $collapseId ?>" data-parent-status="<?= $statusKey ?>">
                            <td colspan="7" class="p-3">
                                <div class="small fw-bold text-primary mb-2">
                                    <i class="bi bi-diagram-3 me-1"></i>Rincian Mapel &amp; Guru Pengampu &mdash; <?= htmlspecialchars($pk['nama_kelas']) ?>
                                </div>
                                <div class="table-responsive bg-white rounded-3 border">
                                    <table class="table table-sm align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Mata Pelajaran</th>
                                                <th>Guru Pengampu</th>
                                                <th class="text-center">Terisi</th>
                                                <th class="text-center">Kurang</th>
                                                <th class="text-center">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($pk['detail_mapel'] as $dm): ?>
                                            <tr>
                                                <td class="fw-semibold"><?= htmlspecialchars($dm['nama_mapel']) ?></td>
                                                <td class="text-muted"><?= htmlspecialchars($dm['nama_guru']) ?></td>
                                                <td class="text-center fw-semibold"><?= (int)$dm['nilai_terisi'] ?> / <?= (int)$dm['total_siswa'] ?> (<?= $dm['persen'] ?>%)</td>
                                                <td class="text-center">
                                                    <?php if ($dm['kurang'] > 0): ?>
                                                        <span class="badge bg-danger-subtle text-danger rounded-pill px-2">-<?= (int)$dm['kurang'] ?> siswa</span>
                                                    <?php else: ?>
                                                        <span class="text-success small fw-semibold">0</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center">
                                                    <?php if ($dm['lengkap']): ?>
                                                        <span class="badge bg-success rounded-pill px-2">Lengkap</span>
                                                    <?php elseif ($dm['nilai_terisi'] > 0): ?>
                                                        <span class="badge bg-warning text-dark rounded-pill px-2">Sebagian</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger rounded-pill px-2">Belum Diisi</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="text-center text-muted py-4 small">
                    <i class="bi bi-info-circle fs-4 d-block mb-1 opacity-50"></i>
                    Belum ada kelas pada jurusan ini.
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
    return [
        'html' => ob_get_clean(),
        'meta' => [
            'badges' => ['progres' => $jumlah_kelas_belum_lengkap],
        ],
    ];
}
