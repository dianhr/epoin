/**
 * Satgas Kedisiplinan — SPA Modular Controller
 */
(function () {
    'use strict';

    const container = document.getElementById('sgTabContainer');
    const sidebar   = document.getElementById('sgSidebar');
    const backdrop  = document.getElementById('sgBackdrop');
    const topTitle  = document.getElementById('sgTopTitle');
    const toastWrap = document.getElementById('sgToastWrap');

    const TAB_TITLES = {
        catat: 'Catat Pelanggaran Siswa',
        riwayat: 'Riwayat Pencatatan Satgas',
        anggota: 'Kelola Anggota Satgas'
    };

    let currentTab = window.SG_INIT_TAB || 'catat';
    const isManager = !!window.SG_IS_MANAGER;
    const csrfToken = window.SG_CSRF_TOKEN || '';
    let masterPoin = [];
    let pCamStream = null;
    let pCamFacing = 'environment';
    let pCamTimer = null;
    let pRawSnapCanvas = null;
    let pFaceMode = 'none'; // 'native' | 'mediapipe' | 'none'
    let pNativeFaceDet = null;
    let pMpFaceDet = null;
    let pFaceLoading = false;
    let pFaceBusy = false;
    let pLastFaces = [];
    let pLastFaceAt = 0;
    let pLightGood = false;
    let pSharpGood = false;
    let pLightHint = '';
    const pProbeCanvas = document.createElement('canvas');
    pProbeCanvas.width = 120;
    pProbeCanvas.height = 90;
    const pProbeCtx = pProbeCanvas.getContext('2d', { willReadFrequently: true });

    function esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function showToast(msg, ok = true) {
        if (!toastWrap) return;
        const el = document.createElement('div');
        el.className = 'sg-toast ' + (ok ? 'ok' : 'err');
        el.innerHTML = '<i class="bi ' + (ok ? 'bi-check-circle-fill text-success' : 'bi-exclamation-triangle-fill text-danger') + '"></i><span></span>';
        el.querySelector('span').textContent = msg;
        toastWrap.appendChild(el);
        setTimeout(() => {
            el.style.opacity = '0';
            el.style.transition = 'opacity 0.25s';
            setTimeout(() => el.remove(), 260);
        }, 3200);
    }

    function toggleDrawer(open) {
        if (!sidebar || !backdrop) return;
        const isOpen = typeof open === 'boolean' ? open : !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', isOpen);
        backdrop.classList.toggle('show', isOpen);
    }

    function syncBadgesFromDOM() {
        const view = container ? container.querySelector('.sg-tab-view') : null;
        if (!view) return;
        const bMenunggu = document.getElementById('sgBadgeMenunggu');
        const bAnggota  = document.getElementById('sgBadgeAnggota');
        if (bMenunggu && typeof view.dataset.menunggu !== 'undefined') {
            const n = parseInt(view.dataset.menunggu, 10) || 0;
            bMenunggu.textContent = n;
            bMenunggu.classList.toggle('d-none', n <= 0);
        }
        if (bAnggota && typeof view.dataset.anggota !== 'undefined') {
            bAnggota.textContent = parseInt(view.dataset.anggota, 10) || 0;
        }
    }

    function setCamBadge(id, icon, text, cls) {
        const el = document.getElementById(id);
        if (!el) return;
        el.className = 'badge rounded-pill ' + cls;
        el.innerHTML = '<i class="bi ' + icon + ' me-1"></i>' + esc(text);
    }

    function loadScriptOnce(src) {
        return new Promise((resolve, reject) => {
            if (document.querySelector('script[src="' + src + '"]')) { resolve(); return; }
            const s = document.createElement('script');
            s.src = src;
            s.crossOrigin = 'anonymous';
            s.onload = () => resolve();
            s.onerror = () => reject(new Error('Gagal memuat ' + src));
            document.head.appendChild(s);
        });
    }

    async function ensureFaceDetector() {
        if (pFaceMode !== 'none' || pFaceLoading) return;
        pFaceLoading = true;
        setCamBadge('pBadgeFace', 'bi-person-bounding-box', 'Wajah: Memuat...', 'text-bg-secondary');

        // 1. Coba Native FaceDetector API (instan di Chrome/Android)
        if (typeof window.FaceDetector === 'function') {
            try {
                pNativeFaceDet = new window.FaceDetector({ fastMode: true, maxDetectedFaces: 3 });
                pFaceMode = 'native';
                pFaceLoading = false;
                setCamBadge('pBadgeFace', 'bi-person-bounding-box', 'Wajah: Siap', 'text-bg-info text-dark');
                return;
            } catch (_) {
                pNativeFaceDet = null;
            }
        }

        // 2. Fallback: MediaPipe Face Detection (lazy-load CDN)
        try {
            await loadScriptOnce('https://cdn.jsdelivr.net/npm/@mediapipe/face_detection/face_detection.js');
            if (typeof window.FaceDetection !== 'function') throw new Error('FaceDetection unavailable');
            const fd = new window.FaceDetection({
                locateFile: (file) => `https://cdn.jsdelivr.net/npm/@mediapipe/face_detection/${file}`
            });
            fd.setOptions({ model: 'short', minDetectionConfidence: 0.5 });
            fd.onResults((results) => {
                const dets = (results && results.detections) ? results.detections : [];
                pLastFaces = dets.filter(d => d && d.boundingBox).map(d => {
                    const bb = d.boundingBox;
                    return {
                        x: Math.max(0, (bb.xCenter || 0.5) - (bb.width || 0.2) / 2),
                        y: Math.max(0, (bb.yCenter || 0.5) - (bb.height || 0.2) / 2),
                        w: Math.min(1, bb.width || 0.2),
                        h: Math.min(1, bb.height || 0.2)
                    };
                });
                if (pLastFaces.length > 0) pLastFaceAt = Date.now();
                drawFaceOverlay();
                updateCamGuide();
            });
            pMpFaceDet = fd;
            pFaceMode = 'mediapipe';
            setCamBadge('pBadgeFace', 'bi-person-bounding-box', 'Wajah: Aktif', 'text-bg-info text-dark');
        } catch (_) {
            pFaceMode = 'none';
            setCamBadge('pBadgeFace', 'bi-person-bounding-box', 'Wajah: Standar', 'text-bg-secondary');
        } finally {
            pFaceLoading = false;
        }
    }

    function drawFaceOverlay() {
        const v = document.getElementById('pCamVideo');
        const ov = document.getElementById('pCamOverlay');
        if (!v || !ov || !v.videoWidth || !v.videoHeight) return;
        const rect = v.getBoundingClientRect();
        const cw = Math.max(1, Math.round(rect.width));
        const ch = Math.max(1, Math.round(rect.height));
        if (ov.width !== cw || ov.height !== ch) {
            ov.width = cw;
            ov.height = ch;
        }
        const ctx = ov.getContext('2d');
        ctx.clearRect(0, 0, cw, ch);

        const activeFaces = (Date.now() - pLastFaceAt <= 1400) ? pLastFaces : [];
        if (activeFaces.length === 0) return;

        const mirror = pCamFacing === 'user';
        ctx.lineWidth = 2.5;
        ctx.strokeStyle = '#10b981';
        ctx.fillStyle = 'rgba(16, 185, 129, 0.14)';
        activeFaces.forEach((f) => {
            const fx = mirror ? (1 - f.x - f.w) * cw : f.x * cw;
            const fy = f.y * ch;
            const fw = f.w * cw;
            const fh = f.h * ch;
            ctx.beginPath();
            ctx.roundRect ? ctx.roundRect(fx, fy, fw, fh, 8) : ctx.rect(fx, fy, fw, fh);
            ctx.fill();
            ctx.stroke();
        });
    }

    function updateCamGuide() {
        const stage = document.getElementById('pCamStage');
        const guide = document.getElementById('pCamGuide');
        const hasFace = (Date.now() - pLastFaceAt <= 1400) && pLastFaces.length > 0;

        if (pFaceMode !== 'none') {
            if (hasFace) {
                setCamBadge('pBadgeFace', 'bi-person-check-fill', 'Wajah: ' + pLastFaces.length + ' Terdeteksi', 'text-bg-success');
            } else {
                setCamBadge('pBadgeFace', 'bi-person-bounding-box', 'Wajah: Tidak Ada', 'text-bg-warning text-dark');
            }
        }

        const isGood = pLightGood && pSharpGood;
        if (stage) {
            stage.classList.toggle('cam-good', isGood);
            stage.classList.toggle('cam-warn', !isGood);
        }
        if (guide) {
            if (isGood && hasFace) guide.textContent = '✓ Cahaya, fokus & wajah baik — siap jepret';
            else if (isGood) guide.textContent = '✓ Cahaya & fokus baik — siap jepret';
            else if (!pLightGood) guide.textContent = pLightHint || 'Perbaiki pencahayaan kamera';
            else guide.textContent = 'Tahan kamera stabil agar foto tidak blur';
        }
    }

    function analyzeLiveCam() {
        const v = document.getElementById('pCamVideo');
        if (!pCamStream || !v || !v.videoWidth || !v.videoHeight) return;

        // 1. Deteksi Cahaya (Luminansi) & Ketajaman (Laplacian Variance)
        pProbeCtx.drawImage(v, 0, 0, pProbeCanvas.width, pProbeCanvas.height);
        const img = pProbeCtx.getImageData(15, 10, 90, 70);
        const d = img.data;
        const w = img.width, h = img.height;
        const gray = new Float32Array(w * h);
        let sumLum = 0;
        for (let i = 0, p = 0; i < d.length; i += 4, p++) {
            const lum = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
            gray[p] = lum;
            sumLum += lum;
        }
        const meanLum = sumLum / (w * h);

        let lapSum = 0, lapSq = 0, lapCnt = 0;
        for (let y = 1; y < h - 1; y++) {
            for (let x = 1; x < w - 1; x++) {
                const idx = y * w + x;
                const lap = 4 * gray[idx] - gray[idx - 1] - gray[idx + 1] - gray[idx - w] - gray[idx + w];
                lapSum += lap;
                lapSq += lap * lap;
                lapCnt++;
            }
        }
        const lapMean = lapSum / Math.max(1, lapCnt);
        const lapVar = (lapSq / Math.max(1, lapCnt)) - (lapMean * lapMean);

        if (meanLum < 68) {
            pLightGood = false;
            pLightHint = 'Cahaya terlalu gelap — cari area terang';
            setCamBadge('pBadgeLight', 'bi-moon-stars', 'Cahaya: Gelap', 'text-bg-warning text-dark');
        } else if (meanLum > 218) {
            pLightGood = false;
            pLightHint = 'Cahaya terlalu silau / terang';
            setCamBadge('pBadgeLight', 'bi-sun-fill', 'Cahaya: Silau', 'text-bg-warning text-dark');
        } else {
            pLightGood = true;
            pLightHint = '';
            setCamBadge('pBadgeLight', 'bi-brightness-high-fill', 'Cahaya: Baik', 'text-bg-success');
        }

        if (lapVar < 55) {
            pSharpGood = false;
            setCamBadge('pBadgeSharp', 'bi-droplet-half', 'Fokus: Blur', 'text-bg-danger');
        } else if (lapVar < 120) {
            pSharpGood = true;
            setCamBadge('pBadgeSharp', 'bi-stars', 'Fokus: Cukup', 'text-bg-info text-dark');
        } else {
            pSharpGood = true;
            setCamBadge('pBadgeSharp', 'bi-stars', 'Fokus: Tajam', 'text-bg-success');
        }

        // 2. Deteksi Wajah (Async tanpa blokir UI)
        if (!pFaceBusy && pFaceMode === 'native' && pNativeFaceDet) {
            pFaceBusy = true;
            pNativeFaceDet.detect(v).then((faces) => {
                const vw = v.videoWidth || 1, vh = v.videoHeight || 1;
                pLastFaces = (faces || []).map((f) => ({
                    x: f.boundingBox.x / vw,
                    y: f.boundingBox.y / vh,
                    w: f.boundingBox.width / vw,
                    h: f.boundingBox.height / vh
                }));
                if (pLastFaces.length > 0) pLastFaceAt = Date.now();
                drawFaceOverlay();
                updateCamGuide();
            }).catch(() => {}).finally(() => { pFaceBusy = false; });
        } else if (!pFaceBusy && pFaceMode === 'mediapipe' && pMpFaceDet) {
            pFaceBusy = true;
            pMpFaceDet.send({ image: v }).catch(() => {}).finally(() => { pFaceBusy = false; });
        } else {
            drawFaceOverlay();
            updateCamGuide();
        }
    }

    function stopCam() {
        if (pCamTimer) {
            clearInterval(pCamTimer);
            pCamTimer = null;
        }
        if (pCamStream) {
            pCamStream.getTracks().forEach(t => t.stop());
            pCamStream = null;
        }
        pLastFaces = [];
        pFaceBusy = false;
        const v = document.getElementById('pCamVideo');
        if (v) v.srcObject = null;
        const ov = document.getElementById('pCamOverlay');
        if (ov) ov.getContext('2d')?.clearRect(0, 0, ov.width, ov.height);
        document.getElementById('pCamStage')?.classList.add('d-none');
        document.getElementById('pCamStatusBar')?.classList.add('d-none');
        document.getElementById('pBtnSnapCam')?.classList.add('d-none');
        document.getElementById('pBtnSwitchCam')?.classList.add('d-none');
        const bOpen = document.getElementById('pBtnOpenCam');
        if (bOpen) bOpen.innerHTML = '<i class="bi bi-camera-video me-1"></i>Buka Kamera HP';
    }

    async function startCam() {
        stopCam();
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showToast('Kamera langsung membutuhkan koneksi HTTPS atau localhost.', false);
            return;
        }
        try {
            let stream;
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: pCamFacing }, width: { ideal: 1280 }, height: { ideal: 960 } },
                    audio: false
                });
            } catch (e) {
                stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            }
            pCamStream = stream;
            const v = document.getElementById('pCamVideo');
            if (v) {
                v.srcObject = stream;
                v.classList.toggle('mirror', pCamFacing === 'user');
                await v.play().catch(() => {});
            }
            document.getElementById('pCamStage')?.classList.remove('d-none');
            document.getElementById('pCamStatusBar')?.classList.remove('d-none');
            document.getElementById('pBtnSnapCam')?.classList.remove('d-none');
            document.getElementById('pBtnSwitchCam')?.classList.remove('d-none');
            document.getElementById('pEnhancePanel')?.classList.add('d-none');
            document.getElementById('pCamPreview')?.classList.add('d-none');
            const bOpen = document.getElementById('pBtnOpenCam');
            if (bOpen) bOpen.innerHTML = '<i class="bi bi-x-circle me-1"></i>Tutup Kamera';

            ensureFaceDetector();
            pCamTimer = setInterval(analyzeLiveCam, 320);
        } catch (err) {
            showToast('Gagal membuka kamera HP: ' + err.message, false);
        }
    }

    function toggleCam() {
        if (pCamStream) stopCam();
        else startCam();
    }

    function switchCam() {
        pCamFacing = pCamFacing === 'environment' ? 'user' : 'environment';
        startCam();
    }

    function clamp255(v) {
        return v < 0 ? 0 : (v > 255 ? 255 : v);
    }

    // Smart resize (2-step jika resolusi tinggi agar tetap tajam tanpa aliasing)
    function resizeVideoToCanvas(video, maxDim) {
        let sw = video.videoWidth, sh = video.videoHeight;
        let tw = sw, th = sh;
        if (sw > maxDim || sh > maxDim) {
            if (sw >= sh) { th = Math.max(1, Math.round((sh * maxDim) / sw)); tw = maxDim; }
            else { tw = Math.max(1, Math.round((sw * maxDim) / sh)); th = maxDim; }
        }
        const out = document.createElement('canvas');
        out.width = tw;
        out.height = th;
        const ctx = out.getContext('2d', { willReadFrequently: true });
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';

        if (sw > tw * 2) {
            const tmp = document.createElement('canvas');
            tmp.width = Math.round(sw / 2);
            tmp.height = Math.round(sh / 2);
            const tctx = tmp.getContext('2d');
            tctx.imageSmoothingEnabled = true;
            tctx.imageSmoothingQuality = 'high';
            tctx.drawImage(video, 0, 0, tmp.width, tmp.height);
            ctx.drawImage(tmp, 0, 0, tw, th);
        } else {
            ctx.drawImage(video, 0, 0, tw, th);
        }
        return out;
    }

    // Enhance foto: Auto White Balance + Adaptive Gamma Exposure + Contrast + Unsharp Mask
    function applyPhotoEnhance(srcCanvas, opts) {
        const w = srcCanvas.width, h = srcCanvas.height;
        const out = document.createElement('canvas');
        out.width = w;
        out.height = h;
        const ctx = out.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(srcCanvas, 0, 0, w, h);

        const imgData = ctx.getImageData(0, 0, w, h);
        const data = imgData.data;
        const brightVal = Number(opts.brightness || 0);
        const sharpVal  = Number(opts.sharpness || 0);

        if (opts.enhance || brightVal !== 0) {
            let sumR = 0, sumG = 0, sumB = 0, sumL = 0, cnt = 0;
            const yStart = Math.floor(h * 0.12), yEnd = Math.floor(h * 0.88);
            const xStart = Math.floor(w * 0.12), xEnd = Math.floor(w * 0.88);
            for (let y = yStart; y < yEnd; y += 2) {
                for (let x = xStart; x < xEnd; x += 2) {
                    const idx = (y * w + x) * 4;
                    const r = data[idx], g = data[idx + 1], b = data[idx + 2];
                    sumR += r; sumG += g; sumB += b;
                    sumL += 0.299 * r + 0.587 * g + 0.114 * b;
                    cnt++;
                }
            }
            const avgR = sumR / Math.max(1, cnt);
            const avgG = sumG / Math.max(1, cnt);
            const avgB = sumB / Math.max(1, cnt);
            const avgL = sumL / Math.max(1, cnt);
            const grayAvg = (avgR + avgG + avgB) / 3;

            let gainR = 1, gainG = 1, gainB = 1, gamma = 1.0, contrast = 1.0;
            if (opts.enhance) {
                gainR = Math.max(0.88, Math.min(1.15, 1 + 0.35 * ((grayAvg / Math.max(20, avgR)) - 1)));
                gainG = Math.max(0.90, Math.min(1.12, 1 + 0.35 * ((grayAvg / Math.max(20, avgG)) - 1)));
                gainB = Math.max(0.88, Math.min(1.16, 1 + 0.35 * ((grayAvg / Math.max(20, avgB)) - 1)));
                if (avgL < 122) gamma = Math.max(0.72, avgL / 134);
                else if (avgL > 180) gamma = Math.min(1.20, avgL / 160);
                contrast = 1.07;
            }
            const brightShift = brightVal * 1.4;
            const lutR = new Uint8ClampedArray(256);
            const lutG = new Uint8ClampedArray(256);
            const lutB = new Uint8ClampedArray(256);
            for (let i = 0; i < 256; i++) {
                const curve = (v) => {
                    let x = clamp255(v) / 255;
                    x = Math.pow(x, gamma);
                    x = ((x - 0.5) * contrast + 0.5) * 255 + brightShift;
                    return clamp255(x);
                };
                lutR[i] = curve(i * gainR);
                lutG[i] = curve(i * gainG);
                lutB[i] = curve(i * gainB);
            }
            for (let i = 0; i < data.length; i += 4) {
                data[i]     = lutR[data[i]];
                data[i + 1] = lutG[data[i + 1]];
                data[i + 2] = lutB[data[i + 2]];
            }
        }

        // Subtle Unsharp Masking agar detail tetap tajam meski ukuran file kecil
        const sharpAmount = (opts.enhance ? (sharpVal / 100) * 0.72 : 0);
        if (sharpAmount > 0.02) {
            const copy = new Uint8ClampedArray(data);
            const threshold = 4;
            for (let y = 1; y < h - 1; y++) {
                const row = y * w;
                for (let x = 1; x < w - 1; x++) {
                    const idx = (row + x) * 4;
                    for (let c = 0; c < 3; c++) {
                        const center = copy[idx + c];
                        const blur = (
                            copy[idx - 4 + c] + copy[idx + 4 + c] +
                            copy[idx - w * 4 + c] + copy[idx + w * 4 + c] +
                            center * 4
                        ) * 0.125;
                        const diff = center - blur;
                        if (Math.abs(diff) > threshold) {
                            data[idx + c] = clamp255(center + diff * sharpAmount);
                        }
                    }
                }
            }
        }

        ctx.putImageData(imgData, 0, 0);
        return out;
    }

    function encodeCompressedJpeg(canvas, maxKb) {
        const qualities = [0.80, 0.72, 0.65, 0.58, 0.50];
        let dataUrl = '', sizeKb = 0;
        for (let i = 0; i < qualities.length; i++) {
            dataUrl = canvas.toDataURL('image/jpeg', qualities[i]);
            sizeKb = Math.round((dataUrl.length * 0.75) / 1024);
            if (sizeKb <= maxKb) break;
        }
        return { dataUrl, sizeKb };
    }

    function reprocessPhoto() {
        if (!pRawSnapCanvas) return;
        const enhance = !!document.getElementById('pChkEnhance')?.checked;
        const brightness = parseInt(document.getElementById('pRangeBright')?.value || '0', 10) || 0;
        const sharpness = parseInt(document.getElementById('pRangeSharp')?.value || '45', 10) || 0;

        const vB = document.getElementById('pValBright');
        const vS = document.getElementById('pValSharp');
        if (vB) vB.textContent = (brightness > 0 ? '+' : '') + brightness;
        if (vS) vS.textContent = sharpness + '%';

        const processed = applyPhotoEnhance(pRawSnapCanvas, { enhance, brightness, sharpness });
        const { dataUrl, sizeKb } = encodeCompressedJpeg(processed, 90);

        const inp = document.getElementById('foto_bukti_base64');
        if (inp) inp.value = dataUrl;
        const prev = document.getElementById('pCamPreview');
        if (prev) { prev.src = dataUrl; prev.classList.remove('d-none'); }
        const hint = document.getElementById('pCamHint');
        if (hint) {
            hint.textContent = 'Foto siap dikirim (' + sizeKb + ' KB, ' + processed.width + '×' + processed.height + ' px' + (enhance ? ', Enhanced' : ', Asli') + ').';
        }
    }

    function resetEnhance() {
        const chk = document.getElementById('pChkEnhance');
        const rb = document.getElementById('pRangeBright');
        const rs = document.getElementById('pRangeSharp');
        if (chk) chk.checked = true;
        if (rb) rb.value = '0';
        if (rs) rs.value = '45';
        reprocessPhoto();
    }

    function snapCam() {
        const v = document.getElementById('pCamVideo');
        if (!v || !v.videoWidth) return;

        pRawSnapCanvas = resizeVideoToCanvas(v, 800);
        document.getElementById('pBtnRetakeCam')?.classList.remove('d-none');
        document.getElementById('pEnhancePanel')?.classList.remove('d-none');
        reprocessPhoto();
        stopCam();
    }

    function retakeCam() {
        pRawSnapCanvas = null;
        const f = document.getElementById('foto_bukti_base64');
        if (f) f.value = '';
        document.getElementById('pEnhancePanel')?.classList.add('d-none');
        startCam();
    }

    function hitungTotal() {
        let total = 0;
        document.querySelectorAll('#portalItemsContainer .p-inp-poin').forEach(inp => {
            total += Math.max(0, parseInt(inp.value, 10) || 0);
        });
        const lbl = document.getElementById('portalTotalBobot');
        if (lbl) lbl.textContent = 'Total Bobot: ' + total + ' Poin';
    }

    function tambahItem() {
        const cont = document.getElementById('portalItemsContainer');
        if (!cont) return;
        const row = document.createElement('div');
        row.className = 'row g-2 align-items-start p-2 rounded-3 bg-light border portal-item-row';
        let opts = '<option value="">-- Pilih Jenis Pelanggaran (Pedoman Kesiswaan) --</option>';
        masterPoin.forEach(mp => {
            const kat = mp.kategori ? '[' + esc(mp.kategori) + '] ' : '';
            opts += `<option value="${esc(mp.keterangan)}" data-poin="${parseInt(mp.poin, 10) || 0}">${kat}${esc(mp.keterangan)} (${mp.poin} poin)</option>`;
        });
        if (isManager || masterPoin.length === 0) {
            opts += '<option value="__custom__">+ Lainnya (Ketik Manual)</option>';
        }
        const roAttr = (!isManager && masterPoin.length > 0) ? 'readonly style="background:#f1f5f9;"' : '';
        const ketRo  = (!isManager && masterPoin.length > 0) ? 'readonly style="background:#f8fafc;"' : '';

        row.innerHTML = `
            <div class="col-12 col-md-8">
                <select class="form-select form-select-sm mb-1 p-sel-master" required>${opts}</select>
                <input type="text" name="keterangan_item[]" class="form-control form-control-sm p-inp-ket" ${ketRo} required placeholder="Pilih jenis pelanggaran di atas...">
            </div>
            <div class="col-8 col-md-3">
                <div class="input-group input-group-sm">
                    <span class="input-group-text">Bobot</span>
                    <input type="number" name="poin_item[]" class="form-control p-inp-poin fw-bold text-center text-danger" min="0" max="500" value="0" ${roAttr} required>
                </div>
            </div>
            <div class="col-4 col-md-1 text-end">
                <button type="button" class="btn btn-sm btn-outline-danger w-100 p-btn-del" title="Hapus item"><i class="bi bi-trash"></i></button>
            </div>
        `;
        row.querySelector('.p-sel-master').addEventListener('change', function () {
            const ket = row.querySelector('.p-inp-ket');
            const poin = row.querySelector('.p-inp-poin');
            const opt = this.options[this.selectedIndex];
            if (this.value === '__custom__') {
                ket.value = ''; ket.focus();
            } else if (this.value !== '') {
                ket.value = this.value;
                poin.value = opt.getAttribute('data-poin') || 5;
            } else {
                ket.value = '';
                poin.value = 0;
            }
            hitungTotal();
        });
        row.querySelector('.p-inp-poin').addEventListener('input', hitungTotal);
        row.querySelector('.p-btn-del').addEventListener('click', () => {
            if (cont.children.length <= 1) { showToast('Minimal harus ada 1 item pelanggaran.', false); return; }
            row.remove();
            hitungTotal();
        });
        cont.appendChild(row);
        hitungTotal();
    }

    function cariSiswa(target) {
        const isPel = target === 'pelanggar';
        const q = (document.getElementById(isPel ? 'cariPelanggarInput' : 'cariAnggotaInput')?.value || '').trim();
        const idKelas = document.getElementById(isPel ? 'filterKelasPelanggar' : 'filterKelasAnggota')?.value || '0';
        const box = document.getElementById(isPel ? 'hasilPelanggarBox' : 'hasilAnggotaBox');
        if (!box) return;
        box.classList.remove('d-none');
        box.innerHTML = '<div class="p-3 text-center text-muted small">Mencari siswa...</div>';

        fetch('ajax_satgas.php?action=cari_siswa&q=' + encodeURIComponent(q) + '&id_kelas=' + encodeURIComponent(idKelas))
            .then(r => r.json())
            .then(res => {
                const list = (res && res.data) ? res.data : [];
                if (list.length === 0) {
                    box.innerHTML = '<div class="p-3 text-center text-muted small">Siswa tidak ditemukan.</div>';
                    return;
                }
                window['_sgCache_' + target] = list;
                box.innerHTML = list.map((s, idx) => `
                    <div class="sg-pick-item" onclick="sgApp.pilihSiswa('${target}', ${idx})">
                        <div class="d-flex align-items-center gap-2 min-w-0">
                            ${s.foto_rel
                                ? `<img src="../../${esc(s.foto_rel)}" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid #cbd5e1;flex-shrink:0;">`
                                : `<span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success-subtle text-success flex-shrink-0" style="width:32px;height:32px;"><i class="bi bi-person-fill"></i></span>`}
                            <div class="min-w-0">
                                <div class="fw-semibold text-truncate small">${esc(s.nama_siswa)}</div>
                                <div class="text-muted" style="font-size:0.72rem;">${esc(s.nama_kelas || '-')} &bull; NIS ${esc(s.nis || '-')}</div>
                            </div>
                        </div>
                        <i class="bi bi-chevron-right text-muted small flex-shrink-0"></i>
                    </div>
                `).join('');
            })
            .catch(() => {
                box.innerHTML = '<div class="p-3 text-center text-danger small">Gagal memuat data siswa.</div>';
            });
    }

    function pilihSiswa(target, idx) {
        const s = (window['_sgCache_' + target] || [])[idx];
        if (!s) return;
        if (target === 'pelanggar') {
            document.getElementById('id_siswa_pelanggar').value = s.id_siswa;
            document.getElementById('portalNamaSiswa').textContent = s.nama_siswa || '-';
            document.getElementById('portalMetaSiswa').textContent = (s.nama_kelas || '-') + (s.nama_jurusan ? ' • ' + s.nama_jurusan : '') + ' • NIS: ' + (s.nis || '-');
            const fw = document.getElementById('portalFotoSiswaWrap');
            fw.innerHTML = s.foto_rel
                ? `<img src="../../${esc(s.foto_rel)}" alt="Foto Siswa" class="rounded-4 border border-2 border-success shadow-sm" style="width:88px;height:106px;object-fit:cover;">`
                : `<div class="rounded-4 border bg-success-subtle text-success d-flex flex-column align-items-center justify-content-center shadow-sm" style="width:88px;height:106px;"><i class="bi bi-person-fill" style="font-size:2.2rem;"></i><span style="font-size:0.66rem;font-weight:600;">Tanpa Foto</span></div>`;
            document.getElementById('hasilPelanggarBox').classList.add('d-none');
            document.getElementById('formCatatPelanggaran').classList.remove('d-none');
            const cont = document.getElementById('portalItemsContainer');
            if (cont && cont.children.length === 0) tambahItem();
        } else {
            document.getElementById('id_siswa_satgas').value = s.id_siswa;
            const badge = document.getElementById('selectedAnggotaBadge');
            if (badge) {
                badge.classList.remove('d-none');
                badge.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>Dipilih: <strong>${esc(s.nama_siswa)}</strong> (${esc(s.nama_kelas || '-')})`;
            }
            document.getElementById('hasilAnggotaBox').classList.add('d-none');
        }
    }

    function resetPelanggar() {
        stopCam();
        pRawSnapCanvas = null;
        const form = document.getElementById('formCatatPelanggaran');
        if (form) {
            form.reset();
            form.classList.add('d-none');
        }
        const idEl = document.getElementById('id_siswa_pelanggar');
        if (idEl) idEl.value = '';
        const fotoEl = document.getElementById('foto_bukti_base64');
        if (fotoEl) fotoEl.value = '';
        const prev = document.getElementById('pCamPreview');
        if (prev) { prev.src = ''; prev.classList.add('d-none'); }
        document.getElementById('pBtnRetakeCam')?.classList.add('d-none');
        document.getElementById('pEnhancePanel')?.classList.add('d-none');
        const hint = document.getElementById('pCamHint');
        if (hint) hint.textContent = 'Kamera langsung saja (tanpa galeri). Auto-resize \u2264 800 px, kompres hemat (\u2264 90 KB) tetap tajam.';
        const cont = document.getElementById('portalItemsContainer');
        if (cont) cont.innerHTML = '';
        hitungTotal();
        document.getElementById('cariPelanggarInput')?.focus();
    }

    function previewBukti(src, caption) {
        const img = document.getElementById('buktiImg');
        const cap = document.getElementById('buktiCaption');
        if (img) img.src = src;
        if (cap) cap.textContent = caption || 'Foto Bukti';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('buktiModal')).show();
    }

    async function verifikasiLog(idLog, statusBaru) {
        const msg = statusBaru === 'dibatalkan'
            ? 'Batalkan laporan ini? Poin pelanggaran siswa akan otomatis dikembalikan.'
            : 'Verifikasi laporan pelanggaran Satgas ini?';
        if (!confirm(msg)) return;
        const fd = new FormData();
        fd.append('action', 'verifikasi_log');
        fd.append('csrf_token', csrfToken);
        fd.append('id_log', idLog);
        fd.append('status_verifikasi', statusBaru);
        const r = await fetch('ajax_satgas.php', { method: 'POST', body: fd });
        const d = await r.json();
        showToast(d.message || 'Selesai.', d.status === 'success');
        if (d.status === 'success') loadTab('riwayat', false);
    }

    async function toggleAnggota(idSat, newStatus) {
        const fd = new FormData();
        fd.append('action', 'toggle_anggota');
        fd.append('csrf_token', csrfToken);
        fd.append('id_satgas', idSat);
        fd.append('new_status', newStatus);
        const r = await fetch('ajax_satgas.php', { method: 'POST', body: fd });
        const d = await r.json();
        showToast(d.message || 'Selesai.', d.status === 'success');
        if (d.status === 'success') loadTab('anggota', false);
    }

    async function hapusAnggota(idSat, nama) {
        if (!confirm('Hapus "' + nama + '" dari daftar anggota Satgas?')) return;
        const fd = new FormData();
        fd.append('action', 'hapus_anggota');
        fd.append('csrf_token', csrfToken);
        fd.append('id_satgas', idSat);
        const r = await fetch('ajax_satgas.php', { method: 'POST', body: fd });
        const d = await r.json();
        showToast(d.message || 'Selesai.', d.status === 'success');
        if (d.status === 'success') loadTab('anggota', false);
    }

    function bindTabEvents() {
        // Parse master poin JSON jika ada di tab catat
        const mpScript = document.getElementById('sgMasterPoinData');
        if (mpScript) {
            try { masterPoin = JSON.parse(mpScript.textContent || '[]'); } catch (_) { masterPoin = []; }
        }

        // Pencarian siswa Enter & filter kelas
        ['cariPelanggarInput', 'cariAnggotaInput'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        cariSiswa(id === 'cariPelanggarInput' ? 'pelanggar' : 'anggota');
                    }
                });
            }
        });
        document.getElementById('filterKelasPelanggar')?.addEventListener('change', () => cariSiswa('pelanggar'));
        document.getElementById('filterKelasAnggota')?.addEventListener('change', () => cariSiswa('anggota'));

        // Submit Form Catat Pelanggaran (AJAX)
        const formCatat = document.getElementById('formCatatPelanggaran');
        if (formCatat) {
            formCatat.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!document.getElementById('id_siswa_pelanggar').value) {
                    showToast('Pilih siswa pelanggar terlebih dahulu.', false);
                    return;
                }
                if (!isManager && !(document.getElementById('foto_bukti_base64').value || '').trim()) {
                    showToast('Foto bukti wajib diambil langsung melalui kamera HP.', false);
                    return;
                }
                const btn = document.getElementById('btnSubmitCatat');
                if (btn) btn.disabled = true;
                try {
                    const r = await fetch('ajax_satgas.php', { method: 'POST', body: new FormData(formCatat) });
                    const d = await r.json();
                    showToast(d.message || 'Selesai.', d.status === 'success');
                    if (d.status === 'success') {
                        stopCam();
                        loadTab('riwayat', true);
                    }
                } catch (_) {
                    showToast('Gagal mengirim laporan.', false);
                } finally {
                    if (btn) btn.disabled = false;
                }
            });
        }

        // Submit Form Tambah Anggota (AJAX)
        const formAg = document.getElementById('formTambahAnggota');
        if (formAg) {
            formAg.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (!document.getElementById('id_siswa_satgas').value) {
                    showToast('Pilih siswa terlebih dahulu dari hasil pencarian.', false);
                    return;
                }
                const btn = document.getElementById('btnSubmitAnggota');
                if (btn) btn.disabled = true;
                try {
                    const r = await fetch('ajax_satgas.php', { method: 'POST', body: new FormData(formAg) });
                    const d = await r.json();
                    showToast(d.message || 'Selesai.', d.status === 'success');
                    if (d.status === 'success') loadTab('anggota', false);
                } finally {
                    if (btn) btn.disabled = false;
                }
            });
        }

        // Filter Riwayat (Desktop Table + Mobile Cards)
        const fTgl = document.getElementById('filterLogTgl');
        const fSt  = document.getElementById('filterLogStatus');
        const fQ   = document.getElementById('filterLogCari');
        const applyLogFilter = () => {
            const t = (fTgl ? fTgl.value : '').trim();
            const s = fSt ? fSt.value : '';
            const q = (fQ ? fQ.value : '').trim().toLowerCase();
            document.querySelectorAll('.sg-log-item').forEach(el => {
                const okT = !t || (el.dataset.tgl || '') === t;
                const okS = !s || (el.dataset.status || '') === s;
                const okQ = !q || (el.dataset.search || '').includes(q);
                el.style.display = (okT && okS && okQ) ? '' : 'none';
            });
        };
        if (fTgl) fTgl.addEventListener('change', applyLogFilter);
        if (fSt)  fSt.addEventListener('change', applyLogFilter);
        if (fQ)   fQ.addEventListener('input', applyLogFilter);

        // Filter Anggota (Desktop + Mobile)
        const fAg = document.getElementById('filterAnggotaCari');
        if (fAg) {
            fAg.addEventListener('input', () => {
                const q = fAg.value.trim().toLowerCase();
                document.querySelectorAll('.sg-ag-item').forEach(el => {
                    el.style.display = (!q || (el.dataset.search || '').includes(q)) ? '' : 'none';
                });
            });
        }
    }

    async function loadTab(tab, pushHistory = true) {
        if (!container) return;
        stopCam();
        pRawSnapCanvas = null;
        currentTab = tab;
        toggleDrawer(false);

        document.querySelectorAll('.sg-nav-link[data-tab]').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
        if (topTitle) topTitle.textContent = TAB_TITLES[tab] || 'Satgas Kedisiplinan';

        container.innerHTML = '<div class="sg-loading"><div class="spinner-border text-success mb-2"></div><div class="small">Memuat modul ' + esc(tab) + '...</div></div>';
        try {
            const r = await fetch('ajax_satgas.php?action=load_tab&tab=' + encodeURIComponent(tab));
            if (r.status === 401) { window.location.href = '../../login.php'; return; }
            const html = await r.text();
            container.innerHTML = html;
            bindTabEvents();
            syncBadgesFromDOM();
            if (pushHistory) {
                history.pushState({ tab }, '', 'index.php?tab=' + encodeURIComponent(tab));
            }
        } catch (_) {
            container.innerHTML = '<div class="alert alert-danger rounded-4">Gagal memuat modul Satgas.</div>';
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        bindTabEvents();
        syncBadgesFromDOM();

        document.querySelectorAll('.sg-nav-link[data-tab]').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                loadTab(btn.dataset.tab, true);
            });
        });

        document.getElementById('sgBtnMenu')?.addEventListener('click', () => toggleDrawer());
        if (backdrop) backdrop.addEventListener('click', () => toggleDrawer(false));

        const btnCol = document.getElementById('sgBtnCollapse');
        const syncColTitle = () => {
            if (!btnCol) return;
            btnCol.title = document.body.classList.contains('sg-sb-collapsed') ? 'Perlebar Sidebar' : 'Kecilkan Sidebar';
        };
        if (localStorage.getItem('sg_sb_collapsed') === '1') document.body.classList.add('sg-sb-collapsed');
        syncColTitle();
        btnCol?.addEventListener('click', () => {
            const c = document.body.classList.toggle('sg-sb-collapsed');
            localStorage.setItem('sg_sb_collapsed', c ? '1' : '0');
            syncColTitle();
        });

        window.addEventListener('popstate', (e) => {
            const tab = (e.state && e.state.tab) || new URLSearchParams(window.location.search).get('tab') || 'catat';
            loadTab(tab, false);
        });
        window.addEventListener('beforeunload', stopCam);
    });

    window.sgApp = {
        switchTab: (tab) => loadTab(tab, true),
        refreshCurrent: () => loadTab(currentTab, false),
        cariSiswa,
        pilihSiswa,
        resetPelanggar,
        tambahItem,
        toggleCam,
        switchCam,
        snapCam,
        retakeCam,
        reprocessPhoto,
        resetEnhance,
        previewBukti,
        verifikasiLog,
        toggleAnggota,
        hapusAnggota
    };
})();
