/**
 * Gestor compartido de llamadas de voz WebRTC dentro de la app (Cliente <-> Admin).
 * - Audio bidireccional con RTCPeerConnection + ICE/SDP sobre API REST multi-tenant.
 * - Timbre sintetizado (Web Audio API), vibración móvil y notificación de sistema (SW).
 */
window.CallManager = (() => {
    'use strict';

    const DEFAULT_ICE = [
        { urls: ['stun:stun.l.google.com:19302', 'stun:stun1.l.google.com:19302'] },
        { urls: ['stun:stun.cloudflare.com:3478'] },
    ];

    function formatDuration(sec) {
        const total = Math.max(0, Math.floor(sec || 0));
        const mm = String(Math.floor(total / 60)).padStart(2, '0');
        const ss = String(total % 60).padStart(2, '0');
        return `${mm}:${ss}`;
    }

    function create(opts) {
        const role = opts.role; // 'admin' | 'client'
        const onState = opts.onState || (() => {});
        const onNotify = opts.onNotify || (() => {});
        const getIcon = opts.getIcon || (() => ((window.APP?.basePath || '') + '/assets/brand/app-icon-192.png'));
        const getStudioName = opts.getStudioName || (() => 'Estudio');
        const isEnabled = opts.isEnabled || (() => true);

        let state = {
            status: 'idle', // idle | calling | incoming | connecting | active
            callId: null,
            clientId: null,
            peerName: '',
            peerSubtitle: '',
            muted: false,
            speaker: false,
            durationSec: 0,
            minimized: false,
        };

        let iceServers = DEFAULT_ICE;
        let pc = null;
        let localStream = null;
        let remoteAudioEl = null;
        let currentCall = null;
        let appliedRemoteCandidates = 0;
        let pendingLocalCandidates = [];
        let remoteDescSet = false;
        let pollTimer = null;
        let pollingActive = false;
        let durationTimer = null;
        let ringTimer = null;
        let vibrateTimer = null;
        let audioCtx = null;
        let ringAudioEl = null;
        let incomingWavUrl = null;
        let outgoingWavUrl = null;
        let swReg = null;
        let notifiedCallId = null;
        let pendingAutoAnswerCallId = null;

        // Detecta apertura directa desde notificación push (?incoming_call_id=...&auto_answer=1)
        try {
            const sp = new URLSearchParams(window.location.search);
            const incId = Number(sp.get('incoming_call_id') || 0);
            if (incId > 0 && sp.get('auto_answer') === '1') {
                pendingAutoAnswerCallId = incId;
                sp.delete('incoming_call_id');
                sp.delete('auto_answer');
                const clean = window.location.pathname + (sp.toString() ? '?' + sp.toString() : '') + window.location.hash;
                window.history.replaceState({}, '', clean);
            }
        } catch (_) {}

        function buildRingtoneWavUrl(incoming) {
            const sampleRate = 8000;
            const totalSec = incoming ? 2.5 : 3.2;
            const numSamples = Math.floor(sampleRate * totalSec);
            const buffer = new ArrayBuffer(44 + numSamples * 2);
            const view = new DataView(buffer);
            const writeStr = (off, str) => {
                for (let i = 0; i < str.length; i++) view.setUint8(off + i, str.charCodeAt(i));
            };
            writeStr(0, 'RIFF');
            view.setUint32(4, 36 + numSamples * 2, true);
            writeStr(8, 'WAVE');
            writeStr(12, 'fmt ');
            view.setUint32(16, 16, true);
            view.setUint16(20, 1, true); // PCM
            view.setUint16(22, 1, true); // Mono
            view.setUint32(24, sampleRate, true);
            view.setUint32(28, sampleRate * 2, true);
            view.setUint16(32, 2, true);
            view.setUint16(34, 16, true);
            writeStr(36, 'data');
            view.setUint32(40, numSamples * 2, true);

            for (let i = 0; i < numSamples; i++) {
                const t = i / sampleRate;
                let sample = 0;
                if (incoming) {
                    // Doble timbre telefónico claro (0.00-0.42s y 0.50-0.92s) en ciclo de 2.5s
                    if (t < 0.42) {
                        const env = Math.min(1, t / 0.02) * Math.min(1, (0.42 - t) / 0.03);
                        const trem = 0.72 + 0.28 * Math.sin(2 * Math.PI * 18 * t);
                        sample = env * trem * 0.42 * (Math.sin(2 * Math.PI * 659.25 * t) + Math.sin(2 * Math.PI * 880 * t));
                    } else if (t >= 0.50 && t < 0.92) {
                        const lt = t - 0.50;
                        const env = Math.min(1, lt / 0.02) * Math.min(1, (0.42 - lt) / 0.03);
                        const trem = 0.72 + 0.28 * Math.sin(2 * Math.PI * 18 * lt);
                        sample = env * trem * 0.42 * (Math.sin(2 * Math.PI * 783.99 * lt) + Math.sin(2 * Math.PI * 1046.5 * lt));
                    }
                } else {
                    // Tono de espera (ringback) suave 440Hz + 480Hz durante 1.0s cada 3.2s
                    if (t < 1.0) {
                        const env = Math.min(1, t / 0.03) * Math.min(1, (1.0 - t) / 0.04);
                        sample = env * 0.22 * (Math.sin(2 * Math.PI * 440 * t) + Math.sin(2 * Math.PI * 480 * t));
                    }
                }
                const clamped = Math.max(-1, Math.min(1, sample));
                view.setInt16(44 + i * 2, Math.round(clamped * 32767), true);
            }
            return URL.createObjectURL(new Blob([buffer], { type: 'audio/wav' }));
        }

        function ensureRingAudioEl() {
            if (ringAudioEl) return ringAudioEl;
            const el = document.createElement('audio');
            el.loop = true;
            el.playsInline = true;
            el.preload = 'auto';
            el.style.display = 'none';
            document.body.appendChild(el);
            ringAudioEl = el;
            return el;
        }

        // Desbloquea AudioContext, timbre y audio remoto en el primer toque/clic o al abrir desde push
        const unlockAudio = () => {
            try {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                if (Ctx) {
                    if (!audioCtx) audioCtx = new Ctx();
                    if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => {});
                }
            } catch (_) {}
            try {
                const el = ensureRingAudioEl();
                if (!el.dataset.unlocked) {
                    el.dataset.unlocked = '1';
                    if (!incomingWavUrl) incomingWavUrl = buildRingtoneWavUrl(true);
                    if (!outgoingWavUrl) outgoingWavUrl = buildRingtoneWavUrl(false);
                }
                if (state.status === 'incoming' && el.paused) {
                    el.play().catch(() => {});
                }
            } catch (_) {}
            try {
                if (remoteAudioEl && remoteAudioEl.srcObject && remoteAudioEl.paused) {
                    remoteAudioEl.play().catch(() => {});
                }
            } catch (_) {}
        };
        window.addEventListener('pointerdown', unlockAudio, { passive: true });
        window.addEventListener('touchstart', unlockAudio, { passive: true });
        window.addEventListener('click', unlockAudio, { passive: true });
        window.addEventListener('keydown', unlockAudio, { passive: true });
        if (pendingAutoAnswerCallId) {
            unlockAudio();
        }

        // Registra SW para alertas nativas (también en /admin)
        if ('serviceWorker' in navigator && window.isSecureContext) {
            navigator.serviceWorker.register((window.APP?.basePath || '') + '/sw.js', { scope: (window.APP?.basePath || '') + '/' })
                .then((r) => { swReg = r; })
                .catch(() => {});
            navigator.serviceWorker.addEventListener('message', (ev) => {
                if (ev.data?.type === 'FOCUS_CALL') {
                    unlockAudio();
                    emit({ minimized: false });
                    if (ev.data?.autoAnswer && ev.data?.callId) {
                        pendingAutoAnswerCallId = Number(ev.data.callId);
                        if (state.status === 'incoming' && Number(state.callId) === pendingAutoAnswerCallId) {
                            pendingAutoAnswerCallId = null;
                            answerCall();
                            return;
                        }
                    }
                    pollOnce();
                }
            });
        }

        function emit(patch) {
            state = { ...state, ...patch };
            onState({ ...state });
        }

        function ensureAudioEl() {
            if (remoteAudioEl) return remoteAudioEl;
            const el = document.createElement('audio');
            el.autoplay = true;
            el.playsInline = true;
            el.style.display = 'none';
            document.body.appendChild(el);
            remoteAudioEl = el;
            return el;
        }

        // -------------------------------------------------------- Timbre + Vibración
        function playToneBurst(freqs, durationSec, volume) {
            try {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                if (!Ctx) return;
                if (!audioCtx) audioCtx = new Ctx();
                if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => {});
                const now = audioCtx.currentTime;
                const gain = audioCtx.createGain();
                gain.gain.setValueAtTime(0.0001, now);
                gain.gain.exponentialRampToValueAtTime(volume, now + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + durationSec);
                gain.connect(audioCtx.destination);

                freqs.forEach((hz) => {
                    const osc = audioCtx.createOscillator();
                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(hz, now);
                    osc.connect(gain);
                    osc.start(now);
                    osc.stop(now + durationSec + 0.02);
                });
            } catch (_) {}
        }

        function startWebAudioFallback(incoming) {
            if (ringTimer) clearInterval(ringTimer);
            const pulse = () => {
                if (incoming) {
                    playToneBurst([659.25, 880], 0.40, 0.28);
                    setTimeout(() => {
                        if (state.status === 'incoming') playToneBurst([783.99, 1046.5], 0.40, 0.28);
                    }, 480);
                } else {
                    playToneBurst([440, 480], 0.95, 0.14);
                }
            };
            pulse();
            ringTimer = setInterval(pulse, incoming ? 2500 : 3200);
        }

        function startRingtone(incoming) {
            stopRingtone();

            // Vibración continua cada 2.5s para llamadas entrantes
            if (incoming) {
                const doVibrate = () => {
                    try {
                        if (navigator.vibrate) navigator.vibrate([400, 200, 400]);
                    } catch (_) {}
                };
                doVibrate();
                vibrateTimer = setInterval(doVibrate, 2500);
            }

            // Reproductor principal HTML5 <audio loop="true"> con timbre PCM WAV sintetizado en memoria
            try {
                if (incoming && !incomingWavUrl) incomingWavUrl = buildRingtoneWavUrl(true);
                if (!incoming && !outgoingWavUrl) outgoingWavUrl = buildRingtoneWavUrl(false);

                const el = ensureRingAudioEl();
                el.src = incoming ? incomingWavUrl : outgoingWavUrl;
                el.loop = true;
                el.volume = incoming ? 1.0 : 0.6;
                el.currentTime = 0;

                const playPromise = el.play();
                if (playPromise && typeof playPromise.catch === 'function') {
                    playPromise.catch(() => {
                        // Fallback Web Audio API si el navegador bloqueó autoplay del elemento <audio>
                        startWebAudioFallback(incoming);
                    });
                }
            } catch (_) {
                startWebAudioFallback(incoming);
            }
        }

        function stopRingtone() {
            if (ringTimer) {
                clearInterval(ringTimer);
                ringTimer = null;
            }
            if (vibrateTimer) {
                clearInterval(vibrateTimer);
                vibrateTimer = null;
            }
            if (ringAudioEl) {
                try {
                    ringAudioEl.pause();
                    ringAudioEl.currentTime = 0;
                } catch (_) {}
            }
            try {
                if (navigator.vibrate) navigator.vibrate(0);
            } catch (_) {}
        }

        // -------------------------------------------------------- Notificación del dispositivo
        function showIncomingNotification(call, peerName) {
            if (notifiedCallId === call.id) return;
            notifiedCallId = call.id;
            if (!('Notification' in window) || Notification.permission !== 'granted') return;

            const icon = getIcon();
            const tag = 'mistudio-incoming-call';
            const title = `Llamada entrante · ${peerName}`;
            const body = role === 'admin'
                ? 'Un cliente te está llamando desde MiStudio. Toca para contestar.'
                : `${peerName} te está llamando. Toca para contestar.`;
            const basePath = window.APP?.basePath || '';
            const url = role === 'admin'
                ? `${basePath}/admin?incoming_call_id=${call.id}&auto_answer=1`
                : `${basePath}/?incoming_call_id=${call.id}&auto_answer=1`;
            const declineUrl = `${basePath}${ep(`/calls/${call.id}/end`)}`;

            if (navigator.serviceWorker?.controller) {
                navigator.serviceWorker.controller.postMessage({
                    type: 'SHOW_CALL_NOTIFICATION',
                    title, body, icon, badge: icon, tag, url, declineUrl, callId: call.id,
                });
                return;
            }
            if (swReg?.showNotification) {
                swReg.showNotification(title, {
                    body, icon, badge: icon, tag,
                    renotify: true, requireInteraction: true,
                    vibrate: [400, 180, 400, 180, 500],
                    data: { url, callId: call.id },
                }).catch(() => {});
                return;
            }
            try {
                const n = new Notification(title, { body, icon, tag });
                n.onclick = () => { window.focus(); emit({ minimized: false }); n.close(); };
            } catch (_) {}
        }

        function closeCallNotification(callId) {
            if (!callId) return;
            const tags = ['mistudio-incoming-call', `mistudio-call-${callId}`];
            tags.forEach((tag) => {
                if (navigator.serviceWorker?.controller) {
                    navigator.serviceWorker.controller.postMessage({ type: 'CLOSE_CALL_NOTIFICATION', tag });
                } else if (swReg?.getNotifications) {
                    swReg.getNotifications({ tag }).then((list) => list.forEach((n) => n.close())).catch(() => {});
                }
            });
        }

        // -------------------------------------------------------- Rutas API por rol
        function ep(path) {
            return role === 'admin' ? `/api/admin${path}` : `/api/public/me${path}`;
        }

        // -------------------------------------------------------- Ciclo de vida WebRTC
        async function requestMicrophone() {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                throw new Error('Las llamadas de voz requieren conexión segura (HTTPS). En tu dominio con SSL funcionarán al instante.');
            }
            try {
                return await navigator.mediaDevices.getUserMedia({
                    audio: {
                        echoCancellation: true,
                        noiseSuppression: true,
                        autoGainControl: true,
                    },
                    video: false,
                });
            } catch (err) {
                if (err?.name === 'NotAllowedError' || err?.name === 'PermissionDeniedError') {
                    throw new Error('Permite el acceso al micrófono en tu navegador para realizar la llamada.');
                }
                if (err?.name === 'NotFoundError') {
                    throw new Error('No se detectó ningún micrófono disponible en este dispositivo.');
                }
                throw new Error('No se pudo activar el micrófono para la llamada.');
            }
        }

        function buildPeerConnection(stream, servers) {
            const conn = new RTCPeerConnection({ iceServers: servers?.length ? servers : DEFAULT_ICE });
            stream.getTracks().forEach((track) => conn.addTrack(track, stream));

            conn.ontrack = (event) => {
                const audio = ensureAudioEl();
                const streamIn = (event.streams && event.streams[0]) || new MediaStream([event.track]);
                audio.srcObject = streamIn;
                applySpeakerRouting(state.speaker).catch(() => {});
                audio.play().catch(() => {});
            };

            conn.onicecandidate = (event) => {
                if (!event.candidate) return;
                const cand = event.candidate.toJSON ? event.candidate.toJSON() : {
                    candidate: event.candidate.candidate,
                    sdpMid: event.candidate.sdpMid,
                    sdpMLineIndex: event.candidate.sdpMLineIndex,
                };
                if (state.callId) {
                    Api.post(ep(`/calls/${state.callId}/ice`), { candidate: cand }).catch(() => {});
                } else {
                    pendingLocalCandidates.push(cand);
                }
            };

            conn.onconnectionstatechange = () => {
                if (!conn) return;
                if (conn.connectionState === 'connected') {
                    stopRingtone();
                    if (state.status !== 'active') {
                        startDurationTimer();
                        emit({ status: 'active' });
                    }
                } else if (conn.connectionState === 'failed') {
                    onNotify('Se perdió la conexión de audio de la llamada.', 'error');
                    hangup('ended');
                }
            };

            return conn;
        }

        function flushPendingLocalCandidates(callId) {
            if (!pendingLocalCandidates.length || !callId) return;
            const batch = [...pendingLocalCandidates];
            pendingLocalCandidates = [];
            Api.post(ep(`/calls/${callId}/ice`), { candidates: batch }).catch(() => {});
        }

        async function applyRemoteCandidates(list) {
            if (!pc || !remoteDescSet || !Array.isArray(list)) return;
            while (appliedRemoteCandidates < list.length) {
                const cand = list[appliedRemoteCandidates++];
                try {
                    await pc.addIceCandidate(new RTCIceCandidate(cand));
                } catch (_) {}
            }
        }

        function startDurationTimer() {
            if (durationTimer) return;
            const started = Date.now();
            durationTimer = setInterval(() => {
                emit({ durationSec: Math.floor((Date.now() - started) / 1000) });
            }, 1000);
        }

        function cleanup(notifyMessage = null) {
            const oldCallId = state.callId;
            stopRingtone();
            if (oldCallId) closeCallNotification(oldCallId);

            if (durationTimer) {
                clearInterval(durationTimer);
                durationTimer = null;
            }
            if (pc) {
                try { pc.onicecandidate = null; pc.ontrack = null; pc.onconnectionstatechange = null; pc.close(); } catch (_) {}
                pc = null;
            }
            if (localStream) {
                localStream.getTracks().forEach((t) => { try { t.stop(); } catch (_) {} });
                localStream = null;
            }
            if (remoteAudioEl) {
                remoteAudioEl.srcObject = null;
            }
            currentCall = null;
            appliedRemoteCandidates = 0;
            pendingLocalCandidates = [];
            remoteDescSet = false;

            emit({
                status: 'idle',
                callId: null,
                clientId: null,
                peerName: '',
                peerSubtitle: '',
                muted: false,
                speaker: false,
                durationSec: 0,
                minimized: false,
            });

            if (notifyMessage) onNotify(notifyMessage);
            scheduleNextPoll();
        }

        // -------------------------------------------------------- Acciones públicas
        async function startCall({ clientId = null, peerName = '', peerSubtitle = '' } = {}) {
            if (state.status !== 'idle') return;
            unlockAudio();

            try {
                localStream = await requestMicrophone();
                emit({
                    status: 'calling',
                    clientId,
                    peerName: peerName || (role === 'client' ? getStudioName() : 'Cliente'),
                    peerSubtitle: peerSubtitle || (role === 'client' ? 'Llamada en la app' : ''),
                    muted: false,
                    durationSec: 0,
                    minimized: false,
                });

                pc = buildPeerConnection(localStream, iceServers);
                const offer = await pc.createOffer({ offerToReceiveAudio: true });
                await pc.setLocalDescription(offer);

                const url = role === 'admin'
                    ? `/api/admin/clients/${clientId}/calls`
                    : '/api/public/me/calls';
                const { data } = await Api.post(url, { offer_sdp: offer.sdp });
                if (Array.isArray(data?.ice_servers) && data.ice_servers.length) {
                    iceServers = data.ice_servers;
                }
                currentCall = data.call;
                emit({ callId: currentCall.id, clientId: currentCall.client_id });
                flushPendingLocalCandidates(currentCall.id);
                startRingtone(false);
                scheduleNextPoll();
            } catch (error) {
                cleanup();
                onNotify(error?.message || 'No se pudo iniciar la llamada.', 'error');
            }
        }

        function normalizeSdp(sdp) {
            if (typeof sdp !== 'string') return '';
            const trimmed = sdp.trim();
            if (!trimmed) return '';
            return trimmed.replace(/\r\n|\r|\n/g, '\r\n') + '\r\n';
        }

        async function answerCall() {
            if (state.status !== 'incoming' || !currentCall) return;
            unlockAudio();
            stopRingtone();
            closeCallNotification(currentCall.id);

            try {
                emit({ status: 'connecting', minimized: false });
                localStream = await requestMicrophone();
                pc = buildPeerConnection(localStream, iceServers);

                await pc.setRemoteDescription(new RTCSessionDescription({ type: 'offer', sdp: normalizeSdp(currentCall.offer_sdp) }));
                remoteDescSet = true;

                const answer = await pc.createAnswer();
                await pc.setLocalDescription(answer);

                const { data } = await Api.post(ep(`/calls/${currentCall.id}/answer`), { answer_sdp: answer.sdp });
                currentCall = data.call;
                flushPendingLocalCandidates(currentCall.id);
                await applyRemoteCandidates(currentCall.caller_candidates || []);

                startDurationTimer();
                emit({ status: 'active' });
                scheduleNextPoll();
            } catch (error) {
                const cid = currentCall?.id;
                if (cid) Api.post(ep(`/calls/${cid}/end`), { reason: 'ended' }).catch(() => {});
                cleanup();
                onNotify(error?.message || 'No se pudo contestar la llamada.', 'error');
            }
        }

        async function rejectCall() {
            const cid = state.callId;
            cleanup('Llamada rechazada.');
            if (cid) {
                Api.post(ep(`/calls/${cid}/end`), { reason: 'rejected' }).catch(() => {});
            }
        }

        async function hangup(reason = 'ended') {
            const cid = state.callId;
            const wasActive = state.status === 'active' || state.status === 'connecting';
            cleanup(wasActive ? 'Llamada finalizada.' : 'Llamada cancelada.');
            if (cid) {
                Api.post(ep(`/calls/${cid}/end`), { reason }).catch(() => {});
            }
        }

        function toggleMute() {
            if (!localStream) return;
            const next = !state.muted;
            localStream.getAudioTracks().forEach((t) => { t.enabled = !next; });
            emit({ muted: next });
        }

        async function applySpeakerRouting(enable) {
            const audio = ensureAudioEl();
            try {
                audio.volume = enable ? 1.0 : 0.72;
            } catch (_) {}

            if (typeof audio.setSinkId === 'function' && navigator.mediaDevices?.enumerateDevices) {
                try {
                    const devices = await navigator.mediaDevices.enumerateDevices();
                    const outputs = devices.filter((d) => d.kind === 'audiooutput' && d.deviceId);
                    if (outputs.length > 0) {
                        let chosen = null;
                        if (enable) {
                            chosen = outputs.find((d) => /speaker|altavoz|hands-?free|external/i.test(d.label || ''))
                                || outputs.find((d) => d.deviceId !== 'communications' && !/earpiece|auricular|handset/i.test(d.label || ''))
                                || outputs.find((d) => d.deviceId === 'default')
                                || outputs[0];
                        } else {
                            chosen = outputs.find((d) => /earpiece|auricular|handset|communications/i.test(d.label || '') || d.deviceId === 'communications')
                                || outputs.find((d) => d.deviceId === 'default')
                                || outputs[0];
                        }
                        if (chosen?.deviceId) {
                            await audio.setSinkId(chosen.deviceId);
                        }
                    }
                } catch (_) {
                    // Navegadores móviles (Safari/iOS) ajustan salida mediante volumen/sistema
                }
            }
        }

        async function toggleSpeaker() {
            const next = !state.speaker;
            emit({ speaker: next });
            await applySpeakerRouting(next);
        }

        function setMinimized(val) {
            emit({ minimized: Boolean(val) });
        }

        // -------------------------------------------------------- Polling de señalización
        async function pollOnce() {
            if (!pollingActive || !isEnabled()) return;
            try {
                const params = state.callId ? { call_id: state.callId } : {};
                const { data } = await Api.get(ep('/calls/poll'), params);
                if (Array.isArray(data?.ice_servers) && data.ice_servers.length) {
                    iceServers = data.ice_servers;
                }

                const call = data?.call || null;
                if (!call) {
                    if (state.status !== 'idle') cleanup('La llamada finalizó.');
                    return;
                }

                // Caso 1: Estamos inactivos y llega una llamada entrante del otro extremo
                if (state.status === 'idle') {
                    if (call.status === 'ringing' && call.caller_type !== role) {
                        currentCall = call;
                        const peerName = role === 'admin' ? (call.client_name || 'Cliente') : getStudioName();
                        const peerSubtitle = role === 'admin'
                            ? (call.client_phone ? Fmt.phone(call.client_phone) : 'Cliente del portal')
                            : 'Llamada entrante del estudio';
                        emit({
                            status: 'incoming',
                            callId: call.id,
                            clientId: call.client_id,
                            peerName,
                            peerSubtitle,
                            muted: false,
                            durationSec: 0,
                            minimized: false,
                        });
                        if (pendingAutoAnswerCallId && Number(call.id) === Number(pendingAutoAnswerCallId)) {
                            pendingAutoAnswerCallId = null;
                            unlockAudio();
                            answerCall();
                            return;
                        }
                        startRingtone(true);
                        showIncomingNotification(call, peerName);
                    }
                    return;
                }

                // Ignora eventos de llamadas distintas si ya estamos atendiendo una
                if (state.callId && Number(call.id) !== Number(state.callId)) return;
                currentCall = call;

                // Caso 2: La llamada terminó/fue rechazada/expiró del otro lado
                if (['ended', 'rejected', 'missed'].includes(call.status)) {
                    const msg = call.status === 'rejected'
                        ? 'La llamada fue rechazada.'
                        : (call.status === 'missed' ? 'No hubo respuesta.' : 'La llamada finalizó.');
                    cleanup(msg);
                    return;
                }

                // Caso 3: Somos el llamante y el otro extremo contestó
                if (state.status === 'calling' && call.status === 'active' && call.answer_sdp && pc) {
                    stopRingtone();
                    if (!remoteDescSet) {
                        await pc.setRemoteDescription(new RTCSessionDescription({ type: 'answer', sdp: normalizeSdp(call.answer_sdp) }));
                        remoteDescSet = true;
                    }
                    await applyRemoteCandidates(call.callee_candidates || []);
                    startDurationTimer();
                    emit({ status: 'active' });
                    return;
                }

                // Caso 4: En llamada activa, aplica nuevos candidatos ICE remotos
                if ((state.status === 'active' || state.status === 'connecting') && pc && remoteDescSet) {
                    const remoteList = call.caller_type === role
                        ? (call.callee_candidates || [])
                        : (call.caller_candidates || []);
                    await applyRemoteCandidates(remoteList);
                }
            } catch (_) {
                // Silencioso en polling
            }
        }

        function nextIntervalMs() {
            if (state.status === 'calling' || state.status === 'incoming' || state.status === 'connecting') return 1000;
            if (state.status === 'active') return 2000;
            return role === 'admin' ? 3000 : 4000;
        }

        function scheduleNextPoll() {
            if (pollTimer) clearTimeout(pollTimer);
            if (!pollingActive) return;
            pollTimer = setTimeout(async () => {
                if (!document.hidden || state.status !== 'idle') {
                    await pollOnce();
                }
                scheduleNextPoll();
            }, nextIntervalMs());
        }

        function startPolling() {
            if (pollingActive) return;
            pollingActive = true;
            pollOnce().finally(() => scheduleNextPoll());
        }

        function stopPolling() {
            pollingActive = false;
            if (pollTimer) {
                clearTimeout(pollTimer);
                pollTimer = null;
            }
            if (state.status !== 'idle') cleanup();
        }

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && pollingActive) pollOnce();
        });

        window.addEventListener('pagehide', () => {
            if (state.callId && ['calling', 'incoming', 'connecting', 'active'].includes(state.status)) {
                try {
                    const base = window.APP?.basePath || '';
                    const qs = window.APP?.tenantQuery || '';
                    const url = `${base}${ep(`/calls/${state.callId}/end`)}${qs}`;
                    fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                        body: JSON.stringify({ reason: 'ended' }),
                        keepalive: true,
                    });
                } catch (_) {}
            }
        });

        return {
            startPolling,
            stopPolling,
            startCall,
            answerCall,
            rejectCall,
            hangup,
            toggleMute,
            toggleSpeaker,
            setMinimized,
            getState: () => ({ ...state }),
        };
    }

    return { create, formatDuration };
})();
