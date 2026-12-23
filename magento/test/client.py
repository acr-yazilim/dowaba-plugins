"""Talks to a test shop like DoWaba does: over HTTP with an API key. Used by shop_test.py and product_test.py.

First argument of the tests: shop address. Second argument: name of its Docker container (for test data and logs).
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


def ask_status(query):
    return http(query, headers={'X-Dowaba-Key': shop['key']})[0]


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


def summary(customer, items=None):
    """Answer of mgm_order_preview. Without items: one piece of the first product."""
    items = items or {shop['products'][0]: 1}
    return ask('mgm_order_preview', {'items': [{'product_id': i, 'quantity': q} for i, q in items.items()], 'customer': customer})


def preview(customer, product=0):
    status, answer = summary(customer, {shop['products'][product]: 1})
    assert status == 200, answer
    return {'preview_id': answer.get('preview_id'), 'confirmed': True}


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


def finish():
    """Prints the result. The exit code is 1 if a check failed."""
    helper.stdin.close()
    print(f'{passed} passed, {len(failed)} failed')
    sys.exit(1 if failed else 0)


shop = inside('prepare')
print(f'{SHOP}: Magento {shop["version"]}, PHP {shop["php"]}')
manifest_answer = http({}, url=f'{SHOP}/dowaba_ai/manifest')
manifest = manifest_answer[1]
SHOPPER = {'name': 'Zeynep Kurt', 'phone': '0538 777 88 99', 'email': 'zeynep@dwb-test.example', 'address': 'Test 5', 'city': 'Ankara',
           'postcode': '06100'}
GERMAN = {**SHOPPER, 'country': 'de', 'city': 'Berlin', 'postcode': '10115', 'state': 'Berlin'}
