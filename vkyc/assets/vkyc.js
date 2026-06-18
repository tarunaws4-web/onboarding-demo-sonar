/* ============================================================================
   VKYC WebRTC engine — STUN + PHP polling signaling + recording + capture.
   No Node / WebSocket. Local/LAN works on STUN; add TURN later for prod.
   ============================================================================ */
(function () {
  const STUN = [{ urls: 'stun:stun.l.google.com:19302' }, { urls: 'stun:stun1.l.google.com:19302' }];
  /* To add TURN later (cross-network), push e.g.:
     STUN.push({ urls:'turn:YOURHOST:3478', username:'user', credential:'pass' }); */

  window.startVKYC = function (opts) {
    // opts: { room, role:'agent'|'merchant', isInitiator:bool, localVideo, remoteVideo, onState }
    const room = opts.room, role = opts.role, isInitiator = !!opts.isInitiator;
    const onState = opts.onState || function () {};
    const onChat = opts.onChat || function () {};
    let pc = null, localStream = null, remoteStream = null;
    let lastSig = 0, pollT = null, statusT = null, madeOffer = false, ended = false;
    let recorder = null, recChunks = [], audioCtx = null;

    function api(action, data) {
      const fd = new FormData(); fd.append('room', room); fd.append('action', action);
      if (data) Object.keys(data).forEach(k => fd.append(k, data[k]));
      return fetch('signal.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(r => r.json());
    }
    function sendSig(type, payload) { return api('send', { type: type, payload: JSON.stringify(payload || '') }); }

    async function init() {
      onState('init');
      try {
        localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
      } catch (e) { onState('error', 'Camera/mic blocked: ' + e.message); return; }
      if (opts.localVideo) { opts.localVideo.srcObject = localStream; opts.localVideo.muted = true; opts.localVideo.play().catch(()=>{}); }

      pc = new RTCPeerConnection({ iceServers: STUN });
      localStream.getTracks().forEach(t => pc.addTrack(t, localStream));

      pc.onicecandidate = e => { if (e.candidate) sendSig('ice', e.candidate); };
      pc.ontrack = e => {
        remoteStream = e.streams[0];
        if (opts.remoteVideo) { opts.remoteVideo.srcObject = remoteStream; opts.remoteVideo.play().catch(()=>{}); }
        onState('connected');
      };
      pc.onconnectionstatechange = () => {
        if (['disconnected','failed','closed'].includes(pc.connectionState) && !ended) onState('dropped');
      };

      onState('waiting');
      /* prime: skip any signals that already exist (stale offer/ice/bye from a
         previous page load or an earlier ended session) so they aren't replayed
         and don't falsely end/disturb this fresh connection. */
      fetch('signal.php?action=poll&room=' + encodeURIComponent(room) + '&after=0', { credentials: 'same-origin' })
        .then(r => r.json()).then(d => { if (d && d.signals) d.signals.forEach(s => { if (s.id > lastSig) lastSig = s.id; }); })
        .catch(() => {}).finally(() => { startPolling(); if (isInitiator) setTimeout(makeOffer, 500); });
    }

    async function makeOffer() {
      if (madeOffer || !pc) return; madeOffer = true;
      const offer = await pc.createOffer(); await pc.setLocalDescription(offer);
      sendSig('offer', offer);
    }

    async function handleSignal(s) {
      let data = null; try { data = s.payload ? JSON.parse(s.payload) : null; } catch (e) { data = s.payload; }
      if (s.type === 'offer') {
        await pc.setRemoteDescription(new RTCSessionDescription(data));
        const ans = await pc.createAnswer(); await pc.setLocalDescription(ans);
        sendSig('answer', ans);
      } else if (s.type === 'answer') {
        if (!pc.currentRemoteDescription) await pc.setRemoteDescription(new RTCSessionDescription(data));
      } else if (s.type === 'ice') {
        try { await pc.addIceCandidate(new RTCIceCandidate(data)); } catch (e) {}
      } else if (s.type === 'chat') {
        onChat({ text: (data && data.text) || '', mine: false });
      } else if (s.type === 'bye') {
        onState('ended', (typeof data === 'string' ? data : '')); cleanup();
      }
    }
    function sendChat(text) {
      text = (text || '').trim(); if (!text) return;
      sendSig('chat', { text: text }); onChat({ text: text, mine: true });
    }

    function startPolling() {
      pollT = setInterval(() => {
        fetch('signal.php?action=poll&room=' + encodeURIComponent(room) + '&after=' + lastSig, { credentials: 'same-origin' })
          .then(r => r.json()).then(d => {
            if (!d || !d.ok) return;
            (d.signals || []).forEach(s => { if (s.id > lastSig) lastSig = s.id; handleSignal(s); });
          }).catch(()=>{});
      }, 1200);
    }

    /* ---- recording (records remote video + both voices) ---- */
    function startRecording() {
      if (recorder || !remoteStream) return false;
      try {
        audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        const dest = audioCtx.createMediaStreamDestination();
        const ra = remoteStream.getAudioTracks();
        if (ra.length) audioCtx.createMediaStreamSource(new MediaStream([ra[0]])).connect(dest);
        if (localStream && localStream.getAudioTracks().length)
          audioCtx.createMediaStreamSource(new MediaStream([localStream.getAudioTracks()[0]])).connect(dest);
        const mixed = new MediaStream();
        if (remoteStream.getVideoTracks().length) mixed.addTrack(remoteStream.getVideoTracks()[0]);
        if (dest.stream.getAudioTracks().length) mixed.addTrack(dest.stream.getAudioTracks()[0]);
        recChunks = [];
        recorder = new MediaRecorder(mixed, { mimeType: 'video/webm' });
        recorder.ondataavailable = e => { if (e.data && e.data.size) recChunks.push(e.data); };
        recorder.start(1000);
        return true;
      } catch (e) { recorder = null; return false; }
    }
    function stopRecording() {
      return new Promise(resolve => {
        if (!recorder) return resolve(null);
        recorder.onstop = () => {
          const blob = new Blob(recChunks, { type: 'video/webm' });
          recorder = null; if (audioCtx) { audioCtx.close(); audioCtx = null; }
          resolve(blob);
        };
        recorder.stop();
      });
    }

    /* ---- screenshot of the remote (merchant) video ---- */
    function capture() {
      const v = opts.remoteVideo;
      if (!v || !v.videoWidth) return null;
      const c = document.createElement('canvas');
      c.width = v.videoWidth; c.height = v.videoHeight;
      c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
      return c.toDataURL('image/png');
    }

    function toggleCam(on) { if (localStream) localStream.getVideoTracks().forEach(t => t.enabled = on); }
    function toggleMic(on) { if (localStream) localStream.getAudioTracks().forEach(t => t.enabled = on); }

    function cleanup() {
      ended = true;
      if (pollT) clearInterval(pollT);
      if (statusT) clearInterval(statusT);
      try { if (recorder) recorder.stop(); } catch (e) {}
      if (localStream) localStream.getTracks().forEach(t => t.stop());
      if (pc) { try { pc.close(); } catch (e) {} }
    }
    function hangup() { sendSig('bye', ''); cleanup(); onState('ended'); }

    init();
    return { capture, startRecording, stopRecording, toggleCam, toggleMic, sendChat, hangup, cleanup };
  };
})();
