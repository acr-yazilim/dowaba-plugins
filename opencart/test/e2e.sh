#!/usr/bin/env bash
# Bütün mağaza testleri: zip'i gerçek OpenCart mağazalarına yönetim panelinden kurar ve akışı dener.
#
#   bash test/e2e.sh         dört sürüm, sırayla
#   bash test/e2e.sh 8080    yalnız bu porttaki sürüm (portlar docker/setup.sh içinde)
#
# Aynı anda yalnız bir mağaza açıktır. Test bitince ya da yarıda kesilince container'lar ve veritabanı silinir.
# Her sürümde önce test/e2e.py (API ve yönetim), sonra test/browser.py (gerçek tarayıcı) koşar.
# Tarayıcı testi playwright ister; başka bir Python'da kuruluysa: BROWSER_PYTHON=/yol/python bash test/e2e.sh

set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
browser_python="${BROWSER_PYTHON:-python3}"
"$browser_python" -c 'import playwright' || { echo "HATA: playwright yok (test/browser.py başındaki kurulum notuna bak)" >&2; exit 2; }
bash build.sh
"$browser_python" test/screen_test.py

[[ $# -gt 0 ]] || set -- 8080 8081 8082 8083
trap 'bash docker/setup.sh down' EXIT
failed=0
for port in "$@"; do
  bash docker/setup.sh "$port"
  python3 test/e2e.py "$port" || failed=1
  "$browser_python" test/browser.py "$port" || failed=1
done
exit $failed
