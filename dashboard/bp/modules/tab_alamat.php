            <div class="bk-panel">
                <div class="bk-panel-head">
                    <div>
                        <h5><i class="bi bi-geo-alt-fill text-success"></i> Direktori Alamat &amp; Presensi Siswa</h5>
                        <small class="text-muted">Alamat lengkap terhubung Dapodik (termasuk peta Home Visit), data wali, dan rekap presensi berdasarkan periode.</small>
                    </div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <select id="filterPeriodeDir" class="form-select form-select-sm" style="width:auto;">
                            <option value="semua">Presensi: Semua Waktu</option>
                            <option value="bulan_ini">Presensi: Bulan Ini</option>
                            <option value="30_hari">Presensi: 30 Hari Terakhir</option>
                            <option value="hari_ini">Presensi: Hari Ini</option>
                        </select>
                        <select id="filterKelasDir" class="form-select form-select-sm" style="width:auto; min-width:155px;">
                            <option value="0">Semua Kelas</option>
                            <?php foreach ($daftar_kelas as $k): ?>
                                <option value="<?= (int)$k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="input-group input-group-sm" style="width: 240px;">
                            <input type="search" id="cariSiswaDir" class="form-control" placeholder="Cari nama, NIS, atau NISN...">
                            <button class="btn btn-success" type="button" onclick="cariDirektoriSiswa(1)"><i class="bi bi-search"></i></button>
                        </div>
                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="resetDirektoriSiswa()" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table bk-table mb-0">
                        <thead>
                            <tr>
                                <th>Siswa</th>
                                <th>Kelas &amp; Jurusan</th>
                                <th>Alamat (Dapodik)</th>
                                <th>Rekap Presensi</th>
                                <th class="text-center">% Hadir</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyDirektoriSiswa">
                            <tr><td colspan="6" class="text-center text-muted py-4">Memuat direktori alamat &amp; presensi siswa...</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="px-3 py-2 border-top bg-light d-flex flex-wrap justify-content-between align-items-center gap-2" id="dirPagingBar">
                    <div class="small text-muted" id="dirPagingInfo">Memuat data...</div>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary" id="dirPrevBtn" onclick="cariDirektoriSiswa(dirCurrentPage - 1)" disabled>
                            <i class="bi bi-chevron-left"></i> Sebelumnya
                        </button>
                        <button type="button" class="btn btn-outline-secondary disabled" id="dirPageBadge">Hal 1 / 1</button>
                        <button type="button" class="btn btn-outline-secondary" id="dirNextBtn" onclick="cariDirektoriSiswa(dirCurrentPage + 1)" disabled>
                            Berikutnya <i class="bi bi-chevron-right"></i>
                        </button>
                    </div>
                </div>
            </div>
