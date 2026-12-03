#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
src=assets-source/experience-collage.webp
logo=public/assets/hotel-2.webp
mkdir -p public/assets
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
convert "$logo" -resize 64x82 "$tmp/logo.png"
crop() {
 convert "$src" -crop "$2" +repage -fill '#0b263c' -draw 'rectangle 0,0 311,101' "$tmp/logo.png" -gravity NorthWest -geometry +13+8 -composite -font DejaVu-Sans -fill '#e9b968' -pointsize 19 -annotate +90+42 'TAMAN SUCI HOTEL' -pointsize 12 -fill white -annotate +90+66 'DENPASAR - BALI' -quality 86 "public/assets/experience-$1.webp"
}
crop new-year 763x507+0+0
crop honeymoon 763x507+773+0
crop anniversary 763x508+0+516
crop car-rental 763x508+773+516
