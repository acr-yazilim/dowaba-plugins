#!/usr/bin/env python3
"""Tests the module in a real Magento, the same way DoWaba uses it: over HTTP with an API key.

    python3 test/shop_test.py http://localhost:8087 dwb-mag-web

First argument: shop address. Second argument: name of its Docker container (for test data and logs).
Start the shop with docker/setup.sh. Only for test shops: orders and customers are created.
"""
import json
import re
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

SHOP, CONTAINER = sys.argv[1].rstrip('/'), sys.argv[2]
API = f'{SHOP}/dowaba_ai/api'
VERSION = json.loads((Path(__file__).parent / '../src/Dowaba/AiConnector/composer.json').read_text())['version']
FROM_MANIFEST = 'DoWaba-manifest'  # User-Agent of the requests that are built like DoWaba builds them
passed, failed = 0, []


def check(name, condition, detail=''):
    global passed
    if condition:
        passed += 1
    else:
        failed.append(name)
        print(f'  FAIL {name}: {str(detail)[:500]}', flush=True)


def docker(*command):
    return subprocess.run(['docker', *command], capture_output=True, text=True, timeout=120)


docker('cp', str(Path(__file__).parent / 'shop.php'), f'{CONTAINER}:/tmp/shop.php').check_returncode()
helper = subprocess.Popen(['docker', 'exec', '-i', '-u', 'www-data', CONTAINER, 'php', '/tmp/shop.php'],
                          stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)


def inside(*command):
    """Runs one action of shop.php in the container."""
    helper.stdin.write(json.dumps(command) + '\n')
    helper.stdin.flush()
    for line in helper.stdout:
        if line.startswith('#JSON#'):
            result = json.loads(line[6:])
            if isinstance(result, dict) and 'exception' in result:
                raise RuntimeError(f'{command}: {result["exception"]}')
            return result
    raise RuntimeError(f'shop.php stopped at {command}')


class NoRedirect(urllib.request.HTTPRedirectHandler):
    """DoWaba does not follow redirects, so a redirect must be visible here as well."""

    def redirect_request(self, *args):
        return None


urllib.request.install_opener(urllib.request.build_opener(NoRedirect))


def http(query, body=None, headers=None, url=None):
    """One request. Returns status, decoded JSON and headers."""
    data = body.encode() if isinstance(body, str) else None if body is None else json.dumps(body).encode()
    request = urllib.request.Request((url or API) + '?' + urllib.parse.urlencode(query), data=data,
                                     headers={'Content-Type': 'application/json', **(headers or {})})
    try:
        with urllib.request.urlopen(request, timeout=120) as response:
            status, text, received = response.status, response.read().decode(), response.headers
    except urllib.error.HTTPError as error:
        status, text, received = error.code, error.read().decode(), error.headers
    try:
        return status, json.loads(text), received
    except ValueError:
        return status, {'not_json': text[:300]}, received


def call(action, query=None, body=None, **headers):
    """A request with the right key, but not built from the manifest."""
    status, answer, _ = http({'action': action, **(query or {})}, body, {'Authorization': f'Bearer {shop["key"]}', **headers})
    return status, answer


def fill(template, values):
    """Fills {{...}} like DoWaba does: empty values and empty groups are dropped."""
    if isinstance(template, dict):
        filled = {name: fill(child, values) for name, child in template.items()}
        return {name: value for name, value in filled.items() if value not in (None, '', {}, [])}
    placeholder = re.fullmatch(r'\{\{([\w.]+)\}\}', template)
    return values.get(placeholder[1]) if placeholder else template


def ask(slug, arguments=None, channel='', phone=''):
    """Calls a function exactly as the manifest describes it."""
    config = next(f for f in manifest['functions'] if f['slug'] == slug)['http_config']
    values = {'user.channel': channel, 'user.phone': phone, 'connection.credentials.token': shop['key'],
              **{f'arg.{name}': value for name, value in (arguments or {}).items()}}
    url = config['url_template'].replace('{{connection.base_url}}', manifest['connection']['base_url'])
    body = fill(config['body_template'], values) if config['method'] == 'POST' else None
    status, answer, headers = http(fill(config['query_template'], values), body,
                                   {'Authorization': f'Bearer {shop["key"]}', 'User-Agent': FROM_MANIFEST, **fill(config['headers'], values)}, url)
    check(f'{slug} answer is not stored in a cache', 'no-store' in headers.get('Cache-Control', ''), headers)
    return status, answer


def preview(customer, product=0):
    status, answer = ask('mgm_order_preview', {'items': [{'product_id': shop['products'][product], 'quantity': 1}], 'customer': customer})
    assert status == 200, answer
    return {'preview_id': answer['preview_id'], 'confirmed': True}


def buy(customer, product=0):
    """Orders one product and returns the order number."""
    status, order = ask('mgm_order_confirm', preview(customer, product))
    assert status == 200, order
    return order['data']['order_id']


def while_table_is_missing(table, slug, *arguments):
    """The answer of a function while the database has an error."""
    inside('rename_table', table, 'dwb_away')
    try:
        return ask(slug, *arguments)
    finally:
        inside('rename_table', 'dwb_away', table)


shop = inside('prepare')
print(f'{SHOP}: Magento {shop["version"]}, PHP {shop["php"]}')
STARTED = docker('exec', CONTAINER, 'date', '-u', '+%Y-%m-%dT%H:%M:%SZ').stdout.strip()

# ---------------------------------------------------------------- manifest
status, manifest, _ = http({}, url=f'{SHOP}/dowaba_ai/manifest')
check('manifest answers with 10 functions', status == 200 and len(manifest['functions']) == 10, manifest)
check('manifest version is the package version', manifest['plugin_version'] == VERSION, manifest['plugin_version'])

# ---------------------------------------------------------------- functions without personal data
one, two = shop['products']
status, answer = ask('mgm_product_search', {'query': 'Dowatest', 'limit': 5})
check('product search', status == 200 and {p['product_id'] for p in answer['data']} == {one, two}, answer)
status, answer = ask('mgm_product_detail', {'product_id': one})
check('product detail', status == 200 and answer['data']['price'] == 100, answer)
status, answer = ask('mgm_stock_check', {'product_id': one})
check('stock check', status == 200, answer)
status, answer = ask('mgm_category_list')
check('category list', status == 200, answer)
config = next(f for f in manifest['functions'] if f['slug'] == 'mgm_product_compare')
check('compare', ask('mgm_product_compare', {name: f'{one},{two}' for name in config['parameters']['properties']})[0] == 200)

# ---------------------------------------------------------------- order status: number and e-mail together
SHOPPER = {'name': 'Zeynep Kurt', 'phone': '0538 777 88 99', 'email': 'zeynep@dwb-test.example', 'address': 'Test 5', 'city': 'Ankara'}
number = buy(SHOPPER)
status, answer = ask('mgm_order_status', {'order_id': number, 'email': 'Zeynep@DWB-test.example'})
check('order status with number and e-mail', status == 200 and answer['data']['order_id'] == number, answer)
wrong = ask('mgm_order_status', {'order_id': number, 'email': 'ayse@dwb-test.example'})
unknown = ask('mgm_order_status', {'order_id': '999999999', 'email': SHOPPER['email']})
check('wrong e-mail', wrong[0] == 404, wrong)
check('wrong e-mail and unknown number look the same', wrong == unknown, (wrong, unknown))
check('number alone', ask('mgm_order_status', {'order_id': number})[0] == 400)
check('e-mail alone', ask('mgm_order_status', {'email': SHOPPER['email']})[0] == 400)
check('number and e-mail in the address', call('order', {'id': number, 'email': SHOPPER['email']})[0] == 400)
check('number and e-mail as a form', call('order', body=urllib.parse.urlencode({'id': number, 'email': SHOPPER['email']}),
                                        **{'Content-Type': 'application/x-www-form-urlencoded'})[0] == 200)
entity = inside('entity_id', number)
inside('change_order', number, {'increment_id': 'SHOP-' + number})
check('internal ID is not an order number', ask('mgm_order_status', {'order_id': entity, 'email': SHOPPER['email']})[0] == 404)
check('order number with a prefix', ask('mgm_order_status', {'order_id': 'SHOP-' + number, 'email': SHOPPER['email']})[0] == 200)
inside('change_order', 'SHOP-' + number, {'increment_id': number})
check('customer of a new order in the address', call('order_preview', {'items[0][product_id]': one, 'customer[phone]': '0538 777 88 99'})[0] == 400)
check('lists instead of text', call('order', body={'id': [number], 'email': [SHOPPER['email']]})[0] == 400)

# An order without an e-mail address gets one that nobody can guess. It does not open the order either.
silent = buy({**SHOPPER, 'email': ''})
invented = inside('order_email', silent)
check('invented e-mail address', re.fullmatch(r'chat-[0-9a-f]{12}@no-email\.invalid', invented), invented)
check('invented e-mail address opens nothing', ask('mgm_order_status', {'order_id': silent, 'email': invented})[0] == 404)
inside('change_order', silent, {'customer_email': '-'})  # imported order
check('placeholder instead of an e-mail address opens nothing', ask('mgm_order_status', {'order_id': silent, 'email': '-'})[0] == 404)
inside('change_order', silent, {'customer_email': 'guest@dowaba.local'})
check('e-mail address of version 0.1.1 opens nothing', ask('mgm_order_status', {'order_id': silent, 'email': 'guest@dowaba.local'})[0] == 404)

# Two stores of one Magento can give the same number.
second = buy({**SHOPPER, 'email': 'deniz@dwb-test.example'}, product=1)
inside('change_order', second, {'increment_id': number, 'store_id': shop['second_store']})
first_total, second_total = (ask('mgm_order_status', {'order_id': number, 'email': f'{name}@dwb-test.example'}) for name in ('zeynep', 'deniz'))
check('same number in two stores', first_total[0] == second_total[0] == 200 and first_total[1]['data']['total'] < second_total[1]['data']['total'],
      (first_total, second_total))

# ---------------------------------------------------------------- who writes now?
order_of_ayse = buy({**SHOPPER, 'email': 'ayse@dwb-test.example'})
inside('change_order', order_of_ayse, {'customer_id': shop['ayse'], 'customer_is_guest': 0})
AYSE = '905321112233'
status, answer = ask('mgm_customer_lookup', {'reason': 'greeting'}, 'whatsapp', AYSE)
check('customer on WhatsApp', status == 200 and answer['data']['first_name'] == 'Ayşe'
      and [o['order_id'] for o in answer['data']['recent_orders']] == [order_of_ayse], answer)
check('only the needed fields', status == 200 and set(answer['data']) == {'first_name', 'customer_since', 'recent_orders'}, answer)
check('no e-mail address and no number in the answer', not re.search(r'@|532|Yılmaz', json.dumps(answer, ensure_ascii=False)), answer)
status, answer = ask('mgm_customer_lookup', {}, 'whatsapp', '+' + AYSE)
check('number with a plus sign', status == 200, answer)

for channel in ['', 'instagram', 'messenger', 'telegram', 'web', 'mail', 'voice', 'WhatsApp ', 'sms']:
    for slug in ['mgm_customer_lookup', 'mgm_cart_recover']:
        status, answer = ask(slug, {}, channel, AYSE)
        check(f'{slug} in channel "{channel}"', status == 403 and answer['error'] == 'identity_not_verified' and 'data' not in answer, answer)

TYPED = {'phone': '05321112233', 'email': 'ayse@dwb-test.example', 'customer_id': shop['ayse']}
PROVEN = {'identity_channel': 'whatsapp', 'identity_phone': AYSE}
for action in ['customer_lookup', 'cart_recover']:
    for name, query, body in [
        ('typed fields in the body', {}, TYPED),
        ('typed fields in the address', TYPED, None),
        ('identity in the address', PROVEN, None),
        ('identity in the address of a POST', PROVEN, {'reason': 'x'}),
        ('channel without a number', {}, {'identity_channel': 'whatsapp', **TYPED}),
        ('number without a channel', {}, {'identity_phone': AYSE}),
        ('short number', {}, {'identity_channel': 'whatsapp', 'identity_phone': '2112233'}),
        ('list as a number', {}, {'identity_channel': 'whatsapp', 'identity_phone': [AYSE]}),
        ('list as a channel', {}, {'identity_channel': ['whatsapp'], 'identity_phone': AYSE}),
    ]:
        status, answer = call(action, query, body)
        check(f'{action}: {name}', status == 403 and 'data' not in answer, (status, answer))

status, answer = ask('mgm_customer_lookup', {}, 'whatsapp', '905332223344')
check('own address of Ali', status == 200 and answer['data']['first_name'] == 'Ali', answer)
for name, phone in {
    'person who received a gift from Ali': '905343334455',
    'one number in two accounts': '905354445566',
    'one short number in two accounts': '43151234',
    'closed account': '905365556677',
    'account of the other website': '905376667788',
    'unknown number': '905300000000',
    'same last digits, other country': '15321112233',
}.items():
    status, answer = ask('mgm_customer_lookup', {}, 'whatsapp', phone)
    check(name, status == 404 and answer['error'] == 'customer_not_found', answer)
check('German number with the same last digits', ask('mgm_customer_lookup', {}, 'whatsapp', '495321112233')[1]['data']['first_name'] == 'Greta')

inside('settings', {'customer/account_share/scope': 0})  # accounts are shared by all websites
status, answer = ask('mgm_customer_lookup', {}, 'whatsapp', '905376667788')
check('shared accounts: other website', status == 200 and answer['data']['first_name'] == 'Mert', answer)
inside('settings', {'customer/account_share/scope': 1})

# ---------------------------------------------------------------- saved cart
status, answer = ask('mgm_cart_recover', {}, 'whatsapp', AYSE)
check('saved cart', status == 200 and answer['data']['items'] == [{'product_id': two, 'name': 'Dowatest DWB-TWO', 'quantity': 3}], answer)
check('link of the saved cart opens the sign-in page', status == 200 and answer['data']['recover_link'] == f'{SHOP}/customer/account/login/', answer)
status, answer = ask('mgm_cart_recover', {}, 'whatsapp', '905332223344')
check('customer without a cart', status == 404 and answer['error'] == 'no_saved_cart', answer)

# ---------------------------------------------------------------- an error must not show or log the number
status, answer = while_table_is_missing('customer_address_entity', 'mgm_customer_lookup', {}, 'whatsapp', AYSE)
check('error answer has no details', status == 500 and set(answer) == {'error'}, answer)
status, answer = while_table_is_missing('sales_order_address', 'mgm_order_confirm', preview(SHOPPER))
check('error of an order has no details', status == 500 and answer['detail'] == 'technical error', answer)

# ---------------------------------------------------------------- nothing personal in the logs
access = docker('logs', '--since', STARTED, CONTAINER)
lines = [line for line in (access.stdout + access.stderr).splitlines() if FROM_MANIFEST in line]
files = docker('exec', CONTAINER, 'sh', '-c', 'cat var/log/*.log').stdout
check('access log was read', len(lines) > 50, len(lines))
check('errors were logged', all(text in files for text in ['Dowaba dispatch customer_lookup failed', 'Dowaba order create failed']), files[-500:])
# The last seven digits, however they are written. A database error shows them as 1[^0-9]*1[^0-9]*1...
numbers = [r'(?:%20|\[\^0-9\]\*|[ +()-])*'.join(number) for number in ['1112233', '2223344', '3334455', '4445566', '5556677', '6667788', '7778899']]
personal = re.compile('|'.join(['dwb-test', 'no-email', 'Zeynep', shop['key'][4:], *numbers]), re.I)
for name, text in {'access log': '\n'.join(lines), 'log files': files, 'audit table': json.dumps(inside('audit'))}.items():
    check(f'nothing personal in the {name}', not personal.search(text), personal.findall(text)[:3])

# ---------------------------------------------------------------- key: only in a header
QUERY = {'action': 'products', 'q': 'Dowatest'}
check('key as Bearer', http(QUERY, headers={'Authorization': f'Bearer {shop["key"]}'})[0] == 200)
check('key as X-Dowaba-Key', http(QUERY, headers={'X-Dowaba-Key': shop['key']})[0] == 200)
check('server that keeps only its own Authorization', http(QUERY, headers={'Authorization': 'Basic abc', 'X-Dowaba-Key': shop['key']})[0] == 200)
check('no key', http(QUERY)[0] == 401)
check('wrong key', http(QUERY, headers={'X-Dowaba-Key': 'mgm_' + '0' * 64})[0] == 401)
for name in ['token', 'api_key', 'X-Dowaba-Key', 'x_dowaba_key']:
    check(f'key in the address as {name}', http({**QUERY, name: shop['key']})[0] == 401)

helper.stdin.close()
print(f'{passed} passed, {len(failed)} failed')
sys.exit(1 if failed else 0)
