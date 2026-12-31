<?php
/**
 * Shared UI Partial untuk Kotak Saran Siswa per Unit (BP/BK, Kesiswaan, Hubin, Kurikulum).
 * Variabel yang diharapkan sebelum include:
 * - $conn                : koneksi mysqli
 * - $saran_unit_key      : 'bk' | 'kesiswaan' | 'hubin' | 'kurikulum'
 * - $saran_api_url       : path relatif ke ajax/kotak_saran_unit.php (default '../../ajax/kotak_saran_unit.php')
 * - $saran_refresh_mode  : 'bk' | 'kesiswaan' | 'kurikulum' | 'reload'
 */
require_once __DIR__ . '/bk_kotak_saran_db.php';
require_once __DIR__ . '/bk_saran_assistant_helper.php';

bk_kotak_saran_ensure_tables($conn);

$unitKey     = bk_saran_normalize_unit($saran_unit_key ?? 'bk');
$unitMeta    = bk_saran_unit_meta($unitKey);
$apiUrl      = $saran_api_url ?? '../../ajax/kotak_saran_unit.php';
$refreshMode = $saran_refresh_mode ?? 'reload';

$unitData     = bk_saran_fetch_unit_data($conn, $unitKey, 150);
$rekap_saran  = $unitData['rekap'];
$daftar_saran = $unitData['items'];
$wrapId       = 'ksUnitWrap_' . $unitKey;
?>
<style>
    .ks-unit-survey-card {
        background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 16px;
        height: 100%; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
    }
    .ks-unit-score-big { font-size: 1.55rem; font-weight: 800; color: #0f172a; line-height: 1.1; }
    .ks-unit-panel {
        background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.05);
    }
    .ks-unit-panel-head {
        padding: 16px 20px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;
        display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;
    }
    .ks-unit-score-mini {
        display: inline-block; font-size: 0.72rem; font-weight: 700; padding: 2px 7px;
        border-radius: 999px; margin: 2px 2px 2px 0; background: #ecfdf5; color: #065f46;
    }
    .ks-unit-score-mini.mid { background: #fef3c7; color: #92400e; }
    .ks-unit-score-mini.low { background: #fee2e2; color: #991b1b; }
</style>

<div id="<?= htmlspecialchars($wrapId) ?>">
    <!-- 4 Indikator Survei Kelas Aman -->
    <div class="row g-3 mb-4">
        <?php
        $indikator_cards = [
            ['title' => 'Pembelajaran Kelas Aman', 'desc' => 'Kelas terasa aman & nyaman', 'score' => $rekap_saran['avg_aman'], 'icon' => 'bi-shield-check'],
            ['title' => 'Tanpa Hukuman Fisik / Merendahkan', 'desc' => 'Bebas kekerasan fisik & verbal', 'score' => $rekap_saran['avg_tanpa_hukuman'], 'icon' => 'bi-heart-pulse-fill'],
            ['title' => 'Kemampuan Siswa Bertanya', 'desc' => 'Keberanian bertanya di kelas', 'score' => $rekap_saran['avg_bertanya'], 'icon' => 'bi-hand-index-thumb-fill'],
            ['title' => 'Respon Ramah Guru', 'desc' => 'Guru menghargai pertanyaan siswa', 'score' => $rekap_saran['avg_respon'], 'icon' => 'bi-chat-dots-fill'],
        ];
        foreach ($indikator_cards as $ic):
            $pct = $rekap_saran['total'] > 0 ? min(100, round(($ic['score'] / 5) * 100)) : 0;
            $lbl = $rekap_saran['total'] > 0 ? bk_skor_label($ic['score']) : ['Belum Ada Data', 'secondary'];
        ?>
        <div class="col-md-6 col-xl-3">
            <div class="ks-unit-survey-card">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="badge bg-<?= $lbl[1] ?>-subtle text-<?= $lbl[1] ?> rounded-pill"><?= $lbl[0] ?></span>
                    <i class="bi <?= $ic['icon'] ?> fs-5" style="color: <?= $unitMeta['color'] ?>;"></i>
                </div>
                <div class="fw-bold text-dark" style="font-size:0.92rem;"><?= htmlspecialchars($ic['title']) ?></div>
                <div class="small text-muted mb-2"><?= htmlspecialchars($ic['desc']) ?></div>
                <div class="d-flex align-items-baseline gap-1 mb-2">
                    <span class="ks-unit-score-big"><?= number_format($ic['score'], 2) ?></span>
                    <span class="small text-muted">/ 5.00</span>
                </div>
                <div class="progress rounded-pill" style="height:8px; background:#edf3f1;">
                    <div class="progress-bar bg-<?= $lbl[1] ?> rounded-pill" style="width:<?= $pct ?>%;"></div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Tabel Rekapitulasi Kotak Saran Unit -->
    <div class="ks-unit-panel">
        <div class="ks-unit-panel-head">
            <div>
                <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="bi <?= $unitMeta['icon'] ?>" style="color: <?= $unitMeta['color'] ?>;"></i>
                    Kotak Saran Siswa &mdash; <?= htmlspecialchars($unitMeta['label']) ?>
                    <?php if ($rekap_saran['baru'] > 0): ?>
                        <span class="badge bg-danger rounded-pill" style="font-size:0.72rem;"><?= (int)$rekap_saran['baru'] ?> Baru</span>
                    <?php endif; ?>
                </h5>
                <small class="text-muted"><?= htmlspecialchars($unitMeta['desc']) ?>. Jika siswa salah memilih tujuan, Anda dapat mengalihkannya ke unit yang tepat.</small>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <select class="form-select form-select-sm ks-unit-filter-urgensi" style="width:auto;" onchange="ksUnitFilterTable('<?= htmlspecialchars($wrapId) ?>')">
                    <option value="">Semua Urgensi</option>
                    <option value="darurat">Darurat</option>
                    <option value="tinggi">Prioritas Tinggi</option>
                    <option value="normal">Normal</option>
                </select>
                <select class="form-select form-select-sm ks-unit-filter-status" style="width:auto;" onchange="ksUnitFilterTable('<?= htmlspecialchars($wrapId) ?>')">
                    <option value="">Semua Status</option>
                    <option value="baru">Baru</option>
                    <option value="dibaca">Sudah Dibaca</option>
                    <option value="ditindaklanjuti">Ditindaklanjuti</option>
                </select>
                <input type="search" class="form-control form-control-sm ks-unit-filter-cari" style="width:220px;" placeholder="Cari saran / kelas / topik..." oninput="ksUnitFilterTable('<?= htmlspecialchars($wrapId) ?>')">
            </div>
        </div>

        <?php if (empty($daftar_saran)): ?>
            <div class="p-5 text-center text-muted">
                <i class="bi bi-chat-heart fs-1 d-block mb-2 opacity-50"></i>
                Belum ada kotak saran atau pertanyaan siswa yang ditujukan ke <strong><?= htmlspecialchars($unitMeta['label']) ?></strong>.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 ks-unit-table">
                    <thead class="table-light">
                        <tr class="small text-uppercase text-muted">
                            <th>Tanggal</th>
                            <th>Pengirim &amp; Kelas</th>
                            <th>Skor Survei (1&ndash;5)</th>
                            <th>Kotak Saran &amp; Topik</th>
                            <th>Status</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($daftar_saran as $sr):
                            $st = $sr['status_tindak_lanjut'];
                            $st_badge = $st === 'ditindaklanjuti' ? ['Ditindaklanjuti', 'success'] : ($st === 'dibaca' ? ['Dibaca', 'primary'] : ['Baru', 'warning']);
                            $urg = (string)($sr['urgensi'] ?? 'normal');
                            $katAi = (string)($sr['kategori_ai'] ?? 'umum');
                            $katMeta = bk_saran_kategori_meta($katAi);
                            $jmlPesan = (int)($sr['jml_pesan'] ?? 0);
                            $scores = [
                                ['Aman', (int)$sr['skor_kelas_aman']],
                                ['Tanpa Hukuman', (int)$sr['skor_tanpa_hukuman']],
                                ['Bertanya', (int)$sr['skor_berani_bertanya']],
                                ['Respon Guru', (int)$sr['skor_respon_guru']],
                            ];
                            $pengirimLabel = !empty($sr['is_anonim'])
                                ? ('Siswa Anonim (' . ($sr['nama_kelas'] ?? '-') . ')')
                                : (($sr['nama_siswa'] ?? '-') . ' (' . ($sr['nama_kelas'] ?? '-') . ')');
                            $saran_payload = htmlspecialchars(json_encode([
                                'id_saran'   => (int)$sr['id_saran'],
                                'unit_key'   => $unitKey,
                                'unit_label' => $unitMeta['label'],
                                'status'     => $st,
                                'catatan_bk' => (string)($sr['catatan_bk'] ?? ''),
                                'pengirim'   => $pengirimLabel,
                                'mapel'      => (string)($sr['mapel_terkait'] ?? ''),
                                'saran'      => (string)($sr['saran_masukan'] ?? ''),
                            ]), ENT_QUOTES, 'UTF-8');
                            $has_reply = !empty($sr['catatan_bk']);
                        ?>
                        <tr data-status="<?= htmlspecialchars($st) ?>" data-urgensi="<?= htmlspecialchars($urg) ?>">
                            <td class="text-nowrap small">
                                <strong><?= date('d M Y', strtotime($sr['created_at'])) ?></strong><br>
                                <span class="text-muted"><?= date('H:i', strtotime($sr['created_at'])) ?> WIB</span>
                            </td>
                            <td>
                                <?php if (!empty($sr['is_anonim'])): ?>
                                    <span class="badge bg-dark-subtle text-dark"><i class="bi bi-incognito me-1"></i>Siswa Anonim</span>
                                <?php else: ?>
                                    <strong><?= htmlspecialchars($sr['nama_siswa'] ?? '-') ?></strong>
                                <?php endif; ?>
                                <div class="small text-muted"><?= htmlspecialchars($sr['nama_kelas'] ?? '-') ?></div>
                            </td>
                            <td style="min-width:200px;">
                                <?php foreach ($scores as $sc):
                                    $cls = $sc[1] <= 2 ? 'low' : ($sc[1] === 3 ? 'mid' : '');
                                ?>
                                    <span class="ks-unit-score-mini <?= $cls ?>"><?= $sc[0] ?>: <?= $sc[1] ?></span>
                                <?php endforeach; ?>
                            </td>
                            <td style="max-width:340px;">
                                <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                    <?php if ($urg === 'darurat'): ?>
                                        <span class="badge bg-danger text-white rounded-pill" style="font-size:0.68rem;"><i class="bi bi-exclamation-octagon-fill me-1"></i>DARURAT</span>
                                    <?php elseif ($urg === 'tinggi'): ?>
                                        <span class="badge bg-warning text-dark rounded-pill" style="font-size:0.68rem;"><i class="bi bi-exclamation-triangle-fill me-1"></i>Prioritas Tinggi</span>
                                    <?php endif; ?>
                                    <span class="badge bg-<?= $katMeta[1] ?>-subtle text-<?= $katMeta[1] ?> border rounded-pill" style="font-size:0.68rem;"><?= htmlspecialchars($katMeta[0]) ?></span>
                                    <?php if ($jmlPesan > 0): ?>
                                        <span class="badge bg-info-subtle text-info-emphasis rounded-pill" style="font-size:0.68rem;"><i class="bi bi-chat-dots-fill me-1"></i><?= $jmlPesan ?> pesan</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($sr['mapel_terkait'])): ?>
                                    <div class="small fw-bold text-success mb-1"><i class="bi bi-tag me-1"></i><?= htmlspecialchars($sr['mapel_terkait']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($sr['nama_guru_favorit'])): ?>
                                    <div class="small text-warning-emphasis fw-semibold mb-1"><i class="bi bi-star-fill text-warning me-1"></i>Guru Favorit: <?= htmlspecialchars($sr['nama_guru_favorit']) ?></div>
                                <?php endif; ?>
                                <div class="small text-dark" style="white-space:pre-line;">
                                    <?= !empty($sr['saran_masukan']) ? htmlspecialchars($sr['saran_masukan']) : '<span class="text-muted fst-italic">(Hanya mengisi skor survei)</span>' ?>
                                </div>
                                <?php if (!empty($sr['catatan_bk'])): ?>
                                    <div class="small mt-2 p-2 rounded" style="background:#ecfdf5;color:#065f46;border:1px solid #bbf7d0;">
                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                                            <strong><i class="bi bi-reply-fill me-1"></i>Respon <?= htmlspecialchars($sr['respon_oleh'] ?: $unitMeta['petugas']) ?></strong>
                                            <span class="badge <?= !empty($sr['is_read_siswa']) ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>" style="font-size:0.68rem;">
                                                <?= !empty($sr['is_read_siswa']) ? 'Dibaca siswa' : 'Terkirim ke akun siswa' ?>
                                            </span>
                                        </div>
                                        <div style="white-space:pre-line;"><?= htmlspecialchars($sr['catatan_bk']) ?></div>
                                        <?php if (!empty($sr['respon_at'])): ?>
                                            <div class="text-muted mt-1" style="font-size:0.72rem;"><?= date('d M Y H:i', strtotime($sr['respon_at'])) ?> WIB</div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge text-bg-<?= $st_badge[1] ?>"><?= $st_badge[0] ?></span>
                            </td>
                            <td class="text-center text-nowrap">
                                <div class="d-inline-flex flex-column flex-sm-row gap-1">
                                    <button type="button"
                                            class="btn btn-sm <?= $has_reply ? 'btn-outline-success' : 'btn-success' ?> rounded-pill px-3"
                                            data-saran="<?= $saran_payload ?>"
                                            data-api="<?= htmlspecialchars($apiUrl) ?>"
                                            data-refresh="<?= htmlspecialchars($refreshMode) ?>"
                                            onclick="ksUnitOpenReply(this)">
                                        <i class="bi bi-chat-text-fill me-1"></i><?= $has_reply ? 'Obrolan' : 'Respon' ?>
                                    </button>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary rounded-pill px-2"
                                            title="Alihkan ke unit lain (BK / Kesiswaan / Hubin / Kurikulum)"
                                            data-saran="<?= $saran_payload ?>"
                                            data-api="<?= htmlspecialchars($apiUrl) ?>"
                                            data-refresh="<?= htmlspecialchars($refreshMode) ?>"
                                            onclick="ksUnitOpenTransfer(this)">
                                        <i class="bi bi-arrow-left-right me-1"></i>Alihkan
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
