<!-- MODAL DETAIL LENGKAP SISWA DAPODIK & PRESENSI -->
<div class="modal fade" id="detailSiswaBkModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px; overflow:hidden;">
            <div class="modal-header text-white" style="background:linear-gradient(110deg,#064e3b,#0f766e);">
                <div>
                    <h5 class="modal-title mb-0 fw-bold" id="detBkNama"><i class="bi bi-person-vcard me-2"></i>Detail Lengkap Siswa Dapodik &amp; Presensi</h5>
                    <small id="detBkSub" class="opacity-75"></small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body bg-light p-3 p-md-4" id="detBkBody">
                <div class="text-center py-5 text-muted">Memuat data siswa...</div>
            </div>
            <div class="modal-footer bg-white">
                <a href="home_visit.php" class="btn btn-outline-success btn-sm"><i class="bi bi-house-door me-1"></i>Jadwalkan Home Visit</a>
                <a href="input_catatan.php" class="btn btn-success btn-sm"><i class="bi bi-pencil-square me-1"></i>Input Konseling</a>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL RESPON & OBROLAN 2 ARAH KOTAK SARAN -->
<div class="modal fade" id="tindakLanjutSaranModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <form id="formTindakLanjutSaran">
                <div class="modal-header text-white" style="background:linear-gradient(110deg,#064e3b,#0f766e);">
                    <h5 class="modal-title"><i class="bi bi-chat-heart-fill me-2"></i>Obrolan &amp; Respon Kotak Saran Siswa</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id_saran" id="tl_id_saran">
                    <div class="p-3 rounded-3 mb-3" style="background:#f6faf8; border:1px solid #d9ebe4;">
                        <div class="small text-muted mb-1">Dari: <strong id="tl_pengirim" class="text-dark">-</strong></div>
                        <div class="small text-success fw-semibold mb-1" id="tl_mapel_wrap" style="display:none;"><i class="bi bi-tag me-1"></i><span id="tl_mapel"></span></div>
                        <div class="small text-dark" id="tl_saran_preview" style="white-space:pre-line;">-</div>
                    </div>
                    <div class="mb-3">
                        <div class="small fw-bold text-muted mb-1"><i class="bi bi-chat-dots me-1"></i>Riwayat Percakapan (Asisten BK Otomatis &harr; Siswa &harr; Guru BK)</div>
                        <div id="tl_thread_box" class="border rounded-3 p-2 bg-light" style="max-height:230px; overflow-y:auto;">
                            <div class="text-center text-muted small py-2">Memuat riwayat obrolan...</div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="tl_status" class="form-label fw-semibold">Status Tindak Lanjut</label>
                        <select class="form-select form-select-sm" name="status_tindak_lanjut" id="tl_status" required>
                            <option value="ditindaklanjuti">Ditindaklanjuti</option>
                            <option value="dibaca">Sudah Dibaca</option>
                            <option value="baru">Baru</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label for="tl_catatan" class="form-label fw-semibold">Kirim Balasan / Pertanyaan Lanjutan untuk Siswa</label>
                        <textarea class="form-control" name="catatan_bk" id="tl_catatan" rows="3" required placeholder="Tuliskan balasan, apresiasi, atau pertanyaan lanjutan untuk siswa. Siswa dapat membalas langsung di akunnya..."></textarea>
                        <div class="form-text">Pesan akan langsung masuk ke percakapan di akun siswa terkait (tetap aman meskipun siswa mengirim sebagai anonim).</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-send-fill me-1"></i>Kirim ke Siswa</button>
                </div>
            </form>
        </div>
    </div>
</div>

<footer class="bk-footer">
    &copy; <?= date('Y') ?> Bimbingan Konseling SMKN 1 Cikampek &bull; Gapura Pancawaluya Jawa Barat
</footer>

