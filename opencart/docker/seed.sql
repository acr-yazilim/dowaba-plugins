-- Lokal test ortamı: her OpenCart sürümüne ayrı veritabanı.
-- Ürün, kategori ve müşteri verisini OpenCart'ın kendi kurulumu ekler (demo mağaza: iPhone, MacBook ...).
CREATE DATABASE IF NOT EXISTS oc_4104 CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE DATABASE IF NOT EXISTS oc_4023 CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE DATABASE IF NOT EXISTS oc_3051 CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE DATABASE IF NOT EXISTS oc_3039 CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
GRANT ALL PRIVILEGES ON `oc\_%`.* TO 'opencart'@'%';
FLUSH PRIVILEGES;
