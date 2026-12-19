#!/usr/bin/env bash
# Render resources/art/course-covers/*.svg to public/images/courses/{slug}.webp (1600x900) with headless Chrome + cwebp.
# Run after `python3 scripts/course-covers.py`. Needs Google Chrome and `brew install webp`.
set -euo pipefail
cd "$(dirname "$0")/.."
chrome="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
mkdir -p public/images/courses
for svg in resources/art/course-covers/*.svg; do
    name="$(basename "$svg" .svg)"
    "$chrome" --headless=new --disable-gpu --hide-scrollbars --force-device-scale-factor=1 --window-size=1600,900 \
        --user-data-dir="$tmp/profile" --screenshot="$tmp/$name.png" "file://$PWD/$svg" >/dev/null 2>&1
    cwebp -quiet -q 82 "$tmp/$name.png" -o "public/images/courses/$name.webp"
    echo "rendered $name"
done
