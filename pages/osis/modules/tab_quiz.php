        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
            <a href="dashboard.php" style="display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border-radius:999px; background:#fff; color:#0b6e63; border:1.5px solid #0b6e63; font-weight:700; font-size:0.86rem; text-decoration:none; box-shadow:0 2px 8px rgba(11,110,99,0.08);">
                <i class="bi bi-arrow-left-circle-fill"></i> Kembali ke Beranda
            </a>
        </div>
        <?php if (!empty($quiz_kelas_list)): ?>
        <div id="evaluasi-quiz-section" class="quiz-card" style="background: #fff; border-radius: 16px; padding: 24px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08); margin-bottom: 24px; border-left: 5px solid #0b6e63;">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 18px;">
                <div>
                    <h3 style="margin: 0; color: #0d544d; font-size: 1.3rem;"><i class="bi bi-ui-checks-grid" style="margin-right: 8px;"></i>Evaluasi / Quiz Kelas</h3>
                    <p style="margin: 4px 0 0; color: #5b6b6a; font-size: 0.9rem;">Daftar quiz yang dibagikan guru ke kelas kamu</p>
                </div>
                <?php if ($quiz_belum_count > 0): ?>
                    <span style="display: inline-block; padding: 6px 14px; border-radius: 999px; font-size: 0.85rem; font-weight: 700; background: #fff3cd; color: #856404;">
                        <?= $quiz_belum_count ?> Quiz Menunggu
                    </span>
                <?php else: ?>
                    <span style="display: inline-block; padding: 6px 14px; border-radius: 999px; font-size: 0.85rem; font-weight: 700; background: #d4edda; color: #155724;">
                        Semua Quiz Selesai
                    </span>
                <?php endif; ?>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px;">
                <?php foreach ($quiz_kelas_list as $qz):
                    $sudah = !empty($qz['id_hasil']);
                    $now_ts = time();
                    $belum_mulai = !empty($qz['waktu_mulai']) && $now_ts < strtotime($qz['waktu_mulai']);
                    $sudah_lewat = !empty($qz['waktu_selesai']) && $now_ts > strtotime($qz['waktu_selesai']);
                ?>
                <div style="border: 1px solid #d9ece9; border-radius: 14px; padding: 16px; background: #f8fcfb; display: flex; flex-direction: column; justify-content: space-between; gap: 12px;">
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px;">
                            <span style="font-size: 0.78rem; font-weight: 700; padding: 3px 10px; border-radius: 999px; background: #e0f2fe; color: #0369a1;">
                                <?= htmlspecialchars($qz['nama_mapel'] ?? 'Quiz', ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <span style="font-size: 0.78rem; color: #5b6b6a; font-weight: 600;">
                                <i class="bi bi-clock"></i> <?= (int)$qz['durasi_menit'] ?> menit &bull; <?= (int)$qz['jumlah_soal'] ?> soal
                            </span>
                        </div>
                        <div style="font-size: 1.05rem; font-weight: 700; color: #0a4d46; margin-bottom: 4px;">
                            <?= htmlspecialchars($qz['judul_quiz'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div style="font-size: 0.84rem; color: #5b6b6a;">
                            Guru: <?= htmlspecialchars($qz['nama_guru'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <?php if (!empty($qz['waktu_mulai']) || !empty($qz['waktu_selesai'])): ?>
                            <div style="font-size: 0.78rem; color: #64748b; margin-top: 6px;">
                                <?php if (!empty($qz['waktu_mulai'])): ?>Mulai: <?= date('d/m/Y H:i', strtotime($qz['waktu_mulai'])) ?><?php endif; ?>
                                <?php if (!empty($qz['waktu_selesai'])): ?><br>Tutup: <?= date('d/m/Y H:i', strtotime($qz['waktu_selesai'])) ?><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding-top: 8px; border-top: 1px solid #e2efed;">
                        <?php if ($sudah): ?>
                            <span style="font-size: 0.85rem; font-weight: 700; color: #155724;">
                                <i class="bi bi-check-circle-fill"></i> Selesai<?= !empty($qz['tampilkan_nilai']) ? ' • Nilai: ' . number_format((float)$qz['nilai'], 1) : '' ?>
                            </span>
                        <?php elseif ($qz['bisa_dikerjakan']):
                            $quizStartHref = '../../quiz.php?token=' . urlencode($qz['share_token']);
                            if (function_exists('exam_node_resolve_quiz_url')) {
                                $quizStartHref = exam_node_resolve_quiz_url($conn, (string)$qz['share_token'], (int)($qz['id_quiz'] ?? 0), $quizStartHref);
                            }
                        ?>
                            <a href="<?= htmlspecialchars($quizStartHref, ENT_QUOTES, 'UTF-8') ?>" style="display: inline-flex; align-items: center; gap: 6px; padding: 9px 16px; border-radius: 10px; background: #0b6e63; color: #fff; text-decoration: none; font-weight: 700; font-size: 0.88rem; width: 100%; justify-content: center;">
                                <i class="bi bi-play-fill"></i> Kerjakan Quiz
                            </a>
                        <?php elseif ($belum_mulai): ?>
                            <span style="font-size: 0.82rem; font-weight: 600; color: #856404;">
                                <i class="bi bi-hourglass-split"></i> Belum dimulai
                            </span>
                        <?php else: ?>
                            <span style="font-size: 0.82rem; font-weight: 600; color: #6c757d;">
                                <i class="bi bi-lock-fill"></i> Waktu berakhir / ditutup
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php else: ?>
        <div style="background:#fff; border-radius:16px; padding:32px; text-align:center; color:#64748b; box-shadow:0 8px 24px rgba(15, 39, 40, 0.08);">
            <i class="bi bi-ui-checks-grid" style="font-size:2.4rem; opacity:0.5;"></i>
            <div style="margin-top:8px; font-weight:600;">Belum ada Evaluasi / Quiz untuk kelas kamu saat ini.</div>
        </div>
        <?php endif; ?>
