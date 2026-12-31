<?php
/**
 * Modul SPA: Nilai Rata-Rata & Siswa Terbaik (Berdasarkan Leger Nilai)
 */
function kajur_render_modul_nilai_terbaik(mysqli $conn, array $ctx): array
{
    $id_jurusan        = (int)$ctx['id_jurusan'];
    $nama_jurusan      = (string)$ctx['nama_jurusan'];
    $tahun_aktif       = (string)$ctx['tahun_aktif'];
    $leger_tahun_label = $tahun_aktif !== '' ? 'TP ' . $tahun_aktif : 'Semua Tahun';
    $siswa_avg_rows    = [];

    if ($id_jurusan > 0) {
        $runLegerAvg = function (string $tpFilter) use ($conn, $id_jurusan): array {
            $out = [];
            $st = @$conn->prepare("
                SELECT
                    s.id_siswa,
                    s.nama_siswa,
                    s.nis,
                    k.id_kelas,
                    k.nama_kelas,
                    ROUND(AVG(ln.nilai), 2) AS rata_nilai,
                    COUNT(ln.id_leger) AS jml_nilai
                FROM tb_leger_nilai ln
                JOIN tb_siswa s ON s.id_siswa = ln.id_siswa
                JOIN tb_kelas k ON k.id_kelas = s.id_kelas
                WHERE k.id_jurusan = ?
                  AND ln.nilai IS NOT NULL
                  AND (? = '' OR ln.tahun_pelajaran = ?)
                GROUP BY s.id_siswa, s.nama_siswa, s.nis, k.id_kelas, k.nama_kelas
                ORDER BY rata_nilai DESC, jml_nilai DESC, s.nama_siswa ASC
            ");
            if ($st) {
                $st->bind_param('iss', $id_jurusan, $tpFilter, $tpFilter);
                if ($st->execute()) {
                    $res = $st->get_result();
                    while ($r = $res->fetch_assoc()) $out[] = $r;
                }
                $st->close();
            }
            return $out;
        };

        $siswa_avg_rows = $runLegerAvg($tahun_aktif);
        if (empty($siswa_avg_rows) && $tahun_aktif !== '') {
            $siswa_avg_rows = $runLegerAvg('');
            if (!empty($siswa_avg_rows)) {
                $leger_tahun_label = 'Semua Tahun';
            }
        }
    }

    $avg_jurusan_leger = 0.0;
    $best_jurusan_top3 = array_slice($siswa_avg_rows, 0, 3);
    $best_per_angkatan = [
        'X'   => ['sum' => 0.0, 'cnt' => 0, 'avg' => 0.0, 'best' => null],
        'XI'  => ['sum' => 0.0, 'cnt' => 0, 'avg' => 0.0, 'best' => null],
        'XII' => ['sum' => 0.0, 'cnt' => 0, 'avg' => 0.0, 'best' => null],
    ];
    $best_per_kelas = [];

    if (!empty($siswa_avg_rows)) {
        $sumJur = 0.0;
        foreach ($siswa_avg_rows as $sr) {
            $val = (float)$sr['rata_nilai'];
            $sumJur += $val;

            $nk = trim((string)$sr['nama_kelas']);
            $angk = '';
            if (preg_match('/^(XII|XI|X)\b/i', $nk, $ma)) {
                $angk = strtoupper($ma[1]);
            } elseif (preg_match('/^(12|11|10)\b/', $nk, $ma2)) {
                $mapA = ['10' => 'X', '11' => 'XI', '12' => 'XII'];
                $angk = $mapA[$ma2[1]] ?? '';
            }
            if ($angk !== '' && isset($best_per_angkatan[$angk])) {
                $best_per_angkatan[$angk]['sum'] += $val;
                $best_per_angkatan[$angk]['cnt']++;
                if ($best_per_angkatan[$angk]['best'] === null) {
                    $best_per_angkatan[$angk]['best'] = $sr;
                }
            }

            $idk = (int)$sr['id_kelas'];
            if (!isset($best_per_kelas[$idk])) {
                $best_per_kelas[$idk] = [
                    'nama_kelas' => $nk,
                    'sum'        => 0.0,
                    'cnt'        => 0,
                    'avg'        => 0.0,
                    'best'       => $sr,
                ];
            }
            $best_per_kelas[$idk]['sum'] += $val;
            $best_per_kelas[$idk]['cnt']++;
        }

        $avg_jurusan_leger = round($sumJur / count($siswa_avg_rows), 2);
        foreach ($best_per_angkatan as $ak => $ad) {
            if ($ad['cnt'] > 0) $best_per_angkatan[$ak]['avg'] = round($ad['sum'] / $ad['cnt'], 2);
        }
        foreach ($best_per_kelas as $idk => $kd) {
            if ($kd['cnt'] > 0) $best_per_kelas[$idk]['avg'] = round($kd['sum'] / $kd['cnt'], 2);
        }
        uasort($best_per_kelas, function ($a, $b) {
            return strnatcasecmp($a['nama_kelas'], $b['nama_kelas']);
        });
    }

    ob_start();
    ?>
    <div class="kj-card mb-4" id="nilai-terbaik" style="border-top: 3px solid #d97706;">
        <div class="kj-card-header">
            <div>
                <h5 class="mb-0 fw-bold" style="color:#065f46;">
                    <i class="bi bi-trophy-fill text-warning me-2"></i>Nilai Rata-Rata &amp; Siswa Terbaik (Berdasarkan Leger Nilai)
                </h5>
                <div class="small text-muted">
                    Rekap capaian akademik jurusan <strong><?= htmlspecialchars($nama_jurusan ?: '-') ?></strong> &bull; Sumber: <code>tb_leger_nilai</code> (<?= htmlspecialchars($leger_tahun_label) ?>)
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge rounded-pill px-3 py-2" style="background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0;">
                    Rata-rata Jurusan: <strong><?= number_format($avg_jurusan_leger, 2) ?></strong>
                </span>
                <span class="badge bg-light text-muted border rounded-pill px-3 py-2">
                    <?= number_format(count($siswa_avg_rows)) ?> siswa ternilai
                </span>
            </div>
        </div>

        <div class="p-3 p-lg-4">
            <?php if (empty($siswa_avg_rows)): ?>
                <div class="text-center text-muted py-4">
                    <i class="bi bi-journal-x fs-2 d-block mb-2 opacity-50"></i>
                    Belum ada data nilai leger (<code>tb_leger_nilai</code>) yang tercatat untuk jurusan ini.
                </div>
            <?php else: ?>
                <div class="row g-3 mb-4">
                    <div class="col-lg-5">
                        <div class="h-100 rounded-4 p-3 border" style="background: linear-gradient(135deg, #f0fdf4 0%, #fffbeb 100%); border-color:#fde68a !important;">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="fw-bold" style="color:#065f46;">
                                    <i class="bi bi-award-fill text-warning me-1"></i> Terbaik Per Jurusan (Top 3)
                                </div>
                                <span class="badge bg-warning text-dark rounded-pill">Rata2: <?= number_format($avg_jurusan_leger, 2) ?></span>
                            </div>
                            <div class="d-flex flex-column gap-2">
                                <?php
                                $medals = [
                                    0 => ['label' => '#1', 'bg' => '#f59e0b', 'txt' => '#fff'],
                                    1 => ['label' => '#2', 'bg' => '#94a3b8', 'txt' => '#fff'],
                                    2 => ['label' => '#3', 'bg' => '#b45309', 'txt' => '#fff'],
                                ];
                                foreach ($best_jurusan_top3 as $rkIdx => $top):
                                    $md = $medals[$rkIdx] ?? ['label' => '#' . ($rkIdx + 1), 'bg' => '#065f46', 'txt' => '#fff'];
                                ?>
                                <div class="bg-white rounded-3 p-2 px-3 border d-flex align-items-center justify-content-between gap-2 shadow-sm">
                                    <div class="d-flex align-items-center gap-2 min-w-0">
                                        <span class="badge rounded-circle d-inline-flex align-items-center justify-content-center fw-bold flex-shrink-0"
                                              style="width:30px;height:30px;background:<?= $md['bg'] ?>;color:<?= $md['txt'] ?>;"><?= $md['label'] ?></span>
                                        <div class="min-w-0">
                                            <div class="fw-bold text-dark text-truncate"><?= htmlspecialchars($top['nama_siswa']) ?></div>
                                            <div class="small text-muted">
                                                <?= htmlspecialchars($top['nama_kelas']) ?> &bull; <?= (int)$top['jml_nilai'] ?> nilai
                                            </div>
                                        </div>
                                    </div>
                                    <span class="badge bg-success rounded-pill px-3 py-2 fs-6 flex-shrink-0">
                                        <?= number_format((float)$top['rata_nilai'], 2) ?>
                                    </span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-7">
                        <div class="h-100 rounded-4 p-3 border bg-white">
                            <div class="fw-bold mb-3" style="color:#065f46;">
                                <i class="bi bi-layers-fill text-success me-1"></i> Terbaik Per Angkatan (Tingkat X, XI &amp; XII)
                            </div>
                            <div class="row g-2">
                                <?php
                                $angkStyles = [
                                    'X'   => ['title' => 'Angkatan Kelas X',   'accent' => '#059669', 'bg' => '#ecfdf5'],
                                    'XI'  => ['title' => 'Angkatan Kelas XI',  'accent' => '#0284c7', 'bg' => '#f0f9ff'],
                                    'XII' => ['title' => 'Angkatan Kelas XII', 'accent' => '#d97706', 'bg' => '#fffbeb'],
                                ];
                                foreach ($best_per_angkatan as $ak => $ad):
                                    $stA = $angkStyles[$ak];
                                ?>
                                <div class="col-md-4">
                                    <div class="h-100 rounded-3 p-3 border" style="background:<?= $stA['bg'] ?>; border-top: 3px solid <?= $stA['accent'] ?> !important;">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="fw-bold small" style="color:<?= $stA['accent'] ?>;"><?= $stA['title'] ?></span>
                                            <span class="badge bg-white text-dark border rounded-pill" style="font-size:11px;"><?= $ad['cnt'] ?> siswa</span>
                                        </div>
                                        <?php if ($ad['best']): ?>
                                            <div class="small text-muted">Rata-rata Angkatan</div>
                                            <div class="fs-4 fw-bold text-dark mb-2"><?= number_format($ad['avg'], 2) ?></div>
                                            <div class="bg-white rounded-3 p-2 border">
                                                <div style="font-size:10.5px;" class="text-uppercase fw-bold text-warning-emphasis">
                                                    <i class="bi bi-star-fill text-warning me-1"></i>Terbaik Angkatan
                                                </div>
                                                <div class="fw-bold small text-dark text-truncate" title="<?= htmlspecialchars($ad['best']['nama_siswa']) ?>">
                                                    <?= htmlspecialchars($ad['best']['nama_siswa']) ?>
                                                </div>
                                                <div class="d-flex justify-content-between align-items-center mt-1">
                                                    <span class="badge bg-light text-dark border" style="font-size:11px;"><?= htmlspecialchars($ad['best']['nama_kelas']) ?></span>
                                                    <strong class="text-success small"><?= number_format((float)$ad['best']['rata_nilai'], 2) ?></strong>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="small text-muted py-3 text-center">Belum ada nilai</div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="fw-bold" style="color:#065f46;">
                            <i class="bi bi-mortarboard-fill text-success me-1"></i> Rata-Rata &amp; Siswa Terbaik Tiap Kelas (<?= count($best_per_kelas) ?> Kelas)
                        </div>
                    </div>
                    <div class="table-responsive rounded-3 border">
                        <table class="table kj-table mb-0">
                            <thead>
                                <tr>
                                    <th style="width:55px;">No</th>
                                    <th>Kelas</th>
                                    <th class="text-center">Siswa Ternilai</th>
                                    <th class="text-center">Rata-Rata Kelas</th>
                                    <th>Siswa Terbaik (Peringkat 1 Kelas)</th>
                                    <th class="text-center">Nilai Terbaik</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $noK = 1; foreach ($best_per_kelas as $bk):
                                    $bSw = $bk['best'];
                                ?>
                                <tr>
                                    <td class="text-muted"><?= $noK++ ?></td>
                                    <td><span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3"><?= htmlspecialchars($bk['nama_kelas']) ?></span></td>
                                    <td class="text-center small text-muted"><?= (int)$bk['cnt'] ?> siswa</td>
                                    <td class="text-center fw-bold text-primary"><?= number_format($bk['avg'], 2) ?></td>
                                    <td>
                                        <div class="fw-bold text-dark">
                                            <i class="bi bi-trophy-fill text-warning me-1"></i><?= htmlspecialchars($bSw['nama_siswa']) ?>
                                        </div>
                                        <div class="small text-muted">NIS: <?= htmlspecialchars($bSw['nis'] ?: '-') ?> &bull; <?= (int)$bSw['jml_nilai'] ?> nilai leger</div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-success rounded-pill px-3 py-2 fs-6">
                                            <?= number_format((float)$bSw['rata_nilai'], 2) ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ['html' => ob_get_clean(), 'meta' => []];
}
