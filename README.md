# USKU · ¿Es el mismo producto?

Identifica la presentación exacta de un producto envasado, explica qué coincide y compara solo tiendas con el mismo código de barras. Piloto Chile: 20 presentaciones de leche revisadas y una base abierta de 11.021 productos sin verificar.

- **Stack:** PHP 7.4+ y MySQL/MariaDB, sin dependencias. Pensado para hosting compartido con cPanel.
- **Instalación:** ver [GUIA-INSTALACION.md](GUIA-INSTALACION.md).
- **Sitio:** `index.php` (vistas en `assets/js/app.js`, reglas en `assets/js/engine.js`).
- **Panel:** `admin/` (productos, tiendas, precios verificados, historial, cuentas).
- **Escáner:** `assets/js/scanner.js` (cámara con BarcodeDetector o ZXing 0.21.3 en `assets/vendor`, Apache-2.0; lectura desde foto). La cámara requiere https.
- **Catálogo grande:** `inc/catalogo.php` (búsqueda FULLTEXT y carga por tandas), `inc/migrar.php` (esquema; se aplica solo), `api/v1/catalogo.php` (consultas del sitio). La página solo lleva embebidas las fichas revisadas; el resto se pide al servidor.
- **Base abierta:** `inc/catalogo/abierto.ndjson`, generada con `herramientas/construir_catalogo.py` desde las descargas oficiales de Open Food Facts (ODbL).
- **Paquetes:** `herramientas/empaquetar.sh 0.5 CARPETA`. La actualización excluye el `.htaccess` de la raíz porque cPanel guarda ahí la clave de acceso al sitio.
- **API:** `api/v1/productos.php?ean=…|id=…|q=…` (solo lectura).
- **Motor de identidad:** `inc/identidad.php`; panel en `admin/publicaciones.php`. Ver «Identidad canónica».
- **Pruebas de identidad:** `php tests/identidad.php` (con `USKU_DSN` revisa además 1.000 fichas del catálogo).
- **Pruebas del motor:** `node tests/motor.js` (P01–P15, C01–C20, lote CSV y otras categorías con datos sintéticos).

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

- `POST api/v1/resolve-product` con `query_title`, `query_url` o `gtin`; opcionales `brand` y `merchant_hint`. `decision`: `MATCH`, `VARIANT_REQUIRED` (se conoce el producto, falta `missing`), `AMBIGUOUS` o `NOT_FOUND`.
- `GET api/v1/canonical-products/{canonical_id}/offers?variant_id=…`
- `best_deal` solo existe dentro de una variante, con precio de los últimos 30 días y sin quiebre de stock.
- Sin mod_rewrite: `resolve-product.php` y `canonical-products.php?id=…`.

Fuente de verdad del proyecto: página de Notion «USKU | Identidad y comparación de productos».
Contiene referencias comerciales reales: no publicar como demo pública sin la copia con nombres genéricos.
