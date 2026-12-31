/**
 * LabAudioML — Real-Time Noise Cancellation (Adaptive VAD Noise Gate + Spectral Filters),
 * Voice Clarity HD (Presence EQ + Dynamic Compressor), dan Analisis Kualitas Suara Live.
 * Berjalan 100% di browser (Web Audio API) untuk WebRTC Live Zello maupun Rekaman Studio Speaking.
 */
(function () {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;

    const globalSettings = {
        noiseCancel: true,
        voiceClarity: true,
    };

    function createProcessor(rawStream, onMetrics) {
        if (!rawStream || !AudioCtx) {
            return {
                stream: rawStream,
                updateSettings() {},
                destroy() {},
            };
        }

        let ctx = null;
        let rafId = null;
        let destroyed = false;

        try {
            ctx = new AudioCtx();
            if (ctx.state === 'suspended') {
                ctx.resume().catch(() => {});
            }

            const source = ctx.createMediaStreamSource(rawStream);

            // 1. High-Pass Filter (85 Hz) — membuang dengung AC, getaran meja, angin
            const highPass = ctx.createBiquadFilter();
            highPass.type = 'highpass';
            highPass.frequency.value = 85;
            highPass.Q.value = 0.7;

            // 2. Presence / Speech Clarity EQ (2.8 kHz) — memperjelas artikulasi konsonan & pelafalan
            const presenceEq = ctx.createBiquadFilter();
            presenceEq.type = 'peaking';
            presenceEq.frequency.value = 2800;
            presenceEq.Q.value = 1.1;
            presenceEq.gain.value = globalSettings.voiceClarity ? 3.8 : 0;

            // 3. Low-Pass De-Hiss Filter (7.8 kHz) — memangkas desis statis mikrofon HP/laptop
            const lowPass = ctx.createBiquadFilter();
            lowPass.type = 'lowpass';
            lowPass.frequency.value = globalSettings.noiseCancel ? 7800 : 18000;
            lowPass.Q.value = 0.7;

            // 4. Dynamic Voice Compressor — menstabilkan volume suara pelan & keras
            const compressor = ctx.createDynamicsCompressor();
            compressor.threshold.value = globalSettings.voiceClarity ? -22 : -4;
            compressor.knee.value = 18;
            compressor.ratio.value = globalSettings.voiceClarity ? 4 : 1;
            compressor.attack.value = 0.008;
            compressor.release.value = 0.16;

            // 5. Adaptive VAD Noise Gate Gain
            const gateGain = ctx.createGain();
            gateGain.gain.value = 1.0;

            // Analyser pada sinyal pra-gate untuk estimasi noise floor, SNR, VAD & clipping
            const analyser = ctx.createAnalyser();
            analyser.fftSize = 512;
            analyser.smoothingTimeConstant = 0.65;

            const dest = ctx.createMediaStreamDestination();

            source.connect(highPass);
            highPass.connect(presenceEq);
            presenceEq.connect(lowPass);
            lowPass.connect(analyser);
            lowPass.connect(compressor);
            compressor.connect(gateGain);
            gateGain.connect(dest);

            const freqBuf = new Uint8Array(analyser.frequencyBinCount);
            const timeBuf = new Float32Array(analyser.fftSize);
            const binHz = ctx.sampleRate / analyser.fftSize;
            const speechBinStart = Math.max(1, Math.floor(300 / binHz));
            const speechBinEnd = Math.min(freqBuf.length - 1, Math.ceil(3400 / binHz));

            let noiseFloor = 0.012;
            let lastSpeechAt = 0;
            let lastEmitAt = 0;
            let smoothLevel = 0;

            function applyFilterSettings() {
                if (!ctx || destroyed) return;
                const now = ctx.currentTime;
                highPass.frequency.setTargetAtTime(globalSettings.noiseCancel ? 85 : 20, now, 0.03);
                lowPass.frequency.setTargetAtTime(globalSettings.noiseCancel ? 7800 : 18000, now, 0.03);
                presenceEq.gain.setTargetAtTime(globalSettings.voiceClarity ? 3.8 : 0, now, 0.03);
                compressor.threshold.setTargetAtTime(globalSettings.voiceClarity ? -22 : -4, now, 0.03);
                compressor.ratio.setTargetAtTime(globalSettings.voiceClarity ? 4 : 1, now, 0.03);
                if (!globalSettings.noiseCancel) {
                    gateGain.gain.setTargetAtTime(1.0, now, 0.03);
                }
            }

            function tick() {
                if (destroyed) return;
                analyser.getFloatTimeDomainData(timeBuf);
                analyser.getByteFrequencyData(freqBuf);

                let sumSq = 0;
                let peak = 0;
                for (let i = 0; i < timeBuf.length; i++) {
                    const v = Math.abs(timeBuf[i]);
                    sumSq += v * v;
                    if (v > peak) peak = v;
                }
                const rms = Math.sqrt(sumSq / timeBuf.length);

                // Energi pita suara manusia (300 - 3400 Hz)
                let speechSum = 0;
                for (let b = speechBinStart; b <= speechBinEnd; b++) {
                    speechSum += freqBuf[b];
                }
                const speechAvg = speechSum / Math.max(1, speechBinEnd - speechBinStart + 1);
                const speechNorm = speechAvg / 255;

                // Adaptif mempelajari noise floor kelas saat hening
                const nowMs = performance.now();
                const isVoiceNow = (rms > Math.max(0.016, noiseFloor * 2.15)) && (speechNorm > 0.07);
                if (isVoiceNow) {
                    lastSpeechAt = nowMs;
                    // Pelajari noise floor sangat lambat saat bicara
                    noiseFloor = noiseFloor * 0.997 + Math.min(rms, noiseFloor) * 0.003;
                } else {
                    // Pelajari noise floor lebih cepat saat hening (dibatasi maks 0.08)
                    noiseFloor = Math.min(0.08, Math.max(0.004, noiseFloor * 0.96 + rms * 0.04));
                }

                // Hold time 240ms agar akhir kata tidak terpotong
                const gateOpen = isVoiceNow || (nowMs - lastSpeechAt < 240);
                if (globalSettings.noiseCancel) {
                    const targetGain = gateOpen ? 1.0 : 0.06;
                    const tc = gateOpen ? 0.015 : 0.09;
                    gateGain.gain.setTargetAtTime(targetGain, ctx.currentTime, tc);
                }

                const instantLvl = Math.min(100, Math.round(rms * 380));
                smoothLevel = Math.round(smoothLevel * 0.65 + instantLvl * 0.35);

                if (typeof onMetrics === 'function' && (nowMs - lastEmitAt >= 120)) {
                    lastEmitAt = nowMs;
                    const snrRatio = Math.max(1, rms / Math.max(0.003, noiseFloor));
                    const snrDb = Math.round(20 * Math.log10(snrRatio));
                    const isClipping = peak >= 0.94;
                    const isNoisy = noiseFloor > 0.045;

                    let qualityScore = 88;
                    let qualityLabel = 'Suara Jernih (HD)';
                    let qualityTone = 'success';

                    if (isClipping) {
                        qualityScore = 55;
                        qualityLabel = 'Terlalu Dekat / Keras';
                        qualityTone = 'danger';
                    } else if (isNoisy && !gateOpen) {
                        qualityScore = 62;
                        qualityLabel = 'Ruangan Agak Bising';
                        qualityTone = 'warning';
                    } else if (gateOpen) {
                        if (snrDb >= 14) {
                            qualityScore = Math.min(99, 86 + Math.min(13, Math.round((snrDb - 14) * 0.8)));
                            qualityLabel = 'Suara Jernih (HD)';
                            qualityTone = 'success';
                        } else if (snrDb >= 7) {
                            qualityScore = 76;
                            qualityLabel = 'Cukup Jernih';
                            qualityTone = 'info';
                        } else {
                            qualityScore = 58;
                            qualityLabel = 'Bising / Suara Pelan';
                            qualityTone = 'warning';
                        }
                    } else {
                        qualityScore = isNoisy ? 68 : 92;
                        qualityLabel = isNoisy ? 'Noise Teredam (AI)' : 'Mic Siap • Hening';
                        qualityTone = isNoisy ? 'warning' : 'success';
                    }

                    onMetrics({
                        level: smoothLevel,
                        snrDb,
                        noiseFloor,
                        isSpeech: gateOpen,
                        isClipping,
                        qualityScore,
                        qualityLabel,
                        qualityTone,
                    });
                }

                rafId = requestAnimationFrame(tick);
            }

            applyFilterSettings();
            rafId = requestAnimationFrame(tick);

            return {
                stream: dest.stream,
                updateSettings() {
                    applyFilterSettings();
                },
                destroy() {
                    destroyed = true;
                    if (rafId) cancelAnimationFrame(rafId);
                    try { source.disconnect(); } catch (e) {}
                    try { gateGain.disconnect(); } catch (e) {}
                    try { if (ctx && ctx.state !== 'closed') ctx.close(); } catch (e) {}
                },
            };
        } catch (err) {
            console.warn('LabAudioML fallback ke stream asli:', err);
            return {
                stream: rawStream,
                updateSettings() {},
                destroy() {},
            };
        }
    }

    window.LabAudioML = {
        settings: globalSettings,
        createProcessor,
    };
})();
