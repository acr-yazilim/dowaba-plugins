#!/usr/bin/env python3
"""Run after build.sh. Requires Playwright, PHP with curl/SQLite and Twig (see README)."""
import json
import os
import re
import secrets
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
import zipfile
from contextlib import contextmanager
from pathlib import Path
from urllib.parse import urlparse

from playwright.sync_api import expect, sync_playwright

sys.dont_write_bytecode = True
from fake_dowaba import CODE, PAGES, FakeDowaba

ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / 'test/output'
SIZES = [(1280, 900), (390, 844)]
PRODUCT = 'Çay & Kahve Seti'
RETURN = 'https://dowaba.com/magaza-odeme-donus?status=ok&lang=tr'


def twig_loader():
    source = Path(os.getenv('DWB_OC_SRC', ROOT / 'docker/data/src'))
    for file in [OUTPUT / 'vendor/autoload.php', *source.glob('4.*/upload/system/storage/vendor/autoload.php')]:
        if file.exists():
            return str(file)
    raise RuntimeError('Twig is required. See README.md.')


def free_port():
    with socket.socket() as listener:
        listener.bind(('127.0.0.1', 0))
        return listener.getsockname()[1]


def unpack(folder, major):
    zip_path = ROOT / 'dist/dowaba_ai.ocmod.zip'
    if major == 3:
        version = json.loads((ROOT / 'src/oc4/install.json').read_text())['version']
        zip_path = ROOT / f'dist/dowaba-opencart-oc3-{version}.ocmod.zip'
    with zipfile.ZipFile(zip_path) as archive:
        for name in archive.namelist():
            if name.startswith(('upload/' if major == 3 else ('admin/', 'catalog/', 'system/'))):
                archive.extract(name, folder if major == 3 else folder / 'extension/dowaba_ai')
    with sqlite3.connect(folder / 'test.sqlite') as db:
        db.executescript("""
            CREATE TABLE oc_setting (setting_id INTEGER PRIMARY KEY, store_id INTEGER DEFAULT 0, code TEXT, key TEXT UNIQUE, value TEXT, serialized INTEGER);
            CREATE TABLE oc_country (country_id INTEGER, iso_code_2 TEXT);
            INSERT INTO oc_country VALUES (1, 'TR');
            CREATE TABLE oc_user (user_id INTEGER, email TEXT);
            INSERT INTO oc_user VALUES (1, 'shop@example.com');
            CREATE TABLE oc_language (language_id INTEGER, code TEXT);
            INSERT INTO oc_language VALUES (1, 'tr-tr');
            CREATE TABLE oc_product (product_id INTEGER, status INTEGER, date_available TEXT);
            INSERT INTO oc_product VALUES (1, 0, '2020-01-01'), (2, 1, '2020-01-01');
            CREATE TABLE oc_product_description (product_id INTEGER, language_id INTEGER, name TEXT);
            INSERT INTO oc_product_description VALUES (1, 1, 'Hidden'), (2, 1, 'Çay &amp; Kahve Seti');
            CREATE TABLE oc_product_to_store (product_id INTEGER, store_id INTEGER);
            INSERT INTO oc_product_to_store VALUES (1, 0), (2, 0);
        """)


@contextmanager
def shop(major, language):
    with tempfile.TemporaryDirectory() as tmp:
        folder = Path(tmp)
        unpack(folder, major)
        fake = FakeDowaba(0)
        password = secrets.token_urlsafe(16)
        admin, catalog = free_port(), free_port()
        fake.proof_base = f'http://127.0.0.1:{catalog}'
        env = dict(os.environ, DWB_TMP=tmp, DWB_VERSION='3.0.5.1' if major == 3 else '4.1.0.4', DWB_LANG=language,
                   DWB_VENDOR=twig_loader(), DWB_PASS=password, DWB_CATALOG=fake.proof_base,
                   DWB_FAKE=f'http://127.0.0.1:{fake.server.server_port}')
        servers = []
        builtin = subprocess.check_output(['php', '-n', '-m'], text=True).split()
        php = ['php', '-n'] if {'pdo_sqlite', 'curl', 'openssl', 'mbstring'} <= set(builtin) else ['php']
        try:
            # The catalog must be able to answer the proof while the admin request is waiting.
            for port in (admin, catalog):
                server = subprocess.Popen([*php, '-d', 'display_errors=0', '-d', 'error_log=' + str(folder / 'errors'),
                                           '-S', f'127.0.0.1:{port}', str(ROOT / 'test/screen_router.php')],
                                          cwd=tmp, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
                servers.append(server)
                for _ in range(100):
                    with socket.socket() as check:
                        if check.connect_ex(('127.0.0.1', port)) == 0:
                            break
                    time.sleep(0.05)
                else:
                    raise RuntimeError('Cannot start the PHP test server')
            yield fake, f'http://127.0.0.1:{admin}/back-office/index.php', password, folder
        finally:
            for server in servers:
                server.terminate()
                server.wait(timeout=5)
            fake.server.shutdown()
            fake.server.server_close()
            if (folder / 'errors').exists():
                print((folder / 'errors').read_text()[-1300:])


def open_shop(browser, size, base, password, role, errors):
    context = browser.new_context(viewport={'width': size[0], 'height': size[1]}, locale='en-US')
    context.set_default_timeout(9000)
    context.on('weberror', lambda event: errors.append(str(event.error)))
    context.on('console', lambda msg: errors.append(msg.text) if msg.type == 'error' else None)
    context.on('requestfailed', lambda req: errors.append((urlparse(req.url).path, req.failure)))
    context.on('response', lambda res: errors.append((urlparse(res.url).path, res.status)) if res.status >= 400 else None)

    def intercept(route):
        url = route.request.url
        if url.startswith(base):
            return route.continue_()
        if url == PAGES + '/photo.png':
            return route.fulfill(content_type='image/gif', body=bytes.fromhex('47494638396101000100800000ffffff0000002c00000000010001000002024401003b'))
        if url.startswith((PAGES + '/', 'https://dowaba.com/admin/connect?')):
            return route.fulfill(content_type='text/html', body='<title>DoWaba</title>DoWaba')
        if url == RETURN:
            return route.fulfill(content_type='text/html', body="""<button onclick="parent.postMessage({type:'dowaba_payment_done',status:'ok'},'*')">Return</button>""")
        errors.append('Unexpected request to ' + str(urlparse(url).hostname))
        return route.abort()

    context.route('**/*', intercept)
    context.route('https://www.paytr.com/**', lambda route: route.fulfill(content_type='text/html', body=f"""
        <button onclick="parent.postMessage({{type:'dowaba_payment_done',status:'ok'}},'*')">Wrong origin</button>
        <a href="{RETURN}">Confirm</a>"""))
    context.route('https://checkout.stripe.com/**', lambda route: route.fulfill(content_type='text/html', body='<title>Stripe</title>Stripe'))
    page = context.new_page()
    page.goto(base)
    page.fill('[name=role]', role)
    page.fill('[name=pass]', password)
    page.click('button')
    page.wait_for_url('**user_token=**')
    return context, page


def fits(page):
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
    assert page.evaluate("""[...document.querySelectorAll('#dowaba-screen button')].every(b => !b.offsetWidth ||
        (b.offsetHeight >= 44 && b.getBoundingClientRect().right <= innerWidth && b.getBoundingClientRect().left >= 0))""")


def shot(page, name):
    fits(page)
    page.screenshot(path=OUTPUT / (name + '.png'), full_page=True)


def call(page, action, fields=None):
    return page.evaluate("""async ([action, fields]) => {
        const endpoint = new URL(JSON.parse(document.getElementById('dowaba-screen').dataset.config).endpoint, location.href);
        endpoint.searchParams.set('user_token', new URL(location.href).searchParams.get('user_token'));
        return (await fetch(endpoint, {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({action, fields})})).json();
    }""", [action, fields or {}])


def card(page, name):
    return page.locator(f'[data-card="{name}"]')


def popup(page, button, url):
    with page.context.expect_page() as opened:
        button.click()
    tab = opened.value
    tab.wait_for_url(url)
    return tab


def back(page, tab):
    tab.close()
    page.bring_to_front()
    page.evaluate("window.dispatchEvent(new Event('focus'))")


def register(page, email='shop@example.com', ai=False):
    card(page, 'start').locator('button').click()
    expect(page.locator('#dowaba-email')).to_have_value('shop@example.com')
    page.fill('#dowaba-email', email)
    for name in ['terms', 'transfer'] + (['ai'] if ai else []):
        page.check('#dowaba-' + name)
    card(page, 'setup').locator('button').click()
    page.fill('#dowaba-code', CODE)
    card(page, 'code').locator('button[type=submit]').click()


def purchases(page, fake, name, extra):
    credit = card(page, 'credit')
    buy = credit.locator('.dowaba-purchase')
    buy.locator('button').click()
    amount = page.locator('#dowaba-amount')
    expect(amount).to_have_value('100')
    amount.fill('99')
    expect(buy.locator('[type=submit]')).to_be_disabled()
    amount.fill('10001')
    expect(buy.locator('[type=submit]')).to_be_disabled()
    amount.fill('150')
    expect(buy.locator('.dowaba-estimate')).to_contain_text('240–300')
    buy.locator('.dowaba-quick').nth(1).click()
    expect(amount).to_have_value('500')
    shot(page, name + '-amount')
    if extra:
        fake.bad_url = True
        buy.locator('[type=submit]').click()
        expect(credit.locator('.dowaba-notice')).to_be_visible()
        assert credit.locator('iframe').count() == 0
        fake.bad_url = False
    buy.locator('[type=submit]').click()
    frame = credit.frame_locator('iframe')
    expect(frame.get_by_text('Confirm')).to_be_visible()
    order = list(fake.orders)[-1]
    assert fake.orders[order]['amount_try'] == 500
    assert credit.locator('iframe').get_attribute('sandbox') == 'allow-scripts allow-forms allow-same-origin allow-top-navigation-by-user-activation'
    assert buy.locator('a').get_attribute('href') == credit.locator('iframe').get_attribute('src')
    fits(page)
    if extra:
        before = fake.count('credit-status')
        frame.get_by_text('Wrong origin').click()
        page.evaluate("""window.dispatchEvent(new MessageEvent('message', {origin:'https://dowaba.com',
            source:window, data:{type:'dowaba_payment_done',status:'ok'}}))""")
        page.wait_for_timeout(150)
        assert fake.count('credit-status') == before
        frame.get_by_text('Confirm').click()
        with page.expect_response(lambda r: 'screen' in r.url and 'credit-status' in (r.request.post_data or ''), timeout=2200):
            frame.get_by_text('Return').click()
        expect(credit.locator('iframe')).to_be_visible()
    fake.orders[order]['status'] = 'paid'
    expect(buy.locator('.dowaba-paid')).to_be_visible(timeout=7000)
    expect(credit.locator('iframe')).to_have_count(0)
    expect(credit.locator('.dowaba-balance')).to_have_text(balance_pattern(fake))
    assert fake.last('credit-status')[1]['order_id'] == order

    buy.locator('button').click()
    buy.get_by_text('USD', exact=True).click()
    expect(buy.locator('.dowaba-quick')).to_have_count(4)
    buy.locator('.dowaba-quick').nth(1).click()
    if extra:
        fake.bad_url = True
        buy.locator('[type=submit]').click()
        expect(credit.locator('.dowaba-notice')).to_be_visible()
        fake.bad_url = False
    tab = popup(page, buy.locator('[type=submit]'), 'https://checkout.stripe.com/**')
    order = list(fake.orders)[-1]
    assert fake.orders[order]['amount_usd'] == 15 and tab.title() == 'Stripe'
    fake.orders[order]['status'] = 'paid'
    if extra:
        expect(buy.locator('.dowaba-paid')).to_be_visible(timeout=7500)
    back(page, tab)
    expect(buy.locator('.dowaba-paid')).to_be_visible(timeout=2500)
    expect(credit.locator('.dowaba-balance')).to_have_text(balance_pattern(fake))
    assert fake.last('credit-status')[1]['order_id'] == order
    if extra:
        buy.locator('button').click()
        buy.locator('[type=submit]').click()
        expect(credit.locator('iframe')).to_be_visible()
        fake.orders[list(fake.orders)[-1]]['status'] = 'failed'
        page.evaluate("window.dispatchEvent(new Event('focus'))")
        expect(buy.locator('.dowaba-warning')).to_be_visible()
        buy.locator('button').click()
        buy.locator('[type=submit]').click()
        expect(credit.locator('iframe')).to_be_visible()
        buy.locator('button').click()
        expect(credit.locator('iframe')).to_have_count(0)


def balance_pattern(fake):
    return re.compile(f"{fake.shop()['credit']:.2f}".replace('.', '[.,]'))


def exercise(browser, engine, major, size):
    name = f'oc{major}-{engine}-{size[0]}'
    extra = engine == 'chromium' and size[0] == 1280
    errors = []
    with shop(major, 'tr-tr' if size[0] == 390 else 'en-gb') as (fake, base, password, folder):
        context, page = open_shop(browser, size, base, password, 'owner', errors)
        expect(card(page, 'start')).to_be_visible()
        assert not fake.requests and not page.locator('#dwb-connect').is_visible()
        config = page.locator('#dowaba-screen').get_attribute('data-config')
        assert 'user_token' not in config and PRODUCT in page.locator('#dowaba-screen').inner_text()
        shot(page, name + '-start')
        register(page)
        expect(card(page, 'assistant')).to_be_visible()
        assert fake.last('register')[1]['shop'] == {'name': 'Shop & Co', 'country': 'TR', 'currency': 'TRY', 'sample_product': PRODUCT}
        cookies = [x for x in context.cookies() if x['name'] == 'dowaba_ai_manager']
        assert len(cookies) == 1 and cookies[0]['httpOnly'] and cookies[0]['sameSite'] == 'Strict' and cookies[0]['path'] == '/back-office/'
        assert 'dowaba_ai_manager' not in page.evaluate('document.cookie')
        assert not set(call(page, 'state')).intersection({'api_key', 'secret', 'manager_token'})
        assert not any(secret in page.content() for secret in (fake.shop()['secret'], fake.shop()['api_key'], cookies[0]['value']))
        suffix = '/' if major == 3 else '.'
        endpoint = page.url.replace('&user_token', suffix + 'screen&user_token')
        assert context.request.get(endpoint).json() == {'error': 'forbidden'}
        assert context.request.post(endpoint.split('&user_token')[0], data={'action': 'state'}).json() == {'error': 'forbidden'}
        asset = page.url.replace('&user_token', suffix + 'asset&user_token')
        assert context.request.get(asset + '&file=other.css').status == 404
        for file, mime in [('screen.css', 'text/css'), ('screen.js', 'application/javascript')]:
            response = context.request.get(asset + '&file=' + file)
            assert response.headers['content-type'].startswith(mime) and response.headers['cache-control'] == 'private, max-age=3600'
        assert call(page, 'disconnect') == {'error': 'unavailable'}
        with sqlite3.connect(folder / 'test.sqlite') as db:
            values = dict(db.execute('SELECT key, value FROM oc_setting'))
            assert fake.shop()['secret'] not in values['module_dowaba_ai_screen']
            assert values['module_dowaba_ai_status'] == '1' and values['module_dowaba_ai_scope_write'] == '0'
        proof = context.request.post(fake.proof_base + '/index.php?route=extension/dowaba_ai/proof', data={'nonce': secrets.token_hex(32)})
        assert proof.status == 404 and proof.json() == {'error': 'no_registration'} and proof.headers['cache-control'] == 'no-store'
        manifest = context.request.get(fake.proof_base + '/index.php?route=extension/dowaba_ai/manifest').json()
        assert manifest['connection']['auth_type'] == 'bearer' and manifest['functions'][0]['http_config']['headers'].get('X-Dowaba-Key')
        card(page, 'assistant').locator('button').click()
        expect(card(page, 'try')).to_be_visible()
        for enabled in (False, True):
            card(page, 'assistant').locator('button').click()
            expect(card(page, 'assistant').locator('.dowaba-badge-' + ('good' if enabled else 'off'))).to_be_visible()
            assert fake.shop()['enabled'] == enabled
        chat = card(page, 'try')
        chat.locator('.dowaba-example').first.click()
        expect(chat.locator('.dowaba-theirs strong')).to_have_text(PRODUCT)
        assert PRODUCT in fake.last('test')[1]['message']
        expect(chat.locator('.dowaba-theirs a')).to_have_attribute('href', PAGES + '/mug')
        assert '](' not in chat.inner_text()
        for index, question in enumerate(['Hangisi?', 'İki farklı ürünü birlikte alırsam stok yeterli mi?'], 2):
            fake.shop()['reply'] = (f'{index}. <img onerror="bad()"> *ok*' if extra else
                                    (f'{index}. Hangi ürünü karşılaştırmak istersiniz?' if index == 2 else f'{index}. İki ürünün adını ve kaç adet istediğinizi yazabilir misiniz?'))
            page.fill('#dowaba-question', question)
            chat.locator('[type=submit]').click()
            expect(chat.locator('.dowaba-theirs').last).to_contain_text(f'{index}. <img' if extra else f'{index}. ')
        assert chat.locator('[onerror]').count() == 0 and chat.locator('img').count() == 3
        assert len(set(fake.numbers)) == 1
        channels = card(page, 'channels')
        channels.locator('button').first.click()
        expect(channels.locator('.dowaba-notice')).to_be_visible()
        assert not fake.count('channel-link')
        for index, key in enumerate(('whatsapp', 'instagram'), 1):
            channels.locator('input[type=checkbox]').check()
            tab = popup(page, channels.locator('button').first, f'{PAGES}/connect/{key}')
            fake.shop()[key] = 'Shop'
            back(page, tab)
            expect(channels.locator('.dowaba-badge-good')).to_have_count(index)
        expect(channels.locator('input[type=checkbox]')).to_have_count(0)
        shot(page, name + '-ready')
        await_balance = page.locator('.dowaba-balance')
        expect(await_balance).to_have_text(balance_pattern(fake))
        purchases(page, fake, name, extra)
        for section, target in [('credit', 'credit'), ('account', 'home')]:
            tab = popup(page, card(page, section).locator('button').last, f'{PAGES}/login/{target}')
            back(page, tab)
        page.reload()
        expect(card(page, 'credit').locator('.dowaba-purchase button')).to_be_visible()
        fits(page)
        if extra:
            staff, member = open_shop(browser, size, base, password, 'staff', errors)
            expect(card(member, 'manager')).to_be_visible()
            assert call(member, 'register', {'owner': True}) == {'error': 'owner_required'}
            assert call(member, 'credit-catalog', {'manager_token': 'other'}) == {'error': 'manager_required'}
            assert call(member, 'credit-checkout', {'provider': 'stripe', 'amount_usd': 5}) == {'error': 'manager_required'}
            card(member, 'manager').locator('button').click()
            member.fill('#dowaba-manager-code', CODE)
            card(member, 'manager').locator('[type=submit]').click()
            expect(card(member, 'credit').locator('.dowaba-purchase button')).to_be_visible()
            staff.close()
            denied, guest = open_shop(browser, size, base, password, 'denied', errors)
            expect(guest.locator('body')).to_have_text('Access denied')
            suffix = '/screen' if major == 3 else '.screen'
            assert denied.request.post(guest.url.replace('&user_token', suffix + '&user_token'), data={'action': 'state'}).json() == {'error': 'forbidden'}
            denied.close()
            with sqlite3.connect(folder / 'test.sqlite') as db:
                db.execute("UPDATE oc_product_description SET name = 'New product' WHERE product_id = 2")
            page.reload()
            expect(chat.locator('.dowaba-example').first).to_contain_text('New product')
            assert fake.count('sync') == 1
        if extra:
            fake.shop()['credit'] = None
            page.reload()
            expect(card(page, 'credit').locator('.dowaba-purchase button')).to_be_visible()
            fake.shop()['credit'] = 0
            page.reload()
            expect(card(page, 'credit').locator('.dowaba-warning')).to_be_visible()
        fake.remove()
        page.reload()
        expect(card(page, 'start')).to_be_visible()
        assert not any(c['name'] == 'dowaba_ai_manager' for c in context.cookies())
        fake.available = False
        card(page, 'start').locator('button').click()
        expect(page.locator('#dwb-connect')).to_be_visible()
        shot(page, name + '-manual')
        page.once('dialog', lambda dialog: dialog.accept())
        tab = popup(page, page.locator('#dwb-connect'), 'https://dowaba.com/admin/connect**')
        assert '#k=opc_' in tab.url
        back(page, tab)
        expect(page.locator('#dwb-connect-result')).to_be_visible()
        if extra:
            fake.available = True
            fake.shops.clear()
            page.reload()
            page.once('dialog', lambda dialog: dialog.accept())
            register(page, 'linked@example.com', ai=True)
            expect(card(page, 'link')).to_be_visible()
            tab = popup(page, card(page, 'link').locator('a'), PAGES + '/admin/magaza-bagla**')
            fake.approve()
            back(page, tab)
            expect(card(page, 'account')).to_be_visible()
            assert not card(page, 'credit').locator('button').count()
            assert not card(page, 'channels').locator('button').count()
            uninstall = page.url.replace('&user_token', ('.' if major == 4 else '/') + 'uninstall&user_token')
            assert context.request.post(uninstall).ok and fake.count('disconnect') == 1
            assert not fake.shops
            with sqlite3.connect(folder / 'test.sqlite') as db:
                assert not db.execute("SELECT * FROM oc_setting WHERE key='module_dowaba_ai_screen'").fetchone()
        context.close()
        assert not errors, errors
        print(f'{name}: registration, assistant, channels, payments, panel, fallback OK', flush=True)


def main():
    OUTPUT.mkdir(exist_ok=True)
    with sync_playwright() as playwright:
        for engine in ('webkit', 'chromium'):
            driver = getattr(playwright, engine)
            webkit = os.getenv('DWB_WEBKIT')
            if engine == 'webkit' and not webkit:
                target = Path(driver.executable_path)
                if not target.exists():
                    # Some local Playwright installations only have an earlier browser build cached.
                    builds = sorted(target.parents[1].glob('webkit-*/' + target.name))
                    webkit = next((str(f) for f in reversed(builds) if f.parent.name < target.parent.name), None)
                    if webkit:
                        print('Using installed', Path(webkit).parent.name, flush=True)
            browser = driver.launch(executable_path=webkit) if engine == 'webkit' and webkit else driver.launch()
            try:
                for major in (4, 3):
                    for size in SIZES:
                        exercise(browser, engine, major, size)
            finally:
                browser.close()


if __name__ == '__main__':
    main()
