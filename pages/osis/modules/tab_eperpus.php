<?php
/**
 * Modul Tab Siswa: ePerpus — Katalog Buku & Status Pinjaman Siswa
 */
$ep_id_siswa = (int)($id_siswa ?? ($_SESSION['siswa_id'] ?? ($_SESSION['id_siswa'] ?? 0)));
$ep_today    = date('Y-m-d');

$ep_pinjaman = [];
$ep_aktif    = 0;
$ep_telat    = 0;
$ep_kembali  = 0;

if ($ep_id_siswa > 0 && ($chkP = @$conn->query("SHOW TABLES LIKE 'peminjaman'")) && $chkP->num_rows > 0) {
    if ($stP = @$conn->prepare("
        SELECT p.id_pinjam, p.tanggal_pinjam, p.tanggal_kembali, p.status,
               b.kode_buku, b.judul, b.pengarang, b.lokasi_rak, b.cover
        FROM peminjaman p
        LEFT JOIN buku b ON b.id_buku = p.id_buku
        WHERE p.id_siswa = ?
        ORDER BY (p.status = 'dipinjam') DESC, p.id_pinjam DESC
        LIMIT 30
    ")) {
        $stP->bind_param('i', $ep_id_siswa);
        if ($stP->execute()) {
            $resP = $stP->get_result();
            while ($row = $resP->fetch_assoc()) {
                $ep_pinjaman[] = $row;
                if (($row['status'] ?? '') === 'dipinjam') {
                    $ep_aktif++;
                    if (!empty($row['tanggal_kembali']) && $row['tanggal_kembali'] < $ep_today) {
                        $ep_telat++;
                    }
                } else {
                    $ep_kembali++;
                }
            }
        }
        $stP->close();
    }
}

$ep_buku = [];
$ep_total_tersedia = 0;
if (($chkB = @$conn->query("SHOW TABLES LIKE 'buku'")) && $chkB->num_rows > 0) {
    if ($resB = @$conn->query("SELECT id_buku, kode_buku, judul, pengarang, penerbit, tahun_terbit, stok, tersedia, lokasi_rak, cover, status FROM buku ORDER BY (tersedia > 0) DESC, judul ASC")) {
        while ($b = $resB->fetch_assoc()) {
            $ep_buku[] = $b;
            if ((int)($b['tersedia'] ?? 0) > 0 && !in_array(($b['status'] ?? 'tersedia'), ['rusak', 'hilang'], true)) {
                $ep_total_tersedia++;
            }
        }
    }
}

// Ambil koleksi Flipbook Digital yang sudah di-approve pustakawan
$ep_flipbooks = [];
if (($chkFb = @$conn->query("SHOW TABLES LIKE 'perpus_flipbook'")) && $chkFb->num_rows > 0) {
    if ($resFb = @$conn->query("SELECT id, judul, kategori, pengarang, created_by_name, cover, jumlah_halaman, views FROM perpus_flipbook WHERE status = 'approved' ORDER BY id DESC")) {
        while ($f = $resFb->fetch_assoc()) $ep_flipbooks[] = $f;
    }
}
?>
<div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
    <a href="dashboard.php" style="display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border-radius:999px; background:#fff; color:#0b6e63; border:1.5px solid #0b6e63; font-weight:700; font-size:0.86rem; text-decoration:none; box-shadow:0 2px 8px rgba(11,110,99,0.08);">
        <i class="bi bi-arrow-left-circle-fill"></i> Kembali ke Beranda
    </a>
</div>

<!-- Hero Banner ePerpus -->
<div style="background:linear-gradient(125deg,#065f46 0%,#059669 55%,#0d9488 100%); color:#fff; border-radius:18px; padding:22px 24px; margin-bottom:18px; box-shadow:0 12px 28px rgba(5,150,105,0.2); display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:14px;">
    <div style="min-width:0;">
        <div style="font-size:0.74rem; font-weight:700; text-transform:uppercase; letter-spacing:0.06em; opacity:0.88; margin-bottom:4px;">
            <i class="bi bi-book-half"></i> Perpustakaan Digital Sekolah
        </div>
        <h2 style="margin:0 0 4px; font-size:1.38rem; font-weight:800; color:#fff;">ePerpus Siswa</h2>
        <p style="margin:0; font-size:0.86rem; opacity:0.92;">Pantau status pinjaman buku kamu dan jelajahi katalog buku perpustakaan secara langsung.</p>
    </div>
    <div style="display:flex; flex-wrap:wrap; gap:8px;">
        <div style="background:rgba(255,255,255,0.18); border:1px solid rgba(255,255,255,0.3); border-radius:12px; padding:8px 14px; text-align:center; min-width:92px;">
            <div style="font-size:1.25rem; font-weight:800; line-height:1.1;"><?= $ep_aktif ?></div>
            <div style="font-size:0.72rem; opacity:0.9;">Dipinjam</div>
        </div>
        <div style="background:rgba(255,255,255,0.18); border:1px solid rgba(255,255,255,0.3); border-radius:12px; padding:8px 14px; text-align:center; min-width:92px;">
            <div style="font-size:1.25rem; font-weight:800; line-height:1.1;"><?= $ep_total_tersedia ?></div>
            <div style="font-size:0.72rem; opacity:0.9;">Judul Siap</div>
        </div>
    </div>
</div>

<!-- Bagian 1: Pinjaman Saya -->
<div style="background:#fff; border-radius:16px; padding:20px; box-shadow:0 8px 24px rgba(15,39,40,0.07); margin-bottom:20px;">
    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:14px;">
        <h3 style="margin:0; font-size:1.05rem; font-weight:800; color:#0f172a;">
            <i class="bi bi-bookmark-check-fill" style="color:#059669;"></i> Status Pinjaman Saya
        </h3>
        <div style="display:flex; flex-wrap:wrap; gap:6px; font-size:0.76rem; font-weight:700;">
            <span style="padding:4px 10px; border-radius:999px; background:#fef3c7; color:#b45309;">Aktif: <?= $ep_aktif ?></span>
            <?php if ($ep_telat > 0): ?>
                <span style="padding:4px 10px; border-radius:999px; background:#fee2e2; color:#b91c1c;">Terlambat: <?= $ep_telat ?></span>
            <?php endif; ?>
            <span style="padding:4px 10px; border-radius:999px; background:#dcfce7; color:#15803d;">Selesai: <?= $ep_kembali ?></span>
        </div>
    </div>

    <?php if (empty($ep_pinjaman)): ?>
        <div style="text-align:center; padding:24px 12px; color:#64748b; background:#f8fafc; border-radius:12px; border:1px dashed #cbd5e1;">
            <i class="bi bi-journal-bookmark" style="font-size:2rem; opacity:0.6; display:block; margin-bottom:6px;"></i>
            <div style="font-weight:700; color:#334155;">Belum ada riwayat peminjaman buku</div>
            <div style="font-size:0.84rem; margin-top:2px;">Kunjungi perpustakaan sekolah untuk meminjam buku dari katalog di bawah.</div>
        </div>
    <?php else: ?>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:12px;">
            <?php foreach ($ep_pinjaman as $pj):
                $isAktif = ($pj['status'] ?? '') === 'dipinjam';
                $isTelat = $isAktif && !empty($pj['tanggal_kembali']) && $pj['tanggal_kembali'] < $ep_today;
                $borderAccent = $isTelat ? '#dc2626' : ($isAktif ? '#d97706' : '#059669');
                $badgeBg = $isTelat ? '#fee2e2' : ($isAktif ? '#fef3c7' : '#dcfce7');
                $badgeFg = $isTelat ? '#b91c1c' : ($isAktif ? '#b45309' : '#15803d');
                $badgeLbl = $isTelat ? 'Terlambat' : ($isAktif ? 'Sedang Dipinjam' : 'Dikembalikan');
            ?>
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-left:4px solid <?= $borderAccent ?>; border-radius:12px; padding:14px; min-width:0;">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; margin-bottom:6px;">
                    <div style="font-weight:800; font-size:0.94rem; color:#0f172a; line-height:1.35; overflow:hidden; text-overflow:ellipsis;">
                        <?= htmlspecialchars($pj['judul'] ?: 'Buku', ENT_QUOTES, 'UTF-8') ?>
                    </div>
                    <span style="flex-shrink:0; padding:3px 9px; border-radius:999px; font-size:0.72rem; font-weight:800; background:<?= $badgeBg ?>; color:<?= $badgeFg ?>;">
                        <?= $badgeLbl ?>
                    </span>
                </div>
                <div style="font-size:0.8rem; color:#64748b; margin-bottom:6px;">
                    <?= htmlspecialchars($pj['kode_buku'] ?: '-', ENT_QUOTES, 'UTF-8') ?>
                    <?= !empty($pj['lokasi_rak']) ? ' &bull; Rak ' . htmlspecialchars($pj['lokasi_rak'], ENT_QUOTES, 'UTF-8') : '' ?>
                </div>
                <div style="font-size:0.79rem; color:#334155;">
                    <i class="bi bi-calendar-event" style="color:#059669;"></i> Pinjam: <strong><?= htmlspecialchars($pj['tanggal_pinjam'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                    <i class="bi bi-calendar-check" style="color:<?= $isTelat ? '#dc2626' : '#0284c7' ?>;"></i> <?= $isAktif ? 'Batas Kembali' : 'Dikembalikan' ?>:
                    <strong style="color:<?= $isTelat ? '#dc2626' : '#0f172a' ?>;"><?= htmlspecialchars($pj['tanggal_kembali'] ?: '-', ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Bagian 1b: Rak Flipbook & Modul Digital (Approved) -->
<div style="background:#fff; border-radius:16px; padding:20px; box-shadow:0 8px 24px rgba(15,39,40,0.07); margin-bottom:20px;">
    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
        <div>
            <h3 style="margin:0; font-size:1.05rem; font-weight:800; color:#0f172a;">
                <i class="bi bi-journal-richtext" style="color:#d97706;"></i> Rak Flipbook &amp; Modul Digital
            </h3>
            <div style="font-size:0.8rem; color:#64748b;"><?= count($ep_flipbooks) ?> e-Book &amp; modul interaktif siap dibaca langsung</div>
        </div>
        <?php if (!empty($ep_flipbooks)): ?>
            <input type="text" id="epSearchFlip" placeholder="Cari judul flipbook, kategori, guru..." style="width:100%; max-width:280px; padding:8px 12px; border:1.5px solid #cbd5e1; border-radius:10px; font-size:0.85rem; outline:none;">
        <?php endif; ?>
    </div>

    <?php if (empty($ep_flipbooks)): ?>
        <div style="text-align:center; padding:22px 12px; color:#64748b; background:#f8fafc; border-radius:12px; border:1px dashed #cbd5e1;">
            <i class="bi bi-book-half" style="font-size:1.9rem; opacity:0.55; display:block; margin-bottom:6px;"></i>
            <div style="font-weight:700; color:#334155;">Belum ada Flipbook Digital yang tayang</div>
            <div style="font-size:0.83rem; margin-top:2px;">Modul ajar &amp; bacaan digital dari guru/pustakawan akan muncul di sini setelah disetujui.</div>
        </div>
    <?php else: ?>
        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(250px, 1fr)); gap:12px;">
            <?php foreach ($ep_flipbooks as $fb):
                $cvFile = trim((string)($fb['cover'] ?? ''));
                $cvPath = __DIR__ . '/../../../perpus/uploads/flipbook_covers/' . basename($cvFile);
                $cvUrl  = ($cvFile !== '' && is_file($cvPath)) ? '../../perpus/uploads/flipbook_covers/' . rawurlencode(basename($cvFile)) : '';
                $fKey   = strtolower(($fb['judul'] ?? '') . ' ' . ($fb['kategori'] ?? '') . ' ' . ($fb['pengarang'] ?? '') . ' ' . ($fb['created_by_name'] ?? ''));
            ?>
            <div class="ep-flip-card" data-search="<?= htmlspecialchars($fKey, ENT_QUOTES, 'UTF-8') ?>" style="display:flex; gap:12px; padding:12px; border:1px solid #e2e8f0; border-radius:14px; background:#fff; box-shadow:0 2px 8px rgba(15,23,42,0.03); min-width:0;">
                <div style="flex-shrink:0;">
                    <?php if ($cvUrl !== ''): ?>
                        <img src="<?= htmlspecialchars($cvUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Cover" style="width:58px; height:80px; object-fit:cover; border-radius:8px; border:1px solid #e2e8f0;">
                    <?php else: ?>
                        <div style="width:58px; height:80px; border-radius:8px; background:#fef3c7; color:#d97706; display:flex; align-items:center; justify-content:center; font-size:1.4rem; border:1px solid #fde68a;">
                            <i class="bi bi-journal-richtext"></i>
                        </div>
                    <?php endif; ?>
                </div>
                <div style="min-width:0; flex:1; display:flex; flex-direction:column; justify-content:space-between;">
                    <div>
                        <span style="display:inline-block; padding:2px 8px; border-radius:999px; font-size:0.68rem; font-weight:700; background:#fef3c7; color:#b45309; margin-bottom:4px;">
                            <?= htmlspecialchars($fb['kategori'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <div style="font-weight:800; font-size:0.9rem; color:#0f172a; line-height:1.3; overflow:hidden; text-overflow:ellipsis; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical;">
                            <?= htmlspecialchars($fb['judul'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div style="font-size:0.76rem; color:#64748b; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-top:2px;">
                            <?= htmlspecialchars($fb['pengarang'] ?: $fb['created_by_name'], ENT_QUOTES, 'UTF-8') ?>
                            <?= (int)$fb['jumlah_halaman'] > 0 ? ' &bull; ' . (int)$fb['jumlah_halaman'] . ' hal' : '' ?>
                        </div>
                    </div>
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:6px; margin-top:8px;">
                        <span style="font-size:0.72rem; color:#64748b;"><i class="bi bi-eye"></i> <?= number_format((int)$fb['views']) ?></span>
                        <a href="../../perpus/baca.php?id=<?= (int)$fb['id'] ?>" target="_blank" style="display:inline-flex; align-items:center; gap:5px; padding:5px 12px; border-radius:999px; background:#065f46; color:#fff; font-size:0.76rem; font-weight:700; text-decoration:none;">
                            <i class="bi bi-book-half"></i> Baca 3D
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Bagian 2: Katalog Buku Perpustakaan -->
<div style="background:#fff; border-radius:16px; padding:20px; box-shadow:0 8px 24px rgba(15,39,40,0.07);">
    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
        <div>
            <h3 style="margin:0; font-size:1.05rem; font-weight:800; color:#0f172a;">
                <i class="bi bi-journal-text" style="color:#059669;"></i> Katalog Buku Perpustakaan
            </h3>
            <div style="font-size:0.8rem; color:#64748b;"><?= count($ep_buku) ?> judul tersedia dalam sistem ePerpus</div>
        </div>
        <div style="display:flex; flex-wrap:wrap; gap:8px; width:100%; max-width:440px;">
            <input type="text" id="epSearchBuku" placeholder="Cari judul, pengarang, kode, rak..." style="flex:1; min-width:180px; padding:8px 12px; border:1.5px solid #cbd5e1; border-radius:10px; font-size:0.86rem; outline:none;">
            <select id="epFilterTersedia" style="padding:8px 10px; border:1.5px solid #cbd5e1; border-radius:10px; font-size:0.84rem; background:#fff;">
                <option value="all">Semua Buku</option>
                <option value="ready">Tersedia Saja</option>
            </select>
        </div>
    </div>

    <?php if (empty($ep_buku)): ?>
        <div style="text-align:center; padding:28px 12px; color:#64748b;">
            <i class="bi bi-book" style="font-size:2.2rem; opacity:0.5; display:block; margin-bottom:6px;"></i>
            Belum ada koleksi buku di katalog perpustakaan.
        </div>
    <?php else: ?>
        <div id="epBukuGrid" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(250px, 1fr)); gap:12px;">
            <?php foreach ($ep_buku as $bk):
                $tersedia = (int)($bk['tersedia'] ?? 0);
                $stok     = (int)($bk['stok'] ?? 0);
                $isReady  = ($tersedia > 0 && !in_array(($bk['status'] ?? 'tersedia'), ['rusak', 'hilang'], true));
                $cvFile   = trim((string)($bk['cover'] ?? ''));
                $cvPath   = __DIR__ . '/../../../perpus/uploads/buku/' . basename($cvFile);
                $cvUrl    = ($cvFile !== '' && is_file($cvPath)) ? '../../perpus/uploads/buku/' . rawurlencode(basename($cvFile)) : '';
                $sKey     = strtolower(($bk['kode_buku'] ?? '') . ' ' . ($bk['judul'] ?? '') . ' ' . ($bk['pengarang'] ?? '') . ' ' . ($bk['penerbit'] ?? '') . ' ' . ($bk['lokasi_rak'] ?? ''));
            ?>
            <div class="ep-buku-card" data-search="<?= htmlspecialchars($sKey, ENT_QUOTES, 'UTF-8') ?>" data-ready="<?= $isReady ? '1' : '0' ?>" style="display:flex; gap:12px; padding:12px; border:1px solid #e2e8f0; border-radius:14px; background:#fff; box-shadow:0 2px 8px rgba(15,23,42,0.03); min-width:0;">
                <div style="flex-shrink:0;">
                    <?php if ($cvUrl !== ''): ?>
                        <img src="<?= htmlspecialchars($cvUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Cover" style="width:54px; height:74px; object-fit:cover; border-radius:8px; border:1px solid #e2e8f0;">
                    <?php else: ?>
                        <div style="width:54px; height:74px; border-radius:8px; background:#ecfdf5; color:#059669; display:flex; align-items:center; justify-content:center; font-size:1.35rem; border:1px solid #d1fae5;">
                            <i class="bi bi-book"></i>
                        </div>
                    <?php endif; ?>
                </div>
                <div style="min-width:0; flex:1; display:flex; flex-direction:column; justify-content:space-between;">
                    <div>
                        <div style="font-weight:800; font-size:0.9rem; color:#0f172a; line-height:1.3; margin-bottom:2px; overflow:hidden; text-overflow:ellipsis; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical;">
                            <?= htmlspecialchars($bk['judul'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div style="font-size:0.78rem; color:#64748b; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                            <?= htmlspecialchars($bk['pengarang'] ?: 'Tanpa Pengarang', ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    </div>
                    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:5px; margin-top:8px;">
                        <span style="padding:2px 8px; border-radius:999px; font-size:0.7rem; font-weight:700; background:<?= $isReady ? '#dcfce7' : '#fee2e2' ?>; color:<?= $isReady ? '#15803d' : '#b91c1c' ?>;">
                            <?= $isReady ? "Tersedia ($tersedia/$stok)" : 'Dipinjam / Habis' ?>
                        </span>
                        <?php if (!empty($bk['lokasi_rak'])): ?>
                            <span style="padding:2px 8px; border-radius:999px; font-size:0.7rem; font-weight:600; background:#f1f5f9; color:#475569; border:1px solid #e2e8f0;">
                                Rak <?= htmlspecialchars($bk['lokasi_rak'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
(function(){
    var inp = document.getElementById('epSearchBuku');
    var sel = document.getElementById('epFilterTersedia');
    function applyFilter(){
        var q = (inp ? inp.value : '').trim().toLowerCase();
        var mode = sel ? sel.value : 'all';
        document.querySelectorAll('.ep-buku-card').forEach(function(card){
            var matchQ = !q || (card.getAttribute('data-search') || '').indexOf(q) !== -1;
            var matchR = (mode !== 'ready') || card.getAttribute('data-ready') === '1';
            card.style.display = (matchQ && matchR) ? 'flex' : 'none';
        });
    }
    if (inp) inp.addEventListener('input', applyFilter);
    if (sel) sel.addEventListener('change', applyFilter);

    var inpFlip = document.getElementById('epSearchFlip');
    if (inpFlip) {
        inpFlip.addEventListener('input', function(){
            var q = inpFlip.value.trim().toLowerCase();
            document.querySelectorAll('.ep-flip-card').forEach(function(card){
                card.style.display = (!q || (card.getAttribute('data-search') || '').indexOf(q) !== -1) ? 'flex' : 'none';
            });
        });
    }
})();
</script>
