<?php
/**
 * Modul SPA: Beranda / Ringkasan KPI + Badge Sidebar
 */
function kajur_render_modul_beranda(mysqli $conn, array $ctx): array
{
    $id_jurusan   = (int)$ctx['id_jurusan'];
    $nama_jurusan = (string)$ctx['nama_jurusan'];
    $tgl_mulai    = (string)$ctx['tgl_mulai'];
    $tgl_selesai  = (string)$ctx['tgl_selesai'];
    $tahun_aktif  = (string)$ctx['tahun_aktif'];

    $total_siswa_jurusan   = 0;
    $total_hadir_kumulatif = 0;
    $total_catatan_absen   = 0;
    $total_pkl             = 0;
    $total_pkl_dinilai     = 0;
    $total_dudi            = 0;
    $cnt_alert             = 0;
    $jml_kelas_belum       = 0;

    if ($id_jurusan > 0) {
        // Total siswa jurusan
        if ($stS = @$conn->prepare("SELECT COUNT(*) AS cnt FROM tb_siswa s JOIN tb_kelas k ON k.id_kelas = s.id_kelas WHERE k.id_jurusan = ?")) {
            $stS->bind_param('i', $id_jurusan);
            if ($stS->execute()) {
                $total_siswa_jurusan = (int)($stS->get_result()->fetch_assoc()['cnt'] ?? 0);
            }
            $stS->close();
        }

        // Ringkasan kehadiran kumulatif
        if ($stA = @$conn->prepare("
            SELECT
                SUM(CASE WHEN UPPER(TRIM(a.status)) IN ('H', 'HADIR') THEN 1 ELSE 0 END) AS hadir,
                SUM(CASE WHEN UPPER(TRIM(a.status)) IN ('H', 'HADIR', 'S', 'SAKIT', 'I', 'IZIN', 'A', 'ALPA', 'ALPHA') THEN 1 ELSE 0 END) AS total_rec
            FROM absensi a
            JOIN tb_siswa s ON s.id_siswa = a.id_siswa
            JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE k.id_jurusan = ? AND DATE(a.tanggal) BETWEEN ? AND ?
        ")) {
            $stA->bind_param('iss', $id_jurusan, $tgl_mulai, $tgl_selesai);
            if ($stA->execute()) {
                $ra = $stA->get_result()->fetch_assoc();
                $total_hadir_kumulatif = (int)($ra['hadir'] ?? 0);
                $total_catatan_absen   = (int)($ra['total_rec'] ?? 0);
            }
            $stA->close();
        }

        // Ringkasan PKL & DUDI
        $schemaErr = kajur_ensure_pkl_columns($conn);
        if ($schemaErr === '' && ($stP = @$conn->prepare("
            SELECT
                COUNT(*) AS tot_pkl,
                SUM(CASE WHEN dp.nilai_pkl IS NOT NULL AND dp.nilai_pkl != '' THEN 1 ELSE 0 END) AS dinilai,
                COUNT(DISTINCT dp.id_perusahaan) AS tot_dudi
            FROM data_pkl dp
            JOIN tb_siswa s ON s.id_siswa = dp.id_siswa
            JOIN tb_kelas k ON k.id_kelas = s.id_kelas
            WHERE k.id_jurusan = ?
        "))) {
            $stP->bind_param('i', $id_jurusan);
            if ($stP->execute()) {
                $rp = $stP->get_result()->fetch_assoc();
                $total_pkl         = (int)($rp['tot_pkl'] ?? 0);
                $total_pkl_dinilai = (int)($rp['dinilai'] ?? 0);
                $total_dudi        = (int)($rp['tot_dudi'] ?? 0);
            }
            $stP->close();
        }

        // Badge peringatan dini (Top 10 alpha + Top 10 poin)
        $cntAlpha = 0;
        if ($stAl = @$conn->prepare("
            SELECT COUNT(*) AS cnt FROM (
                SELECT s.id_siswa
                FROM tb_siswa s
                JOIN tb_kelas k ON k.id_kelas = s.id_kelas
                JOIN absensi a ON a.id_siswa = s.id_siswa AND DATE(a.tanggal) BETWEEN ? AND ?
                WHERE k.id_jurusan = ? AND UPPER(TRIM(a.status)) IN ('A', 'ALPA', 'ALPHA')
                GROUP BY s.id_siswa
                LIMIT 10
            ) t
        ")) {
            $stAl->bind_param('ssi', $tgl_mulai, $tgl_selesai, $id_jurusan);
            if ($stAl->execute()) $cntAlpha = (int)($stAl->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stAl->close();
        }
        $cntPoin = 0;
        if ($stPn = @$conn->prepare("
            SELECT COUNT(*) AS cnt FROM (
                SELECT s.id_siswa
                FROM tb_siswa s
                JOIN tb_kelas k ON k.id_kelas = s.id_kelas
                JOIN poin p ON p.id_siswa = s.id_siswa
                WHERE k.id_jurusan = ?
                GROUP BY s.id_siswa
                HAVING COALESCE(SUM(p.poin), 0) > 0
                LIMIT 10
            ) t
        ")) {
            $stPn->bind_param('i', $id_jurusan);
            if ($stPn->execute()) $cntPoin = (int)($stPn->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stPn->close();
        }
        $cnt_alert = $cntAlpha + $cntPoin;

        // Jumlah kelas yang progres nilainya belum lengkap
        $kelasSiswa = [];
        if ($stKs = @$conn->prepare("
            SELECT k.id_kelas, (SELECT COUNT(*) FROM tb_siswa s WHERE s.id_kelas = k.id_kelas) AS tot_s
            FROM tb_kelas k WHERE k.id_jurusan = ?
        ")) {
            $stKs->bind_param('i', $id_jurusan);
            if ($stKs->execute()) {
                $rKs = $stKs->get_result();
                while ($row = $rKs->fetch_assoc()) {
                    $kelasSiswa[(int)$row['id_kelas']] = ['tot_s' => (int)$row['tot_s'], 'tot_m' => 0, 'belum' => 0];
                }
            }
            $stKs->close();
        }
        if (!empty($kelasSiswa) && ($stPr = @$conn->prepare("
            SELECT k.id_kelas,
                   (SELECT COUNT(DISTINCT ln.id_siswa)
                    FROM tb_leger_nilai ln
                    JOIN tb_siswa s2 ON s2.id_siswa = ln.id_siswa
                    WHERE s2.id_kelas = k.id_kelas
                      AND ln.id_pelajaran = gmk.id_mapel
                      AND ln.nilai IS NOT NULL
                      AND (? = '' OR ln.tahun_pelajaran = ?)) AS terisi
            FROM guru_mapel_kelas gmk
            JOIN tb_kelas k ON k.id_kelas = gmk.id_kelas
            WHERE k.id_jurusan = ?
        "))) {
            $stPr->bind_param('ssi', $tahun_aktif, $tahun_aktif, $id_jurusan);
            if ($stPr->execute()) {
                $rPr = $stPr->get_result();
                while ($row = $rPr->fetch_assoc()) {
                    $idk = (int)$row['id_kelas'];
                    if (!isset($kelasSiswa[$idk])) continue;
                    $kelasSiswa[$idk]['tot_m']++;
                    if ($kelasSiswa[$idk]['tot_s'] <= 0 || (int)$row['terisi'] < $kelasSiswa[$idk]['tot_s']) {
                        $kelasSiswa[$idk]['belum']++;
                    }
                }
            }
            $stPr->close();
        }
        foreach ($kelasSiswa as $ks) {
            if ($ks['tot_m'] === 0 || $ks['belum'] > 0) {
                $jml_kelas_belum++;
            }
        }
    }

    $persen_hadir_kumulatif = $total_catatan_absen > 0
        ? round(($total_hadir_kumulatif / $total_catatan_absen) * 100, 1)
        : 0;

    ob_start();
    ?>
    <!-- 5 Pilar Pancawaluya Jawa Barat -->
    <div class="pw-pillars">
        <div class="pw-pillar">
            <span class="pw-pillar-ico" style="background:#ecfdf5; color:#059669;"><i class="bi bi-heart-pulse-fill"></i></span>
            <div>
                <div class="pw-pillar-name">Cageur</div>
                <div class="pw-pillar-sub">Bengkel &amp; Kelas Sehat</div>
            </div>
        </div>
        <div class="pw-pillar">
            <span class="pw-pillar-ico" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-people-fill"></i></span>
            <div>
                <div class="pw-pillar-name">Bageur</div>
                <div class="pw-pillar-sub">Karakter &amp; Etos Kerja</div>
            </div>
        </div>
        <div class="pw-pillar">
            <span class="pw-pillar-ico" style="background:#fffbeb; color:#d97706;"><i class="bi bi-shield-check"></i></span>
            <div>
                <div class="pw-pillar-name">Bener</div>
                <div class="pw-pillar-sub">Disiplin &amp; Integritas</div>
            </div>
        </div>
        <div class="pw-pillar">
            <span class="pw-pillar-ico" style="background:#f0fdfa; color:#0d9488;"><i class="bi bi-cpu-fill"></i></span>
            <div>
                <div class="pw-pillar-name">Pinter</div>
                <div class="pw-pillar-sub">Kompeten &amp; Siap Kerja</div>
            </div>
        </div>
        <div class="pw-pillar">
            <span class="pw-pillar-ico" style="background:#fff7ed; color:#ea580c;"><i class="bi bi-lightning-charge-fill"></i></span>
            <div>
                <div class="pw-pillar-name">Singer</div>
                <div class="pw-pillar-sub">Terampil &amp; Inovatif</div>
            </div>
        </div>
    </div>

    <!-- Ringkasan KPI -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="kj-stat-card">
                <div>
                    <div class="small text-muted fw-semibold">Total Siswa</div>
                    <div class="fs-3 fw-bold"><?= number_format($total_siswa_jurusan) ?></div>
                </div>
                <div class="kj-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="bi bi-people-fill"></i></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kj-stat-card">
                <div>
                    <div class="small text-muted fw-semibold">Kehadiran Kumulatif</div>
                    <div class="fs-3 fw-bold text-success"><?= $persen_hadir_kumulatif ?>%</div>
                    <div class="small text-muted"><?= number_format($total_hadir_kumulatif) ?> hadir</div>
                </div>
                <div class="kj-stat-icon" style="background:#ecfdf5; color:#059669;"><i class="bi bi-check-circle-fill"></i></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kj-stat-card">
                <div>
                    <div class="small text-muted fw-semibold">Siswa PKL</div>
                    <div class="fs-3 fw-bold text-primary"><?= number_format($total_pkl) ?></div>
                </div>
                <div class="kj-stat-icon" style="background:#fffbeb; color:#d97706;"><i class="bi bi-briefcase-fill"></i></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="kj-stat-card">
                <div>
                    <div class="small text-muted fw-semibold">PKL Dinilai</div>
                    <div class="fs-3 fw-bold text-dark"><?= $total_pkl_dinilai ?> <span class="fs-6 text-muted fw-normal">/ <?= $total_pkl ?></span></div>
                </div>
                <div class="kj-stat-icon" style="background:#f5f3ff; color:#7c3aed;"><i class="bi bi-award-fill"></i></div>
            </div>
        </div>
    </div>

    <!-- Akses Cepat Modul SPA -->
    <div class="kj-card">
        <div class="kj-card-header">
            <div>
                <h5 class="mb-0 fw-bold" style="color:#065f46;">
                    <i class="bi bi-grid-fill text-warning me-2"></i>Navigasi Cepat Modul Program Keahlian
                </h5>
                <div class="small text-muted">
                    Pilih modul di bawah ini atau melalui sidebar untuk memuat data jurusan <strong><?= htmlspecialchars($nama_jurusan ?: '-') ?></strong> secara instan tanpa reload halaman.
                </div>
            </div>
        </div>
        <div class="p-3 p-lg-4">
            <div class="row g-3">
                <div class="col-6 col-md-4 col-xl-3">
                    <button type="button" class="kj-quick-tile" data-kj-nav="#nilai-terbaik">
                        <span class="kj-quick-ico" style="background:#fffbeb;color:#d97706;"><i class="bi bi-trophy-fill"></i></span>
                        <div class="fw-bold text-dark small">Nilai Terbaik</div>
                        <div class="text-muted" style="font-size:11.5px;">Top jurusan, angkatan &amp; kelas</div>
                    </button>
                </div>
                <div class="col-6 col-md-4 col-xl-3">
                    <button type="button" class="kj-quick-tile" data-kj-nav="#kiriman-absen">
                        <span class="kj-quick-ico" style="background:#eff6ff;color:#0284c7;"><i class="bi bi-calendar2-check-fill"></i></span>
                        <div class="fw-bold text-dark small">Kiriman Absen</div>
                        <div class="text-muted" style="font-size:11.5px;">Grafik ketertiban kelas</div>
                    </button>
                </div>
                <div class="col-6 col-md-4 col-xl-3">
                    <button type="button" class="kj-quick-tile" data-kj-nav="#rekap">
                        <span class="kj-quick-ico" style="background:#ecfdf5;color:#059669;"><i class="bi bi-bar-chart-line-fill"></i></span>
                        <div class="fw-bold text-dark small">Kehadiran Siswa</div>
                        <div class="text-muted" style="font-size:11.5px;">Rekap kumulatif per kelas</div>
                    </button>
                </div>
                <div class="col-6 col-md-4 col-xl-3">
                    <button type="button" class="kj-quick-tile" data-kj-nav="#kehadiran-guru">
                        <span class="kj-quick-ico" style="background:#f0f9ff;color:#0ea5e9;"><i class="bi bi-person-workspace"></i></span>
                        <div class="fw-bold text-dark small">Kehadiran Guru</div>
                        <div class="text-muted" style="font-size:11.5px;">Produktif &amp; Umum</div>
                    </button>
                </div>
                <div class="col-6 col-md-4 col-xl-3">
                    <button type="button" class="kj-quick-tile" data-kj-nav="#peringatan-dini">
                        <span class="kj-quick-ico" style="background:#fef2f2;color:#dc2626;"><i class="bi bi-exclamation-triangle-fill"></i></span>
                        <div class="fw-bold text-dark small">Peringatan Dini</div>
                        <div class="text-muted" style="font-size:11.5px;"><?= $cnt_alert ?> indikasi alpha/poin</div>
                    </button>
                </div>
                <div class="col-6 col-md-4 col-xl-3">
                    <button type="button" class="kj-quick-tile" data-kj-nav="#progres-nilai">
                        <span class="kj-quick-ico" style="background:#fff7ed;color:#ea580c;"><i class="bi bi-speedometer2"></i></span>
                        <div class="fw-bold text-dark small">Progres Nilai</div>
                        <div class="text-muted" style="font-size:11.5px;"><?= $jml_kelas_belum ?> kelas belum lengkap</div>
                    </button>
                </div>
                <div class="col-6 col-md-4 col-xl-3">
                    <button type="button" class="kj-quick-tile" data-kj-nav="#sebaran-dudi">
                        <span class="kj-quick-ico" style="background:#f5f3ff;color:#7c3aed;"><i class="bi bi-building-fill"></i></span>
                        <div class="fw-bold text-dark small">Sebaran DUDI</div>
                        <div class="text-muted" style="font-size:11.5px;"><?= $total_dudi ?> perusahaan mitra</div>
                    </button>
                </div>
                <div class="col-6 col-md-4 col-xl-3">
                    <button type="button" class="kj-quick-tile" data-kj-nav="#nilai-pkl">
                        <span class="kj-quick-ico" style="background:#ecfdf5;color:#065f46;"><i class="bi bi-briefcase-fill"></i></span>
                        <div class="fw-bold text-dark small">Input Nilai PKL</div>
                        <div class="text-muted" style="font-size:11.5px;"><?= $total_pkl_dinilai ?> / <?= $total_pkl ?> dinilai</div>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php
    $html = ob_get_clean();

    return [
        'html' => $html,
        'meta' => [
            'badges' => [
                'alert'   => $cnt_alert,
                'progres' => $jml_kelas_belum,
                'dudi'    => $total_dudi,
                'pkl'     => $total_pkl,
            ],
        ],
    ];
}
