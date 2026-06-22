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
    let lastSig = 0, pollT = null, statusT = null, madeOffer = false, ended = false, connWatch = null;
    let recorder = null, recChunks = [], audioCtx = null;
    let everConnected = false;             // true once media has flowed
    const PEER_GONE_SECONDS = 22;          // peer not seen this long → treated as closed tab

    function api(action, data) {
      const fd = new FormData(); fd.append('room', room); fd.append('action', action);
      if (data) Object.keys(data).forEach(k => fd.append(k, data[k]));
      return fetch('signal.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(r => r.json());
    }
    function sendSig(type, payload) { return api('send', { type: type, payload: JSON.stringify(payload || '') }); }

    /* (re)build the peer connection. Called on init and on recovery so a
       page refresh / transient network drop can reconnect instead of ending. */
    function createPeer() {
      if (pc) { try { pc.close(); } catch (e) {} }
      pc = new RTCPeerConnection({ iceServers: STUN });
      localStream.getTracks().forEach(t => pc.addTrack(t, localStream));
      pc.onicecandidate = e => { if (e.candidate) sendSig('ice', e.candidate); };
      pc.ontrack = e => {
        remoteStream = e.streams[0];
        if (opts.remoteVideo) { opts.remoteVideo.srcObject = remoteStream; opts.remoteVideo.play().catch(()=>{}); }
        everConnected = true;
        onState('connected');
      };
      pc.onconnectionstatechange = () => {
        if (ended || !pc) return;
        var st = pc.connectionState;
        if (st === 'connected') { onState('connected'); }
        else if (st === 'disconnected') { onState('reconnecting'); }   /* transient — ICE may recover */
        else if (st === 'failed') {
          /* don't end — try to recover. Initiator re-offers with an ICE restart;
             the answerer just waits for that fresh offer. */
          onState('reconnecting');
          if (isInitiator) { madeOffer = false; setTimeout(function(){ makeOffer(true); }, 600); }
        }
        /* NOTE: a real end only happens via an explicit 'bye' (End button). */
      };
    }

    async function init() {
      onState('init');
      try {
        localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
      } catch (e) { onState('error', 'Camera/mic blocked: ' + e.message); return; }
      if (opts.localVideo) { opts.localVideo.srcObject = localStream; opts.localVideo.muted = true; opts.localVideo.play().catch(()=>{}); }

      createPeer();

      onState('waiting');
      /* prime: skip any signals that already exist (stale offer/ice/bye from a
         previous page load or an earlier ended session) so they aren't replayed
         and don't falsely end/disturb this fresh connection. */
      fetch('signal.php?action=poll&room=' + encodeURIComponent(room) + '&after=0', { credentials: 'same-origin' })
        .then(r => r.json()).then(d => { if (d && d.signals) d.signals.forEach(s => { if (s.id > lastSig) lastSig = s.id; }); })
        .catch(() => {}).finally(() => { startPolling(); if (isInitiator) { setTimeout(makeOffer, 500); startConnectWatch(); } });
    }

    async function makeOffer(restart) {
      if (!pc) return;
      if (madeOffer && !restart) return;
      madeOffer = true;
      try {
        const offer = await pc.createOffer(restart ? { iceRestart: true } : {});
        await pc.setLocalDescription(offer);
        sendSig('offer', offer);
      } catch (e) {}
    }

    /* Initiator watchdog: keep (re)sending the offer until connected. Recovers a
       first offer that the answerer missed/skipped (e.g. it arrived during the
       answerer's priming window) — the classic "both stuck waiting" bug. */
    function startConnectWatch() {
      if (connWatch) clearInterval(connWatch);
      var tries = 0;
      connWatch = setInterval(function () {
        if (ended || !pc) { clearInterval(connWatch); connWatch = null; return; }
        if (pc.connectionState === 'connected') { clearInterval(connWatch); connWatch = null; return; }
        if (++tries > 10) { clearInterval(connWatch); connWatch = null; return; }
        madeOffer = false; makeOffer();   /* re-send a fresh offer */
      }, 3000);
    }

    async function handleSignal(s) {
      let data = null; try { data = s.payload ? JSON.parse(s.payload) : null; } catch (e) { data = s.payload; }
      if (s.type === 'offer') {
        /* a fresh offer can arrive because the other side reloaded / reconnected.
           Renegotiate on the current pc; rebuild it only if that fails. */
        try {
          if (!pc || pc.connectionState === 'closed') createPeer();
          await pc.setRemoteDescription(new RTCSessionDescription(data));
          const ans = await pc.createAnswer(); await pc.setLocalDescription(ans);
          sendSig('answer', ans);
        } catch (e) {
          try { createPeer(); await pc.setRemoteDescription(new RTCSessionDescription(data)); const a2 = await pc.createAnswer(); await pc.setLocalDescription(a2); sendSig('answer', a2); } catch (e2) {}
        }
      } else if (s.type === 'answer') {
        try { if (pc && pc.signalingState === 'have-local-offer') await pc.setRemoteDescription(new RTCSessionDescription(data)); } catch (e) {}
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
            /* authoritative end: if the session is ended/declined in the DB (e.g. the
               agent pressed End), end immediately — don't depend on the 'bye' signal
               or get stuck in the reconnecting state. */
            if (!ended && (d.status === 'ended' || d.status === 'declined')) { onState('ended', 'session-ended'); cleanup(); return; }
            (d.signals || []).forEach(s => { if (s.id > lastSig) lastSig = s.id; handleSignal(s); });
            /* peer presence: if the OTHER side hasn't polled for a while it has
               CLOSED the tab (a refresh resumes polling within seconds) → end. */
            if (everConnected && !ended && d.peer_age != null && d.peer_age > PEER_GONE_SECONDS) {
              onState('ended', 'peer-left'); cleanup();
            }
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
        if (!recorder) {
          /* recorder already torn down (e.g. cleanup) — salvage whatever was buffered */
          if (recChunks && recChunks.length) { const b = new Blob(recChunks, { type: 'video/webm' }); return resolve(b); }
          return resolve(null);
        }
        var done = false;
        var finish = () => { if (done) return; done = true;
          const blob = new Blob(recChunks, { type: 'video/webm' });
          recorder = null; if (audioCtx) { try { audioCtx.close(); } catch (e) {} audioCtx = null; }
          resolve(blob);
        };
        recorder.onstop = finish;
        if (recorder.state === 'inactive') { finish(); return; }   /* already stopped → build now */
        try { recorder.stop(); } catch (e) { finish(); }            /* never reject — always return a blob */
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

    /* ---- camera flip (front ⇄ back) — mainly for merchant on a phone ---- */
    let curFacing = 'user';
    async function switchCamera() {
      if (!pc || !localStream) return false;
      const want = (curFacing === 'user') ? 'environment' : 'user';
      try {
        const ns = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: want } }, audio: false });
        const nt = ns.getVideoTracks()[0];
        if (!nt) return false;
        const old = localStream.getVideoTracks()[0];
        const wasOn = old ? old.enabled : true;
        nt.enabled = wasOn;
        const sender = pc.getSenders().find(s => s.track && s.track.kind === 'video');
        if (sender) { try { await sender.replaceTrack(nt); } catch (e) {} }
        if (old) { try { old.stop(); } catch (e) {} localStream.removeTrack(old); }
        localStream.addTrack(nt);
        if (opts.localVideo) { opts.localVideo.srcObject = localStream; opts.localVideo.play().catch(() => {}); }
        curFacing = want;
        return curFacing;
      } catch (e) { return false; }
    }

    function cleanup() {
      ended = true;
      if (pollT) clearInterval(pollT);
      if (statusT) clearInterval(statusT);
      if (connWatch) { clearInterval(connWatch); connWatch = null; }
      try { if (recorder) recorder.stop(); } catch (e) {}
      if (localStream) localStream.getTracks().forEach(t => t.stop());
      if (pc) { try { pc.close(); } catch (e) {} }
    }
    function hangup() { sendSig('bye', ''); cleanup(); onState('ended'); }

    init();
    return { capture, startRecording, stopRecording, toggleCam, toggleMic, switchCamera, sendChat, hangup, cleanup };
  };
})();
