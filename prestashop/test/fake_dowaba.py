#!/usr/bin/env python3
"""A small stand-in for dowaba.com, so that the screen of the module can be tested without an account.

    python3 test/fake_dowaba.py 9092        then define DOWABA_AI_SERVER in the test shop, see README.md

It speaks the same language as the real server (POST /api/store-screen/v1/<action>) and keeps everything in
memory. The code in the "e-mail" is always 123456. An e-mail address that begins with "linked" belongs to an
existing account: the screen then shows the stage "link" until approve() is called.
screen_test.py uses the class FakeDowaba, looks into .requests and switches errors on with .fail_once().
"""
import hashlib
import hmac
import json
import secrets
import sys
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
MANAGER_ONLY = {'ai-consent', 'channel-link', 'panel-login'}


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
        self.errors = {}  # action => error code for the next request, or a function that returns it
        self.available = True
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

        self.server = ThreadingHTTPServer(('0.0.0.0', port), Handler)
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
            return 404, {'error': 'not_available'}
        try:
            if action in self.errors:
                code = self.errors.pop(action)
                raise Refused(code() if callable(code) else code)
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
        assert len(body['secret']) == 64 and body['platform'] == 'prestashop' and body['api_key'].startswith('psm_')
        assert body['manifest']['connection']['base_url'].startswith(body['base_url']) and len(body['manifest']['functions']) == 10
        assert set(body['shop']) - {'sample_product'} == {'name', 'country', 'currency'}
        assert 0 < len(body['shop'].get('sample_product', 'none')) <= 80
        nonce = secrets.token_hex(32)
        request = urllib.request.Request(body['base_url'] + '/index.php?fc=module&module=dowaba_ai&controller=proof',
                                         json.dumps({'nonce': nonce}).encode(), {'Content-Type': 'application/json'})
        try:
            proof = json.loads(urllib.request.urlopen(request, timeout=60).read())['proof']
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
            'credit': ready and shop['credit'] is not None and {'currency': 'EUR', 'balance': shop['credit'], 'replies': int(shop['credit'] * 150), 'low': shop['credit'] < 0.2, 'own_key': False} or None,
            'links': {name: f'{PAGES}/{name}' for name in ('terms', 'transfer', 'privacy', 'panel', 'credit', 'prices', 'support')},
            'internal_note': 'the shop must not show this field',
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
        reply = shop['reply'] or f'We have the *{shop["product"]}* for 12.90 EUR.\nMore: {PAGES}/mug.'
        self.numbers.append(body.get('conversation_id') or str(uuid.uuid4()))
        return {'reply': reply, 'images': [], 'conversation_id': self.numbers[-1], 'remaining': shop['remaining']}

    def do_channel_link(self, shop, body, manager):
        if shop['account']['kind'] != 'store':
            raise Refused('manage_in_panel')
        if body['documents'] != {one['slug']: one['sha256'] for one in shop['documents']}:
            raise Refused('documents_changed', self.do_state(shop, body, manager)) if body['documents'] else Refused('documents_required')
        return {'url': f'{PAGES}/connect/{body["channel"]}'}

    def do_panel_login(self, shop, body, manager):
        return {'url': f'{PAGES}/login/{body["target"]}'}

    def do_sync(self, shop, body, manager):
        shop.update(api_key=body['api_key'], version=body['manifest']['plugin_version'], name=body['shop']['name'], product=body['shop'].get('sample_product'))
        return self.do_state(shop, body, manager)

    def do_disconnect(self, shop, body, manager):
        self.shops = {number: one for number, one in self.shops.items() if one is not shop}
        return {'ok': True}


if __name__ == '__main__':
    port = int(sys.argv[1]) if len(sys.argv) > 1 else 9092
    FakeDowaba(port)
    print(f'http://host.docker.internal:{port} from inside a container. The code is always {CODE}. Ctrl+C stops it.')
    threading.Event().wait()
