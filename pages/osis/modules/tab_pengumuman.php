        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
            <a href="dashboard.php" style="display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border-radius:999px; background:#fff; color:#0b6e63; border:1.5px solid #0b6e63; font-weight:700; font-size:0.86rem; text-decoration:none; box-shadow:0 2px 8px rgba(11,110,99,0.08);">
                <i class="bi bi-arrow-left-circle-fill"></i> Kembali ke Beranda
            </a>
        </div>

        <?php
            require_once __DIR__ . '/../../../includes/pengumuman_kegiatan_db.php';
            $pkActive = isset($pengumuman_kegiatan_siswa) && is_array($pengumuman_kegiatan_siswa)
                ? $pengumuman_kegiatan_siswa
                : pengumuman_kegiatan_get_active($conn, 'siswa');
        ?>

        <div style="background:linear-gradient(125deg,#b45309 0%,#d97706 55%,#0b6e63 100%); color:#fff; border-radius:16px; padding:20px 24px; margin-bottom:20px; box-shadow:0 10px 24px rgba(180,83,9,0.16); display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px;">
            <div>
                <div style="font-size:0.75rem; font-weight:700; text-transform:uppercase; letter-spacing:0.05em; opacity:0.85; margin-bottom:4px;">
                    <i class="bi bi-megaphone-fill"></i> Informasi Sekolah (H-2 s.d. Hari H)
                </div>
                <h2 style="margin:0 0 4px; font-size:1.35rem; font-weight:800; color:#fff;">Pengumuman Kegiatan Sekolah</h2>
                <p style="margin:0; font-size:0.86rem; opacity:0.92;">Pengumuman tampil otomatis mulai H-2 hingga Hari H kegiatan dan otomatis terhapus pada H+1.</p>
            </div>
            <div style="background:rgba(255,255,255,0.18); border:1px solid rgba(255,255,255,0.32); border-radius:999px; padding:7px 16px; font-weight:800; font-size:0.88rem; white-space:nowrap;">
                <?= count($pkActive) ?> Pengumuman Aktif
            </div>
        </div>

        <div style="background:#fff; border-radius:16px; padding:22px; box-shadow:0 8px 24px rgba(15,39,40,0.08); margin-bottom:20px;">
            <?php if (empty($pkActive)): ?>
                <div style="text-align:center; padding:36px 16px; color:#64748b;">
                    <div style="font-size:2.6rem; margin-bottom:8px; opacity:0.65;"><i class="bi bi-megaphone"></i></div>
                    <div style="font-weight:700; font-size:1rem; color:#334155; margin-bottom:4px;">Tidak ada pengumuman kegiatan yang sedang tayang</div>
                    <div style="font-size:0.86rem;">Pengumuman kegiatan sekolah tampil otomatis mulai H-2 sampai Hari H dan terhapus otomatis pada H+1.</div>
                </div>
            <?php else: ?>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:14px;">
                    <?php foreach ($pkActive as $it):
                        $meta = pengumuman_kegiatan_countdown_meta($it['tanggal_kegiatan'], $it['tanggal_selesai'] ?? null);
                        $tglStr = date('d M Y', strtotime($it['tanggal_kegiatan']));
                        if (!empty($it['tanggal_selesai']) && $it['tanggal_selesai'] !== $it['tanggal_kegiatan']) {
                            $tglStr .= ' s.d. ' . date('d M Y', strtotime($it['tanggal_selesai']));
                        }
                        $jamStr = '';
                        if (!empty($it['jam_mulai'])) {
                            $jamStr = substr((string)$it['jam_mulai'], 0, 5);
                            if (!empty($it['jam_selesai'])) {
                                $jamStr .= ' - ' . substr((string)$it['jam_selesai'], 0, 5);
                            }
                            $jamStr .= ' WIB';
                        }
                    ?>
                    <div style="background:#fff; border:1px solid #e2e8f0; border-left:5px solid <?= htmlspecialchars($meta['accent'], ENT_QUOTES, 'UTF-8') ?>; border-radius:14px; padding:16px; box-shadow:0 4px 12px rgba(15,23,42,0.04); display:flex; flex-direction:column;">
                        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:6px; margin-bottom:8px;">
                            <span style="display:inline-block; padding:3px 10px; border-radius:999px; font-size:0.74rem; font-weight:800; background:<?= htmlspecialchars($meta['bg'], ENT_QUOTES, 'UTF-8') ?>; color:<?= htmlspecialchars($meta['fg'], ENT_QUOTES, 'UTF-8') ?>;">
                                <?= htmlspecialchars($meta['label']) ?>
                            </span>
                            <span style="display:inline-block; padding:3px 10px; border-radius:999px; font-size:0.74rem; font-weight:700; background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe;">
                                <?= htmlspecialchars($it['kategori']) ?>
                            </span>
                        </div>
                        <div style="font-weight:800; font-size:1rem; color:#0f172a; line-height:1.35; margin-bottom:6px;">
                            <?= htmlspecialchars($it['judul']) ?>
                        </div>
                        <div style="font-size:0.82rem; color:#475569; margin-bottom:10px; line-height:1.5;">
                            <div><i class="bi bi-calendar3" style="color:#0b6e63;"></i> <strong><?= htmlspecialchars($tglStr) ?></strong><?= $jamStr !== '' ? ' &bull; ' . htmlspecialchars($jamStr) : '' ?></div>
                            <?php if (!empty($it['lokasi_ruangan'])): ?>
                                <div><i class="bi bi-geo-alt-fill" style="color:#dc2626;"></i> Ruang / Lokasi: <strong><?= htmlspecialchars($it['lokasi_ruangan']) ?></strong></div>
                            <?php endif; ?>
                        </div>
                        <div style="font-size:0.86rem; color:#334155; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:11px 13px; line-height:1.55; white-space:pre-line; flex-grow:1;">
                            <?= htmlspecialchars($it['isi_pengumuman']) ?>
                        </div>
                        <?php if (!empty($it['lampiran_pdf'])): ?>
                            <div style="margin-top:10px;">
                                <a href="<?= htmlspecialchars(pengumuman_kegiatan_attachment_url($it['lampiran_pdf']), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" style="display:inline-flex; align-items:center; gap:7px; padding:7px 14px; border-radius:999px; background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; font-size:0.8rem; font-weight:700; text-decoration:none;">
                                    <i class="bi bi-file-earmark-pdf-fill"></i> Lihat Dokumen / Surat PDF (<?= htmlspecialchars($it['lampiran_nama'] ?: 'Surat Pengumuman.pdf') ?>)
                                </a>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($it['penyelenggara'])): ?>
                            <div style="font-size:0.76rem; color:#64748b; margin-top:10px;">
                                <i class="bi bi-building"></i> Penyelenggara: <strong><?= htmlspecialchars($it['penyelenggara']) ?></strong>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
