"""Loopback-only store-screen/v1 fixture for screen_test.py. No email or payment is sent."""
import hashlib
import hmac
import json
import secrets
import threading
import urllib.request
import uuid
from datetime import datetime, timedelta, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

CODE = '123456'
CONSENTS = ('terms', 'yurtdisi', 'privacy_notice')
PAGES = 'https://dowaba.example'  # this address does not exist: a test must never open the real site
DOCUMENTS = [{'slug': 'whatsapp-terms', 'title': 'WhatsApp Terms', 'url': f'{PAGES}/legal/whatsapp', 'sha256': 'a' * 64}]
OWNER_ONLY = {'start', 'verify', 'cancel', 'disconnect'}
MANAGER_ONLY = {'ai-consent', 'channel-link', 'panel-login', 'credit-catalog', 'credit-checkout', 'credit-status'}


def moment(seconds):
    return (datetime.now(timezone.utc) + timedelta(seconds=seconds)).isoformat()


def mask(email):
    return email and email[:2] + '***@' + email.split('@')[1]


class Refused(Exception):
    """The answer {"error": code}, for some codes with the new state."""

    def __init__(self, code, state=None):
        super().__init__(code)
        self.answer = {'error': code} | ({'state': state} if state else {})


class FakeDowaba:
    def __init__(self, port):
        self.shops = {}  # number of the registration => dict
        self.requests = []  # (action, body, headers) of every request
        self.numbers = []  # numbers of the test chats
        self.errors = {}  # action => error code for the next request
        self.available = True
        self.orders = {}
        self.bad_url = False
        self.proof_base = None
        self.resend_seconds = 60
        fake = self

        class Handler(BaseHTTPRequestHandler):
            def do_POST(self):
                body = json.loads(self.rfile.read(int(self.headers.get('Content-Length', 0))) or '{}')
                action = self.path.removeprefix('/api/store-screen/v1/')
                fake.requests.append((action, body, dict(self.headers)))
                status, answer = fake.answer(action, body, self.headers)
                data = answer if isinstance(answer, bytes) else json.dumps(answer).encode()
                self.send_response(status)
                self.send_header('Content-Type', 'application/json')
                self.send_header('Content-Length', str(len(data)))
                self.end_headers()
                self.wfile.write(data)

            def log_message(self, *args):
                pass

        self.server = ThreadingHTTPServer(('127.0.0.1', port), Handler)
        self.server.daemon_threads = True
        threading.Thread(target=self.server.serve_forever, daemon=True).start()

    # ---------------------------------------------------------------- used by the tests

    def fail_once(self, action, code):
        self.errors[action] = code

    def shop(self):
        """The shop that registered last."""
        return list(self.shops.values())[-1]

    def remove(self):
        """The business was deleted in the panel of DoWaba. The shop learns it with the next request."""
        self.shop()['secret'] = 'removed'

    def expire(self):
        """The time for the code or for the link is over."""
        self.shop().update(stage='setup', code=None, link=None)

    def approve(self):
        """The owner of the existing account signed in at DoWaba and confirmed the shop."""
        self.open_account(self.shop(), 'linked')

    def last(self, action):
        return next(entry for entry in reversed(self.requests) if entry[0] == action)

    def count(self, action):
        return sum(1 for entry in self.requests if entry[0] == action)

    # ---------------------------------------------------------------- the server

    def answer(self, action, body, headers):
        if not self.available:
            return 404, b'Not Found'
        try:
            if action in self.errors:
                raise Refused(self.errors.pop(action))
            if action == 'register':
                return 200, self.register(body)
            shop = self.shops.get(headers.get('X-Dowaba-Install', ''))
            if not shop or headers.get('Authorization') != 'Bearer ' + shop['secret']:
                return 401, {'error': 'unknown_install'}
            for field in ('locale', 'owner', 'module_version', 'platform_version'):
                assert field in body, f'{field} is missing in {action}'
            manager = body.get('manager_token') in shop['managers']
            if action in OWNER_ONLY and not body['owner']:
                raise Refused('owner_required')
            if action in MANAGER_ONLY and not manager:
                raise Refused('manager_required')
            return 200, getattr(self, 'do_' + action.replace('-', '_'))(shop, body, manager)
        except Refused as refused:
            return 422, refused.answer

    def register(self, body):
        assert len(body['secret']) == 64 and body['platform'] == 'opencart' and body['api_key'].startswith('opc_')
        assert body['base_url'] == self.proof_base
        assert body['manifest']['connection']['auth_type'] == 'api_key'
        assert body['manifest']['connection']['auth_header'] == 'X-Dowaba-Key'
        assert body['manifest']['connection']['base_url'].startswith(body['base_url']) and len(body['manifest']['functions']) == 10
        assert set(body['shop']) - {'sample_product'} == {'name', 'country', 'currency'}
        assert 0 < len(body['shop'].get('sample_product', 'none')) <= 80
        nonce = secrets.token_hex(32)
        request = urllib.request.Request(body['base_url'] + '/index.php?route=extension/dowaba_ai/proof',
                                         json.dumps({'nonce': nonce}).encode(), {'Content-Type': 'application/json'})
        try:
            proof = json.loads(urllib.request.build_opener(urllib.request.ProxyHandler({})).open(request, timeout=5).read())['proof']
        except Exception as error:
            print('proof:', error)
            raise Refused('shop_unreachable')
        if proof != hmac.new(body['secret'].encode(), f'dowaba-store-proof|{nonce}'.encode(), hashlib.sha256).hexdigest():
            raise Refused('proof_failed')
        before = next((shop for shop in self.shops.values() if shop['url'] == body['base_url']), {})
        self.shops = {number: shop for number, shop in self.shops.items() if shop['url'] != body['base_url']}
        number = secrets.token_hex(8)
        self.shops[number] = {
            'secret': body['secret'], 'api_key': body['api_key'], 'url': body['base_url'], 'name': body['shop']['name'],
            'version': body['manifest']['plugin_version'], 'first': before.get('first'), 'stage': 'setup', 'managers': set(),
            'email': '', 'consents': False, 'code': None, 'manager_code': None, 'link': None, 'account': None, 'ai': before.get('ai', False), 'enabled': True,
            'product': body['shop'].get('sample_product'), 'business': body['shop']['name'], 'whatsapp': None, 'instagram': None,
            'documents': DOCUMENTS, 'credit': 0.87, 'reply': None, 'remaining': 30,
        }
        return {'install': number}

    def open_account(self, shop, kind):
        shop.update(stage='ready', code=None, link=None, account={'kind': kind, 'business': shop['business'], 'email': mask(shop['email'])})
        shop['first'] = shop['first'] or shop['email']

    def trust(self, shop):
        token = secrets.token_urlsafe(32)
        shop['managers'].add(token)
        return token

    def do_state(self, shop, body, manager):
        ready = shop['stage'] == 'ready'
        channel = lambda label: {'connected': bool(label), 'label': label}
        return {
            'stage': shop['stage'], 'shop': {'name': shop['name'], 'url': shop['url']},
            'owner': body['owner'], 'manager': manager, 'returning': bool(shop['first']) and not ready,
            'code': shop['code'], 'manager_code': shop['manager_code'], 'link': shop['link'], 'account': shop['account'],
            'assistant': ready and {'enabled': shop['enabled'], 'needs_consent': not shop['ai'], 'stopped': shop['credit'] == 0, 'sample_product': shop['product']} or None,
            'channels': ready and {'whatsapp': channel(shop['whatsapp']), 'instagram': channel(shop['instagram']),
                                   'documents': shop['documents'] if shop['account']['kind'] == 'store' else []} or None,
            'credit': ready and shop['credit'] is not None and {'currency': 'USD', 'balance': shop['credit'], 'replies': int(shop['credit'] * 150), 'low': shop['credit'] < 0.2, 'own_key': False} or None,
            'links': {name: f'{PAGES}/{name}' for name in ('terms', 'transfer', 'privacy', 'panel', 'credit', 'prices', 'support')},
            'secret': shop['secret'], 'api_key': shop['api_key'],
        }

    def do_start(self, shop, body, manager):
        consents = all(body[one] for one in CONSENTS)
        if not consents and not shop['first']:
            raise Refused('consent_required')
        if '@' not in body['email']:
            raise Refused('invalid_email')
        shop.update(stage='code', email=body['email'], consents=consents, ai=body['ai_data'] if consents else shop['ai'],
                    code={'email': mask(body['email']), 'expires_at': moment(600), 'resend_at': moment(self.resend_seconds)})
        return self.do_state(shop, body, manager)

    def do_verify(self, shop, body, manager):
        if body['code'] != CODE:
            raise Refused('code_wrong')
        if not shop['consents'] and shop['email'] != shop['first'] and not shop['email'].startswith('linked'):
            self.expire()  # the code is used up
            raise Refused('consent_required')  # the shop is known, but this address opens a new account
        token = self.trust(shop)
        if shop['email'].startswith('linked'):
            shop.update(stage='link', code=None, link={'url': f'{PAGES}/admin/magaza-bagla#kod=abc', 'email': mask(shop['email']), 'expires_at': moment(1800)})
        else:
            self.open_account(shop, 'store')
        return self.do_state(shop, body, True) | {'manager_token': token}

    def do_cancel(self, shop, body, manager):
        shop.update(stage='setup', code=None, link=None)
        return self.do_state(shop, body, manager)

    def do_manager_code(self, shop, body, manager):
        shop['manager_code'] = {'email': mask(shop['email']), 'expires_at': moment(600), 'resend_at': moment(self.resend_seconds)}
        return self.do_state(shop, body, manager)

    def do_manager_verify(self, shop, body, manager):
        if body['code'] != CODE:
            raise Refused('code_wrong')
        shop['manager_code'] = None
        return self.do_state(shop, body, True) | {'manager_token': self.trust(shop)}

    def do_assistant(self, shop, body, manager):
        if shop['account']['kind'] != 'store':
            raise Refused('manage_in_panel')
        shop['enabled'] = body['enabled']
        return self.do_state(shop, body, manager)

    def do_ai_consent(self, shop, body, manager):
        if shop['account']['kind'] != 'store':
            raise Refused('manage_in_panel')
        shop['ai'] = True
        return self.do_state(shop, body, manager)

    def do_test(self, shop, body, manager):
        if not shop['ai']:
            raise Refused('ai_consent_required')
        shop['remaining'] -= 1
        shop['credit'] = shop['credit'] and round(shop['credit'] - 0.01, 2)
        reply = shop['reply'] or (f'*{shop["product"]}* mağazamızda mevcut. [Ürünü incele]({PAGES}/mug)' if body['locale'] == 'tr'
                                  else f'We have the *{shop["product"]}*. [View product]({PAGES}/mug)')
        self.numbers.append(body.get('conversation_id') or str(uuid.uuid4()))
        return {'reply': reply, 'images': [f'{PAGES}/photo.png', 'javascript:void(0)'], 'conversation_id': self.numbers[-1], 'remaining': shop['remaining']}

    def do_channel_link(self, shop, body, manager):
        if shop['account']['kind'] != 'store':
            raise Refused('manage_in_panel')
        if body['documents'] != {one['slug']: one['sha256'] for one in shop['documents']}:
            raise Refused('documents_changed', self.do_state(shop, body, manager)) if body['documents'] else Refused('documents_required')
        return {'url': f'{PAGES}/connect/{body["channel"]}'}

    def do_panel_login(self, shop, body, manager):
        return {'url': f'{PAGES}/login/{body["target"]}'}

    def do_sync(self, shop, body, manager):
        assert body['manifest']['connection']['auth_header'] == 'X-Dowaba-Key'
        shop.update(api_key=body['api_key'], version=body['manifest']['plugin_version'], name=body['shop']['name'], product=body['shop'].get('sample_product'))
        return self.do_state(shop, body, manager)

    def do_disconnect(self, shop, body, manager):
        self.shops = {number: one for number, one in self.shops.items() if one is not shop}
        return {'ok': True}

    def do_credit_catalog(self, shop, body, manager):
        def estimator(currency, amounts, rate):
            return {'currency': currency, 'min': amounts[0], 'max': amounts[-1] * 10, 'quick_amounts': amounts,
                    'credit_per_unit': rate, 'models': [{'model': 'one', 'replies_per_unit': rate * 80},
                                                       {'model': 'two', 'credit_per_reply': 0.01}]}
        return {'default_currency': 'TRY', 'providers': {'paytr': True, 'stripe': True},
                'estimators': {'TRY': estimator('TRY', [100, 500, 1000], 0.02),
                               'USD': estimator('USD', [5, 15, 50, 125], 1)},
                'credit': self.do_state(shop, body, manager)['credit']}

    def do_credit_checkout(self, shop, body, manager):
        assert 'buyer_ip' not in body
        paytr = body['provider'] == 'paytr'
        field = 'amount_try' if paytr else 'amount_usd'
        assert set(body).intersection({'amount_try', 'amount_usd'}) == {field}
        amount = body[field]
        if not isinstance(amount, int) or amount < (100 if paytr else 5):
            raise Refused('invalid_amount')
        order = secrets.token_hex(10)
        url = ('https://www.paytr.com/odeme/guvenli/' if paytr else 'https://checkout.stripe.com/pay/') + order
        if self.bad_url:
            url = url.replace('.com/', '.com.example/')
        result = {'provider': body['provider'], 'order_id': order, field: amount, 'credit_usd': amount * (0.02 if paytr else 1)}
        self.orders[order] = dict(result, status='pending')
        return result | ({'iframe_url': url, 'iframe_token': order} if paytr else {'checkout_url': url})

    def do_credit_status(self, shop, body, manager):
        order = self.orders.get(body['order_id'])
        if not order or order['provider'] != body['provider']:
            raise Refused('invalid_order')
        if order['status'] == 'paid' and not order.get('credited'):
            shop['credit'] = round(shop['credit'] + order['credit_usd'], 2)
            order['credited'] = True
        return order | {'credit': self.do_state(shop, body, manager)['credit']}
