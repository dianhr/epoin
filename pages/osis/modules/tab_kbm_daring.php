        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
            <a href="dashboard.php" style="display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border-radius:999px; background:#fff; color:#0b6e63; border:1.5px solid #0b6e63; font-weight:700; font-size:0.86rem; text-decoration:none; box-shadow:0 2px 8px rgba(11,110,99,0.08);">
                <i class="bi bi-arrow-left-circle-fill"></i> Kembali ke Beranda
            </a>
        </div>

        <div style="background:linear-gradient(125deg,#1e3a8a 0%,#2563eb 60%,#3b82f6 100%); color:#fff; border-radius:18px; padding:20px 22px; margin-bottom:18px; box-shadow:0 10px 24px rgba(37,99,235,0.18);">
            <div style="font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:0.06em; opacity:0.88;">
                <i class="bi bi-laptop-fill"></i> Tugas Pengganti Tatap Muka
            </div>
            <h2 style="margin:4px 0 4px; font-size:1.35rem; font-weight:800;">KBM Daring &mdash; <?= htmlspecialchars($nama_kelas_siswa ?: 'Kelas Kamu') ?></h2>
            <p style="margin:0; font-size:0.88rem; opacity:0.9;">
                Daftar tugas yang dikirim oleh guru saat berhalangan hadir di kelas secara tatap muka.
            </p>
        </div>

        <?php if ($kbm_daring_msg !== ''): ?>
            <div style="padding:12px 16px; border-radius:12px; margin-bottom:16px; font-weight:600; font-size:0.9rem; <?= $kbm_daring_type === 'success' ? 'background:#dcfce7; color:#166534; border:1px solid #86efac;' : 'background:#fee2e2; color:#991b1b; border:1px solid #fca5a5;' ?>">
                <i class="bi <?= $kbm_daring_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>"></i>
                <?= htmlspecialchars($kbm_daring_msg) ?>
            </div>
        <?php endif; ?>

        <?php if (empty($kbm_daring_list)): ?>
            <div style="background:#fff; border-radius:16px; padding:36px 20px; text-align:center; color:#64748b; box-shadow:0 6px 20px rgba(15,39,40,0.06);">
                <i class="bi bi-laptop" style="font-size:2.4rem; opacity:0.45;"></i>
                <div style="margin-top:8px; font-weight:700; color:#334155;">Belum ada tugas KBM Daring untuk kelas kamu.</div>
                <div style="font-size:0.86rem; margin-top:4px;">Jika ada guru yang mengirim tugas pengganti tatap muka, tugasnya akan otomatis muncul di sini.</div>
            </div>
        <?php else: ?>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:16px;">
                <?php foreach ($kbm_daring_list as $tg):
                    $isSelesai = (($tg['status'] ?? 'aktif') === 'selesai');
                    $sudahKumpul = !empty($tg['pengumpulan_id']);
                    $topColor = $sudahKumpul ? '#16a34a' : ($isSelesai ? '#94a3b8' : '#2563eb');
                    $batasStr = !empty($tg['batas_waktu']) ? date('d M Y, H:i', strtotime($tg['batas_waktu'])) . ' WIB' : '';
                ?>
                <div style="background:#fff; border-radius:16px; padding:16px 18px; border:1px solid #e2e8f0; border-top:4px solid <?= $topColor ?>; box-shadow:0 4px 14px rgba(15,23,42,0.05); display:flex; flex-direction:column;">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
                        <div style="display:flex; flex-wrap:wrap; gap:6px;">
                            <span style="padding:3px 10px; border-radius:999px; font-size:0.75rem; font-weight:700; background:#dbeafe; color:#1d4ed8;">
                                <?= htmlspecialchars($tg['nama_mapel'] ?: 'Mata Pelajaran') ?>
                            </span>
                            <?php if (!empty($tg['alasan_berhalangan'])): ?>
                                <span style="padding:3px 10px; border-radius:999px; font-size:0.74rem; font-weight:600; background:#fef3c7; color:#92400e;">
                                    <?= htmlspecialchars($tg['alasan_berhalangan']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php if ($sudahKumpul): ?>
                            <span style="padding:3px 10px; border-radius:999px; font-size:0.74rem; font-weight:700; background:#dcfce7; color:#166534;">
                                <i class="bi bi-check-circle-fill"></i> Sudah Dikumpulkan
                            </span>
                        <?php elseif ($isSelesai): ?>
                            <span style="padding:3px 10px; border-radius:999px; font-size:0.74rem; font-weight:700; background:#e2e8f0; color:#475569;">
                                Selesai
                            </span>
                        <?php else: ?>
                            <span style="padding:3px 10px; border-radius:999px; font-size:0.74rem; font-weight:700; background:#fee2e2; color:#b91c1c;">
                                Belum Dikumpulkan
                            </span>
                        <?php endif; ?>
                    </div>

                    <div style="font-weight:800; font-size:1.02rem; color:#0f172a; line-height:1.3;">
                        <?= htmlspecialchars($tg['judul_tugas']) ?>
                    </div>
                    <div style="font-size:0.8rem; color:#64748b; margin-top:4px; display:flex; flex-wrap:wrap; gap:10px;">
                        <span><i class="bi bi-person-badge"></i> <?= htmlspecialchars($tg['nama_guru'] ?: 'Guru') ?></span>
                        <span><i class="bi bi-calendar-event"></i> <?= htmlspecialchars(date('d M Y', strtotime($tg['tanggal']))) ?></span>
                        <?php if ($batasStr !== ''): ?>
                            <span style="color:#dc2626; font-weight:600;"><i class="bi bi-clock"></i> Batas: <?= htmlspecialchars($batasStr) ?></span>
                        <?php endif; ?>
                    </div>

                    <div style="background:#f8fafc; border:1px solid #e6ecf5; border-radius:11px; padding:10px 12px; margin:10px 0; font-size:0.86rem; color:#1e293b; line-height:1.55; white-space:pre-line; flex-grow:1;">
                        <?= htmlspecialchars($tg['instruksi_tugas']) ?>
                    </div>

                    <?php if (!empty($tg['lampiran_file']) || !empty($tg['tautan_materi'])): ?>
                    <div style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                        <?php if (!empty($tg['lampiran_file'])): ?>
                            <a href="../../uploads/kbm_daring/<?= rawurlencode(basename($tg['lampiran_file'])) ?>" target="_blank"
                               style="display:inline-flex; align-items:center; gap:5px; padding:6px 12px; border-radius:999px; background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; font-size:0.78rem; font-weight:700; text-decoration:none;">
                                <i class="bi bi-paperclip"></i> <?= htmlspecialchars($tg['lampiran_nama'] ?: 'Lampiran Tugas') ?>
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($tg['tautan_materi'])): ?>
                            <a href="<?= htmlspecialchars($tg['tautan_materi']) ?>" target="_blank" rel="noopener noreferrer"
                               style="display:inline-flex; align-items:center; gap:5px; padding:6px 12px; border-radius:999px; background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; font-size:0.78rem; font-weight:700; text-decoration:none;">
                                <i class="bi bi-box-arrow-up-right"></i> Buka Tautan Materi
                            </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <?php if ($sudahKumpul): ?>
                    <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:9px 11px; margin-bottom:10px; font-size:0.8rem; color:#166534;">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:2px;">
                            <span style="font-weight:700;">
                                <i class="bi bi-check2-all"></i> Dikumpulkan <?= htmlspecialchars(date('d M Y, H:i', strtotime($tg['submitted_at']))) ?> WIB
                            </span>
                            <?php if (isset($tg['nilai_kbm']) && $tg['nilai_kbm'] !== null && $tg['nilai_kbm'] !== ''): ?>
                                <span style="padding:2px 10px; border-radius:999px; background:#16a34a; color:#fff; font-weight:800; font-size:0.78rem;">
                                    Nilai: <?= htmlspecialchars((string)$tg['nilai_kbm']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($tg['catatan_siswa'])): ?>
                            <div style="color:#1e293b;"><?= htmlspecialchars($tg['catatan_siswa']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($tg['catatan_guru'])): ?>
                            <div style="color:#0f766e; margin-top:4px;"><strong>Catatan Guru:</strong> <?= htmlspecialchars($tg['catatan_guru']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($tg['file_jawaban'])): ?>
                            <a href="../../uploads/kbm_daring/jawaban/<?= rawurlencode(basename($tg['file_jawaban'])) ?>" target="_blank" style="display:inline-block; margin-top:4px; color:#15803d; font-weight:700;">
                                <i class="bi bi-file-earmark-pdf-fill"></i> <?= htmlspecialchars($tg['file_nama'] ?: 'Lihat File Jawaban') ?>
                            </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <?php if (!$isSelesai): ?>
                    <details style="border-top:1px solid #f1f5f9; padding-top:10px;">
                        <summary style="cursor:pointer; list-style:none; text-align:center; padding:8px 14px; border-radius:999px; background:<?= $sudahKumpul ? '#eff6ff' : '#2563eb' ?>; color:<?= $sudahKumpul ? '#1d4ed8' : '#fff' ?>; font-weight:700; font-size:0.84rem;">
                            <i class="bi <?= $sudahKumpul ? 'bi-pencil-square' : 'bi-upload' ?>"></i>
                            <?= $sudahKumpul ? 'Perbarui Jawaban Tugas' : 'Kumpulkan Tugas' ?>
                        </summary>
                        <form method="POST" action="dashboard.php?menu=kbm_daring" enctype="multipart/form-data" style="margin-top:12px; display:flex; flex-direction:column; gap:10px;">
                            <input type="hidden" name="submit_kbm_daring_siswa" value="1">
                            <input type="hidden" name="id_tugas_kbm" value="<?= (int)$tg['id'] ?>">
                            <div>
                                <label style="display:block; font-size:0.78rem; font-weight:700; color:#334155; margin-bottom:4px;">Catatan / Jawaban Singkat</label>
                                <textarea name="catatan_siswa" rows="2" placeholder="Tulis jawaban atau keterangan pengumpulan..." style="width:100%; padding:8px 10px; border:1px solid #cbd5e1; border-radius:10px; font-size:0.84rem; font-family:inherit; box-sizing:border-box;"><?= htmlspecialchars($tg['catatan_siswa'] ?? '') ?></textarea>
                            </div>
                            <div>
                                <label style="display:block; font-size:0.78rem; font-weight:700; color:#334155; margin-bottom:4px;">Upload Foto / File Tugas (Otomatis Dikompres Kecil)</label>
                                <input type="file" name="file_jawaban" accept="image/*,.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx" style="width:100%; font-size:0.8rem;">
                                <div style="font-size:0.73rem; color:#64748b; margin-top:4px;">
                                    <i class="bi bi-file-earmark-pdf-fill" style="color:#dc2626;"></i> Foto otomatis dikompres kecil (&plusmn;80&ndash;180 KB) &amp; diubah menjadi <strong>PDF</strong> agar bisa langsung dibuka guru tanpa unduh.
                                </div>
                            </div>
                            <button type="submit" style="border:0; background:#16a34a; color:#fff; border-radius:999px; padding:9px 14px; font-weight:700; font-size:0.84rem; cursor:pointer;">
                                <i class="bi bi-send-check-fill"></i> Kirim Jawaban
                            </button>
                        </form>
                    </details>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
