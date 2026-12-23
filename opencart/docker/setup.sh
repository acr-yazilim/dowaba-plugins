#!/usr/bin/env bash
# Bir OpenCart deneme mağazası açar. Kurulum tarayıcıdaki sihirbazın aynısıdır, yalnız curl ile yapılır.
#
#   bash docker/setup.sh 8080     kaynağı indirir, mağazayı açar ve kurar
#   bash docker/setup.sh down     container'ları ve veritabanını siler (kaynak klasörü kalır)
#
# Aynı anda yalnız bir mağaza açık olur: yenisi açılırken öncekinin container'ı kapanır (bellek için).
#
#   http://localhost:8080  OpenCart 4.1.0.4      http://localhost:8081  OpenCart 3.0.5.1
#   http://localhost:8082  OpenCart 4.0.2.3      http://localhost:8083  OpenCart 3.0.3.9
#   Yönetim: /admin  (admin / admin123)
#
# Kaynaklar varsayılan olarak docker/data/src/<sürüm>/upload altına iner (git dışı).
# Başka bir klasör için: DWB_OC_SRC=/yol bash docker/setup.sh

set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"
export DWB_OC_SRC="${DWB_OC_SRC:-$PWD/data/src}"

if [[ "${1:-}" == down ]]; then
  docker compose down --volumes
  # Mağaza ayar dosyaları silinen veritabanını gösterir. Boşaltılınca ve kurulum klasörü yerine konunca
  # bir sonraki kurulum baştan başlar.
  for dir in "$DWB_OC_SRC"/*/; do
    [[ -d "$dir/install-used" && ! -d "$dir/upload/install" ]] && mv "$dir/install-used" "$dir/upload/install"
    for config in "$dir/upload/config.php" "$dir/upload/admin/config.php"; do
      [[ -f "$config" ]] && : > "$config"
    done
  done
  exit 0
fi

fetch_source() {  # fetch_source <sürüm>: resmi GitHub sürümü
  local version="$1" dir="$DWB_OC_SRC/$1"
  if [[ ! -f "$dir/upload/index.php" ]]; then
    mkdir -p "$dir"
    curl -fsSL --retry 5 -C - -o "$dir/opencart.zip" "https://github.com/opencart/opencart/releases/download/$version/opencart-$version.zip"
    unzip -q "$dir/opencart.zip" -d "$dir/raw"
    # Bazı sürümlerin zip'i bir üst klasörle gelir; mağaza her zaman upload/ altındadır.
    mv "$(dirname "$(find "$dir/raw" -path '*upload/index.php' -print -quit)")" "$dir/upload"
  fi
  touch "$dir/upload/config.php" "$dir/upload/admin/config.php"
  chmod -R a+rwX "$dir/upload"
}

install_store() {  # install_store <port> <sürüm> <veritabanı>
  local url="http://localhost:$1" version="$2" db="$3" dir="$DWB_OC_SRC/$2/upload" jar out
  [[ -s "$dir/config.php" ]] && { echo "  $url zaten kurulu ($version)"; return; }

  [[ -d "$dir/install" ]] || { echo "HATA: $dir/install yok; $DWB_OC_SRC/$version klasörünü silip yeniden dene" >&2; return 1; }
  for _ in $(seq 60); do curl -fs -o /dev/null "$url/install/index.php" && break; sleep 1; done

  jar="$(mktemp)"
  curl -s -L -c "$jar" -b "$jar" -o /dev/null "$url/install/index.php"
  local route=install/step_3; [[ "$version" == 4.1* ]] && route=install/step_3.save
  out="$(curl -s -L -c "$jar" -b "$jar" "$url/install/index.php?route=$route" \
    -d db_driver=mysqli -d db_hostname=mariadb -d db_username=opencart -d db_password=dwbtest -d db_database="$db" \
    -d db_port=3306 -d db_prefix=oc_ -d db_ssl_key= -d db_ssl_cert= -d db_ssl_ca= \
    -d username=admin -d password=admin123 -d email=admin@example.com)"
  rm -f "$jar"
  if [[ ! -s "$dir/config.php" ]]; then
    echo "HATA: $url kurulamadı: $(sed 's/<[^>]*>/ /g' <<< "$out" | tr -s ' \n' ' ' | cut -c1-400)" >&2; return 1
  fi
  mv "$dir/install" "$DWB_OC_SRC/$version/install-used"   # OpenCart kurulumdan sonra bu klasörün kaldırılmasını ister
  echo "  $url kuruldu ($version)"
}

STORES=("8080 4.1.0.4 oc_4104 opencart" "8081 3.0.5.1 oc_3051 opencart3" "8082 4.0.2.3 oc_4023 opencart-4023" "8083 3.0.3.9 oc_3039 opencart-3039")

chosen="" others=()
for store in "${STORES[@]}"; do
  if [[ "$store" == "${1:-} "* ]]; then chosen="$store"; else others+=("${store##* }"); fi
done
[[ -n "$chosen" ]] || { echo "Kullanım: bash docker/setup.sh 8080|8081|8082|8083|down" >&2; exit 2; }
read -r port version db service <<< "$chosen"

fetch_source "$version"
docker compose rm --stop --force "${others[@]}"
docker compose up -d --wait mariadb
docker compose up -d "$service"
install_store "$port" "$version" "$db"
