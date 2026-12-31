        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
            <a href="dashboard.php" style="display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border-radius:999px; background:#fff; color:#0b6e63; border:1.5px solid #0b6e63; font-weight:700; font-size:0.86rem; text-decoration:none; box-shadow:0 2px 8px rgba(11,110,99,0.08);">
                <i class="bi bi-arrow-left-circle-fill"></i> Kembali ke Beranda
            </a>
        </div>
        <div class="pkl-card" style="background: #fff; border-radius: 16px; padding: 24px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08); margin-bottom: 24px;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px;">
                <div>
                    <h3 style="margin: 0; color: #0d544d; font-size: 1.3rem;">Informasi PKL</h3>
                    <p style="margin: 5px 0 0; color: #5b6b6a; font-size: 0.9rem;">Data Praktik Kerja Lapangan kamu</p>
                </div>
                <div>
                    <span style="display: inline-block; padding: 8px 16px; border-radius: 999px; font-size: 0.85rem; font-weight: 600; <?= $has_pkl ? 'background: #d4edda; color: #155724;' : 'background: #fff3cd; color: #8a6d3b;' ?>">
                        <?= $has_pkl ? 'Terdaftar PKL' : 'Belum Terdaftar' ?>
                    </span>
                </div>
            </div>
            <?php if ($has_pkl): ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                <div style="padding: 16px; background: linear-gradient(135deg, #e3f2fd, #bbdefb); border-radius: 12px;">
                    <div style="font-size: 0.85rem; color: #1565c0; margin-bottom: 5px; font-weight: 600;">🏢 Tempat PKL</div>
                    <div style="font-size: 1rem; font-weight: 600; color: #0d47a1;"><?= htmlspecialchars($pkl_tempat) ?></div>
                </div>
                <div style="padding: 16px; background: linear-gradient(135deg, #e8f5e9, #c8e6c9); border-radius: 12px;">
                    <div style="font-size: 0.85rem; color: #2e7d32; margin-bottom: 5px; font-weight: 600;">📅 Periode PKL</div>
                    <div style="font-size: 1rem; font-weight: 600; color: #1b5e20;"><?= htmlspecialchars($pkl_periode) ?></div>
                </div>
                <div style="padding: 16px; background: linear-gradient(135deg, #fff3e0, #ffe0b2); border-radius: 12px;">
                    <div style="font-size: 0.85rem; color: #e65100; margin-bottom: 5px; font-weight: 600;">👨‍🏫 Pembimbing Sekolah</div>
                    <div style="font-size: 1rem; font-weight: 600; color: #bf360c;"><?= htmlspecialchars($pkl_pembimbing_sekolah) ?></div>
                </div>
                <div style="padding: 16px; background: linear-gradient(135deg, #f3e5f5, #e1bee7); border-radius: 12px;">
                    <div style="font-size: 0.85rem; color: #7b1fa2; margin-bottom: 5px; font-weight: 600;">🏭 Pembimbing Industri</div>
                    <div style="font-size: 1rem; font-weight: 600; color: #4a148c;"><?= htmlspecialchars($pkl_pembimbing_industri) ?></div>
                </div>
            </div>
            <?php else: ?>
            <div style="text-align: center; padding: 30px; background: #f8f9fa; border-radius: 12px;">
                <div style="font-size: 3rem; margin-bottom: 10px;">📋</div>
                <div style="color: #6c757d; font-size: 1rem;">Data PKL kamu belum tersedia. Silakan hubungi koordinator PKL untuk informasi lebih lanjut.</div>
            </div>
            <?php endif; ?>

            <?php if ($is_pkl_eligible): ?>
            <div style="margin-top: 18px; padding-top: 18px; border-top: 1px solid #e2efed; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <span style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; font-size: 0.82rem; font-weight: 700; <?= $pkl_absen_today ? 'background:#d1fae5;color:#065f46;' : 'background:#fef3c7;color:#92400e;' ?>">
                        <i class="bi <?= $pkl_absen_today ? 'bi-check-circle-fill' : 'bi-clock-history' ?>"></i>
                        <?= $pkl_absen_today ? 'Absen Hari Ini: ' . ucfirst($pkl_absen_today['status']) . ' (' . date('H:i', strtotime($pkl_absen_today['waktu_absen'])) . ')' : 'Belum Absen Selfie Hari Ini' ?>
                    </span>
                    <span style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; font-size: 0.82rem; font-weight: 700; background:#e0f2fe; color:#075985;">
                        <i class="bi bi-journal-text"></i> <?= $pkl_jurnal_count ?> Jurnal Terkirim
                    </span>
                </div>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <a href="pkl_monitoring.php" style="display: inline-flex; align-items: center; gap: 7px; padding: 10px 16px; border-radius: 10px; background: #0b6e63; color: #fff; text-decoration: none; font-weight: 700; font-size: 0.88rem;">
                        <i class="bi bi-camera-fill"></i> Kirim Absen Selfie
                    </a>
                    <a href="pkl_monitoring.php#tab-jurnal" style="display: inline-flex; align-items: center; gap: 7px; padding: 10px 16px; border-radius: 10px; background: #e8f7f4; color: #0b6e63; border: 1.5px solid #0b6e63; text-decoration: none; font-weight: 700; font-size: 0.88rem;">
                        <i class="bi bi-journal-plus"></i> Isi Jurnal Harian
                    </a>
                </div>
            </div>
            <?php endif; ?>
        </div>
