/* USKU · aplicación (enrutado por hash, sin dependencias ni red) */
(function () {
  const U = window.USKU, DATA = window.USKU_DATA;
  const main = document.getElementById('main');
  const $ = (s, el = document) => el.querySelector(s);
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const ARROW = '<span class="arrow" aria-hidden="true">→</span>';
  const EXT = '<span class="ext" aria-hidden="true">↗</span>';
  const CHECK = '<svg aria-hidden="true" viewBox="0 0 26 26"><circle cx="13" cy="13" r="12" fill="currentColor"/><path d="M8 13.5l3.2 3.2L18.5 9.5" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  const SCAN = '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M1 7V3H6 M18 3H23V7 M23 17V21H18 M6 21H1V17 M6 7V17 M10 7V17 M13 7V17 M18 7V17"/></svg>';
  const LUPA = '<svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="M15 15L22 22"/></svg>';
  const EJEMPLO = 'Colun semidescremada sin lactosa, 1 L';
  const ESCANER_DEMO = '7802920007410';
  const LOTE_EJEMPLO = DATA.loteEjemplo || ['codigo_local,titulo,envase_declarado,ean', 'A-1001,Leche Colun semidescremada sin lactosa 1 L,Edge,7802920007410', 'A-1002,Leche Colun semidescremada sin lactosa 1 L,,', 'A-1003,Leche Colun semidescremada sin lactosa 1 L,Edge,7802920009322', 'A-1005,Leche Colun s/lactosa semi 1 L,Edge,7802920007411', 'A-1006,Leche Soprole entera natural 1 L,,'].join('\n');
  const API = (document.querySelector('meta[name=usku-api]') || {}).content || null;
  const clp = n => '$' + Number(n).toLocaleString('es-CL');
  const fechaCorta = s => { const d = new Date(String(s).replace(' ', 'T')); return isNaN(d) ? s : d.toLocaleString('es-CL', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); };

  const state = { consulta: sessionStorage.getItem('usku.q') || '', lote: null };
  const guardarConsulta = q => { state.consulta = q; sessionStorage.setItem('usku.q', q); };

  /* ---------- Ilustración de envase (referencial, no reproduce empaques reales) ---------- */
  function carton(p) {
    const env = (p.envase || p.envaseCandidato || '').toLowerCase();
    const pal = env === 'edge' ? ['#2F6B52', '#1F4A3A', '#8FB9A3'] : env === 'mid' ? ['#2F4E7A', '#223A5E', '#93AECF'] : env === 'leaf' ? ['#9A6B22', '#6E4C17', '#D9BC86'] : ['#6F6C63', '#4C4A44', '#BEBAAE'];
    const leche = U.esLeche(p);
    const linea = !leche ? String(p.categoria || '').toUpperCase() : p.linea === 'natural' ? '' : p.linea === 'sin lactosa' ? 'SIN LACTOSA' : p.linea.toUpperCase();
    const marcaArt = leche ? 'Leche' : (p.marca || '');
    const vol = U.medida(Object.assign({}, p, { unidades: 1 }));
    const grasa = leche ? p.grasa.charAt(0).toUpperCase() + p.grasa.slice(1) : (p.variedad || '');
    const cap = env === 'edge' ? `<rect x="90" y="18" width="40" height="14" rx="4" fill="${pal[0]}"/><ellipse cx="110" cy="18" rx="20" ry="6" fill="${pal[1]}"/>` : '';
    const pack = p.unidades > 1 ? `<text x="100" y="300" text-anchor="middle" font-family="DM Mono, monospace" font-size="13" fill="#fff">${p.unidades} × ${vol}</text>` : `<text x="100" y="302" text-anchor="middle" font-family="Manrope, sans-serif" font-weight="700" font-size="24" fill="#fff">${vol}</text>`;
    return `<svg viewBox="0 0 240 340" role="img" aria-label="Ilustración de referencia: ${esc(U.nombre(p))} ${esc(vol)}">
      <ellipse cx="120" cy="328" rx="96" ry="8" fill="#000" opacity=".08"/>
      <path d="M40 60 L160 60 L200 40 L80 40 Z" fill="#F4F2EB"/>
      <path d="M40 60 L100 30 L160 60 Z" fill="#fff"/>
      <rect x="44" y="34" width="112" height="8" rx="2" fill="${pal[2]}" transform="skewY(0)"/>
      ${cap}
      <path d="M160 60 L200 40 L200 300 L160 320 Z" fill="#E4E1D8"/>
      <rect x="168" y="80" width="24" height="70" fill="#fff" opacity=".7" transform="skewY(-26.5) translate(0 84)"/>
      <rect x="40" y="60" width="120" height="260" fill="#FBFAF6"/>
      <text x="100" y="100" text-anchor="middle" font-family="DM Mono, monospace" font-size="8.5" letter-spacing="2" fill="${pal[1]}">${esc(linea)}</text>
      <text x="100" y="140" text-anchor="middle" font-family="Bodoni Moda, Georgia, serif" font-style="italic" font-size="${marcaArt.length > 7 ? 26 : 38}" fill="${pal[1]}">${esc(marcaArt)}</text>
      <text x="100" y="162" text-anchor="middle" font-family="DM Sans, sans-serif" font-weight="700" font-size="12" fill="${pal[1]}">${esc(grasa)}${p.sabor ? ' · ' + esc(p.sabor) : ''}</text>
      <path d="M40 215 C70 195 110 230 160 205 L160 320 L40 320 Z" fill="${pal[2]}"/>
      <path d="M40 240 C75 220 115 255 160 232 L160 320 L40 320 Z" fill="${pal[0]}"/>
      <rect x="40" y="270" width="120" height="50" fill="${pal[1]}"/>
      ${pack}
    </svg>`;
  }

  /* ---------- Componentes ---------- */
  function crumb(items) { return `<div class="crumb">${items.map((t, i) => i === 0 ? `<span class="u-label">${esc(t)}</span>` : `<span>${esc(t)}</span>`).join('')}</div>`; }
  function chip(estado, texto) { return `<span class="u-chip"${estado ? ` data-status="${estado}"` : ''}>${esc(texto)}</span>`; }
  function titulo(p) {
    if (!U.esLeche(p)) return `${esc(p.categoria.charAt(0).toUpperCase() + p.categoria.slice(1))} <em>${esc(p.variedad || p.marca)}</em> <small>/ ${esc(U.medida(p))}</small>`;
    const base = 'Leche ' + p.grasa;
    const em = p.linea === 'natural' ? (p.sabor || 'natural') : p.linea === 'zerolacto' ? 'Zerolacto' : p.linea === 'cremosa' ? 'Cremosa' : 'sin lactosa';
    return `${esc(base)} <em>${esc(em)}</em> <small>/ ${esc(U.medida(p))}</small>`;
  }
  function hermanos(p) {
    return DATA.catalogo.filter(o => o.id !== p.id && U.clave(o) === U.clave(p));
  }

  /* ---------- Vistas ---------- */
  function vistaInicio(params) {
    main.innerHTML = `
    <div class="home">
      <div class="left">
        ${crumb(['Piloto Chile', 'Catálogo en revisión'])}
        <h1 class="u-title">¿Es el mismo <em>producto?</em></h1>
        <p class="lead">Escribe el nombre o el código de barras de un producto. USKU te dice cuál es exactamente, en qué tiendas es el mismo y cuáles solo se parecen.</p>
        <ol class="steps"><li><b>Busca</b> por nombre, enlace o código</li><li><b>Confirma</b> tu presentación</li><li><b>Compara</b> tiendas con el mismo código</li></ol>
        <form class="u-search" role="search" aria-label="Identificar producto" novalidate>
          ${LUPA}
          <input id="q" type="search" name="q" autocomplete="off" placeholder="Nombre, enlace o código" aria-label="Nombre, enlace o código" aria-describedby="feedback" value="${esc(state.consulta)}">
          <button class="u-icon" type="button" id="scan" aria-label="Escanear código de barras">${SCAN}</button>
          <button class="u-btn" type="submit">Identificar ${ARROW}</button>
        </form>
        <div class="u-state" id="feedback" role="status" aria-live="polite"></div>
        <div class="try"><span>Prueba con</span><button class="link" type="button" id="try">${esc(EJEMPLO)} ${EXT}</button></div>
        <p class="free">Gratis y sin registro</p>
        <div class="results" id="results"></div>
      </div>
      <aside class="u-panel" id="panel" aria-live="polite"></aside>
    </div>`;
    panelProyecto();
    const form = $('form', main), q = $('#q'), fb = $('#feedback');
    const msg = (t, bad) => { fb.textContent = t; fb.toggleAttribute('data-error', !!bad); q.setAttribute('aria-invalid', String(!!bad)); };
    form.onsubmit = e => { e.preventDefault(); buscar(q.value, msg); };
    q.oninput = () => { msg(''); $('#results').innerHTML = ''; };
    $('#scan').onclick = () => abrirEscaner(q, msg);
    $('#try').onclick = () => { q.value = EJEMPLO; buscar(EJEMPLO, msg); };
    if (params.get('escanear')) { history.replaceState(null, '', '#/'); $('#scan').click(); }
    else if (params.get('q')) { q.value = params.get('q'); buscar(params.get('q'), msg); }
  }

  function abrirEscaner(q, msg) {
    if (!window.USKUScanner) { q.value = ESCANER_DEMO; msg('El lector no está disponible. Se cargó un código de ejemplo.'); return; }
    window.USKUScanner.open({
      demo: ESCANER_DEMO,
      onCode: code => { q.value = code; msg('Código leído: ' + code); buscar(code, msg); },
      onClose: () => q.focus()
    });
  }
  function panelProyecto(focusLink) {
    const panel = $('#panel');
    panel.innerHTML = `
      <div class="u-label">Proyecto USKU</div>
      <h3>Un idioma común<em>para el comercio.</em></h3>
      <p>USKU propone un estándar abierto y gratuito para reconocer el mismo producto en cualquier tienda del mundo.</p>
      <a href="#socios" id="socios" aria-expanded="false" aria-controls="panel">Socios e inversionistas</a>
      <picture><source media="(max-width:600px)" srcset="assets/marca/USKU-Motivo-Movil.svg"><img alt="" src="assets/marca/USKU-Motivo.svg"></picture>`;
    $('#socios').onclick = e => { e.preventDefault(); panelSocios(); };
    if (focusLink) $('#socios').focus();
  }
  function panelSocios() {
    const panel = $('#panel');
    panel.innerHTML = `
      <div class="pitch">
        <div class="panel-head"><span class="u-label">Socios e inversionistas</span><button class="panel-close" id="cerrar" aria-label="Volver al proyecto">←</button></div>
        <h3>Del piloto a la práctica</h3>
        <p>En Chile documentamos 20 presentaciones y encontramos una coincidencia entre dos tiendas. Falta medir el ahorro con catálogos reales.</p>
        <hr>
        <p>La consulta seguiría siendo gratuita. Queremos probar si los distribuidores pagarían por revisar sus catálogos de forma recurrente.</p>
        <p class="small">Avances documentados: 20 fichas, 15/15 casos de desarrollo, 1 cruce entre dos comercios. Metas sin medir: comparación ciega, ahorro de tiempo y primera venta.</p>
        <a href="#" class="back" id="volver">Volver al inicio <span aria-hidden="true">←</span></a>
      </div>`;
    const close = e => { e && e.preventDefault(); panelProyecto(true); };
    $('#cerrar').onclick = close; $('#volver').onclick = close;
    $('#cerrar').focus();
  }

  function buscar(texto, msg) {
    const r = U.identificar(texto);
    const res = $('#results');
    res.innerHTML = '';
    if (r.tipo === 'vacio') { msg(r.mensaje, true); $('#q').focus(); return; }
    guardarConsulta(texto.trim());
    if (r.tipo === 'ficha') { location.hash = '#/producto/' + r.producto.id; return; }
    if (r.tipo === 'eleccion') { location.hash = '#/eleccion/' + r.opciones.map(o => o.id).join(','); return; }
    if (r.tipo === 'no_confirmado') {
      msg('No confirmado. ' + r.motivo, true);
      if (r.enlace) res.innerHTML = `<a class="link link--action" href="${esc(r.enlace)}" target="_blank" rel="noopener">Ver ficha del fabricante ${EXT}</a>`;
      return;
    }
    if (r.tipo === 'variedad') {
      const nombres = { categoria: 'el tipo de producto', marca: 'la marca', grasa: 'la variedad (entera, semidescremada o descremada)', lactosa: 'si es sin lactosa', variedad: 'la variedad', ml: 'el volumen', g: 'el peso', cuenta: 'la cantidad de unidades' };
      msg('Hay ' + r.opciones.length + ' presentaciones posibles. Falta ' + r.faltan.map(f => nombres[f]).join(', ') + '.');
      res.innerHTML = r.opciones.map(o => `<a class="u-card opt" href="#/producto/${o.id}"><span><b>${esc(o.marca)} · ${esc(U.nombre(o).replace(/^Leche /, ''))}</b><br><span class="muted small">${esc(U.medida(o))} · ${esc(U.envaseTexto(o))}</span></span><code class="u-code">${esc(o.id)}</code></a>`).join('');
      return;
    }
    msg(r.mensaje, true);
  }

  function vistaEleccion(ids) {
    const orden = { Edge: 0, Mid: 1 };
    const ops = ids.map(U.porId).filter(Boolean).sort((a, b) => (orden[a.envase] ?? 9) - (orden[b.envase] ?? 9));
    if (!ops.length) return vista404();
    const p = ops[0];
    main.innerHTML = `
      ${crumb([p.marca, U.nombre(p).replace(/^Leche /, ''), U.medida(p)])}
      <h1 class="page-title">¿Cuál es <em>tu caja?</em></h1>
      <div class="choices">
        ${ops.map((o, i) => `
        <article class="u-card choice">
          <div class="art art--${(o.envase || 'none').toLowerCase()}">${carton(o)}</div>
          <div>
            <div class="u-label">0${i + 1} / Envase</div>
            <h2>${esc(o.envase ? U.envaseTexto(o) : o.id)}</h2>
            <p class="ean">EAN ${esc(o.ean || 'no documentado')}</p>
            <a class="u-btn" href="#/producto/${o.id}">Elegir ${esc(o.envase || o.id)} ${ARROW}</a>
          </div>
        </article>`).join('')}
      </div>
      <div class="both">
        <div><h3>Me sirven ambos envases</h3><p class="lead">Mostraremos las tiendas de cada presentación por separado.</p></div>
        <a class="u-btn u-btn--line" href="#/tiendas/${ops.map(o => o.id).join(',')}">Ver ambos formatos ${ARROW}</a>
      </div>
      <p class="muted small">Los envases son ilustrativos. Confirma la presentación con el código impreso en tu caja.</p>`;
  }

  function vistaProducto(id) {
    const p = U.porId(id);
    if (!p) return vista404();
    const ofs = U.ofertasDe(p.id);
    const mismo = ofs.filter(o => o.identidad === 'mismo_ean');
    const herm = hermanos(p);
    let bloque;
    if (mismo.length >= 2) bloque = ['Dos tiendas con el mismo código', herm.length ? `La caja ${herm.map(h => h.envase).join(', ')} contiene el mismo volumen, pero tiene otro código. Comparamos sus ofertas por separado.` : 'Ambas fichas declaran los mismos 13 dígitos.'];
    else if (ofs.length) bloque = ['Ofertas por confirmar', 'Hay ' + ofs.length + ' ficha' + (ofs.length > 1 ? 's' : '') + ' de tienda candidata' + (ofs.length > 1 ? 's' : '') + ', sin código de barras que confirme la presentación.'];
    else bloque = ['Sin ofertas confirmadas', 'El piloto aún no vincula una tienda a esta presentación.' + (herm.length ? ` La caja ${herm.map(h => h.envase).join(', ')} tiene un EAN distinto.` : '')];
    const eanRow = p.ean
      ? `<code class="u-code">${esc(p.ean)}</code>${p.estadoEan === 'candidato' ? chip('review', 'Candidato') : ''}`
      : chip('', 'No corroborado');
    const fuentes = p.fuentes.map(f => `<a class="link" href="${esc(f.url)}" target="_blank" rel="noopener">${esc(f.nombre)} ${EXT}</a>`).join('');
    const primario = mismo.length || ofs.length
      ? `<a class="u-btn" href="#/tiendas/${p.id}">Consultar tiendas ${ARROW}</a>`
      : herm.length ? `<a class="u-btn" href="#/tiendas/${[p.id].concat(herm.map(h => h.id)).join(',')}">Ver ambos formatos ${ARROW}</a>` : `<a class="u-btn" href="#/tiendas/${p.id}">Consultar tiendas ${ARROW}</a>`;
    const cambiar = herm.length ? `#/eleccion/${[p.id].concat(herm.map(h => h.id)).join(',')}` : '#/';
    main.innerHTML = `
      <div class="ficha">
        <figure>
          <div class="art art--${(p.envase || p.envaseCandidato || 'none').toLowerCase()}">${carton(p)}</div>
          <figcaption class="u-label" style="display:block">Ilustración de referencia</figcaption>
        </figure>
        <div>
          ${crumb([p.marca, p.envase ? U.envaseTexto(p) : U.medida(p)])}
          <h1>${titulo(p)}</h1>
          <div class="facts">
            <div class="u-row"><span>Identificador del piloto</span><code class="u-code">${esc(p.id)}</code></div>
            <div class="u-row"><span>Código de barras</span><span class="right">${eanRow}</span></div>
            <div class="u-row"><span>Envase</span><span class="right">${esc(U.envaseTexto(p))}</span></div>
            <div class="u-row"><span>Fuente</span><span class="right">${fuentes}</span></div>
          </div>
          ${p.estadoEan === 'candidato' ? `<p class="u-state" style="margin:-18px 0 24px">El código proviene del texto indexado de la ficha del fabricante. Falta comprobarlo con la etiqueta antes de aprobarlo.</p>` : ''}
          ${p.packTienda ? `<p class="u-state" style="margin:-18px 0 24px">Pack armado por la tienda. No se supone que el código de la unidad sea el del pack.</p>` : ''}
          <div class="status-block"><h2>${esc(bloque[0])}</h2><p>${esc(bloque[1])}</p></div>
          <div class="btns">${primario}<a class="u-btn u-btn--line" href="${cambiar}">Cambiar presentación ${ARROW}</a></div>
        </div>
      </div>`;
  }

  function precioCelda(o, p) {
    const pr = (o.precios || []).find(x => x.producto === p.id);
    if (o.identidad !== 'mismo_ean') return '<span class="muted">Identidad sin confirmar</span>';
    if (!pr) return '<span class="muted">Sin verificar</span>';
    const stock = { disponible: 'Disponible', sin_stock: 'Sin stock', sin_dato: 'Stock sin dato' }[pr.stock] || pr.stock;
    return `<b class="price">${clp(pr.precio)}</b>${pr.tipo === 'promocional' ? ' ' + chip('review', 'Promoción') : ''}<span class="note">${esc(stock)} · ${esc(pr.comuna)} · ${esc(fechaCorta(pr.capturado))} · <a href="${esc(pr.fuente)}" target="_blank" rel="noopener">fuente</a>${pr.despacho ? ' · ' + esc(pr.despacho) : ''}</span>`;
  }
  function tablaTiendas(p) {
    const ofs = U.ofertasDe(p.id).filter(o => o.identidad !== 'ambigua');
    if (!ofs.length) return `<p class="muted" style="margin-bottom:34px">El piloto aún no cuenta con una oferta observada para esta presentación.</p>`;
    return `<table class="t">
      <thead><tr><th scope="col">Tienda</th><th scope="col">Identidad</th><th scope="col">Precio y stock</th><th scope="col">Fuente</th></tr></thead>
      <tbody>${ofs.map(o => `<tr>
        <td class="name">${esc(o.tienda)}${o.nota ? `<span class="note">${esc(o.nota)}</span>` : ''}</td>
        <td data-th="Identidad">${o.identidad === 'mismo_ean' ? `<span class="ok">${CHECK} Mismo EAN</span>` : chip('review', 'Candidato sin código')}</td>
        <td data-th="Precio y stock">${precioCelda(o, p)}</td>
        <td data-th="Fuente"><a class="link" href="${esc(o.url)}" target="_blank" rel="noopener">Abrir ficha ${EXT}</a></td>
      </tr>`).join('')}</tbody></table>`;
  }

  function vistaTiendas(ids) {
    const ps = ids.map(U.porId).filter(Boolean);
    if (!ps.length) return vista404();
    const p = ps[0];
    const varios = ps.length > 1;
    const mismo = U.ofertasDe(p.id).filter(o => o.identidad === 'mismo_ean').length;
    const h1 = varios ? 'Cada caja, <em>por separado.</em>' : mismo >= 2 ? 'La misma caja, <em>dos tiendas.</em>' : 'Tiendas <em>observadas.</em>';
    let html = `${crumb([p.marca, U.esLeche(p) ? (p.linea === 'natural' ? p.grasa : p.linea) : (p.variedad || p.categoria), U.medida(p)])}<h1 class="page-title">${h1}</h1>`;
    ps.forEach(x => {
      html += `<div class="subhead"><div class="pres"><b>${esc(x.envase ? U.envaseTexto(x) : U.nombre(x))}</b><span>${x.ean ? 'EAN ' + esc(x.ean) : esc(x.id)}</span></div><span class="u-label">Precios con fecha y fuente</span></div>`;
      html += tablaTiendas(x);
    });
    // Tarjetas laterales: otra presentación y envases por confirmar
    const cards = [];
    if (!varios) hermanos(p).forEach(h => cards.push(`<a class="side-card" href="#/producto/${h.id}"><span class="card-label">Otra presentación</span><span class="go" aria-hidden="true">→</span><h3>${esc(h.envase ? U.envaseTexto(h) : h.id)}</h3><p>EAN ${esc(h.ean || 'no documentado')}. ${U.ofertasDe(h.id).some(o => o.identidad === 'mismo_ean') ? 'Tiene ofertas con el mismo código.' : 'El piloto aún no cuenta con una oferta confirmada para este envase.'}</p></a>`));
    const amb = [];
    ps.forEach(x => U.ofertasDe(x.id).filter(o => o.identidad === 'ambigua').forEach(o => { if (!amb.includes(o)) amb.push(o); }));
    amb.forEach(o => cards.push(`<a class="side-card" href="${esc(o.url)}" target="_blank" rel="noopener"><span class="card-label">Envase por confirmar</span><span class="go" aria-hidden="true">↗</span><h3>${esc(o.tienda)}</h3><p>${esc(o.nota)}</p></a>`));
    if (cards.length) html += `<div class="side-cards">${cards.join('')}</div>`;
    html += `<p class="muted">Cada precio muestra su fecha, comuna y fuente. Para comparar el costo total se necesitan precios vigentes y despacho a la misma comuna. Las tiendas sin identidad confirmada no se comparan.</p>`;
    main.innerHTML = html;
  }

  function vistaEmpresas() {
    main.innerHTML = `
      ${crumb(['Empresas', 'Espacio privado'])}
      <h1 class="page-title">Revisión de <em>catálogo.</em></h1>
      <div class="batch">
        <div>
          <label for="csv">Lote CSV (codigo_local, titulo, envase_declarado, ean)</label>
          <textarea id="csv" spellcheck="false" aria-describedby="csv-help">${esc(state.lote || LOTE_EJEMPLO)}</textarea>
          <p id="csv-help" class="muted small" style="margin-top:8px">El archivo se procesa en este navegador. No se envía a ningún servidor. No incluyas datos de compradores.</p>
        </div>
        <div class="stack">
          <div class="file"><label class="u-btn u-btn--line" for="archivo" style="margin:0">Cargar archivo</label><input class="visually-hidden" type="file" id="archivo" accept=".csv,text/csv"></div>
          <button class="u-btn" id="revisar">Revisar lote ${ARROW}</button>
          <button class="u-btn u-btn--line" id="restaurar" type="button">Usar lote de ejemplo</button>
          <div class="u-state" id="lote-state" role="status" aria-live="polite"></div>
        </div>
      </div>
      <div id="lote-res"></div>
      <div class="before" style="border-top:1px solid var(--usku-color-line)"><h3>Antes de exportar</h3><p>El equipo confirma el envase con la etiqueta y adjunta la evidencia. USKU registra cada cambio con su fecha y responsable. Las filas pendientes quedan fuera del archivo aprobado.</p></div>`;
    const ta = $('#csv'), st = $('#lote-state');
    $('#archivo').onchange = e => { const f = e.target.files[0]; if (!f) return; const rd = new FileReader(); rd.onload = () => { ta.value = rd.result; st.textContent = 'Archivo cargado: ' + f.name + '. Pulsa «Revisar lote».'; }; rd.readAsText(f); };
    $('#restaurar').onclick = () => { ta.value = LOTE_EJEMPLO; st.textContent = 'Lote de ejemplo restaurado.'; };
    $('#revisar').onclick = () => revisarLote(ta.value);
    revisarLote(ta.value, true);
  }

  function revisarLote(texto, silencioso) {
    state.lote = texto;
    const st = $('#lote-state'), out = $('#lote-res');
    const { filas, cabecera } = U.parseCSV(texto);
    if (!filas.length) { st.textContent = 'El lote está vacío o le falta la fila de encabezados.'; st.setAttribute('data-error', ''); out.innerHTML = ''; return; }
    if (!cabecera.some(h => /titulo|nombre/.test(h)) && !cabecera.some(h => /ean|gtin/.test(h))) { st.textContent = 'Faltan las columnas titulo o ean.'; st.setAttribute('data-error', ''); return; }
    st.removeAttribute('data-error');
    const res = filas.map(U.revisarFila);
    const n = k => res.filter(r => r.estado === k).length;
    if (!silencioso) st.textContent = res.length + ' filas revisadas.';
    out.innerHTML = `
      <div class="summary">${chip('exact', n('exact') + ' coinciden')}${chip('review', n('review') + ' requieren revisión')}${chip('other', n('other') + ' otra presentación')}</div>
      <table class="t">
        <thead><tr><th scope="col">Código local</th><th scope="col">Envase declarado</th><th scope="col">EAN recibido</th><th scope="col">Resultado</th><th scope="col">Acción</th></tr></thead>
        <tbody>${res.map(r => {
          const href = r.producto ? '#/producto/' + r.producto.id : r.opciones ? '#/eleccion/' + r.opciones.map(o => o.id).join(',') : null;
          return `<tr>
          <td class="name">${esc(r.fila.codigo_local || '—')}<span class="note">${esc(r.titulo)}</span></td>
          <td data-th="Envase declarado">${esc(r.envaseDecl)}</td>
          <td data-th="EAN recibido">${r.ean ? `<code class="u-code">${esc(r.ean)}</code>` : '<span class="muted">Falta el código</span>'}</td>
          <td data-th="Resultado">${chip(r.estado, r.etiqueta)}<span class="note">${esc(r.detalle)}</span></td>
          <td data-th="Acción">${href ? `<a class="link" href="${href}">${esc(r.accion)} ${ARROW}</a>` : `<span class="muted">${esc(r.accion)}</span>`}</td></tr>`;
        }).join('')}</tbody>
      </table>
      <div class="btns" style="margin-bottom:30px"><button class="u-btn" id="exp-ok" ${n('exact') ? '' : 'disabled'}>Exportar filas aprobadas</button><button class="u-btn u-btn--line" id="exp-exc">Exportar excepciones</button></div>`;
    const csvCell = v => /[",;\n]/.test(v) ? '"' + String(v).replace(/"/g, '""') + '"' : v;
    const descargar = (nombre, filasOut) => {
      const head = ['codigo_local', 'titulo', 'envase_declarado', 'ean', 'resultado', 'id_usku', 'detalle'];
      const body = filasOut.map(r => [r.fila.codigo_local || '', r.titulo, r.envaseDecl, r.ean, r.etiqueta, r.producto ? r.producto.id : '', r.detalle].map(csvCell).join(','));
      const blob = new Blob(['\ufeff' + [head.join(',')].concat(body).join('\n')], { type: 'text/csv;charset=utf-8' });
      const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = nombre; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    };
    const fecha = new Date().toISOString().slice(0, 10);
    $('#exp-ok').onclick = () => descargar('usku-aprobadas-' + fecha + '.csv', res.filter(r => r.estado === 'exact'));
    $('#exp-exc').onclick = () => descargar('usku-excepciones-' + fecha + '.csv', res.filter(r => r.estado !== 'exact'));
  }

  function vistaDesarrolladores() {
    const inicial = '/v1/productos?ean=7802920007410';
    main.innerHTML = `
      ${crumb(['Desarrolladores', 'API de solo consulta'])}
      <h1 class="page-title">Respuestas con <em>evidencia.</em></h1>
      <div class="dev">
        <div class="code">
          <form id="api" aria-label="Probar la API de ejemplo"><span class="verb">GET</span><label class="visually-hidden" for="req">Ruta de la consulta</label><input id="req" value="${inicial}" spellcheck="false" autocomplete="off"><button>Enviar</button></form>
          <div class="status" id="api-status" aria-live="polite"></div>
          <pre id="api-out" tabindex="0" aria-label="Respuesta JSON"></pre>
          <div class="examples" aria-label="Ejemplos">
            <button type="button" data-q="/v1/productos?ean=7802920007410">ean Edge</button>
            <button type="button" data-q="/v1/productos?q=Colun semidescremada sin lactosa 1 L">q ambigua</button>
            <button type="button" data-q="/v1/productos?ean=7802920007411">ean inválido</button>
            <button type="button" data-q="/v1/productos?id=CL-LCH-011">id sin EAN</button>
          </div>
        </div>
        <div class="assistant">
          <span class="u-label">Respuesta del asistente</span>
          <blockquote id="asistente"></blockquote>
          <h3>Si solo recibimos «Colun 1 L»</h3>
          <p>Primero se pregunta por la variedad. Si quedan dos envases posibles, se solicita el código o se muestran ambos. Los campos sin datos se devuelven como null.</p>
          <div class="btns"><a class="link link--action" id="ver-prod" href="#/">Ver producto ${ARROW}</a><a class="link link--action" href="#/como-funciona">Cómo funciona ${ARROW}</a></div>
          <p class="small">Las consultas por ean o id llegan al servidor (api/v1/productos.php). La búsqueda por texto (q) se resuelve en el navegador. Es solo lectura.</p>
        </div>
      </div>`;
    const run = async path => {
      const m = String(path).trim().match(/^\/v1\/productos\??(.*)$/);
      let r, origen = 'simulación local';
      if (!m) r = { status: 404, body: { error: 'Ruta no disponible. Usa /v1/productos?ean=…, ?q=… o ?id=…' } };
      else if (API && !new URLSearchParams(m[1]).has('q')) {
        try { const res = await fetch(API + '?' + m[1], { headers: { Accept: 'application/json' } }); r = { status: res.status, body: await res.json() }; origen = 'servidor'; }
        catch (e) { r = U.apiProductos(new URLSearchParams(m[1])); }
      } else r = U.apiProductos(new URLSearchParams(m[1]));
      $('#api-status').textContent = 'HTTP ' + r.status + ' · application/json · ' + origen;
      $('#api-out').innerHTML = esc(JSON.stringify(r.body, null, 2)).replace(/(&quot;(precio_clp|stock)&quot;: null)/g, '<span class="k-null">$1</span>');
      const b = r.body;
      let t;
      if (b.id_piloto) t = `«El código corresponde a ${b.envase ? 'la caja ' + b.envase + ' de ' : ''}${b.volumen_ml >= 1000 ? 'un litro' : b.volumen_ml + ' ml'}. ${b.tiendas_mismo_ean.length >= 2 ? 'Dos tiendas indican el mismo EAN.' : b.tiendas_mismo_ean.length ? 'Una tienda indica el mismo EAN.' : 'Aún no hay tiendas con el mismo código.'}${b.estado === 'ean_candidato' ? ' El EAN es candidato: falta la etiqueta.' : b.estado === 'sin_ean' ? ' No hay EAN corroborado.' : ''} Falta confirmar el precio y la disponibilidad».`;
      else if (b.estado === 'ambiguo') t = `«Hay ${b.opciones.length} presentaciones posibles. Necesito ${b.falta.join(', ')} para elegir una».`;
      else if (b.estado === 'no_confirmado') t = `«No puedo confirmar el código. ${b.motivo}»`;
      else t = '«No encontré esa presentación en el piloto».';
      $('#asistente').textContent = t;
      $('#ver-prod').href = b.id_piloto ? '#/producto/' + b.id_piloto : b.opciones ? '#/eleccion/' + b.opciones.map(o => o.id_piloto).join(',') : '#/';
    };
    $('#api').onsubmit = e => { e.preventDefault(); run($('#req').value); };
    main.querySelectorAll('.examples button').forEach(b => b.onclick = () => { $('#req').value = b.dataset.q; run(b.dataset.q); });
    run(inicial);
  }

  function vistaComo() {
    main.innerHTML = `
      ${crumb(['Arquitectura propuesta', 'Piloto Chile'])}
      <h1 class="page-title">Cómo funciona <em>USKU</em></h1>
      <p class="lead" style="margin:-12px 0 40px">Cada presentación tiene una ficha que se puede consultar, compartir y verificar.</p>
      <div class="map">
        <section><div class="num"><span>01</span><span>Público</span></div><h2>Buscar y comparar</h2><dl><dt><a href="#/">/buscar</a></dt><dd>Nombre, enlace o código.</dd><dt><a href="#/producto/CL-LCH-008">/producto/{usku}</a></dt><dd>Envase, EAN y evidencia.</dd><dt><a href="#/tiendas/CL-LCH-008">/ofertas</a></dt><dd>Tiendas y condiciones.</dd></dl></section>
        <section><div class="num"><span>02</span><span>Empresas</span></div><h2>Revisar catálogos</h2><dl><dt><a href="#/empresas">/empresas</a></dt><dd>Servicio y acceso al panel.</dd><dt>/panel/lotes</dt><dd>Importación y revisión.</dd><dt>/panel/historial</dt><dd>Versiones y exportaciones.</dd></dl></section>
        <section><div class="num"><span>03</span><span>Integraciones</span></div><h2>Consultar por API</h2><dl><dt><a href="#/desarrolladores">/desarrolladores</a></dt><dd>Guías y ejemplos de uso.</dd><dt>/v1/productos</dt><dd>Identidad y ambigüedades.</dd><dt>/v1/ofertas</dt><dd>Datos vigentes por tienda.</dd></dl></section>
      </div>
      <div class="map-foot">
        <div><h3>Reglas</h3><p><b>Exacto:</b> mismo GTIN válido sin contradicción, o verificación independiente. <b>Distinto:</b> un atributo verificado difiere o hay dos GTIN válidos distintos. <b>No confirmado:</b> falta evidencia, el código falla o se contradice. El nombre por sí solo no basta.</p></div>
        <div><h3>Administración</h3><p><code>/admin</code>Permisos, fuentes, correcciones e historial de decisiones.</p></div>
        <div><h3>Primera versión</h3><p>Probar búsqueda, fichas y revisión de catálogos. Activar precios con ofertas vigentes por comuna y abrir la API tras validar los datos.</p></div>
      </div>
      <h2 style="font-size:30px;margin:48px 0 18px">Estado del piloto</h2>
      <table class="t status-table">
        <thead><tr><th scope="col">Decisión</th><th scope="col">Evidencia al último corte</th><th scope="col">Qué falta</th></tr></thead>
        <tbody>
          <tr><td class="name">¿Hay una base de trabajo?</td><td data-th="Evidencia">20 fichas, seis EAN documentados y cuatro candidatos.</td><td data-th="Qué falta">Confirmar las cuatro etiquetas.</td></tr>
          <tr><td class="name">¿Se puede explicar un cruce real?</td><td data-th="Evidencia">CL-LCH-008 con 7802920007410 en Super81 y Distribuidora Cheamado.</td><td data-th="Qué falta">Que un tercero reproduzca la decisión sin ayuda.</td></tr>
          <tr><td class="name">¿Supera al proceso actual?</td><td data-th="Evidencia">15 casos de desarrollo resueltos. Sin medición ciega.</td><td data-th="Qué falta">40 intentos sobre 20 pares nuevos y control por GTIN.</td></tr>
          <tr><td class="name">¿Se puede vender y repetir?</td><td data-th="Evidencia">Sin ventas acreditadas.</td><td data-th="Qué falta">Dos empresas pagan la segunda carga.</td></tr>
        </tbody>
      </table>`;
  }

  function vista404() {
    main.innerHTML = `<h1 class="page-title">No encontramos <em>esa página.</em></h1><a class="u-btn" href="#/">Volver a buscar ${ARROW}</a>`;
  }

  /* ---------- Enrutado ---------- */
  const NAV = { '': 'buscar', producto: 'buscar', eleccion: 'buscar', tiendas: 'buscar', empresas: 'empresas', desarrolladores: 'desarrolladores', 'como-funciona': 'como' };
  const TITULOS = { '': '¿Es el mismo producto?', producto: 'Ficha', eleccion: '¿Cuál es tu caja?', tiendas: 'Tiendas', empresas: 'Revisión de catálogo', desarrolladores: 'Desarrolladores', 'como-funciona': 'Cómo funciona' };
  function route() {
    const h = location.hash.replace(/^#\/?/, '');
    const [path, qs] = h.split('?');
    const [seg, arg] = path.split('/');
    const params = new URLSearchParams(qs || '');
    if (h.startsWith('socios')) return;
    document.querySelectorAll('[data-nav]').forEach(a => a.dataset.nav === NAV[seg] ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
    const ids = (arg || '').split(',').filter(Boolean);
    switch (seg) {
      case '': vistaInicio(params); break;
      case 'producto': vistaProducto(arg); break;
      case 'eleccion': vistaEleccion(ids); break;
      case 'tiendas': vistaTiendas(ids); break;
      case 'empresas': vistaEmpresas(); break;
      case 'desarrolladores': vistaDesarrolladores(); break;
      case 'como-funciona': vistaComo(); break;
      default: vista404();
    }
    document.title = 'USKU · ' + (TITULOS[seg] || 'Página no encontrada');
    if (route.ready) { window.scrollTo(0, 0); main.focus({ preventScroll: true }); }
    route.ready = true;
  }
  window.addEventListener('hashchange', route);
  route();
})();
