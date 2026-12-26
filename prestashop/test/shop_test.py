#!/usr/bin/env python3
"""Tests the module in a real PrestaShop, the same way DoWaba uses it: over HTTP with an API key.

    python3 test/shop_test.py http://localhost:8091 dwb-ps-82

First argument: shop address. Second argument: name of its Docker container (for test data).
Start the shops with docker/docker-compose.yml. Only for test shops: orders and customers are created.
"""
import json
import re
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

SHOP, CONTAINER = sys.argv[1].rstrip('/'), sys.argv[2]
FUNCTIONS = ['psm_product_search', 'psm_product_detail', 'psm_product_compare', 'psm_stock_check', 'psm_category_list',
             'psm_order_status', 'psm_customer_lookup', 'psm_cart_recover', 'psm_order_preview', 'psm_order_confirm']
PRIVATE = FUNCTIONS[5:]  # personal data must travel in the body, not in the address
passed, failed = 0, []


def check(name, condition, detail=''):
    global passed
    if condition:
        passed += 1
    else:
        failed.append(name)
        print(f'  FAIL {name}: {str(detail)[:400]}', flush=True)


subprocess.run(['docker', 'cp', str(Path(__file__).parent / 'shop.php'), f'{CONTAINER}:/tmp/shop.php'], check=True, capture_output=True, timeout=120)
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


def http(url, body=None, headers=None):
    data = None if body is None else json.dumps(body).encode()
    request = urllib.request.Request(url, data=data, headers={'Content-Type': 'application/json', **(headers or {})})
    try:
        with urllib.request.urlopen(request, timeout=120) as response:
            return response.status, response.read().decode(), response.headers
    except urllib.error.HTTPError as error:
        return error.code, error.read().decode(), error.headers


def call(action, query=None, body=None, key=None):
    """Calls the API. Returns HTTP status and decoded JSON."""
    params = {'fc': 'module', 'module': 'dowaba_ai', 'controller': 'api', 'action': action, **(query or {})}
    status, text, _ = http(f'{SHOP}/index.php?{urllib.parse.urlencode(params, doseq=True)}', body,
                           {'Authorization': f'Bearer {key or shop["key"]}'})
    try:
        return status, json.loads(text)
    except ValueError:
        return status, {'not_json': text[:300]}


def fill(template, values):
    """Fills {{...}} like DoWaba does: empty values and empty groups are dropped."""
    if isinstance(template, dict):
        filled = {name: fill(child, values) for name, child in template.items()}
        return {name: value for name, value in filled.items() if value not in (None, '', {}, [])}
    placeholder = re.fullmatch(r'\{\{([\w.]+)\}\}', template)
    return values.get(placeholder[1]) if placeholder else template


def ask(slug, arguments, user):
    """Calls a function exactly as the manifest describes it. Returns HTTP status, JSON and the address."""
    config = next(f for f in manifest['functions'] if f['slug'] == slug)['http_config']
    values = {**{f'arg.{k}': v for k, v in arguments.items()}, **{f'user.{k}': v for k, v in user.items()}}
    url = manifest['connection']['base_url'] + '?' + urllib.parse.urlencode(fill(config['query_template'], values), doseq=True)
    body = (fill(config['body_template'], values) or []) if config['method'] == 'POST' else None
    status, text, _ = http(url, body, {'Authorization': f'Bearer {shop["key"]}'})
    return status, json.loads(text), url


def whatsapp(phone):
    """Identity in the address: shops that connected with version 0.2.9 or older still send it this way."""
    return {'identity_channel': 'whatsapp', 'identity_phone': phone}


shop = inside('prepare')
print(f'{SHOP}: PrestaShop {shop["version"]}, PHP {shop["php"]}, {shop["country"]}/{shop["lang"]}')
SAMPLE = {'IT': ('20121', '+393331234567'), 'ES': ('28013', '+34612345678'), 'FR': ('75002', '+33612345678'), 'US': ('33133', '+13055550123')}
POSTCODE, PHONE = SAMPLE[shop['country']]
DIGITS = PHONE.lstrip('+')
customer = {'name': 'Zoé Müller 3', 'phone': PHONE, 'email': 'zoe@example.com', 'address': 'Via Roma 12', 'postcode': POSTCODE,
            'city': 'Testville', 'state': shop['state'], 'identity_number': '12345678Z' if shop['dni'] else ''}

# ---------------------------------------------------------------- manifest
MANIFEST = f'{SHOP}/index.php?fc=module&module=dowaba_ai&controller=manifest'
status, text, headers = http(MANIFEST, headers={'X-Forwarded-Host': 'evil.example'})
check('manifest ignores forged host headers', 'evil.example' not in text + str(headers), headers)
status, text, headers = http(MANIFEST)
manifest = json.loads(text)
check('manifest status and type', status == 200 and 'json' in headers['Content-Type'], status)
check('manifest is not cached', 'no-store' in headers['Cache-Control'], headers['Cache-Control'])
check('manifest has the 10 functions', [f['slug'] for f in manifest['functions']] == FUNCTIONS)
check('manifest base url is the shop', manifest['connection']['base_url'] == shop['root'] + 'index.php', manifest['connection'])
check('manifest version', manifest['plugin_version'] == '0.3.0', manifest['plugin_version'])
check('manifest name keeps its format', manifest['name'].startswith('PrestaShop — '))


def schema_errors(schema, path):
    """The rules DoWaba checks at the import: arrays need items, objects need properties."""
    if schema.get('type') == 'array':
        return schema_errors(schema['items'], path + '[]') if schema.get('items') else [path + ' has no items']
    if schema.get('type') == 'object':
        if not schema.get('properties'):
            return [path + ' has no properties']
        unknown = set(schema.get('required', [])) - set(schema['properties'])
        errors = [f'{path} requires unknown {unknown}'] if unknown else []
        for name, child in schema['properties'].items():
            errors += schema_errors(child, f'{path}.{name}')
        return errors
    return [] if schema.get('type') in ('string', 'integer', 'boolean', 'number') else [path + ' has no type']


for function in manifest['functions']:
    slug = function['slug']
    check(f'{slug} schema', schema_errors(function['parameters'], slug) == [], schema_errors(function['parameters'], slug))
    templates = json.dumps(function['http_config'])
    unknown = [a for a in re.findall(r'\{\{arg\.(\w+)\}\}', templates) if a not in function['parameters']['properties']]
    check(f'{slug} templates use known arguments', not unknown, unknown)
    check(f'{slug} text is short', 20 < len(function['description']) < 400, function['description'])
    config = function['http_config']
    if slug in PRIVATE:
        address = config['url_template'] + json.dumps(config['query_template'])
        check(f'{slug} keeps personal data out of the address', config['method'] == 'POST' and 'user.' not in address and 'arg.' not in address, config)
    else:
        check(f'{slug} gets no personal data', config['method'] == 'GET' and 'user.' not in templates, config)

# ---------------------------------------------------------------- key, switches, IP
check('no key is refused', http(f'{SHOP}/index.php?fc=module&module=dowaba_ai&controller=api&action=categories')[0] == 401)
check('wrong key is refused', call('categories', key='psm_' + '0' * 64)[0] == 401)
check('unknown action', call('drop_tables')[0] == 400)
check('unknown action without key', call('drop_tables', key='psm_' + '0' * 64)[0] == 401)
inside('config', 'DOWABA_AI_STATUS', 0)
before = inside('log')
answers = [call('categories')[0], call('drop_tables')[0], call('categories', key='psm_' + '0' * 64)[0]]
check('switched off', answers == [503, 503, 503], answers)
check('switched off: no line in the log', inside('log') == before, (before, inside('log')))
inside('config', 'DOWABA_AI_STATUS', 1)
inside('config', 'DOWABA_AI_SCOPE_READ', 0)
check('read switch', call('categories') [0] == 403)
inside('config', 'DOWABA_AI_SCOPE_READ', 1)
inside('config', 'DOWABA_AI_SCOPE_WRITE', 0)
status, data = call('order_preview', body={'items': [{'product_id': shop['simple'], 'quantity': 1}], 'customer': customer})
check('write switch', status == 403 and data['error'] == 'write_disabled' and 'link' in data['note'], data)
inside('config', 'DOWABA_AI_SCOPE_WRITE', 1)
for addresses, expected in [('203.0.113.9', 403), ('abc', 403), (' , ', 403), (f'abc, {inside("log")["ip"]}', 200), ('', 200)]:
    inside('config', 'DOWABA_AI_IP_WHITELIST', addresses)
    status, data = call('categories')
    check(f'IP list "{addresses}"', status == expected and data.get('error', 'ip_not_allowed') == 'ip_not_allowed', (status, data))

# ---------------------------------------------------------------- a stranger cannot fill the log
inside('log', 'age')
before = inside('log', 'fill', 29)
call('categories', key='psm_' + '0' * 64)
after = inside('log')
check('refused request 30 of this minute is logged', after['refused'] == before['refused'] + 1, (before, after))
answers = [call('categories', key='psm_' + '0' * 64)[0], call('drop_tables')[0]]
check('more refused requests get an answer but no line', answers == [401, 400] and inside('log') == after, (answers, after, inside('log')))
check('real requests are still logged', call('categories')[0] == 200 and inside('log')['all'] == after['all'] + 1, (after, inside('log')))
inside('log', 'age')
call('drop_tables')
check('a minute later refused requests are logged again', inside('log')['refused'] == after['refused'] + 1, (after, inside('log')))

# ---------------------------------------------------------------- catalog
status, data = call('products', {'q': 'dowatest', 'limit': 10})
ids = [row['product_id'] for row in data.get('data', [])]
check('search finds the product', status == 200 and shop['simple'] in ids, data)
check('search hides inactive and unlisted products', shop['hidden'] not in ids and shop['unlisted'] not in ids, ids)
row = next((r for r in data.get('data', []) if r['product_id'] == shop['simple']), {})
check('search row', row.get('stock') == 10 and row.get('url', '').startswith(shop['root']) and row.get('currency', shop['currency']) == shop['currency'], row)
check('prices are rounded', all(len(str(r['price']).split('.')[-1]) <= 2 for r in data['data']), data)
check('price contains tax', row.get('price', 0) >= 20, row)
check('search by SKU', [r['product_id'] for r in call('products', {'q': 'DWB-SIMPLE'})[1]['data']][:1] == [shop['simple']])
check('search without words', call('products')[0] == 400)
inside('config', 'PS_SEARCH_FUZZY', 0)  # otherwise PrestaShop returns a similar word
check('search without result explains', 'note' in call('products', {'q': 'xyzzyqwert'})[1])
status, data = call('categories')
check('categories', status == 200 and data['count'] == shop['categories'], data)
category = data['data'][0]
inside('visitors', category['category_id'], 0)
status, data = call('categories')
check('category for one customer group is hidden', status == 200 and data['count'] == shop['categories'] - 1 and category['category_id'] not in [c['category_id'] for c in data['data']], data)
check('children of a closed category are hidden', call('categories', {'parent_id': category['category_id']})[1]['count'] == 0)
inside('visitors', category['category_id'], 1)
children = call('categories', {'parent_id': category['category_id']})[1]
check('children of an open category', children['count'] > 0, children)
check('the hidden top category is no way in', call('categories', {'parent_id': 1})[1]['count'] == 0)
status, data = call('products', {'category_id': category['category_id'], 'limit': 3})
check('category search', status == 200 and 0 < data['count'] <= 3, data)
for state in ('restore', 'hide'):  # with the resized photos and without them
    inside('thumbnails', state)
    photo = next((r['cover'] for r in call('products', {'category_id': category['category_id'], 'limit': 3})[1]['data'] if r.get('cover')), '')
    try:
        opens = urllib.request.urlopen(photo, timeout=120).headers['Content-Type'].startswith('image/')
    except (ValueError, urllib.error.URLError):
        opens = False
    check(f'photo opens, resized photos: {state}', opens, photo)
inside('thumbnails', 'restore')
inside('config', 'PS_SEARCH_FUZZY', 1)
status, data = call('product', {'id': shop['with_variants']})
variants = {v['variant_id']: v for v in data.get('data', {}).get('variants', [])}
check('detail has all variants', status == 200 and sorted(variants) == sorted(shop['variants']), data)
check('variant stock', variants[shop['variants'][0]]['stock'] == 25 and variants[shop['variants'][1]]['in_stock'] is False, variants)
check('variant has a name', all(v['label'] for v in variants.values()), variants)
status, data = call('product', {'id': shop['simple']})
check('description is plain text', 'Zażółć "çığ" & 5 < 6' in json.dumps(data, ensure_ascii=False).replace('\\"', '"'), data)
for name in ('hidden', 'unlisted'):
    check(f'{name} product is not readable', call('product', {'id': shop[name]})[0] == 404 and call('stock', {'product_id': shop[name]})[0] == 404)
status, data = call('compare', {'ids[0]': shop['simple'], 'ids[1]': shop['with_variants']})
check('compare', status == 200 and len(data['data']['products']) == 2, data)
check('compare needs two', call('compare', {'ids': shop['simple']})[0] == 400)
status, data = call('stock', {'sku': 'DWB-SIMPLE'})
check('stock by SKU', status == 200 and data['data']['stock'] == 10, data)

# ---------------------------------------------------------------- a product is found where visitors find it
# The products that visitors do not find come first, so a limit that is applied too early loses the other ones.
kinds = [(f'Zq {n} dowasight', kind, 'open', '') for n, kind in enumerate(('none', 'none', 'catalog', 'catalog'))]
kinds += [('Zq 4 dowasight', 'both', 'closed', ''), ('Zq 5 dowasight', 'both', 'closed', '')]  # not for visitors
kinds += [('Zq 6 dowasight', 'search', 'open', ''), ('Zq 7 dowasight', 'both', 'open', ''), ('Zq 8 dowasight', 'search', 'open', ''), ('Zq 9 dowasight', 'none', 'open', '')]
# Eight better matches outside the category.
kinds += [(f'Dowaglow {n}', 'both', 'home', 'dowaglow') for n in range(8)] + [('Zq lamp', 'none', 'open', ''), ('Lamp', 'both', 'open', 'dowaglow')]
sight = inside('sight', kinds)
names = {number: name for name, number in sight['products'].items()}


def found(**query):
    return [names.get(row['product_id'], row['name']) for row in call('products', query)[1].get('data', [])]


def on_page(page, words=''):
    """The same products on a page of the shop, as a visitor sees it."""
    browser = urllib.request.build_opener()  # follows redirects
    answer = browser.open(f'{SHOP}/index.php?controller={page}', timeout=300)
    if words:  # the redirect to the readable address of the page drops the words
        answer = browser.open(f'{answer.url}{"&" if "?" in answer.url else "?"}s={words}', timeout=300)
    return sorted({names[int(n)] for n in re.findall(r'data-id-product="(\d+)"', answer.read().decode()) if int(n) in names})


in_search = ['Zq 6 dowasight', 'Zq 7 dowasight', 'Zq 8 dowasight']
in_category = ['Lamp', 'Zq 2 dowasight', 'Zq 3 dowasight', 'Zq 7 dowasight']
check('the search page of the shop', on_page('search', 'dowasight') == in_search, on_page('search', 'dowasight'))
check('the category page of the shop', on_page(f'category&id_category={sight["open"]}') == in_category, on_page(f'category&id_category={sight["open"]}'))
check('search shows what the search page shows', sorted(found(q='dowasight', limit=10)) == in_search, found(q='dowasight', limit=10))
check('short word shows the same', found(q='zq', limit=10) == in_search, found(q='zq', limit=10))
check('short word: the limit counts only what visitors find', found(q='zq', limit=1) == in_search[:1], found(q='zq', limit=1))
check('SKU: the same products', found(q='DWB-SIGHT', limit=2) == in_search[:2], found(q='DWB-SIGHT', limit=2))
check('category shows what the category page shows', sorted(found(category_id=sight['open'], limit=10)) == in_category, found(category_id=sight['open'], limit=10))
check('category: the limit counts only what visitors find', found(category_id=sight['open'], limit=1) == ['Lamp'], found(category_id=sight['open'], limit=1))
check('search in a category: better matches outside it do not hide the product', found(q='dowaglow', category_id=sight['open'], limit=1) == ['Lamp'], found(q='dowaglow', category_id=sight['open'], limit=1))
check('closed category shows nothing', found(category_id=sight['closed'], limit=10) == [], found(category_id=sight['closed'], limit=10))
check('closed category: no answer to a search either', found(q='dowaglow', category_id=sight['closed'], limit=10) == [], found(q='dowaglow', category_id=sight['closed'], limit=10))
inside('config', 'PS_GROUP_FEATURE_ACTIVE', 0)
check('a shop without customer groups has no closed category', found(category_id=sight['closed'], limit=2) == ['Dowaglow 7', 'Dowaglow 6'], found(category_id=sight['closed'], limit=2))
inside('config', 'PS_GROUP_FEATURE_ACTIVE', 1)
check('search for an HTML tag does not find every product', found(q='<a>', limit=10) == [], found(q='<a>', limit=10))
check('stock for a SKU that is only an HTML tag', call('stock', {'sku': '<a>'})[0] == 404)
for name, status in (('Zq 0 dowasight', 404), ('Zq 2 dowasight', 200), ('Zq 4 dowasight', 404), ('Zq 6 dowasight', 200)):
    check(f'{name} by its number', call('product', {'id': sight['products'][name]})[0] == status)
status, data = call('stock', {'sku': 'DWB-SIGHT'})
check('stock by a SKU that a hidden product also has', status == 200 and names[data['data']['product_id']] == 'Zq 2 dowasight', data)
inside('sight', [])

# ---------------------------------------------------------------- order summary
before = inside('count')
items = [{'product_id': shop['simple'], 'quantity': 2}]
preview = {'items': items, 'customer': customer}
status, data = call('order_preview', body=preview)
check('preview', status == 200 and data['preview_id'].startswith('prv_'), data)
summary = data.get('summary', {})
check('preview total adds up', abs(summary['products_total'] + summary['shipping'] - summary['total']) < 0.02, summary)
check('preview shows payment methods', any(p['id'] == 'ps_wirepayment' for p in summary['payment_methods']), summary)
after = inside('count')
check('preview leaves no cart, address or customer', all(before[t] == after[t] for t in ('orders', 'cart', 'address', 'customer')), (before, after))
status, missing = call('order_preview', body={'items': items, 'customer': {'name': 'Zoe Muller'}})
check('missing fields are named', status == 422 and {'phone', 'address', 'city'} <= set(missing.get('missing', [])), missing)
check('missing fields answer is short', len(json.dumps(missing)) < 500, len(json.dumps(missing)))
check('unknown country', call('order_preview', body={'items': items, 'customer': {**customer, 'country': 'ZZ'}})[1]['error'] == 'country_not_served')
status, data = call('order_preview', body={'items': items, 'customer': {**customer, 'postcode': 'ABC-1'}})
check('wrong postcode', status == 422 and data.get('field') == 'postcode', data)
status, data = call('order_preview', body={'items': [{'product_id': shop['with_variants'], 'quantity': 1}], 'customer': customer})
check('variant is asked', status == 409 and data['error'] == 'variant_required', data)
status, data = call('order_preview', body={'items': [{'product_id': shop['with_variants'], 'variant_id': shop['variants'][1], 'quantity': 1}], 'customer': customer})
check('sold out variant', status == 409, data)
status, data = call('order_preview', body={'items': [{'product_id': shop['simple'], 'quantity': 11}], 'customer': customer})
check('too much for the stock', status == 409 and data.get('available') == 10, data)
check('hidden product cannot be ordered', call('order_preview', body={'items': [{'product_id': shop['hidden'], 'quantity': 1}], 'customer': customer})[0] == 404)
inside('config', 'PS_PURCHASE_MINIMUM', 1000)
check('minimum amount', call('order_preview', body=preview)[1].get('error') == 'minimum_amount')
inside('config', 'PS_PURCHASE_MINIMUM', 0)

# ---------------------------------------------------------------- order
status, data = call('order_preview', body=preview)
preview_id, total = data['preview_id'], data['summary']['total']
check('needs a yes', call('order_confirm', body={'preview_id': preview_id, 'confirmed': False})[0] == 400)
check('strange preview id', call('order_confirm', body={'preview_id': "x' OR 1=1", 'confirmed': True})[0] == 400)
before = inside('count')['orders']
with ThreadPoolExecutor(4) as pool:  # the same answer four times at once
    answers = list(pool.map(lambda _: call('order_confirm', body={'preview_id': preview_id, 'confirmed': True, 'payment_method': 'ps_wirepayment'}), range(4)))
check('four confirmations create one order', inside('count')['orders'] == before + 1, answers)
created = [a for a in answers if a[0] == 200]
check('others wait or get the same order', created and all(a[0] in (200, 409) for a in answers) and len({a[1]['data']['reference'] for a in created}) == 1, answers)
status, data = call('order_confirm', body={'preview_id': preview_id, 'confirmed': True})
check('repeated confirmation returns the order', status == 200 and data['data'].get('already_created') is True, data)
reference = data['data']['reference']
order = inside('order', reference)
check('order total is the confirmed total', abs(order['total'] - total) < 0.01, (order, total))
check('order country and address', order['country'] == shop['country'] and order['postcode'] == POSTCODE and order['address'] == 'Via Roma 12', order)
check('order is not marked as paid', order['paid'] is False and order['module'] == 'ps_wirepayment', order)
check('order belongs to a guest', order['guest'] and order['email'] == 'zoe@example.com' and order['secure_key_ok'], order)
check('stock went down', inside('stock', shop['simple'], 0, 10)['quantity'] == 10)
row = inside('preview', preview_id)
check('preview keeps no personal data', row['state'] == 'done' and row['payload'] == '', row)
status, page, _ = http(data['data']['order_url'])
check('order page opens for the guest', status == 200 and reference in page, status)

status, data = call('order_preview', body={'items': [{'product_id': shop['with_variants'], 'variant_id': shop['variants'][0], 'quantity': 1}], 'customer': {**customer, 'email': ''}})
status, data = call('order_confirm', body={'preview_id': data['preview_id'], 'confirmed': True})
order = inside('order', data['data']['reference']) if status == 200 else {}
check('variant order without e-mail', status == 200 and int(order['lines'][0]['product_attribute_id']) == shop['variants'][0] and order['email'].endswith('.invalid'), data)

preview_id = call('order_preview', body=preview)[1]['preview_id']
inside('price', shop['simple'], 30)
before = inside('count')['orders']
status, data = call('order_confirm', body={'preview_id': preview_id, 'confirmed': True})
check('changed price is asked again', status == 409 and data['error'] == 'total_changed' and data['new_total'] > total and inside('count')['orders'] == before, data)
check('new preview works', call('order_confirm', body={'preview_id': data['preview_id'], 'confirmed': True})[0] == 200)
inside('price', shop['simple'], 20)
inside('stock', shop['simple'], 0, 10)
preview_id = call('order_preview', body=preview)[1]['preview_id']
inside('expire', preview_id)
check('expired preview', call('order_confirm', body={'preview_id': preview_id, 'confirmed': True})[0] == 410)

# The shop owner changes the shop between the summary and the yes.
for name, change, undo, expected in [
    ('switched off', ('product', shop['simple'], 'active', 0), ('product', shop['simple'], 'active', 1), (404, 'product_not_found')),
    ('hidden', ('product', shop['simple'], 'visibility', 'none'), ('product', shop['simple'], 'visibility', 'both'), (404, 'product_not_found')),
    ('not for orders', ('product', shop['simple'], 'available_for_order', 0), ('product', shop['simple'], 'available_for_order', 1), (409, 'not_available')),
    ('only for another customer group', ('visitors', 0, 0), ('visitors', 0, 1), (404, 'product_not_found')),
    ('in catalogue mode', ('config', 'PS_CATALOG_MODE', 1), ('config', 'PS_CATALOG_MODE', 0), (409, 'not_available')),
    ('sold out', ('stock', shop['simple'], 0, 1), ('stock', shop['simple'], 0, 10), (409, 'insufficient_stock')),
    ('sold in variants', ('variant', shop['simple'], 1), ('variant', shop['simple'], 0), (409, 'product_changed')),
]:
    status, data = call('order_preview', body=preview)
    check(f'preview before the product is {name}', status == 200, data)
    before = inside('count')
    inside(*change)
    status, answer = call('order_confirm', body={'preview_id': data.get('preview_id'), 'confirmed': True})
    after = inside('count')
    inside(*undo)
    check(f'no order when the product is {name}', (status, answer.get('error')) == expected, (status, answer))
    check(f'nothing stays when the product is {name}', all(before[t] == after[t] for t in ('orders', 'cart', 'address', 'customer')) and inside('preview', data.get('preview_id')) == [], (before, after))

states = inside('preview_states')
check('a yes in the last second has time for the order', states['claimed'] and states['second_claim'] is None and 590 <= states['seconds_left'] <= 600, states)
check('clean-up keeps only rows that are needed', [states[k] for k in ('slow_order_kept', 'crashed_order_kept', 'unanswered_kept', 'done_kept', 'old_done_kept')] == [True, False, False, True, False], states)

status, data = call('order_preview', body=preview)
inside('stuck', data['preview_id'])
status, data = call('order_confirm', body={'preview_id': data['preview_id'], 'confirmed': True})
check('an order that stopped half way is not started again', status == 409 and data['error'] == 'order_unclear', (status, data))

# ---------------------------------------------------------------- unexpected errors: useful log, no customer data
inside('clear_log')
inside('break', 'preview_table', 1)
status, data = call('order_preview', body=preview)
inside('break', 'preview_table', 0)
check('database error', status == 500 and data['error'] == 'shop_error' and set(data) == {'error', 'note'}, data)
check('shop log names error and place', re.fullmatch(r'DoWaba AI psm_order_preview: \w+Exception \(\w+\.php:\d+\)', inside('shop_log')[-1]), inside('shop_log'))
status, data = call('order_preview', body=preview)
inside('break', 'module', 1)
status, data = call('order_confirm', body={'preview_id': data['preview_id'], 'confirmed': True})
inside('break', 'module', 0)
check('order survives a crash of another module', status == 200 and data['data']['reference'], data)
logs = inside('hook_log') or inside('shop_log')
check('shop log names the crash', re.match(r'DoWaba AI order: Error \(dwbcrash\.php:\d+\)$|Hook actionValidateOrder of module dwbcrash failed', logs[-1]), logs)
check('shop log has no customer data', not re.search('example.com|Via Roma|INSERT', ' '.join(inside('shop_log'))), inside('shop_log'))
inside('stock', shop['simple'], 0, 10)


def manifest_until(expected):
    """PHP keeps compiled files for some seconds, so a changed file does not count at once."""
    for _ in range(30):
        answer = http(MANIFEST)
        if answer[0] == expected:
            break
        time.sleep(2)
    return answer


inside('break', 'manifest', 1)
status, text, headers = manifest_until(500)
inside('break', 'manifest', 0)
check('manifest error is JSON', status == 500 and 'json' in headers['Content-Type'] and json.loads(text)['error'] == 'shop_error' and 'secret detail' not in text, (status, text))
check('manifest error is in the shop log', re.fullmatch(r'DoWaba AI manifest: RuntimeException \(StoreUrl\.php:\d+\)', inside('shop_log')[-1]), inside('shop_log'))
status, text, _ = manifest_until(200)
check('manifest works again', status == 200 and json.loads(text) == manifest, status)

# ---------------------------------------------------------------- who may read what
check('order with e-mail', call('order', {'reference': reference, 'email': 'ZOE@example.com'})[1]['data']['reference'] == reference)
check('order with wrong e-mail', call('order', {'reference': reference, 'email': 'other@example.com'})[0] == 404)
check('order without proof', call('order', {'reference': reference})[0] in (400, 403, 404))
check('order from the WhatsApp number', call('order', {'reference': reference, **whatsapp(DIGITS)})[0] == 200)
number = inside('order', reference)['id']  # counts up, so everybody can guess it
for arguments, expected in [
    ({'reference': number, 'email': 'zoe@example.com'}, 404),
    ({'reference': f'#{number}', 'email': 'zoe@example.com'}, 404),
    ({'id': number, 'email': 'zoe@example.com'}, 404),  # connections of version 0.2.9 ask like this
    ({'reference': number, **whatsapp(DIGITS)}, 200),
    ({'reference': number, **whatsapp('4915112345678')}, 404),
    ({'reference': number, 'email': 'zoe@example.com', **whatsapp('4915112345678')}, 404),
    ({'reference': number, 'identity_channel': 'widget', 'identity_phone': DIGITS}, 404),
    ({'reference': 0, **whatsapp(DIGITS)}, 400),
    ({'reference': '9' * 30, **whatsapp(DIGITS)}, 404),
]:
    status, data = call('order', arguments)
    check(f'order number: {arguments}', status == expected and (status != 200 or data['data']['reference'] == reference), (status, data))
counted = str(700000000 + number)  # a shop that replaced the 9 letters by running numbers
inside('reference', reference, counted)
check('running number and e-mail are not enough', call('order', {'reference': counted, 'email': 'zoe@example.com'})[0] == 404)
check('running number and the WhatsApp number', call('order', {'reference': counted, **whatsapp(DIGITS)})[0] == 200)
inside('reference', counted, reference)
check('typed number on the website is no proof', call('order', {'reference': reference, 'identity_channel': 'widget', 'identity_phone': DIGITS})[0] != 200)
for user, arguments, expected in [
    ({'channel': 'instagram'}, {'reference': reference, 'email': 'zoe@example.com'}, 200),
    ({'channel': 'instagram'}, {'reference': reference, 'email': 'other@example.com'}, 404),
    ({'channel': 'whatsapp', 'phone': DIGITS}, {'reference': reference}, 200),
    ({'channel': 'whatsapp', 'phone': DIGITS}, {'reference': str(number)}, 200),
    ({'channel': 'instagram'}, {'reference': str(number), 'email': 'zoe@example.com'}, 404),
    ({'channel': 'whatsapp', 'phone': '4915112345678'}, {'reference': reference}, 404),
    ({'channel': 'widget', 'phone': DIGITS}, {'reference': reference}, None),
    ({}, {'reference': reference}, None),
    ({}, {}, 400),
]:
    status, data, url = ask('psm_order_status', arguments, user)
    check(f'manifest call: order, {user} {arguments}', status == expected or (expected is None and status in (400, 403, 404)), (status, data))
    check('order data is not in the address', not any(value in url for value in (reference, 'example.com', DIGITS)), url)
account = inside('account', 'maria@example.com', '+39 02 5551234' if shop['country'] == 'IT' else PHONE[:-2] + '99')['id']
owner = '39025551234' if shop['country'] == 'IT' else DIGITS[:-2] + '99'
check('customer lookup needs WhatsApp', call('customer_lookup')[0] == 403 and call('customer_lookup', {'phone': owner, 'email': 'maria@example.com'})[0] == 403)
status, data = call('customer_lookup', whatsapp(owner))
check('customer lookup', status == 200 and 'Maria' in json.dumps(data) and 'maria@example.com' not in json.dumps(data), data)
check('unknown number', call('customer_lookup', whatsapp('4915112345678'))[0] == 404)
status, data, url = ask('psm_customer_lookup', {'reason': 'greeting'}, {'channel': 'whatsapp', 'phone': owner})
check('manifest call: customer lookup', status == 200 and 'Maria' in json.dumps(data) and owner not in url, (status, data, url))
for user in ({}, {'channel': 'instagram', 'phone': owner}):
    status, data, url = ask('psm_customer_lookup', {'identity': {'channel': 'whatsapp', 'phone': owner}}, user)
    check(f'manifest call: customer lookup refused for {user}', status == 403 and data['error'] == 'identity_not_verified', (status, data))
check('identity in the body wins', call('customer_lookup', whatsapp(owner), body={'identity': {'channel': 'instagram', 'phone': owner}})[0] == 403)
since = str(int(time.time()))
status, data = call('customer_lookup', body={'identity': {'channel': 'whatsapp', 'phone': [owner]}})
log = subprocess.run(['docker', 'logs', '--since', since, CONTAINER], capture_output=True, text=True, timeout=120)
check('a list is no number', status == 403 and data.get('error') == 'identity_not_verified' and 'Array to string' not in log.stdout + log.stderr, (status, data))
inside('open_cart', account, shop['simple'])
status, data = call('cart_recover', whatsapp(owner))
check('open cart', status == 200 and data['data'] and 'DWB-SIMPLE' in json.dumps(data), data)
status, data, url = ask('psm_cart_recover', {}, {'channel': 'whatsapp', 'phone': owner})
check('manifest call: open cart', status == 200 and 'DWB-SIMPLE' in json.dumps(data) and owner not in url, (status, data, url))
check('manifest call: open cart needs WhatsApp', ask('psm_cart_recover', {}, {'channel': 'messenger', 'phone': owner})[0] == 403)
check('open cart needs WhatsApp', call('cart_recover', {'email': 'maria@example.com'})[0] == 403)
status, data = call('order_preview', body={**preview, 'customer': {**customer, 'email': 'maria@example.com'}})
status, data = call('order_confirm', body={'preview_id': data['preview_id'], 'confirmed': True})
order = inside('order', data['data']['reference'])
check('typed e-mail does not open an account', status == 200 and order['customer'] != account and order['guest'], order)
status, data = call('order_preview', body={**preview, 'identity': {'channel': 'whatsapp', 'phone': owner}})
status, data = call('order_confirm', body={'preview_id': data['preview_id'], 'confirmed': True})
order = inside('order', data['data']['reference'])
check('WhatsApp customer orders with the account', status == 200 and order['customer'] == account, order)

# Maria sent a gift to Luca and once typed her own name in another way.
gift, second = owner[:-2] + '55', owner[:-2] + '66'
inside('address', account, 'Luca', 'Bianchi', '+' + gift)
inside('address', account, 'MARIA', ' rossi', '+' + second)
for action, secret in (('customer_lookup', 'Maria'), ('cart_recover', 'DWB-SIMPLE')):
    status, data = call(action, whatsapp(second))
    check(f'{action}: own second address', status == 200 and secret in json.dumps(data), (status, data))
    status, data = call(action, whatsapp(gift))  # 404, or Luca's own guest order when this test runs again
    check(f'{action}: phone of a gift address does not open the account', secret not in json.dumps(data), (status, data))
status, data = call('order_preview', body={'items': items, 'customer': {**customer, 'name': 'Luca Bianchi', 'phone': ''}, 'identity': {'channel': 'whatsapp', 'phone': gift}})
status, data = call('order_confirm', body={'preview_id': data['preview_id'], 'confirmed': True})
order = inside('order', data['data']['reference'])
check('order from a gift number is a guest order', status == 200 and order['customer'] != account and order['guest'], order)
check('the person sees the own parcel', call('order', {'reference': order['id'], **whatsapp(gift)})[0] == 200)

# Italy: the landline 0331 1234567 and the mobile phone 331 1234567 belong to two people.
inside('account', 'landline@example.com', '0331 1234567', 'IT')
check('Italian landline', call('customer_lookup', whatsapp('3903311234567'))[0] == 200)
status, data = call('customer_lookup', whatsapp('393311234567'))
check('Italian mobile phone without the zero is another person', status == 404, (status, data))
# One number, typed in two accounts in two ways: the order goes to none of them.
inside('stock', shop['simple'], 0, 10)  # the orders above took it
for case, number, first, second, country in [('short number', '43151234', '+43 1 51234', '01 51234', 'AT'),
                                             ('no-break spaces', '436641234567', '+43 664 1234567', '0664\u00a01234\u00a0567', 'AT'),
                                             ('address without a country', '436645550000', '0664 5550000', '+43 664 5550000', '')]:
    accounts = [inside('account', f'0-{number}@example.com', first, 'AT')['id'], inside('account', f'1-{number}@example.com', second, country)['id']]
    status, data = call('order_preview', body={**preview, 'identity': {'channel': 'whatsapp', 'phone': number}})
    status, data = call('order_confirm', body={'preview_id': data['preview_id'], 'confirmed': True})
    order = inside('order', data['data']['reference'])
    check(f'two accounts with one number, {case}', status == 200 and order['customer'] not in accounts and order['guest'], (order, accounts))
# 200 addresses with the same last digits stand between two accounts with one number.
inside('account', 'crowd1@example.com', '+43 664 6007080', 'AT')
inside('crowd', inside('account', 'crowd2@example.com', '+99 6007080', 'AT')['id'], '+99 6007080')
inside('account', 'crowd3@example.com', '+43 664 6007080', 'AT')
status, data = call('customer_lookup', whatsapp('436646007080'))
check('too many addresses with the same last digits: nobody is chosen', status == 404, (status, data))

# ---------------------------------------------------------------- update from 0.2.9
data = inside('upgrade')
check('update script', data['done'] and {'state', 'id_order'} <= set(data['columns']) and data['key_kept'], data)
check('update replaces old IPs', '178.105.68.170' not in data['ips'] and '116.202.235.124' in data['ips'] and '203.0.113.9' in data['ips'], data)
check('API works after the update', call('categories')[0] == 200)

# ---------------------------------------------------------------- uninstall leaves nothing behind
data = inside('uninstall')
check('uninstall removes settings, menu entry and tables', data == {'done': True, 'settings': 0, 'menu': 0, 'tables': 0}, data)
data = inside('install')
check('module can be installed again', data == {'done': True, 'settings': 12, 'menu': 1, 'tables': 2}, data)

helper.stdin.close()
print(f'{SHOP}: {passed} passed, {len(failed)} failed')
sys.exit(1 if failed else 0)
