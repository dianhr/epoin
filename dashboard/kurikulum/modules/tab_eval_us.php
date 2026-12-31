            <div class="kr-panel">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-laptop text-success me-2"></i>Ujian Sekolah (US) &amp; Evaluasi Daring</h5>
                        <small class="text-muted">Ringkasan pelaksanaan ujian/quiz daring dari bank soal &amp; monitoring live.</small>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="../monitoring_evaluasi.php" class="btn btn-sm btn-success rounded-pill px-3 fw-bold"><i class="bi bi-broadcast me-1"></i>Monitoring Live US</a>
                        <a href="../banksoal/index.php" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold"><i class="bi bi-journal-text me-1"></i>Bank Soal</a>
                    </div>
                </div>
                <div class="table-responsive" style="max-height:520px;">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-uppercase">
                            <tr><th>Judul Evaluasi / US</th><th>Mapel &amp; Guru</th><th class="text-center">Peserta Selesai</th><th class="text-center">Rata-rata</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($eval_quiz_us)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data ujian/evaluasi daring.</td></tr>
                            <?php else: foreach ($eval_quiz_us as $qu): ?>
                                <tr>
                                    <td class="fw-semibold small"><?= htmlspecialchars($qu['judul_quiz']) ?></td>
                                    <td class="small"><?= htmlspecialchars($qu['nama_mapel'] ?? '-') ?><div class="text-muted"><?= htmlspecialchars($qu['nama_guru'] ?? '-') ?></div></td>
                                    <td class="text-center fw-bold"><?= (int)$qu['peserta_selesai'] ?></td>
                                    <td class="text-center fw-bold text-success"><?= $qu['rata_nilai'] !== null ? number_format((float)$qu['rata_nilai'], 1) : '-' ?></td>
                                    <td><span class="badge text-bg-<?= $qu['status'] === 'aktif' ? 'success' : 'secondary' ?>"><?= ucfirst($qu['status']) ?></span></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
