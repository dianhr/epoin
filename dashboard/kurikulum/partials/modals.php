<!-- MODAL TAMBAH / EDIT SPMI -->
<div class="modal fade" id="modalSpmi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="simpan_spmi">
                <input type="hidden" name="id_spmi" id="spmi_id" value="0">
                <div class="modal-header text-white" style="background:linear-gradient(110deg,#064e3b,#0f766e);">
                    <h5 class="modal-title" id="modalSpmiTitle"><i class="bi bi-patch-check-fill me-2"></i>Tambah Indikator SPMI</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body row g-3">
                    <?php if (!empty($daftar_rapor_indikator)): ?>
                    <div class="col-12">
                        <label class="form-label fw-semibold small text-success"><i class="bi bi-link-45deg me-1"></i>Ambil Otomatis dari Indikator Rapor Pendidikan (Opsional)</label>
                        <select id="spmi_pick_rapor" class="form-select form-select-sm border-success" onchange="isiSpmiDariRapor(this)">
                            <option value="">-- Pilih indikator Rapor Pendidikan Tahun <?= htmlspecialchars($selected_rp_year) ?> untuk mengisi otomatis --</option>
                            <?php foreach ($daftar_rapor_indikator as $ri):
                                $ri_payload = htmlspecialchars(json_encode([
                                    'snp' => kurikulum_map_kode_ke_snp($ri['kode_indikator']),
                                    'indikator' => '[' . $ri['kode_indikator'] . '] ' . $ri['nama_indikator'],
                                    'capaian' => $ri['skor_numerik'] !== null ? min(100, max(0, (int)round((float)$ri['skor_numerik']))) : 0,
                                    'target' => 'Meningkatkan ' . $ri['kode_indikator'] . ' (Rapor ' . $selected_rp_year . ': ' . ($ri['skor_sekarang'] ?: '-') . ')',
                                    'bukti' => 'Rapor Pendidikan ' . $selected_rp_year . ' (' . ($ri['sumber_data'] ?: 'Kemendikdasmen') . ')',
                                    'status' => $ri['kategori_capaian'] === 'Baik' ? 'tercapai' : ($ri['kategori_capaian'] === 'Kurang' ? 'tindak_lanjut' : 'proses'),
                                    'siklus' => $ri['kategori_capaian'] === 'Kurang' ? 'Pengendalian' : 'Evaluasi',
                                    'catatan' => trim(($ri['capaian'] ? 'Capaian: ' . $ri['capaian'] . '. ' : '') . ($ri['perubahan_skor'] ? 'Perubahan: ' . $ri['perubahan_skor'] : '')),
                                ]), ENT_QUOTES, 'UTF-8');
                            ?>
                                <option value="<?= $ri_payload ?>">
                                    [<?= htmlspecialchars($ri['kode_indikator']) ?>] <?= htmlspecialchars($ri['nama_indikator']) ?> — <?= htmlspecialchars($ri['kategori_capaian']) ?> (<?= htmlspecialchars($ri['skor_sekarang'] ?: '-') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Standar Nasional Pendidikan (8 SNP)</label>
                        <select name="standar_snp" id="spmi_snp" class="form-select">
                            <?php foreach ($standar_snp_list as $snp): ?><option><?= htmlspecialchars($snp) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Siklus PPEPP</label>
                        <select name="siklus_ppepp" id="spmi_siklus" class="form-select">
                            <?php foreach ($siklus_ppepp_list as $sk): ?><option><?= htmlspecialchars($sk) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Tahun Ajaran</label>
                        <input type="text" name="tahun_ajaran" id="spmi_ta" class="form-control" value="<?= htmlspecialchars($tahun_aktif) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Indikator Mutu <span class="text-danger">*</span></label>
                        <input type="text" name="indikator" id="spmi_indikator" class="form-control" required placeholder="Contoh: 100% guru menyusun modul ajar / ATP sesuai Kurikulum Merdeka">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Target Mutu</label>
                        <input type="text" name="target_mutu" id="spmi_target" class="form-control" placeholder="Contoh: Seluruh mapel memiliki dokumen lengkap sebelum PTS">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Capaian (%)</label>
                        <input type="number" name="capaian_persen" id="spmi_capaian" class="form-control fw-bold" min="0" max="100" value="0">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Status</label>
                        <select name="status_spmi" id="spmi_status" class="form-select">
                            <option value="belum">Belum</option>
                            <option value="proses" selected>Proses</option>
                            <option value="tercapai">Tercapai</option>
                            <option value="tindak_lanjut">Tindak Lanjut</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Penanggung Jawab</label>
                        <input type="text" name="penanggung_jawab" id="spmi_pj" class="form-control" placeholder="Nama koordinator / tim penjaminan mutu">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Bukti Dokumen / Link</label>
                        <input type="text" name="bukti_dokumen" id="spmi_bukti" class="form-control" placeholder="Nomor arsip / link Google Drive">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Catatan / Rencana Tindak Lanjut</label>
                        <textarea name="catatan" id="spmi_catatan" rows="2" class="form-control"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-save me-1"></i>Simpan SPMI</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH / EDIT RENCANA RKAS -->
<div class="modal fade" id="modalRkas" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form method="POST">
                <input type="hidden" name="action" value="simpan_rkas">
                <input type="hidden" name="id_rkas" id="rkas_id" value="0">
                <input type="hidden" name="kode_indikator" id="rkas_kode" value="">
                <div class="modal-header" style="background:linear-gradient(135deg,#043326,#065f46); color:#fff;">
                    <h5 class="modal-title fw-bold" id="modalRkasTitle"><i class="bi bi-cash-coin me-2"></i>Tambah Kegiatan Rencana RKAS</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body row g-3">
                    <?php if (!empty($daftar_rapor_rek)): ?>
                    <div class="col-12">
                        <div class="p-2 rounded-3 border bg-success-subtle">
                            <label class="form-label fw-bold small text-success mb-1">
                                <i class="bi bi-magic me-1"></i>Ambil Otomatis dari Rekomendasi Prioritas PBD (Tahun <?= htmlspecialchars($selected_rp_year) ?>)
                            </label>
                            <select class="form-select form-select-sm" id="rkas_preset_pbd" onchange="isiRkasDariPbd(this)">
                                <option value="">-- Pilih Rekomendasi PBD untuk Mengisi Otomatis --</option>
                                <?php foreach ($daftar_rapor_rek as $rk):
                                    $kd_p = '';
                                    if (preg_match('/^([A-E]\.\d+(?:\.\d+)?)/i', (string)$rk['identifikasi'], $m_p)) {
                                        $kd_p = strtoupper($m_p[1]);
                                    }
                                    $snp_p = $kd_p !== '' ? kurikulum_map_kode_ke_snp($kd_p) : 'Standar Pengelolaan';
                                    $pbd_payload = [
                                        'kode' => $kd_p,
                                        'snp' => $snp_p,
                                        'masalah' => $rk['identifikasi'],
                                        'akar' => 'L1: ' . ($rk['akar_level1'] ?: '-') . ' | L2: ' . ($rk['akar_level2'] ?: '-'),
                                        'benahi' => $rk['kegiatan_benahi'] ?: '',
                                        'arkas' => $rk['kegiatan_arkas'] ?: ($rk['kegiatan_benahi'] ?: ''),
                                        'uraian' => $rk['inspirasi_benahi'] ?: '',
                                    ];
                                ?>
                                    <option value="<?= htmlspecialchars(json_encode($pbd_payload), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= (int)$rk['no_urut'] ?>. <?= htmlspecialchars($rk['identifikasi']) ?> &rarr; <?= htmlspecialchars(mb_strimwidth((string)$rk['kegiatan_arkas'], 0, 65, '...')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Tahun Rapor</label>
                        <input type="text" name="tahun_rapor" id="rkas_th_rapor" class="form-control form-control-sm" value="<?= htmlspecialchars($selected_rp_year) ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Tahun Anggaran</label>
                        <input type="text" name="tahun_anggaran" id="rkas_th_agg" class="form-control form-control-sm" value="<?= (int)$selected_rp_year + 1 ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Standar Nasional Pendidikan (SNP)</label>
                        <select name="standar_snp" id="rkas_snp" class="form-select form-select-sm">
                            <?php foreach ($standar_snp_list as $sn): ?><option><?= htmlspecialchars($sn) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Identifikasi Masalah (Indikator Rapor Pendidikan) <span class="text-danger">*</span></label>
                        <input type="text" name="masalah_prioritas" id="rkas_masalah" class="form-control form-control-sm" required placeholder="Contoh: A.1 Kemampuan Literasi / D.1 Kualitas Pembelajaran">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Akar Masalah (Level 1 &amp; Level 2)</label>
                        <input type="text" name="akar_masalah" id="rkas_akar" class="form-control form-control-sm" placeholder="Akar masalah dari Rapor Pendidikan">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Kegiatan Benahi (PBD) <span class="text-danger">*</span></label>
                        <input type="text" name="kegiatan_benahi" id="rkas_benahi" class="form-control form-control-sm" required placeholder="Program peningkatan kompetensi / pembinaan">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Padanan Nama Kegiatan ARKAS <span class="text-danger">*</span></label>
                        <input type="text" name="kegiatan_arkas" id="rkas_arkas" class="form-control form-control-sm" required placeholder="Nama kegiatan di aplikasi ARKAS">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Uraian Implementasi / Rincian Belanja</label>
                        <textarea name="uraian_belanja" id="rkas_uraian" rows="2" class="form-control form-control-sm" placeholder="Contoh: Honor narasumber IHT, konsumsi peserta, penggandaan modul ajar, pengadaan buku literasi"></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Sumber Dana</label>
                        <select name="sumber_dana" id="rkas_sumber" class="form-select form-select-sm">
                            <option value="BOS Reguler">BOS Reguler</option>
                            <option value="BOPD / BOSDA">BOPD / BOSDA</option>
                            <option value="BOS Kinerja">BOS Kinerja</option>
                            <option value="Komite / Lainnya">Komite / Lainnya</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Jadwal Pelaksanaan</label>
                        <select name="triwulan" id="rkas_tw" class="form-select form-select-sm">
                            <option value="TW 1">TW 1 (Jan–Mar)</option>
                            <option value="TW 2">TW 2 (Apr–Jun)</option>
                            <option value="TW 3">TW 3 (Jul–Sep)</option>
                            <option value="TW 4">TW 4 (Okt–Des)</option>
                            <option value="TW 1-4">TW 1–4 (Sepanjang Tahun)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Status</label>
                        <select name="status_rkas" id="rkas_status" class="form-select form-select-sm">
                            <option value="draft">Draft</option>
                            <option value="diajukan">Diajukan</option>
                            <option value="disetujui">Disetujui</option>
                            <option value="terealisasi">Terealisasi</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Volume</label>
                        <input type="number" name="volume" id="rkas_vol" class="form-control form-control-sm fw-bold" min="1" value="1" oninput="hitungTotalRkas()">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Satuan</label>
                        <input type="text" name="satuan" id="rkas_satuan" class="form-control form-control-sm" value="Kegiatan" placeholder="Kegiatan / Paket / Unit">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Harga Satuan (Rp)</label>
                        <input type="number" name="harga_satuan" id="rkas_harga" class="form-control form-control-sm fw-bold" min="0" step="1000" value="0" oninput="hitungTotalRkas()">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Total Estimasi</label>
                        <input type="text" id="rkas_total_view" class="form-control form-control-sm fw-bold text-success bg-light" value="Rp 0" readonly>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold small">Penanggung Jawab</label>
                        <input type="text" name="penanggung_jawab" id="rkas_pj" class="form-control form-control-sm" value="Wakasek Kurikulum" placeholder="Nama penanggung jawab kegiatan">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm fw-bold px-3"><i class="bi bi-save me-1"></i>Simpan Rencana RKAS</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL EDIT MAPEL -->
<div class="modal fade" id="modalEditMapel" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="simpan_mapel">
                <input type="hidden" name="id_mapel" id="edit_mp_id" value="0">
                <div class="modal-header text-white" style="background:linear-gradient(110deg,#064e3b,#0f766e);">
                    <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Edit Mata Pelajaran</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body d-grid gap-3">
                    <div>
                        <label class="form-label fw-semibold small">Nama Mata Pelajaran</label>
                        <input type="text" name="nama_mapel" id="edit_mp_nama" class="form-control" required>
                    </div>
                    <div>
                        <label class="form-label fw-semibold small">JP / Minggu</label>
                        <input type="number" name="jp_per_minggu" id="edit_mp_jp" class="form-control fw-bold" min="1" max="12" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL EDIT KELAS -->
<div class="modal fade" id="modalEditKelas" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="simpan_kelas">
                <input type="hidden" name="id_kelas" id="edit_kl_id" value="0">
                <div class="modal-header text-white" style="background:linear-gradient(110deg,#064e3b,#0f766e);">
                    <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Edit Kelas</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body d-grid gap-3">
                    <div>
                        <label class="form-label fw-semibold small">Nama Kelas</label>
                        <input type="text" name="nama_kelas" id="edit_kl_nama" class="form-control" required>
                    </div>
                    <div>
                        <label class="form-label fw-semibold small">Jurusan</label>
                        <select name="id_jurusan" id="edit_kl_jur" class="form-select" required>
                            <?php foreach ($daftar_jurusan as $jr): ?>
                                <option value="<?= (int)$jr['id_jurusan'] ?>"><?= htmlspecialchars($jr['nama_jurusan']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

