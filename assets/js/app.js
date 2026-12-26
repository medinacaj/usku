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
  const EJEMPLO = 'Leche entera Colun 1 L';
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

  // EAN-13 dibujado según el estándar: se puede escanear desde la pantalla
  function barras(ean) {
    const e = String(ean || '').padStart(13, '0');
    if (!/^\d{13}$/.test(e)) return '';
    const L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
    const inv = s => s.replace(/./g, c => c === '0' ? '1' : '0'), R = L.map(inv), G = R.map(s => s.split('').reverse().join(''));
    const par = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'][e[0]];
    const bits = '101' + e.slice(1, 7).split('').map((d, i) => (par[i] === 'L' ? L : G)[d]).join('') + '01010' + e.slice(7).split('').map(d => R[d]).join('') + '101';
    return bits.split('').map((b, i) => b === '1' ? `<rect x="${i}" width="1.02" height="44"/>` : '').join('');
  }
  function etiqueta(p) {
    const partir = (t, n) => { const l = ['']; String(t).split(' ').forEach(w => { if ((l[l.length - 1] + ' ' + w).trim().length > n) l.push(w); else l[l.length - 1] = (l[l.length - 1] + ' ' + w).trim(); }); return l.filter(Boolean); };
    let ls = partir(U.nombre(p), 19); if (ls.length > 5) { ls = ls.slice(0, 5); ls[4] = ls[4].slice(0, 17) + '…'; }
    const corta = (t, n) => t.length > n ? t.slice(0, n - 1) + '…' : t;
    return `<svg viewBox="0 0 240 340" role="img" aria-label="Etiqueta de referencia: ${esc(p.marca)} ${esc(U.nombre(p))}">
      <rect x="20" y="10" width="200" height="320" rx="14" fill="#FBFAF6" stroke="#D8D6CD"/>
      <text x="36" y="42" font-family="DM Mono, monospace" font-size="9" letter-spacing="1" fill="#62615C">${esc(corta(String(p.rubro || p.categoria || '').toUpperCase(), 28))}</text>
      <text x="36" y="72" font-family="Bodoni Moda, Georgia, serif" font-style="italic" font-size="${String(p.marca).length > 12 ? 19 : 26}" fill="#BF3814">${esc(corta(String(p.marca), 20))}</text>
      ${ls.map((l, i) => `<text x="36" y="${100 + i * 21}" font-family="Manrope, sans-serif" font-weight="700" font-size="16" fill="#1C1C1B">${esc(corta(l, 20))}</text>`).join('')}
      <text x="36" y="222" font-family="DM Sans, sans-serif" font-size="14" fill="#62615C">${esc(U.medida(p))}</text>
      ${p.ean && p.ean.length !== 8 ? `<rect x="36" y="238" width="168" height="78" fill="#fff"/><g transform="translate(48 246) scale(1.52 1.1)" fill="#1C1C1B" shape-rendering="crispEdges">${barras(p.ean)}</g>` : ''}
      <text x="120" y="311" text-anchor="middle" font-family="DM Mono, monospace" font-size="11" letter-spacing="1" fill="#1C1C1B">${esc(p.ean || 'Sin código')}</text>
    </svg>`;
  }
  const dibujo = p => U.esLeche(p) ? carton(p) : etiqueta(p);

  /* ---------- Catálogo completo en el servidor ---------- */
  const API_CAT = API ? API.replace(/productos\.php$/, 'catalogo.php') : null;
  const num = n => Number(n).toLocaleString('es-CL');
  async function pedir(params) {
    if (!API_CAT) throw new Error('sin servidor');
    const r = await fetch(API_CAT + '?' + new URLSearchParams(params), { headers: { Accept: 'application/json' } });
    if (!r.ok) throw new Error('HTTP ' + r.status);
    const d = await r.json();
    U.agregar(d);
    return d;
  }
  const SIN_RED = 'No pudimos consultar el catálogo. Revisa tu conexión e inténtalo de nuevo.';
  // Trae las fichas que falten. Devuelve false si la persona ya cambió de página.
  let turno = 0;
  async function asegurar(ids) {
    const faltan = ids.filter(id => !U.porId(id));
    if (!faltan.length) return true;
    const yo = turno;
    main.innerHTML = '<p class="muted" role="status">Buscando la ficha…</p>';
    try { await pedir({ ids: faltan.join(',') }); }
    catch (e) { if (yo === turno) main.innerHTML = `<p class="u-state" data-error role="alert">${SIN_RED}</p>`; return false; }
    return yo === turno;
  }
  const UNIDAS = { mismo_ean: 'Mismo código de barras', revisada: 'Revisada por una persona', automatica: 'Coinciden marca, nombre y medida' };
  const VERIF = { documentado: ['exact', 'Código documentado'], candidato: ['review', 'Por confirmar'], sin_verificar: ['', 'Sin verificar'] };
  // Precios vigentes, del más bajo al más alto, en las tiendas donde el producto está confirmado y no figura sin stock. Uno por tienda
  function preciosDe(p) {
    const por = new Map();
    U.ofertasDe(p.id).filter(o => UNIDAS[o.identidad]).forEach(o => (o.precios || []).forEach(x => {
      if (x.producto === p.id && x.vigente && x.stock !== 'sin_stock' && !(por.has(o.tienda) && por.get(o.tienda).precio <= x.precio)) por.set(o.tienda, { precio: x.precio, tienda: o.tienda, url: o.url, capturado: x.capturado, oferta: o.id, promos: (x.promos || []).length });
    }));
    return Array.from(por.values()).sort((a, b) => a.precio - b.precio || a.tienda.localeCompare(b.tienda));
  }
  const mejorPrecio = p => preciosDe(p)[0] || null;
  function tablaProductos(ps, sin) {
    const fuera = new Set(sin || []);
    const cols = [
      ['marca', 'Marca', p => esc(p.marca)],
      ['medida', 'Medida', p => (p.ml || p.g || p.cuenta || U.esLeche(p) ? esc(U.medida(p)) : '') + (p.envase ? ' · ' + esc(U.envaseTexto(p)) : ''), 'med'],
      ['rubro', 'Rubro', p => esc(p.rubro || p.categoria || '')],
      ['codigo', 'Código de barras', p => { const v = VERIF[p.estadoEan] || ['', 'Sin código']; return p.ean ? `<code class="u-code">${esc(p.ean)}</code>${p.estadoEan === 'sin_verificar' ? '' : chip(v[0], v[1])}` : '<span class="muted">Sin código</span>'; }, 'med'],
      ['tiendas', 'Tiendas', p => Array.from(new Set(U.ofertasDe(p.id).filter(o => UNIDAS[o.identidad]).map(o => o.tienda))).map(esc).join(', ')],
      ['precio', 'Precio más bajo', p => { const m = mejorPrecio(p); return m ? `<b class="price">${clp(m.precio)}</b>` : ''; }, 'num']
    ].filter(c => !fuera.has(c[0]));
    return `<table class="t cat"><thead><tr><th scope="col">Producto</th>${cols.map(c => `<th scope="col" class="${c[3] || ''}">${c[1]}</th>`).join('')}</tr></thead>
      <tbody>${ps.map(p => `<tr><td class="name"><a href="#/producto/${encodeURIComponent(p.id)}">${esc(U.nombre(p))}</a></td>${cols.map(c => { const v = c[2](p); return `<td data-th="${c[1]}" class="${c[3] || ''}${v ? '' : ' vacia'}">${v || '<span class="muted" aria-label="Sin dato">—</span>'}</td>`; }).join('')}</tr>`).join('')}</tbody></table>`;
  }
  // Toda la fila abre la ficha, sin estorbar a quien selecciona texto
  main.addEventListener('click', e => { const f = e.target.closest('.cat tbody tr'); if (f && !e.target.closest('a') && !String(window.getSelection())) location.hash = f.querySelector('a').getAttribute('href'); });
  const irCatalogo = f => '#/catalogo?' + new URLSearchParams(Object.entries(f).filter(([, v]) => v && v !== 1));

  async function vistaCatalogo(params) {
    const f = { q: params.get('q') || '', rubro: params.get('rubro') || '', categoria: params.get('categoria') || '', pagina: Math.max(1, parseInt(params.get('pagina'), 10) || 1) };
    const res = DATA.resumen || { total: 0, rubros: [] };
    main.innerHTML = `
      ${crumb(['Catálogo', num(res.total) + ' productos'])}
      <h1 class="page-title">${f.q ? 'Resultados para <em>' + esc(f.q) + '</em>' : f.rubro ? `<em>${esc(f.rubro)}</em>` : 'Todo el <em>catálogo.</em>'}</h1>
      ${f.q || f.rubro ? '' : guia('catalogo')}
      <div class="filtros"><form class="u-search" role="search" aria-label="Buscar en el catálogo">${LUPA}<input type="search" id="cq" autocomplete="off" aria-label="Nombre, marca o código" placeholder="Nombre, marca o código" value="${esc(f.q)}"><button class="u-btn" type="submit">Buscar ${ARROW}</button></form>
      <label class="rubro-sel">Rubro <select id="crub"><option value="">Todos</option>${res.rubros.map(r => `<option value="${esc(r.rubro)}"${r.rubro === f.rubro ? ' selected' : ''}>${esc(r.rubro)} (${num(r.total)})</option>`).join('')}</select></label></div>
      <div id="cats" class="chips"></div>
      <p class="muted" id="cstate" role="status" aria-live="polite">Buscando…</p>
      <div id="clist"></div>
      <nav class="btns" id="cpag" aria-label="Páginas"></nav>`;
    $('form', main).onsubmit = e => { e.preventDefault(); const q = $('#cq').value.trim(); if (/^[\d\s-]{8,18}$/.test(q)) { guardarConsulta(q); location.hash = '#/?q=' + encodeURIComponent(q); } else location.hash = irCatalogo({ q, rubro: f.rubro }); };
    $('#crub').onchange = e => { location.hash = irCatalogo({ q: f.q, rubro: e.target.value }); };
    const yo = turno;
    let d;
    try { d = await pedir(f); } catch (e) { if (yo === turno) $('#cstate').textContent = SIN_RED; return; }
    if (yo !== turno) return;
    $('#cstate').textContent = d.total ? num(d.total) + (d.total === 1 ? ' producto' : ' productos') + (d.paginas > 1 ? ' · página ' + d.pagina + ' de ' + d.paginas : '') : 'No encontramos productos con esas palabras. Prueba con menos palabras o con el código de barras.';
    $('#clist').innerHTML = d.productos.length ? tablaProductos(d.productos, f.rubro ? ['rubro'] : []) + '<p class="muted small">El precio más bajo es el vigente entre las tiendas que venden ese producto. Abre la ficha para ver su fecha y su fuente.</p>' : '';
    if (d.categorias.length > 1) $('#cats').innerHTML = d.categorias.map(c => `<a class="u-chip" href="${esc(irCatalogo({ rubro: f.rubro, categoria: f.categoria === c.categoria ? '' : c.categoria }))}"${f.categoria === c.categoria ? ' aria-current="true"' : ''}>${esc(c.categoria)} ${num(c.total)}</a>`).join('');
    const pag = (n, t) => `<a class="u-btn u-btn--line" href="${esc(irCatalogo(Object.assign({}, f, { pagina: n })))}">${t}</a>`;
    $('#cpag').innerHTML = (d.pagina > 1 ? pag(d.pagina - 1, '← Anterior') : '') + (d.pagina < d.paginas ? pag(d.pagina + 1, 'Siguiente →') : '');
  }

  /* ---------- Componentes ---------- */
  function crumb(items) { return `<div class="crumb">${items.map((t, i) => i === 0 ? `<span class="u-label">${esc(t)}</span>` : `<span>${esc(t)}</span>`).join('')}</div>`; }
  function chip(estado, texto) { return `<span class="u-chip"${estado ? ` data-status="${estado}"` : ''}>${esc(texto)}</span>`; }
  function titulo(p) {
    if (p.nombre) return `${esc(p.nombre)} <small>/ ${esc(U.medida(p))}</small>`;
    if (!U.esLeche(p)) return `${esc(p.categoria.charAt(0).toUpperCase() + p.categoria.slice(1))} <em>${esc(p.variedad || p.marca)}</em> <small>/ ${esc(U.medida(p))}</small>`;
    const base = 'Leche ' + p.grasa;
    const em = p.linea === 'natural' ? (p.sabor || 'natural') : p.linea === 'zerolacto' ? 'Zerolacto' : p.linea === 'cremosa' ? 'Cremosa' : 'sin lactosa';
    return `${esc(base)} <em>${esc(em)}</em> <small>/ ${esc(U.medida(p))}</small>`;
  }
  function hermanos(p) {
    return DATA.catalogo.filter(o => o.id !== p.id && U.clave(o) === U.clave(p));
  }

  /* ---------- Guías animadas: para qué sirve cada sección (assets/js/guias.js) ---------- */
  const guia = id => `<div data-guia="${id}" data-plegable></div>`;
  const animar = () => { if (window.USKUGuias) window.USKUGuias.montar(main); };

  /* ---------- Vistas ---------- */
  function vistaInicio(params) {
    main.innerHTML = `
    <div class="home">
      <div class="left">
        ${crumb(['Piloto Chile', DATA.resumen ? num(DATA.resumen.total) + ' productos' : 'Catálogo en revisión'])}
        <h1 class="u-title">Compra en línea <em>el producto correcto.</em></h1>
        <p class="lead">Pega el enlace o escribe el nombre de lo que vas a comprar. USKU confirma qué producto es y en qué otras tiendas está exactamente el mismo.</p>
        <ol class="steps"><li><b>Busca</b> un producto</li><li><b>Confirma</b> que es ese</li><li><b>Compra</b> sin confundirte</li></ol>
        <form class="u-search" role="search" aria-label="Buscar producto" novalidate>
          ${LUPA}
          <input id="q" type="search" name="q" autocomplete="off" placeholder="Nombre, enlace o código" aria-label="Nombre, enlace o código" aria-describedby="feedback" value="${esc(state.consulta)}">
          <button class="u-icon" type="button" id="scan" aria-label="Escanear código de barras">${SCAN}</button>
          <button class="u-btn" type="submit">Buscar ${ARROW}</button>
        </form>
        <div class="u-state" id="feedback" role="status" aria-live="polite"></div>
        <div class="try"><span>Prueba con</span><button class="link" type="button" id="try">${esc(EJEMPLO)} ${EXT}</button></div>
        <p class="free">Gratis y sin registro</p>
        <div class="results" id="results"></div>
        ${DATA.resumen && DATA.resumen.rubros.length > 1 ? `<div class="chips" aria-label="Rubros">${DATA.resumen.rubros.filter(r => r.rubro !== 'Por clasificar').map(r => `<a class="u-chip" href="${esc(irCatalogo({ rubro: r.rubro }))}">${esc(r.rubro)}</a>`).join('')}</div>` : ''}
      </div>
      <div class="lado">
        <div data-guia="buscar" class="guia--alta"></div>
        <a class="link link--action" href="#/como-funciona">Ver para qué sirve cada sección ${ARROW}</a>
        <aside class="u-panel" id="panel" aria-live="polite"></aside>
      </div>
    </div>`;
    panelProyecto();
    const form = $('form', main), q = $('#q'), fb = $('#feedback');
    const msg = (t, bad) => { fb.textContent = t; fb.toggleAttribute('data-error', !!bad); q.setAttribute('aria-invalid', String(!!bad)); };
    form.onsubmit = e => { e.preventDefault(); buscar(q.value, msg); };
    q.oninput = () => { busqueda++; msg(''); $('#results').innerHTML = ''; };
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
      <a href="#socios" id="socios" aria-expanded="false" aria-controls="panel">Socios e inversionistas</a>`;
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

  /* ---------- Comprobar una publicación (assets/js/verificar.js) ---------- */
  const V = API && window.USKUVerificar;
  const kit = () => { const yo = turno; return { esc, crumb, ARROW, EXT, CHECK, api: API.replace('productos.php', 'resolve-product.php'), vigente: () => yo === turno }; };

  // Qué responde: el motor local si la consulta es de las fichas revisadas; si no, el servidor en todo el catálogo
  async function resolver(texto) {
    const raw = texto.trim(), r = U.identificar(raw);
    if (!raw || !API_CAT) return r;
    if (V && V.tieneEnlace(raw)) return { tipo: 'publicacion' };
    if (r.tipo === 'no_confirmado') {
      if (!r.fuera) return r;
      const d = await pedir({ eans: r.codigo });
      return d.productos.length ? { tipo: 'ficha', producto: d.productos[0] } : r;
    }
    if (r.via === 'ean' || r.via === 'codigo_usku' || r.via === 'enlace' || r.via === 'enlace_fuente') return r;
    let q = raw;
    if (/^https?:\/\//i.test(raw)) { try { q = decodeURIComponent(new URL(raw).pathname).split('/').filter(Boolean).pop() || ''; } catch (e) { q = ''; } q = q.replace(/\.\w+$/, '').replace(/[-_]+/g, ' ').trim(); if (!q) return r; }
    // Si calzan varias presentaciones, la tabla del catálogo las muestra con sus tiendas y precios
    if (U.esDelPiloto(q) && r.tipo !== 'sin_resultados' && r.tipo !== 'variedad') return r;
    const d = await pedir({ q });
    if (d.total === 1) return { tipo: 'ficha', producto: d.productos[0] };
    // Un título copiado de una tienda trae palabras de más o de menos: se comprueba dato por dato
    if (V && q.split(/\s+/).length >= 4) {
      const c = await V.preguntar(kit(), raw);
      if (['CONFIRMED', 'CONSISTENT'].includes(c.certainty) || (!d.total && c.certainty === 'MISSING_DATA')) return { tipo: 'publicacion' };
    }
    if (d.total) return { tipo: 'lista', q };
    // Frases largas («Colun entera de litro, no la sin lactosa»): el motor local entiende exclusiones
    if (r.tipo === 'variedad' || (r.consulta && Object.keys(r.consulta.attrs).length >= 2)) return r;
    return { tipo: 'sin_resultados', mensaje: 'No encontramos ese producto. Prueba con menos palabras, con la marca o con el código de barras.' };
  }
  let busqueda = 0;
  async function buscar(texto, msg) {
    const yo = ++busqueda, pagina = turno;
    $('#results').innerHTML = '';
    if (texto.trim()) msg('Buscando…');
    let r;
    try { r = await resolver(texto); } catch (e) { if (yo === busqueda && pagina === turno) msg(SIN_RED, true); return; }
    if (yo !== busqueda || pagina !== turno) return; // hubo otra búsqueda o cambió de página
    const res = $('#results');
    if (r.tipo === 'vacio') { msg(r.mensaje, true); $('#q').focus(); return; }
    guardarConsulta(texto.trim());
    if (r.tipo === 'publicacion') { location.hash = V.ruta(texto.trim()); return; }
    if (r.tipo === 'ficha') { location.hash = '#/producto/' + encodeURIComponent(r.producto.id); return; }
    if (r.tipo === 'lista') { location.hash = irCatalogo({ q: r.q }); return; }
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
      if (API_CAT) res.innerHTML += `<a class="link link--action" href="${esc(irCatalogo({ q: texto.trim() }))}">Buscar también en todo el catálogo ${ARROW}</a>`;
      return;
    }
    msg(r.mensaje, true);
  }

  async function vistaEleccion(ids) {
    if (!await asegurar(ids)) return;
    const ops = ids.map(U.porId).filter(Boolean);
    if (!ops.length) return vista404();
    const p = ops[0];
    main.innerHTML = `
      ${crumb([p.marca, U.nombre(p).replace(/^Leche /, ''), U.medida(p)])}
      <h1 class="page-title">Elige el que <em>buscas.</em></h1>
      <p class="lead" style="margin:-12px 0 26px">Se vende en ${ops.length} envases distintos. Cada uno tiene su propio código.</p>
      ${tablaProductos(ops, ['marca', 'rubro'])}`;
  }

  async function vistaProducto(id) {
    if (!await asegurar([id])) return;
    const p = U.porId(id);
    if (!p) return vista404();
    const ofs = U.ofertasDe(p.id);
    const herm = hermanos(p);
    const precios = preciosDe(p), mejor = precios[0];
    // Primero qué producto es y en qué se basa cada coincidencia; el precio va después, tienda por tienda
    const tiendas = f => new Set(ofs.filter(f).map(o => o.tienda)).size, total = tiendas(o => UNIDAS[o.identidad]);
    const base = Object.keys(UNIDAS).map(k => [tiendas(o => o.identidad === k), UNIDAS[k]]).filter(x => x[0]);
    const dudosas = tiendas(o => !UNIDAS[o.identidad]);
    const bloque = `<div class="prueba"><span class="card-label">Identidad</span>
        <h2>${total > 1 ? `El mismo producto en ${total}&nbsp;tiendas` : total ? 'Confirmado en una tienda' : 'Aún sin tiendas confirmadas'}</h2>
        ${base.length ? `<ul>${base.map(x => `<li>${CHECK}<span>${x[1]} <small>${x[0] === 1 ? '1 tienda' : x[0] + ' tiendas'}</small></span></li>`).join('')}</ul>` : ''}
        ${dudosas ? `<p class="muted">${dudosas === 1 ? 'Otra tienda publica' : 'Otras ' + dudosas + ' tiendas publican'} algo parecido. Falta confirmar que sea el mismo.</p>` : total ? '' : '<p class="muted">Ninguna de las tiendas que leemos lo tiene publicado.</p>'}</div>`;
    const eanRow = p.ean
      ? `<code class="u-code">${esc(p.ean)}</code>${p.estadoEan === 'candidato' ? chip('review', 'Candidato') : p.estadoEan === 'sin_verificar' ? chip('', 'Sin verificar') : ''}`
      : chip('', 'No corroborado');
    const fuentes = p.fuentes.map(f => `<a class="link" href="${esc(f.url)}" target="_blank" rel="noopener">${esc(f.nombre)} ${EXT}</a>`).join('');
    main.innerHTML = `
      <div class="ficha">
        <figure>
          <div class="art art--${(p.envase || p.envaseCandidato || 'none').toLowerCase()}">${dibujo(p)}</div>
          <figcaption class="u-label" style="display:block">${U.esLeche(p) ? 'Ilustración' : 'Etiqueta'} de referencia</figcaption>
        </figure>
        <div>
          ${crumb([p.marca, p.envase ? U.envaseTexto(p) : U.medida(p)])}
          <h1>${titulo(p)}</h1>
          ${bloque}
          <div class="facts">
            <div class="u-row"><span>Código USKU</span><code class="u-code">${esc(p.id)}</code></div>
            <div class="u-row"><span>Código de barras</span><span class="right">${eanRow}</span></div>
            ${p.rubro && !U.esLeche(p) ? `<div class="u-row"><span>Rubro</span><span class="right"><a class="link" href="${esc(irCatalogo({ rubro: p.rubro }))}">${esc(p.rubro)}</a></span></div>` : ''}
            <div class="u-row"><span>Envase</span><span class="right">${esc(U.envaseTexto(p))}</span></div>
            <div class="u-row"><span>Fuente</span><span class="right">${fuentes}</span></div>
          </div>
          ${p.estadoEan === 'candidato' ? `<p class="u-state" style="margin:-18px 0 24px">El código proviene del texto indexado de la ficha del fabricante. Falta comprobarlo con la etiqueta antes de aprobarlo.</p>` : ''}
          ${p.estadoEan === 'sin_verificar' ? `<p class="u-state" style="margin:-18px 0 24px">Datos de una carga sin verificar. Pueden tener errores: compáralos con la etiqueta antes de usarlos.</p>` : ''}
          ${p.packTienda ? `<p class="u-state" style="margin:-18px 0 24px">Pack armado por la tienda. No se supone que el código de la unidad sea el del pack.</p>` : ''}
        </div>
      </div>
      ${ofs.some(o => o.identidad !== 'ambigua') ? `<section class="donde"><h2>Dónde está el mismo</h2>${tablaTiendas(p)}${mejor && precios.length > 1 ? `<p class="muted">Precio vigente más bajo: ${clp(mejor.precio)} en ${esc(mejor.tienda)}. ${precios.some(x => x.promos) ? 'No cuenta las ofertas de socios ni por cantidad. ' : ''}No incluye despacho.</p>` : ''}</section>` : ''}
      ${V ? '<section class="donde" id="comprobar"></section>' : ''}
      ${herm.length ? `<section class="donde"><h2>En otro envase</h2>${tablaProductos(herm, ['marca', 'rubro'])}</section>` : ''}
      <section id="parecidos"></section>`;
    if (V) V.bloque($('#comprobar'), p.id, kit());
    if (!API_CAT) return;
    const yo = turno;
    try {
      const d = await pedir({ parecidos: p.id });
      if (yo !== turno || !d.productos.length) return;
      $('#parecidos').innerHTML = `<h2>Parecidos, con otro código</h2><p class="muted">Son de la misma marca y categoría, pero no son el mismo producto.</p>${tablaProductos(d.productos, ['marca', 'rubro'])}`;
    } catch (e) { /* la ficha ya está completa sin esta sección */ }
  }

  // Ofertas con condiciones: cuántas hay que llevar y quién puede usarlas
  const QUIEN = { todos: 'para cualquiera', club: 'con Club Unimarc', prime: 'con Jumbo Prime', tarjeta: 'con Tarjeta Cencosud' };
  const promos = pr => (pr.promos || []).map(x => `<span class="note"><b>${x.cantidad > 1 ? `Llevando ${x.cantidad}: ${clp(x.total)}` : clp(x.total)}</b>${x.cantidad > 1 ? ` (${clp(x.unidad)} cada uno)` : ''} ${esc(QUIEN[x.quien] || 'con condiciones')}</span>`).join('');
  function precioCelda(o, p) {
    const pr = (o.precios || []).find(x => x.producto === p.id);
    if (!UNIDAS[o.identidad]) return '<span class="muted">Identidad sin confirmar</span>';
    if (!pr) return '<span class="muted">Sin verificar</span>';
    const stock = { disponible: 'Disponible', sin_stock: 'Sin stock', sin_dato: 'Stock sin dato' }[pr.stock] || pr.stock;
    return `<b class="price">${clp(pr.precio)}</b>${pr.vigente === false ? ' ' + chip('', 'Precio antiguo') : ''}${pr.tipo === 'promocional' ? ' ' + chip('review', 'Promoción') : ''}${promos(pr)}<span class="note">${esc(stock)} · ${esc(pr.comuna)} · ${esc(fechaCorta(pr.capturado))} · <a href="${esc(pr.fuente)}" target="_blank" rel="noopener">fuente</a>${pr.despacho ? ' · ' + esc(pr.despacho) : ''}</span>`;
  }
  // Qué se comparó entre la publicación y la ficha. Solo aparece si el servidor lo entrega
  function evidenciaTexto(o) {
    const lista = e => (o.evidencia || []).filter(x => x.estado === e).map(x => x.atributo).join(', ');
    return [['igual', 'Igual'], ['falta', 'La tienda no lo dice'], ['distinto', 'Distinto']].filter(x => lista(x[0])).map(x => `<span class="note">${x[1]}: ${esc(lista(x[0]))}</span>`).join('');
  }
  function tablaTiendas(p) {
    // Primero la coincidencia más firme; a igual firmeza, el precio vigente más bajo
    const firme = Object.keys(UNIDAS), orden = preciosDe(p);
    const lugar = o => (firme.indexOf(o.identidad) + 1 || 9) * 100 + (orden.findIndex(x => x.oferta === o.id) + 1 || 99);
    const ofs = U.ofertasDe(p.id).filter(o => o.identidad !== 'ambigua').sort((a, b) => lugar(a) - lugar(b));
    if (!ofs.length) return `<p class="muted" style="margin-bottom:34px">El piloto aún no cuenta con una oferta observada para esta presentación.</p>`;
    return `<table class="t precios">
      <thead><tr><th scope="col">Tienda</th><th scope="col">¿Es el mismo?</th><th scope="col">Precio y stock</th><th scope="col">Fuente</th></tr></thead>
      <tbody>${ofs.map(o => `<tr>
        <td class="name">${esc(o.tienda)}${o.titulo ? `<span class="note">Lo publica como «${esc(o.titulo)}»</span>` : ''}${o.nota ? `<span class="note">${esc(o.nota)}</span>` : ''}</td>
        <td data-th="¿Es el mismo?">${o.identidad === 'mismo_ean' ? `<span class="ok">${CHECK} ${UNIDAS.mismo_ean}</span>` : UNIDAS[o.identidad] ? chip('', UNIDAS[o.identidad]) : chip('review', 'Sin confirmar')}${evidenciaTexto(o)}</td>
        <td data-th="Precio y stock">${precioCelda(o, p)}</td>
        <td data-th="Fuente"><a class="link" href="${esc(o.url)}" target="_blank" rel="noopener">Abrir ficha ${EXT}</a></td>
      </tr>`).join('')}</tbody></table>`;
  }

  async function vistaTiendas(ids) {
    if (!await asegurar(ids)) return;
    const ps = ids.map(U.porId).filter(Boolean);
    if (!ps.length) return vista404();
    const p = ps[0];
    const varios = ps.length > 1;
    const h1 = varios ? 'Cada caja, <em>por separado.</em>' : 'Dónde <em>comprarlo.</em>';
    let html = `${crumb([p.marca, U.esLeche(p) ? (p.linea === 'natural' ? p.grasa : p.linea) : (p.variedad || p.categoria), U.medida(p)])}<h1 class="page-title">${h1}</h1>${guia('tiendas')}`;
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
    html += `<p class="muted">Los precios no incluyen despacho.</p>`;
    main.innerHTML = html;
    animar();
  }

  function vistaEmpresas() {
    main.innerHTML = `
      ${crumb(['Empresas', 'Espacio privado'])}
      <h1 class="page-title">Revisión de <em>catálogo.</em></h1>
      ${guia('empresas')}
      <div class="batch">
        <div>
          <label for="csv">Lote CSV (codigo_local, titulo, envase_declarado, ean)</label>
          <textarea id="csv" spellcheck="false" aria-describedby="csv-help">${esc(state.lote || LOTE_EJEMPLO)}</textarea>
          <p id="csv-help" class="muted small" style="margin-top:8px">El archivo se procesa en este navegador. Solo los códigos de barras se consultan al catálogo de USKU. No incluyas datos de compradores.</p>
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

  async function revisarLote(texto, silencioso) {
    state.lote = texto;
    const st = $('#lote-state'), out = $('#lote-res');
    const { filas, cabecera } = U.parseCSV(texto);
    if (!filas.length) { st.textContent = 'El lote está vacío o le falta la fila de encabezados.'; st.setAttribute('data-error', ''); out.innerHTML = ''; return; }
    if (!cabecera.some(h => /titulo|nombre/.test(h)) && !cabecera.some(h => /ean|gtin/.test(h))) { st.textContent = 'Faltan las columnas titulo o ean.'; st.setAttribute('data-error', ''); return; }
    st.removeAttribute('data-error');
    // Los códigos que no están entre las fichas revisadas se consultan al servidor, sin enviar títulos ni códigos locales
    const eans = Array.from(new Set(filas.map(f => (f.ean || f.gtin || '').replace(/\D/g, '')).filter(e => U.eanValido(e) && !U.porEan(e))));
    const pagina = turno;
    if (eans.length && API_CAT) {
      st.textContent = 'Consultando ' + num(eans.length) + ' códigos…';
      try { for (let i = 0; i < eans.length; i += 100) await pedir({ eans: eans.slice(i, i + 100).join(',') }); }
      catch (e) { st.textContent = SIN_RED; st.setAttribute('data-error', ''); return; }
      if (pagina !== turno || state.lote !== texto) return;
      st.textContent = '';
    }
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
      ${guia('desarrolladores')}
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
            <button type="button" data-q="/v1/resolve-product?query_title=Leche Colun descremada sin lactosa 1 L">resolver un título</button>
            <button type="button" data-q="/v1/resolve-product?query_title=Leche Colun entera sin lactosa 1 L&expected_id=CL-LCH-008">¿es el mismo?</button>
          </div>
        </div>
        <div class="assistant">
          <span class="u-label">Respuesta del asistente</span>
          <blockquote id="asistente"></blockquote>
          <h3>Si solo recibimos «Colun 1 L»</h3>
          <p>Primero se pregunta por la variedad. Si quedan dos envases posibles, se solicita el código o se muestran ambos. Los campos sin datos se devuelven como null.</p>
          <div class="btns"><a class="link link--action" id="ver-prod" href="#/">Ver producto ${ARROW}</a><a class="link link--action" href="#/como-funciona">Cómo funciona ${ARROW}</a></div>
          <p class="small">Las consultas por ean o id llegan al servidor (api/v1/productos.php), igual que la búsqueda por texto (q). Las consultas de leche del piloto se resuelven en el navegador para mostrar la ambigüedad. Es solo lectura. Para agentes: <code>POST /v1/resolve-product</code> identifica un título, enlace o código. Con <code>expected_id</code> responde si la publicación es ese producto antes de comprarlo. <code>GET /v1/canonical-products/{id}/offers</code> compara sus ofertas.</p>
        </div>
      </div>`;
    const run = async path => {
      const m = String(path).trim().match(/^\/v1\/productos\??(.*)$/);
      let r, origen = 'simulación local';
      const res1 = String(path).trim().match(/^\/v1\/resolve-product\??(.*)$/);
      if (res1 && API) {
        try { const x = await fetch(API.replace('productos.php', 'resolve-product.php') + '?' + new URLSearchParams(res1[1]), { headers: { Accept: 'application/json' } }); r = { status: x.status, body: await x.json() }; origen = 'servidor'; }
        catch (e) { r = { status: 503, body: { error: 'No se pudo consultar el servidor.' } }; }
      } else if (!m) r = { status: 404, body: { error: 'Ruta no disponible. Usa /v1/productos?ean=…, ?q=… o ?id=…, o /v1/resolve-product?query_title=…' } };
      else if (API && !U.esDelPiloto(new URLSearchParams(m[1]).get('q') || '')) {
        try { const res = await fetch(API + '?' + m[1], { headers: { Accept: 'application/json' } }); r = { status: res.status, body: await res.json() }; origen = 'servidor'; }
        catch (e) { r = U.apiProductos(new URLSearchParams(m[1])); }
      } else r = U.apiProductos(new URLSearchParams(m[1]));
      $('#api-status').textContent = 'HTTP ' + r.status + ' · application/json · ' + origen;
      $('#api-out').innerHTML = esc(JSON.stringify(r.body, null, 2)).replace(/(&quot;(precio_clp|stock)&quot;: null)/g, '<span class="k-null">$1</span>');
      const b = r.body;
      let t;
      if (b.expected) t = b.expected.same_product === true ? `«Sí, es el mismo. ${b.expected.reason}»` : b.expected.same_product === false ? `«No lo compro. ${b.expected.reason}»` : `«Antes de comprar necesito más datos. ${b.expected.reason}»`;
      else if (b.decision) t = { MATCH: `«Es ${b.variant && b.variant.variant_name}. ${b.reason}»`, VARIANT_REQUIRED: `«${b.reason}»` }[b.decision] || `«No puedo confirmarlo. ${b.reason}»`;
      else if (b.id_piloto) t = `«El código corresponde a ${b.envase ? 'la caja ' + b.envase + ' de ' : ''}${b.volumen_ml === 1000 || (b.contenido === 1000 && b.unidad === 'ml') ? 'un litro' : b.volumen_ml ? b.volumen_ml + ' ml' : b.nombre}. ${b.tiendas_mismo_ean.length >= 2 ? 'Dos tiendas indican el mismo EAN.' : b.tiendas_mismo_ean.length ? 'Una tienda indica el mismo EAN.' : 'Aún no hay tiendas con el mismo código.'}${b.estado === 'ean_sin_verificar' ? ' Los datos vienen de una carga sin verificar.' : b.estado === 'ean_candidato' ? ' El EAN es candidato: falta la etiqueta.' : b.estado === 'sin_ean' ? ' No hay EAN corroborado.' : ''} Falta confirmar el precio y la disponibilidad».`;
      else if (b.estado === 'ambiguo') t = `«Hay ${b.opciones.length} presentaciones posibles. Necesito ${b.falta.join(', ')} para elegir una».`;
      else if (b.estado === 'resultados') t = `«Encontré ${b.total} productos posibles. Necesito el código de barras para confirmar uno».`;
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
      ${crumb(['Guía animada', 'Piloto Chile'])}
      <h1 class="page-title">Cómo funciona <em>USKU</em></h1>
      <div data-guia="circuito"></div>
      <h2 class="group-title">Para qué sirve cada sección</h2>
      <div class="g-galeria">${['buscar', 'catalogo', 'tiendas', 'empresas', 'desarrolladores'].map(id => `<div data-guia="${id}" data-modulo data-nivel="h3"></div>`).join('')}</div>
      <details class="detalle"><summary>Ver el detalle técnico y el estado del piloto</summary>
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
      </table></details>`;
  }

  function vista404() {
    main.innerHTML = `<h1 class="page-title">No encontramos <em>esa página.</em></h1><a class="u-btn" href="#/">Volver a buscar ${ARROW}</a>`;
  }

  /* ---------- Enrutado ---------- */
  const NAV = { '': 'buscar', catalogo: 'catalogo', producto: 'buscar', eleccion: 'buscar', publicacion: 'buscar', tiendas: 'buscar', empresas: 'empresas', desarrolladores: 'desarrolladores', 'como-funciona': 'como' };
  const TITULOS = { catalogo: 'Catálogo', '': 'Compra en línea el producto correcto', producto: 'Producto y tiendas', eleccion: 'Elige el que buscas', publicacion: '¿Es el mismo producto?', tiendas: 'Tiendas', empresas: 'Revisión de catálogo', desarrolladores: 'Desarrolladores', 'como-funciona': 'Cómo funciona' };
  function route() {
    const h = location.hash.replace(/^#\/?/, '');
    const [path, qs] = h.split('?');
    const [seg, arg] = path.split('/');
    const params = new URLSearchParams(qs || '');
    if (h.startsWith('socios')) return;
    turno++;
    main.dataset.vista = seg;
    document.querySelectorAll('[data-nav]').forEach(a => a.dataset.nav === NAV[seg] ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
    const ids = decodeURIComponent(arg || '').split(',').filter(Boolean);
    switch (seg) {
      case '': vistaInicio(params); break;
      case 'catalogo': vistaCatalogo(params); break;
      case 'producto': vistaProducto(decodeURIComponent(arg || '')); break;
      case 'eleccion': vistaEleccion(ids); break;
      case 'publicacion': if (V) V.vista(main, params, kit()); else vista404(); break;
      case 'tiendas': vistaTiendas(ids); break;
      case 'empresas': vistaEmpresas(); break;
      case 'desarrolladores': vistaDesarrolladores(); break;
      case 'como-funciona': vistaComo(); break;
      default: vista404();
    }
    animar();
    document.title = 'USKU · ' + (TITULOS[seg] || 'Página no encontrada');
    if (route.ready) { window.scrollTo(0, 0); main.focus({ preventScroll: true }); }
    route.ready = true;
  }
  window.addEventListener('hashchange', route);
  route();
})();
