#!/usr/bin/env python3
"""Updates a shop from the released version 0.2.9 to the new ZIP, in the back office like a shop owner.

    ADMIN_PASSWORD=... python3 test/upgrade_test.py http://localhost:8091/admin-dowaba it dwb-ps-82 ps_82 OLD_ZIP NEW_ZIP

Third and fourth argument: container and database of the shop. The module must not be installed yet. At the
end it is uninstalled again. Only for test shops.
"""
import json
import re
import subprocess
import sys
import urllib.parse
from pathlib import Path

from playwright.sync_api import sync_playwright

from backoffice import configure_address, links, sign_in, upload

ADMIN, LANGUAGE, CONTAINER, DATABASE, OLD_ZIP, NEW_ZIP = sys.argv[1:7]
ADMIN = ADMIN.rstrip('/')
SHOP = ADMIN.rsplit('/', 1)[0]
HERE = Path(__file__).parent
TEXTS = json.loads((HERE.parent / 'i18n' / 'texts.json').read_text())
OLD_SUMMARY = 'prv_000000000000000000000029'
passed, failed = 0, []


def check(name, condition, detail=''):
    global passed
    if condition:
        passed += 1
    else:
        failed.append(name)
        print(f'  FAIL {name}: {str(detail)[:600]}', flush=True)


def docker(*command, text=None):
    return subprocess.run(['docker', *command], input=text, capture_output=True, text=True, check=True, timeout=600).stdout.strip()


def sql(query):
    return docker('exec', 'dwb-ps-db', 'mariadb', '-uroot', '-ptest', '-N', '-B', DATABASE, '-e', query)


def setting(name):
    return sql(f"SELECT value FROM ps_configuration WHERE name = '{name}'")


def state():
    """What the update may and may not change."""
    return {
        'version': sql("SELECT version FROM ps_module WHERE name = 'dowaba_ai'"),
        'columns': sql("SELECT GROUP_CONCAT(column_name ORDER BY ordinal_position) FROM information_schema.columns "
                       f"WHERE table_schema = '{DATABASE}' AND table_name = 'ps_dowaba_preview'"),
        'ips': setting('DOWABA_AI_IP_WHITELIST'),
        'key': setting('DOWABA_AI_API_KEY_HASH'),
        'revision': setting('DOWABA_AI_CONNECTED_REVISION'),
    }


def api(page, action, key, **options):
    address = f'{SHOP}/index.php?fc=module&module=dowaba_ai&controller=api&action={action}'
    return page.request.fetch(address, headers={'Authorization': f'Bearer {key}'}, **options)


with sync_playwright() as p:
    browser = p.chromium.launch()
    page, modules = sign_in(browser, ADMIN, LANGUAGE)

    # A shop that has used 0.2.9: connected, switched on, with the two server addresses of the old help text.
    answer = upload(page, modules, OLD_ZIP)
    check('0.2.9 is installed', answer.get('status') is True and state()['version'] == '0.2.9', (answer, state()))
    page.goto(configure_address(page, modules), wait_until='domcontentloaded')
    page.goto(next(link for link in links(page) if 'regenerate_key=1' in link), wait_until='domcontentloaded')
    key = urllib.parse.unquote(re.search(r'#k=(psm_[0-9a-f]+)', ' '.join(links(page)))[1])
    sql("UPDATE ps_configuration SET value = 1 WHERE name IN ('DOWABA_AI_STATUS', 'DOWABA_AI_SCOPE_READ', 'DOWABA_AI_SCOPE_WRITE')")
    check('0.2.9 answers', api(page, 'categories', key).status == 200)
    my_ip = sql('SELECT request_ip FROM ps_dowaba_audit ORDER BY audit_id DESC LIMIT 1')
    sql(f"UPDATE ps_configuration SET value = '178.105.68.170, 49.13.120.112, {my_ip}' WHERE name = 'DOWABA_AI_IP_WHITELIST'")
    sql(f"INSERT INTO ps_dowaba_preview (preview_id, payload, expires_at) VALUES ('{OLD_SUMMARY}', '[]', DATE_ADD(NOW(), INTERVAL 1 HOUR))")
    before = state()

    answer = upload(page, modules, NEW_ZIP)
    after = state()
    version = re.search(r"version = '([\d.]+)'", (HERE.parent / 'src/dowaba_ai/dowaba_ai.php').read_text())[1]
    check('PrestaShop reports a successful update', answer.get('status') is True, answer)
    check('the shop has the new version', after['version'] == version, after)
    check('the table has the new columns', after['columns'].endswith('state,id_order'), after)
    check('old server addresses are replaced', after['ips'] == f'{my_ip}, 116.202.235.124, 2a01:4f8:2b02:2d5::2', after)
    check('the API key stays', after['key'] == before['key'] != '', (before, after))
    check('the menu has the new entry', sql("SELECT COUNT(*) FROM ps_tab WHERE class_name = 'AdminDowabaAi'") == '1')
    check('the owner is asked to connect again', after['revision'] == '0', after)
    answer = api(page, 'categories', key)
    check('the old key reads the shop', answer.status == 200 and json.loads(answer.text())['count'] > 0, answer.text())
    answer = api(page, 'order_confirm', key, method='POST', data={'preview_id': OLD_SUMMARY, 'confirmed': True})
    check('a summary of the old version creates no order', answer.status == 410 and 'preview_expired' in answer.text(), answer.text())
    page.goto(configure_address(page, modules), wait_until='domcontentloaded')
    english = 'The module was updated. Please connect once more.'
    check('the module page explains the update', (english if LANGUAGE == 'en' else TEXTS[english][LANGUAGE]) in page.inner_text('#dowaba-connect'))
    browser.close()

# The same update once more, but the old classes are loaded for certain. Whether that happens in the back
# office depends on the PrestaShop version and on the other modules.
old = '/tmp/dowaba-0.2.9'
docker('cp', OLD_ZIP, f'{CONTAINER}:{old}.zip')
docker('cp', str(HERE / 'upgrade_old_classes.php'), f'{CONTAINER}:/tmp/upgrade_old_classes.php')
docker('exec', CONTAINER, 'php', '-r', f'$zip = new ZipArchive(); $zip->open("{old}.zip"); $zip->extractTo("{old}");')
answer = json.loads(docker('exec', '-u', 'www-data', CONTAINER, 'php', '/tmp/upgrade_old_classes.php', old).split('#JSON#')[-1])
check('update works while the old classes are in memory', answer == {
    'old_class': True, 'done': True, 'again': True, 'columns': ['preview_id', 'payload', 'expires_at', 'state', 'id_order'],
    'ips': '203.0.113.9, 116.202.235.124, 2a01:4f8:2b02:2d5::2', 'revision': '0', 'screen': True, 'screen_setting': '', 'menu': 1,
}, answer)

docker('cp', str(HERE / 'shop.php'), f'{CONTAINER}:/tmp/shop.php')
answer = docker('exec', '-i', '-u', 'www-data', CONTAINER, 'php', '/tmp/shop.php', text='["uninstall"]\n')
check('uninstalled for the next test', '"done":true' in answer, answer)

print(f'{ADMIN} (update from 0.2.9): {passed} passed, {len(failed)} failed')
sys.exit(1 if failed else 0)
