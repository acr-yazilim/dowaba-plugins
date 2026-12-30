#!/usr/bin/env python3
"""Makes the pictures of the manual: the real screen of the module, filled with an example shop.

    python3 marketing/guide/pictures.py

Uses views/js/screen.js, views/css/screen.css and the texts of the module, so no test shop is needed. Run it after
every change of the screen, then build.py. Output: panel-<language>-<name>.png. Needs: pip install playwright.
"""
import html
import json
import re
from pathlib import Path

from playwright.sync_api import sync_playwright

HERE = Path(__file__).resolve().parent
MODULE = HERE.parent.parent / 'src/dowaba_ai'
TRANSLATIONS = json.loads((HERE.parent.parent / 'i18n/texts.json').read_text())
ENGLISH = {key: value.replace("\\'", "'") for key, value in re.findall(
    r"'(\w+)' => \$module->l\('((?:[^'\\]|\\.)*)', 'ScreenTexts'\)", (MODULE / 'classes/ScreenTexts.php').read_text())}
SHOP = 'https://www.example.com'
# Example product, question of a customer and answer of the assistant.
CHATS = {
    'en': ('Linen shirt', 'Do you have the linen shirt in size M?', 'Yes, the *Linen shirt* is in stock in size M. It costs €34.90.'),
    'fr': ('Chemise en lin', 'Avez-vous la chemise en lin en taille M ?', 'Oui, la *Chemise en lin* est en stock en taille M. Elle coûte 34,90 €.'),
    'es': ('Camisa de lino', '¿Tienen la camisa de lino en talla M?', 'Sí, la *Camisa de lino* está disponible en talla M. Cuesta 34,90 €.'),
    'it': ('Camicia di lino', 'Avete la camicia di lino in taglia M?', 'Sì, la *Camicia di lino* è disponibile in taglia M. Costa 34,90 €.'),
}
COUNTRIES = {'en': 'IE', 'fr': 'FR', 'es': 'ES', 'it': 'IT'}


def texts(language):
    translate = lambda value: value if language == 'en' else TRANSLATIONS[value][language]
    return {key: translate(value) for key, value in ENGLISH.items()} | {'errors': {}}


def state(stage, product):
    ready = stage == 'ready'
    channel = {'connected': False, 'label': None}
    return {
        'stage': stage, 'shop': {'name': 'Example Shop', 'url': SHOP}, 'owner': True, 'manager': True, 'returning': False,
        'code': None, 'manager_code': None, 'link': None,
        'account': {'kind': 'store', 'business': 'Example Shop', 'email': 'in***@example.com'} if ready else None,
        'assistant': {'enabled': True, 'needs_consent': False, 'stopped': False, 'sample_product': product} if ready else None,
        'channels': {'whatsapp': channel, 'instagram': channel, 'documents': []} if ready else None,
        'credit': {'currency': 'EUR', 'balance': 0.84, 'replies': 126, 'low': False, 'own_key': False} if ready else None,
        'links': {name: SHOP for name in ('terms', 'transfer', 'privacy', 'panel', 'credit', 'prices', 'support')},
    }


def show(page, language, registered, answers):
    config = {
        'endpoint': '/ajax', 'locale': language, 'registered': registered, 'owner': True, 'test_shop': False, 'email': 'info@example.com',
        'shop': ['Example Shop', SHOP, f'{COUNTRIES[language]}, EUR', CHATS[language][0]], 'problem': '', 'old_address': '', 'closed': False,
        'fallback': 'dowaba-advanced', 'bar': '.page-head', 'links': {'prices': SHOP, 'panel': SHOP, 'support': SHOP}, 'texts': texts(language),
    }
    body = (f'<!DOCTYPE html><html lang="{language}"><meta charset="utf-8"><style>body {{ margin: 0; padding: 12px; background: #f1f1f1; '
            f'font: 14px/1.5 -apple-system, "Helvetica Neue", Arial, sans-serif; }} {(MODULE / "views/css/screen.css").read_text()}</style>'
            f'<div id="dowaba-screen" data-config="{html.escape(json.dumps(config))}"></div><script src="/screen.js"></script></html>')

    def answer(route):
        if route.request.url.endswith('/ajax'):
            action = json.loads(route.request.post_data)['action']
            return route.fulfill(json=answers.get(action, answers['state']))
        if route.request.url.endswith('/screen.js'):
            return route.fulfill(content_type='text/javascript', body=(MODULE / 'views/js/screen.js').read_text())
        return route.fulfill(content_type='text/html', body=body)

    page.unroute('**/*')
    page.route('**/*', answer)
    page.goto(SHOP)


with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_page(viewport={'width': 720, 'height': 900}, device_scale_factor=1.4)
    page.set_default_timeout(15000)
    page.on('pageerror', lambda error: print('ERROR', error))
    for language, (product, question, reply) in CHATS.items():
        def shot(card, name):
            page.locator(f'#dowaba-screen [data-card={card}]').screenshot(path=str(HERE / f'panel-{language}-{name}.png'))

        show(page, language, False, {'state': {}})
        shot('start', '1-start')
        show(page, language, True, {'state': state('setup', product)})
        shot('setup', '2-setup')
        show(page, language, True, {'state': state('ready', product), 'test': {'reply': reply, 'images': [], 'conversation_id': '1', 'remaining': 29}})
        page.locator('[data-card=try] input[type=text], [data-card=try] textarea').first.fill(question)
        page.locator('[data-card=try] button[type=submit]').click()
        page.get_by_text(re.compile('34[.,]90')).wait_for()
        page.locator('body').click(position={'x': 2, 'y': 2})
        shot('try', '3-try')
        print(language, 'done')
    browser.close()
