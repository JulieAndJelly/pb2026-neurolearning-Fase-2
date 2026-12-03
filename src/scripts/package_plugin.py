"""
Empaqueta el plugin mod_neurolearn en un ZIP instalable por Moodle.

Moodle espera que la raíz interna del ZIP sea la carpeta frankenstyle sin el
prefijo de tipo de plugin: `neurolearn/`, no `mod_neurolearn/`.

Además, los archivos deben tener permisos de lectura (0644) para que Moodle
pueda instalarlos en Linux. Los ZIP generados con Compress-Archive en Windows
suelen guardar modo 000 y provocan `corrupted_archive_structure`.

Uso:
    python src/scripts/package_plugin.py
    python src/scripts/package_plugin.py --out C:/ruta/mod_neurolearn.zip
"""

import argparse
import os
import stat
import sys
import time
import zipfile

ROOT_NAME = "neurolearn"

EXCLUDE_DIRS = {"__pycache__", ".git", ".github", "node_modules", ".idea", ".vscode"}
EXCLUDE_EXT = {".pyc", ".pyo", ".zip", ".log"}
EXCLUDE_FILES = {".DS_Store", "Thumbs.db", ".gitignore"}


def build_entries(src):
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


def package_moodle_plugin(plugin_dir: str, output_zip: str) -> None:
    src = os.path.abspath(plugin_dir)
    out = os.path.abspath(output_zip)

    if not os.path.isdir(src):
        sys.exit(f"[ERROR] Directorio del plugin no existe: {src}")

    entries = build_entries(src)
    if not entries:
        sys.exit("[ERROR] La carpeta del plugin está vacía.")

    required = ["version.php", "lib.php", "db/install.xml", "lang/en/neurolearn.php", "quizzes.php"]
    present = {arc[len(ROOT_NAME) + 1:] for _, arc in entries}
    missing = [item for item in required if item not in present]
    if missing:
        sys.exit("[ERROR] Faltan archivos obligatorios: " + ", ".join(missing))

    # Verificar que los bundles AMD (amd/build/*.min.js) estén sincronizados con amd/src/*.js.
    amd_src_dir = os.path.join(src, "amd", "src")
    amd_build_dir = os.path.join(src, "amd", "build")
    if os.path.isdir(amd_src_dir):
        for fname in sorted(os.listdir(amd_src_dir)):
            if not fname.endswith(".js"):
                continue
            src_file = os.path.join(amd_src_dir, fname)
            bld_file = os.path.join(amd_build_dir, fname[:-3] + ".min.js")
            if not os.path.isfile(bld_file):
                sys.exit(f"[ERROR] Falta bundle AMD compilado: amd/build/{fname[:-3]}.min.js")
            if os.path.getmtime(bld_file) + 1.0 < os.path.getmtime(src_file):
                sys.exit(f"[ERROR] Bundle AMD desactualizado respecto a amd/src/{fname}")

    os.makedirs(os.path.dirname(out), exist_ok=True)

    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as zf:
        for full, arc in entries:
            st = os.stat(full)
            info = zipfile.ZipInfo(arc, date_time=time.localtime(st.st_mtime)[:6])
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = (stat.S_IFREG | 0o644) << 16
            with open(full, "rb") as fh:
                zf.writestr(info, fh.read())

    with zipfile.ZipFile(out) as zf:
        infos = zf.infolist()
        roots = {item.filename.split("/")[0] for item in infos}
        unreadable = [
            item.filename
            for item in infos
            if ((item.external_attr >> 16) & 0o444) == 0
        ]
        has_version = f"{ROOT_NAME}/version.php" in zf.namelist()

    errors = []
    if roots != {ROOT_NAME}:
        errors.append(f"La raíz debe ser únicamente '{ROOT_NAME}' (encontrado: {sorted(roots)})")
    if not has_version:
        errors.append("Falta version.php en la raíz")
    if unreadable:
        errors.append(f"{len(unreadable)} archivo(s) sin permiso de lectura")

    if errors:
        sys.exit("[ERROR] ZIP inválido: " + "; ".join(errors))

    size_kb = os.path.getsize(out) / 1024
    print(f"[PACKAGE] ZIP generado: {out}")
    print(f"[PACKAGE] Entradas: {len(infos)} | Raíz: {ROOT_NAME} | {size_kb:.2f} KB")
    print("[PACKAGE] Permisos de lectura verificados (0644).")


if __name__ == "__main__":
    base_dir = os.path.dirname(os.path.abspath(__file__))
    parser = argparse.ArgumentParser(description="Genera mod_neurolearn.zip instalable por Moodle.")
    parser.add_argument(
        "--src",
        default=os.path.normpath(os.path.join(base_dir, "..", "moodle-plugin", "mod_neurolearn")),
        help="Carpeta del plugin mod_neurolearn",
    )
    parser.add_argument(
        "--out",
        default=os.path.normpath(os.path.join(base_dir, "..", "..", "mod_neurolearn.zip")),
        help="Ruta del ZIP de salida",
    )
    args = parser.parse_args()
    package_moodle_plugin(args.src, args.out)
