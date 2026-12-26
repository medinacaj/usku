# USKU · Compra en línea el producto correcto

Parte de un solo producto (nombre, enlace o código de barras) y confirma cuál es, en qué se basa y en qué otras tiendas está exactamente el mismo. El precio es un dato más de cada tienda. Piloto Chile: 20 presentaciones de leche revisadas y una base abierta de 11.021 productos sin verificar.

- **Stack:** PHP 7.4+ y MySQL/MariaDB, sin dependencias. Pensado para hosting compartido con cPanel.
- **Instalación:** ver [GUIA-INSTALACION.md](GUIA-INSTALACION.md).
- **Sitio:** `index.php` (vistas en `assets/js/app.js`, reglas en `assets/js/engine.js`).
- **Panel:** `admin/` (productos, tiendas, precios verificados, historial, cuentas).
- **Escáner:** `assets/js/scanner.js` (cámara con BarcodeDetector o ZXing 0.21.3 en `assets/vendor`, Apache-2.0; lectura desde foto). La cámara requiere https.
- **Catálogo grande:** `inc/catalogo.php` (búsqueda FULLTEXT y carga por tandas), `inc/migrar.php` (esquema; se aplica solo), `api/v1/catalogo.php` (consultas del sitio). La página solo lleva embebidas las fichas revisadas; el resto se pide al servidor.
- **Base abierta:** `inc/catalogo/abierto.ndjson`, generada con `herramientas/construir_catalogo.py` desde las descargas oficiales de Open Food Facts (ODbL).
- **Paquetes:** `herramientas/empaquetar.sh 0.7 CARPETA`. La actualización excluye el `.htaccess` de la raíz porque cPanel guarda ahí la clave de acceso al sitio.
- **Actualización automática:** `cron/actualizar.php` instala en el hosting lo que se fusiona a `main`. Fusionar es publicar. Respalda, revisa el PHP, abre la versión nueva y, si falla, restaura la anterior (los cambios de base no se deshacen: deben solo agregar). Estado en `api/v1/version.php`; respaldo y registro en `~/.usku-actualizador/CARPETA`. Si el repositorio es privado, lee la clave de GitHub (solo lectura, permiso «Contents») del archivo `token` de esa carpeta; `con_clave`, `revisada` y `error` en `version.php` dicen si funciona. Pruebas: `php tests/actualizar.php`.
- **API:** `api/v1/productos.php?ean=…|id=…|q=…` (solo lectura).
- **Motor de identidad:** `inc/identidad.php`; panel en `admin/publicaciones.php`. Ver «Identidad canónica».
- **Pruebas de identidad:** `php tests/identidad.php` (con `USKU_DSN` revisa además 1.000 fichas del catálogo).
- **Pruebas del motor:** `node tests/motor.js` (P01–P15, C01–C20, lote CSV y otras categorías con datos sintéticos).

## Ofertas con condiciones (0.12)

- `precios.promos` (JSON, esquema 7) guarda lo que no paga cualquiera por una unidad: `cantidad`, `total` y `quien` (`todos`, `club` = Club Unimarc, `prime` = Jumbo Prime, `tarjeta` = Tarjeta Cencosud). `precio_clp` no cambia de significado y el «precio más bajo» no las cuenta.
- Si cambia la oferta se agrega una fila a `precios`, igual que con el precio: sirve como historial.
- Una condición que no se reconoce no se guarda. Tampoco una oferta que no abarata la unidad.
- Unimarc: `priceDetail`. Jumbo: `items[0].promotions`. Santa Isabel: las mismas `promotions`, dentro de los datos con que la página dibuja sus tarjetas (`promociones_pagina`). Formatos vistos el 2026-12-26.
- API: `conditional_offers` en las ofertas canónicas y `ofertas_con_condicion` en `api/v1/productos.php`.

## Certeza de una publicación (0.11)

- `inc/publicacion.php` responde si una publicación de internet es exactamente un producto. Vistas en `assets/js/verificar.js` (`#/publicacion?t=…&es=ID`). Pruebas: `php tests/publicacion.php`.
- Lee la dirección que la persona ya tiene; **no visita la tienda**. Por eso sirve también con tiendas que no se leen (Lider, Tottus, Mercado Libre).
- Orden: publicación ya leída (por dirección o por el nombre que lleva dentro) → código de barras en el enlace → título del enlace o pegado.
- Lider numera sus fichas con el código de barras sin el último dígito, que se calcula. Comprobado con dos productos el 2026-12-23; si el título del enlace contradice al código, no se confirma.
- Un código de otro país encontrado en un enlace vale solo si ya está en el catálogo.

## Ofertas automáticas (0.7)

- `inc/ofertas_auto.php` (lectura y unión), `cron/ofertas.php` (Cron de cPanel), `admin/ofertas.php` (activar, probar, avance). Pruebas: `php tests/ofertas.php` con una base desechable.
- Fuentes: Unimarc (grupo SMU), y Jumbo y Santa Isabel (ambas Cencosud: entre sí no confirman nada).
  - Unimarc: datos `__NEXT_DATA__` de `/category/…?page=N`, 50 por página, **con código de barras**. No publica `robots.txt` ni `ai.txt` (404) y sus términos no restringen la lectura (2026-12-22). Cada semana se vuelve a leer `robots.txt` y se respeta lo que excluya. El precio es el que paga cualquiera por una unidad; ver «Ofertas con condiciones». Los agotados se guardan si traen precio y código de fábrica. Los códigos que empiezan en 2 son internos y se descartan.
  - Cuando Unimarc nombra igual (marca, nombre y medida) un producto que Jumbo o Santa Isabel dejaron en ficha propia, esas ofertas pasan a la ficha con código de barras (`absorber_fichas`, método `GTIN_TITLE`).
- Jumbo y Santa Isabel: su `ai.txt` permite scraping con atribución. Comprobado en sus sitios el 2026-12-22. No entregan código de barras.
  - Jumbo: `POST /api/catalog` (publicada en su `openapi.json`, sin clave). La respuesta real difiere de la documentada: datos en `items[0]`, colecciones numeradas, 100 por consulta y las primeras 10.000 posiciones. Se recorre por precio ascendente y descendente.
  - Santa Isabel: su API responde vacía. Se leen los datos schema.org (`ItemList`) de las páginas de categoría, 40 por página.
  - Se omite lo vendido al peso: el precio viene por fracción de kilo y no es comparable.
- `ai.txt` se vuelve a leer cada semana; sin permiso explícito, la tienda se desactiva. Ante 401, 403, 429 o 5xx se espera 1 h, 4 h y luego un día. No se usan rodeos.
- Unión: código de barras; o marca + nombre + medida iguales; o, entre tiendas del mismo grupo, nombre y marca idénticos (o la misma dirección sin contradicciones). Lo demás queda en ficha propia (`origen = 'tienda'`), sin cola de revisión. Identidad `automatica`.
- Un precio sin cambios solo renueva `capturado`; `creado` conserva desde cuándo rige. Vence a los 3 días.
- Tottus no se incluye: sus términos exigen permiso escrito para usar su catálogo.
- Lider no se incluye: su `robots.txt` excluye las páginas de productos y el sitio pide verificación humana.

## Identidad canónica (etapa 1)

| Especificación | En USKU |
| --- | --- |
| `canonical_products` | `canonicos`: marca, modelo y nombre común, sin tamaño ni color |
| `product_variants` | `productos`: tamaño, color, capacidad, envase y **código de barras** |
| `merchants` | `comercios` |
| `merchant_listings` | `ofertas` (precios con fecha en `precios`) |
| `entity_resolution_logs` | `coincidencias` |

1. **Código de barras:** confirma solo (1,0). Si el título declara otro tamaño, pack o color, pasa a revisión.
2. **Reglas de texto:** marca + modelo, o marca + nombre + medida (0,95). Proponen; confirma una persona. Un código, tamaño, color, capacidad o versión distintos impiden unir.
3. **Vectores** y 4. **LLM:** no incluidos. Necesitan PostgreSQL + pgvector o una API de pago. Entrarían en `resolver()` después de las reglas, solo para proponer.

Los puntajes son una escala fija por método, no una probabilidad medida.

API para agentes (solo lectura):

- **Antes de comprar:** `POST api/v1/resolve-product` con `query_url` (o `query_title`) y `expected_id` (ID de variante o código USKU) o `expected_gtin`. `expected.same_product` es `true`, `false` o `null` (no se puede afirmar), con `reason`, `missing` y `evidence` dato por dato.
- `certainty`: `CONFIRMED` (código de barras o revisión de una persona), `CONSISTENT` (calza marca, nombre y medida, sin código), `MISSING_DATA`, `DIFFERENT`, `UNKNOWN` (sin ficha) o `UNREADABLE` (el enlace no dice qué producto es).
- `POST api/v1/resolve-product` con `query_title`, `query_url` o `gtin`; opcionales `brand` y `merchant_hint`. `decision`: `MATCH`, `VARIANT_REQUIRED` (se conoce el producto, falta `missing`), `AMBIGUOUS` o `NOT_FOUND`.
- `GET api/v1/canonical-products/{canonical_id}/offers?variant_id=…`
- `best_deal` solo existe dentro de una variante, con precio de los últimos 30 días y sin quiebre de stock.
- Sin mod_rewrite: `resolve-product.php` y `canonical-products.php?id=…`.

Fuente de verdad del proyecto: página de Notion «USKU | Identidad y comparación de productos».
Contiene referencias comerciales reales: no publicar como demo pública sin la copia con nombres genéricos.
