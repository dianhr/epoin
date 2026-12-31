    <!-- Modal Detail Tanggal Ketidakhadiran (Sakit / Izin / Alfa) -->
    <div class="modal fade" id="modalDetailAbsenRapor" tabindex="-1" aria-labelledby="modalDetailAbsenRaporLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header text-white" id="modalDetailAbsenHead" style="background: linear-gradient(135deg, #0f172a, #1e3a8a);">
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="modalDetailAbsenRaporLabel">Rincian Tanggal Kehadiran</h5>
                        <small class="text-white-50" id="modalDetailAbsenSub">-</small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-4">
                    <div id="detailAbsenLoading" class="text-center py-3">
                        <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                        <span class="small text-muted">Memuat rincian tanggal...</span>
                    </div>
                    <div id="detailAbsenContent" class="d-none">
                        <div class="small text-muted mb-2" id="detailAbsenPeriode"></div>
                        <div id="detailAbsenList"></div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
