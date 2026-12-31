            <!-- HERO BANNER PORTAL MEDIA -->
            <section class="pw-hero mb-4">
                <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 position-relative">
                    <div>
                        <div class="pw-eyebrow">
                            <i class="bi bi-stars text-warning"></i>
                            <span>GAPURA PANCAWALUYA &times; ERA INDUSTRI 5.0</span>
                        </div>
                        <h2 class="fw-bold mb-1">Portal Media &amp; Identitas Visual Siswa</h2>
                        <p class="mb-0 text-white-50">Kelola foto profil siswa, pemotretan webcam langsung, dan sinkronisasi data Dapodik untuk kartu pelajar serta e-Rapor.</p>
                    </div>
                    <div class="text-lg-end">
                        <div class="small text-white-50">Kelengkapan Foto Siswa</div>
                        <div class="fs-3 fw-bold"><?= $persen_foto ?>%</div>
                        <div class="progress bg-white bg-opacity-25 mt-1" style="height: 7px; width: 180px; margin-left: auto;">
                            <div class="progress-bar bg-warning" role="progressbar" style="width: <?= min(100, max(0, $persen_foto)) ?>%"></div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 3 KPI UTAMA -->
            <div class="row g-3 mb-4">
                <div class="col-12 col-md-4">
                    <div class="pw-kpi">
                        <div>
                            <div class="pw-kpi-label">Total Siswa</div>
                            <div class="pw-kpi-value"><?= number_format($total_siswa_all) ?></div>
                            <div class="small text-muted">Terdata di database aktif</div>
                        </div>
                        <div class="pw-kpi-icon" style="background: rgba(2, 132, 199, 0.12); color: #0284c7;">
                            <i class="bi bi-people-fill"></i>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="pw-kpi" style="cursor:pointer;" onclick="window.loadMediaTab('daftar_foto')">
                        <div>
                            <div class="pw-kpi-label">Sudah Punya Foto</div>
                            <div class="pw-kpi-value text-success"><?= number_format($total_sudah_foto) ?></div>
                            <div class="small text-muted"><?= $persen_foto ?>% dari seluruh siswa</div>
                        </div>
                        <div class="pw-kpi-icon" style="background: rgba(16, 185, 129, 0.14); color: #065f46;">
                            <i class="bi bi-person-check-fill"></i>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="pw-kpi" style="cursor:pointer;" onclick="window.loadMediaTab('upload')">
                        <div>
                            <div class="pw-kpi-label">Belum Upload Foto</div>
                            <div class="pw-kpi-value" style="color: #d97706;"><?= number_format($total_belum_foto) ?></div>
                            <div class="small text-muted">Perlu pemotretan / unggah foto</div>
                        </div>
                        <div class="pw-kpi-icon" style="background: rgba(245, 158, 11, 0.15); color: #b45309;">
                            <i class="bi bi-camera-fill"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- AKSES CEPAT MODUL MEDIA -->
            <div class="pw-panel mb-4">
                <div class="pw-panel-head">
                    <h5 class="pw-panel-title"><i class="bi bi-grid-fill text-success"></i>Akses Cepat Layanan Media</h5>
                </div>
                <div class="p-3 p-md-4">
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <div class="border rounded-4 p-3 h-100 bg-light d-flex flex-column justify-content-between">
                                <div>
                                    <div class="fw-bold text-success mb-1"><i class="bi bi-camera-fill me-2"></i>Pemotretan &amp; Upload Foto</div>
                                    <p class="small text-muted mb-3">Ambil foto siswa langsung dari webcam berformat 4&times;6 (480&times;720 px) lengkap dengan detail data Dapodik.</p>
                                </div>
                                <div>
                                    <button type="button" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold" onclick="window.loadMediaTab('upload')">
                                        <i class="bi bi-camera me-1"></i>Buka Pemotretan
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="border rounded-4 p-3 h-100 bg-light d-flex flex-column justify-content-between">
                                <div>
                                    <div class="fw-bold text-warning-emphasis mb-1"><i class="bi bi-images me-2"></i>Daftar Foto Tersimpan</div>
                                    <p class="small text-muted mb-3">Cari, filter berdasarkan jurusan/kelas, pratinjau ukuran penuh, edit ulang, atau reset foto siswa.</p>
                                </div>
                                <div>
                                    <button type="button" class="btn btn-warning text-dark btn-sm rounded-pill px-3 fw-semibold" onclick="window.loadMediaTab('daftar_foto')">
                                        <i class="bi bi-collection me-1"></i>Lihat <?= number_format($total_sudah_foto) ?> Foto
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="border rounded-4 p-3 h-100 bg-light d-flex flex-column justify-content-between">
                                <div>
                                    <div class="fw-bold text-primary mb-1"><i class="bi bi-aspect-ratio-fill me-2"></i>Optimasi / Resize Foto Lama</div>
                                    <p class="small text-muted mb-3">Pindai &amp; kompresi massal foto lama ke 480&times;720 px untuk menghemat storage tanpa mengubah nama file/DB.</p>
                                </div>
                                <div>
                                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-semibold" onclick="window.loadMediaTab('optimasi')">
                                        <i class="bi bi-lightning-charge-fill me-1"></i>Mulai Optimasi
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- REKAP KELENGKAPAN FOTO PER JURUSAN -->
            <?php if (!empty($rekap_jurusan_foto)): ?>
            <div class="pw-panel">
                <div class="pw-panel-head">
                    <h5 class="pw-panel-title"><i class="bi bi-diagram-3-fill text-success"></i>Kelengkapan Foto Per Jurusan</h5>
                    <span class="pw-panel-badge" style="background: rgba(16, 185, 129, 0.12); color: #065f46;">
                        <?= count($rekap_jurusan_foto) ?> Jurusan
                    </span>
                </div>
                <div class="p-3 p-md-4">
                    <div class="row g-3">
                        <?php foreach ($rekap_jurusan_foto as $rj): ?>
                        <div class="col-12 col-md-6 col-xl-4">
                            <div class="border rounded-4 p-3 h-100 bg-white shadow-sm">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div class="fw-bold small text-success min-w-0"><?= htmlspecialchars($rj['label']) ?></div>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill flex-shrink-0"><?= $rj['persen'] ?>%</span>
                                </div>
                                <div class="progress rounded-pill mb-2" style="height: 8px;">
                                    <div class="progress-bar bg-success" role="progressbar" style="width: <?= min(100, max(0, $rj['persen'])) ?>%"></div>
                                </div>
                                <div class="d-flex justify-content-between small text-muted">
                                    <span>Sudah: <strong class="text-success"><?= number_format($rj['sudah']) ?></strong></span>
                                    <span>Belum: <strong class="text-warning-emphasis"><?= number_format($rj['belum']) ?></strong></span>
                                    <span>Total: <strong><?= number_format($rj['total']) ?></strong></span>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
