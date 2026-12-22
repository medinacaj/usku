#!/bin/sh
# Genera los dos zip en la carpeta indicada: instalación nueva y actualización de un sitio ya instalado.
# La actualización NO lleva el .htaccess de la raíz (cPanel guarda ahí la clave de acceso al sitio) ni install.php.
set -e
V=$1; OUT=$2; R=$(cd "$(dirname "$0")/.." && pwd); T=$(mktemp -d)
rm -f "$OUT/USKU-v$V-actualizacion.zip" "$OUT/USKU-v$V-instalacion-nueva.zip"
cd "$R"
git ls-files -z --cached --others --exclude-standard -- . ':!tests' ':!herramientas' ':!.gitignore' | xargs -0 cp --parents -t "$T"
cd "$T"
zip -qr "$OUT/USKU-v$V-instalacion-nueva.zip" .
zip -qr "$OUT/USKU-v$V-actualizacion.zip" . -x install.php .htaccess GUIA-INSTALACION.md README.md
rm -rf "$T"
