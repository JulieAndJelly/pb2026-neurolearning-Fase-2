#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Genera mod_neurolearn.zip con permisos POSIX correctos (0644) y verifica
que Moodle lo pueda leer/instalar.

Motivo: los ZIP creados en Windows con `Compress-Archive` (o con scripts que
usan `zipfile.writestr` sin `external_attr`) guardan las entradas en modo 000.
Al descomprimirse en Linux, los archivos quedan sin permiso de lectura y
Moodle aborta con `core_plugin/corrupted_archive_structure`.

Uso:
    python docs/generar_zip_plugin.py
    python docs/generar_zip_plugin.py --out C:/ruta/mod_neurolearn.zip

Nota para Docker/Bitnami:
    Si el stack usa MOODLE_PLUGINS, Bitnami solo reinstala el plugin cuando cambia
    la URL o el sha256 declarados. Tras regenerar el ZIP, actualiza el "sha256"
    en MOODLE_PLUGINS o cambia la URL (p. ej. file:///opt/neurolearn/mod_neurolearn.zip?v=2026-12-01);
    de lo contrario el contenedor seguira usando la version anterior.

Requisitos: Python 3.8+ (solo biblioteca estándar).
"""

import argparse
import os
import stat
import sys
import time
import zipfile

# Nombre canónico de la carpeta raíz dentro del ZIP: el plugin sin el prefijo
# frankenstyle (`neurolearn`, no `mod_neurolearn`).
ROOT_NAME = "neurolearn"

EXCLUDE_DIRS = {"__pycache__", ".git", ".github", "node_modules", ".idea", ".vscode"}
EXCLUDE_EXT = {".pyc", ".pyo", ".zip", ".log"}
EXCLUDE_FILES = {".DS_Store", "Thumbs.db", ".gitignore"}


def build_entries(src):
    """Devuelve [(ruta_local, ruta_en_zip), ...] ordenada."""
    entries = []
    for dirpath, dirnames, filenames in os.walk(src):
        dirnames[:] = sorted(d for d in dirnames if d not in EXCLUDE_DIRS)
        for name in sorted(filenames):
            if name in EXCLUDE_FILES:
                continue
            if os.path.splitext(name)[1].lower() in EXCLUDE_EXT:
                continue
            full = os.path.join(dirpath, name)
            rel = os.path.relpath(full, src).replace("\\", "/")
            entries.append((full, f"{ROOT_NAME}/{rel}"))
    return entries


def main():
    here = os.path.dirname(os.path.abspath(__file__))
    default_src = os.path.normpath(os.path.join(here, "..", "src", "moodle-plugin", "mod_neurolearn"))
    default_out = os.path.normpath(os.path.join(here, "..", "mod_neurolearn.zip"))

    parser = argparse.ArgumentParser(description="Genera el ZIP del plugin con permisos 0644.")
    parser.add_argument("--src", default=default_src, help="Carpeta del plugin (mod_neurolearn)")
    parser.add_argument("--out", default=default_out, help="Ruta del ZIP de salida")
    args = parser.parse_args()

    src = os.path.abspath(args.src)
    out = os.path.abspath(args.out)

    if not os.path.isdir(src):
        sys.exit(f"ERROR: no existe la carpeta del plugin: {src}")

    entries = build_entries(src)
    if not entries:
        sys.exit("ERROR: la carpeta del plugin está vacía.")

    # Validación mínima de estructura antes de empaquetar.
    required = ["version.php", "lib.php", "db/install.xml", "lang/en/neurolearn.php"]
    present = {arc[len(ROOT_NAME) + 1:] for _, arc in entries}
    missing = [r for r in required if r not in present]
    if missing:
        sys.exit("ERROR: faltan archivos obligatorios: " + ", ".join(missing))

    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as zf:
        for full, arc in entries:
            st = os.stat(full)
            info = zipfile.ZipInfo(arc, date_time=time.localtime(st.st_mtime)[:6])
            info.compress_type = zipfile.ZIP_DEFLATED
            # 0644 = rw-r--r-- (lectura para todos). Sin esto, Linux puede
            # interpretar el archivo como 000 y Moodle no podrá leerlo.
            info.external_attr = (stat.S_IFREG | 0o644) << 16
            with open(full, "rb") as fh:
                zf.writestr(info, fh.read())

    # ------------------------------------------------------------------
    # Verificación automática
    # ------------------------------------------------------------------
    with zipfile.ZipFile(out) as zf:
        infos = zf.infolist()
        roots = {i.filename.split("/")[0] for i in infos}
        modes = sorted({oct((i.external_attr >> 16) & 0o777) for i in infos})
        unreadable = [i.filename for i in infos if ((i.external_attr >> 16) & 0o444) == 0]
        has_version = f"{ROOT_NAME}/version.php" in zf.namelist()
        version_php = zf.read(f"{ROOT_NAME}/version.php").decode("utf-8", "ignore") if has_version else ""

    print(f"ZIP generado : {out}")
    print(f"Entradas     : {len(infos)}")
    print(f"Raíz         : {sorted(roots)}")
    print(f"Modos        : {modes}")
    print(f"version.php  : {'OK' if has_version else 'FALTA'}")

    errors = []
    if roots != {ROOT_NAME}:
        errors.append(f"la raíz debe ser únicamente '{ROOT_NAME}' (encontrado: {sorted(roots)})")
    if not has_version:
        errors.append("falta version.php en la raíz")
    if unreadable:
        errors.append(f"{len(unreadable)} archivo(s) sin permiso de lectura, p. ej. {unreadable[:3]}")
    if "mod_neurolearn" not in version_php:
        errors.append("version.php no declara el componente mod_neurolearn")

    if errors:
        print("\nRESULTADO: INVALIDO")
        for e in errors:
            print(f"  - {e}")
        sys.exit(1)

    print("\nRESULTADO: VALIDO (permisos de lectura correctos)")


if __name__ == "__main__":
    main()
