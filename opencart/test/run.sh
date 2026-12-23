#!/usr/bin/env bash
# Mağaza gerektirmeyen hızlı denetimler (birkaç saniye). Kullanım: bash test/run.sh
#
# PHP 7.4 sözdizimi ayrıca denetlenir (OpenCart 3 mağazaları için):
#   docker run --rm -v "$PWD/src/oc3:/src:ro" php:7.4-cli sh -c 'find /src -name "*.php" | xargs -n1 php -l'

set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
fail=0
ok()  { echo "  geçti  $1"; }
bad() { echo "  KALDI  $1"; fail=1; }

# 1) Sözdizimi
errors="$(find src test -name '*.php' -exec php -n -l {} \; | grep -v '^No syntax errors' || true)"
[[ -z "$errors" ]] && ok "PHP sözdizimi" || bad "PHP sözdizimi: $errors"

# 2) OC3 ve OC4'te aynı olması gereken dosyalar
plain() { sed -E '/^namespace /d; /^$/d; s/(class )Dowaba/\1/; s/Dowaba(AuditLogger|OrderPreview)::/\1::/g' "$1"; }
same() {  # same <ad> <oc4> <oc3>
  diff -q <(plain "$2") <(plain "$3") > /dev/null \
    && ok "$1 iki sürümde aynı" || bad "$1 iki sürümde farklı: diff $2 $3"
}
for class in manifest_functions auth audit_logger order_preview phone; do
  same "$class.php" "src/oc4/upload/system/library/$class.php" "src/oc3/upload/system/library/dowaba_ai/$class.php"
done
for lang in en-gb tr-tr; do
  same "dil dosyası ($lang)" "src/oc4/upload/admin/language/$lang/module/dowaba.php" "src/oc3/upload/admin/language/$lang/extension/module/dowaba.php"
done

# 3) Dil anahtarları, ekran şablonu, mağaza metni, fonksiyon tanımları
php -n test/unit.php || fail=1

exit $fail
