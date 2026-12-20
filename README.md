# USKU · ¿Es el mismo producto?

Identifica la presentación exacta de un producto envasado, explica qué coincide y compara solo tiendas con el mismo código de barras. Piloto Chile (leche, 20 presentaciones).

- **Stack:** PHP 7.4+ y MySQL/MariaDB, sin dependencias. Pensado para hosting compartido con cPanel.
- **Instalación:** ver [GUIA-INSTALACION.md](GUIA-INSTALACION.md).
- **Sitio:** `index.php` (vistas en `assets/js/app.js`, reglas en `assets/js/engine.js`).
- **Panel:** `admin/` (productos, tiendas, precios verificados, historial, cuentas).
- **API:** `api/v1/productos.php?ean=…|id=…` (solo lectura).
- **Pruebas del motor:** `node tests/motor.js` (P01–P15, C01–C20, lote CSV).

Fuente de verdad del proyecto: página de Notion «USKU | Identidad y comparación de productos».
Contiene referencias comerciales reales: no publicar como demo pública sin la copia con nombres genéricos.
