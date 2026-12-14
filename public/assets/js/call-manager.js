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
        let audioCtx = null;
        let swReg = null;
        let notifiedCallId = null;

        // Desbloquea AudioContext en el primer toque/clic del usuario
        const unlockAudio = () => {
            try {
                const Ctx = window.AudioContext || window.webkitAudioContext;
                if (!Ctx) return;
                if (!audioCtx) audioCtx = new Ctx();
                if (audioCtx.state === 'suspended') audioCtx.resume().catch(() => {});
            } catch (_) {}
        };
        window.addEventListener('pointerdown', unlockAudio, { passive: true });
        window.addEventListener('keydown', unlockAudio, { passive: true });

        // Registra SW para alertas nativas (también en /admin)
        if ('serviceWorker' in navigator && window.isSecureContext) {
            navigator.serviceWorker.register((window.APP?.basePath || '') + '/sw.js', { scope: (window.APP?.basePath || '') + '/' })
                .then((r) => { swReg = r; })
                .catch(() => {});
            navigator.serviceWorker.addEventListener('message', (ev) => {
                if (ev.data?.type === 'FOCUS_CALL') {
                    emit({ minimized: false });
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

        function startRingtone(incoming) {
            stopRingtone();
            const pulse = () => {
                if (incoming) {
                    playToneBurst([523.25, 659.25], 0.36, 0.12);
                    setTimeout(() => {
                        if (state.status === 'incoming') playToneBurst([587.33, 783.99], 0.36, 0.12);
                    }, 420);
                    try {
                        if (navigator.vibrate) navigator.vibrate([380, 140, 380]);
                    } catch (_) {}
                } else {
                    playToneBurst([440, 480], 0.75, 0.05);
                }
            };
            pulse();
            ringTimer = setInterval(pulse, incoming ? 2600 : 3200);
        }

        function stopRingtone() {
            if (ringTimer) {
                clearInterval(ringTimer);
                ringTimer = null;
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
            const tag = `mistudio-call-${call.id}`;
            const title = `Llamada entrante · ${peerName}`;
            const body = role === 'admin'
                ? 'Un cliente te está llamando desde MiStudio. Toca para contestar.'
                : `${peerName} te está llamando. Toca para contestar.`;
            const url = window.location.href;

            if (navigator.serviceWorker?.controller) {
                navigator.serviceWorker.controller.postMessage({
                    type: 'SHOW_CALL_NOTIFICATION',
                    title, body, icon, badge: icon, tag, url, callId: call.id,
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
            const tag = `mistudio-call-${callId}`;
            if (navigator.serviceWorker?.controller) {
                navigator.serviceWorker.controller.postMessage({ type: 'CLOSE_CALL_NOTIFICATION', tag });
            } else if (swReg?.getNotifications) {
                swReg.getNotifications({ tag }).then((list) => list.forEach((n) => n.close())).catch(() => {});
            }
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
