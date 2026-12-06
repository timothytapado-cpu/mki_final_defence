#!/usr/bin/env bash
# Regenerate every diagram and the Word document.
# Needs: python3 + Pillow, Graphviz (dot), Node.js with the "docx" and "playwright" packages.
set -euo pipefail
cd "$(dirname "$0")"
python3 dfd.py
python3 erd.py
python3 uml.py
mkdir -p png
for f in src/*.dot; do
  dot -Tpng -Gdpi=160 "$f" -o "png/$(basename "$f" .dot).png"
done
node svg2png.js src/11-checkout-sequence.svg png/11-checkout-sequence.png
node make-docx.js "${1:-MKI-System-Diagrams-and-ERD.docx}"
# Publish copies where the documentation folder expects them
dest=../../documentation/prototypes
mkdir -p "$dest"
cp png/*.png "$dest/"
cp data-dictionary.md "$dest/"
cp "${1:-MKI-System-Diagrams-and-ERD.docx}" "$dest/MKI-System-Diagrams-and-ERD.docx"
