<?php
namespace Opencart\Admin\Model\Extension\DowabaAi\Module;

/**
 * Dowaba AI — Admin Model
 *
 * Kurulum, kaldırma ve istek kaydı.
 */
class Dowaba extends \Opencart\System\Engine\Model {

    private const MENU_EVENT = 'dowaba_ai_menu';

    /**
     * Extension install'da çağrılır. Tabloları oluşturur +
     * admin user_group'a modül route'unu (access + modify) ekler + sol menü bağlantısını kaydeder.
     * IF NOT EXISTS / JSON_CONTAINS guard — re-install güvenli.
     */
    public function install(): void {
        $this->createTables();

        // 2026-05-27 KRITIK FIX (v0.2.14): Önceki versiyonlar JSON decode fail edince
        // permission'ı SIFIRLIYORDU (boş array ile UPDATE). Müşterilerin admin
        // user_group permission'larının tümü silinebiliyordu.
        // Şimdi: mevcut permission tanımsızsa HİÇ DOKUNMA, skip et.
        $route = 'extension/dowaba_ai/module/dowaba';
        $rows = $this->db->query("SELECT user_group_id, permission FROM `" . DB_PREFIX . "user_group` WHERE user_group_id = 1")->rows;
        foreach ($rows as $row) {
            $perm = json_decode((string)($row['permission'] ?? ''), true);
            // Format tanımsız → DOKUNMA, müşterinin permission'larını koru
            if (!is_array($perm) || !isset($perm['access']) || !is_array($perm['access']) || !isset($perm['modify']) || !is_array($perm['modify'])) {
                continue;
            }
            $changed = false;
            foreach (['access', 'modify'] as $key) {
                if (!in_array($route, $perm[$key], true)) {
                    $perm[$key][] = $route;
                    $changed = true;
                }
            }
            if (!$changed) continue;
            $this->db->query("UPDATE `" . DB_PREFIX . "user_group` SET permission = '" . $this->db->escape(json_encode($perm)) . "' WHERE user_group_id = " . (int)$row['user_group_id']);
        }

        $this->addMenuLink();
    }

    /**
     * İstek kaydı ve sipariş özeti tabloları. Kurulumda ve yönetim ekranı açılınca çağrılır: eski sürümün üstüne yüklenen
     * eklentide install() yeniden çalışmaz.
     */
    public function createTables(): void {
        require_once DIR_EXTENSION . 'dowaba_ai/system/library/audit_logger.php';
        require_once DIR_EXTENSION . 'dowaba_ai/system/library/order_preview.php';
        \Opencart\System\Library\Extension\DowabaAi\AuditLogger::createTable($this->registry);
        \Opencart\System\Library\Extension\DowabaAi\OrderPreview::createTable($this->registry);
    }

    /**
     * Sol menü bağlantısı bir olayla eklenir: kullanıcının Modifications ekranında "Refresh" yapması gerekmez.
     * Aynı kod iki kez eklenmesin diye önce eskisi silinir.
     */
    public function addMenuLink(): void {
        $this->load->model('setting/event');
        $this->model_setting_event->deleteEventByCode(self::MENU_EVENT);
        $this->model_setting_event->addEvent([
            'code'        => self::MENU_EVENT,
            'description' => 'DoWaba AI: admin menu link',
            'trigger'     => 'admin/view/common/column_left/before',
            'action'      => 'extension/dowaba_ai/module/dowaba.menu',
            'status'      => true,
            'sort_order'  => 0,
        ]);
    }

    /**
     * Modül kaldırılınca çağrılır. Menü bağlantısı silinir; tablolar bilerek SİLİNMEZ (yeniden kurulumda kayıt durur).
     */
    public function uninstall(): void {
        $this->load->model('setting/event');
        $this->model_setting_event->deleteEventByCode(self::MENU_EVENT);
    }

    /**
     * Son N istek — yönetim ekranındaki istek kaydı için.
     */
    public function getAuditLog(int $limit = 100, ?string $functionSlug = null, ?int $statusCode = null): array {
        $sql = "SELECT * FROM `" . DB_PREFIX . "dowaba_audit` WHERE 1=1";

        if ($functionSlug !== null) {
            $sql .= " AND function_slug = '" . $this->db->escape($functionSlug) . "'";
        }
        if ($statusCode !== null) {
            $sql .= " AND status_code = " . (int)$statusCode;
        }

        $sql .= " ORDER BY created_at DESC LIMIT " . max(1, min(500, $limit));

        $query = $this->db->query($sql);
        return $query->rows;
    }
}
