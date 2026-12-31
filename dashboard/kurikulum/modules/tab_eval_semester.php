            <div class="kr-panel">
                <div class="kr-panel-head">
                    <div>
                        <h5><i class="bi bi-journal-check text-success me-2"></i>Manajemen Nilai Semester (Progres Per Kelas)</h5>
                        <small class="text-muted">Pantau keterisian nilai semester dari <code>tb_leger_nilai</code> dan buka input nilai massal.</small>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="../rapor/input_nilai_massal.php" class="btn btn-sm btn-success rounded-pill px-3 fw-bold"><i class="bi bi-pencil-square me-1"></i>Input Nilai Massal</a>
                        <a href="../nilaiharian/index.php" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold"><i class="bi bi-card-checklist me-1"></i>Nilai Harian</a>
                    </div>
                </div>
                <div class="table-responsive" style="max-height:540px;">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-uppercase">
                            <tr><th>Kelas</th><th class="text-center">Total Siswa</th><th class="text-center">Siswa Bernilai</th><th class="text-center">Mapel Terisi</th><th class="text-center">Rata-rata</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($eval_rekap_semester as $es): ?>
                            <tr>
                                <td class="fw-bold"><?= htmlspecialchars($es['nama_kelas']) ?></td>
                                <td class="text-center"><?= (int)$es['jml_siswa'] ?></td>
                                <td class="text-center"><span class="badge bg-success-subtle text-success rounded-pill px-3"><?= (int)$es['siswa_bernilai'] ?></span></td>
                                <td class="text-center"><?= (int)$es['mapel_terisi'] ?> mapel</td>
                                <td class="text-center fw-bold text-success"><?= $es['rata_nilai'] !== null ? number_format((float)$es['rata_nilai'], 2) : '-' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
