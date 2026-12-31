            <?php
            $km_sel_col = $has_kategori_col ? "COALESCE(kategori, '') AS kategori" : "'' AS kategori";
            $km_rows = [];
            $km_counts = ['umum' => 0, 'jurusan' => 0, 'pilihan' => 0];
            if ($resKm = @$conn->query("SELECT id_mapel, nama_mapel, $km_sel_col FROM mapel ORDER BY nama_mapel ASC")) {
                while ($rm = $resKm->fetch_assoc()) {
                    $k_now = kategori_mapel_row($rm);
                    $rm['kat_now'] = $k_now;
                    $km_rows[] = $rm;
                    if (isset($km_counts[$k_now])) $km_counts[$k_now]++;
                }
            }
            ?>
            <div class="kr-panel">
                <form method="POST" id="formKategoriMapelKr">
                    <input type="hidden" name="action" value="simpan_kategori_mapel">
                    <div class="kr-panel-head flex-wrap gap-2">
                        <div>
                            <h5><i class="bi bi-tags-fill text-success me-2"></i>Kategori Mata Pelajaran</h5>
                            <small class="text-muted">Tentukan pengelompokan mapel untuk cetak e-Rapor: <strong>Umum</strong>, <strong>Jurusan</strong>, atau <strong>Pilihan</strong>.</small>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <input type="text" id="cariKategoriMapelKr" class="form-control form-control-sm" style="width:210px;" placeholder="Cari mata pelajaran...">
                            <select id="filterKategoriMapelKr" class="form-select form-select-sm" style="width:auto;">
                                <option value="">Semua (<?= count($km_rows) ?>)</option>
                                <option value="umum">Umum (<?= $km_counts['umum'] ?>)</option>
                                <option value="jurusan">Jurusan (<?= $km_counts['jurusan'] ?>)</option>
                                <option value="pilihan">Pilihan (<?= $km_counts['pilihan'] ?>)</option>
                            </select>
                            <button type="submit" class="btn btn-sm btn-success rounded-pill px-4 fw-bold">
                                <i class="bi bi-save me-1"></i>Simpan Kategori
                            </button>
                        </div>
                    </div>
                    <div class="table-responsive" style="max-height: 620px;">
                        <table class="table table-hover align-middle mb-0 small" id="tabelKategoriMapelKr">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th style="width:55px;" class="text-center">No</th>
                                    <th>Nama Mata Pelajaran</th>
                                    <th style="width:280px;">Kategori untuk Rapor</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($km_rows)): ?>
                                    <tr><td colspan="3" class="text-center text-muted py-4">Belum ada data mata pelajaran.</td></tr>
                                <?php else: foreach ($km_rows as $kmi => $kmr): ?>
                                    <tr data-kat="<?= htmlspecialchars($kmr['kat_now']) ?>">
                                        <td class="text-center text-muted fw-semibold"><?= $kmi + 1 ?></td>
                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($kmr['nama_mapel']) ?></td>
                                        <td>
                                            <select name="kategori[<?= (int)$kmr['id_mapel'] ?>]" class="form-select form-select-sm" onchange="this.closest('tr').dataset.kat = this.value">
                                                <option value="umum" <?= $kmr['kat_now'] === 'umum' ? 'selected' : '' ?>>&#128218; Mata Pelajaran Umum</option>
                                                <option value="jurusan" <?= $kmr['kat_now'] === 'jurusan' ? 'selected' : '' ?>>&#127970; Mata Pelajaran Jurusan</option>
                                                <option value="pilihan" <?= $kmr['kat_now'] === 'pilihan' ? 'selected' : '' ?>>&#11088; Mata Pelajaran Pilihan</option>
                                            </select>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="p-3 bg-light border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="small text-muted">
                            <span class="badge bg-success-subtle text-success border me-1">Umum: <?= $km_counts['umum'] ?></span>
                            <span class="badge bg-primary-subtle text-primary border me-1">Jurusan: <?= $km_counts['jurusan'] ?></span>
                            <span class="badge bg-warning-subtle text-warning-emphasis border">Pilihan: <?= $km_counts['pilihan'] ?></span>
                        </div>
                        <button type="submit" class="btn btn-sm btn-success rounded-pill px-4 fw-bold">
                            <i class="bi bi-save me-1"></i>Simpan Kategori
                        </button>
                    </div>
                </form>
            </div>
            <script>
            (function () {
                const inp = document.getElementById('cariKategoriMapelKr');
                const sel = document.getElementById('filterKategoriMapelKr');
                function applyFilterKm() {
                    const q = (inp ? inp.value : '').toLowerCase().trim();
                    const kat = sel ? sel.value : '';
                    document.querySelectorAll('#tabelKategoriMapelKr tbody tr[data-kat]').forEach(tr => {
                        const okQ = !q || tr.textContent.toLowerCase().includes(q);
                        const okK = !kat || tr.dataset.kat === kat;
                        tr.style.display = (okQ && okK) ? '' : 'none';
                    });
                }
                if (inp) inp.addEventListener('input', applyFilterKm);
                if (sel) sel.addEventListener('change', applyFilterKm);
            })();
            </script>
