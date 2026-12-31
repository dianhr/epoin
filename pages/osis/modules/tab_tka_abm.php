        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
            <a href="dashboard.php" style="display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border-radius:999px; background:#fff; color:#0b6e63; border:1.5px solid #0b6e63; font-weight:700; font-size:0.86rem; text-decoration:none; box-shadow:0 2px 8px rgba(11,110,99,0.08);">
                <i class="bi bi-arrow-left-circle-fill"></i> Kembali ke Beranda
            </a>
        </div>
        <?php if ($has_tka_or_abm): ?>
        <div id="hasil-tka-abm-section" style="margin-bottom: 24px;">
            <?php if ($siswa_nilai_tka !== null):
                $tka_wajib = [
                    ['group' => 'Wajib',     'icon' => 'bi-book-half',         'label' => 'Bahasa Indonesia', 'nilai' => $siswa_nilai_tka['bind_nilai'], 'pred' => $siswa_nilai_tka['bind_predikat']],
                    ['group' => 'Wajib',     'icon' => 'bi-translate',         'label' => 'Bahasa Inggris',   'nilai' => $siswa_nilai_tka['bing_nilai'], 'pred' => $siswa_nilai_tka['bing_predikat']],
                    ['group' => 'Wajib',     'icon' => 'bi-calculator-fill',   'label' => 'Matematika',       'nilai' => $siswa_nilai_tka['mat_nilai'],  'pred' => $siswa_nilai_tka['mat_predikat']],
                ];
                $tka_pilihan = [
                    ['group' => 'Pilihan 1', 'icon' => 'bi-cpu-fill',          'label' => $siswa_nilai_tka['pil1_mapel'] ?: 'Pilihan 1', 'nilai' => $siswa_nilai_tka['pil1_nilai'], 'pred' => $siswa_nilai_tka['pil1_predikat']],
                    ['group' => 'Pilihan 2', 'icon' => 'bi-stars',             'label' => $siswa_nilai_tka['pil2_mapel'] ?: 'Pilihan 2', 'nilai' => $siswa_nilai_tka['pil2_nilai'], 'pred' => $siswa_nilai_tka['pil2_predikat']],
                ];
                $tka_all_mapels = array_merge($tka_wajib, $tka_pilihan);
                $sum_tka = 0.0;
                $cnt_tka_num = 0;
                foreach ($tka_all_mapels as $tmCalc) {
                    $numVal = str_replace(',', '.', trim((string)$tmCalc['nilai']));
                    if (is_numeric($numVal)) {
                        $sum_tka += (float)$numVal;
                        $cnt_tka_num++;
                    }
                }
                $avg_tka = $cnt_tka_num > 0 ? round($sum_tka / $cnt_tka_num, 2) : null;
            ?>
            <div style="background:#fff; border-radius:20px; overflow:hidden; box-shadow:0 12px 30px rgba(6, 78, 59, 0.1); border:1px solid #d1fae5; margin-bottom:<?= !empty($siswa_tka_abm_docs) ? '22px' : '0' ?>;">
                <!-- Hero Header TKA -->
                <div style="background:linear-gradient(130deg, #043326 0%, #065f46 52%, #0f766e 100%); color:#fff; padding:24px 26px; position:relative; overflow:hidden;">
                    <div style="display:flex; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; gap:16px;">
                        <div>
                            <div style="display:inline-flex; align-items:center; gap:6px; padding:4px 12px; border-radius:999px; background:rgba(255,255,255,0.16); border:1px solid rgba(255,255,255,0.25); font-size:0.74rem; font-weight:700; letter-spacing:0.05em; text-transform:uppercase; margin-bottom:10px;">
                                <i class="bi bi-mortarboard-fill" style="color:#fde68a;"></i> Tes Kemampuan Akademik (TKA)
                            </div>
                            <h3 style="margin:0 0 6px; font-size:1.38rem; font-weight:800; color:#fff;">
                                <?= htmlspecialchars($siswa_nilai_tka['nama_peserta'] ?: $nama_siswa) ?>
                            </h3>
                            <div style="display:flex; flex-wrap:wrap; gap:14px; font-size:0.84rem; color:rgba(255,255,255,0.86);">
                                <span><i class="bi bi-upc-scan"></i> No. Peserta: <strong><?= htmlspecialchars($siswa_nilai_tka['nomor_peserta']) ?></strong></span>
                                <?php if (!empty($siswa_nilai_tka['nisn'])): ?>
                                    <span><i class="bi bi-person-vcard"></i> NISN: <strong><?= htmlspecialchars($siswa_nilai_tka['nisn']) ?></strong></span>
                                <?php endif; ?>
                                <?php if (!empty($siswa_nilai_tka['tahun_ajaran'])): ?>
                                    <span><i class="bi bi-calendar-event"></i> TA <strong><?= htmlspecialchars($siswa_nilai_tka['tahun_ajaran']) ?></strong></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($avg_tka !== null): ?>
                        <div style="background:rgba(255,255,255,0.14); border:1px solid rgba(255,255,255,0.24); border-radius:16px; padding:12px 18px; text-align:center; min-width:135px; backdrop-filter:blur(6px);">
                            <div style="font-size:0.72rem; text-transform:uppercase; letter-spacing:0.06em; color:#fde68a; font-weight:700;">Rata-Rata Skor</div>
                            <div style="font-size:1.85rem; font-weight:800; line-height:1.15; margin-top:2px;"><?= number_format($avg_tka, 2) ?></div>
                            <div style="font-size:0.72rem; color:rgba(255,255,255,0.8);">dari <?= $cnt_tka_num ?> mapel</div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Body Kartu Nilai TKA -->
                <div style="padding:22px 24px;">
                    <div style="font-size:0.78rem; font-weight:800; text-transform:uppercase; letter-spacing:0.06em; color:#0f766e; margin-bottom:12px; display:flex; align-items:center; gap:6px;">
                        <i class="bi bi-bookmark-check-fill"></i> Mata Pelajaran Wajib
                    </div>
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap:14px; margin-bottom:22px;">
                        <?php foreach ($tka_wajib as $tm):
                            $pb = tka_abm_predikat_badge($tm['pred']);
                            $nv = str_replace(',', '.', trim((string)$tm['nilai']));
                            $pctBar = is_numeric($nv) ? max(8, min(100, round(((float)$nv / 1000) * 100))) : 0;
                        ?>
                        <div style="border:1px solid #e2e8f0; border-radius:14px; padding:16px 18px; background:linear-gradient(180deg, #ffffff 0%, #f8fafc 100%); box-shadow:0 4px 12px rgba(15, 23, 42, 0.04);">
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:10px;">
                                <span style="width:36px; height:36px; border-radius:10px; background:<?= $pb[2] ?>; color:<?= $pb[3] ?>; display:inline-flex; align-items:center; justify-content:center; font-size:1.05rem;">
                                    <i class="bi <?= $tm['icon'] ?>"></i>
                                </span>
                                <span style="padding:4px 11px; border-radius:999px; font-size:0.74rem; font-weight:800; background:<?= $pb[2] ?>; color:<?= $pb[3] ?>;">
                                    <?= htmlspecialchars($pb[0]) ?>
                                </span>
                            </div>
                            <div style="font-size:0.9rem; font-weight:700; color:#334155; margin-bottom:4px;"><?= htmlspecialchars($tm['label']) ?></div>
                            <div style="font-size:1.75rem; font-weight:800; color:#0f172a; letter-spacing:-0.02em; line-height:1.15; margin-bottom:10px;">
                                <?= htmlspecialchars($tm['nilai'] ?: '-') ?>
                            </div>
                            <div style="height:7px; border-radius:999px; background:#e2e8f0; overflow:hidden;">
                                <div style="height:100%; width:<?= $pctBar ?>%; background:<?= $pb[3] ?>; border-radius:999px;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div style="font-size:0.78rem; font-weight:800; text-transform:uppercase; letter-spacing:0.06em; color:#0f766e; margin-bottom:12px; display:flex; align-items:center; gap:6px;">
                        <i class="bi bi-sliders2"></i> Mata Pelajaran Pilihan
                    </div>
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap:14px;">
                        <?php foreach ($tka_pilihan as $tm):
                            $pb = tka_abm_predikat_badge($tm['pred']);
                            $nv = str_replace(',', '.', trim((string)$tm['nilai']));
                            $pctBar = is_numeric($nv) ? max(8, min(100, round(((float)$nv / 1000) * 100))) : 0;
                        ?>
                        <div style="border:1px solid #e2e8f0; border-radius:14px; padding:16px 18px; background:linear-gradient(180deg, #ffffff 0%, #f8fafc 100%); box-shadow:0 4px 12px rgba(15, 23, 42, 0.04);">
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:10px;">
                                <span style="display:inline-flex; align-items:center; gap:6px; font-size:0.74rem; font-weight:700; color:#64748b; background:#f1f5f9; padding:4px 10px; border-radius:999px;">
                                    <i class="bi <?= $tm['icon'] ?>" style="color:<?= $pb[3] ?>;"></i> <?= htmlspecialchars($tm['group']) ?>
                                </span>
                                <span style="padding:4px 11px; border-radius:999px; font-size:0.74rem; font-weight:800; background:<?= $pb[2] ?>; color:<?= $pb[3] ?>;">
                                    <?= htmlspecialchars($pb[0]) ?>
                                </span>
                            </div>
                            <div style="font-size:0.95rem; font-weight:700; color:#1e293b; min-height:24px; margin-bottom:6px;"><?= htmlspecialchars($tm['label']) ?></div>
                            <div style="font-size:1.75rem; font-weight:800; color:#0f172a; letter-spacing:-0.02em; line-height:1.15; margin-bottom:10px;">
                                <?= htmlspecialchars($tm['nilai'] ?: '-') ?>
                            </div>
                            <div style="height:7px; border-radius:999px; background:#e2e8f0; overflow:hidden;">
                                <div style="height:100%; width:<?= $pctBar ?>%; background:<?= $pb[3] ?>; border-radius:999px;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div style="margin-top:18px; padding:12px 15px; border-radius:12px; background:#f0fdfa; border:1px solid #ccfbf1; font-size:0.82rem; color:#115e59; display:flex; align-items:center; gap:8px;">
                        <i class="bi bi-info-circle-fill" style="font-size:1rem; flex-shrink:0;"></i>
                        <span>Data nilai di atas bersumber dari Daftar Kolektif Hasil Tes Kemampuan Akademik (DKHTKA) resmi. Jika memerlukan dokumen cetak resmi, silakan hubungi Bagian Kurikulum atau Wali Kelas.</span>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($siswa_tka_abm_docs)): ?>
            <div style="background: linear-gradient(135deg, #f0fdfa 0%, #ffffff 100%); border: 1.5px solid #99f6e4; border-left: 5px solid #0f766e; border-radius: 16px; padding: 20px 22px; box-shadow: 0 8px 24px rgba(15, 118, 110, 0.09);">
                <div style="margin-bottom:14px;">
                    <h3 style="margin:0; color:#0f5132; font-size:1.15rem; display:flex; align-items:center; gap:8px;">
                        <i class="bi bi-file-earmark-pdf-fill" style="color:#dc2626;"></i> Dokumen Hasil ABM (Asesmen Bakat Minat)
                    </h3>
                    <p style="margin:4px 0 0; color:#4b6b64; font-size:0.85rem;">Dokumen resmi hasil Asesmen Bakat Minat kamu dapat dilihat atau diunduh di bawah ini.</p>
                </div>
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px;">
                <?php foreach ($siswa_tka_abm_docs as $jk => $docTa):
                    $isTka = ($jk === 'TKA');
                    $judulDoc = $isTka ? 'Hasil TKA (Tes Kemampuan Akademik)' : 'Hasil ABM (Asesmen Bakat Minat)';
                    $badgeBg  = $isTka ? '#dcfce7' : '#dbeafe';
                    $badgeFg  = $isTka ? '#166534' : '#1e40af';
                    $szKb     = number_format(max(1, ((int)$docTa['file_size']) / 1024), 1);
                ?>
                <div style="background:#fff; border:1px solid #d1fae5; border-radius:12px; padding:15px 16px; display:flex; flex-direction:column; justify-content:space-between; gap:10px;">
                    <div>
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:6px;">
                            <span style="padding:3px 10px; border-radius:999px; font-size:0.75rem; font-weight:800; background:<?= $badgeBg ?>; color:<?= $badgeFg ?>;"><?= htmlspecialchars($jk) ?></span>
                            <?php if (!empty($docTa['tahun_ajaran'])): ?>
                                <span style="font-size:0.76rem; color:#64748b; font-weight:600;">TA <?= htmlspecialchars($docTa['tahun_ajaran']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div style="font-weight:800; color:#0f172a; font-size:0.95rem; margin-bottom:4px;"><?= htmlspecialchars($judulDoc) ?></div>
                        <div style="font-size:0.78rem; color:#64748b;">
                            <i class="bi bi-file-pdf text-danger"></i> <?= htmlspecialchars($docTa['nama_file_asli']) ?> (<?= $szKb ?> KB)
                        </div>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a href="../../ajax/tka_abm_file.php?id=<?= (int)$docTa['id'] ?>" target="_blank" rel="noopener"
                           style="flex:1; text-align:center; padding:8px 12px; border-radius:999px; background:#0f766e; color:#fff; font-weight:700; font-size:0.82rem; text-decoration:none;">
                            <i class="bi bi-eye-fill"></i> Lihat PDF
                        </a>
                        <a href="../../ajax/tka_abm_file.php?id=<?= (int)$docTa['id'] ?>&download=1"
                           style="flex:1; text-align:center; padding:8px 12px; border-radius:999px; background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; font-weight:700; font-size:0.82rem; text-decoration:none;">
                            <i class="bi bi-download"></i> Unduh PDF
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            </div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div style="background:#fff; border-radius:16px; padding:32px; text-align:center; color:#64748b; box-shadow:0 8px 24px rgba(15, 39, 40, 0.08);">
            <i class="bi bi-file-earmark-pdf" style="font-size:2.4rem; opacity:0.5;"></i>
            <div style="margin-top:8px; font-weight:600;">Hasil TKA / ABM belum tersedia untuk akun kamu.</div>
        </div>
        <?php endif; ?>
