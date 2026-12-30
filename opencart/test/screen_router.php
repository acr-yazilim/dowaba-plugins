<?php
/** Local PHP router. Only the OpenCart services are substituted. Controllers and templates come from the zip. */
if (PHP_SAPI !== 'cli-server' || !getenv('DWB_TMP')) exit;

define('VERSION', getenv('DWB_VERSION'));
define('DIR_STORAGE', getenv('DWB_TMP') . '/');
define('DIR_EXTENSION', DIR_STORAGE . 'extension/');
define('DB_PREFIX', 'oc_');
define('DB_DATABASE', 'screen');
define('DOWABA_AI_SERVER', getenv('DWB_FAKE'));
define('HTTP_CATALOG', getenv('DWB_CATALOG') . '/');
define('OC3', VERSION[0] === '3');
define('PLUGIN', OC3 ? DIR_STORAGE . 'upload/' : DIR_EXTENSION . 'dowaba_ai/');
define('DIR_APPLICATION', PLUGIN . 'admin/');
define('DIR_SYSTEM', PLUGIN . 'system/');
define('MODULE_PATH', OC3 ? 'extension/module/dowaba' : 'module/dowaba');
define('MODULE_ROUTE', OC3 ? MODULE_PATH : 'extension/dowaba_ai/module/dowaba');
define('LOCALE', getenv('DWB_LANG'));

require getenv('DWB_VENDOR');
require_once DIR_SYSTEM . 'library/' . (OC3 ? 'dowaba_ai/' : '') . 'screen.php';

class Controller {
    protected $registry;
    public function __construct($registry) { $this->registry = $registry; }
    public function __get($key) { return $this->registry->get($key); }
}
class_alias(Controller::class, 'Opencart\System\Engine\Controller');

class Database {
    private $pdo;
    public function __construct() {
        $this->pdo = new PDO('sqlite:' . DIR_STORAGE . 'test.sqlite');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->sqliteCreateFunction('GET_LOCK', function () { return 1; });
        $this->pdo->sqliteCreateFunction('RELEASE_LOCK', function () { return 1; });
    }
    public function query($sql) {
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        return (object)['row' => $rows[0] ?? [], 'rows' => $rows, 'num_rows' => count($rows)];
    }
    public function escape($value) { return substr($this->pdo->quote($value), 1, -1); }
    public function getSetting($code) {
        return array_column($this->query("SELECT * FROM oc_setting WHERE code = '" . $this->escape($code) . "'")->rows, 'value', 'key');
    }
    public function editSetting($code, $values) {
        foreach ($values as $key => $value) {
            $this->pdo->prepare('INSERT OR REPLACE INTO oc_setting (code, key, value) VALUES (?, ?, ?)')->execute([$code, $key, $value]);
        }
    }
}

class Values {
    public $data;
    public function __construct($values) { $this->data = $values; }
    public function get($name) { return $this->data[$name] ?? null; }
    public function set($name, $value) { $this->data[$name] = $value; }
}

class Services {
    public function getId() { return 1; }
    public function hasPermission($what, $route) {
        return $route === MODULE_ROUTE && ($_SESSION['role'] === 'owner' || ($_SESSION['role'] === 'staff' && $what === 'access'));
    }
    public function setTitle($title) {}
    public function model($name) {}
    public function language($name) {}
    public function createTables() {}
    public function addMenuLink() {}
    public function uninstall() {}
    public function controller($name) { return ''; }
    public function link($route, $args) { return 'index.php?route=' . $route . '&amp;' . $args; }
    public function addHeader($header) { header($header); }
    public function setOutput($text) { echo $text; }
    public function view($name, $values) {
        global $language;
        $twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(DIR_APPLICATION . 'view/template'), ['autoescape' => false]);
        return '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . $twig->render(MODULE_PATH . '.twig', $values + $language->data);
    }
}

$db = new Database();
$config = new Values(array_column($db->query('SELECT * FROM oc_setting')->rows, 'value', 'key') + [
    'config_country_id' => 1, 'config_currency' => 'TRY', 'config_name' => 'Shop &amp; Co',
    'config_language' => 'tr-tr', 'config_language_admin' => LOCALE, 'config_admin_language' => LOCALE,
]);
$services = new Services();
$_ = [];
require DIR_APPLICATION . 'language/' . LOCALE . '/' . MODULE_PATH . '.php';
$language = new Values($_ + ['text_home' => 'Home']);
$registry = new Values([
    'config' => $config, 'language' => $language, 'request' => (object)['server' => $_SERVER, 'get' => $_GET, 'post' => $_POST],
    'db' => $db, 'model_setting_setting' => $db, 'response' => $services, 'load' => $services, 'user' => $services,
    'url' => $services, 'document' => $services, 'model_extension_module_dowaba' => $services, 'model_extension_dowaba_ai_module_dowaba' => $services,
]);
$route = $_GET['route'] ?? '';
if (in_array($route, ['extension/dowaba_ai/proof', 'extension/dowaba_ai/manifest'], true)) {
    $name = basename($route);
    require PLUGIN . 'catalog/controller/' . (OC3 ? 'extension/dowaba_ai/' : '') . $name . '.php';
    $class = (OC3 ? 'ControllerExtensionDowabaAi' : 'Opencart\\Catalog\\Controller\\Extension\\DowabaAi\\') . ucfirst($name);
    (new $class($registry))->index();
    return;
}

session_save_path(DIR_STORAGE);
session_start();
if ($route === '') {
    if (in_array($_POST['role'] ?? '', ['owner', 'staff', 'denied'], true) && hash_equals(getenv('DWB_PASS'), $_POST['pass'] ?? '')) {
        $_SESSION = ['role' => $_POST['role'], 'user_token' => bin2hex(random_bytes(20))];
        header('Location: index.php?route=' . MODULE_ROUTE . '&user_token=' . $_SESSION['user_token']);
        return;
    }
    echo '<form method="post"><input name="role"><input name="pass" type="password"><button>Login</button></form>';
    return;
}
$registry->set('session', new Values($_SESSION));
require DIR_APPLICATION . 'controller/' . MODULE_PATH . '.php';
$class = OC3 ? 'ControllerExtensionModuleDowaba' : 'Opencart\Admin\Controller\Extension\DowabaAi\Module\Dowaba';
$method = $route === MODULE_ROUTE ? 'index' : substr($route, strlen(MODULE_ROUTE) + 1);
if (!isset($_SESSION['role']) || !in_array($method, ['index', 'screen', 'asset', 'connect', 'uninstall'], true)
    || ($method === 'index' && !$services->hasPermission('access', MODULE_ROUTE))) {
    echo 'Access denied';
    return;
}
(new $class($registry))->$method();
