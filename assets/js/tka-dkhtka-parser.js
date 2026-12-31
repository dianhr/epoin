/**
 * Client-side Parser PDF DKHTKA (Daftar Kolektif Hasil Tes Kemampuan Akademik) berbasis pdf.js.
 * Membaca 1 file PDF kolektif ratusan siswa langsung di browser (tanpa beban PHP 7.4 di server),
 * lalu mengirim hasil terstruktur per batch ke ajax/tka_dkhtka_import.php.
 */
(function () {
    const NO_PESERTA_RE = /^T\d-\d{2}-\d{2}-\d{2}-\d{4}-\d{4}-\d$/i;
    const NISN_RE       = /^\d{9,10}$/;
    const SCORE_RE      = /^(\d{2,3}\.\d{2}|-)$/;
    const PREDIKAT_RE   = /^\((Istimewa|Baik|Memadai|Kurang|-)\)$/i;

    function sortReadingOrder(items) {
        return items.slice().sort(function (a, b) {
            if (Math.abs(b.y - a.y) > 3.5) return b.y - a.y;
            return a.x - b.x;
        });
    }

    function joinText(items) {
        return sortReadingOrder(items)
            .map(function (it) { return it.str; })
            .join(' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function detectColumns(items, fallbackCols) {
        // Cari posisi X header tabel pada halaman
        let xNoPes = null, xNama = null, xTtl = null;
        let xBind = null, xBing = null, xMat = null;
        let xP1Mapel = null, xP1Nilai = null, xP2Mapel = null, xP2Nilai = null, xKet = null;

        const mapelHeaders = [];
        const nilaiHeaders = [];
        let maxHeaderY = 0;

        items.forEach(function (it) {
            const s = it.str.trim();
            if (s === 'Nomor Peserta' || s === 'Nama Peserta' || s === 'Matematika' || s === 'Keterangan') {
                if (it.y > maxHeaderY) maxHeaderY = it.y;
            }
        });

        // Ambil item yang berada di zona header (sekitar maxHeaderY +/- 35pt)
        const headerItems = maxHeaderY > 0
            ? items.filter(function (it) { return Math.abs(it.y - maxHeaderY) <= 40; })
            : items;

        headerItems.forEach(function (it) {
            const s = it.str.trim();
            if (s === 'Nomor Peserta') xNoPes = it.x;
            else if (s === 'Nama Peserta') xNama = it.x;
            else if (s.indexOf('Tempat') === 0) xTtl = it.x;
            else if (s === 'Indonesia') xBind = it.x;
            else if (s === 'Inggris') xBing = it.x;
            else if (s === 'Matematika') xMat = it.x;
            else if (s === 'Mata Pelajaran') mapelHeaders.push(it.x);
            else if (s === 'Nilai') nilaiHeaders.push(it.x);
            else if (s === 'Keterangan') xKet = it.x;
        });

        mapelHeaders.sort(function (a, b) { return a - b; });
        nilaiHeaders.sort(function (a, b) { return a - b; });
        if (mapelHeaders.length >= 2) {
            xP1Mapel = mapelHeaders[0];
            xP2Mapel = mapelHeaders[1];
        }
        if (nilaiHeaders.length >= 2) {
            xP1Nilai = nilaiHeaders[0];
            xP2Nilai = nilaiHeaders[1];
        }

        if (xBind && xBing && xMat && xP1Nilai && xP2Nilai) {
            return {
                xNoPes:   xNoPes || (fallbackCols ? fallbackCols.xNoPes : 55),
                xNama:    xNama || (fallbackCols ? fallbackCols.xNama : 155),
                xTtl:     xTtl || (fallbackCols ? fallbackCols.xTtl : 285),
                xBind:    xBind,
                xBing:    xBing,
                xMat:     xMat,
                xP1Mapel: xP1Mapel || (xMat + 45),
                xP1Nilai: xP1Nilai,
                xP2Mapel: xP2Mapel || (xP1Nilai + 35),
                xP2Nilai: xP2Nilai,
                xKet:     xKet || (xP2Nilai + 45),
            };
        }
        return fallbackCols;
    }

    function extractScoreAndPredikat(items) {
        let nilai = '-';
        let pred = '-';
        items.forEach(function (it) {
            const s = it.str.trim();
            if (SCORE_RE.test(s) && nilai === '-') {
                nilai = s;
            } else {
                const m = s.match(PREDIKAT_RE);
                if (m) pred = m[1];
            }
        });
        return { nilai: nilai, predikat: pred };
    }

    function parsePageRows(items, cols) {
        const anchors = items
            .filter(function (it) { return NO_PESERTA_RE.test(it.str.trim()); })
            .sort(function (a, b) { return b.y - a.y; });

        if (!anchors.length || !cols) return [];

        // Batas bawah halaman (sebelum footer "Dicetak dari")
        let footerY = 0;
        items.forEach(function (it) {
            if (it.str.indexOf('Dicetak dari') !== -1 && it.y > footerY) {
                footerY = it.y + 8;
            }
        });

        // Estimasi tinggi baris rata-rata
        let avgRowH = 26;
        if (anchors.length >= 2) {
            let diffs = [];
            for (let i = 0; i < anchors.length - 1; i++) {
                const d = anchors[i].y - anchors[i + 1].y;
                if (d > 14 && d < 60) diffs.push(d);
            }
            if (diffs.length) {
                diffs.sort(function (a, b) { return a - b; });
                avgRowH = diffs[Math.floor(diffs.length / 2)];
            }
        }

        // Hitung batas kolom X secara dinamis dari posisi header
        const bNoPesLeft  = cols.xNoPes - 18;
        const bNamaLeft   = cols.xNoPes + 92; // Nomor peserta lebarnya ~95pt, Nama mulai kanan garis kolom
        // Lebih akurat: gunakan posisi X aktual item nama/ttl bila tersedia, atau titik tengah
        const xNamaStart  = Math.min(cols.xNama - 30, (cols.xNoPes + cols.xNama) / 2 + 12);
        const xTtlStart   = (cols.xNama + cols.xTtl) / 2 + 10;
        const xBindCenter = cols.xBind + 12;
        const xBingCenter = cols.xBing + 10;
        const xMatCenter  = cols.xMat + 15;
        const xP1NCenter  = cols.xP1Nilai + 8;
        const xP2NCenter  = cols.xP2Nilai + 8;

        const bBindLeft = xBindCenter - 26;
        const bBingLeft = (xBindCenter + xBingCenter) / 2;
        const bMatLeft  = (xBingCenter + xMatCenter) / 2;
        const bP1MLeft  = xMatCenter + 24;
        const bP1NLeft  = xP1NCenter - 22;
        const bP2MLeft  = xP1NCenter + 22;
        const bP2NLeft  = xP2NCenter - 22;
        const bKetLeft  = xP2NCenter + 24;

        const rows = [];
        for (let i = 0; i < anchors.length; i++) {
            const anc = anchors[i];
            const yTop = (i === 0) ? (anc.y + 12) : ((anchors[i - 1].y + anc.y) / 2 - 2);
            let yBot = (i === anchors.length - 1) ? (anc.y - Math.max(22, avgRowH * 0.72)) : ((anc.y + anchors[i + 1].y) / 2 - 2);
            if (footerY > 0 && yBot < footerY) yBot = footerY;

            const rowItems = items.filter(function (it) {
                return it.y <= yTop && it.y > yBot && it.str.trim() !== '';
            });

            const cNo = [], cId = [], cNama = [], cTtl = [];
            const cBind = [], cBing = [], cMat = [], cP1M = [], cP1N = [], cP2M = [], cP2N = [];

            rowItems.forEach(function (it) {
                const x = it.x;
                if (x < bNoPesLeft) cNo.push(it);
                else if (x < xNamaStart) cId.push(it);
                else if (x < xTtlStart) cNama.push(it);
                else if (x < bBindLeft) cTtl.push(it);
                else if (x < bBingLeft) cBind.push(it);
                else if (x < bMatLeft) cBing.push(it);
                else if (x < bP1MLeft) cMat.push(it);
                else if (x < bP1NLeft) cP1M.push(it);
                else if (x < bP2MLeft) cP1N.push(it);
                else if (x < bP2NLeft) cP2M.push(it);
                else if (x < bKetLeft) cP2N.push(it);
            });

            // Ekstrak nomor urut, nomor peserta, NISN
            let noUrut = 0;
            const noTxt = joinText(cNo).replace(/\D+/g, '');
            if (noTxt) noUrut = parseInt(noTxt, 10) || 0;

            let nisn = '';
            cId.forEach(function (it) {
                const s = it.str.trim();
                if (NISN_RE.test(s)) nisn = s;
            });

            // Antisipasi jika ada teks nama yang posisinya sedikit ke kiri/kanan garis kolom
            const bind = extractScoreAndPredikat(cBind);
            const bing = extractScoreAndPredikat(cBing);
            const mat  = extractScoreAndPredikat(cMat);
            const p1   = extractScoreAndPredikat(cP1N);
            const p2   = extractScoreAndPredikat(cP2N);

            rows.push({
                no_urut:       noUrut,
                nomor_peserta: anc.str.trim(),
                nisn:          nisn,
                nama_peserta:  joinText(cNama),
                ttl:           joinText(cTtl),
                bind_nilai:    bind.nilai,
                bind_predikat: bind.predikat,
                bing_nilai:    bing.nilai,
                bing_predikat: bing.predikat,
                mat_nilai:     mat.nilai,
                mat_predikat:  mat.predikat,
                pil1_mapel:    joinText(cP1M),
                pil1_nilai:    p1.nilai,
                pil1_predikat: p1.predikat,
                pil2_mapel:    joinText(cP2M),
                pil2_nilai:    p2.nilai,
                pil2_predikat: p2.predikat,
            });
        }
        return rows;
    }

    window.startImportDkhtkaPdf = async function () {
        const fileInput = document.getElementById('dkhtkaPdfFile');
        const taInput   = document.getElementById('dkhtkaTahunAjaran');
        const btn       = document.getElementById('btnImportDkhtka');
        const statusBox = document.getElementById('dkhtkaStatusBox');

        if (!fileInput || !fileInput.files || !fileInput.files.length) {
            alert('Silakan pilih file PDF DKHTKA terlebih dahulu.');
            return;
        }
        const file = fileInput.files[0];
        if (!/\.pdf$/i.test(file.name)) {
            alert('File harus berformat PDF (.pdf).');
            return;
        }
        if (typeof window.pdfjsLib === 'undefined') {
            alert('Library PDF.js belum termuat. Pastikan koneksi internet aktif lalu muat ulang halaman.');
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Membaca PDF...';
        statusBox.className = 'alert alert-info mt-3 mb-0 small';
        statusBox.textContent = 'Membuka dan membaca seluruh halaman PDF DKHTKA...';

        try {
            const arrayBuf = await file.arrayBuffer();
            const pdf = await window.pdfjsLib.getDocument({ data: arrayBuf }).promise;
            const totalPages = pdf.numPages;

            let allRows = [];
            let lastCols = null;

            for (let p = 1; p <= totalPages; p++) {
                statusBox.textContent = 'Membaca halaman ' + p + ' dari ' + totalPages + ' (' + allRows.length + ' peserta terdeteksi)...';
                const page = await pdf.getPage(p);
                const tc = await page.getTextContent();
                const items = tc.items
                    .map(function (it) {
                        return {
                            str: String(it.str || '').trim(),
                            x:   Number(it.transform[4] || 0),
                            y:   Number(it.transform[5] || 0),
                        };
                    })
                    .filter(function (it) { return it.str !== ''; });

                const cols = detectColumns(items, lastCols);
                if (cols) lastCols = cols;
                const pageRows = parsePageRows(items, lastCols);
                allRows = allRows.concat(pageRows);
            }

            if (!allRows.length) {
                statusBox.className = 'alert alert-danger mt-3 mb-0 small';
                statusBox.textContent = 'Tidak ditemukan baris peserta DKHTKA di dalam file PDF ini. Pastikan file adalah PDF resmi DKHTKA (bukan hasil scan gambar).';
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-magic me-1"></i>Baca &amp; Impor DKHTKA';
                return;
            }

            // Kirim ke server per batch 100 baris agar ringan di PHP 7.4
            const BATCH = 100;
            let totalSaved = 0, totalMatched = 0, totalUnmatched = 0;
            const tahunAjaran = taInput ? taInput.value.trim() : '';

            for (let offset = 0; offset < allRows.length; offset += BATCH) {
                const chunk = allRows.slice(offset, offset + BATCH);
                statusBox.textContent = 'Menyimpan ke database (' + Math.min(offset + chunk.length, allRows.length) + ' / ' + allRows.length + ' peserta)...';

                const resp = await fetch('../../ajax/tka_dkhtka_import.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        tahun_ajaran: tahunAjaran,
                        sumber_file:  file.name,
                        rows:         chunk,
                    }),
                });
                const res = await resp.json();
                if (!res || !res.ok) {
                    throw new Error((res && res.message) || 'Gagal menyimpan batch ke server.');
                }
                totalSaved += Number(res.saved || 0);
                totalMatched += Number(res.matched || 0);
                totalUnmatched += Number(res.unmatched || 0);
            }

            statusBox.className = 'alert alert-success mt-3 mb-0 small';
            statusBox.innerHTML = '<strong>Impor DKHTKA selesai!</strong> Total <strong>' + totalSaved + '</strong> peserta tersimpan (' + totalMatched + ' otomatis cocok dengan akun siswa, ' + totalUnmatched + ' belum cocok). Memuat ulang halaman...';
            setTimeout(function () {
                window.location.href = '?tab=tka';
            }, 1200);
        } catch (err) {
            statusBox.className = 'alert alert-danger mt-3 mb-0 small';
            statusBox.textContent = 'Terjadi kesalahan: ' + (err && err.message ? err.message : String(err));
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-magic me-1"></i>Baca &amp; Impor DKHTKA';
        }
    };
})();
