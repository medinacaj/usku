/* USKU · motor de decisión (reglas 6.3 de Notion)
 * exacto / distinto / no_confirmado. Sin red, sin precios.
 */
(function (root) {
  const D = () => root.USKU_DATA;

  /* ---------- Normalización ---------- */
  function norm(text) {
    return String(text || '')
      .toLowerCase()
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[_\-\/]+/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
  }

  // GTIN-8/12/13/14: dígito de control módulo 10
  function eanValido(code) {
    const s = String(code || '');
    if (!/^\d{8}$|^\d{12,14}$/.test(s)) return false;
    const digits = s.split('').map(Number);
    const check = digits.pop();
    let sum = 0;
    digits.reverse().forEach((d, i) => { sum += d * (i % 2 === 0 ? 3 : 1); });
    return (10 - (sum % 10)) % 10 === check;
  }

  function volumen(t) {
    // 1 L = 1000 ml; 200 cc = 200 ml
    let m = t.match(/(\d+(?:[.,]\d+)?)\s*(ml|cc|l|lt|lts|litro|litros)\b/);
    if (m) {
      const n = parseFloat(m[1].replace(/\.(?=\d{3}\b)/, '').replace(',', '.'));
      return /^(ml|cc)$/.test(m[2]) ? Math.round(n) : Math.round(n * 1000);
    }
    if (/\b(litro|familiar)\b/.test(t)) return 1000;
    if (/\bcajita\b/.test(t)) return 200;
    return null;
  }

  function unidades(t) {
    let m = t.match(/\b(\d+)\s*[x×]\s*\d+/) || t.match(/\bpack\s*(?:de\s*)?(\d+)/) || t.match(/\b(\d+)\s*unid/);
    if (m) return parseInt(m[1], 10);
    if (/\bpack\b/.test(t)) return 'pack';
    return null;
  }

  // Atributos positivos de un texto (sin negaciones)
  function atributosDe(t) {
    const a = {};
    const cat = D() ? D().catalogo : [];
    const palabra = w => new RegExp('(^|\\s)' + w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '(\\s|$)');
    const marcas = Array.from(new Set(cat.map(p => p.marca))).sort((x, y) => y.length - x.length);
    for (const m of marcas) if (palabra(norm(m)).test(t)) { a.marca = m; break; }
    // Categoría: coincide por la raíz (aceite/aceites, panal/panales)
    const cats = Array.from(new Set(cat.map(p => p.categoria || 'leche')));
    for (const c of cats) { const r = norm(c).slice(0, Math.max(4, norm(c).length - 1)); if (t.split(' ').some(w => w.startsWith(r))) { a.categoria = c; break; } }
    const peso = t.match(/(\d+(?:[.,]\d+)?)\s*(kg|kilo|kilos|g|gr|grs|gramos)\b/);
    if (peso) { const n = parseFloat(peso[1].replace(/\.(?=\d{3}\b)/, '').replace(',', '.')); a.g = Math.round(/^k/.test(peso[2]) ? n * 1000 : n); }
    if (/\bsemi\s?descremad|\bsemi\b/.test(t)) a.grasa = 'semidescremada';
    else if (/\bdescremad|\bdescrem\b/.test(t)) a.grasa = 'descremada';
    else if (/\bentera\b/.test(t)) a.grasa = 'entera';
    if (/zerolacto/.test(t)) { a.linea = 'zerolacto'; a.lactosa = true; }
    else if (/sin lactosa|s lactosa|s lact|deslactosad|\bs l\b|0 lactosa/.test(t)) a.lactosa = true;
    if (/cremosa/.test(t)) a.linea = 'cremosa';
    else if (/\b(natural|blanca)\b/.test(t) && !a.lactosa) { a.linea = 'natural'; a.lactosa = false; }
    if (/vainilla/.test(t)) a.sabor = 'vainilla';
    const envases = Array.from(new Set(cat.map(p => p.envase).concat(cat.map(p => p.envaseCandidato)).concat(['Edge', 'Mid', 'Leaf']).filter(Boolean)));
    for (const e of envases) if (palabra(norm(e)).test(t)) { a.envase = e; break; }
    const v = volumen(t); if (v) a.ml = v;
    const u = unidades(t); if (u) a.unidades = u;
    return a;
  }

  // Separa la consulta en parte afirmativa y exclusiones ("no la sin lactosa", "excluye Zerolacto")
  const MARCADOR_NEG = /\b(no uses|no la|no el|no es|no|excluye|excluir|descarta|descartar|en vez de|sin ser|no confundir con)\b/;
  function parseConsulta(texto) {
    const t = norm(texto).replace(/[«»"“”]/g, '');
    const frases = t.split(/[:;!?]|\.(?=\s|$)|,\s(?=no|excluye|descarta)/);
    const pos = [], neg = [];
    frases.forEach(f => {
      const m = f.match(MARCADOR_NEG);
      // "sin lactosa" contiene "sin" pero no es negación de búsqueda
      if (m && !/^no lactosa/.test(f.slice(m.index))) {
        pos.push(f.slice(0, m.index));
        neg.push(f.slice(m.index + m[0].length));
      } else pos.push(f);
    });
    const p = pos.join(' ');
    const a = atributosDe(p);
    // "sin lactosa" explícito vs. natural implícito: sin mención, queda abierto
    const excl = neg.map(atributosDe).filter(x => Object.keys(x).length);
    // "una unidad, no una caja de varias" / "no un pack"
    if (/\buna unidad\b|\bunidad\b/.test(p) && !a.unidades) a.unidades = 1;
    if (neg.some(n => /caja de varias|pack|varias unidades/.test(n))) a.unidades = a.unidades || 1;
    return { texto: t, attrs: a, exclusiones: excl };
  }

  function encaja(item, attrs) {
    for (const k of Object.keys(attrs)) {
      const v = attrs[k];
      if (k === 'unidades') {
        if (v === 'pack' ? item.unidades < 2 : item.unidades !== v) return false;
      } else if (k === 'envase') {
        const env = item.envase || item.envaseCandidato;
        if (env && env !== v) return false;
        if (!env) return false;
      } else if (k === 'linea') {
        if (item.linea !== v) return false;
      } else if (k === 'categoria') {
        if (norm(item.categoria || 'leche') !== norm(v)) return false;
      } else if (k === 'sabor') {
        if (item.sabor !== v) return false;
      } else if (item[k] !== v) return false;
    }
    return true;
  }
  function excluido(item, excl) {
    return excl.some(x => Object.keys(x).every(k => {
      if (k === 'unidades') return x.unidades === 'pack' ? item.unidades > 1 : item.unidades === x.unidades;
      if (k === 'envase') return (item.envase || item.envaseCandidato) === x.envase;
      if (k === 'grasa' && x.lactosa !== undefined && Object.keys(x).length > 1) return item.grasa === x.grasa;
      return item[k] === x[k];
    }));
  }

  // Fichas traídas del servidor durante la visita. No participan en la identificación por nombre.
  const extra = { productos: new Map(), observaciones: new Map() };
  function agregar(datos) {
    (datos.productos || []).forEach(p => extra.productos.set(p.id, p));
    (datos.observaciones || []).forEach(o => extra.observaciones.set(o.id, o));
  }
  const sinCero = e => String(e || '').replace(/^0(?=\d{12}$)/, '');
  function porId(id) { return D().catalogo.find(p => p.id === id) || extra.productos.get(id) || null; }
  function porEan(ean) {
    const es = p => p.ean && sinCero(p.ean) === sinCero(ean);
    return D().catalogo.find(es) || Array.from(extra.productos.values()).find(es) || null;
  }
  function ofertasDe(id) {
    const local = D().observaciones, ids = new Set(local.map(o => o.id));
    return local.concat(Array.from(extra.observaciones.values()).filter(o => !ids.has(o.id))).filter(o => o.para.includes(id));
  }

  // ¿La consulta usa solo palabras que el motor de leches entiende? Si no, busca el servidor en todo el catálogo.
  const CONOCIDAS = new Set('leche leches entera semi semidescremada semidescremado descremada descremado descrem sin s lactosa lact deslactosada natural blanca zerolacto cremosa vainilla caja cajita pack familiar litro litros l lt lts ml cc x de del la el con una un unidad unidades'.split(' '));
  function esDelPiloto(texto) {
    const t = norm(texto).replace(/[^a-z0-9ñ ]+/g, ' ');
    if (!/\b(leches?|entera|semi|semidescremad[ao]|descremad[ao]|zerolacto)\b/.test(t)) return false;
    const propias = new Set(CONOCIDAS);
    D().catalogo.filter(esLeche).forEach(p => [p.marca, p.envase, p.envaseCandidato].forEach(x => norm(x).split(' ').forEach(w => propias.add(w))));
    return t.split(' ').filter(Boolean).every(w => /^\d+(ml|cc|l|lt)?$/.test(w) || propias.has(w));
  }

  // Leche con ficha estructurada. La que viene de una base abierta solo trae nombre.
  const esLeche = p => (!p.categoria || norm(p.categoria) === 'leche') && !(p.nombre && !p.grasa);
  const cap = t => t ? t.charAt(0).toUpperCase() + t.slice(1) : '';
  function nombre(p) {
    if (p.nombre) return p.nombre;
    if (!esLeche(p)) return [cap(p.categoria), p.variedad, p.sabor].filter(Boolean).join(' ');
    const partes = ['Leche', p.grasa];
    if (p.linea === 'sin lactosa') partes.push('sin lactosa');
    if (p.linea === 'zerolacto') partes.push('Zerolacto');
    if (p.linea === 'cremosa') partes.push('Cremosa');
    if (p.sabor) partes.push(p.sabor);
    return partes.join(' ');
  }
  function medida(p) {
    const fmt = (n, chico, grande) => n >= 1000 ? (n / 1000).toLocaleString('es-CL') + ' ' + grande : n + ' ' + chico;
    const v = p.ml ? fmt(p.ml, 'ml', 'L') : p.g ? fmt(p.g, 'g', 'kg') : p.cuenta ? p.cuenta + ' un' : '';
    if (!v) return 'Contenido no informado';
    return p.unidades > 1 ? p.unidades + ' × ' + v : v;
  }
  function envaseTexto(p) {
    if (p.envase) return esLeche(p) ? 'Caja ' + p.envase : p.envase;
    if (p.envaseCandidato) return 'Envase por confirmar (' + p.envaseCandidato + ' candidato)';
    return 'Envase no informado';
  }

  /* ---------- Identificación desde una consulta ---------- */
  // Devuelve { tipo, ... }:
  //  'ficha'        → una presentación
  //  'eleccion'     → mismas características salvo el envase (¿cuál es tu caja?)
  //  'variedad'     → faltan atributos discriminantes; se listan opciones
  //  'no_confirmado'→ código inválido o fuera del catálogo
  //  'vacio' | 'sin_resultados'
  function identificar(consulta) {
    const raw = String(consulta || '').trim();
    if (!raw) return { tipo: 'vacio', mensaje: 'Escribe un nombre, pega un enlace o ingresa un código para continuar.' };

    // 1. Código
    const soloDigitos = raw.replace(/[\s-]/g, '');
    if (/^\d{8,14}$/.test(soloDigitos)) return porCodigo(soloDigitos);
    const id = raw.toUpperCase().match(/CL-LCH-\d{3}/);
    if (id && porId(id[0])) return { tipo: 'ficha', producto: porId(id[0]), via: 'codigo_usku' };

    // 2. Enlace conocido
    if (/^https?:\/\//i.test(raw)) {
      const u = raw.replace(/[?#].*$/, '').replace(/\/$/, '');
      const obs = D().observaciones.find(o => o.url.replace(/\/$/, '') === u);
      if (obs) {
        if (obs.identidad === 'mismo_ean') return { tipo: 'ficha', producto: porId(obs.para[0]), via: 'enlace', observacion: obs };
        if (obs.para.length > 1) return { tipo: 'eleccion', opciones: obs.para.map(porId), via: 'enlace', observacion: obs, motivo: obs.nota };
        return { tipo: 'ficha', producto: porId(obs.para[0]), via: 'enlace', observacion: obs, aviso: obs.nota };
      }
      const fuente = D().catalogo.find(p => p.fuentes.some(f => f.url.replace(/\/$/, '') === u));
      if (fuente) return { tipo: 'ficha', producto: fuente, via: 'enlace_fuente' };
      // enlace desconocido: leer el texto del slug
      const slug = decodeURIComponent(u.split('/').filter(Boolean).slice(2).join(' '));
      const r = porNombre(slug);
      r.desdeEnlace = true;
      return r;
    }
    return porNombre(raw);
  }

  function porCodigo(code) {
    if (!eanValido(code)) {
      return { tipo: 'no_confirmado', codigo: code, motivo: 'El código no supera el dígito de control. No lo corregimos automáticamente: confirma los números impresos en la caja.' };
    }
    const p = porEan(code);
    if (p) return { tipo: 'ficha', producto: p, via: 'ean' };
    const fuera = D().fueraDeRecuento.find(f => f.ean === code);
    if (fuera) return { tipo: 'no_confirmado', codigo: code, motivo: 'El código corresponde a ' + fuera.descripcion + ', una presentación conocida que todavía no forma parte del piloto.', enlace: fuera.url };
    return { tipo: 'no_confirmado', codigo: code, motivo: 'El código es válido, pero todavía no está en el catálogo.', fuera: true };
  }

  const clave = p => [p.categoria || 'leche', p.marca, p.grasa, p.lactosa, p.linea, p.sabor || '', p.variedad || '', p.nombre || '', p.ml, p.g, p.cuenta, p.unidades].join('|');
  function porNombre(texto) {
    const q = parseConsulta(texto);
    // Un número de unidades puede ser el contenido (pañales de 48 unidades) y no un pack
    if (typeof q.attrs.unidades === 'number' && q.attrs.unidades > 1 && D().catalogo.some(p => p.cuenta === q.attrs.unidades)) { q.attrs.cuenta = q.attrs.unidades; delete q.attrs.unidades; }
    let cands = D().catalogo.filter(p => encaja(p, q.attrs) && !excluido(p, q.exclusiones));
    // "caja" o "bolsa" pueden ser palabras comunes y no el envase: si nada encaja, reintentar sin envase
    if (!cands.length && q.attrs.envase) { const sin = Object.assign({}, q.attrs); delete sin.envase; cands = D().catalogo.filter(p => encaja(p, sin) && !excluido(p, q.exclusiones)); }
    // Variedad libre (otras categorías): una palabra de la consulta que distingue entre candidatos
    const vars = cands.filter(p => p.variedad);
    if (vars.length) {
      const ws = q.texto.split(/\s+/);
      // Frases de dos palabras primero ("grado 2", "talla g"), luego palabras sueltas
      const frases = ws.slice(0, -1).map((w, i) => w + ' ' + ws[i + 1]);
      const sueltas = ws.filter(w => w.length >= 2 && !/^\d+$/.test(w));
      const tiene = (p, f) => (' ' + norm(p.variedad) + ' ').includes(' ' + f + ' ');
      frases.forEach(f => { const con = cands.filter(p => p.variedad && tiene(p, f)); if (con.length && con.length < cands.length) cands = con; });
      sueltas.forEach(w => {
        const con = cands.filter(p => p.variedad && norm(p.variedad).split(' ').some(x => x === w || (w.length >= 4 && x.startsWith(w))));
        if (con.length && con.length < cands.length) cands = con;
      });
    }
    // Si no menciona pack, preferir unidades sueltas
    if (!q.attrs.unidades) { const u = cands.filter(p => p.unidades === 1); if (u.length) cands = u; }
    // Si no menciona lactosa ni línea, preferir la línea natural cuando hay ambas (y avisar)
    if (!cands.length) return { tipo: 'sin_resultados', consulta: q, mensaje: 'No encontramos esa presentación en el catálogo. Prueba con la marca, la variedad y el volumen, o con el código de barras.' };
    if (cands.length === 1) return { tipo: 'ficha', producto: cands[0], via: 'nombre', consulta: q };
    // ¿Difieren solo por envase?
    const claves = new Set(cands.map(clave));
    if (claves.size === 1) return { tipo: 'eleccion', opciones: cands, via: 'nombre', consulta: q };
    // Falta un atributo: indicar cuál
    const faltan = ['categoria', 'marca', 'grasa', 'lactosa', 'variedad', 'ml', 'g', 'cuenta'].filter(k => new Set(cands.map(p => p[k])).size > 1);
    return { tipo: 'variedad', opciones: cands, faltan, consulta: q };
  }

  /* ---------- Comparación de dos registros (reglas 6.3) ---------- */
  // registro: { ean?, marca?, grasa?, lactosa?, linea?, sabor?, ml?, unidades?, envase?, verificado? }
  const DISCRIMINANTES = ['categoria', 'marca', 'grasa', 'lactosa', 'linea', 'sabor', 'variedad', 'ml', 'g', 'cuenta', 'unidades', 'envase'];
  function comparar(a, b) {
    const motivos = [];
    const eA = a.ean, eB = b.ean;
    for (const [lado, e] of [['A', eA], ['B', eB]]) {
      if (e && !eanValido(e)) return { decision: 'no_confirmado', motivos: ['El código de ' + lado + ' (' + e + ') falla el dígito de control.'] };
    }
    const difs = DISCRIMINANTES.filter(k => a[k] != null && b[k] != null && a[k] !== b[k]);
    if (eA && eB) {
      if (eA === eB) {
        if (difs.length) return { decision: 'no_confirmado', motivos: ['El mismo código aparece con atributos incompatibles: ' + difs.join(', ') + '. Detener y pedir evidencia.'] };
        return { decision: 'exacto', motivos: ['Mismo GTIN válido y sin contradicción de atributos.'] };
      }
      return { decision: 'distinto', motivos: ['Dos GTIN válidos y distintos: ' + eA + ' y ' + eB + '.'].concat(difs.length ? ['Difiere: ' + difs.join(', ') + '.'] : []) };
    }
    if (difs.length) return { decision: 'distinto', motivos: ['Atributo discriminante distinto: ' + difs.join(', ') + '.'] };
    if (a.verificado && b.verificado) return { decision: 'exacto', motivos: ['Sin GTIN, con verificación independiente e inequívoca de la presentación.'] };
    const falta = [];
    if (!eA || !eB) falta.push('código de barras');
    if ((a.envase == null) !== (b.envase == null)) falta.push('envase');
    return { decision: 'no_confirmado', motivos: ['Igualdad de nombre o atributos generales no basta. Falta: ' + falta.join(' y ') + '.'] };
  }

  function registroDe(p) {
    return { ean: p.ean || undefined, categoria: p.categoria || undefined, variedad: p.variedad || undefined, g: p.g || undefined, cuenta: p.cuenta || undefined, marca: p.marca, grasa: p.grasa, lactosa: p.lactosa, linea: p.linea, sabor: p.sabor, ml: p.ml, unidades: p.unidades, envase: p.envase || undefined };
  }

  /* ---------- Revisión de catálogo (empresas) ---------- */
  function parseCSV(text) {
    const filas = [];
    const lines = String(text || '').replace(/\r/g, '').split('\n').filter(l => l.trim());
    if (!lines.length) return { cabecera: [], filas };
    const split = l => { const out = []; let cur = '', q = false; for (const ch of l) { if (ch === '"') q = !q; else if ((ch === ',' || ch === ';') && !q) { out.push(cur); cur = ''; } else cur += ch; } out.push(cur); return out.map(s => s.trim()); };
    const cab = split(lines[0]).map(h => norm(h).replace(/\s/g, '_'));
    for (const l of lines.slice(1)) { const c = split(l); const o = {}; cab.forEach((h, i) => o[h] = c[i] || ''); filas.push(o); }
    return { cabecera: cab, filas };
  }

  function revisarFila(f) {
    const ean = (f.ean || f.gtin || '').replace(/\D/g, '');
    const titulo = f.titulo || f.nombre || '';
    const envaseDecl = (f.envase_declarado || f.envase || '').trim();
    const declarado = atributosDe(norm(titulo + ' ' + envaseDecl));
    const base = { fila: f, ean, titulo, envaseDecl: envaseDecl || 'Sin especificar' };
    if (ean) {
      if (!eanValido(ean)) return Object.assign(base, { estado: 'review', etiqueta: 'Código inválido', accion: 'Confirmar código', detalle: 'El EAN no supera el dígito de control. No se corrige automáticamente.' });
      const p = porEan(ean);
      if (!p) return Object.assign(base, { estado: 'review', etiqueta: 'Fuera del catálogo', accion: 'Pedir evidencia', detalle: 'EAN válido sin ficha en el catálogo.' });
      if (p.estadoEan === 'sin_verificar') {
        // La base abierta no trae atributos revisados: solo se contrasta el contenido declarado
        const otro = ['ml', 'g'].some(k => declarado[k] != null && p[k] != null && declarado[k] !== p[k]);
        return Object.assign(base, { estado: 'review', etiqueta: otro ? 'Contradicción' : 'Sin verificar', accion: 'Ver ficha', producto: p, detalle: (otro ? 'El contenido del título no coincide con la ficha: ' : 'El código figura en una carga sin verificar como: ') + p.marca + ' · ' + nombre(p) + ' · ' + medida(p) + '.' });
      }
      const cmp = comparar(Object.assign({}, declarado, { ean }), registroDe(p));
      const difs = DISCRIMINANTES.filter(k => declarado[k] != null && p[k] != null && declarado[k] !== p[k]);
      if (difs.includes('envase')) return Object.assign(base, { estado: 'other', etiqueta: 'El EAN indica ' + p.envase, accion: 'Ver ficha ' + p.envase, producto: p, detalle: 'Se declaró ' + envaseDecl + ', pero el código corresponde a la caja ' + p.envase + '.' });
      if (difs.length) return Object.assign(base, { estado: 'review', etiqueta: 'Contradicción', accion: 'Revisar atributos', producto: p, detalle: 'El código y el título difieren en: ' + difs.join(', ') + '.' });
      if (p.estadoEan === 'candidato') return Object.assign(base, { estado: 'review', etiqueta: 'EAN candidato', accion: 'Ver etiqueta', producto: p, detalle: 'El código coincide con un candidato aún no confirmado con etiqueta.' });
      return Object.assign(base, { estado: 'exact', etiqueta: 'Coincide', accion: 'Ver ficha' + (p.envase ? ' ' + p.envase : ''), producto: p, detalle: cmp.motivos.join(' ') });
    }
    const r = porNombre(titulo + ' ' + envaseDecl);
    if (r.tipo === 'eleccion') return Object.assign(base, { estado: 'review', etiqueta: 'Requiere revisión', accion: 'Distinguir envases', opciones: r.opciones, detalle: 'Falta el código. ' + r.opciones.map(o => o.envase || o.id).join(' y ') + ' tienen EAN distintos.' });
    if (r.tipo === 'ficha') return Object.assign(base, { estado: 'review', etiqueta: 'Falta el código', accion: 'Pedir EAN', producto: r.producto, detalle: 'El título apunta a ' + r.producto.id + ', pero sin código el nombre no basta.' });
    return Object.assign(base, { estado: 'review', etiqueta: 'Sin identificar', accion: 'Completar datos', detalle: 'No se pudo asociar a una presentación del catálogo.' });
  }

  /* ---------- API sin conexión ---------- */
  function apiProductos(params) {
    const ean = params.get('ean'), q = params.get('q'), id = params.get('id');
    let r;
    if (ean) r = porCodigo(ean.replace(/\D/g, ''));
    else if (id) r = porId(id.toUpperCase()) ? { tipo: 'ficha', producto: porId(id.toUpperCase()) } : { tipo: 'sin_resultados' };
    else if (q) r = identificar(q);
    else return { status: 400, body: { error: 'Indica ean, q o id.' } };
    const ficha = p => ({
      id_piloto: p.id, ean: p.ean, estado_ean: p.estadoEan, marca: p.marca, nombre: nombre(p), variedad: p.variedad || null,
      categoria: p.categoria || 'leche', envase: p.envase, volumen_ml: p.ml || null, peso_g: p.g || null, cantidad_un: p.cuenta || null, unidades: p.unidades,
      estado: p.estadoEan === 'documentado' ? 'coincidencia_exacta' : (p.estadoEan === 'sin_verificar' ? 'ean_sin_verificar' : p.ean ? 'ean_candidato' : 'sin_ean'),
      precio_clp: null, stock: null,
      tiendas_mismo_ean: ofertasDe(p.id).filter(o => o.identidad === 'mismo_ean').map(o => o.tienda),
      fuentes: p.fuentes.map(f => f.url), ficha: '/producto/' + p.id
    });
    if (r.tipo === 'ficha') return { status: 200, body: ficha(r.producto) };
    if (r.tipo === 'eleccion' || r.tipo === 'variedad') return { status: 200, body: { estado: 'ambiguo', falta: r.tipo === 'eleccion' ? ['envase o código de barras'] : r.faltan, opciones: r.opciones.map(ficha) } };
    if (r.tipo === 'no_confirmado') return { status: 200, body: { estado: 'no_confirmado', codigo: r.codigo, motivo: r.motivo, precio_clp: null, stock: null } };
    return { status: 404, body: { estado: 'sin_resultados' } };
  }

  root.USKU = { agregar, esDelPiloto, clave, esLeche, norm, eanValido, parseConsulta, atributosDe, identificar, porCodigo, porNombre, comparar, registroDe, porId, porEan, ofertasDe, nombre, medida, envaseTexto, parseCSV, revisarFila, apiProductos };
})(typeof globalThis !== 'undefined' ? globalThis : this);
