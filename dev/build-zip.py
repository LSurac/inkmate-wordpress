"""Packs the plugin as dist/inkmate-partien-<version>.zip, ready for "Upload plugin" in WordPress."""
import pathlib
import re
import sys
import zipfile

ROOT = pathlib.Path(__file__).parent.parent
PLUGIN = ROOT / "inkmate-partien"


def main():
    head = (PLUGIN / "inkmate-partien.php").read_text(encoding="utf-8")
    version = re.search(r"\* Version:\s*(\S+)", head).group(1)
    stable = re.search(r"Stable tag: (\S+)", (PLUGIN / "readme.txt").read_text(encoding="utf-8")).group(1)
    if version != stable:
        sys.exit(f"The plugin says {version}, the readme {stable}.")
    target = ROOT / f"dist/inkmate-partien-{version}.zip"
    target.parent.mkdir(exist_ok=True)
    files = sorted(path for path in PLUGIN.rglob("*") if path.is_file())
    with zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as archive:
        for path in files:
            archive.write(path, path.relative_to(ROOT).as_posix())
    print(target, len(files), "files", target.stat().st_size // 1024, "KiB")


main()
