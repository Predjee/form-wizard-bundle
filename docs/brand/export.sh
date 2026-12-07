#!/usr/bin/env bash
# Regenerates the PNG/ICO exports from the SVG sources.
# Requires Inkscape and ImageMagick; install the Inter font first for the intended lockup typeface.
set -euo pipefail

cd "$(dirname "$0")"
out=png
mkdir -p "$out"

export_png() { inkscape "$1" --export-type=png --export-filename="$out/$2" --export-width="$3" --export-height="$4" >/dev/null 2>&1; }

for size in 512 1024; do
  export_png hive-mark.svg          "hive-mark-$size.png"          "$size" "$size"
  export_png hive-mark-reversed.svg "hive-mark-reversed-$size.png" "$size" "$size"
done

for size in 192 512 1024; do
  export_png hive-app-icon.svg "hive-app-icon-$size.png" "$size" "$size"
done
export_png hive-app-icon.svg apple-touch-icon.png 180 180

for size in 16 32 48; do
  export_png favicon.svg "favicon-$size.png" "$size" "$size"
done
magick "$out/favicon-16.png" "$out/favicon-32.png" "$out/favicon-48.png" favicon.ico

for name in hive-lockup hive-lockup-reversed; do
  for height in 128 256; do
    inkscape "$name.svg" --export-text-to-path --export-type=png --export-filename="$out/$name-$height.png" --export-height="$height" >/dev/null 2>&1
  done
done
