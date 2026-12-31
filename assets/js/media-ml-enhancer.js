/**
 * MediaMLEnhancer — Client-Side ML & Smart Photo Quality Enhancer untuk Pas Foto 4x6 (480x720)
 * Fitur:
 * 1. Indikator kualitas live (Cahaya, Ketajaman/Anti-Blur, Deteksi Wajah ML)
 * 2. MediaPipe Face Detection (Auto-Framing 4x6 terpusat di wajah, lazy-load dari CDN)
 * 3. MediaPipe Selfie Segmentation (Ganti Background Merah / Biru / Putih / Asli, feather edge)
 * 4. Smart Auto-Enhance (Auto White Balance, Adaptive Gamma Exposure, Contrast, Unsharp Masking)
 *    + Kontrol interaktif Asli vs Enhanced, Background, Kecerahan & Ketajaman sebelum Simpan Foto.
 */
(function () {
    const TARGET_W = 480;
    const TARGET_H = 720;

    const BG_COLORS = {
        asli:  null,
        merah: [200, 30, 30],   // Merah pas foto sekolah (#c81e1e)
        biru:  [29, 78, 216],   // Biru pas foto sekolah (#1d4ed8)
        putih: [255, 255, 255], // Putih bersih
    };

    const BG_HEX = {
        asli:  null,
        merah: '#c81e1e',
        biru:  '#1d4ed8',
        putih: '#ffffff',
    };

    const state = {
        stream: null,
        facingMode: 'user',
        analyzeTimer: null,
        liveBgTimer: null,
        liveBgBusy: false,
        liveBgMode: 'asli',
        faceDetector: null,
        faceDetectorReady: false,
        faceDetectorLoading: false,
        selfieSeg: null,
        selfieSegReady: false,
        selfieSegLoading: false,
        lastFaceBox: null, // { xCenter, yCenter, width, height } normalized 0..1
        lastLandmarks: null, // 6 MediaPipe keypoints normalized 0..1
        lastFaceAt: 0,
        pose: {
            good: false,
            rollDeg: 0,
            rollGood: true,
            yawGood: true,
            pitchGood: true,
            centerGood: true,
            badge: 'Posisi: Cek...',
            hint: 'Arahkan wajah ke tengah oval',
        },
        quality: {
            lightGood: false,
            sharpGood: false,
            lightHint: 'Menganalisis cahaya...',
            sharpHint: 'Menganalisis ketajaman...',
        },
        lastSegMaskCanvas: null, // HTMLCanvasElement (480x720 alpha mask)
        rawCropCanvas: null,     // HTMLCanvasElement (480x720 original cropped photo)
        settings: {
            autoFrame: true,
            enhance: true,
            bgMode: 'asli',
            brightness: 0, // -25..+35
            sharpness: 45, // 0..100
        },
    };

    function loadScriptOnce(src) {
        return new Promise((resolve, reject) => {
            if (document.querySelector('script[src="' + src + '"]')) {
                resolve();
                return;
            }
            const s = document.createElement('script');
            s.src = src;
            s.crossOrigin = 'anonymous';
            s.onload = () => resolve();
            s.onerror = () => reject(new Error('Gagal memuat ' + src));
            document.head.appendChild(s);
        });
    }

    function setBadge(id, text, cls) {
        const el = document.getElementById(id);
        if (!el) return;
        el.className = 'badge rounded-pill ' + cls;
        el.textContent = text;
    }

    function videoNormToFrame(nx, ny, vw, vh) {
        const { cropX, cropY, cropW, cropH } = getVideoCropRect(vw, vh);
        return {
            x: ((nx * vw) - cropX) / Math.max(1, cropW),
            y: ((ny * vh) - cropY) / Math.max(1, cropH),
        };
    }

    function evaluateHeadPose(bb, landmarks) {
        const video = document.getElementById('webcam_video');
        const vw = (video && video.videoWidth) ? video.videoWidth : 1280;
        const vh = (video && video.videoHeight) ? video.videoHeight : 720;

        if (!bb) {
            state.pose = {
                good: false,
                rollDeg: 0,
                rollGood: false,
                yawGood: false,
                pitchGood: false,
                centerGood: false,
                badge: 'Posisi: Tidak Ada',
                hint: 'Arahkan wajah ke tengah oval',
            };
            setBadge('mlBadgePose', state.pose.badge, 'text-bg-secondary');
            return;
        }

        // Posisi & jarak wajah dalam koordinat frame 2:3
        const { cropW, cropH } = getVideoCropRect(vw, vh);
        const fCenter = videoNormToFrame(bb.xCenter, bb.yCenter, vw, vh);
        const frameFaceH = (bb.height * vh) / Math.max(1, cropH);

        let rollDeg = 0;
        let rollGood = true;
        let yawGood = true;
        let pitchGood = true;
        let yawHint = '';
        let pitchHint = '';

        if (Array.isArray(landmarks) && landmarks.length >= 4) {
            // MediaPipe FaceDetection: 0=mata kanan, 1=mata kiri, 2=hidung, 3=mulut
            const e0 = landmarks[0];
            const e1 = landmarks[1];
            const eyeL = e0.x <= e1.x ? e0 : e1;
            const eyeR = e0.x <= e1.x ? e1 : e0;
            const nose = landmarks[2];
            const mouth = landmarks[3];

            // 1. Kemiringan kepala (Roll) dalam derajat berbasis piksel asli
            const dxEye = (eyeR.x - eyeL.x) * vw;
            const dyEye = (eyeR.y - eyeL.y) * vh;
            rollDeg = Math.atan2(dyEye, Math.max(1, dxEye)) * (180 / Math.PI);
            rollGood = Math.abs(rollDeg) <= 5.5;

            // 2. Menoleh kiri/kanan (Yaw) dari simetri hidung terhadap tengah mata
            const eyeMidX = (eyeL.x + eyeR.x) / 2;
            const yawOffset = ((nose.x - eyeMidX) * vw) / Math.max(1, dxEye);
            if (Math.abs(yawOffset) > 0.17) {
                yawGood = false;
                yawHint = 'Hadap lurus ke kamera (jangan menoleh)';
            }

            // 3. Mendongak / menunduk (Pitch) dari posisi vertikal hidung antara mata & mulut
            const eyeMidY = (eyeL.y + eyeR.y) / 2;
            const eyeToMouth = (mouth.y - eyeMidY) * vh;
            if (eyeToMouth > 6) {
                const pitchRatio = ((nose.y - eyeMidY) * vh) / eyeToMouth;
                if (pitchRatio < 0.34) {
                    pitchGood = false;
                    pitchHint = 'Turunkan dagu sedikit (jangan mendongak)';
                } else if (pitchRatio > 0.64) {
                    pitchGood = false;
                    pitchHint = 'Angkat dagu sedikit (jangan menunduk)';
                }
            }
        }

        let centerGood = true;
        let centerHint = '';
        if (Math.abs(fCenter.x - 0.5) > 0.13) {
            centerGood = false;
            centerHint = fCenter.x < 0.5 ? 'Geser wajah sedikit ke kanan' : 'Geser wajah sedikit ke kiri';
        } else if (frameFaceH < 0.20) {
            centerGood = false;
            centerHint = 'Mendekat sedikit ke kamera';
        } else if (frameFaceH > 0.56) {
            centerGood = false;
            centerHint = 'Menjauh sedikit dari kamera';
        }

        const allPoseGood = rollGood && yawGood && pitchGood && centerGood;
        let badgeText = 'Posisi: Lurus ✓';
        let badgeCls = 'text-bg-success';
        let hintText = '';

        if (!rollGood) {
            const absDeg = Math.round(Math.abs(rollDeg));
            badgeText = 'Miring ' + absDeg + '°';
            badgeCls = 'text-bg-danger';
            hintText = 'Tegakkan kepala (miring ' + absDeg + '°)';
        } else if (!yawGood) {
            badgeText = 'Menoleh';
            badgeCls = 'text-bg-warning text-dark';
            hintText = yawHint;
        } else if (!pitchGood) {
            badgeText = 'Dagu Kurang Lurus';
            badgeCls = 'text-bg-warning text-dark';
            hintText = pitchHint;
        } else if (!centerGood) {
            badgeText = 'Atur Posisi';
            badgeCls = 'text-bg-warning text-dark';
            hintText = centerHint;
        }

        state.pose = {
            good: allPoseGood,
            rollDeg,
            rollGood,
            yawGood,
            pitchGood,
            centerGood,
            badge: badgeText,
            hint: hintText,
        };
        setBadge('mlBadgePose', badgeText, badgeCls);
    }

    function drawPoseGuideOverlay() {
        const canvas = document.getElementById('webcam_pose_canvas');
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        const cw = canvas.width;
        const ch = canvas.height;
        ctx.clearRect(0, 0, cw, ch);

        if (!state.stream) return;

        const hasFreshFace = state.lastFaceBox !== null && (Date.now() - state.lastFaceAt) <= 1300;
        const poseOk = hasFreshFace && state.pose.good;

        // 1. Garis tengah vertikal & garis level mata pas foto 4x6
        ctx.save();
        ctx.setLineDash([5, 5]);
        ctx.lineWidth = 1.2;
        ctx.strokeStyle = poseOk ? 'rgba(52, 211, 153, 0.55)' : 'rgba(255, 255, 255, 0.35)';
        ctx.beginPath();
        ctx.moveTo(cw / 2, 24);
        ctx.lineTo(cw / 2, ch - 46);
        ctx.stroke();

        // Garis level mata ideal (~36.5% dari atas)
        const eyeLineY = Math.round(ch * 0.365);
        ctx.beginPath();
        ctx.moveTo(32, eyeLineY);
        ctx.lineTo(cw - 32, eyeLineY);
        ctx.stroke();

        // 2. Oval panduan kepala pas foto 4x6
        ctx.setLineDash([7, 5]);
        ctx.lineWidth = 2.2;
        ctx.strokeStyle = poseOk
            ? 'rgba(16, 185, 129, 0.92)'
            : (hasFreshFace ? 'rgba(251, 191, 36, 0.88)' : 'rgba(255, 255, 255, 0.65)');
        ctx.beginPath();
        ctx.ellipse(cw / 2, Math.round(ch * 0.40), 74, 100, 0, 0, Math.PI * 2);
        ctx.stroke();
        ctx.restore();

        // 3. Visualisasi garis mata & titik hidung real-time saat wajah terdeteksi
        const video = document.getElementById('webcam_video');
        if (hasFreshFace && Array.isArray(state.lastLandmarks) && state.lastLandmarks.length >= 3 && video && video.videoWidth) {
            const vw = video.videoWidth;
            const vh = video.videoHeight;
            const e0 = videoNormToFrame(state.lastLandmarks[0].x, state.lastLandmarks[0].y, vw, vh);
            const e1 = videoNormToFrame(state.lastLandmarks[1].x, state.lastLandmarks[1].y, vw, vh);
            const nose = videoNormToFrame(state.lastLandmarks[2].x, state.lastLandmarks[2].y, vw, vh);

            ctx.save();
            // Garis penghubung mata (hijau jika datar <= 5.5°, merah/kuning jika miring)
            ctx.lineWidth = 2.2;
            ctx.strokeStyle = state.pose.rollGood ? '#10b981' : '#f43f5e';
            ctx.beginPath();
            ctx.moveTo(e0.x * cw, e0.y * ch);
            ctx.lineTo(e1.x * cw, e1.y * ch);
            ctx.stroke();

            // Titik mata & hidung
            [
                { pt: e0, color: state.pose.rollGood ? '#34d399' : '#fb7185' },
                { pt: e1, color: state.pose.rollGood ? '#34d399' : '#fb7185' },
                { pt: nose, color: (state.pose.yawGood && state.pose.pitchGood) ? '#34d399' : '#fbbf24' },
            ].forEach((item) => {
                ctx.beginPath();
                ctx.fillStyle = item.color;
                ctx.arc(item.pt.x * cw, item.pt.y * ch, 3.5, 0, Math.PI * 2);
                ctx.fill();
            });
            ctx.restore();
        }
    }

    function updateFrameStatus() {
        const frameBox = document.getElementById('webcamFrameBox');
        const guideLbl = document.getElementById('webcamGuideLabel');
        if (!frameBox) return;

        const hasFreshFace = state.lastFaceBox !== null && (Date.now() - state.lastFaceAt) <= 1300;
        const faceOk = !state.faceDetectorReady || hasFreshFace;
        const poseOk = !state.faceDetectorReady || (hasFreshFace && state.pose.good);
        const lightOk = !!state.quality.lightGood;
        const sharpOk = !!state.quality.sharpGood;
        const allGood = faceOk && poseOk && lightOk && sharpOk;

        frameBox.classList.toggle('frame-good', allGood);
        frameBox.classList.toggle('frame-bad', !allGood);
        drawPoseGuideOverlay();

        if (guideLbl) {
            if (allGood) {
                guideLbl.textContent = '✓ Posisi Lurus & Baik — Siap Diambil (4×6)';
            } else if (!faceOk) {
                guideLbl.textContent = 'Arahkan wajah ke tengah oval';
            } else if (!poseOk) {
                guideLbl.textContent = state.pose.hint || 'Luruskan posisi wajah ke kamera';
            } else if (!lightOk) {
                guideLbl.textContent = state.quality.lightHint || 'Perbaiki pencahayaan';
            } else {
                guideLbl.textContent = state.quality.sharpHint || 'Tahan kamera agar tidak blur';
            }
        }
    }

    // ===== 1. LAZY-LOAD MEDIAPIPE FACE DETECTION & SELFIE SEGMENTATION =====
    async function ensureFaceDetector() {
        if (state.faceDetectorReady || state.faceDetectorLoading) return;
        state.faceDetectorLoading = true;
        setBadge('mlBadgeFace', 'ML Wajah: Memuat...', 'text-bg-secondary');
        try {
            await loadScriptOnce('https://cdn.jsdelivr.net/npm/@mediapipe/face_detection/face_detection.js');
            if (typeof window.FaceDetection !== 'function') throw new Error('FaceDetection unavailable');
            const fd = new window.FaceDetection({
                locateFile: (file) => `https://cdn.jsdelivr.net/npm/@mediapipe/face_detection/${file}`,
            });
            fd.setOptions({ model: 'short', minDetectionConfidence: 0.5 });
            fd.onResults((results) => {
                const dets = results && results.detections ? results.detections : [];
                if (dets.length > 0 && dets[0].boundingBox) {
                    const bb = dets[0].boundingBox;
                    state.lastFaceBox = {
                        xCenter: Number(bb.xCenter || 0.5),
                        yCenter: Number(bb.yCenter || 0.45),
                        width:   Number(bb.width || 0.3),
                        height:  Number(bb.height || 0.35),
                    };
                    state.lastLandmarks = Array.isArray(dets[0].landmarks) ? dets[0].landmarks : null;
                    state.lastFaceAt = Date.now();
                    setBadge('mlBadgeFace', 'Wajah Terdeteksi', 'text-bg-success');
                    evaluateHeadPose(state.lastFaceBox, state.lastLandmarks);
                    updateFrameStatus();
                } else if (Date.now() - state.lastFaceAt > 1200) {
                    state.lastFaceBox = null;
                    state.lastLandmarks = null;
                    setBadge('mlBadgeFace', 'Arahkan Wajah', 'text-bg-warning text-dark');
                    evaluateHeadPose(null, null);
                    updateFrameStatus();
                }
            });
            state.faceDetector = fd;
            state.faceDetectorReady = true;
            setBadge('mlBadgeFace', 'ML Wajah Aktif', 'text-bg-info text-dark');
        } catch (err) {
            state.faceDetectorReady = false;
            setBadge('mlBadgeFace', 'Mode Standar', 'text-bg-secondary');
        } finally {
            state.faceDetectorLoading = false;
        }
    }

    async function ensureSelfieSegmentation() {
        if (state.selfieSegReady) return true;
        if (state.selfieSegLoading) {
            // Tunggu maksimal 4 detik bila sedang loading
            for (let i = 0; i < 20 && state.selfieSegLoading; i++) {
                await new Promise((r) => setTimeout(r, 200));
            }
            return state.selfieSegReady;
        }
        state.selfieSegLoading = true;
        try {
            await loadScriptOnce('https://cdn.jsdelivr.net/npm/@mediapipe/selfie_segmentation/selfie_segmentation.js');
            if (typeof window.SelfieSegmentation !== 'function') throw new Error('SelfieSegmentation unavailable');
            const ss = new window.SelfieSegmentation({
                locateFile: (file) => `https://cdn.jsdelivr.net/npm/@mediapipe/selfie_segmentation/${file}`,
            });
            ss.setOptions({ modelSelection: 1 });
            state.selfieSeg = ss;
            state.selfieSegReady = true;
            return true;
        } catch (err) {
            state.selfieSegReady = false;
            return false;
        } finally {
            state.selfieSegLoading = false;
        }
    }

    function runSegmentationOnCanvas(sourceCanvas) {
        return new Promise(async (resolve) => {
            const ok = await ensureSelfieSegmentation();
            if (!ok || !state.selfieSeg) {
                resolve(null);
                return;
            }
            let settled = false;
            const timer = setTimeout(() => {
                if (!settled) { settled = true; resolve(null); }
            }, 4500);

            state.selfieSeg.onResults((results) => {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                if (!results || !results.segmentationMask) {
                    resolve(null);
                    return;
                }
                const maskCanvas = document.createElement('canvas');
                maskCanvas.width = TARGET_W;
                maskCanvas.height = TARGET_H;
                const mctx = maskCanvas.getContext('2d');
                mctx.filter = 'blur(1.5px)';
                mctx.drawImage(results.segmentationMask, 0, 0, TARGET_W, TARGET_H);
                mctx.filter = 'none';
                resolve(maskCanvas);
            });

            try {
                await state.selfieSeg.send({ image: sourceCanvas });
            } catch (e) {
                if (!settled) {
                    settled = true;
                    clearTimeout(timer);
                    resolve(null);
                }
            }
        });
    }

    // ===== 2. LIVE QUALITY ANALYZER (BRIGHTNESS & SHARPNESS) =====
    const probeCanvas = document.createElement('canvas');
    probeCanvas.width = 120;
    probeCanvas.height = 160;
    const probeCtx = probeCanvas.getContext('2d', { willReadFrequently: true });
    let fdBusy = false;

    function analyzeLiveFrame() {
        const video = document.getElementById('webcam_video');
        if (!state.stream || !video || !video.videoWidth || !video.videoHeight) return;

        // Gambar area tengah ke probeCanvas untuk hitung kecerahan & ketajaman
        probeCtx.drawImage(video, 0, 0, probeCanvas.width, probeCanvas.height);
        const imgData = probeCtx.getImageData(20, 20, 80, 110);
        const d = imgData.data;
        const w = imgData.width;
        const h = imgData.height;
        const gray = new Float32Array(w * h);

        let sumLum = 0;
        for (let i = 0, p = 0; i < d.length; i += 4, p++) {
            const lum = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
            gray[p] = lum;
            sumLum += lum;
        }
        const meanLum = sumLum / (w * h);

        // Laplacian variance untuk mengukur ketajaman / blur
        let lapSum = 0;
        let lapSqSum = 0;
        let lapCount = 0;
        for (let y = 1; y < h - 1; y++) {
            for (let x = 1; x < w - 1; x++) {
                const idx = y * w + x;
                const lap = 4 * gray[idx] - gray[idx - 1] - gray[idx + 1] - gray[idx - w] - gray[idx + w];
                lapSum += lap;
                lapSqSum += lap * lap;
                lapCount++;
            }
        }
        const lapMean = lapSum / Math.max(1, lapCount);
        const lapVar = (lapSqSum / Math.max(1, lapCount)) - (lapMean * lapMean);

        if (meanLum < 75) {
            state.quality.lightGood = false;
            state.quality.lightHint = 'Cahaya terlalu gelap';
            setBadge('mlBadgeLight', 'Cahaya Gelap', 'text-bg-warning text-dark');
        } else if (meanLum > 210) {
            state.quality.lightGood = false;
            state.quality.lightHint = 'Cahaya terlalu terang';
            setBadge('mlBadgeLight', 'Terlalu Terang', 'text-bg-warning text-dark');
        } else {
            state.quality.lightGood = true;
            state.quality.lightHint = '';
            setBadge('mlBadgeLight', 'Cahaya Baik', 'text-bg-success');
        }

        if (lapVar < 65) {
            state.quality.sharpGood = false;
            state.quality.sharpHint = 'Tahan kamera agar tidak blur';
            setBadge('mlBadgeSharp', 'Agak Blur', 'text-bg-danger');
        } else if (lapVar < 140) {
            state.quality.sharpGood = true;
            state.quality.sharpHint = '';
            setBadge('mlBadgeSharp', 'Cukup Tajam', 'text-bg-info text-dark');
        } else {
            state.quality.sharpGood = true;
            state.quality.sharpHint = '';
            setBadge('mlBadgeSharp', 'Tajam', 'text-bg-success');
        }

        updateFrameStatus();

        // Jalankan ML Face Detection secara async tanpa memblokir UI
        if (state.faceDetectorReady && state.faceDetector && !fdBusy) {
            fdBusy = true;
            state.faceDetector.send({ image: video }).catch(() => {}).finally(() => {
                fdBusy = false;
            });
        }
    }

    // ===== 2b. LIVE REAL-TIME BACKGROUND REPLACEMENT DI WEBCAM =====
    const liveMaskTmp = document.createElement('canvas');
    liveMaskTmp.width = 320;
    liveMaskTmp.height = 480;
    const liveMaskCtx = liveMaskTmp.getContext('2d', { willReadFrequently: true });
    let liveMaskChannelChecked = false;
    let liveMaskUsesAlpha = true;

    function getVideoCropRect(vw, vh) {
        const targetRatio = TARGET_W / TARGET_H; // 2/3
        const sourceRatio = vw / vh;
        let cropW = vw, cropH = vh, cropX = 0, cropY = 0;
        if (sourceRatio > targetRatio) {
            cropW = vh * targetRatio;
            cropX = (vw - cropW) / 2;
        } else {
            cropH = vw / targetRatio;
            cropY = (vh - cropH) / 2;
        }
        return { cropX, cropY, cropW, cropH };
    }

    function stopLiveBgLoop() {
        if (state.liveBgTimer) {
            clearInterval(state.liveBgTimer);
            state.liveBgTimer = null;
        }
        state.liveBgBusy = false;
        const liveCanvas = document.getElementById('webcam_live_canvas');
        if (liveCanvas) liveCanvas.classList.add('d-none');
    }

    async function setLiveBgMode(mode) {
        state.liveBgMode = BG_HEX[mode] ? mode : 'asli';
        const liveCanvas = document.getElementById('webcam_live_canvas');
        if (!state.stream || state.liveBgMode === 'asli') {
            stopLiveBgLoop();
            return;
        }
        if (!liveCanvas) return;

        // Pastikan model SelfieSegmentation siap
        const ok = await ensureSelfieSegmentation();
        if (!ok || !state.selfieSeg || !state.stream || state.liveBgMode === 'asli') {
            stopLiveBgLoop();
            return;
        }

        liveCanvas.classList.remove('d-none');
        const lctx = liveCanvas.getContext('2d');
        const cw = liveCanvas.width;
        const ch = liveCanvas.height;

        state.selfieSeg.onResults((results) => {
            state.liveBgBusy = false;
            if (!state.stream || state.liveBgMode === 'asli' || !results || !results.segmentationMask) return;
            const video = document.getElementById('webcam_video');
            if (!video || !video.videoWidth || !video.videoHeight) return;

            const { cropX, cropY, cropW, cropH } = getVideoCropRect(video.videoWidth, video.videoHeight);
            const bgHex = BG_HEX[state.liveBgMode] || '#ffffff';

            // Siapkan mask 2:3 yang sudah dicrop sesuai frame video
            liveMaskCtx.clearRect(0, 0, cw, ch);
            liveMaskCtx.drawImage(results.segmentationMask, cropX, cropY, cropW, cropH, 0, 0, cw, ch);

            // Deteksi 1x apakah mask memakai channel Alpha atau channel R
            if (!liveMaskChannelChecked) {
                const md = liveMaskCtx.getImageData(0, 0, cw, ch).data;
                let minR = 255, maxR = 0, minA = 255, maxA = 0;
                for (let i = 0; i < md.length; i += 68) {
                    if (md[i] < minR) minR = md[i];
                    if (md[i] > maxR) maxR = md[i];
                    if (md[i + 3] < minA) minA = md[i + 3];
                    if (md[i + 3] > maxA) maxA = md[i + 3];
                }
                liveMaskUsesAlpha = (maxA - minA) >= (maxR - minR);
                liveMaskChannelChecked = true;
            }

            if (!liveMaskUsesAlpha) {
                const imgM = liveMaskCtx.getImageData(0, 0, cw, ch);
                const md = imgM.data;
                for (let i = 0; i < md.length; i += 4) {
                    md[i + 3] = md[i];
                }
                liveMaskCtx.putImageData(imgM, 0, 0);
            }

            // Komposit cepat GPU Canvas: Video -> Mask Subjek -> Fill Background Warna
            lctx.save();
            lctx.globalCompositeOperation = 'source-over';
            lctx.clearRect(0, 0, cw, ch);
            lctx.drawImage(video, cropX, cropY, cropW, cropH, 0, 0, cw, ch);
            lctx.globalCompositeOperation = 'destination-in';
            lctx.drawImage(liveMaskTmp, 0, 0, cw, ch);
            lctx.globalCompositeOperation = 'destination-over';
            lctx.fillStyle = bgHex;
            lctx.fillRect(0, 0, cw, ch);
            lctx.restore();
        });

        if (state.liveBgTimer) clearInterval(state.liveBgTimer);
        state.liveBgTimer = setInterval(() => {
            if (state.liveBgBusy || !state.stream || state.liveBgMode === 'asli') return;
            const video = document.getElementById('webcam_video');
            if (!video || !video.videoWidth || !video.videoHeight) return;
            state.liveBgBusy = true;
            state.selfieSeg.send({ image: video }).catch(() => {
                state.liveBgBusy = false;
            });
        }, 70);
    }

    function bindModalBgRadios() {
        document.querySelectorAll('input[name="mlBgModeModal"]').forEach((radio) => {
            if (radio._liveBgBound) return;
            radio._liveBgBound = true;
            radio.addEventListener('change', () => {
                if (radio.checked) {
                    setLiveBgMode(radio.value);
                }
            });
        });
    }

    // ===== 3. IMAGE ENHANCEMENT PIPELINE (AUTO WB + ADAPTIVE EXPOSURE + UNSHARP MASK) =====
    function clamp255(v) {
        return v < 0 ? 0 : (v > 255 ? 255 : v);
    }

    function applyEnhancement(srcCanvas, opts) {
        const out = document.createElement('canvas');
        out.width = TARGET_W;
        out.height = TARGET_H;
        const ctx = out.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(srcCanvas, 0, 0, TARGET_W, TARGET_H);

        const imgData = ctx.getImageData(0, 0, TARGET_W, TARGET_H);
        const data = imgData.data;
        const nPixels = TARGET_W * TARGET_H;

        if (opts.enhance || opts.brightness !== 0) {
            // Hitung rata-rata R, G, B & luminansi pada area tengah (wajah & tubuh)
            let sumR = 0, sumG = 0, sumB = 0, sumL = 0, cnt = 0;
            for (let y = 70; y < TARGET_H - 70; y += 2) {
                for (let x = 60; x < TARGET_W - 60; x += 2) {
                    const idx = (y * TARGET_W + x) * 4;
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

            // 1) Gentle Auto White Balance (blend 40% agar warna kulit tetap natural)
            let gainR = 1, gainG = 1, gainB = 1;
            let gamma = 1.0;
            let contrast = 1.0;

            if (opts.enhance) {
                gainR = 1 + 0.40 * ((grayAvg / Math.max(20, avgR)) - 1);
                gainG = 1 + 0.40 * ((grayAvg / Math.max(20, avgG)) - 1);
                gainB = 1 + 0.40 * ((grayAvg / Math.max(20, avgB)) - 1);
                gainR = Math.max(0.86, Math.min(1.16, gainR));
                gainG = Math.max(0.90, Math.min(1.12, gainG));
                gainB = Math.max(0.86, Math.min(1.18, gainB));

                // 2) Adaptive Exposure (target luminance ~136 untuk pas foto cerah natural)
                if (avgL < 126) {
                    gamma = Math.max(0.72, avgL / 136);
                } else if (avgL > 175) {
                    gamma = Math.min(1.22, avgL / 155);
                }
                contrast = 1.08;
            }

            // Tambahan slider kecerahan manual (-25..+35)
            const brightShift = Number(opts.brightness || 0) * 1.4;

            // Precompute LUT 256 untuk kecepatan tinggi
            const lutR = new Uint8ClampedArray(256);
            const lutG = new Uint8ClampedArray(256);
            const lutB = new Uint8ClampedArray(256);
            for (let i = 0; i < 256; i++) {
                const applyCurve = (v) => {
                    let x = clamp255(v) / 255;
                    x = Math.pow(x, gamma);
                    x = ((x - 0.5) * contrast + 0.5) * 255 + brightShift;
                    return clamp255(x);
                };
                lutR[i] = applyCurve(i * gainR);
                lutG[i] = applyCurve(i * gainG);
                lutB[i] = applyCurve(i * gainB);
            }

            for (let i = 0; i < data.length; i += 4) {
                data[i]     = lutR[data[i]];
                data[i + 1] = lutG[data[i + 1]];
                data[i + 2] = lutB[data[i + 2]];
            }
        }

        // 3) Subtle Unsharp Masking (mempertajam wajah tanpa memperbesar noise)
        const sharpAmount = opts.enhance ? (Number(opts.sharpness || 0) / 100) * 0.75 : 0;
        if (sharpAmount > 0.02) {
            const copy = new Uint8ClampedArray(data);
            const threshold = 4;
            for (let y = 1; y < TARGET_H - 1; y++) {
                const row = y * TARGET_W;
                for (let x = 1; x < TARGET_W - 1; x++) {
                    const idx = (row + x) * 4;
                    for (let c = 0; c < 3; c++) {
                        const center = copy[idx + c];
                        const blur = (
                            copy[idx - 4 + c] + copy[idx + 4 + c] +
                            copy[idx - TARGET_W * 4 + c] + copy[idx + TARGET_W * 4 + c] +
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

        // 4) Background Replacement (jika user pilih Merah / Biru / Putih dan mask ML tersedia)
        const bgRgb = BG_COLORS[opts.bgMode] || null;
        if (bgRgb && state.lastSegMaskCanvas) {
            const mctx = state.lastSegMaskCanvas.getContext('2d', { willReadFrequently: true });
            const maskData = mctx.getImageData(0, 0, TARGET_W, TARGET_H).data;

            // Deteksi channel mask aktif (MediaPipe berbeda antar GPU/browser: bisa di channel R atau channel Alpha)
            let minR = 255, maxR = 0, minA = 255, maxA = 0;
            for (let i = 0; i < nPixels; i += 17) {
                const p = i * 4;
                const r = maskData[p], a = maskData[p + 3];
                if (r < minR) minR = r;
                if (r > maxR) maxR = r;
                if (a < minA) minA = a;
                if (a > maxA) maxA = a;
            }
            const useAlphaChannel = (maxA - minA) > (maxR - minR);

            const bgR = bgRgb[0], bgG = bgRgb[1], bgB = bgRgb[2];
            for (let i = 0; i < nPixels; i++) {
                const p = i * 4;
                let alpha = (useAlphaChannel ? maskData[p + 3] : maskData[p]) / 255;
                // Smoothstep untuk tepi rambut/bahu yang bersih
                alpha = Math.max(0, Math.min(1, (alpha - 0.18) / 0.64));
                alpha = alpha * alpha * (3 - 2 * alpha);
                data[p]     = clamp255(data[p] * alpha + bgR * (1 - alpha));
                data[p + 1] = clamp255(data[p + 1] * alpha + bgG * (1 - alpha));
                data[p + 2] = clamp255(data[p + 2] * alpha + bgB * (1 - alpha));
            }
        }

        ctx.putImageData(imgData, 0, 0);
        return out;
    }

    function updatePreviewOutput() {
        if (!state.rawCropCanvas) return;
        const processed = applyEnhancement(state.rawCropCanvas, state.settings);
        const finalDataUrl = processed.toDataURL('image/jpeg', 0.84);
        const estBytes = Math.round((finalDataUrl.length - 'data:image/jpeg;base64,'.length) * 3 / 4);
        const estKb = (estBytes / 1024).toFixed(1);

        const captureEl = document.getElementById('webcam_capture');
        const preview = document.getElementById('preview');
        const previewImg = document.getElementById('preview_img');
        const previewSizeInfo = document.getElementById('preview_size_info');
        const statusTag = state.settings.enhance ? 'ML Enhanced' : 'Asli';
        const bgTag = state.settings.bgMode !== 'asli' ? ` • BG ${state.settings.bgMode.toUpperCase()}` : '';

        if (captureEl) captureEl.value = finalDataUrl;
        if (previewImg) previewImg.src = finalDataUrl;
        if (previewSizeInfo) {
            previewSizeInfo.textContent = `${TARGET_W}×${TARGET_H} px • ~${estKb} KB • ${statusTag}${bgTag}`;
        }
        if (preview) preview.classList.remove('d-none');
    }

    // ===== 4. PUBLIC API =====
    function hideWebcamModalSafely() {
        const modalEl = document.getElementById('webcamModal');
        if (!modalEl || typeof bootstrap === 'undefined' || !bootstrap.Modal) return;
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.hide();
    }

    const api = {
        async startWebcam() {
            const video = document.getElementById('webcam_video');
            if (!video) return;
            this.stopWebcam();
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                alert('Kamera membutuhkan koneksi HTTPS atau localhost pada browser ini.');
                hideWebcamModalSafely();
                return;
            }
            try {
                try {
                    state.stream = await navigator.mediaDevices.getUserMedia({
                        video: { width: { ideal: 1280 }, height: { ideal: 720 }, facingMode: { ideal: state.facingMode } },
                        audio: false
                    });
                } catch (constraintErr) {
                    state.stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
                }
                video.srcObject = state.stream;
                await video.play().catch(() => {});
                state.quality.lightGood = false;
                state.quality.sharpGood = false;
                state.lastFaceBox = null;
                state.lastLandmarks = null;
                evaluateHeadPose(null, null);
                updateFrameStatus();
                setBadge('mlBadgePose', 'Posisi: Cek...', 'text-bg-secondary');
                setBadge('mlBadgeLight', 'Menganalisis...', 'text-bg-secondary');
                setBadge('mlBadgeSharp', 'Menganalisis...', 'text-bg-secondary');
                ensureFaceDetector();
                // Preload selfie segmentation di background agar siap saat ganti background / capture
                ensureSelfieSegmentation();
                bindModalBgRadios();
                const checkedBg = document.querySelector('input[name="mlBgModeModal"]:checked');
                if (checkedBg && checkedBg.value !== 'asli') {
                    setLiveBgMode(checkedBg.value);
                }
                state.analyzeTimer = setInterval(analyzeLiveFrame, 420);
            } catch (err) {
                console.error('Error accessing webcam:', err);
                alert('Tidak bisa mengakses kamera. Pastikan browser memiliki izin kamera!');
                hideWebcamModalSafely();
            }
        },

        clearCapture() {
            state.rawCropCanvas = null;
            state.lastSegMaskCanvas = null;
            const captureEl = document.getElementById('webcam_capture');
            const preview = document.getElementById('preview');
            const previewImg = document.getElementById('preview_img');
            const previewSizeInfo = document.getElementById('preview_size_info');
            if (captureEl) captureEl.value = '';
            if (previewImg) previewImg.src = '#';
            if (previewSizeInfo) previewSizeInfo.textContent = '';
            if (preview) preview.classList.add('d-none');
        },

        stopWebcam() {
            stopLiveBgLoop();
            if (state.analyzeTimer) {
                clearInterval(state.analyzeTimer);
                state.analyzeTimer = null;
            }
            const video = document.getElementById('webcam_video');
            if (state.stream) {
                state.stream.getTracks().forEach((t) => t.stop());
                state.stream = null;
            }
            if (video) video.srcObject = null;
            state.lastFaceBox = null;
            state.lastLandmarks = null;
            drawPoseGuideOverlay();
        },

        async switchCamera() {
            state.facingMode = (state.facingMode === 'user') ? 'environment' : 'user';
            await this.startWebcam();
        },

        async captureWebcam() {
            const video = document.getElementById('webcam_video');
            if (!state.stream || !video || !video.videoWidth || !video.videoHeight) {
                alert('Webcam belum siap. Silakan tunggu sebentar lalu coba lagi.');
                return;
            }

            // Baca pengaturan dari modal
            const optFrame = document.getElementById('mlOptAutoFrame');
            const optEnh = document.getElementById('mlOptEnhance');
            const bgRadio = document.querySelector('input[name="mlBgModeModal"]:checked');
            state.settings.autoFrame = optFrame ? optFrame.checked : true;
            state.settings.enhance = optEnh ? optEnh.checked : true;
            state.settings.bgMode = bgRadio ? bgRadio.value : 'asli';
            state.settings.brightness = 0;
            state.settings.sharpness = 45;

            // Hentikan live BG loop sementara agar capture memiliki akses eksklusif ke selfieSeg
            stopLiveBgLoop();

            const btnCap = document.getElementById('btnCaptureWebcam');
            const oldBtnHtml = btnCap ? btnCap.innerHTML : '';
            if (btnCap) {
                btnCap.disabled = true;
                btnCap.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Memproses ML...';
            }

            try {
                const vw = video.videoWidth;
                const vh = video.videoHeight;
                const targetRatio = TARGET_W / TARGET_H; // 2/3
                const sourceRatio = vw / vh;

                let cropW = vw, cropH = vh, cropX = 0, cropY = 0;
                if (sourceRatio > targetRatio) {
                    cropW = vh * targetRatio;
                    cropX = (vw - cropW) / 2;
                } else {
                    cropH = vw / targetRatio;
                    cropY = (vh - cropH) / 2;
                }

                // ML Auto-Framing: pusatkan crop 4x6 ke posisi wajah terdeteksi (kepala di ~38% atas)
                if (state.settings.autoFrame && state.lastFaceBox && (Date.now() - state.lastFaceAt < 2500)) {
                    const fb = state.lastFaceBox;
                    const faceCx = fb.xCenter * vw;
                    const faceCy = fb.yCenter * vh;
                    const faceH  = fb.height * vh;
                    // Idealnya tinggi wajah ~34% dari tinggi pas foto 4x6
                    const desiredH = Math.min(vh, Math.max(faceH * 2.85, vh * 0.58));
                    const desiredW = desiredH * targetRatio;
                    if (desiredW <= vw && desiredH <= vh) {
                        cropW = desiredW;
                        cropH = desiredH;
                    }
                    cropX = Math.max(0, Math.min(vw - cropW, faceCx - cropW * 0.5));
                    cropY = Math.max(0, Math.min(vh - cropH, faceCy - cropH * 0.39));
                }

                const rawCanvas = document.createElement('canvas');
                rawCanvas.width = TARGET_W;
                rawCanvas.height = TARGET_H;
                const rctx = rawCanvas.getContext('2d');
                rctx.fillStyle = '#ffffff';
                rctx.fillRect(0, 0, TARGET_W, TARGET_H);
                rctx.imageSmoothingEnabled = true;
                rctx.imageSmoothingQuality = 'high';
                rctx.drawImage(video, cropX, cropY, cropW, cropH, 0, 0, TARGET_W, TARGET_H);

                state.rawCropCanvas = rawCanvas;
                // Jalankan segmentasi subjek sekali agar user bisa gonta-ganti BG Merah/Biru/Putih instan di preview!
                state.lastSegMaskCanvas = await runSegmentationOnCanvas(rawCanvas);

                // Sinkronkan kontrol preview di halaman upload
                this.syncPreviewControls();
                updatePreviewOutput();

                this.stopWebcam();
                hideWebcamModalSafely();
            } finally {
                if (btnCap) {
                    btnCap.disabled = false;
                    btnCap.innerHTML = oldBtnHtml;
                }
            }
        },

        syncPreviewControls() {
            const enhChk = document.getElementById('mlPreviewEnhanceChk');
            const brSlider = document.getElementById('mlPreviewBright');
            const shSlider = document.getElementById('mlPreviewSharp');
            const bgHint = document.getElementById('mlBgUnavailableHint');
            if (enhChk) enhChk.checked = !!state.settings.enhance;
            if (brSlider) brSlider.value = String(state.settings.brightness);
            if (shSlider) shSlider.value = String(state.settings.sharpness);

            document.querySelectorAll('.ml-bg-btn').forEach((btn) => {
                const mode = btn.dataset.bg || 'asli';
                btn.classList.toggle('active', mode === state.settings.bgMode);
                if (mode !== 'asli') {
                    btn.disabled = !state.lastSegMaskCanvas;
                }
            });
            if (bgHint) {
                bgHint.classList.toggle('d-none', !!state.lastSegMaskCanvas);
            }
        },

        bindPreviewControls() {
            const enhChk = document.getElementById('mlPreviewEnhanceChk');
            const brSlider = document.getElementById('mlPreviewBright');
            const shSlider = document.getElementById('mlPreviewSharp');
            const btnReset = document.getElementById('mlPreviewResetBtn');

            if (enhChk && !enhChk._bound) {
                enhChk._bound = true;
                enhChk.addEventListener('change', () => {
                    state.settings.enhance = enhChk.checked;
                    updatePreviewOutput();
                });
            }
            if (brSlider && !brSlider._bound) {
                brSlider._bound = true;
                brSlider.addEventListener('input', () => {
                    state.settings.brightness = parseInt(brSlider.value, 10) || 0;
                    updatePreviewOutput();
                });
            }
            if (shSlider && !shSlider._bound) {
                shSlider._bound = true;
                shSlider.addEventListener('input', () => {
                    state.settings.sharpness = parseInt(shSlider.value, 10) || 0;
                    updatePreviewOutput();
                });
            }
            document.querySelectorAll('.ml-bg-btn').forEach((btn) => {
                if (btn._bound) return;
                btn._bound = true;
                btn.addEventListener('click', () => {
                    if (btn.disabled) return;
                    state.settings.bgMode = btn.dataset.bg || 'asli';
                    this.syncPreviewControls();
                    updatePreviewOutput();
                });
            });
            if (btnReset && !btnReset._bound) {
                btnReset._bound = true;
                btnReset.addEventListener('click', () => {
                    state.settings.enhance = true;
                    state.settings.bgMode = 'asli';
                    state.settings.brightness = 0;
                    state.settings.sharpness = 45;
                    this.syncPreviewControls();
                    updatePreviewOutput();
                });
            }
        },
    };

    window.MediaMLEnhancer = api;

    // Pastikan kamera selalu berhenti bila modal ditutup via backdrop/ESC atau saat meninggalkan halaman
    document.addEventListener('DOMContentLoaded', () => {
        const modalEl = document.getElementById('webcamModal');
        if (modalEl && !modalEl._mlHideBound) {
            modalEl._mlHideBound = true;
            modalEl.addEventListener('hidden.bs.modal', () => {
                api.stopWebcam();
            });
        }
    });
    window.addEventListener('beforeunload', () => {
        api.stopWebcam();
    });
})();
