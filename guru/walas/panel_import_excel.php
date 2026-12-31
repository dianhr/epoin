            <!-- Panel Import & Unduh Template Excel -->
            <?php
            $tplParams = [
                'download_template' => '1',
                'mode'              => $mode,
                'semester'          => $selected_semester,
                'tahun_pelajaran'   => $selected_tahun,
            ];
            if ($mode === 'per_mapel') $tplParams['mapel'] = $selected_mapel;
            elseif ($mode === 'per_siswa') $tplParams['siswa'] = $selected_siswa;
            $tplUrl = 'input_nilai_walas.php?' . http_build_query($tplParams);
            $modeLabelExcel = $mode === 'per_mapel'
                ? 'Per Mapel (' . ($valid_mapel_ids[$selected_mapel] ?? '-') . ', Sem ' . $selected_semester . ')'
                : ($mode === 'per_siswa'
                    ? 'Per Siswa (' . ($valid_siswa_ids[$selected_siswa] ?? '-') . ', Sem ' . $selected_semester . ')'
                    : 'Matriks Semua Siswa & Semua Mapel (Sem 1–6)');
            ?>
            <div class="inw-card mb-3 p-3" style="border-left: 4px solid #16a34a;">
                <form method="post"
                      action="input_nilai_walas.php?mode=<?= urlencode($mode) ?>&semester=<?= urlencode($selected_semester) ?>&tahun_pelajaran=<?= urlencode($selected_tahun) ?>&<?= $mode === 'per_mapel' ? 'mapel=' . $selected_mapel : ($mode === 'per_siswa' ? 'siswa=' . $selected_siswa : '') ?>"
                      enctype="multipart/form-data"
                      class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <input type="hidden" name="mode" value="<?= inw_h($mode) ?>">
                    <input type="hidden" name="semester" value="<?= inw_h($selected_semester) ?>">
                    <input type="hidden" name="tahun_pelajaran" value="<?= inw_h($selected_tahun) ?>">
                    <?php if ($mode === 'per_mapel'): ?>
                        <input type="hidden" name="id_mapel" value="<?= $selected_mapel ?>">
                    <?php elseif ($mode === 'per_siswa'): ?>
                        <input type="hidden" name="id_siswa" value="<?= $selected_siswa ?>">
                    <?php endif; ?>

                    <div>
                        <div class="fw-bold small text-success">
                            <i class="fas fa-file-excel me-1"></i> Import Nilai dari Excel &mdash; Mode <?= inw_h($modeLabelExcel) ?>
                        </div>
                        <div class="small text-muted">Unduh template Excel (sudah berisi daftar siswa/mapel &amp; nilai tersimpan), isi nilainya, lalu unggah kembali.</div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="<?= inw_h($tplUrl) ?>" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold">
                            <i class="fas fa-download me-1"></i> Unduh Template Excel
                        </a>
                        <input type="file" name="file_excel" class="form-control form-control-sm" style="max-width:230px;" accept=".xlsx,.xls,.csv" required>
                        <button type="submit" name="import_excel" value="1" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
                            <i class="fas fa-upload me-1"></i> Import Excel
                        </button>
                    </div>
                </form>
            </div>
