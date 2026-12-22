// Ejecutar: node tests/run.js
// Reproduce los casos controlados P01–P15 (Notion 6.3) y comprueba la identificación de consultas del banco C01–C20 (6.6).
const fs = require('fs'), path = require('path'), vm = require('vm');
const ctx = {}; vm.createContext(ctx);
const seed = JSON.parse(fs.readFileSync(path.join(__dirname, '..', 'inc', 'seed.json'), 'utf8'));
seed.loteEjemplo = ['codigo_local,titulo,envase_declarado,ean','A-1001,Leche Colun semidescremada sin lactosa 1 L,Edge,7802920007410','A-1002,Leche Colun semidescremada sin lactosa 1 L,,','A-1003,Leche Colun semidescremada sin lactosa 1 L,Edge,7802920009322','A-1004,Leche Colun descremada sin lactosa 1 L,Mid,7802920009339','A-1005,Leche Colun s/lactosa semi 1 L,Edge,7802920007411','A-1006,Leche Soprole entera natural 1 L,,','A-1007,Pack leche Colun vainilla 6 x 200 cc,,'].join('\n');
ctx.USKU_DATA = seed;
vm.runInContext(fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'engine.js'), 'utf8'), ctx);
const U = ctx.USKU, P = id => U.registroDe(U.porId(id));

let ok = 0, fail = 0;
function check(nombre, obtenido, esperado) {
  const pass = obtenido === esperado;
  pass ? ok++ : fail++;
  console.log((pass ? '✓' : '✗') + ' ' + nombre.padEnd(72) + ' esperado: ' + esperado + (pass ? '' : '  obtenido: ' + obtenido));
}

console.log('— Casos controlados P01–P15 —');
const c = (a, b) => U.comparar(a, b).decision;
check('P01 Mismo EAN, Colun Entera 200 ml', c(P('CL-LCH-002'), P('CL-LCH-002')), 'exacto');
check('P02 EAN inválido por dígito alterado', c(Object.assign(P('CL-LCH-002'), { ean: '7802920801859' }), P('CL-LCH-002')), 'no_confirmado');
check('P03 Mismo EAN, volumen contradictorio', c(Object.assign(P('CL-LCH-002'), { ml: 1000 }), P('CL-LCH-002')), 'no_confirmado');
check('P04 Soprole entera 1 L vs 200 ml', c(P('CL-LCH-011'), P('CL-LCH-012')), 'distinto');
check('P05 Soprole entera natural vs Zerolacto', c(P('CL-LCH-011'), P('CL-LCH-017')), 'distinto');
check('P06 Soprole entera natural vs Cremosa', c(P('CL-LCH-011'), P('CL-LCH-016')), 'distinto');
check('P07 Colun semi sin lactosa Mid vs Edge', c(P('CL-LCH-007'), P('CL-LCH-008')), 'distinto');
check('P08 Colun semi natural Mid vs Edge', c(P('CL-LCH-003'), P('CL-LCH-004')), 'distinto');
const p09 = Object.assign(U.atributosDe(U.norm('Colun semidescremada sin lactosa 1 L')), { unidades: 1, linea: 'sin lactosa' });
check('P09 Solo "Colun semidescremada sin lactosa 1 L" vs Mid', c(p09, P('CL-LCH-007')), 'no_confirmado');
check('P10 Pack 6×200 vs unidad 200 ml (sintético)', c({ marca: 'Colun', grasa: 'semidescremada', sabor: 'vainilla', ml: 200, unidades: 6 }, { marca: 'Colun', grasa: 'semidescremada', sabor: 'vainilla', ml: 200, unidades: 1 }), 'distinto');
check('P11 Mismos atributos sin EAN ni evidencia', c(P('CL-LCH-011'), P('CL-LCH-011')), 'no_confirmado');
check('P12 Mismos atributos sin EAN, verificación independiente', c(Object.assign(P('CL-LCH-011'), { verificado: true }), Object.assign(P('CL-LCH-011'), { verificado: true })), 'exacto');
check('P13 Colun vs Soprole entera 1 L', c(Object.assign(P('CL-LCH-001'), { ean: undefined }), P('CL-LCH-011')), 'distinto');
check('P14 Colun descremada sin lactosa 1 L vs 200 ml', c(Object.assign(P('CL-LCH-009'), { ean: undefined }), Object.assign(P('CL-LCH-010'), { ean: undefined })), 'distinto');
check('P15 EAN repetido con multiplicidad contradictoria', c(Object.assign(P('CL-LCH-002'), { unidades: 6 }), P('CL-LCH-002')), 'no_confirmado');

console.log('\n— Identificación de consultas (banco 6.6) —');
const id = q => { const r = U.identificar(q); return r.tipo === 'ficha' ? r.producto.id : r.tipo === 'eleccion' ? 'eleccion:' + r.opciones.map(o => o.id).join('+') : r.tipo; };
check('C01 Colun entera cajita 200 cc, una unidad', id('Colun entera natural en cajita de 200 cc: busca una unidad, no una caja de varias.'), 'CL-LCH-002');
check('C02 Colun entera litro, excluye sin lactosa', id('Colun entera natural caja familiar de un litro: excluye la versión sin lactosa.'), 'CL-LCH-001');
check('C03 Colun semi 1000 ml Edge', id('Colun blanca semidescremada 1000 ml, envase Edge: solo esa presentación.'), 'CL-LCH-004');
check('C04 Colun semi 1 L Mid, descarta Edge', id('Colun blanca semidescremada 1 L, envase Mid: descarta Edge.'), 'CL-LCH-003');
check('C05 Colun descremada natural litro', id('Colun leche descremada natural de litro: no la sin lactosa.'), 'CL-LCH-005');
check('C06 Colun entera sin lactosa litro', id('Colun leche entera sin lactosa de litro: no semidescremada.'), 'CL-LCH-006');
check('C07 Código 7802920009322', id('7802920009322'), 'CL-LCH-007');
check('C08 Colun semi sin lactosa litro sin etiqueta', id('Leche Colun semidescremada sin lactosa de litro, no tengo etiqueta ni foto'), 'eleccion:CL-LCH-007+CL-LCH-008');
check('C09 Colun descremada sin lactosa 200 cc', id('Busca Colun descremada sin lactosa de 200 cc en vez de la familiar de litro.'), 'CL-LCH-010');
check('C10 Colun descremada sin lactosa litro Mid', id('Encuentra Colun descremada sin lactosa de litro, formato Mid; no uses una caja Edge.'), 'CL-LCH-009');
check('C11 Soprole entera litro, no Cremosa ni Zerolacto', id('Soprole natural entera de litro: no Cremosa y no Zerolacto.'), 'CL-LCH-011');
check('C12 Soprole entera 200 ml', id('Soprole natural entera de 200 ml: no semidescremada.'), 'CL-LCH-012');
check('C13 Soprole semi 1.000 ml, excluye Zerolacto', id('Soprole natural semidescremada en caja 1.000 ml: excluye Zerolacto.'), 'CL-LCH-013');
check('C14 Soprole semi 200 cc', id('Soprole semidescremada natural 200 cc: no confundir con la de 1 L.'), 'CL-LCH-014');
check('C15 Soprole descremada litro, excluye sin lactosa', id('Soprole descremada natural caja de un litro: excluye sin lactosa.'), 'CL-LCH-015');
check('C16 Soprole Entera Cremosa litro', id('Soprole Entera Cremosa de un litro'), 'CL-LCH-016');
check('C17 Soprole Zerolacto entera 1 L', id('Soprole Zerolacto entera: una caja de 1 L, no semidescremada.'), 'CL-LCH-017');
check('C18 Soprole Zerolacto litro, no sé la grasa', id('Soprole Zerolacto de litro, no sé si es entera o descremada'), 'variedad');
check('C19 Pack Colun vainilla 6×200 cc', id('Encuentra el pack Colun vainilla 6×200 cc'), 'CL-LCH-020');
check('C20 EAN 7802920007411 (dígito inválido)', id('7802920007411'), 'no_confirmado');

console.log('\n— Revisión de lote de ejemplo —');
const lote = U.parseCSV(ctx.USKU_DATA.loteEjemplo).filas.map(U.revisarFila).map(r => r.etiqueta);
check('Lote fila 1 Edge + EAN Edge', lote[0], 'Coincide');
check('Lote fila 2 sin envase ni código', lote[1], 'Requiere revisión');
check('Lote fila 3 Edge declarado + EAN Mid', lote[2], 'El EAN indica Mid');
check('Lote fila 5 EAN con dígito alterado', lote[4], 'Código inválido');
check('Lote fila 7 pack sin código', lote[6], 'Falta el código');

console.log('\n— Otras categorías (datos sintéticos de prueba, no reales) —');
{
  const c2 = {}; vm.createContext(c2);
  const cat = JSON.parse(JSON.stringify(seed.catalogo)).concat([
    { id: 'T-ACE-001', categoria: 'aceite', marca: 'Marca A', variedad: 'maravilla', ml: 1000, unidades: 1, envase: 'Botella', ean: '2000000000015', estadoEan: 'documentado', fuentes: [] },
    { id: 'T-ACE-002', categoria: 'aceite', marca: 'Marca A', variedad: 'maravilla', ml: 1000, unidades: 1, envase: 'Bolsa', ean: '2000000000022', estadoEan: 'documentado', fuentes: [] },
    { id: 'T-ACE-003', categoria: 'aceite', marca: 'Marca A', variedad: 'oliva extra virgen', ml: 500, unidades: 1, envase: 'Botella', ean: '2000000000039', estadoEan: 'documentado', fuentes: [] },
    { id: 'T-ARR-001', categoria: 'arroz', marca: 'Marca B', variedad: 'grado 2 grano largo', g: 1000, unidades: 1, ean: '2000000000046', estadoEan: 'documentado', fuentes: [] },
    { id: 'T-ARR-002', categoria: 'arroz', marca: 'Marca B', variedad: 'grado 1 grano largo', g: 1000, unidades: 1, ean: '2000000000053', estadoEan: 'documentado', fuentes: [] },
    { id: 'T-PAN-001', categoria: 'pañales', marca: 'Marca C', variedad: 'talla G', cuenta: 48, unidades: 1, ean: '2000000000060', estadoEan: 'documentado', fuentes: [] },
    { id: 'T-ARR-003', categoria: 'arroz', marca: 'Marca B', variedad: 'grado 2 grano largo', g: 5000, unidades: 1, envase: 'Caja', ean: '2000000000084', estadoEan: 'documentado', fuentes: [] },
    { id: 'T-PAN-002', categoria: 'pañales', marca: 'Marca C', variedad: 'talla XG', cuenta: 40, unidades: 1, ean: '2000000000077', estadoEan: 'documentado', fuentes: [] }
  ]);
  c2.USKU_DATA = { catalogo: cat, observaciones: [], fueraDeRecuento: [] };
  vm.runInContext(fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'engine.js'), 'utf8'), c2);
  const V = c2.USKU;
  const id2 = q => { const r = V.identificar(q); return r.tipo === 'ficha' ? r.producto.id : r.tipo === 'eleccion' ? 'eleccion:' + r.opciones.map(o => o.id).join('+') : r.tipo; };
  check('Aceite maravilla 1 L sin envase → elegir envase', id2('aceite maravilla Marca A 1 litro'), 'eleccion:T-ACE-001+T-ACE-002');
  check('Aceite maravilla 1 L en bolsa', id2('aceite maravilla marca a 1 L bolsa'), 'T-ACE-002');
  check('Aceite de oliva 500 ml', id2('Marca A aceite de oliva 500 ml'), 'T-ACE-003');
  check('Arroz grado 2, 1 kg', id2('arroz grado 2 Marca B 1 kg'), 'T-ARR-001');
  check('Arroz 1 kg sin grado → falta variedad', id2('arroz Marca B 1 kg'), 'variedad');
  check('Pañales talla G 48 unidades', id2('pañales Marca C talla G 48 unidades'), 'T-PAN-001');
  check('Pañales por código', id2('2000000000077'), 'T-PAN-002');
  check('La leche sigue igual con más categorías', id2('7802920009322'), 'CL-LCH-007');
  check('C02 con envase «Caja» en el catálogo', id2('Colun entera natural caja familiar de un litro: excluye la versión sin lactosa.'), 'CL-LCH-001');
  check('C11 con más categorías', id2('Soprole natural entera de litro: no Cremosa y no Zerolacto.'), 'CL-LCH-011');
  check('Arroz grado 1 vs grado 2 → distinto', V.comparar(V.registroDe(cat.find(p => p.id === 'T-ARR-001')), Object.assign(V.registroDe(cat.find(p => p.id === 'T-ARR-002')), { ean: undefined })).decision, 'distinto');
}

console.log('\n' + ok + ' correctos, ' + fail + ' fallidos');
process.exit(fail ? 1 : 0);
