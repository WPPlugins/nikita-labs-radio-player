/*!
 * Nikita Labs Radio Player Lite v1.0.0
 * Shadow DOM Web Component — GPLv2 or later
 * https://nikita-labs.com
 */
(function () {
  'use strict';

  const DEFAULT_CONFIG = {
    station: 'MY RADIO',
    slogan: 'Live Hi-Fi Radio 24/7',
    logoUrl: '',
    accent: '#ffaa00',
    initialVolume: 85,
    maxWidth: '700px',
    showCredit: false,
    streams: [{ label: 'LIVE', scale: '192', url: '' }],
    metadata: { provider: 'none', url: '', mount: '', pollSec: 15, corsProxy: '' }
  };

  function hexToRgb(hex) {
    const clean = (hex || '#ffaa00').replace('#', '').trim();
    const full = clean.length === 3 ? clean.split('').map(c => c + c).join('') : clean;
    const n = parseInt(full, 16);
    if (isNaN(n)) return '255, 170, 0';
    return `${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}`;
  }

  function splitArtistTitle(raw) {
    if (!raw || typeof raw !== 'string') return { artist: '', title: '' };
    const idx = raw.indexOf(' - ');
    if (idx > 0) return { artist: raw.slice(0, idx).trim(), title: raw.slice(idx + 3).trim() };
    return { artist: '', title: raw.trim() };
  }

  class NikitaLabsPlayerLite extends HTMLElement {
    constructor() {
      super();
      this.attachShadow({ mode: 'open' });
      this._cfg = JSON.parse(JSON.stringify(DEFAULT_CONFIG));
      this._isPlaying = false;
      this._volume = 0.85;
      this._knobAngle = -135 + 0.85 * 270;
      this._pollTimer = null;
      this._sse = null;
      this._audioCtx = null;
      this._analyser = null;
      this._source = null;
      this._rafId = null;
      this._lastTrackKey = '';
      this._lastTrack = null;
      this._audioEl = document.createElement('audio');
      this._audioEl.crossOrigin = 'anonymous';
      this._audioEl.volume = this._volume;
    }

    static get observedAttributes() { return ['config']; }

    attributeChangedCallback(name, _oldVal, newVal) {
      if (name === 'config' && newVal) {
        try { this.config = JSON.parse(newVal); } catch (_) {}
      }
    }

    set config(next) {
      this._cfg = {
        ...DEFAULT_CONFIG,
        ...next,
        metadata: { ...DEFAULT_CONFIG.metadata, ...(next && next.metadata ? next.metadata : {}) },
        streams: Array.isArray(next && next.streams) && next.streams.length ? [next.streams[0]] : DEFAULT_CONFIG.streams
      };
      if (typeof this._cfg.initialVolume === 'number') {
        const v = Math.max(0, Math.min(1, this._cfg.initialVolume / 100));
        this._volume = v;
        this._knobAngle = -135 + v * 270;
        this._audioEl.volume = v;
      }
      this._render();
      this._startMetadata();
    }

    connectedCallback() {
      if (this.hasAttribute('config')) {
        try { this.config = JSON.parse(this.getAttribute('config')); return; } catch (_) {}
      }
      this._render();
      this._startMetadata();
    }

    disconnectedCallback() {
      this._stopMetadata();
      if (this._rafId) cancelAnimationFrame(this._rafId);
    }

    _formatMarquee(t) {
      if (t && (t.title || t.artist)) {
        return [t.artist, t.title].filter(Boolean).join(' · ') || this._cfg.station;
      }
      return [this._cfg.station, this._cfg.slogan].filter(Boolean).join(' · ');
    }

    _render() {
      const cfg = this._cfg;
      const rgb = hexToRgb(cfg.accent);
      const stream = cfg.streams[0];
      const maxW = (cfg.maxWidth || '700px').replace(/[^0-9a-zA-Z.%]/g, '') || '700px';
      const brandHtml = cfg.logoUrl
        ? `<img src="${cfg.logoUrl.replace(/"/g, '&quot;')}" alt="${cfg.station.replace(/"/g, '&quot;')}" />`
        : `<span class="brand-text">${cfg.station.replace(/</g, '&lt;')}</span>`;

      this.shadowRoot.innerHTML = `
      <style>
        :host{--accent:${cfg.accent};--accent-rgb:${rgb};display:block;width:100%;max-width:${maxW};margin:0 auto;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;user-select:none;}
        *{box-sizing:border-box;}
        .receiver{width:100%;background:linear-gradient(145deg,#222,#111);border-radius:12px;padding:22px;box-shadow:0 22px 44px rgba(0,0,0,.75),inset 0 2px 3px rgba(255,255,255,.12);border:1px solid #0a0a0a;color:#ccc;position:relative;}
        .header{display:flex;justify-content:center;align-items:center;margin-bottom:14px;padding-bottom:10px;border-bottom:2px groove #222;min-height:40px;}
        .header img{display:block;max-height:44px;max-width:240px;object-fit:contain;}
        .brand-text{font-family:system-ui,-apple-system,sans-serif;font-size:1.35rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#f4f6f8;}
        .tuner{position:relative;background:#050608;border-radius:6px;box-shadow:inset 0 0 22px #000;border:3px solid #333;border-bottom-color:#555;border-right-color:#555;margin-bottom:20px;overflow:hidden;height:164px;}
        .backlight{position:absolute;inset:0;background:radial-gradient(circle,rgba(var(--accent-rgb),.12) 0%,transparent 85%);pointer-events:none;z-index:1;}
        canvas.viz{position:absolute;inset:0;width:100%;height:100%;z-index:2;opacity:.65;pointer-events:none;}
        .np-zone{position:absolute;top:0;left:0;right:0;height:106px;z-index:5;display:flex;align-items:center;padding:8px 14px 0;gap:12px;}
        .np-info{flex:1;min-width:0;display:flex;flex-direction:column;gap:3px;}
        .np-status{font-size:.62rem;color:var(--accent);letter-spacing:2px;text-transform:uppercase;text-shadow:0 1px 4px rgba(0,0,0,.95);}
        .np-title{font-family:system-ui,-apple-system,sans-serif;font-size:1.05rem;font-weight:700;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-shadow:0 1px 4px rgba(0,0,0,.95);}
        .np-artist{font-family:system-ui,-apple-system,sans-serif;font-size:.86rem;font-weight:600;color:#fff;opacity:.92;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-shadow:0 1px 4px rgba(0,0,0,.95);}
        .on-air{display:flex;flex-direction:column;align-items:center;gap:5px;flex-shrink:0;}
        .led-dot{width:10px;height:10px;border-radius:50%;background:#330000;transition:all .3s;}
        .led-dot.active{background:#ff2200;box-shadow:0 0 8px #ff2200,0 0 16px rgba(255,34,0,.55);}
        .led-lbl{font-size:.52rem;color:#555;letter-spacing:1px;}
        .led-lbl.active{color:#ff4422;}
        .divider{position:absolute;top:106px;left:10px;right:10px;height:1px;background:linear-gradient(to right,transparent,#333,transparent);z-index:6;}
        .scale{position:absolute;top:112px;left:0;right:0;text-align:center;color:#fff;font-size:.68rem;font-weight:700;letter-spacing:1px;z-index:5;}
        .needle{position:absolute;top:128px;bottom:22px;left:50%;width:3px;background:#ff2200;transform:translateX(-50%);box-shadow:0 0 8px #ff2200;z-index:10;}
        .marquee-wrap{position:absolute;bottom:5px;left:10px;right:10px;height:18px;overflow:hidden;white-space:nowrap;z-index:6;}
        .marquee{display:inline-block;padding-left:100%;animation:nlMarq 28s linear infinite;font-size:.72rem;color:var(--accent);text-shadow:0 1px 4px rgba(0,0,0,.95);}
        @keyframes nlMarq{0%{transform:translate(0,0);}100%{transform:translate(-100%,0);}}
        .deck{display:flex;justify-content:space-between;align-items:center;gap:18px;flex-wrap:wrap;}
        .sec-lbl{font-size:.6rem;color:#66707a;margin-bottom:5px;text-transform:uppercase;letter-spacing:1px;}
        .slogan{font-family:system-ui,-apple-system,sans-serif;font-style:italic;font-size:.8rem;color:#7f8c96;border-left:2px solid #2a2f35;padding-left:10px;}
        .credit{margin-top:8px;font-size:.62rem;color:#66707a;}
        .credit a{color:#9ba6ae;text-decoration:none;}
        .credit a:hover{color:var(--accent);}
        .ctrl{display:flex;gap:22px;align-items:center;}
        .col{display:flex;flex-direction:column;align-items:center;}
        .knob{width:66px;height:66px;border-radius:50%;background:conic-gradient(#24282d,#111,#383e45,#111,#24282d);box-shadow:0 8px 16px rgba(0,0,0,.65);position:relative;cursor:grab;border:3px solid #0b0d0f;transform:rotate(${this._knobAngle}deg);}
        .knob::after{content:'';position:absolute;top:6px;left:50%;width:4px;height:12px;background:#fff;transform:translateX(-50%);border-radius:2px;}
        .sw-wrap{display:flex;align-items:center;gap:8px;background:rgba(0,0,0,.28);padding:5px 10px;border-radius:20px;border:1px solid #333;}
        .sw-lbl{font-size:.62rem;color:#777;font-weight:700;}
        .play-sw{width:54px;height:28px;background:#3a1010;border-radius:14px;position:relative;cursor:pointer;border:2px solid #222;transition:background .25s;}
        .play-sw::after{content:'';position:absolute;top:2px;left:3px;width:20px;height:20px;border-radius:50%;background:linear-gradient(to bottom,#ececec,#999);transition:transform .25s;}
        .play-sw.on{background:#125a24;box-shadow:0 0 12px rgba(0,255,100,.25);}
        .play-sw.on::after{transform:translateX(24px);}
      </style>
      <div class="receiver">
        <div class="header">${brandHtml}</div>
        <div class="tuner">
          <div class="backlight"></div>
          <canvas class="viz" id="viz"></canvas>
          <div class="np-zone">
            <div class="np-info">
              <div class="np-status" id="status">${this._isPlaying ? '● ON AIR · ' + stream.label : '● STANDBY'}</div>
              <div class="np-title" id="title">${(this._lastTrack && this._lastTrack.title ? this._lastTrack.title : cfg.station).replace(/</g, '&lt;')}</div>
              <div class="np-artist" id="artist">${(this._lastTrack && this._lastTrack.artist ? this._lastTrack.artist : cfg.slogan).replace(/</g, '&lt;')}</div>
            </div>
            <div class="on-air">
              <div class="led-dot ${this._isPlaying ? 'active' : ''}" id="led"></div>
              <div class="led-lbl ${this._isPlaying ? 'active' : ''}" id="led-lbl">ON AIR</div>
            </div>
          </div>
          <div class="divider"></div>
          <div class="scale">${(stream.scale || stream.label || 'LIVE').replace(/</g, '&lt;')}</div>
          <div class="needle"></div>
          <div class="marquee-wrap"><div class="marquee" id="marquee">${this._formatMarquee(this._lastTrack).replace(/</g, '&lt;')}</div></div>
        </div>
        <div class="deck">
          <div>
            <div class="slogan">${cfg.slogan.replace(/</g, '&lt;')}</div>
            ${cfg.showCredit ? '<div class="credit"><a href="https://nikita-labs.com" target="_blank" rel="noopener noreferrer">Powered by Nikita Labs</a></div>' : ''}
          </div>
          <div class="ctrl">
            <div class="col">
              <div class="sec-lbl">GAIN</div>
              <div class="knob" id="knob" title="Drag or scroll to adjust volume"></div>
            </div>
            <div class="col">
              <div class="sec-lbl">POWER</div>
              <div class="sw-wrap">
                <span class="sw-lbl">OFF</span>
                <div class="play-sw ${this._isPlaying ? 'on' : ''}" id="pwr" role="button" tabindex="0" aria-label="Power On/Off"></div>
                <span class="sw-lbl">ON</span>
              </div>
            </div>
          </div>
        </div>
      </div>`;

      const root = this.shadowRoot;
      root.getElementById('pwr').addEventListener('click', () => this.togglePlay());
      const knob = root.getElementById('knob');
      let drag = false, sy = 0, sv = this._volume;
      knob.addEventListener('mousedown', (e) => { drag = true; sy = e.clientY; sv = this._volume; });
      window.addEventListener('mousemove', (e) => {
        if (!drag) return;
        this._setVolume(Math.max(0, Math.min(1, sv + (sy - e.clientY) / 140)));
      });
      window.addEventListener('mouseup', () => { drag = false; });
      knob.addEventListener('wheel', (e) => {
        e.preventDefault();
        this._setVolume(Math.max(0, Math.min(1, this._volume + (e.deltaY < 0 ? 0.05 : -0.05))));
      }, { passive: false });
    }

    _setVolume(v) {
      this._volume = v;
      this._knobAngle = -135 + v * 270;
      this._audioEl.volume = v;
      const knob = this.shadowRoot.getElementById('knob');
      if (knob) knob.style.transform = `rotate(${this._knobAngle}deg)`;
    }

    togglePlay() {
      if (this._isPlaying) this.stop();
      else this.play();
    }

    play() {
      const s = this._cfg.streams[0];
      if (!s || !s.url) return;
      this._setStatus('● CONNECTING...');
      this._audioEl.crossOrigin = 'anonymous';
      this._audioEl.src = s.url;
      this._audioEl.volume = this._volume;
      this._audioEl.play().then(() => {
        this._isPlaying = true;
        this._updateLiveUI(true, s);
        this._initViz();
        this._startMetadata();
      }).catch(() => {
        this._audioEl.removeAttribute('crossorigin');
        this._audioEl.src = s.url;
        this._audioEl.play().then(() => {
          this._isPlaying = true;
          this._updateLiveUI(true, s);
          this._startMetadata();
        }).catch(() => this._setStatus('● STREAM ERROR'));
      });
    }

    stop() {
      this._isPlaying = false;
      this._audioEl.pause();
      this._audioEl.src = '';
      this._updateLiveUI(false);
    }

    _setStatus(txt) {
      const el = this.shadowRoot.getElementById('status');
      if (el) el.textContent = txt;
    }

    _updateLiveUI(live, s) {
      const root = this.shadowRoot;
      root.getElementById('pwr')?.classList.toggle('on', live);
      root.getElementById('led')?.classList.toggle('active', live);
      root.getElementById('led-lbl')?.classList.toggle('active', live);
      this._setStatus(live ? `● ON AIR · ${s ? s.label : ''}` : '● STANDBY');
      const m = root.getElementById('marquee');
      if (m) m.textContent = this._formatMarquee(this._lastTrack);
    }

    _initViz() {
      if (this._audioCtx || !this._audioEl.hasAttribute('crossorigin')) return;
      try {
        const AC = window.AudioContext || window.webkitAudioContext;
        this._audioCtx = new AC();
        this._analyser = this._audioCtx.createAnalyser();
        this._source = this._audioCtx.createMediaElementSource(this._audioEl);
        this._source.connect(this._analyser);
        this._analyser.connect(this._audioCtx.destination);
        this._analyser.fftSize = 256;
        this._drawViz();
      } catch (_) {}
    }

    _drawViz() {
      if (this._rafId) return;
      const draw = () => {
        this._rafId = requestAnimationFrame(draw);
        const canvas = this.shadowRoot.getElementById('viz');
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        if (canvas.width !== canvas.clientWidth) { canvas.width = canvas.clientWidth; canvas.height = canvas.clientHeight; }
        if (!this._isPlaying || !this._analyser) { ctx.clearRect(0, 0, canvas.width, canvas.height); return; }
        const rgb = hexToRgb(this._cfg.accent);
        const W = canvas.width, H = canvas.height;
        ctx.fillStyle = 'rgba(5,6,8,0.32)';
        ctx.fillRect(0, 0, W, H);
        const data = new Uint8Array(this._analyser.frequencyBinCount);
        this._analyser.getByteTimeDomainData(data);
        ctx.lineWidth = 2;
        ctx.strokeStyle = `rgba(${rgb},0.85)`;
        ctx.beginPath();
        const slice = W / data.length;
        for (let i = 0; i < data.length; i++) {
          const y = (data[i] / 128.0) * (H / 2);
          if (i === 0) ctx.moveTo(0, y); else ctx.lineTo(i * slice, y);
        }
        ctx.stroke();
      };
      draw();
    }

    _stopMetadata() {
      if (this._pollTimer) { clearInterval(this._pollTimer); this._pollTimer = null; }
      if (this._sse) { this._sse.close(); this._sse = null; }
    }

    _startMetadata() {
      this._stopMetadata();
      const m = this._cfg.metadata;
      if (!m || m.provider === 'none' || !m.url) return;
      if (m.provider === 'radiomast') {
        try {
          let sseUrl = m.url.trim();
          if (/streams\.radiomast\.io\/[^/]+$/i.test(sseUrl)) sseUrl += '/metadata';
          this._sse = new EventSource(sseUrl);
          const onMsg = (ev) => {
            try {
              const d = JSON.parse(ev.data);
              let artist = d.artist || d.metadata_ext?.artist || '';
              let title  = d.title  || d.metadata_ext?.title  || '';
              if (!artist && !title && d.metadata) { const p = splitArtistTitle(d.metadata); artist = p.artist; title = p.title; }
              if (title || artist) this._applyTrack({ artist, title });
            } catch (_) {}
          };
          this._sse.onmessage = onMsg;
          this._sse.addEventListener('metadata', onMsg);
        } catch (_) {}
        return;
      }
      const poll = () => this._pollMetadata();
      poll();
      this._pollTimer = setInterval(poll, Math.max(5, Number(m.pollSec) || 15) * 1000);
    }

    async _pollMetadata() {
      const m = this._cfg.metadata;
      const target = m.corsProxy || m.url;
      try {
        const res = await fetch(target, { cache: 'no-store' });
        if (!res.ok) return;
        const txt = await res.text();
        let data = null;
        try { data = JSON.parse(txt); } catch (_) {}
        let track = { artist: '', title: '' };

        if (m.provider === 'icecast' && data) {
          let src = data?.icestats?.source;
          const hasTitle = (s) => s && Boolean((s.title || s.song || s.yp_currently_playing || '').trim());
          if (Array.isArray(src)) {
            let picked = m.mount ? src.find(s => (s.listenurl || '').includes(m.mount)) : null;
            if (!hasTitle(picked)) picked = src.find(hasTitle) || picked || src[0];
            src = picked;
          }
          if (src) {
            const p = splitArtistTitle(src.title || src.song || src.yp_currently_playing || '');
            track.artist = src.artist || p.artist;
            track.title  = p.title || src.title || src.song || '';
          }
        } else if (m.provider === 'shoutcast') {
          const p = splitArtistTitle((data && data.songtitle) ? data.songtitle : txt.trim());
          track = p;
        } else if (m.provider === 'azuracast' && data) {
          const np = Array.isArray(data) ? data[0] : data;
          if (np?.now_playing?.song) {
            track.artist = np.now_playing.song.artist || '';
            track.title  = np.now_playing.song.title || '';
          }
        } else if (m.provider === 'json' && data) {
          track.artist = String(data.artist || data?.now?.artist || data?.song?.artist || '');
          track.title  = String(data.title  || data?.now?.title  || data?.song?.title  || '');
        }
        if (track.title || track.artist) this._applyTrack(track);
      } catch (_) {}
    }

    _applyTrack(t) {
      const key = `${t.artist}|${t.title}`;
      if (key === this._lastTrackKey) return;
      this._lastTrackKey = key;
      this._lastTrack = { ...t };
      const root = this.shadowRoot;
      root.getElementById('title').textContent  = t.title  || this._cfg.station;
      root.getElementById('artist').textContent = t.artist || this._cfg.slogan;
      root.getElementById('marquee').textContent = this._formatMarquee(t);
    }
  }

  if (!customElements.get('nikitalabs-player-lite')) {
    customElements.define('nikitalabs-player-lite', NikitaLabsPlayerLite);
  }
})();
