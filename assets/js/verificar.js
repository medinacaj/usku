/* USKU · ¿es exactamente este producto? Comprueba una publicación de internet (enlace o título) antes de comprar.
   Pregunta a api/v1/resolve-product.php. app.js entrega sus utilidades en «kit». */
(function () {
  const ENLACE = /https?:\/\/[^\s<>"']+|(?<![\w@.])(?:[a-z0-9-]+\.)+(?:cl|com)\/[^\s<>"']*/i;
  const NO = '<svg aria-hidden="true" viewBox="0 0 26 26"><circle cx="13" cy="13" r="12" fill="currentColor"/><path d="M9 9l8 8M17 9l-8 8" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/></svg>';
  const DUDA = '<svg aria-hidden="true" viewBox="0 0 26 26"><circle cx="13" cy="13" r="12" fill="currentColor"/><path d="M13 7.5v7" stroke="#fff" stroke-width="2.6" stroke-linecap="round"/><circle cx="13" cy="18.4" r="1.6" fill="#fff"/></svg>';
  const tieneEnlace = t => ENLACE.test(String(t || ''));
  const ruta = (t, es, mas) => '#/publicacion?' + new URLSearchParams(Object.entries({ t, es, mas }).filter(x => x[1]));

  async function preguntar(kit, t, es, mas) {
    const m = String(t).match(ENLACE), b = {};
    if (m) { b.query_url = m[0].replace(/[?#].*$/, ''); b.query_title = t.replace(m[0], ' ').trim(); if (!b.query_title) delete b.query_title; else { b.query_title = t.slice(0, 300); if (t.length <= 300) delete b.query_url; } }
    else b.query_title = t;
    if (mas) { if (/^[\d\s-]{8,18}$/.test(mas)) b.gtin = mas.replace(/\D/g, ''); else { b.query_title = mas; if (m) b.query_url = m[0].replace(/[?#].*$/, ''); else b.query_title = t + ' ' + mas; } }
    if (es) b.expected_id = es;
    const r = await fetch(kit.api, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(b) });
    const d = await r.json();
    if (!r.ok && r.status !== 422 && r.status !== 404) throw new Error('HTTP ' + r.status);
    return d;
  }

  const ESTADO = {
    same: () => ['si', 'Igual'], different: () => ['no', 'Distinto'], written_differently: () => ['si', 'Escrito de otra forma'],
    missing: x => ['duda', x.listing === null ? 'La publicación no lo dice' : x.catalog === null ? 'Nuestra ficha no lo tiene' : 'Se parece, pero no es igual']
  };
  function tabla(kit, ev) {
    const icono = { si: kit.CHECK, no: NO, duda: DUDA };
    return `<table class="t comparada"><thead><tr><th scope="col">Dato</th><th scope="col">La publicación</th><th scope="col">Ficha de USKU</th><th scope="col">Resultado</th></tr></thead>
      <tbody>${ev.map(x => { const e = ESTADO[x.status](x); return `<tr><td class="name">${kit.esc(x.attribute)}</td><td data-th="La publicación">${x.listing === null ? '<span class="muted">—</span>' : kit.esc(x.listing)}</td><td data-th="Ficha de USKU">${x.catalog === null ? '<span class="muted">—</span>' : kit.esc(x.catalog)}</td><td data-th="Resultado"><span class="res res--${e[0]}">${icono[e[0]]} ${e[1]}</span></td></tr>`; }).join('')}</tbody></table>`;
  }

  // Qué se responde: comparado con un producto elegido (es) o, si no hay, qué producto es
  function respuesta(d) {
    const x = d.expected, c = x ? x.certainty : d.certainty;
    if (c === 'UNREADABLE') return { tono: 'duda', h1: 'Necesitamos <em>algo más.</em>', motivo: x ? x.reason : d.reason };
    if (x) {
      if (x.same_product === true) return { tono: 'si', h1: c === 'CONFIRMED' ? 'Sí, es <em>el mismo.</em>' : 'Calza <em>en todo.</em>', motivo: x.reason, p: x.product, ev: x.evidence, sinCodigo: c !== 'CONFIRMED' };
      if (x.same_product === false) return { tono: 'no', h1: 'No es <em>el mismo.</em>', motivo: x.reason, p: x.product, ev: x.evidence, otro: x.actual_product };
      return { tono: 'duda', h1: 'No se puede <em>asegurar.</em>', motivo: x.reason, p: x.product, ev: x.evidence };
    }
    if (c === 'CONFIRMED') return { tono: 'si', h1: 'Es <em>este producto.</em>', motivo: d.reason, p: d.variant, ev: d.evidence };
    if (c === 'CONSISTENT') return { tono: 'si', h1: 'Calza <em>en todo.</em>', motivo: d.reason, p: d.variant, ev: d.evidence, sinCodigo: true };
    if (c === 'MISSING_DATA') return { tono: 'duda', h1: 'Falta un dato <em>para asegurarlo.</em>', motivo: d.reason, ev: d.evidence };
    return { tono: 'duda', h1: 'No tenemos <em>ese producto.</em>', motivo: d.reason };
  }

  async function vista(main, params, kit) {
    const t = (params.get('t') || '').trim(), es = params.get('es') || '', mas = params.get('mas') || '';
    if (!t) { location.hash = '#/'; return; }
    const { esc, crumb, ARROW, EXT, CHECK } = kit;
    main.innerHTML = '<p class="muted" role="status">Comprobando la publicación…</p>';
    let d;
    try { d = await preguntar(kit, t, es, mas); }
    catch (e) { if (kit.vigente()) main.innerHTML = '<p class="u-state" data-error role="alert">No pudimos comprobar la publicación. Revisa tu conexión e inténtalo de nuevo.</p>'; return; }
    if (!kit.vigente()) return;
    if (d.error) { main.innerHTML = `${crumb(['Publicación'])}<h1 class="page-title">No pudimos <em>comprobarla.</em></h1><p class="u-state" data-error role="alert">${esc(d.error)}</p><a class="u-btn" href="#/">Volver a buscar ${ARROW}</a>`; return; }
    const r = respuesta(d), l = d.listing, enlace = /^https?:\/\//i.test(l.url || '') ? l.url : '';
    const soloCodigo = r.tono === 'si' && !l.title;
    // Con un producto elegido la pregunta es sí o no; las alternativas solo ayudan cuando no hay ninguno
    const cand = d.expected || r.tono !== 'duda' ? [] : d.candidates.filter(c => c.score >= 0.2).slice(0, 5);
    const pedirDato = r.tono === 'duda';
    main.innerHTML = `
      ${crumb(['Publicación', l.merchant || 'Título pegado'])}
      <h1 class="page-title">${r.h1}</h1>
      <div class="veredicto veredicto--${r.tono}">
        <span class="sello">${{ si: CHECK, no: NO, duda: DUDA }[r.tono]}</span>
        <div>
          ${r.p ? `${d.expected ? '<span class="card-label">Comparado con</span>' : ''}<h2>${esc(r.p.variant_name)}</h2>` : ''}
          <p>${esc(r.motivo)}</p>
          ${r.sinCodigo ? '<p class="muted">Ningún código de barras lo confirma. Si la página lo muestra, agrégalo abajo.</p>' : ''}
          ${soloCodigo ? '<p class="muted">Lo reconocimos por el código que trae el enlace, sin leer la página. Antes de pagar, mira que el nombre y el tamaño sean estos.</p>' : ''}
          ${l.title ? `<p class="muted leido">${l.known ? 'La tienda lo publica como' : enlace ? 'Leímos en el enlace' : 'Título'}: «${esc(l.title)}»</p>` : ''}
          <div class="btns">${r.p && r.tono === 'si' ? `<a class="u-btn" href="#/producto/${encodeURIComponent(r.p.usku_id)}">Ver dónde está el mismo ${ARROW}</a>` : ''}
          ${r.otro ? `<a class="u-btn" href="#/producto/${encodeURIComponent(r.otro.usku_id)}">Ver qué producto es ${ARROW}</a>` : ''}
          ${enlace ? `<a class="u-btn u-btn--line" href="${esc(enlace)}" target="_blank" rel="noopener">Volver a la publicación ${EXT}</a>` : ''}</div>
        </div>
      </div>
      ${r.ev && r.ev.length ? `<section class="donde"><h2>En qué se basa</h2>${tabla(kit, r.ev)}</section>` : ''}
      ${cand.length ? `<section class="donde"><h2>¿Es alguno de estos?</h2><div class="results">${cand.map(c => `<a class="u-card opt" href="${esc(ruta(t, c.usku_id, mas))}"><span><b>${esc(c.variant_name)}</b><br><span class="muted small">${c.differences.length ? 'No calza: ' + esc(c.differences.join(', ')) : c.missing.length ? 'Por confirmar: ' + esc(c.missing.map(x => x === 'que calce el nombre' ? 'el nombre' : x).join(', ')) : 'Calza en lo que dice la publicación'}</span></span><span class="link">Comparar ${ARROW}</span></a>`).join('')}</div></section>` : ''}
      ${pedirDato || r.sinCodigo ? `<section class="donde"><h2>Agrega lo que veas en la página</h2><form class="u-search" id="mas-form"><input type="text" id="mas" autocomplete="off" maxlength="200" aria-label="Título completo o código de barras" placeholder="Título completo o código de barras" value="${esc(mas)}"><button class="u-btn" type="submit">Comprobar ${ARROW}</button></form></section>` : ''}
      <p class="otra"><a class="link link--action" href="#/">Comprobar otra publicación ${ARROW}</a></p>`;
    const f = main.querySelector('#mas-form');
    if (f) f.onsubmit = e => { e.preventDefault(); const v = main.querySelector('#mas').value.trim(); if (v) location.hash = ruta(t, es, v); };
  }

  // En la ficha: la misma pregunta, con el producto ya elegido
  function bloque(el, id, kit) {
    el.innerHTML = `<h2>¿Lo estás viendo en otra tienda?</h2><p class="muted">Pega el enlace o el título de la publicación y te decimos si es exactamente este producto.</p>
      <form class="u-search"><input type="text" autocomplete="off" maxlength="600" aria-label="Enlace o título de la publicación" placeholder="Enlace o título"><button class="u-btn" type="submit">Comprobar ${kit.ARROW}</button></form>`;
    el.querySelector('form').onsubmit = e => { e.preventDefault(); const i = el.querySelector('input'), v = i.value.trim(); if (v) location.hash = ruta(v, id); else i.focus(); };
  }
  window.USKUVerificar = { tieneEnlace, ruta, preguntar, vista, bloque };
})();
