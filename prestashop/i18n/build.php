<?php
/**
 * Makes src/dowaba_ai/translations/<language>.php from i18n/texts.json.
 *
 *   php i18n/build.php          writes the files
 *   php i18n/build.php --check  writes nothing; exit code 1 when a text is missing or a file is old
 *
 * To change a text: edit the English text in the code and the same line in texts.json, then run this.
 * PrestaShop finds a translation by file name + md5 of the English text, so both must be identical.
 */
const LANGUAGES = ['tr', 'fr', 'es', 'it', 'de', 'pl'];

$module = dirname(__DIR__) . '/src/dowaba_ai';
$check = in_array('--check', $argv, true);
$texts = json_decode(file_get_contents(__DIR__ . '/texts.json'), true);
$errors = is_array($texts) ? [] : ['texts.json is not valid JSON'];

// file => [pattern, name PrestaShop uses for the file]
$sources = [
    'dowaba_ai.php' => ["/->l\('([^']+)'\)/", 'dowaba_ai'],
    'views/templates/admin/configure_header.tpl' => ["/\{l s='([^']+)' mod='dowaba_ai'/", 'configure_header'],
    'views/templates/admin/screen.tpl' => ["/\{l s='([^']+)' mod='dowaba_ai'/", 'screen'],
    'views/templates/admin/settings_start.tpl' => ["/\{l s='([^']+)' mod='dowaba_ai'/", 'settings_start'],
    'views/templates/admin/settings_end.tpl' => ["/\{l s='([^']+)' mod='dowaba_ai'/", 'settings_end'],
    'classes/ScreenTexts.php' => ["/->l\('([^']+)', 'ScreenTexts'\)/", 'screentexts'],
];
$keys = [];
foreach ($sources as $file => list($pattern, $name)) {
    preg_match_all($pattern, file_get_contents("$module/$file"), $matches);
    foreach (array_unique($matches[1]) as $english) {
        $keys["<{dowaba_ai}prestashop>{$name}_" . md5($english)] = $english;
    }
}

foreach (array_diff(array_keys($texts ?: []), $keys) as $unused) {
    $errors[] = "Not used in the code any more: $unused";
}
foreach (LANGUAGES as $language) {
    $lines = '';
    foreach ($keys as $key => $english) {
        $translated = $texts[$english][$language] ?? '';
        if ('' === $translated) {
            $errors[] = "$language is missing: $english";
        }
        // PrestaShop prints some texts inside HTML attributes and JavaScript.
        if (preg_match('/["<>\\\\]/', $translated)) {
            $errors[] = "$language uses a forbidden character: $translated";
        }
        $lines .= '$_MODULE[\'' . $key . '\'] = \'' . addcslashes($translated, "'\\") . "';\n";
    }
    $content = "<?php\n/**\n * DoWaba AI for PrestaShop - Texts of the module page ($language). Made by i18n/build.php, do not edit.\n *\n"
        . " * @author    Aydın Acar <support@dowaba.com>\n * @copyright 2024-2026 Aydın Acar (DoWaba)\n * @license   https://opensource.org/licenses/MIT  MIT License\n */\n"
        . "if (!defined('_PS_VERSION_')) {\n    exit;\n}\n\nglobal \$_MODULE;\n\$_MODULE = [];\n" . $lines;
    $target = "$module/translations/$language.php";
    if ($check) {
        if (!is_file($target) || file_get_contents($target) !== $content) {
            $errors[] = "translations/$language.php is old, run: php i18n/build.php";
        }
    } elseif (!$errors) {
        file_put_contents($target, $content);
    }
}

echo $errors ? implode("\n", $errors) . "\n" : count($keys) . ' texts, ' . count(LANGUAGES) . " languages: OK\n";
exit($errors ? 1 : 0);
