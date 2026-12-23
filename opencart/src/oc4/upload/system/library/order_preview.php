<?php
namespace Opencart\System\Library\Extension\DowabaAi;

/**
 * Müşterinin onayını bekleyen sipariş özetleri.
 *
 *   open        özet müşteriye gösterildi, onay bekleniyor (5 dakika)
 *   processing  onay geldi, sipariş oluşturuluyor
 *   done        sipariş oluştu; kişisel bilgi silinir, yalnız sipariş numarası ve tutar 1 gün kalır
 *
 * claim() özeti tek UPDATE ile alır. Aynı anda gelen iki onaydan yalnız birinde etkilenen satır 1 olur; öteki sipariş
 * açamaz. OpenCart önbelleği böyle bir garanti vermediği için özet veritabanında durur.
 *
 * NOT: OC3 ve OC4 kopyaları sınıf adı dışında birebir aynıdır (test/run.sh denetler).
 */
final class OrderPreview {

    const TTL_SECONDS = 300;
    const DONE_TTL_SECONDS = 86400;

    public static function createTable($registry) {
        $registry->get('db')->query("
            CREATE TABLE IF NOT EXISTS " . self::table() . " (
                `preview_id` CHAR(28) NOT NULL,
                `payload`    MEDIUMTEXT NOT NULL,
                `state`      VARCHAR(12) NOT NULL DEFAULT 'open',
                `expires_at` DATETIME NOT NULL,
                PRIMARY KEY (`preview_id`),
                INDEX `idx_expires_at` (`expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /** Özeti saklar ve preview_id döner. */
    public static function store($registry, array $payload) {
        self::purgeExpired($registry);
        $id = 'prv_' . bin2hex(random_bytes(12));
        self::query($registry, "INSERT INTO " . self::table() . " (`preview_id`, `payload`, `state`, `expires_at`) VALUES ('" . $id . "', '" . self::encode($registry, $payload) . "', 'open', " . self::after(self::TTL_SECONDS) . ")");

        return $id;
    }

    /** Özeti bu istek için alır. Süresi dolmuşsa, yoksa ya da başka bir istek aldıysa null. */
    public static function claim($registry, string $id) {
        // Süre uzatılır: 4:59'da gelen onayın satırı sipariş oluşurken temizlenirse aynı onay ikinci siparişi açabilirdi.
        self::query($registry, "UPDATE " . self::table() . " SET `state` = 'processing', `expires_at` = " . self::after(self::TTL_SECONDS) . "
            WHERE `preview_id` = '" . $registry->get('db')->escape($id) . "' AND `state` = 'open' AND `expires_at` > UTC_TIMESTAMP()");
        if ((int) $registry->get('db')->countAffected() !== 1) return null;

        $row = self::find($registry, $id);
        return $row ? $row['payload'] : null;
    }

    /**
     * Sipariş oluştu: müşteri bilgisi silinir, tekrar gelen onaya verilecek yanıt kalır.
     *
     * Sipariş kaydıyla aynı veritabanı işleminde çağrılır. Bu yüzden query() kullanılmaz: tablo oluşturmak MySQL'de açık
     * işlemi kendiliğinden kapatır ve hata olursa sipariş geri alınamaz.
     */
    public static function finish($registry, string $id, array $result) {
        $registry->get('db')->query("UPDATE " . self::table() . " SET `state` = 'done', `payload` = '" . self::encode($registry, $result) . "', `expires_at` = " . self::after(self::DONE_TTL_SECONDS) . " WHERE `preview_id` = '" . $registry->get('db')->escape($id) . "'");
    }

    public static function discard($registry, string $id) {
        self::query($registry, "DELETE FROM " . self::table() . " WHERE `preview_id` = '" . $registry->get('db')->escape($id) . "'");
    }

    /** @return array|null ['state' => string, 'payload' => array] */
    public static function find($registry, string $id) {
        $row = self::query($registry, "SELECT `state`, `payload` FROM " . self::table() . " WHERE `preview_id` = '" . $registry->get('db')->escape($id) . "' AND `expires_at` > UTC_TIMESTAMP()")->row;

        return $row ? ['state' => $row['state'], 'payload' => (array) json_decode($row['payload'], true)] : null;
    }

    public static function purgeExpired($registry) {
        self::query($registry, "DELETE FROM " . self::table() . " WHERE `expires_at` < UTC_TIMESTAMP()");
    }

    public static function isValidId(string $id) {
        return preg_match('/^prv_[a-f0-9]{24}$/', $id) === 1;
    }

    private static function table() {
        return '`' . DB_PREFIX . 'dowaba_preview`';
    }

    /** UTC: mağazanın saat dilimi ya da yaz saati değişince süre kaymaz. */
    private static function after(int $seconds) {
        return 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . $seconds . ' SECOND)';
    }

    /** Düz ASCII JSON: OpenCart 3 bağlantısı emoji gibi 4 baytlık karakterleri kabul etmez. */
    private static function encode($registry, array $payload) {
        $json = json_encode($payload);
        if ($json === false) throw new \RuntimeException('Preview could not be encoded: ' . json_last_error_msg());

        return $registry->get('db')->escape($json);
    }

    /**
     * Eski sürümün üstüne yüklenen eklentide install() yeniden çalışmaz ve tablo olmayabilir. Sorgu hata verirse tablo
     * oluşturulur ve sorgu bir kez daha denenir; sorun başkaysa ikinci hata yukarı çıkar.
     */
    private static function query($registry, string $sql) {
        try {
            return $registry->get('db')->query($sql);
        } catch (\Throwable $e) {
            self::createTable($registry);
            return $registry->get('db')->query($sql);
        }
    }
}
