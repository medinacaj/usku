# USKU · ¿Es el mismo producto?

Identifica la presentación exacta de un producto envasado, explica qué coincide y compara solo tiendas con el mismo código de barras. Piloto Chile: 20 presentaciones de leche revisadas y una base abierta de 11.021 productos sin verificar.

- **Stack:** PHP 7.4+ y MySQL/MariaDB, sin dependencias. Pensado para hosting compartido con cPanel.
- **Instalación:** ver [GUIA-INSTALACION.md](GUIA-INSTALACION.md).
- **Sitio:** `index.php` (vistas en `assets/js/app.js`, reglas en `assets/js/engine.js`).
- **Panel:** `admin/` (productos, tiendas, precios verificados, historial, cuentas).
- **Escáner:** `assets/js/scanner.js` (cámara con BarcodeDetector o ZXing 0.21.3 en `assets/vendor`, Apache-2.0; lectura desde foto). La cámara requiere https.
- **Catálogo grande:** `inc/catalogo.php` (búsqueda FULLTEXT y carga por tandas), `inc/migrar.php` (esquema; se aplica solo), `api/v1/catalogo.php` (consultas del sitio). La página solo lleva embebidas las fichas revisadas; el resto se pide al servidor.
- **Base abierta:** `inc/catalogo/abierto.ndjson`, generada con `herramientas/construir_catalogo.py` desde las descargas oficiales de Open Food Facts (ODbL).
- **Paquetes:** `herramientas/empaquetar.sh 0.4 CARPETA`. La actualización excluye `.htaccess` porque cPanel guarda ahí la clave de acceso al sitio.
- **API:** `api/v1/productos.php?ean=…|id=…|q=…` (solo lectura).
- **Pruebas del motor:** `node tests/motor.js` (P01–P15, C01–C20, lote CSV y otras categorías con datos sintéticos).

Fuente de verdad del proyecto: página de Notion «USKU | Identidad y comparación de productos».
Contiene referencias comerciales reales: no publicar como demo pública sin la copia con nombres genéricos.
