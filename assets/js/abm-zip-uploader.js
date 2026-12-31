/**
 * Client-side ZIP Unpacker + PDF Compressor + Sequential PDF Uploader untuk Hasil ABM (Kelas XI).
 * - Membuka file .zip (meski berukuran 70MB+) langsung di browser dengan JSZip.
 * - Mengompresi tiap halaman PDF (~1,96 MB -> ~180-250 KB, hemat ~88% disk server) menggunakan pdf.js + pdf-lib
 *   tanpa fetch(dataUrl) agar aman terhadap CSP di server produksi HTTPS.
 * - Mengunggah 1 PDF terkompresi per request ke ajax/tka_abm_upload_one.php (anti-timeout & anti-limit PHP 7.4).
 */
(function () {
    function fmtMb(bytes) {
        return (bytes / 1048576).toFixed(2) + ' MB';
    }

    function escHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function dataUrlToUint8Array(dataUrl) {
        const parts = dataUrl.split(',');
        const binStr = atob(parts[1] || '');
        const len = binStr.length;
        const bytes = new Uint8Array(len);
        for (let i = 0; i < len; i++) {
            bytes[i] = binStr.charCodeAt(i);
        }
        return bytes;
    }

    function extractAbmScoresFromText(fullText) {
        const txt = String(fullText || '').replace(/\s+/g, ' ');
        const getDim = function (labelRegex) {
            // Pola: "42 Kemampuan Klerikal" atau "Kemampuan Klerikal 42"
            const m1 = txt.match(new RegExp('(\\d{1,3})\\s+Kemampuan\\s+' + labelRegex, 'i'));
            if (m1) return parseInt(m1[1], 10);
            const m2 = txt.match(new RegExp('Kemampuan\\s+' + labelRegex + '\\s+(\\d{1,3})', 'i'));
            if (m2) return parseInt(m2[1], 10);
            return null;
        };
        const klerikal = getDim('Klerikal');
        const mekanik = getDim('Mekanik');
        const verbal = getDim('Verbal');
        const spasial = getDim('Spasial');
        const kuantitatif = getDim('Kuantitatif');
        const penggunaan_bahasa = getDim('Penggunaan\\s+Bahasa');
        const penalaran = getDim('Penalaran');

        const vals = [klerikal, mekanik, verbal, spasial, kuantitatif, penggunaan_bahasa, penalaran];
        const validCnt = vals.filter(function (v) { return v !== null && !isNaN(v); }).length;
        if (validCnt < 3) return null;

        const dims = [
            ['Klerikal', klerikal || 0],
            ['Mekanik', mekanik || 0],
            ['Verbal', verbal || 0],
            ['Spasial', spasial || 0],
            ['Kuantitatif', kuantitatif || 0],
            ['Penggunaan Bahasa', penggunaan_bahasa || 0],
            ['Penalaran', penalaran || 0],
        ].sort(function (a, b) { return b[1] - a[1]; });

        const tglM = txt.match(/Tanggal\s+Pelaksanaan\s*[•:\-]?\s*([0-9]{1,2}\s+[A-Za-z]+\s+[0-9]{4})/i);

        return {
            has_scores: true,
            klerikal: klerikal || 0,
            mekanik: mekanik || 0,
            verbal: verbal || 0,
            spasial: spasial || 0,
            kuantitatif: kuantitatif || 0,
            penggunaan_bahasa: penggunaan_bahasa || 0,
            penalaran: penalaran || 0,
            bakat_1: dims[0][0],
            bakat_2: dims[1][0],
            bakat_3: dims[2][0],
            tanggal_tes: tglM ? tglM[1] : '',
        };
    }

    async function processPdfForUpload(origBlob, doCompress) {
        if (typeof window.pdfjsLib === 'undefined') {
            return { blob: origBlob, scores: null };
        }
        let scores = null;
        try {
            const origBuf = await origBlob.arrayBuffer();
            const pdf = await window.pdfjsLib.getDocument({ data: origBuf.slice(0) }).promise;

            // Ekstrak teks halaman 1 untuk skor 7 dimensi ABM (untuk analisis ML)
            try {
                const p1 = await pdf.getPage(1);
                const tc = await p1.getTextContent();
                const fullTxt = tc.items.map(function (it) { return it.str; }).join(' ');
                scores = extractAbmScoresFromText(fullTxt);
            } catch (eTxt) {
                scores = null;
            }

            if (!doCompress || typeof window.PDFLib === 'undefined') {
                return { blob: origBlob, scores: scores };
            }

            const outDoc = await window.PDFLib.PDFDocument.create();
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d', { alpha: false });

            for (let p = 1; p <= pdf.numPages; p++) {
                const page = await pdf.getPage(p);
                const baseVp = page.getViewport({ scale: 1.0 });
                const renderVp = page.getViewport({ scale: 2.0 });

                canvas.width = Math.round(renderVp.width);
                canvas.height = Math.round(renderVp.height);
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);

                await page.render({ canvasContext: ctx, viewport: renderVp }).promise;

                const dataUrl = canvas.toDataURL('image/jpeg', 0.80);
                const jpgBytes = dataUrlToUint8Array(dataUrl);
                const jpgImg = await outDoc.embedJpg(jpgBytes);

                const newPage = outDoc.addPage([baseVp.width, baseVp.height]);
                newPage.drawImage(jpgImg, {
                    x: 0,
                    y: 0,
                    width: baseVp.width,
                    height: baseVp.height,
                });
            }

            canvas.width = 1;
            canvas.height = 1;

            const outBytes = await outDoc.save({ useObjectStreams: true });
            const compressedBlob = new Blob([outBytes], { type: 'application/pdf' });

            const finalBlob = (compressedBlob.size > 0 && compressedBlob.size < origBlob.size)
                ? compressedBlob
                : origBlob;
            return { blob: finalBlob, scores: scores };
        } catch (e) {
            return { blob: origBlob, scores: scores };
        }
    }

    // Ekspor helper agar halaman Analisis ML juga bisa memakai extractor yang sama
    window.extractAbmScoresFromText = extractAbmScoresFromText;

    window.startUploadAbmZipOrPdf = async function () {
        const fileInput   = document.getElementById('abmFilesInput');
        const taInput     = document.getElementById('abmTahunAjaran');
        const compressChk = document.getElementById('abmCompressChk');
        const btn         = document.getElementById('btnUploadAbm');
        const statusBox   = document.getElementById('abmUploadStatus');
        const progWrap    = document.getElementById('abmProgressWrap');
        const progBar     = document.getElementById('abmProgressBar');

        if (!fileInput || !fileInput.files || !fileInput.files.length) {
            alert('Silakan pilih minimal satu file .ZIP kelas atau file .PDF ABM terlebih dahulu.');
            return;
        }

        const files = Array.from(fileInput.files);
        const hasZip = files.some(function (f) { return /\.zip$/i.test(f.name); });
        if (hasZip && typeof window.JSZip === 'undefined') {
            alert('Library JSZip belum termuat. Pastikan koneksi internet aktif lalu muat ulang halaman.');
            return;
        }

        const doCompress = !compressChk || !!compressChk.checked;

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Memproses...';
        statusBox.className = 'alert alert-info mt-3 mb-0 small';
        statusBox.textContent = 'Membaca daftar file PDF dari arsip ZIP...';
        if (progWrap) progWrap.classList.remove('d-none');
        if (progBar) { progBar.style.width = '5%'; progBar.textContent = '0%'; }

        const queue = [];

        try {
            for (let i = 0; i < files.length; i++) {
                const f = files[i];
                if (/\.pdf$/i.test(f.name)) {
                    queue.push({
                        name: f.name,
                        getBlob: async function () { return f; },
                    });
                } else if (/\.zip$/i.test(f.name)) {
                    statusBox.textContent = 'Membuka arsip ZIP: ' + f.name + '...';
                    const zip = await window.JSZip.loadAsync(f);
                    zip.forEach(function (relPath, entry) {
                        if (entry.dir) return;
                        if (relPath.indexOf('__MACOSX/') !== -1) return;
                        const base = relPath.split('/').pop() || '';
                        if (!base || base.charAt(0) === '.') return;
                        if (!/\.pdf$/i.test(base)) return;
                        queue.push({
                            name: base,
                            getBlob: async function () { return await entry.async('blob'); },
                        });
                    });
                }
            }

            if (!queue.length) {
                statusBox.className = 'alert alert-warning mt-3 mb-0 small';
                statusBox.textContent = 'Tidak ditemukan file .pdf di dalam file yang dipilih.';
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-upload me-1"></i>Unggah &amp; Cocokkan ABM';
                return;
            }

            const tahunAjaran = taInput ? taInput.value.trim() : '';
            let matched = 0, replaced = 0, unmatched = 0, failed = 0;
            let totalOrigBytes = 0, totalFinalBytes = 0;
            const failNotes = [];

            for (let idx = 0; idx < queue.length; idx++) {
                const item = queue[idx];
                const pct = Math.round(((idx + 1) / queue.length) * 100);
                if (progBar) {
                    progBar.style.width = pct + '%';
                    progBar.textContent = (idx + 1) + ' / ' + queue.length + ' (' + pct + '%)';
                }

                try {
                    const origBlob = await item.getBlob();
                    totalOrigBytes += origBlob.size;

                    const statSuffix = ' — Cocok: ' + matched + ', Belum cocok: ' + unmatched + (failed > 0 ? (', Gagal: ' + failed) : '');
                    statusBox.textContent = (doCompress ? 'Mengompresi & mengunggah (' : 'Mengunggah (') + (idx + 1) + '/' + queue.length + '): ' + item.name + statSuffix;
                    const proc = await processPdfForUpload(origBlob, doCompress);
                    const uploadBlob = proc.blob;
                    totalFinalBytes += uploadBlob.size;

                    const fd = new FormData();
                    fd.append('jenis', 'ABM');
                    fd.append('tahun_ajaran', tahunAjaran);
                    fd.append('orig_name', item.name);
                    fd.append('pdf_file', uploadBlob, item.name);
                    if (proc.scores) {
                        fd.append('abm_scores_json', JSON.stringify(proc.scores));
                    }

                    const resp = await fetch('../../ajax/tka_abm_upload_one.php', {
                        method: 'POST',
                        body: fd,
                        credentials: 'same-origin',
                    });

                    const rawText = await resp.text();
                    let res = null;
                    try {
                        res = JSON.parse(rawText);
                    } catch (parseErr) {
                        failed++;
                        const preview = rawText.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160);
                        if (failNotes.length < 8) {
                            failNotes.push(item.name + ': HTTP ' + resp.status + ' — ' + (preview || 'Respon bukan JSON'));
                        }
                        continue;
                    }

                    if (res && res.ok) {
                        if (res.matched) {
                            matched++;
                            if (res.replaced) replaced++;
                        } else {
                            unmatched++;
                        }
                    } else {
                        failed++;
                        if (failNotes.length < 8) failNotes.push(item.name + ': ' + ((res && res.message) || 'Gagal'));
                    }
                } catch (eOne) {
                    failed++;
                    if (failNotes.length < 8) failNotes.push(item.name + ': ' + (eOne && eOne.message ? eOne.message : 'Error jaringan'));
                }
            }

            const allFailed = (failed > 0 && matched === 0 && unmatched === 0);
            statusBox.className = allFailed
                ? 'alert alert-danger mt-3 mb-0 small'
                : 'alert alert-success mt-3 mb-0 small';

            let savedPct = totalOrigBytes > 0 ? Math.max(0, Math.round((1 - (totalFinalBytes / totalOrigBytes)) * 100)) : 0;
            let summaryHtml = '<strong>Upload ABM selesai!</strong> Total <strong>' + queue.length + '</strong> PDF diproses: '
                + '<strong>' + matched + '</strong> cocok otomatis' + (replaced > 0 ? ' (' + replaced + ' diperbarui)' : '')
                + ', <strong>' + unmatched + '</strong> belum cocok, <strong>' + failed + '</strong> gagal.';
            if (doCompress && totalOrigBytes > 0) {
                summaryHtml += '<br>Kompresi: <strong>' + fmtMb(totalOrigBytes) + ' &rarr; ' + fmtMb(totalFinalBytes) + '</strong> (hemat <strong>' + savedPct + '%</strong> ruang disk server).';
            }
            if (failNotes.length) {
                summaryHtml += '<ul class="mb-0 mt-1">' + failNotes.map(function (n) { return '<li>' + escHtml(n) + '</li>'; }).join('') + '</ul>';
            }

            if (!allFailed) {
                summaryHtml += ' <span class="ms-1">Memuat ulang halaman...</span>';
                statusBox.innerHTML = summaryHtml;
                setTimeout(function () {
                    window.location.href = (unmatched > 0 && matched === 0) ? '?tab=unmatched' : '?tab=abm';
                }, 1800);
            } else {
                statusBox.innerHTML = summaryHtml;
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-upload me-1"></i>Unggah &amp; Cocokkan ABM';
            }
        } catch (err) {
            statusBox.className = 'alert alert-danger mt-3 mb-0 small';
            statusBox.textContent = 'Gagal memproses file ZIP/PDF: ' + (err && err.message ? err.message : String(err));
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-upload me-1"></i>Unggah &amp; Cocokkan ABM';
        }
    };
})();
