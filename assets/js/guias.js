/* USKU · guías animadas: para qué sirve cada sección, en tres pasos.
   Uso: <div data-guia="buscar"></div> y USKUGuias.montar(contenedor).
   Cada pieza del dibujo declara dónde está en cada paso: data-k="x,y,opacidad,escala|…" («=» repite el paso anterior).
   Los nombres y precios son ficticios a propósito: ninguna marca, tienda ni monto real. */
(function () {
  const PASO_MS = 3800;
  const C = { tinta: '#1C1C1B', naranja: '#EC4B23', accion: '#BF3814', gris: '#62615C', linea: '#D8D6CD', panel: '#EDEBE3', papel: '#FCFBF8', verde: '#1B664C', verdeF: '#DEEAE0', azul: '#3C557B', azulF: '#E0E7F1', ambar: '#8A5715', ambarF: '#FCE9CA' };
  const quieto = window.matchMedia('(prefers-reduced-motion:reduce)');

  /* ---------- Piezas del dibujo, centradas en 0,0 ---------- */
  const g = (k, s, cls, espera) => `<g class="gk${cls ? ' ' + cls : ''}" data-k="${k}"${espera ? ` style="transition-delay:${espera}ms"` : ''}>${s}</g>`;
  const t = (x, y, s, o) => { o = o || {}; return `<text x="${x}" y="${y}" text-anchor="${o.a || 'middle'}" font-size="${o.t || 17}" font-weight="${o.n ? 400 : 700}" fill="${o.c || C.tinta}"${o.m ? ' font-family="DM Mono, monospace"' : ''}>${s}</text>`; };
  const barras = (w, h, c) => { const p = [3, 1, 2, 1, 1, 3, 1, 2, 2, 1, 3, 1, 1, 2, 3, 1, 2]; const tot = p.reduce((a, b) => a + b, 0); let x = -w / 2, r = ''; p.forEach((n, i) => { const an = n * w / tot; if (i % 2 === 0) r += `<rect x="${x.toFixed(1)}" y="${-h / 2}" width="${an.toFixed(1)}" height="${h}" fill="${c || C.tinta}"/>`; x += an; }); return r; };
  const caja = (c, letra) => `<path d="M-30 -36L-14 -54H14L30 -36Z" fill="${C.linea}"/><rect x="-14" y="-60" width="28" height="8" rx="2" fill="${c}"/><rect x="-30" y="-36" width="60" height="92" rx="3" fill="#fff" stroke="${C.linea}"/><path d="M-30 4C-12 -8 8 14 30 0V53a3 3 0 0 1-3 3H-27a3 3 0 0 1-3-3Z" fill="${c}"/>${t(0, -10, letra || 'A', { c: c, t: 22 })}<rect x="-20" y="22" width="40" height="24" rx="2" fill="#fff"/><g transform="translate(0 34)">${barras(32, 16)}</g>`;
  const tienda = (nombre, c) => `<rect x="-46" y="-18" width="92" height="54" rx="4" fill="#fff" stroke="${C.linea}"/><path d="M-52 -18L-44 -44H44L52 -18Z" fill="${c}"/>${[-39, -13, 13, 39].map((x, i) => `<path d="M${x - 13} -18.5a13 13 0 0 0 26 0Z" fill="${i % 2 ? '#fff' : c}" stroke="${c}" stroke-width="1.5"/>`).join('')}<rect x="-8" y="8" width="16" height="28" fill="${C.panel}"/>${nombre ? t(0, 58, nombre, { t: 16 }) : ''}`;
  const marca = s => `<g transform="scale(${s || 1})"><rect x="-38" y="-38" width="76" height="76" rx="18" fill="${C.tinta}"/><g transform="translate(-23 -23) scale(1.63)" fill="${C.naranja}"><rect width="4.2" height="18" rx="2.1"/><rect x="6" width="4.2" height="25" rx="2.1"/><rect x="12" width="4.2" height="28" rx="2.1"/><rect x="18" width="4.2" height="25" rx="2.1"/><rect x="24" width="4.2" height="18" rx="2.1"/></g></g>`;
  const SI = `<circle r="15" fill="${C.verde}"/><path d="M-7 1L-2 6L7 -5" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>`;
  const NO = `<circle r="15" fill="${C.gris}"/><path d="M-6 -3.5H6M-6 3.5H6M4 -8L-4 8" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round"/>`;
  const DUDA = `<circle r="15" fill="${C.ambar}"/>${t(0, 7, '?', { c: '#fff', t: 20 })}`;
  const pill = (txt, w, f, c) => `<rect x="${-w / 2}" y="-16" width="${w}" height="32" rx="16" fill="${f || C.tinta}"/>${t(0, 6, txt, { c: c || '#fff', t: 16 })}`;
  const precio = (n, gana) => pill(n, 26 + n.length * 12, gana ? C.verde : '#fff', gana ? '#fff' : C.tinta);
  const tarjeta = (w, h, s, borde) => `<rect x="${-w / 2}" y="${-h / 2}" width="${w}" height="${h}" rx="14" fill="#fff" stroke="${borde || C.linea}" stroke-width="${borde ? 2.5 : 1}"/>${s || ''}`;
  const globo = (w, txt, yo) => { const l = [].concat(txt), h = 26 + l.length * 21; return `<rect x="${-w / 2}" y="${-h / 2}" width="${w}" height="${h}" rx="16" fill="${yo ? C.tinta : '#fff'}" stroke="${yo ? C.tinta : C.linea}"/>${l.map((x, i) => t(0, -h / 2 + 30 + i * 21, x, { c: yo ? '#fff' : C.tinta, t: 16 })).join('')}`; };
  const linea = (x1, y1, x2, y2, c, punt) => `<path d="M${x1} ${y1}L${x2} ${y2}" fill="none" stroke="${c || C.naranja}" stroke-width="3" stroke-linecap="round"${punt ? ' stroke-dasharray="2 9"' : ''}/>`;
  const persona = c => `<circle cy="-20" r="15" fill="${c}"/><path d="M-26 28C-26 4 26 4 26 28Z" fill="${c}"/>`;
  const robot = `<path d="M0 -34V-26" stroke="${C.tinta}" stroke-width="3"/><circle cy="-37" r="5" fill="${C.naranja}"/><rect x="-32" y="-26" width="64" height="50" rx="15" fill="${C.tinta}"/><circle cx="-12" cy="-4" r="5.5" fill="#fff"/><circle cx="12" cy="-4" r="5.5" fill="#fff"/><path d="M-9 11H9" stroke="#fff" stroke-width="3" stroke-linecap="round"/>`;
  const hoja = (w, h) => `<rect x="${-w / 2}" y="${-h / 2}" width="${w}" height="${h}" rx="8" fill="#fff" stroke="${C.linea}"/><path d="M${-w / 2} ${-h / 2 + 26}V${-h / 2 + 8}a8 8 0 0 1 8-8H${w / 2 - 8}a8 8 0 0 1 8 8V${-h / 2 + 26}Z" fill="${C.verde}"/>`;
  const fila = (w, c) => `<rect x="${-w / 2}" y="-13" width="${w}" height="26" rx="6" fill="#fff" stroke="${C.linea}"/><rect x="${-w / 2 + 7}" y="-7" width="14" height="14" rx="3" fill="${c}"/><rect x="${-w / 2 + 30}" y="-3" width="${w - 44}" height="6" rx="3" fill="${C.linea}"/>`;
  const cursor = `<path d="M0 0V26L7 20L12 31L17 29L12 18H21Z" fill="${C.tinta}" stroke="#fff" stroke-width="2" stroke-linejoin="round"/>`;
  const ventana = (w, h, s) => `<rect x="${-w / 2}" y="${-h / 2}" width="${w}" height="${h}" rx="12" fill="#fff" stroke="${C.tinta}" stroke-width="2"/><path d="M${-w / 2} ${-h / 2 + 24}H${w / 2}" stroke="${C.tinta}" stroke-width="2"/>${[0, 1, 2].map(i => `<circle cx="${-w / 2 + 14 + i * 12}" cy="${-h / 2 + 12}" r="3.5" fill="${i ? C.linea : C.naranja}"/>`).join('')}${s || ''}`;
  const reloj = `<circle r="27" fill="#fff" stroke="${C.tinta}" stroke-width="3"/><path class="g-aguja" d="M0 0V-18" stroke="${C.naranja}" stroke-width="3.5" stroke-linecap="round"/><path d="M0 0H11" stroke="${C.tinta}" stroke-width="3.5" stroke-linecap="round"/>`;
  const campo = (rot, val, c) => t(-82, 0, rot, { a: 'start', n: 1, t: 15, c: C.gris }) + t(82, 0, val, { a: 'end', t: 16, c: c });

  /* ---------- Guías: sirve (la idea), quien (quién la usa), pasos (texto) y dibujo ---------- */
  const G = {
    circuito: {
      nombre: 'USKU completo', sirve: 'Reconocer el mismo producto en cualquier tienda', quien: 'El portal en 12 segundos',
      pasos: ['Cada tienda publica el mismo producto con otro nombre', 'USKU confirma que es el mismo', 'Personas, empresas y asistentes de IA compran sin confundirse'],
      dibujo: () => g('90,60,1,.8|=|66,60,1,.62', tienda('', C.azul)) + g('90,140,1,.8|=|66,140,1,.62', tienda('', C.verde)) + g('90,220,1,.8|=|66,220,1,.62', tienda('', C.ambar)) +
        ['Leche A 1 L', 'LCHE A LT', 'A, 1000 ml'].map((s, i) => g(`230,${56 + i * 80},1,1|215,140,0,.3|=`, globo(136, s), '', i * 130)).join('') +
        g('370,140,.25,1|240,140,1,1.35|208,140,1,1.05', marca()) +
        g('240,140,0,.4|356,140,1,1|208,216,0,.5', caja(C.verde)) + g('356,140,0,.4|388,84,1,1|208,216,0,.5', SI, '', 300) +
        g('240,140,0|=|0,0,1', linea(256, 124, 322, 74, C.naranja, 1) + linea(258, 140, 316, 140, C.naranja, 1) + linea(256, 156, 320, 208, C.naranja, 1), 'g-flujo', 250) +
        g('300,140,0,.4|=|356,58,1,.9', persona(C.azul), '', 200) + t2('300,140,0|=|388,64,1', 'Compra') +
        g('300,140,0,.4|=|356,140,1,.62', tienda('', C.verde), '', 380) + t2('300,140,0|=|392,146,1', 'Empresa') +
        g('300,140,0,.4|=|356,228,1,.78', robot, '', 560) + t2('300,140,0|=|392,232,1', 'IA')
    },
    buscar: {
      nombre: 'Buscar', ruta: '#/', sirve: 'Comprar en línea el producto correcto', quien: 'Para quien compra por internet',
      pasos: ['Pegas el enlace o escribes el nombre', 'USKU confirma cuál es: marca, variante y medida', 'Ves dónde está el mismo y cuál solo se parece'],
      dibujo: () => g('240,140,1,1|110,140,0,.6|=', ventana(300, 216, `<rect x="-88" y="-101" width="222" height="14" rx="7" fill="${C.panel}"/>` + t(14, -14, 'Leche A', { a: 'start', t: 21 }) + t(14, 12, 'entera 1 L', { a: 'start', n: 1 }) + `<g transform="translate(66 52)">${pill('Comprar', 104)}</g>`)) +
        g('172,150,1,1.05|104,140,1,1.45|76,140,1,1.25', caja(C.verde)) + g('330,222,1,1|360,300,0,1|=', cursor) +
        g('330,140,0,.7|326,140,1,1|380,140,0,.7', tarjeta(250, 184, ['Marca A', 'Entera', '1 litro'].map((x, i) => t(-60, -46 + i * 54, x, { a: 'start', t: 20 })).join('')), '', 200) +
        [0, 1, 2].map(i => g(`236,${86 + i * 54},0,.3|236,${88 + i * 54},1,1|236,${86 + i * 54},0,.3`, SI, '', 500 + i * 260)).join('') +
        [['Tienda 1', C.azul, C.verde], ['Tienda 2', C.accion, C.verde], ['Tienda 3', C.ambar, C.azul]].map((x, i) => { const y = 54 + i * 86, op = i === 2 ? .5 : 1;
          return g(`260,${y},0,.5|=|212,${y},${op},.8`, tienda('', x[1]), '', 150 + i * 160) + g(`300,${y + 6},0|=|268,${y + 6},${op}`, t(0, 0, x[0], { a: 'start', t: 16 }), '', 200 + i * 160) +
            g(`400,${y},0,.4|=|388,${y},${op},.62`, caja(x[2]), '', 250 + i * 160) + g(`440,${y},0,.3|=|436,${y},1,1`, i === 2 ? NO : SI, '', 700 + i * 200); }).join('')
    },
    catalogo: {
      nombre: 'Catálogo', ruta: '#/catalogo', sirve: 'Encontrar un producto cuando no tienes el código', quien: 'Para quien explora',
      pasos: ['Hay miles de productos mezclados', 'Un rubro los ordena', 'Abres la ficha del que buscas'],
      dibujo: () => { const col = [C.verde, C.azul, C.ambar], rev = [[70, 70, 1], [150, 190, 0], [238, 80, 2], [320, 200, 1], [408, 84, 0], [80, 200, 2], [236, 206, 0], [330, 76, 2], [404, 206, 1], [154, 74, 0], [240, 142, 1], [408, 146, 2]], n = [0, 0, 0];
        return rev.map((r, i) => { const c = r[2], j = n[c]++, x = 98 + c * 142 + (j % 2 ? 28 : -28), y = 118 + (j > 1 ? 84 : 0), es = c === 0 && j === 0; return g(`${r[0]},${r[1]},1,.62|${x},${y},1,.62|${es ? '130,150,1,1.6' : `${x},${y + 14},0,.4`}`, caja(col[c], 'ABC'[c]), '', (i % 4) * 70); }).join('') +
          ['Lácteos', 'Bebidas', 'Despensa'].map((s, c) => g(`${98 + c * 142},20,0,.8|${98 + c * 142},40,1,1|${98 + c * 142},20,0,.8`, pill(s, 112, c ? '#fff' : C.tinta, c ? C.tinta : '#fff'), '', 250)).join('') +
          g('330,150,0,.7|=|330,142,1,1', tarjeta(230, 170, t(-94, -44, 'Marca A', { a: 'start', t: 21 }) + t(-94, -16, 'Leche, 1 litro', { a: 'start', n: 1 }) + `<g transform="translate(-40 34)">${barras(108, 44)}</g>`), '', 250) + g('430,90,0,.3|=|432,70,1,1.1', SI, '', 700); }
    },
    tiendas: {
      nombre: 'Comparar tiendas', ruta: '#/tiendas/CL-LCH-008', sirve: 'No confundir tu producto con uno parecido', quien: 'Para quien compra',
      pasos: ['Tres tiendas dicen vender lo mismo', 'USKU deja fuera la que vende otro parecido', 'El precio se compara solo entre los iguales'],
      dibujo: () => g('90,70,1,1|=|140,70,1,1', tienda('Tienda 1', C.azul)) + g('240,70,1,1|=|330,70,1,1', tienda('Tienda 2', C.accion)) + g('390,70,1,1|390,70,.4,1|450,70,0,.7', tienda('Tienda 3', C.gris)) +
        g('90,206,1,1|=|140,206,1,1', caja(C.verde)) + g('240,206,1,1|=|330,206,1,1', caja(C.verde)) + g('390,206,1,1|390,206,.4,1|450,206,0,.7', caja(C.azul)) +
        g('90,150,0,.3|124,160,1,1|174,160,1,1', SI, '', 200) + g('240,150,0,.3|274,160,1,1|364,160,1,1', SI, '', 350) + g('390,150,0,.3|424,160,1,1|470,160,0,.6', NO, '', 500) +
        g('60,220,0,.5|=|68,220,1,1', precio('$$$'), '', 250) + g('410,220,0,.5|=|412,220,1,1.2', precio('$$', 1), '', 450) + t2('412,256,0|=|412,260,1', 'Más barato', 700, C.verde)
    },
    empresas: {
      nombre: 'Empresas', ruta: '#/empresas', sirve: 'Encontrar errores en una lista de productos', quien: 'Para tiendas y distribuidores',
      pasos: ['Una empresa trae su lista de productos', 'USKU revisa las filas una por una', 'Separa lo que está bien de lo que hay que corregir'],
      dibujo: () => { const ok = [1, 0, 1, 1, 0]; let a = 0, b = 0;
        return g('240,140,1,1|170,140,1,1|60,140,0,.6', hoja(200, 196)) + g('240,140,0,.5|378,140,1,1.15|240,50,0,.7', marca()) + g('240,140,0|0,0,1|0,0,0', linea(284, 140, 326, 140, C.naranja, 1), 'g-flujo') +
          g('110,150,0,.8|=|124,150,1,1', tarjeta(204, 216, t(0, -78, 'Listas para usar', { c: C.verde })), '', 100) + g('350,150,0,.8|=|356,150,1,1', tarjeta(204, 216, t(0, -78, 'Por corregir', { c: C.ambar })), '', 100) +
          ok.map((v, i) => { const y = 84 + i * 33, n = v ? a++ : b++, fx = v ? 116 : 348, fy = 112 + n * 46; return g(`240,${y},1,1|170,${y},1,1|${fx},${fy},1,.92`, fila(172, v ? C.verde : C.ambar), '', i * 60) + g(`330,${y},0,.3|262,${y},1,.8|${fx + 84},${fy},1,.9`, v ? SI : DUDA, 'g-uno', 0); }).join('') +
          g('170,70,0|170,70,1|170,70,0', `<path class="g-bajar" d="M-96 0H96" stroke="${C.naranja}" stroke-width="4" stroke-linecap="round"/>`); }
    },
    desarrolladores: {
      nombre: 'Desarrolladores', ruta: '#/desarrolladores', sirve: 'Que otras apps y asistentes de IA le pregunten a USKU', quien: 'Para quien programa',
      pasos: ['Alguien le pregunta a un asistente', 'El asistente consulta a USKU', 'Responde con datos, sin adivinar'],
      dibujo: () => g('80,190,1,1.3|60,200,1,1|=', persona(C.azul)) + g('214,70,1,1|150,60,.0,.8|=', globo(210, ['¿Dónde venden', 'esta leche?'], 1)) +
        g('390,186,1,1.3|206,190,1,1.15|=', robot) + g('440,140,0,.6|394,184,1,1.2|394,190,1,1', marca()) +
        g('0,0,0|0,0,1|0,0,0', linea(254, 176, 336, 176, C.naranja, 1), 'g-flujo') + g('0,0,0|0,0,1|0,0,0', linea(336, 200, 254, 200, C.verde, 1), 'g-flujo', 500) +
        g('300,90,0,.6|300,92,1,1|300,60,0,.8', tarjeta(188, 52, `<g transform="translate(-48 0)">${barras(62, 28)}</g>` + t(38, 5, '¿cuál es?', { t: 15, n: 1 })), '', 250) +
        g('200,90,0,.6|=|212,70,1,1', globo(292, ['Es esta. La venden 2 tiendas', 'y la Tienda 3 vende otra.']), '', 200) + g('350,40,0,.3|=|356,34,1,1.1', SI, '', 700)
    },

    /* Panel de administración */
    productos: {
      nombre: 'Productos', sirve: 'Mantener correcta la ficha de cada producto', quien: 'Para ti, que administras', enlace: 'productos.php',
      pasos: ['Cada producto tiene su ficha', 'Corriges un dato equivocado', 'El sitio muestra el cambio al instante'],
      dibujo: () => g('100,142,1,1.4|=|66,142,1,1', caja(C.verde)) +
        g('306,142,1,1|=|196,142,1,.8', tarjeta(220, 190, `<g transform="translate(0 -46)">${campo('Marca', 'Marca A')}</g><g transform="translate(0 -4)">${campo('Producto', 'Leche')}</g><g transform="translate(0 68)">${barras(160, 28)}</g>` + t(-82, 34, 'Medida', { a: 'start', n: 1, t: 15, c: C.gris }))) +
        g('388,176,1,1|388,176,0,1|=', t(0, 0, '10 L', { a: 'end', c: C.accion })) + g('388,176,0,1|388,176,1,1|262,169,1,.8', t(0, 0, '1 L', { a: 'end', c: C.verde }), '', 600) +
        g('440,250,0,1|392,176,1,1|440,250,0,1', cursor) +
        g('420,142,0,.7|=|384,142,1,1', ventana(156, 176, `<g transform="translate(0 2) scale(.8)">${caja(C.verde)}</g>` + t(0, 74, 'Leche, 1 L', { t: 16 })), '', 200) + g('450,60,0,.3|=|456,60,1,1.1', SI, '', 700)
    },
    importar: {
      nombre: 'Carga masiva', sirve: 'Sumar miles de productos de una vez', quien: 'Para ti, que administras', enlace: 'importar.php',
      pasos: ['Tienes un archivo con muchos productos', 'USKU los agrega todos juntos', 'Lo repetido no se duplica'],
      dibujo: () => g('240,140,1,1.1|100,140,1,1|90,140,.5,.85', hoja(150, 180) + [0, 1, 2, 3].map(i => `<g transform="translate(0 ${-48 + i * 38})">${fila(124, [C.verde, C.azul, C.ambar, C.verde][i])}</g>`).join('')) + [0, 1, 2, 3].map(i => g(`240,${92 + i * 38},0,1.1|${322 + (i % 2) * 76},${100 + (i > 1 ? 84 : 0)},0,.5|=`, fila(124, [C.verde, C.azul, C.ambar, C.verde][i]), '', i * 160)).join('') +
        g('380,140,0,.7|360,140,1,1|=', tarjeta(196, 216), '') + [0, 1, 2, 3].map(i => g(`100,${92 + i * 38},0,.3|${322 + (i % 2) * 76},${92 + (i > 1 ? 98 : 0)},1,.75|=`, caja([C.verde, C.azul, C.ambar, C.accion][i], 'ABCD'[i]), '', 350 + i * 200)).join('') +
        g('90,140,0,.6|=|212,140,1,.75', caja(C.verde, 'A'), '', 200) + g('90,90,0,.3|=|236,96,1,1', NO, '', 800) + t2('212,222,0|=|212,216,1', 'Ya estaba', 800, C.gris)
    },
    ofertas: {
      nombre: 'Ofertas', sirve: 'Traer los precios de las tiendas sin que hagas nada', quien: 'Trabaja solo', enlace: 'ofertas.php',
      pasos: ['Una vez al día USKU visita las tiendas', 'Lee los precios publicados', 'Los deja junto a cada producto'],
      dibujo: () => g('240,62,1,1.2|240,56,1,.9|60,44,0,.6', reloj) + g('0,0,1|0,0,0|=', linea(190, 176, 134, 136, C.naranja, 1) + linea(290, 176, 346, 136, C.naranja, 1), 'g-flujo') + g('90,90,1,.95|80,90,1,.95|40,90,0,.7', tienda('Tienda 1', C.azul)) + g('390,90,1,.95|400,90,1,.95|440,90,0,.7', tienda('Tienda 2', C.accion)) +
        g('240,196,1,1.15|=|92,142,1,1.2', marca()) + g('80,180,0,.4|154,176,1,1|330,96,1,1', precio('$$$'), '', 250) + g('400,180,0,.4|326,176,1,1|330,186,1,1', precio('$$', 1), '', 400) +
        g('0,0,0|=|0,0,1', linea(142, 142, 186, 142, C.naranja, 1), 'g-flujo') + g('240,196,0,.4|=|236,142,1,1.25', caja(C.verde)) + t2('400,102,0|=|364,102,1', 'Tienda 1', 400) + t2('400,192,0|=|364,192,1', 'Tienda 2', 550)
    },
    publicaciones: {
      nombre: 'Publicaciones', sirve: 'Decidir a qué producto corresponde un aviso confuso', quien: 'Para ti, solo cuando hay dudas', enlace: 'publicaciones.php',
      pasos: ['Una tienda usa un nombre poco claro', 'USKU propone el producto que más calza', 'Si no está seguro, tú decides'],
      dibujo: () => g('240,130,1,1.35|124,84,1,1|124,84,1,1', tarjeta(200, 84, t(0, -8, 'LCHE S/LAC 1LT', { m: 1, t: 17 }) + t(0, 22, 'Tienda 1', { n: 1, t: 15, c: C.gris }))) +
        g('0,0,0|0,0,1|0,0,0', linea(236, 100, 296, 120, C.ambar, 1), 'g-flujo') + g('0,0,0|=|0,0,1', linea(236, 100, 296, 120, C.verde)) +
        g('400,142,0,.7|358,142,1,1.35|=', caja(C.verde)) + g('358,60,0,.3|408,70,1,1.2|408,70,0,.4', DUDA, '', 450) + g('408,70,0,.3|=|408,70,1,1.2', SI, '', 900) +
        g('124,240,0,.8|=|78,190,1,1.1', pill('Sí, es', 88, C.tinta), '') + g('124,240,0,.8|=|182,190,1,1.1', pill('No es', 84, '#fff', C.tinta), '') + g('220,270,0,1|=|92,196,1,1', cursor, '', 300)
    },
    tiendasadmin: {
      nombre: 'Tiendas', sirve: 'Ver qué tiendas venden cada producto', quien: 'Para ti, que administras', enlace: 'tiendas.php',
      pasos: ['Un producto se vende en varias tiendas', 'Se unen las que venden exactamente el mismo', 'Solo esas aparecen al comparar'],
      dibujo: () => g('100,142,1,1.4|=|=', caja(C.verde)) + [['Tienda 1', C.azul, 56], ['Tienda 2', C.accion, 142], ['Tienda 3', C.gris, 228]].map((x, i) => g(`318,${x[2]},1,.8|318,${x[2]},${i === 2 ? .45 : 1},.8|${i === 2 ? '380,228,0,.5' : `318,${x[2] + 22},1,.9`}`, tienda('', x[1])) + (i === 2 ? '' : t2(`372,${x[2] + 6},1|=|376,${x[2] + 28},1`, x[0], 0)) + (i === 2 ? t2('372,234,1|372,234,.45|400,234,0', x[0], 0) : '')).join('') +
        g('0,0,0|0,0,1|0,0,0', linea(156, 126, 262, 68) + linea(156, 142, 262, 142)) + g('0,0,0|=|0,0,1', linea(156, 130, 260, 86, C.verde) + linea(156, 150, 260, 160, C.verde)) + g('0,0,0|0,0,1|0,0,0', linea(156, 158, 240, 208, C.gris, 1)) +
        g('226,95,0,.3|=|208,108,1,1', SI, '', 400) + g('226,142,0,.3|=|208,155,1,1', SI, '', 550) + g('240,196,0,.3|252,216,1,1|252,216,0,.5', NO, '', 500)
    },
    precios: {
      nombre: 'Precios', sirve: 'Anotar a mano un precio que tú comprobaste', quien: 'Opcional: Ofertas ya trae los demás', enlace: 'precios.php',
      pasos: ['Ves un precio en una tienda', 'Lo anotas con su fecha, comuna y enlace', 'El sitio lo muestra con ese respaldo'],
      dibujo: () => g('130,120,1,1.5|90,120,1,1.1|40,120,0,.7', tienda('', C.azul)) + g('300,150,1,1.2|90,216,1,.8|40,216,0,.6', caja(C.verde)) + g('404,84,1,1.4|=|=', precio('$$'), 'g-oculta') +
        g('360,142,0,.7|322,142,1,1|180,142,0,.8', tarjeta(236, 190, `<g transform="translate(0 -52)">${campo('Precio', '$$')}</g><g transform="translate(0 -12)">${campo('Fecha', 'Hoy')}</g><g transform="translate(0 28)">${campo('Comuna', 'La tuya')}</g><g transform="translate(0 68)">${campo('Enlace', 'Tienda 1')}</g>`)) +
        g('460,270,0,1|410,226,1,1|460,270,0,1', cursor, '', 400) +
        g('300,142,0,.7|=|240,142,1,1.05', ventana(330, 210, `<g transform="translate(-94 14)">${caja(C.verde)}</g>` + `<g transform="translate(4 -28) scale(1.25)">${precio('$$', 1)}</g>` + t(-34, 26, 'Visto hoy', { a: 'start' }) + t(-34, 52, 'en Tienda 1', { a: 'start', n: 1, c: C.gris })), '', 200) + g('390,70,0,.3|=|396,60,1,1.2', SI, '', 750)
    },
    historial: {
      nombre: 'Historial', sirve: 'Saber quién cambió qué, y por qué', quien: 'Para revisar o aclarar un cambio', enlace: 'historial.php',
      pasos: ['Alguien cambia un dato', 'Queda anotado con fecha y motivo', 'Puedes ver cómo estaba antes'],
      dibujo: () => g('110,150,1,1.6|60,60,1,.8|60,60,1,.8', persona(C.azul)) + g('320,142,1,1.1|320,142,0,.7|=', tarjeta(220, 100, t(-88, 6, 'Medida', { a: 'start', n: 1, c: C.gris }) + t(14, 6, '10 L', { t: 19, c: C.accion }) + `<path d="M-10 0H38" stroke="${C.accion}" stroke-width="2.5"/>` + t(92, 7, '1 L', { a: 'end', t: 24, c: C.verde }))) +
        g('60,20,0|0,0,1|=', `<path d="M60 96V250" stroke="${C.linea}" stroke-width="4" stroke-linecap="round"/>`) + [0, 1, 2].map(i => g(`60,${110 + i * 56},0,.3|60,${120 + i * 54},1,${i ? .5 : .75}|=`, `<circle r="14" fill="${i ? C.gris : C.naranja}"/>`, '', i * 150)).join('') +
        [['Cambió la medida', 'Decía 10 L'], ['Agregó una tienda', ''], ['Cargó productos', '']].map((x, i) => g(`320,142,0,.7|${i ? 210 : 212},${120 + i * 54},1,1|${i ? 210 : 212},${120 + i * 54},${i ? .35 : 1},1`, tarjeta(232, 46, t(-102, 6, x[0], { a: 'start' }), i ? 0 : C.naranja), '', 150 + i * 150)).join('') + t2('212,60,0|196,64,1|=', 'Hoy, por ti', 300, C.gris) +
        g('440,120,0,.7|=|404,142,1,1', tarjeta(124, 190, t(0, -62, 'Antes', { n: 1, c: C.gris }) + t(0, -34, '10 L', { t: 22, c: C.accion }) + `<path d="M0 -18V8M-8 0L0 9L8 0" fill="none" stroke="${C.tinta}" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>` + t(0, 40, 'Después', { n: 1, c: C.gris }) + t(0, 68, '1 L', { t: 22, c: C.verde })), '', 200)
    }
  };
  function t2(k, s, espera, c) { return g(k, t(0, 0, s, { a: /Compra|Empresa|^IA$|Tienda/.test(s) ? 'start' : 'middle', t: 16, c: c }), '', espera == null ? 500 : espera); }

  /* ---------- Reproductor ---------- */
  const vivas = [];
  let actual = null;
  const leer = k => { try { return localStorage.getItem(k); } catch (e) { return null; } };
  const guardar = (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* sin almacenamiento: se vuelve a mostrar */ } };
  const ICONO = { play: '<path d="M7 4.5V19.5L19.5 12Z"/>', pausa: '<path d="M7 5H10.5V19H7ZM13.5 5H17V19H13.5Z"/>', otra: '<path d="M12 5a7 7 0 1 1-6.6 4.7l1.9.7A5 5 0 1 0 12 7v3L7 6l5-4Z"/>' };

  function crear(el) {
    const id = el.dataset.guia, d = G[id];
    if (!d) return;
    const n = d.pasos.length, clave = 'usku.guia.' + id;
    const plegable = el.dataset.plegable !== undefined, H = el.dataset.nivel || 'h2';
    el.classList.add('guia');
    el.innerHTML = `
      <button type="button" class="g-abrir" hidden><svg viewBox="0 0 24 24" aria-hidden="true">${ICONO.play}</svg>¿Para qué sirve esta sección?</button>
      <div class="g-cuerpo">
        <div class="g-escena"><svg viewBox="0 0 480 280" aria-hidden="true" focusable="false">${d.dibujo()}</svg></div>
        <div class="g-texto"><p class="g-quien">${el.dataset.modulo !== undefined ? d.nombre : d.quien}</p><${H} class="g-sirve">${d.sirve}</${H}>
          <ol class="g-pasos">${d.pasos.map((p, i) => `<li><button type="button" data-i="${i}"><i aria-hidden="true"></i><span>${p}</span></button></li>`).join('')}</ol>
          <div class="g-mandos"><button type="button" class="g-play"><svg viewBox="0 0 24 24" aria-hidden="true"></svg><span></span></button>${plegable ? '<button type="button" class="g-cerrar">Ocultar</button>' : ''}${el.dataset.modulo !== undefined && (d.enlace || d.ruta) ? `<a class="g-ir" href="${d.enlace || d.ruta}"><span class="g-solo">Ir a ${d.nombre}</span><span aria-hidden="true">Abrir</span> <span aria-hidden="true">→</span></a>` : ''}</div>
        </div>
      </div>`;
    const piezas = Array.from(el.querySelectorAll('.gk')).map(p => { const k = []; p.dataset.k.split('|').forEach((s, i) => k.push(s === '=' ? k[i - 1] : s.split(',').map(Number))); return { p, k }; });
    const play = el.querySelector('.g-play'), cuerpo = el.querySelector('.g-cuerpo'), abrir = el.querySelector('.g-abrir');
    const o = { el, paso: n - 1, visible: false, vista: false, sonando: false, manual: false, reloj: 0 };
    const pintar = i => {
      o.paso = i; el.dataset.paso = i;
      piezas.forEach(({ p, k }) => { const s = k[Math.min(i, k.length - 1)]; p.style.transform = `translate(${s[0]}px,${s[1]}px) scale(${s[3] == null ? 1 : s[3]})`; p.style.opacity = s[2]; });
      el.querySelectorAll('.g-pasos button').forEach((b, j) => { b.toggleAttribute('data-hecho', j < i); if (j === i) b.setAttribute('aria-current', 'step'); else b.removeAttribute('aria-current'); });
    };
    const boton = () => { const fin = !o.sonando && o.vista && o.paso === n - 1; play.querySelector('svg').innerHTML = o.sonando ? ICONO.pausa : fin ? ICONO.otra : ICONO.play; play.querySelector('span').textContent = o.sonando ? 'Pausar' : fin ? 'Ver de nuevo' : 'Reproducir'; play.setAttribute('aria-label', play.textContent.trim() + ': ' + d.sirve); el.toggleAttribute('data-sonando', o.sonando); };
    const agenda = () => { clearTimeout(o.reloj); o.reloj = setTimeout(() => { if (o.paso < n - 1) { pintar(o.paso + 1); agenda(); } else { o.vista = true; guardar(clave, 'vista'); o.parar(); siguiente(); } }, PASO_MS); };
    o.parar = () => { clearTimeout(o.reloj); o.sonando = false; if (actual === o) actual = null; boton(); };
    o.tocar = desde => {
      if (actual && actual !== o) actual.parar();
      actual = o; o.sonando = true;
      if (desde === 0 && o.paso !== 0) { el.classList.add('g-corte'); pintar(0); void el.offsetWidth; el.classList.remove('g-corte'); }
      else pintar(desde);
      boton(); agenda();
    };
    play.onclick = () => { if (o.sonando) { o.manual = true; o.parar(); } else { o.manual = false; o.tocar(o.paso === n - 1 ? 0 : o.paso); } };
    el.querySelectorAll('.g-pasos button').forEach(b => b.onclick = () => { o.manual = true; o.parar(); pintar(+b.dataset.i); boton(); });
    const plegar = si => { cuerpo.hidden = si; abrir.hidden = !si; if (si) o.parar(); };
    if (plegable) {
      el.querySelector('.g-cerrar').onclick = () => { guardar(clave, 'vista'); o.manual = true; plegar(true); abrir.focus(); };
      abrir.onclick = () => { plegar(false); o.manual = false; play.focus(); if (!quieto.matches) o.tocar(0); };
      if (leer(clave)) { o.manual = true; plegar(true); }
    }
    el.classList.add('g-corte'); pintar(n - 1); boton(); void el.offsetWidth; el.classList.remove('g-corte');
    vivas.push(o);
    if (ojo) ojo.observe(el);
  }
  // Una sola animación a la vez: al terminar, sigue la próxima que esté a la vista
  function siguiente() {
    if (actual || quieto.matches || document.hidden) return;
    const o = vivas.find(v => v.visible && !v.vista && !v.manual && v.el.isConnected);
    if (o) o.tocar(0);
  }
  const ojo = 'IntersectionObserver' in window ? new IntersectionObserver(es => {
    es.forEach(e => { const o = vivas.find(v => v.el === e.target); if (!o) return; o.visible = e.isIntersecting; if (!o.visible && o.sonando) o.parar(); });
    siguiente();
  }, { threshold: .55 }) : null;
  document.addEventListener('visibilitychange', () => { if (document.hidden) { if (actual) actual.parar(); } else siguiente(); });

  window.USKUGuias = {
    montar(raiz) {
      for (let i = vivas.length - 1; i >= 0; i--) if (!vivas[i].el.isConnected) { vivas[i].parar(); if (ojo) ojo.unobserve(vivas[i].el); vivas.splice(i, 1); }
      (raiz || document).querySelectorAll('[data-guia]:not(.guia)').forEach(el => crear(el));
    },
    datos: G
  };
})();
