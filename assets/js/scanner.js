/* USKU · escáner de códigos de barras con la cámara
 * Usa BarcodeDetector cuando el navegador lo tiene (Chrome Android) y, si no, ZXing (Safari en iPhone).
 * La cámara exige HTTPS. Sin cámara o sin permiso, ofrece leer el código desde una foto.
 * Uso: USKUScanner.open({ onCode: codigo => {}, onClose: () => {} })
 */
(function () {
  const ZXING_SRC = 'assets/vendor/zxing-0.21.3.min.js';
  const FORMATOS = ['ean_13', 'ean_8', 'upc_a', 'upc_e'];
  let zxingCarga = null;

  function cargarZXing() {
    if (window.ZXing) return Promise.resolve(window.ZXing);
    if (!zxingCarga) zxingCarga = new Promise((ok, mal) => {
      const s = document.createElement('script');
      s.src = ZXING_SRC; s.async = true;
      s.onload = () => window.ZXing ? ok(window.ZXing) : mal(new Error('ZXing no cargó'));
      s.onerror = () => { zxingCarga = null; mal(new Error('No se pudo cargar el lector')); };
      document.head.appendChild(s);
    });
    return zxingCarga;
  }
  function hintsZXing(Z) {
    const hints = new Map();
    hints.set(Z.DecodeHintType.POSSIBLE_FORMATS, [Z.BarcodeFormat.EAN_13, Z.BarcodeFormat.EAN_8, Z.BarcodeFormat.UPC_A, Z.BarcodeFormat.UPC_E]);
    hints.set(Z.DecodeHintType.TRY_HARDER, true);
    return hints;
  }
  function lectorZXing(Z) {
    return new Z.BrowserMultiFormatReader(hintsZXing(Z), 250);
  }
  async function detectorNativo() {
    if (!('BarcodeDetector' in window)) return null;
    try {
      const sop = await window.BarcodeDetector.getSupportedFormats();
      const f = FORMATOS.filter(x => sop.includes(x));
      return f.length ? new window.BarcodeDetector({ formats: f }) : null;
    } catch (e) { return null; }
  }
  // UPC-A (12 dígitos) equivale al EAN-13 con un 0 delante
  const normalizar = c => { c = String(c || '').replace(/\D/g, ''); return c.length === 12 ? '0' + c : c; };
  const valido = c => (window.USKU && window.USKU.eanValido) ? window.USKU.eanValido(c) : /^\d{8,14}$/.test(c);

  function open(opts) {
    opts = opts || {};
    const previo = document.activeElement;
    const el = document.createElement('div');
    el.className = 'scan';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-label', 'Escanear código de barras');
    el.innerHTML = `
      <div class="scan-box">
        <div class="scan-view">
          <video playsinline muted autoplay aria-hidden="true"></video>
          <div class="scan-guide" aria-hidden="true"><span></span></div>
        </div>
        <p class="scan-msg" role="status" aria-live="polite">Abriendo la cámara…</p>
        <div class="scan-actions">
          <label class="u-btn u-btn--line scan-photo">Leer desde una foto<input type="file" accept="image/*" capture="environment" class="visually-hidden"></label>
          <button type="button" class="u-btn scan-close">Cancelar</button>
        </div>
        <button type="button" class="link scan-demo">Usar un código de ejemplo</button>
      </div>`;
    document.body.appendChild(el);
    document.body.classList.add('scan-open');
    const video = el.querySelector('video'), msg = el.querySelector('.scan-msg');
    const say = (t, err) => { msg.textContent = t; msg.toggleAttribute('data-error', !!err); };
    let stream = null, raf = 0, cerrado = false, ultimo = '', repetido = 0;

    function cerrar(codigo) {
      if (cerrado) return; cerrado = true;
      cancelAnimationFrame(raf);
      if (stream) stream.getTracks().forEach(t => t.stop());
      if (video.srcObject) { video.srcObject.getTracks().forEach(t => t.stop()); video.srcObject = null; }
      document.removeEventListener('keydown', tecla, true);
      el.remove();
      document.body.classList.remove('scan-open');
      if (codigo) {
        if (navigator.vibrate) try { navigator.vibrate(60); } catch (e) { /* nada */ }
        opts.onCode && opts.onCode(codigo);
      } else {
        opts.onClose && opts.onClose();
        previo && previo.focus && previo.focus();
      }
    }
    // Acepta un código solo si es válido y se lee igual dos veces seguidas (evita lecturas parciales)
    function lectura(raw, inmediata) {
      const c = normalizar(raw);
      if (!valido(c)) return;
      if (inmediata) return cerrar(c);
      if (c === ultimo) repetido++; else { ultimo = c; repetido = 1; }
      if (repetido >= 2) cerrar(c);
    }
    function tecla(e) {
      if (e.key === 'Escape') { e.preventDefault(); cerrar(); }
      if (e.key === 'Tab') { // mantener el foco dentro del diálogo
        const f = el.querySelectorAll('button, input, label');
        const list = Array.from(f).filter(x => x.offsetParent !== null);
        if (!list.length) return;
        const i = list.indexOf(document.activeElement);
        if (e.shiftKey && i <= 0) { e.preventDefault(); list[list.length - 1].focus(); }
        else if (!e.shiftKey && i === list.length - 1) { e.preventDefault(); list[0].focus(); }
      }
    }
    document.addEventListener('keydown', tecla, true);
    el.querySelector('.scan-close').onclick = () => cerrar();
    el.querySelector('.scan-demo').onclick = () => cerrar(opts.demo || '7802920007410');
    el.addEventListener('click', e => { if (e.target === el) cerrar(); });

    // Foto: funciona también sin HTTPS
    el.querySelector('input[type=file]').onchange = async e => {
      const file = e.target.files && e.target.files[0];
      if (!file) return;
      say('Leyendo la foto…');
      try {
        const det = await detectorNativo();
        if (det && window.createImageBitmap) {
          const r = await det.detect(await createImageBitmap(file));
          if (r[0]) return lectura(r[0].rawValue, true);
        }
        const Z = await cargarZXing();
        const url = URL.createObjectURL(file);
        try { const res = await lectorZXing(Z).decodeFromImageUrl(url); return lectura(res.getText(), true); }
        finally { URL.revokeObjectURL(url); }
      } catch (err) {
        say('No encontramos un código en la foto. Acércate, enfoca las barras y evita reflejos.', true);
      }
    };

    // Cámara en vivo
    (async () => {
      if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        say('La cámara en vivo necesita que el sitio abra con https://. Mientras tanto, usa «Leer desde una foto».', true);
        el.querySelector('.scan-view').hidden = true;
        el.querySelector('.scan-photo').focus();
        return;
      }
      const constraints = { audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } } };
      try {
        const det = await detectorNativo();
        // Sin lector nativo (Safari en iPhone, Firefox): ZXing sobre cuadros del video
        let leer;
        if (det) leer = async () => { const r = await det.detect(video); return r[0] && r[0].rawValue; };
        else {
          const Z = await cargarZXing();
          const mf = new Z.MultiFormatReader(); mf.setHints(hintsZXing(Z));
          const lienzo = document.createElement('canvas'), ctx = lienzo.getContext('2d', { willReadFrequently: true });
          leer = async () => {
            const w = video.videoWidth, hh = video.videoHeight;
            if (!w || !hh) return null;
            const k = Math.min(1, 960 / w); lienzo.width = Math.round(w * k); lienzo.height = Math.round(hh * k);
            ctx.drawImage(video, 0, 0, lienzo.width, lienzo.height);
            try { return mf.decodeWithState(new Z.BinaryBitmap(new Z.HybridBinarizer(new Z.HTMLCanvasElementLuminanceSource(lienzo)))).getText(); }
            catch (e) { return null; } finally { mf.reset(); }
          };
        }
        if (cerrado) return;
        stream = await navigator.mediaDevices.getUserMedia(constraints);
        if (cerrado) return stream.getTracks().forEach(t => t.stop());
        video.srcObject = stream;
        await video.play().catch(() => {});
        say('Apunta al código de barras del envase.');
        let t0 = 0, ocupado = false;
        const loop = async ts => {
          if (cerrado) return;
          if (!ocupado && ts - t0 > 200 && video.readyState >= 2) {
            t0 = ts; ocupado = true;
            try { const c = await leer(); if (c) lectura(c); } catch (e) { /* cuadro sin código */ }
            ocupado = false;
          }
          raf = requestAnimationFrame(loop);
        };
        raf = requestAnimationFrame(loop);
        el.querySelector('.scan-close').focus();
      } catch (err) {
        if (cerrado) return;
        const n = err && err.name;
        say(n === 'NotAllowedError' ? 'No hay permiso para usar la cámara. Actívalo en Ajustes › Safari › Cámara, o usa «Leer desde una foto».'
          : n === 'NotFoundError' || n === 'OverconstrainedError' ? 'No encontramos una cámara. Usa «Leer desde una foto».'
          : 'No se pudo abrir la cámara. Usa «Leer desde una foto».', true);
        el.querySelector('.scan-view').hidden = true;
        el.querySelector('.scan-photo').focus();
      }
    })();
    return { close: () => cerrar() };
  }

  window.USKUScanner = { open, normalizar };
})();
