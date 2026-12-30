#!/usr/bin/env bash
# Eklentiyi yüklenebilir zip dosyalarına paketler ve içeriğini denetler.
#
#   bash build.sh            sürümü src/oc4/install.json'dan okur
#   bash build.sh 0.3.0     sürümü değiştirir ve bütün dosyalara yazar
#
# Çıktı (dist/):
#   dowaba_ai.ocmod.zip                       OpenCart 3 VE 4. Marketplace'e bu dosya yüklenir.
#   dowaba-opencart-oc3-<sürüm>.ocmod.zip     Yalnız OpenCart 3.
#
# Tek dosya iki sürümde de çalışır, çünkü iki kurucu ayrı yerlere bakar:
#   - OpenCart 3 yalnız install.xml + upload/ klasörünü kurar.
#   - OpenCart 4 zip kökündeki admin/ catalog/ system/ klasörlerini extension/dowaba_ai/ altına açar.
# Böylece OpenCart 3 kullanıcısı "yanlış zip" yükleyip "Success" iletisi görmez ve boş kurulumla kalmaz.
#
# OpenCart 4 eklenti kodunu zip ADINDAN okur (basename, '.ocmod.zip'); ad değişirse sınıflar bulunamaz.
# Bu yüzden dosyanın adı her zaman dowaba_ai.ocmod.zip'tir.

set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

MANIFESTS=(src/oc3/upload/system/library/dowaba_ai/manifest_functions.php src/oc4/upload/system/library/manifest_functions.php)
JSON=src/oc4/install.json
XML=src/oc3/install.xml

VERSION="${1:-$(sed -nE 's/.*"version": *"([^"]+)".*/\1/p' "$JSON")}"
[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "HATA: sürüm okunamadı: '$VERSION'" >&2; exit 1; }

# 1) Sürüm tek yerden gelir: install.json. Diğer dosyalar ona eşitlenir.
sed -i.bak -E "s/(\"version\": *\")[^\"]+/\1$VERSION/" "$JSON"
sed -i.bak -E "s/<version>[^<]+</<version>$VERSION</" "$XML"
sed -i.bak -E "s/(const PLUGIN_VERSION = ')[^']+/\1$VERSION/" "${MANIFESTS[@]}"
rm -f "$JSON.bak" "$XML.bak" "${MANIFESTS[@]/%/.bak}"
for file in "$JSON" "$XML" "${MANIFESTS[@]}"; do
  grep -q "$VERSION" "$file" || { echo "HATA: $file sürümü $VERSION değil" >&2; exit 1; }
done

# 2) PHP sözdizimi
while IFS= read -r file; do
  php -l "$file" > /dev/null 2>&1 || { php -l "$file"; exit 1; }
done < <(find src -name '*.php')

# 3) Paketleme: önce geçici klasörde birleştir, sonra ziple.
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p dist "$STAGE/all" "$STAGE/oc3"
cp "$XML" "$STAGE/oc3/" && cp -R src/oc3/upload "$STAGE/oc3/"
cp "$JSON" "$XML" "$STAGE/all/" && cp -R src/oc3/upload "$STAGE/all/" && cp -R src/oc4/upload/. "$STAGE/all/"

ALL="$PWD/dist/dowaba_ai.ocmod.zip"
OC3="$PWD/dist/dowaba-opencart-oc3-$VERSION.ocmod.zip"
rm -f "$ALL" "$OC3"
(cd "$STAGE/all" && zip -qrX "$ALL" . -x '*.DS_Store' '*.gitkeep')
(cd "$STAGE/oc3" && zip -qrX "$OC3" . -x '*.DS_Store' '*.gitkeep')

# 4) İçerik denetimi: kurucuların aradığı dosyalar yerinde mi?
need() {  # need <zip> <yol>...
  local zip="$1" list; shift
  list="$(unzip -Z1 "$zip")"
  for path in "$@"; do
    grep -qxF "$path" <<< "$list" || { echo "HATA: $(basename "$zip") içinde $path yok" >&2; exit 1; }
  done
}
OC3_FILES=(install.xml upload/admin/controller/extension/module/dowaba.php upload/catalog/controller/extension/dowaba_ai/api.php upload/catalog/controller/extension/dowaba_ai/manifest.php)
OC4_FILES=(install.json admin/controller/module/dowaba.php catalog/controller/api.php catalog/controller/manifest.php)
OC3_FILES+=(upload/catalog/controller/extension/dowaba_ai/proof.php)
OC4_FILES+=(catalog/controller/proof.php)
for file in dowaba.twig screen.css screen.js; do
  OC3_FILES+=("upload/admin/view/template/extension/module/$file")
  OC4_FILES+=("admin/view/template/module/$file")
done
for lang in en-gb tr-tr; do
  OC3_FILES+=("upload/admin/language/$lang/extension/module/dowaba.php")
  OC4_FILES+=("admin/language/$lang/module/dowaba.php")
done
for class in auth audit_logger manifest_functions order_preview phone scope_guard client registration store_url screen screen_texts; do
  OC3_FILES+=("upload/system/library/dowaba_ai/$class.php")
  OC4_FILES+=("system/library/$class.php")
done
need "$OC3" "${OC3_FILES[@]}"
need "$ALL" "${OC3_FILES[@]}" "${OC4_FILES[@]}"

echo "Sürüm $VERSION"
for zip in "$ALL" "$OC3"; do
  echo "  dist/$(basename "$zip"): $(unzip -Z1 "$zip" | grep -vc '/$') dosya, $(du -k "$zip" | cut -f1) KB"
done
