#!/usr/bin/env python3
"""Tests the connection by hand like a shop owner: signs in to the back office, clicks and reads the page.

    ADMIN_PASSWORD=... python3 test/admin_test.py http://localhost:8091/admin-dowaba fr [screenshot folder] [ZIP]

Second argument: language of the back office. With a ZIP the module is uploaded first, as a shop owner does.
Needs: pip install playwright.
"""
import json
import sys
import urllib.parse
from pathlib import Path

from playwright.sync_api import sync_playwright

from backoffice import configure_address, sign_in, upload

ADMIN, LANGUAGE = sys.argv[1].rstrip('/'), sys.argv[2]
SHOTS = Path(sys.argv[3]) if len(sys.argv) > 3 else None
ZIP = sys.argv[4] if len(sys.argv) > 4 else None
TEXTS = json.loads((Path(__file__).parent.parent / 'i18n' / 'texts.json').read_text())
passed, failed = 0, []


def check(name, condition, detail=''):
    global passed
    if condition:
        passed += 1
    else:
        failed.append(name)
        print(f'  FAIL {name}: {str(detail)[:300]}')


def text(english):
    return english if LANGUAGE == 'en' else TEXTS[english][LANGUAGE]


def shot(page, name):
    if SHOTS:
        page.screenshot(path=str(SHOTS / f'{LANGUAGE}-{name}.png'), full_page=True)
        # Only the panel, without key and address: used in the manual (marketing/guide).
        page.locator('#dowaba-connect').screenshot(path=str(SHOTS / f'panel-{LANGUAGE}-{name}.png'))


with sync_playwright() as p:
    browser = p.chromium.launch()
    page, modules = sign_in(browser, ADMIN, LANGUAGE)
    if ZIP:
        answer = upload(page, modules, ZIP)
        check('ZIP upload installs the module', answer.get('status') is True and answer.get('module_name') == 'dowaba_ai', answer)
    configure = configure_address(page, modules)
    page.goto(configure, wait_until='domcontentloaded')
    page.wait_for_selector('#dowaba-screen [data-card=start]')
    # Details of the screen: screen_test.py. DoWaba cannot reach a test shop, so the screen must say that.
    check('screen explains the local address', text('DoWaba cannot reach this shop, because its address works only on your own network. Use the module on the live shop.') in page.inner_text('#dowaba-screen'))
    check('screen cannot start with a local address', page.get_by_role('button', name=text('Start'), exact=True).is_disabled())
    page.click('#dowaba-advanced > summary')
    page.wait_for_selector('#dowaba-connect')
    body = page.inner_text('#dowaba-connect')
    check('texts are in the language of the user', text('Create your DoWaba account') in body and text('Connect this shop') in body, body)
    check('warns about a local address', text('DoWaba cannot reach this shop, because the address below works only on your own network. Use the module on the live shop.') in page.inner_text('body'))
    signup = page.locator('a[href="https://dowaba.com/admin/login?signup=1&src=prestashop"]')
    check('sign-up link names the module', signup.count() == 1 and signup.get_attribute('target') == '_blank')
    shot(page, '1-start')

    page.on('dialog', lambda dialog: dialog.accept())
    page.click('#dowaba-connect-button')
    page.wait_for_selector('#dowaba-finish')
    url = urllib.parse.urlparse(page.get_attribute('#dowaba-finish', 'href'))
    query = urllib.parse.parse_qs(url.query)
    key = urllib.parse.unquote(url.fragment.removeprefix('k='))
    check('connect link', url.netloc == 'dowaba.com' and url.path == '/admin/connect' and query['platform'] == ['prestashop'], url)
    check('key only behind #', key.startswith('psm_') and len(key) == 68 and key not in url.query, url.fragment[:8])
    check('key field shows the same key', page.input_value('#dowaba-key') == key)
    shot(page, '2-finish')

    # The assistant can use the key at once.
    api = query['manifest'][0].replace('controller=manifest', 'controller=api') + '&action=categories'
    answer = page.request.get(api, headers={'Authorization': f'Bearer {key}'})
    check('new key works', answer.status == 200, answer.status)

    page.goto(configure, wait_until='domcontentloaded')
    body = page.inner_text('#dowaba-connect')
    check('page shows "connected"', text('Connected.') in body, body)
    check('key is not shown again', key not in page.content())
    shot(page, '3-connected')

    # Settings: a wrong IP is refused, a right one is saved.
    page.fill('input[name=DOWABA_AI_IP_WHITELIST]', '300.1.1.1')
    page.click('button[name=submitDowabaSettings]')
    page.wait_for_selector('.alert-danger, .module_error')
    check('wrong IP is refused', text('This is not an IP address:') in page.inner_text('body'))
    page.fill('input[name=DOWABA_AI_IP_WHITELIST]', '')
    page.click('button[name=submitDowabaSettings]')
    page.wait_for_selector('.alert-success, .module_confirmation')
    check('settings are saved', text('Settings saved.') in page.inner_text('body'))
    shot(page, '4-settings')

    # Connecting again: the old key stops, and the page names the box to tick on DoWaba.
    page.click('#dowaba-connect-button')
    page.wait_for_selector('#dowaba-finish')
    check('second connection explains the replacement', text('You connected this shop before: choose the same site and tick Replace existing connection.') in page.inner_text('#dowaba-connect'))
    check('old key is refused', page.request.get(api, headers={'Authorization': f'Bearer {key}'}).status == 401)
    browser.close()

print(f'{ADMIN} ({LANGUAGE}): {passed} passed, {len(failed)} failed')
sys.exit(1 if failed else 0)
