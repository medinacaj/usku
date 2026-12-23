# USKU · Cómo instalarlo en tu hosting (cPanel)

Tiempo estimado: 15 minutos. No necesitas saber programar.

> **¿Ya tienes USKU instalado?** No repitas la instalación: ve a «Actualizar un sitio ya instalado», más abajo.

## Lo que necesitas

- Acceso a cPanel de tu hosting.
- El archivo **USKU-v0.7-instalacion-nueva.zip**.
- Un certificado SSL activo (https://). Es gratis en cPanel → **SSL/TLS Status** o **Let's Encrypt**. Sin https el escáner no puede abrir la cámara del celular; solo podrá leer fotos.
- PHP 7.4 o superior (casi todos los hostings lo tienen; se revisa en cPanel → «Seleccionar versión de PHP» o «MultiPHP Manager»).

## Paso 1 · Subir los archivos

1. Entra a cPanel y abre **Administrador de archivos**.
2. Entra a la carpeta **public_html**.
   - Si quieres que USKU quede en `tudominio.cl/usku`, crea dentro una carpeta llamada `usku` y entra en ella.
   - Si quieres usar un subdominio (por ejemplo `usku.tudominio.cl`), créalo primero en cPanel → **Dominios** y entra a la carpeta que te indique.
3. Pulsa **Cargar** y sube `USKU-v0.7-instalacion-nueva.zip`.
4. Vuelve a la carpeta, haz clic derecho sobre el zip y elige **Extraer**. Luego borra el zip.
5. Deben quedar a la vista: `index.php`, `install.php`, y las carpetas `admin`, `api`, `assets` e `inc`. Si quedaron dentro de otra carpeta `usku`, muévelas un nivel arriba.

## Paso 2 · Crear la base de datos

1. En cPanel abre **Bases de datos MySQL** (o «Asistente de bases de datos MySQL»).
2. Crea una base de datos, por ejemplo `usku`. cPanel le agrega tu prefijo: quedará como `micuenta_usku`. **Anota el nombre completo.**
3. Crea un usuario, por ejemplo `uskuadmin`, con una contraseña fuerte (usa el generador). Quedará como `micuenta_uskuadmin`. **Anota el usuario y la contraseña.**
4. En «Agregar usuario a la base de datos», elige ese usuario y esa base, pulsa **Agregar** y marca **Todos los privilegios**.

## Paso 3 · Ejecutar el instalador

1. Abre en el navegador `https://tudominio.cl/usku/install.php` (o la dirección donde lo subiste).
2. Completa:
   - **Servidor:** deja `localhost`.
   - **Nombre de la base, usuario y contraseña:** los que anotaste en el paso 2.
   - **Tu cuenta del panel:** tu nombre, tu correo y una contraseña de al menos 10 caracteres. Con esto entrarás al panel.
3. Pulsa **Instalar**. Verás «Instalación lista».
4. **Importante:** vuelve al Administrador de archivos y **borra `install.php`**.

## Paso 4 · Usarlo

- **Sitio público:** `https://tudominio.cl/usku/`
- **Panel de administración:** `https://tudominio.cl/usku/admin/`
- **API de consulta:** `https://tudominio.cl/usku/api/v1/productos.php?ean=7802920007410`

El sitio queda marcado para que Google no lo indexe mientras sea un piloto.

## Qué puedes hacer en el panel

| Sección | Para qué sirve |
| --- | --- |
| Inicio | Resumen y tareas pendientes. |
| Productos | Agregar o corregir presentaciones de cualquier categoría (leche, aceite, arroz, pañales u otra): marca, variedad, contenido, envase, EAN y fuentes. |
| Carga masiva | Sumar miles de productos: la base abierta incluida (11.021 productos) o tu propio CSV de Excel. |
| Ofertas | Leer solos los precios de Unimarc, Jumbo y Santa Isabel, todos los días. |
| Publicaciones | Cargar lo que publican las tiendas. USKU reconoce el producto por su código de barras y te pregunta cuando tiene dudas. |
| Tiendas | Registrar fichas de tiendas. Solo las que declaran **el mismo EAN** se comparan. |
| Precios | Cargar precios verificados uno a uno o con un CSV (hay plantilla). Cada precio lleva fecha, comuna y enlace. |
| Historial | Todo cambio queda registrado con fecha, persona y motivo. |
| Cuenta | Cambiar tu contraseña y dar o quitar acceso a otras personas. |

Para cargar precios desde Excel: descarga la plantilla en **Precios**, complétala y guárdala como «CSV UTF-8». La fecha va como `2026-12-20 10:30`.

## Escáner de códigos de barras

- El botón de código de barras (arriba a la derecha y junto al buscador) abre la cámara trasera. Al leer el mismo código dos veces seguidas, abre la ficha.
- La primera vez el celular pide permiso. En iPhone, si se negó: **Ajustes › Safari › Cámara › Preguntar**.
- **Leer desde una foto** funciona siempre, incluso sin https.

## Ofertas automáticas

Se configura una sola vez:

1. Panel → **Ofertas** → en cada tienda pulsa «Probar conexión». Debe mostrar productos y precios de ejemplo.
2. Pulsa «Activar» en cada tienda.
3. Copia el comando que aparece en «Dejarlo programado».
4. En cPanel abre **Cron Jobs**, en «Common Settings» elige **Once Per Fifteen Minutes**, pega el comando en «Command» y pulsa **Add New Cron Job**.

La primera lectura completa puede tardar varias horas. Después, cada producto se actualiza una vez al día. Si una tienda bloquea la lectura o retira su permiso, USKU se detiene y lo avisa en esa pantalla.

## Publicaciones de tiendas

1. Panel → **Publicaciones** → «Descargar plantilla». Completa una fila por publicación: comercio, título y enlace son obligatorios. Agrega el código de barras y la marca siempre que los tengas.
2. Sube el archivo, revisa los avisos y pulsa «Procesar».
3. Lo que tiene un código de barras conocido queda confirmado. Si el código es válido y no está en el catálogo, se crea la ficha «Sin verificar».
4. El resto aparece en **Por revisar**, con las fichas más parecidas y lo que falta o difiere. Tú eliges.

Usa listados que la tienda te entregue o que permita usar. Los precios van en pesos chilenos y con la fecha en que los viste.

## Agregar otras categorías

1. Panel → **Productos** → «Nuevo producto».
2. En **Categoría** elige aceite, arroz o pañales, o escribe una nueva. El identificador se sugiere solo (por ejemplo `CL-ACE-001`).
3. Completa **Variedad** (lo que la distingue: «maravilla», «grado 2», «talla G»), **Contenido** y **Medido en** (ml, g o unidades).
4. Agrega al menos una fuente real (enlace a la ficha del fabricante o la tienda). Sin fuente no se guarda.

## Actualizaciones automáticas

Con esta tarea programada, el sitio instala solo cada versión aprobada en GitHub. No hay que subir archivos.

1. En cPanel abre **Cron Jobs**.
2. En «Minute» escribe `4,19,34,49`; en los otros cuatro campos escribe `*`.
3. En «Command» pega el comando, con tu usuario y tu carpeta, y pulsa **Add New Cron Job**:
   `/usr/local/bin/php /home/USUARIO/CARPETA/cron/actualizar.php`

Antes de cambiar algo guarda una copia. Si la versión nueva no funciona, vuelve a la anterior y cPanel te avisa por correo. Para detenerlo, borra esa tarea en **Cron Jobs**.

## Actualizar a mano un sitio ya instalado (de la 0.3, la 0.4, la 0.5 o la 0.6 a la 0.7)

Tus productos, precios, cuentas y claves se conservan.

1. En el panel actual, abre **Inicio** → «Descargar respaldo (JSON)» y guarda el archivo.
2. En cPanel → **Administrador de archivos**, entra a la carpeta donde está USKU (la que contiene `index.php`).
3. Pulsa **Cargar** y sube `USKU-v0.7-actualizacion.zip`. Usa ese archivo y no el de instalación nueva: el otro borraría la clave de acceso al sitio.
4. Vuelve a la carpeta, clic derecho sobre el zip → **Extraer** → confirma en esa misma carpeta. Después borra el zip.
5. Entra al panel. La base se actualiza sola la primera vez; puede tardar unos segundos.
6. Si vienes de la 0.3, abre **Carga masiva** → «Cargar 11.021 productos» y espera a que diga «Listo». Si ya tenías la 0.4 o la 0.5, no hace falta.
7. Abre **Publicaciones**: arriba debe aparecer la cantidad de productos con ID canónico.

8. Sigue con «Ofertas automáticas», aquí abajo, para dejar los precios andando solos.

Si algo no te convence, en **Carga masiva** puedes quitar toda la base abierta con un botón; tus fichas revisadas se quedan.

## Sobre los productos «Sin verificar»

La base incluida viene de Open Food Facts y sus proyectos hermanos (licencia ODbL): la completan personas voluntarias, así que puede tener errores o datos faltantes. Por eso USKU los marca «Sin verificar». No trae precios ni stock. Si corriges uno en el panel con la etiqueta en la mano, pasa a ser una ficha revisada y las cargas siguientes no la cambian.

La licencia pide mencionar la fuente (el sitio ya lo hace al pie) y, si algún día publicas el sitio, compartir la base derivada bajo la misma licencia.

## Respaldo

En **Inicio** del panel → «Descargar respaldo (JSON)». Hazlo antes de cambios grandes. Además, la mayoría de los hostings respaldan la base de datos en cPanel → **Copias de seguridad**.

## Recuperar acceso si olvidas la contraseña

1. En el Administrador de archivos, dentro de `inc`, cambia el nombre de `config.php` a `config.old.php`.
2. Vuelve a subir `install.php` (está en el zip) y ábrelo.
3. Usa **los mismos datos de base** y **el mismo correo** con una contraseña nueva. Tus productos, tiendas y precios no se borran.
4. Borra `install.php` y `inc/config.old.php`.

## Problemas comunes

| Mensaje | Solución |
| --- | --- |
| «No se pudo conectar a la base de datos» | Revisa el nombre completo con prefijo, el usuario y que esté asignado a la base con todos los privilegios. |
| «La carpeta inc no permite escribir» | En el Administrador de archivos, clic derecho en `inc` → Permisos → 755. |
| Página en blanco o error 500 | Cambia la versión de PHP a 8.1 o superior en cPanel. |
| El escáner dice que necesita https | Activa el certificado SSL y entra con `https://`. |
| El sitio muestra la página del instalador | Falta el archivo `inc/config.php`: vuelve a ejecutar el paso 3. |

## Seguridad

- Borra `install.php` después de instalar.
- No compartas `inc/config.php`: contiene la contraseña de la base.
- La carpeta `inc` está bloqueada para el navegador mediante `.htaccess`.
- Activa HTTPS (certificado SSL gratuito en cPanel → **SSL/TLS Status** o **Let's Encrypt**).
