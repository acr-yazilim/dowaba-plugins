#!/usr/bin/env python3
"""Tests the screen of the module page in real browsers, with fake_dowaba.py instead of dowaba.com.

    ADMIN_PASSWORD=... python3 test/screen_test.py http://localhost:8091/admin-dowaba it dwb-ps-82 [screenshot folder]

Third argument: container of the shop. The module must be installed. Runs the whole story twice: in Chromium
on a computer and in WebKit on a phone. Needs: pip install playwright, playwright install chromium webkit.
"""
import json
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

from playwright.sync_api import sync_playwright

from backoffice import configure_address, sign_in
from fake_dowaba import CODE, PAGES, FakeDowaba

ADMIN, LANGUAGE, CONTAINER = sys.argv[1].rstrip('/'), sys.argv[2], sys.argv[3]
SHOTS = Path(sys.argv[4]) if len(sys.argv) > 4 else None
SHOP = ADMIN.rsplit('/', 1)[0]
DATABASE = CONTAINER.replace('dwb-ps-', 'ps_')
PORT = int(SHOP.rsplit(':', 1)[1]) + 1000  # the test shops run at the same time, each one with its own server
TEXTS = json.loads((Path(__file__).parent.parent / 'i18n' / 'texts.json').read_text())
WAIT = int(os.environ.get('WAIT_SECONDS', 90)) * 1000  # give more on a busy computer
EVIL = '<img src=x onerror="window.hacked=1"><b>Shop</b>'
passed, failed = 0, []


def check(name, condition, detail=''):
    global passed
    if condition:
        passed += 1
    else:
        failed.append(name)
        print(f'  FAIL {LANGUAGE} {name}: {str(detail)[:400]}', flush=True)


def text(english, **values):
    result = english if LANGUAGE == 'en' else TEXTS[english][LANGUAGE]
    for name, value in values.items():
        result = result.replace('{' + name + '}', str(value))
    return result


def docker(*command, stdin=None):
    return subprocess.run(['docker', *command], input=stdin, capture_output=True, text=True, check=True, timeout=600).stdout.strip()


def sql(query):
    return docker('exec', 'dwb-ps-db', 'mariadb', '-uroot', '-ptest', '-N', '-B', DATABASE, '-e', query)


def setting(name):
    return sql(f"SELECT IFNULL(value, '') FROM ps_configuration WHERE name = '{name}'")


def sample_product():
    """The oldest product for sale, in the language of the shop."""
    return sql("SELECT l.name FROM ps_product_shop p JOIN ps_product_lang l ON l.id_product = p.id_product AND l.id_lang = (SELECT value FROM ps_configuration WHERE name = 'PS_LANG_DEFAULT') "
               "WHERE p.active = 1 AND p.available_for_order = 1 AND p.visibility IN ('both', 'search') ORDER BY p.id_product LIMIT 1")


def forget():
    """The module as after the installation."""
    sql("UPDATE ps_configuration SET value = '' WHERE name IN ('DOWABA_AI_SCREEN', 'DOWABA_AI_API_KEY_HASH', 'DOWABA_AI_API_KEY_NEXT', "
        "'DOWABA_AI_API_KEY_PREFIX', 'DOWABA_AI_API_KEY_LAST_USED')")


def use_server(port):
    """Sends the shop to the fake server, or back to the real address when port is None."""
    file = 'config/defines_custom.inc.php'
    if port:
        docker('exec', '-i', CONTAINER, 'sh', '-c', f'cat > {file}', stdin=f"<?php\ndefine('DOWABA_AI_SERVER', 'http://host.docker.internal:{port}');\n")
    else:
        docker('exec', CONTAINER, 'rm', '-f', file)
    time.sleep(3)  # PHP keeps compiled files for two seconds


def post(url, body):
    request = urllib.request.Request(url, json.dumps(body).encode(), {'Content-Type': 'application/json'})
    try:
        with urllib.request.urlopen(request, timeout=300) as response:
            return response.status, json.loads(response.read())
    except urllib.error.HTTPError as error:
        return error.code, json.loads(error.read())


class Visit:
    """One browser with everything a test wants to know about it."""

    def __init__(self, browser, name, **options):
        self.name = name
        self.errors, self.outside = [], []
        self.page, self.modules = sign_in(browser, ADMIN, LANGUAGE, **options)
        self.context = self.page.context
        self.page.set_default_timeout(WAIT)
        self.configure = configure_address(self.page, self.modules)
        # Pages of DoWaba open in a new tab. They do not exist here, so the test answers them.
        self.context.route(re.compile(r'^https?://(?!localhost)'), lambda route: route.fulfill(status=200, content_type='text/html', body='<h1>DoWaba</h1>'))
        self.context.on('request', lambda request: self.note(request))
        self.page.on('console', lambda message: self.error(message.type, f'{message.text} {message.location}'))
        self.page.on('pageerror', lambda error: self.error('error', f'{error} {error.stack}'))

    def error(self, kind, message):
        """Other modules of the back office have errors of their own, only ours count."""
        if kind in ('error', 'warning') and 'dowaba_ai/' in message:
            self.errors.append(message)

    def note(self, request):
        """Requests of the module page to DoWaba or to the fake server. (The tabs of DoWaba are other pages.)"""
        try:
            mine = request.frame.page == self.page
        except Exception:
            mine = False
        if mine and re.match(rf'https?://([^/]*dowaba|host\.docker|[^/]*:{PORT})', request.url):
            self.outside.append(request.url)

    def open(self):
        self.page.goto(self.configure, wait_until='domcontentloaded')
        self.page.wait_for_selector('#dowaba-screen .dowaba-card')

    def card(self, name):
        return self.page.locator(f'#dowaba-screen [data-card={name}]')

    def button(self, card, label):
        return self.card(card).get_by_role('button', name=label, exact=True)

    def body(self):
        return self.page.inner_text('#dowaba-screen')

    def notice(self):
        self.page.wait_for_selector('.dowaba-notice')
        return self.page.inner_text('.dowaba-notice')

    def focused(self):
        return self.page.evaluate('document.activeElement.innerText')

    def shot(self, name):
        if SHOTS:
            self.page.screenshot(path=str(SHOTS / f'{LANGUAGE}-{self.name}-{name}.png'), full_page=True)

    def fits(self, name):
        """Nothing of the screen may be wider than the screen, also on a phone with 360 pixels."""
        size = self.page.viewport_size
        widths = [size['width']] + ([360] if size['width'] < 500 else [])
        for width in widths:
            self.page.set_viewport_size({'width': width, 'height': size['height']})
            wide = self.page.evaluate('''() => {
                const root = document.getElementById('dowaba-screen');
                const right = Math.min(root.getBoundingClientRect().right, document.documentElement.clientWidth) + 1;
                return [...root.querySelectorAll('*')].filter((one) => !one.closest('.dowaba-hidden') && one.getBoundingClientRect().right > right).map((one) => one.tagName + '.' + one.className);
            }''')
            check(f'{self.name}: {name} fits in {width} pixels', not wide, wide)
        self.page.set_viewport_size(size)

    def new_tab(self, action):
        """Address of the tab that a click opens."""
        with self.context.expect_page(timeout=WAIT) as tab:
            action()
        tab.value.wait_for_url(re.compile(re.escape(PAGES)), timeout=WAIT)
        url = tab.value.url
        tab.value.close()
        return url


def story(visit, dowaba):
    """From the installation to the finished shop."""
    page, name = visit.page, visit.name
    forget()
    dowaba.shops.clear()
    dowaba.requests.clear()
    visit.open()

    # ---------- start: nothing leaves the shop before the click
    check(f'{name}: start explains what is sent', all(text(one) in visit.body() for one in (
        'What DoWaba receives', 'When you click Start: name, address, country and currency of this shop, and the name of one product.', 'Nothing is sent before you click Start.', 'What it costs')), visit.body())
    check(f'{name}: start shows the values', SHOP in visit.body() and sample_product() in visit.body(), visit.body())
    check(f'{name}: nothing is sent before the click', dowaba.requests == [], dowaba.requests)
    # Two templates with the form of PrestaShop between them make the folds, see settings_start.tpl.
    check(f'{name}: the settings are in their own closed fold', page.locator('#dowaba-settings').get_attribute('open') is None
          and page.locator('#dowaba-settings form [name=DOWABA_AI_IP_WHITELIST]').count() == 1
          and page.locator('#dowaba-settings #dowaba-advanced, #dowaba-settings #dowaba-screen').count() == 0)
    check(f'{name}: connection by hand is closed', page.locator('#dowaba-advanced').get_attribute('open') is None and not page.locator('#dowaba-connect').is_visible())
    page.wait_for_function('''() => { // the menu of 1.7 slides over the page in the first second
        const title = document.querySelector('#dowaba-screen h2'), box = title.getBoundingClientRect();
        return scrollY === 0 && document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2) === title;
    }''')
    visit.fits('start')
    visit.shot('1-start')

    waiting = []
    dowaba.fail_once('register', lambda: waiting.append(sql("SELECT COUNT(*) FROM ps_configuration WHERE name LIKE 'DOWABA_AI_API_KEY%' AND value <> ''")) or 'shop_unreachable')
    visit.button('start', text('Start')).click()
    check(f'{name}: error in words', text('DoWaba could not reach your shop. Is the shop protected by a password or a firewall? Ask your hosting company, then try again.') in visit.notice(), visit.notice())
    check(f'{name}: the new key opens nothing before the answer', waiting == ['0'], waiting)
    check(f'{name}: a failed start leaves nothing', setting('DOWABA_AI_SCREEN') == '' and setting('DOWABA_AI_API_KEY_HASH') == '' and setting('DOWABA_AI_API_KEY_NEXT') == '')

    visit.button('start', text('Start')).click()
    visit.card('setup').wait_for()
    check(f'{name}: focus is on the new heading', visit.focused() == text('Open your DoWaba account'), visit.focused())
    secret = dowaba.last('register')[1]['secret']
    check(f'{name}: a product for the example question', dowaba.last('register')[1]['shop'].get('sample_product') == sample_product() != '', dowaba.last('register')[1]['shop'])
    stored = setting('DOWABA_AI_SCREEN')
    check(f'{name}: the secret is encrypted in the database', len(stored) > 100 and secret not in stored and 'install' not in stored, stored[:60])
    check(f'{name}: the connection is on', setting('DOWABA_AI_STATUS') == '1')
    _, body, _ = dowaba.last('state')
    check(f'{name}: the shop says who asks', body['owner'] is True and body['locale'] == LANGUAGE and body['module_version'] == '0.3.0' and 'manager_token' not in body, body)

    # ---------- only the main administrator opens the account
    not_owner = {'stage': 'setup', 'owner': False, 'manager': False, 'links': {}}
    page.route(re.compile('action=screen'), lambda route: route.fulfill(status=200, content_type='application/json', body=json.dumps(not_owner)))
    visit.open()
    visit.card('owner').wait_for()
    check(f'{name}: other employees are told whom to ask', text('Only the main administrator of the shop can do this step. Please ask them to open this page.') in visit.body() and page.locator('#dowaba-email').count() == 0)
    page.unroute(re.compile('action=screen'))
    visit.open()
    visit.card('setup').wait_for()

    # ---------- setup
    email = page.locator('#dowaba-email')
    check(f'{name}: e-mail address is filled in', email.input_value() == 'admin@example.com')
    check(f'{name}: no box is ticked before', page.locator('#dowaba-screen input:checked').count() == 0)
    visit.fits('setup')
    visit.shot('2-setup')
    sends = dowaba.count('start')
    visit.button('setup', text('Send me the code')).click()
    check(f'{name}: required boxes stop the form', dowaba.count('start') == sends and visit.card('setup').count() == 1)
    page.locator('#dowaba-terms').check()
    page.get_by_label(text('I consent to my data being transferred to Germany (Hetzner) for hosting and to the USA (Google Gemini, Anthropic Claude) for AI processing.')).check()
    dowaba.fail_once('start', 'mail_failed')
    visit.button('setup', text('Send me the code')).click()
    check(f'{name}: mail error', text('We could not send the email. Please check the address and try again.') in visit.notice())
    check(f'{name}: typed values stay after an error', page.locator('#dowaba-terms').is_checked())
    visit.button('setup', text('Send me the code')).click()

    # ---------- code
    visit.card('code').wait_for()
    check(f'{name}: old error is gone', page.locator('.dowaba-notice').count() == 0)
    check(f'{name}: address is masked', 'ad***@example.com' in visit.body())
    code = page.locator('#dowaba-code')
    check(f'{name}: code field', code.get_attribute('inputmode') == 'numeric' and code.get_attribute('autocomplete') == 'one-time-code')
    check(f'{name}: new code only after a while', not visit.button('code', text('Send a new code')).is_visible() and re.search(r'\d+', visit.card('code').inner_text()))
    visit.fits('code')
    visit.shot('3-code')
    code.fill('000000')
    code.press('Enter')
    check(f'{name}: wrong code', text('This code is not right. Please check it and type it in again.') in visit.notice())
    page.reload(wait_until='domcontentloaded')
    visit.card('code').wait_for()
    visit.button('code', text('Use another email address')).click()
    visit.card('setup').wait_for()
    page.locator('#dowaba-terms').check()
    page.locator('#dowaba-transfer').check()
    visit.button('setup', text('Send me the code')).click()
    visit.card('code').wait_for()
    page.locator('#dowaba-code').fill(f' {CODE[:3]} {CODE[3:]} ')
    visit.button('code', text('Confirm')).click()

    # ---------- ready: first the permission for AI
    visit.card('assistant').wait_for()
    check(f'{name}: permission is asked for', text('The assistant needs your permission') in visit.card('assistant').inner_text() and visit.card('try').count() == 0)
    visit.button('assistant', text('Allow')).click()
    visit.card('try').wait_for()
    order = page.locator('#dowaba-screen [data-card]').evaluate_all('all => all.map(one => one.dataset.card)')
    check(f'{name}: order of the cards', order == ['assistant', 'try', 'channels', 'credit', 'account'], order)

    # ---------- the key of the browser
    cookies = [one for one in visit.context.cookies() if one['name'].startswith('dowaba_ai_')]
    check(f'{name}: cookie of the browser', len(cookies) == 1 and cookies[0]['httpOnly'] and cookies[0]['sameSite'] == 'Strict' and cookies[0]['path'] == '/' + ADMIN.rsplit('/', 1)[1] + '/'
          and 175 < (cookies[0]['expires'] - time.time()) / 86400 <= 180, cookies)
    token = next(iter(dowaba.shop()['managers']))
    seen = page.content() + page.evaluate('document.cookie + JSON.stringify({...localStorage}) + JSON.stringify({...sessionStorage})')
    check(f'{name}: page and script never see the keys', token not in seen and secret not in seen and dowaba.shop()['api_key'] not in seen)
    check(f'{name}: DoWaba gets the key of the browser', dowaba.last('ai-consent')[1]['manager_token'] == token)

    # ---------- test chat; text of the server is text, not HTML
    dowaba.shop().update(business=EVIL, product=EVIL, reply=f'Hello {EVIL} *bold* [x](javascript:alert(1)) {PAGES}/mug.\nhttp://insecure.example', account={'kind': 'store', 'business': EVIL, 'email': 'a***@example.com'})
    visit.open()
    visit.card('try').wait_for()
    visit.card('try').get_by_role('button', name=text('Can you tell me about {product}?', product=EVIL)).click()
    page.wait_for_selector('.dowaba-theirs a')
    answer = page.locator('.dowaba-theirs')
    check(f'{name}: answer is plain text', EVIL in answer.inner_text() and page.evaluate('window.hacked') is None and page.locator('#dowaba-screen b, #dowaba-screen [onerror]').count() == 0, answer.inner_html())
    check(f'{name}: only bold and https links', answer.locator('strong').inner_text() == 'bold' and answer.locator('a').evaluate_all('all => all.map(one => one.getAttribute("href"))') == [f'{PAGES}/mug'], answer.inner_html())
    check(f'{name}: business name is plain text', EVIL in visit.card('account').inner_text())
    check(f'{name}: questions left', text('Test questions left today: {count}', count=29) in visit.card('try').inner_text(), visit.card('try').inner_text())
    account = {'kind': 'store', 'business': 'Demo Shop', 'email': 'ad***@example.com'}
    dowaba.shop().update(business='Demo Shop', product=None, reply=None, account=account | {'email': None}, credit=None)
    visit.open()
    visit.card('try').wait_for()
    check(f'{name}: no example with a product, no credit, no e-mail address', visit.card('try').locator('.dowaba-example').count() == 2 and visit.card('credit').count() == 0
          and not re.search('null|undefined', visit.body()), visit.body())
    dowaba.shop().update(product='Ceramic mug', account=account, credit=0.86)
    visit.open()
    visit.card('credit').wait_for()
    page.locator('#dowaba-question').fill('What does the mug cost?')
    page.locator('#dowaba-question').press('Enter')
    page.wait_for_selector('.dowaba-theirs strong')
    page.wait_for_function('document.querySelector("[data-card=credit]").innerText.includes("85")')
    number = dowaba.numbers[-1]
    check(f'{name}: chat stays when the credit changes', page.locator('.dowaba-message').count() == 2)
    page.locator('#dowaba-question').fill('And the large one?')
    dowaba.fail_once('test', 'test_too_fast')
    visit.button('try', text('Send')).click()
    check(f'{name}: chat error keeps the question', text('That was very fast. Please wait a minute and try again.') in visit.notice() and page.locator('#dowaba-question').input_value() == 'And the large one?')
    visit.button('try', text('Send')).click()
    page.wait_for_function('document.querySelectorAll(".dowaba-theirs strong").length === 2')
    check(f'{name}: the chat goes on', dowaba.last('test')[1].get('conversation_id') == number, (number, dowaba.last('test')[1]))

    # ---------- assistant off and on
    visit.button('assistant', text('Turn off')).click()
    visit.button('assistant', text('Turn on')).wait_for()
    check(f'{name}: assistant is off', text('Off') in visit.card('assistant').inner_text() and not dowaba.shop()['enabled'])
    check(f'{name}: focus stays in the card', visit.focused() != '' and visit.page.evaluate('document.activeElement.closest("[data-card]").dataset.card') == 'assistant', visit.focused())
    visit.button('assistant', text('Turn on')).click()
    visit.button('assistant', text('Turn off')).wait_for()

    # ---------- channels
    visit.fits('ready')
    visit.shot('4-ready')
    check(f'{name}: Instagram needs a professional account', text('Instagram needs a professional account. If yours is a personal one, first switch it for free in the settings of the Instagram app.') in visit.card('channels').inner_text())
    visit.button('channels', text('Connect WhatsApp')).click()
    check(f'{name}: documents come first', text('Please accept the documents first.') in visit.notice() and dowaba.count('channel-link') == 0)
    visit.card('channels').get_by_label(text('I accept: {title}', title='WhatsApp Terms')).check()
    url = visit.new_tab(lambda: visit.button('channels', text('Connect WhatsApp')).click())
    check(f'{name}: channel opens in a new tab', url == f'{PAGES}/connect/whatsapp' and dowaba.last('channel-link')[1]['documents'] == {'whatsapp-terms': 'a' * 64}, url)
    dowaba.shop().update(whatsapp='+39 333 123', documents=[])
    time.sleep(3.1)
    page.evaluate('window.dispatchEvent(new Event("focus"))')
    page.wait_for_function('document.querySelector("[data-card=channels]").innerText.includes("+39 333 123")')
    check(f'{name}: coming back shows the channel', text('Connected') in visit.card('channels').inner_text())
    dowaba.fail_once('channel-link', 'busy')
    tabs = len(visit.context.pages)
    visit.button('channels', text('Connect Instagram')).click()
    visit.notice()
    page.wait_for_timeout(500)
    check(f'{name}: the empty tab is closed after an error', len(visit.context.pages) == tabs, [one.url for one in visit.context.pages])

    # ---------- credit and panel
    url = visit.new_tab(lambda: visit.button('credit', text('Add credit')).click())
    check(f'{name}: credit page', url == f'{PAGES}/login/credit', url)
    url = visit.new_tab(lambda: visit.button('account', text('Open the DoWaba panel')).click())
    check(f'{name}: panel', url == f'{PAGES}/login/home', url)
    dowaba.shop()['credit'] = 0
    visit.open()
    visit.card('credit').wait_for()
    check(f'{name}: no credit', text('Stopped') in visit.card('assistant').inner_text() and text('Your credit is used up, so the assistant does not answer. Add credit and it goes on.') in visit.card('credit').inner_text())
    visit.shot('5-no-credit')
    dowaba.shop()['credit'] = 0.87

    # ---------- another administrator, or another computer
    visit.context.clear_cookies(name=cookies[0]['name'])
    visit.open()
    visit.card('manager').wait_for()
    check(f'{name}: a new browser cannot connect channels', visit.button('channels', text('Connect Instagram')).count() == 0 and visit.button('credit', text('Add credit')).count() == 0)
    visit.fits('manager')
    visit.shot('6-new-browser')
    visit.button('manager', text('Send me the code')).click()
    page.locator('#dowaba-manager-code').fill('111111')
    visit.button('manager', text('Confirm')).click()
    check(f'{name}: wrong code of a new browser', text('This code is not right. Please check it and type it in again.') in visit.notice())
    page.locator('#dowaba-manager-code').fill(CODE)
    visit.button('manager', text('Confirm')).click()
    visit.button('channels', text('Connect Instagram')).wait_for()
    check(f'{name}: the new browser is trusted', visit.card('manager').count() == 0)

    # ---------- requests that the browser may not send
    ask = '''async (body) => { const c = JSON.parse(document.getElementById('dowaba-screen').dataset.config); const r = await fetch(c.endpoint, {method: 'POST', headers: {'Content-Type': body.type || 'application/json'}, body: JSON.stringify(body)}); return r.json(); }'''
    before = len(dowaba.requests)
    check(f'{name}: a form of another website is refused', page.evaluate(ask, {'action': 'state', 'type': 'text/plain'}) == {'error': 'forbidden'} and len(dowaba.requests) == before)
    check(f'{name}: unknown requests stay in the shop', all(page.evaluate(ask, {'action': one}) == {'error': 'unavailable'} for one in ('sync', 'disconnect', '../state', '')) and len(dowaba.requests) == before)
    answer = page.evaluate(ask, {'action': 'state', 'fields': {'owner': False, 'locale': 'xx', 'manager_token': 'mine'}})
    sent = dowaba.last('state')[1]
    check(f'{name}: the browser cannot say who it is', sent['owner'] is True and sent['locale'] == LANGUAGE and sent['manager_token'] != 'mine' and 'internal_note' not in answer and 'manager_token' not in answer, sent)

    # ---------- the module was updated: DoWaba gets the new list by itself
    old_key = dowaba.shop()['api_key']
    older = lambda: docker('exec', '-u', 'www-data', CONTAINER, 'php', '-r', "require 'config/config.inc.php'; require_once 'modules/dowaba_ai/dowaba_ai.php'; "
                           "DowabaRegistration::update(['sent' => 'older version', 'sync_after' => 0]);")
    older()
    dowaba.fail_once('sync', 'invalid_manifest')
    visit.open()
    visit.card('assistant').wait_for()
    check(f'{name}: a refused list changes no key', dowaba.count('sync') == 1 and setting('DOWABA_AI_API_KEY_NEXT') == '' and dowaba.shop()['api_key'] == old_key)
    dowaba.requests.clear()
    older()
    visit.open()
    visit.card('assistant').wait_for()
    api = SHOP + '/index.php?fc=module&module=dowaba_ai&controller=api&action=categories'
    status = lambda key: page.request.get(api, headers={'Authorization': f'Bearer {key}'}).status
    check(f'{name}: new list is sent once', dowaba.count('sync') == 1 and dowaba.shop()['api_key'] != old_key, dowaba.count('sync'))
    check(f'{name}: only the new key works', status(dowaba.shop()['api_key']) == 200 and status(old_key) == 401)
    check(f'{name}: no "connect once more"', text('The module was updated. Please connect once more.') not in page.inner_text('body'))
    visit.open()
    visit.card('assistant').wait_for()
    check(f'{name}: the list is not sent again', dowaba.count('sync') == 1)

    # ---------- the business was deleted in the panel of DoWaba
    dowaba.remove()
    visit.open()
    visit.card('start').wait_for()
    check(f'{name}: unknown registration goes back to the start', text('This shop is no longer connected to DoWaba. Click Start to connect it again.') in visit.notice() and setting('DOWABA_AI_SCREEN') == '' and setting('DOWABA_AI_API_KEY_HASH') == '')

    # ---------- the shop comes back: the same address needs no boxes, a new one does
    def send(address):
        page.locator('#dowaba-email').fill(address)
        visit.button('setup', text('Send me the code')).click()
        page.locator('#dowaba-code').fill(CODE)
        page.locator('#dowaba-code').press('Enter')

    boxes = page.locator('#dowaba-screen [data-card=setup] input[type=checkbox]')
    visit.button('start', text('Start')).click()
    visit.card('setup').wait_for()
    check(f'{name}: a known shop sees no boxes', boxes.count() == 0 and text('This shop was connected to DoWaba before. Use the same email address as last time to get your assistant and its settings back.') in visit.body())
    visit.fits('return')
    visit.shot('7-return')
    send('admin@example.com')
    visit.card('try').wait_for()
    check(f'{name}: the old account is back', dowaba.last('start')[1]['terms'] is False and visit.card('account').count() == 1)

    # ---------- a slow answer about the old registration must not remove the new one
    new = setting('DOWABA_AI_SCREEN')
    put = lambda value: sql(f"UPDATE ps_configuration SET value = '{value}' WHERE name = 'DOWABA_AI_SCREEN'")
    put(stored)
    dowaba.fail_once('state', lambda: put(new) or 'unknown_install')
    answer = page.evaluate(ask, {'action': 'state'})
    check(f'{name}: a late answer does not end the new registration', answer == {'error': 'unknown_install'} and setting('DOWABA_AI_SCREEN') == new and setting('DOWABA_AI_API_KEY_HASH') != '', answer)
    dowaba.remove()
    visit.open()
    visit.button('start', text('Start')).click()
    visit.card('setup').wait_for()
    send('new@example.com')
    check(f'{name}: a new account needs the boxes', text('Please tick the two required boxes.') in visit.notice() and visit.card('setup').locator('.dowaba-notice').count() == 1 and boxes.count() == 3
          and page.locator('#dowaba-email').input_value() == 'new@example.com', visit.body())
    for box in ('terms', 'transfer', 'ai'):
        page.locator(f'#dowaba-{box}').check()

    # ---------- an address that already has an account
    send('linked@example.com')
    visit.card('link').wait_for()
    dowaba.expire()
    visit.card('setup').wait_for()
    check(f'{name}: the time for the link is over', text('The time for this step is over. Please type in your email address again.') in visit.notice() and page.locator('#dowaba-email').input_value() == 'linked@example.com')
    for box in ('terms', 'transfer', 'ai'):
        page.locator(f'#dowaba-{box}').check()
    send('linked@example.com')
    visit.card('link').wait_for()
    check(f'{name}: link to DoWaba', visit.card('link').locator('a').first.get_attribute('href').startswith(f'{PAGES}/admin/magaza-bagla'))
    visit.fits('link')
    visit.shot('8-link')
    dowaba.approve()
    visit.card('assistant').wait_for()
    check(f'{name}: the page goes on by itself', text('This shop belongs to {business} on DoWaba. You manage the assistant in the DoWaba panel.', business=dowaba.shop()['business']) in visit.card('account').inner_text())
    check(f'{name}: assistant is managed in the panel', visit.button('assistant', text('Turn off')).count() == 0 and visit.card('credit').get_by_role('link', name=text('Add credit')).get_attribute('href') == f'{PAGES}/credit')

    check(f'{name}: channels are managed in the panel', visit.button('channels', text('Connect WhatsApp')).count() == 0
          and visit.card('channels').get_by_role('link', name=text('Open the DoWaba panel')).get_attribute('href') == f'{PAGES}/panel')
    visit.shot('9-linked')

    # ---------- the screen is switched off: the old way is there
    forget()
    dowaba.available = False
    visit.open()
    visit.button('start', text('Start')).click()
    check(f'{name}: not available', text('This screen is not open for your shop yet. You can connect the shop by hand: follow the steps below.') in visit.notice())
    check(f'{name}: connection by hand opens', page.locator('#dowaba-connect-button').is_visible() and text('Create your DoWaba account') in page.inner_text('#dowaba-connect'))
    page.click('#dowaba-connect-button')
    page.wait_for_selector('#dowaba-finish')
    check(f'{name}: connection by hand works', '/admin/connect?platform=prestashop' in page.get_attribute('#dowaba-finish', 'href') and page.locator('#dowaba-screen').count() == 0)
    page.goto(visit.configure, wait_until='domcontentloaded')
    page.click('#dowaba-new-screen')
    page.wait_for_selector('[data-card=start]')
    check(f'{name}: from the old way to the screen', page.locator('[data-card=start]').is_visible())
    dowaba.available = True

    check(f'{name}: no error in the console', visit.errors == [], visit.errors)
    check(f'{name}: the browser asks only the shop', visit.outside == [], visit.outside)


dowaba = FakeDowaba(PORT)
use_server(PORT)
try:
    with sync_playwright() as p:
        browser = p.chromium.launch()
        story(Visit(browser, 'computer'), dowaba)

        # The menu opens the module page, and the address of the screen needs a signed-in employee.
        forget()
        visit = Visit(browser, 'menu')
        menu = visit.page.locator('a[href*="AdminDowabaAi"]').first.get_attribute('href')
        visit.page.goto(urllib.parse.urljoin(ADMIN + '/', menu), wait_until='domcontentloaded')
        visit.page.wait_for_selector('#dowaba-screen')
        check('the menu opens the module page', visit.page.locator('#dowaba-screen').count() == 1)
        endpoint = SHOP + visit.page.evaluate('JSON.parse(document.getElementById("dowaba-screen").dataset.config).endpoint')
        before = len(dowaba.requests)
        answers = [browser.new_context().request.post(endpoint, data={'action': 'register'}).text(),
                   visit.page.request.post(re.sub(r'token=[^&]+', 'token=wrong', endpoint), data={'action': 'register'}).text()]
        check('no answer without sign-in or token', len(dowaba.requests) == before and not any('"install"' in one or '"stage"' in one for one in answers), [one[:200] for one in answers])

        # An employee without rights for the module gets nothing, also with a valid token.
        sql("DELETE FROM ps_employee WHERE email = 'packer@example.com'")
        token = docker('exec', '-u', 'www-data', CONTAINER, 'php', '-r', """
            require 'config/config.inc.php';
            $employee = new Employee();
            $employee->firstname = 'Pat'; $employee->lastname = 'Packer'; $employee->email = 'packer@example.com';
            $employee->id_lang = 1; $employee->id_profile = 2; $employee->active = 1; $employee->default_tab = 0;
            $employee->bo_theme = 'default'; $employee->stats_date_from = date('Y-m-d'); $employee->stats_date_to = date('Y-m-d');
            $employee->setWsPasswd($argv[1]); $employee->add(); $employee->associateTo([1]);
            echo '#', Tools::getAdminToken('AdminDowabaAi' . (int) Tab::getIdFromClassName('AdminDowabaAi') . (int) $employee->id);
        """, os.environ['ADMIN_PASSWORD']).split('#')[-1]
        page, _ = sign_in(browser, ADMIN, LANGUAGE, email='packer@example.com')
        if endpoint.count('.') > 1:  # PrestaShop 9 has one token for all pages of an employee
            token = re.search(r'token=([\w-]+\.[\w-]+\.[\w-]+)', page.content()).group(1)
        before = len(dowaba.requests)
        answer = page.request.post(re.sub(r'token=[^&]+', f'token={token}', endpoint), data={'action': 'state'})
        # PrestaShop 9 refuses the request itself (403), before the module is asked.
        check('an employee without rights gets nothing', (answer.status == 403 or answer.text() == '{"error":"forbidden"}') and len(dowaba.requests) == before, (answer.status, answer.text()[:300]))

        # An employee with rights for the module, but not the main administrator, can neither connect the shop nor make a key.
        profile = sql('INSERT INTO ps_profile (id_profile) VALUES (NULL); SELECT LAST_INSERT_ID()')
        sql(f"INSERT INTO ps_profile_lang (id_lang, id_profile, name) SELECT id_lang, {profile}, 'Dowatest' FROM ps_lang")
        sql(f"UPDATE ps_employee SET id_profile = {profile} WHERE email = 'packer@example.com'")
        roles = f'SELECT {profile}, id_authorization_role FROM ps_authorization_role WHERE slug LIKE'
        sql(f"INSERT IGNORE INTO ps_access (id_profile, id_authorization_role) {roles} 'ROLE_MOD_TAB_%'")
        sql(f"INSERT IGNORE INTO ps_module_access (id_profile, id_authorization_role) {roles} 'ROLE_MOD_MODULE_DOWABA_AI_%'")
        try:
            forget()
            page, modules = sign_in(browser, ADMIN, LANGUAGE, email='packer@example.com')
            address = configure_address(page, modules)
            page.goto(address, wait_until='domcontentloaded')
            page.wait_for_selector('#dowaba-screen [data-card=start]')
            words = text('Only the main administrator of the shop can do this step. Please ask them to open this page.')
            check('another employee is told whom to ask', words in page.inner_text('#dowaba-screen') and page.locator('#dowaba-screen button:not(:disabled)').count() == 0)
            check('another employee sees no forms', page.locator('#dowaba-advanced, #dowaba-settings').count() == 0)
            before = len(dowaba.requests)
            answers = page.evaluate('''async () => { const c = JSON.parse(document.getElementById('dowaba-screen').dataset.config); const all = [];
                for (const action of ['register', 'start', 'verify', 'cancel']) { const r = await fetch(c.endpoint, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({action})}); all.push((await r.json()).error); } return all; }''')
            check('another employee cannot open or change the account', answers == ['owner_required'] * 4 and len(dowaba.requests) == before, answers)
            sql("UPDATE ps_configuration SET value = '0' WHERE name = 'DOWABA_AI_SCOPE_WRITE'")
            for form in ('submitDowabaConnect', 'submitDowabaSettings'):
                page.request.post(address, form={form: '1', 'DOWABA_AI_SCOPE_WRITE': '1'})
            check('another employee makes no key and changes no setting', setting('DOWABA_AI_API_KEY_HASH') == '' and setting('DOWABA_AI_SCOPE_WRITE') == '0')
            sql("UPDATE ps_configuration SET value = 'by hand' WHERE name = 'DOWABA_AI_API_KEY_HASH'")
            page.goto(address, wait_until='domcontentloaded')
            check('the same when the shop was connected by hand', words in page.inner_text('body') and page.locator('#dowaba-connect, #dowaba-screen').count() == 0)
        finally:
            for table in ('ps_access', 'ps_module_access', 'ps_profile_lang', 'ps_profile'):
                sql(f'DELETE FROM {table} WHERE id_profile = {profile}')
            sql("DELETE FROM ps_employee WHERE email = 'packer@example.com'")
            forget()

        # Several shops: "all shops" is no shop that could be connected.
        sql("INSERT INTO ps_shop (id_shop_group, name, color, id_category, theme_name, active, deleted) SELECT id_shop_group, 'Second', '', id_category, theme_name, 1, 0 FROM ps_shop WHERE id_shop = 1")
        sql("INSERT INTO ps_shop_url (id_shop, domain, domain_ssl, physical_uri, virtual_uri, main, active) SELECT (SELECT MAX(id_shop) FROM ps_shop), domain, domain_ssl, physical_uri, 'second/', 1, 1 FROM ps_shop_url WHERE id_shop = 1")
        sql("INSERT INTO ps_configuration (name, value, date_add, date_upd) VALUES ('PS_MULTISHOP_FEATURE_ACTIVE', '1', NOW(), NOW())")
        try:
            visit = Visit(browser, 'multistore')
            for context, open_now in (('', False), ('s-1', True)):
                visit.open()
                visit.page.goto(visit.page.url + '&setShopContext=' + context, wait_until='domcontentloaded')  # what the shop list at the top does
                visit.open()
                words = text('You have several shops. First choose the shop you want to connect in the bar at the top of this page.')
                check(f'several shops, context "{context}"', (words not in visit.body()) == open_now == visit.button('start', text('Start')).is_enabled(), visit.body()[:200])
                if not open_now:
                    with visit.page.expect_navigation(wait_until='domcontentloaded'):
                        visit.page.evaluate("document.querySelector('[name=submitDowabaConnect]').click()")
                    check('several shops: no connection by hand for all of them', words in visit.page.inner_text('body') and setting('DOWABA_AI_API_KEY_HASH') == '')
        finally:
            sql("DELETE FROM ps_configuration WHERE name = 'PS_MULTISHOP_FEATURE_ACTIVE'")
            sql('DELETE FROM ps_shop_url WHERE id_shop > 1')
            sql('DELETE FROM ps_shop WHERE id_shop > 1')
        browser.close()

        browser = p.webkit.launch()
        phone = {**p.devices['iPhone 13'], 'viewport': {'width': 390, 'height': 760}}
        story(Visit(browser, 'phone', **phone), dowaba)

        # The proof of the address is given only while a registration runs.
        status, answer = post(SHOP + '/index.php?fc=module&module=dowaba_ai&controller=proof', {'nonce': 'ab' * 32})
        check('no proof without a registration', status == 404 and 'proof' not in answer, (status, answer))

        # A shop in maintenance mode can register.
        visit = Visit(browser, 'closed', **phone)
        forget()
        sql("UPDATE ps_configuration SET value = '0' WHERE name = 'PS_SHOP_ENABLE'")
        sql('UPDATE ps_product_shop SET active = active + 10')  # not 1, so no product is for sale
        try:
            visit.open()
            check('maintenance mode is explained', text('The shop is in maintenance mode. The assistant gets no answers until you enable the shop.') in visit.body())
            visit.button('start', text('Start')).click()
            visit.card('setup').wait_for()
            check('a closed shop can register', visit.card('setup').count() == 1)
            check('without a product for sale the field is left out', 'sample_product' not in dowaba.last('register')[1]['shop'], dowaba.last('register')[1]['shop'])
        finally:
            sql('UPDATE ps_product_shop SET active = active - 10')
            sql("UPDATE ps_configuration SET value = '1' WHERE name = 'PS_SHOP_ENABLE'")
        browser.close()
finally:
    use_server(None)
    forget()

print(f'{ADMIN} (screen, {LANGUAGE}): {passed} passed, {len(failed)} failed')
sys.exit(1 if failed else 0)
