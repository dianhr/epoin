<?php
/**
 * Modul SPA: Grafik Ketertiban Kiriman Absensi Kelas
 */
function kajur_render_modul_kiriman_absen(mysqli $conn, array $ctx): array
{
    $id_jurusan   = (int)$ctx['id_jurusan'];
    $nama_jurusan = (string)$ctx['nama_jurusan'];
    $abs_range    = (string)$ctx['abs_range'];

    $abs_range_labels = [
        '30d'   => '30 Hari Terakhir',
        'bulan' => 'Bulan Ini (' . date('M Y') . ')',
        'all'   => 'Semua Data',
    ];
    $abs_range_label = $abs_range_labels[$abs_range] ?? '30 Hari Terakhir';

    $kajur_absensi_kelas = [];
    $kajur_abs_max_hari  = 0;

    if ($id_jurusan > 0) {
        $abs_and_sql = '';
        if ($abs_range === '30d') {
            $abs_and_sql = " AND a.tanggal >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        } elseif ($abs_range === 'bulan') {
            $abs_and_sql = " AND a.tanggal >= DATE_FORMAT(CURDATE(), '%Y-%m-01')";
        }

        $abs_map_kj = [];
        $stAbsKj = @$conn->prepare("
            SELECT s.id_kelas,
                   COUNT(DISTINCT a.tanggal) AS jml_hari_kirim,
                   COUNT(a.id_absen) AS total_record,
                   MAX(a.tanggal) AS tgl_terakhir
            FROM absensi a
            INNER JOIN tb_siswa s ON s.id_siswa = a.id_siswa
            INNER JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE k.id_jurusan = ?
              $abs_and_sql
            GROUP BY s.id_kelas
        ");
        if ($stAbsKj) {
            $stAbsKj->bind_param('i', $id_jurusan);
            if ($stAbsKj->execute()) {
                $resAbsKj = $stAbsKj->get_result();
                while ($rak = $resAbsKj->fetch_assoc()) {
                    $abs_map_kj[(int)$rak['id_kelas']] = [
                        'hari'     => (int)$rak['jml_hari_kirim'],
                        'record'   => (int)$rak['total_record'],
                        'terakhir' => (string)($rak['tgl_terakhir'] ?? '-'),
                    ];
                }
            }
            $stAbsKj->close();
        }

        if ($stKls = @$conn->prepare("SELECT id_kelas, nama_kelas FROM tb_kelas WHERE id_jurusan = ? ORDER BY nama_kelas ASC")) {
            $stKls->bind_param('i', $id_jurusan);
            if ($stKls->execute()) {
                $rKls = $stKls->get_result();
                while ($rk = $rKls->fetch_assoc()) {
                    $idk_a  = (int)$rk['id_kelas'];
                    $info_a = $abs_map_kj[$idk_a] ?? ['hari' => 0, 'record' => 0, 'terakhir' => '-'];
                    if ($info_a['hari'] > $kajur_abs_max_hari) {
                        $kajur_abs_max_hari = $info_a['hari'];
                    }
                    $kajur_absensi_kelas[] = [
                        'kelas'    => (string)$rk['nama_kelas'],
                        'hari'     => $info_a['hari'],
                        'record'   => $info_a['record'],
                        'terakhir' => $info_a['terakhir'],
                    ];
                }
            }
            $stKls->close();
        }

        usort($kajur_absensi_kelas, static function ($a, $b) {
            if ($a['hari'] !== $b['hari']) return $b['hari'] <=> $a['hari'];
            if ($a['record'] !== $b['record']) return $b['record'] <=> $a['record'];
            return strnatcasecmp($a['kelas'], $b['kelas']);
        });
    }

    $kajur_abs_top = $kajur_absensi_kelas[0] ?? null;
    $kajur_abs_low = !empty($kajur_absensi_kelas) ? $kajur_absensi_kelas[count($kajur_absensi_kelas) - 1] : null;
    $kajur_abs_payload = [
        'items'    => $kajur_absensi_kelas,
        'max_hari' => $kajur_abs_max_hari,
        'range'    => $abs_range_label,
    ];

    ob_start();
    ?>
    <section id="kiriman-absen" class="mb-4">
        <div class="kj-card" style="border-top: 3px solid #0284c7;">
            <div class="kj-card-header">
                <div>
                    <h5 class="mb-0 fw-bold" style="color:#065f46;">
                        <i class="bi bi-calendar2-check-fill text-primary me-2"></i>Ketertiban Kiriman Absensi Kelas
                    </h5>
                    <div class="small text-muted">
                        Jurusan <strong><?= htmlspecialchars($nama_jurusan ?: '-') ?></strong> &bull;
                        Periode: <strong><?= htmlspecialchars($abs_range_label) ?></strong> &bull; Urut Paling Tertib &rarr; Paling Sedikit
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <select id="kjAbsRangeSelect" class="form-select form-select-sm rounded-pill" style="width:auto;">
                        <option value="30d" <?= $abs_range === '30d' ? 'selected' : '' ?>>30 Hari Terakhir</option>
                        <option value="bulan" <?= $abs_range === 'bulan' ? 'selected' : '' ?>>Bulan Ini</option>
                        <option value="all" <?= $abs_range === 'all' ? 'selected' : '' ?>>Semua Data</option>
                    </select>
                </div>
            </div>
            <div class="p-3 p-lg-4">
                <?php if (empty($kajur_absensi_kelas)): ?>
                    <div class="text-center text-muted py-4">
                        <i class="bi bi-calendar-x fs-2 d-block mb-2 opacity-50"></i>
                        Belum ada data kelas pada jurusan ini.
                    </div>
                <?php else: ?>
                    <div class="row g-2 mb-3">
                        <?php if ($kajur_abs_top): ?>
                        <div class="col-12 col-md-6">
                            <div class="border rounded-3 px-3 py-2 bg-success-subtle bg-opacity-25 d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="small text-success fw-bold"><i class="bi bi-trophy-fill me-1"></i>Kelas Paling Tertib Kirim Absen</div>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($kajur_abs_top['kelas']) ?></div>
                                </div>
                                <span class="badge bg-success rounded-pill px-3 py-2"><?= (int)$kajur_abs_top['hari'] ?> hari kirim</span>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if ($kajur_abs_low): ?>
                        <div class="col-12 col-md-6">
                            <div class="border rounded-3 px-3 py-2 bg-danger-subtle bg-opacity-25 d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="small text-danger fw-bold"><i class="bi bi-exclamation-circle-fill me-1"></i>Kelas Paling Sedikit Kirim Absen</div>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($kajur_abs_low['kelas']) ?></div>
                                </div>
                                <span class="badge bg-danger rounded-pill px-3 py-2"><?= (int)$kajur_abs_low['hari'] ?> hari kirim</span>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div style="position:relative; height:<?= max(250, min(460, count($kajur_absensi_kelas) * 28)) ?>px;">
                        <canvas id="chartKjAbsensiKelas"></canvas>
                    </div>
                    <div class="d-flex flex-wrap gap-3 mt-2 small text-muted">
                        <span><span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:#10b981;"></span>Tertib (&ge; 75% dari tertinggi)</span>
                        <span><span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:#f59e0b;"></span>Cukup (40% &ndash; 74%)</span>
                        <span><span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:#ef4444;"></span>Kurang Tertib / Belum Kirim (&lt; 40%)</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
    return [
        'html' => ob_get_clean(),
        'meta' => ['abs_payload' => $kajur_abs_payload],
    ];
}
