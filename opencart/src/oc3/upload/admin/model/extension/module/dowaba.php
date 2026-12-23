<?php
/**
 * Dowaba AI — Admin Model (OpenCart 3.x)
 * Kurulum, kaldırma ve istek kaydı.
 */
class ModelExtensionModuleDowaba extends Model {

    const MENU_EVENT = 'dowaba_ai_menu';

    public function install() {
        $this->createTables();

        // OC3 admin user_group (id=1, Administrator) permission'ına modül route'unu ekle.
        // OC3 marketplace installer modülü extract eder ama user_group permission'ını
        // OTOMATİK eklemiyor. Sonuç:
        // - admin Edit'e tıklayınca permission yok → access denied → login redirect
        // - AJAX'lar (regenerateKey vs.) HTML login sayfası dönüyor → "not valid JSON"
        // Direkt DB query (model context'inde $this->user erişilemez).
        // 2026-05-27 KRITIK FIX (v0.2.14): Önceki versiyonlar unserialize fail edince
        // permission'ı SIFIRLIYORDU (boş array ile UPDATE). Müşterilerin admin
        // user_group permission'larının tümü siliniyordu. Bu versiyonda:
        //  - Mevcut permission tanınmıyorsa (unserialize fail veya format farklı)
        //    HİÇ DOKUNMA, skip et.
        //  - Sadece access[]+modify[] array'leri TAM DOLU ise route ekle.
        //  - JSON saklanmış olabilir (custom temalar) → JSON parse fallback.
        $route = 'extension/module/dowaba';
        $rows = $this->db->query("SELECT user_group_id, permission FROM `" . DB_PREFIX . "user_group` WHERE user_group_id = 1")->rows;
        foreach ($rows as $row) {
            $raw = (string) $row['permission'];

            // Önce serialize dene (OC3 default)
            $perm = @unserialize($raw, ['allowed_classes' => false]);  // yalnız dizi beklenir; nesne oluşturulmaz

            // serialize fail ederse JSON dene (bazı customization'lar JSON saklar)
            $usesJson = false;
            if (!is_array($perm)) {
                $perm = @json_decode($raw, true);
                $usesJson = is_array($perm);
            }

            // Format hâlâ tanımsız → DOKUNMA, müşterinin permission'larını koru
            if (!is_array($perm) || !isset($perm['access']) || !is_array($perm['access']) || !isset($perm['modify']) || !is_array($perm['modify'])) {
                continue;
            }

            $changed = false;
            foreach (array('access', 'modify') as $key) {
                if (!in_array($route, $perm[$key], true)) {
                    $perm[$key][] = $route;
                    $changed = true;
                }
            }
            if (!$changed) continue; // zaten var, gereksiz UPDATE atma

            $newValue = $usesJson ? json_encode($perm) : serialize($perm);
            $this->db->query("UPDATE `" . DB_PREFIX . "user_group` SET permission = '" . $this->db->escape($newValue) . "' WHERE user_group_id = " . (int)$row['user_group_id']);
        }

        $this->addMenuLink();
    }

    /**
     * İstek kaydı ve sipariş özeti tabloları. Kurulumda ve yönetim ekranı açılınca çağrılır: eski sürümün üstüne yüklenen
     * eklentide install() yeniden çalışmaz.
     */
    public function createTables() {
        require_once DIR_SYSTEM . 'library/dowaba_ai/audit_logger.php';
        require_once DIR_SYSTEM . 'library/dowaba_ai/order_preview.php';
        DowabaAuditLogger::createTable($this->registry);
        DowabaOrderPreview::createTable($this->registry);
    }

    /**
     * Sol menü bağlantısı bir olayla eklenir: kullanıcının Modifications ekranında "Refresh" yapması gerekmez.
     * Aynı kod iki kez eklenmesin diye önce eskisi silinir.
     */
    public function addMenuLink() {
        $this->load->model('setting/event');
        $this->model_setting_event->deleteEventByCode(self::MENU_EVENT);
        $this->model_setting_event->addEvent(self::MENU_EVENT, 'admin/view/common/column_left/before', 'extension/module/dowaba/menu');
    }

    /** Modül kaldırılınca çağrılır. Menü bağlantısı silinir; tablolar bilerek SİLİNMEZ (yeniden kurulumda kayıt durur). */
    public function uninstall() {
        $this->load->model('setting/event');
        $this->model_setting_event->deleteEventByCode(self::MENU_EVENT);
    }

    public function getAuditLog($limit = 100, $functionSlug = null, $statusCode = null) {
        $sql = "SELECT * FROM `" . DB_PREFIX . "dowaba_audit` WHERE 1=1";

        if ($functionSlug !== null && $functionSlug !== '') {
            $sql .= " AND function_slug = '" . $this->db->escape($functionSlug) . "'";
        }
        if ($statusCode !== null) {
            $sql .= " AND status_code = " . (int)$statusCode;
        }

        $sql .= " ORDER BY created_at DESC LIMIT " . max(1, min(500, (int)$limit));

        $query = $this->db->query($sql);
        return $query->rows;
    }
}
