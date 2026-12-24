#!/usr/bin/env python3
"""Tests the module in a real Magento, the same way DoWaba uses it: over HTTP with an API key.

    python3 test/shop_test.py http://localhost:8087 dwb-mag-web

Prices and stock are in product_test.py. Both change settings, so do not run them in one shop at the same time.
"""
import hashlib
import html
import json
import re
import urllib.error
import urllib.parse
import urllib.request
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

from client import (API, CONTAINER, FROM_MANIFEST, GERMAN, SHOP, SHOPPER, VERSION, ask, ask_status, buy, call, check, docker, finish, http, inside,
                    manifest, manifest_answer, preview, shop, summary, while_table_is_missing)

STARTED = docker('exec', CONTAINER, 'date', '-u', '+%Y-%m-%dT%H:%M:%SZ').stdout.strip()

# ---------------------------------------------------------------- manifest
check('manifest answers with 10 functions', manifest_answer[0] == 200 and len(manifest['functions']) == 10, manifest)
check('manifest version is the package version', manifest['plugin_version'] == VERSION, manifest['plugin_version'])
inside('settings', {'web/url/redirect_to_base': 0})  # by default Magento redirects a foreign Host before the module runs
for header in ['Host', 'X-Forwarded-Host', 'X-Original-Host', 'Forwarded']:
    value = 'host=evil.example' if header == 'Forwarded' else 'evil.example'
    status, answer, _ = http({}, headers={header: value, 'X-Forwarded-Proto': 'https'}, url=f'{SHOP}/dowaba_ai/manifest')
    check(f'manifest does not trust {header}', status == 200 and answer['connection']['base_url'] == SHOP and 'evil' not in str(answer), (status, answer))
check('manifest is not stored in a cache', 'no-store' in http({}, url=f'{SHOP}/dowaba_ai/manifest')[2].get('Cache-Control', ''))
inside('settings', {'dowaba_ai/general/manifest_base_url': 'https://shop.example/'})
check('manifest with the address of the settings page', http({}, url=f'{SHOP}/dowaba_ai/manifest')[1]['connection']['base_url'] == 'https://shop.example')
inside('settings', {'dowaba_ai/general/manifest_base_url': ''})
real = inside('base_url', '{{base_url}}')  # Magento then takes the address from the Host header
status, answer, _ = http({}, headers={'Host': 'evil.example'}, url=f'{SHOP}/dowaba_ai/manifest')
check('shop without a fixed address gives no manifest', status == 503 and answer.get('error') == 'store_address_unknown' and 'evil' not in str(answer), answer)
check('address of the shop as an environment variable', inside('environment', 'https://shop.example/') == 'accepted')
inside('settings', {'dowaba_ai/general/manifest_base_url': 'https://shop.example'})
check('address of the settings page without a fixed address', http({}, url=f'{SHOP}/dowaba_ai/manifest')[1]['connection']['base_url'] == 'https://shop.example')
inside('settings', {'dowaba_ai/general/manifest_base_url': ''})
inside('base_url', real)
inside('settings', {'web/url/redirect_to_base': 1})
check('environment variable without an address', inside('environment', '{{base_url}}') == 'store_address_unknown')
check('store view without an address', inside('store_without_address', shop['second_store']) == 'store_address_unknown')
check('the exact code of the store view wins', inside('address_with_settings', shop['second_store'], '{{base_url}}', 'https://shop.example/') == 'store_address_unknown'
      and inside('address_with_settings', shop['second_store'], 'https://shop.example/', '{{base_url}}') == 'accepted')
check('manifest with the address of the shop', http({}, url=f'{SHOP}/dowaba_ai/manifest')[1]['connection']['base_url'] == SHOP)
check('a new address is read after a minute', inside('address_seconds') == 60)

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
        check(f'{slug} in channel "{channel}"', status == 403 and answer.get('error') == 'identity_not_verified' and 'data' not in answer, answer)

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
    check(name, status == 404 and answer.get('error') == 'customer_not_found', answer)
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
check('customer without a cart', status == 404 and answer.get('error') == 'no_saved_cart', answer)

# ---------------------------------------------------------------- the summary comes from a real Magento cart
def total(answer):
    return answer['summary']['total']


carts, orders = inside('count', 'quote'), inside('count', 'sales_order')
status, answer = summary(SHOPPER, {one: 2, two: 1})
check('total with the shipping price of the shop', status == 200 and answer['summary']['shipping'] == 7.5 and total(answer) == 457.5, answer)
check('lines of the summary', [(i['product_id'], i['quantity'], i['line_total']) for i in answer['summary']['items']] == [(one, 2, 200), (two, 1, 250)], answer)
check('a summary leaves no cart and no order', (carts, orders) == (inside('count', 'quote'), inside('count', 'sales_order')))
status, answer = ask('mgm_order_preview', {'items': [{'product_id': one, 'quantity': 1}, {'product_id': one, 'quantity': 2}], 'customer': SHOPPER})
check('two lines of one product', status == 200 and answer['summary']['items'][0]['quantity'] == 3, answer)

status, answer = summary({'phone': '0538 777 88 99'})
check('missing fields are named', status == 422 and set(answer.get('missing', [])) == {'name', 'address', 'city', 'postcode'} and answer['country'] == 'TR', answer)
status, answer = summary({**GERMAN, 'state': ''})
check('Germany needs a state', status == 422 and answer.get('missing', []) == ['state'], answer)
status, answer = summary({**GERMAN, 'state': 'Atlantis'})
check('unknown state', status == 422 and answer.get('missing', []) == ['state'], answer)
status, answer = summary(GERMAN)
check('tax of the country of the customer', status == 200 and total(answer) == 126.5 and answer['summary']['tax_in_the_total'] == 19, answer)
status, answer = ask('mgm_order_confirm', {'preview_id': answer.get('preview_id'), 'confirmed': True})
check('order to Germany', status == 200 and answer['data']['total'] == 126.5, answer)
order = inside('order_row', answer['data']['order_id'], 'sales_order')
check('name of the customer on the order', (order['customer_firstname'], order['customer_lastname'], order['customer_is_guest']) == ('Zeynep', 'Kurt', '1'), order)
address = inside('order_row', answer['data']['order_id'], 'sales_order_address')
check('address of the order', (address['country_id'], address['postcode'], address['city'], address['region']) == ('DE', '10115', 'Berlin', 'Berlin'), address)
check('country that the shop does not serve', summary({**SHOPPER, 'country': 'FR'})[1].get('error') == 'country_not_served')
status, answer = ask('mgm_order_confirm', preview({**SHOPPER, 'name': 'Ali {{var order.id}} {}}{}{ Kaya', 'address': '<b>Test</b>\n5', 'postcode': '3' * 30}))
address = inside('order_row', answer['data']['order_id'], 'sales_order_address')
check('no commands and no HTML in the order', (address['firstname'], address['lastname'], address['street'], address['postcode']) == ('Ali var order.id', 'Kaya', 'Test 5', '3' * 20), address)
status, answer = summary({**SHOPPER, 'name': 'Zeynep (Ada) Kurt'})  # allowed until Magento 2.4.7
new_rules = tuple(int(n) for n in re.findall(r'\d+', shop['version'])[:3]) >= (2, 4, 8)
check('a name that Magento refuses is refused in the summary', (status, answer.get('error'), 'Name' in str(answer.get('detail'))) ==
      ((422, 'order_refused', True) if new_rules else (200, None, False)), answer)
inside('settings', {'general/country/allow': 'DE'})
inside('settings', {'general/country/allow': 'TR,DE'}, 'stores', 1)
check('countries of the store view', summary(SHOPPER)[0] == 200)
inside('settings', {'general/country/allow': None}, 'stores', 1)
inside('settings', {'general/country/allow': 'TR,DE,GB,AT'})
check('invalid e-mail address', summary({**SHOPPER, 'email': 'zeynep'})[1].get('error') == 'invalid_customer_field')
check('no products', call('order_preview', body={'items': [], 'customer': SHOPPER})[1].get('error') == 'items_required')
for wrong in ['x', [5], [{'product_id': [one]}], {'a': 'b'}]:
    check(f'items as {wrong}', call('order_preview', body={'items': wrong, 'customer': SHOPPER})[0] == 400)
check('customer as a text', call('order_preview', body={'items': [{'product_id': one}], 'customer': 'x'})[1].get('error') == 'missing_customer_fields')

special = shop['special']
status, answer = summary(SHOPPER, {special['few']: 5})
check('more than the stock', status == 409 and answer.get('error') == 'not_available' and answer['available'] == 3, answer)
status, answer = ask('mgm_order_preview', {'items': [{'product_id': special['few'], 'quantity': 2}] * 2, 'customer': SHOPPER})
check('two lines that are together more than the stock', status == 409, answer)
status, answer = summary(SHOPPER, {special['option']: 1})
check('product that needs a choice', status == 409 and answer.get('error') == 'order_on_product_page' and answer['url'].startswith(SHOP), answer)
check('product of another website', summary(SHOPPER, {special['elsewhere']: 1})[1].get('error') == 'product_not_found')
check('unknown product', summary(SHOPPER, {99999999: 1})[0] == 404)

inside('settings', {'sales/minimum_order/active': 1, 'sales/minimum_order/amount': 500})
status, answer = summary(SHOPPER)
check('minimum amount of the shop', status == 422 and answer.get('error') == 'order_refused' and answer.get('detail'), answer)
for name in ['FileSystemException', 'MailException', 'CouldNotSaveException', 'ValidatorException']:
    check(f'text of a {name} stays in the shop', not inside('message', 'Magento\\Framework\\Exception\\' + name))
inside('settings', {'sales/minimum_order/active': 0, 'carriers/flatrate/sallowspecific': 1, 'carriers/flatrate/specificcountry': 'DE'})
check('no delivery to this country', summary(SHOPPER)[1].get('error') == 'no_delivery')
inside('settings', {'carriers/flatrate/sallowspecific': 0, 'payment/checkmo/active': 0})
check('no payment method for chat orders', summary(SHOPPER)[1].get('error') == 'order_on_website')
inside('settings', {'payment/checkmo/active': 1, 'payment/cashondelivery/active': 1, 'payment/banktransfer/active': 1,
                    'payment/banktransfer/instructions': 'IBAN DWB-123'})
status, answer = summary(SHOPPER)
check('payment methods', list(answer['summary']['payment_methods']) == ['cashondelivery', 'banktransfer', 'checkmo'], answer)
status, order = ask('mgm_order_confirm', {'preview_id': answer.get('preview_id'), 'payment_method': 'banktransfer', 'confirmed': True})
check('chosen payment method', status == 200 and order['data']['payment_instructions'] == 'IBAN DWB-123', order)
inside('bank_transfer_discount', True)
yes = preview(SHOPPER)
status, answer = ask('mgm_order_confirm', {**yes, 'payment_method': 'banktransfer'})
check('discount of the chosen payment method', status == 409 and total(answer) == 97.5 and answer['summary']['payment_method'] == 'banktransfer'
      and len(answer['summary']['payment_methods']) == 3, answer)
status, answer = ask('mgm_order_confirm', {'preview_id': answer.get('preview_id'), 'confirmed': True})
paid = inside('order_row', answer['data']['order_id'], 'sales_order')
check('the new summary remembers the payment method', answer['data']['total'] == 97.5 and answer['data']['payment_instructions'] == 'IBAN DWB-123'
      and float(paid['discount_amount']) == -10, answer)
inside('settings', {'carriers/freeshipping/active': 1, 'carriers/freeshipping/free_shipping_subtotal': 100})
free = preview(SHOPPER)
status, answer = ask('mgm_order_confirm', {**free, 'payment_method': 'banktransfer'})
check('the discount of the payment method ends the free shipping', status == 409 and total(answer) == 97.5 and answer['summary']['shipping'] == 7.5, answer)
inside('settings', {'carriers/freeshipping/active': 0, 'payment/banktransfer/min_order_total': 100})
orders_before = inside('count', 'sales_order')
status, answer = ask('mgm_order_confirm', {**preview(SHOPPER), 'payment_method': 'banktransfer'})
check('the discount makes the total too small for the payment method', status == 422 and answer.get('error') == 'payment_method_refused'
      and answer.get('payment_methods') == ['cashondelivery', 'checkmo'] and inside('count', 'sales_order') == orders_before, answer)
inside('settings', {'payment/banktransfer/min_order_total': None})
inside('bank_transfer_discount', False)
inside('settings', {'carriers/flatrate/price': 0})
free = preview(SHOPPER)
inside('settings', {'carriers/flatrate/active': 0, 'carriers/freeshipping/active': 1, 'carriers/freeshipping/free_shipping_subtotal': 0})
status, answer = ask('mgm_order_confirm', free)
check('another shipping method for the same price', status == 409 and answer['summary']['shipping_method'] == 'freeshipping_freeshipping'
      and answer['summary']['total'] == 100, answer)
inside('settings', {'carriers/flatrate/active': 1, 'carriers/flatrate/price': 7.5, 'carriers/freeshipping/active': 0})
status, answer = ask('mgm_order_confirm', {**preview(SHOPPER), 'payment_method': 'paypal'})
check('unknown payment method', status == 422 and answer.get('error') == 'unknown_payment_method', answer)
inside('settings', {'carriers/flatrate/price': 0})
status, answer = summary(SHOPPER, {special['free']: 1})
check('nothing to pay', status == 200 and total(answer) == 0 and list(answer['summary']['payment_methods']) == ['free'], answer)
status, answer = ask('mgm_order_confirm', {'preview_id': answer.get('preview_id'), 'confirmed': True})
check('order without a payment', status == 200 and answer['data']['total'] == 0, answer)
inside('settings', {'carriers/flatrate/price': 7.5, 'payment/cashondelivery/active': 0, 'payment/banktransfer/active': 0})
check('no carts are left after refused orders', inside('count', 'quote') - carts == inside('count', 'sales_order') - orders,
      (inside('count', 'quote') - carts, inside('count', 'sales_order') - orders))

# ---------------------------------------------------------------- shop that sells only to customers with an account
yes, orders_before = preview(SHOPPER), inside('count', 'sales_order')
inside('settings', {'checkout/options/guest_checkout': 0})
for name, (status, answer) in {'summary': summary({'phone': '1'}), 'order': ask('mgm_order_confirm', yes)}.items():
    check(f'no guest orders: {name}', status == 409 and answer.get('error') == 'order_on_website' and 'account' in answer.get('note', ''), answer)
check('no guest orders: nothing was created', inside('count', 'sales_order') == orders_before)
inside('settings', {'checkout/options/guest_checkout': 1})
status, answer = summary(SHOPPER, {inside('download'): 1})
check('downloads need an account', status == 409 and answer.get('error') == 'order_on_website', answer)

# ---------------------------------------------------------------- e-mails: the test mail server writes down who gets one
docker('cp', str(Path(__file__).parent / 'smtp.php'), f'{CONTAINER}:/tmp/smtp.php').check_returncode()
docker('exec', '-d', CONTAINER, 'php', '/tmp/smtp.php').check_returncode()


def mails():
    """Recipients of the e-mails since the last call."""
    lines = docker('exec', CONTAINER, 'sh', '-c', 'cat /tmp/dwb-mails; rm -f /tmp/dwb-mails').stdout.splitlines()
    return sorted(json.loads(line) for line in lines)


OWNERS = {f'sales_email/{kind}/copy_to': 'owner@dwb-test.example,office@dwb-test.example' for kind in ('order', 'shipment')}
inside('settings', {'system/smtp/disable': 0, 'system/smtp/transport': 'smtp', 'system/smtp/host': '127.0.0.1', 'system/smtp/port': 1025,
                    'system/smtp/auth': 'none', 'system/smtp/ssl': ''})
mails()
buy(SHOPPER)
check('e-mail of an order', mails() == [[SHOPPER['email']]])
silent = buy({**SHOPPER, 'email': ''})
check('order without an e-mail address: no e-mail', mails() == [])
inside('ship', silent)
check('shipment of an order without an e-mail address: no e-mail', mails() == [])
for method in ['bcc', 'copy']:
    inside('settings', {**OWNERS, 'sales_email/order/copy_method': method, 'sales_email/shipment/copy_method': method})
    owners = [['office@dwb-test.example'], ['owner@dwb-test.example']]
    buy(SHOPPER)
    everybody = [[SHOPPER['email'], 'owner@dwb-test.example', 'office@dwb-test.example']] if method == 'bcc' else sorted([[SHOPPER['email']], *owners])
    check(f'e-mail of an order, copy to the owner as {method}', (sent := mails()) == everybody, sent)
    silent = buy({**SHOPPER, 'email': ''})
    check(f'order without an e-mail address, copy to the owner as {method}', (sent := mails()) == owners, sent)
    inside('ship', silent)
    check(f'shipment without an e-mail address, copy to the owner as {method}', (sent := mails()) == owners, sent)
nobody = 'chat-000000000000@no-email.invalid'
inside('send', nobody)
check('e-mail of another module to nobody', (sent := mails()) == [], sent)
inside('send', nobody, 'owner@dwb-test.example')
check('e-mail of another module with a blind copy', (sent := mails()) == [[nobody, 'owner@dwb-test.example']], sent)
inside('send', 'zeynep@dwb-test.example')
check('e-mail of another module to a customer', (sent := mails()) == [['zeynep@dwb-test.example']], sent)
inside('settings', {'sales_email/general/async_sending': 1})
buy({**SHOPPER, 'email': ''})
check('shop that sends e-mails later: nothing at once', mails() == [])
inside('send_emails')
check('shop that sends e-mails later: only the owner', (sent := mails()) == owners, sent)
inside('settings', {'sales_email/general/async_sending': 0, 'system/smtp/disable': 1, **{path: None for path in OWNERS}})

# ---------------------------------------------------------------- one yes makes one order
inside('settings', {'carriers/flatrate/price': 7.51})
yes = preview(SHOPPER)
stored = inside('preview', yes['preview_id'])
inside('settings', {'carriers/flatrate/price': 7.52})
status, answer = ask('mgm_order_confirm', yes)
check('price changed since the summary', status == 409 and answer.get('error') == 'total_changed' and total(answer) == 107.52, answer)
check('old summary is worth nothing', ask('mgm_order_confirm', yes)[0] == 410)
check('yes to the new total', ask('mgm_order_confirm', {'preview_id': answer.get('preview_id'), 'confirmed': True})[1]['data']['total'] == 107.52)
inside('settings', {'carriers/flatrate/price': 7.5})
yes = preview(SHOPPER)
inside('change_preview', yes['preview_id'], {'payload': inside('preview', yes['preview_id'])['payload'].replace('"TRY"', '"USD"')})
check('the same amount in another currency', ask('mgm_order_confirm', yes)[1].get('error') == 'total_changed')

orders = inside('count', 'sales_order')
yes = preview(SHOPPER)
check('not confirmed', ask('mgm_order_confirm', {**yes, 'confirmed': False})[0] == 400)
with ThreadPoolExecutor(6) as pool:
    answers = list(pool.map(lambda _: ask('mgm_order_confirm', yes), range(6)))
created = [a for a in answers if a[0] == 200]
check('six confirmations at the same moment make one order', inside('count', 'sales_order') - orders == 1 and created
      and all(a[1].get('error') == 'order_in_progress' for a in answers if a[0] != 200), answers)
again = ask('mgm_order_confirm', yes)
check('a repeated confirmation gets the same order', again[0] == 200 and again[1]['data'] == created[0][1]['data'], again)
finished = inside('preview', yes['preview_id'])
check('a finished summary has no personal data', 'Zeynep' in stored['payload'] and finished['state'] == 'done'
      and list(json.loads(finished['payload'])) == ['order'], finished)
inside('change_preview', yes['preview_id'], {'state': 'processing', 'expires_at': '2020-01-01 00:00:00'})
check('server stopped while it created the order', ask('mgm_order_confirm', yes)[1].get('error') == 'order_unclear')
late = preview(SHOPPER)
inside('change_preview', late['preview_id'], {'expires_at': '2020-01-01 00:00:00'})
check('yes after the five minutes', ask('mgm_order_confirm', late)[0] == 410)
open_one = preview(SHOPPER)
inside('change_preview', open_one['preview_id'], {'expires_at': '2020-01-01 00:00:00'})
check('a new summary deletes the expired ones', inside('preview', late['preview_id']) is False)
check('the hourly job deletes expired summaries', inside('preview', open_one['preview_id']) and inside('cron') == '17 * * * *'
      and inside('preview', open_one['preview_id']) is False)
check('unknown summary', ask('mgm_order_confirm', {'preview_id': 'prv_' + '0' * 24, 'confirmed': True})[0] == 410)
check('invalid summary ID', ask('mgm_order_confirm', {'preview_id': "prv_' OR 1=1", 'confirmed': True})[0] == 400)
check('still one order', inside('count', 'sales_order') - orders == 1)

inside('break_after_order', True)
status, answer = ask('mgm_order_confirm', preview(SHOPPER))
inside('break_after_order', False)
check('an error after the order was saved does not hide the order', status == 200 and inside('count', 'sales_order') - orders == 2, answer)

yes, carts = preview(SHOPPER), inside('count', 'quote')
status, answer = while_table_is_missing('sales_order', 'mgm_order_confirm', yes)
check('then the cart stays for the owner of the shop', inside('count', 'quote') == carts + 1)
check('nobody knows whether the order was created', status == 409 and answer.get('error') == 'order_unclear', answer)
check('then nobody can create it a second time', ask('mgm_order_confirm', yes)[1].get('error') == 'order_in_progress')

# ---------------------------------------------------------------- an error must not show or log the number
status, answer = while_table_is_missing('customer_address_entity', 'mgm_customer_lookup', {}, 'whatsapp', AYSE)
check('error answer has no details', status == 500 and set(answer) == {'error'}, answer)
status, answer = while_table_is_missing('sales_order_address', 'mgm_order_confirm', preview(SHOPPER))
check('error of an order has no details', status == 500 and set(answer) == {'error'}, answer)

# ---------------------------------------------------------------- nothing personal in the logs
access = docker('logs', '--since', STARTED, CONTAINER)
lines = [line for line in (access.stdout + access.stderr).splitlines() if FROM_MANIFEST in line]
files = docker('exec', CONTAINER, 'sh', '-c', 'cat var/log/*.log').stdout
check('access log was read', len(lines) > 50, len(lines))
check('errors were logged', all(text in files for text in ['Dowaba dispatch customer_lookup failed', 'Dowaba dispatch order_confirm failed', 'Dowaba order create failed']), files[-500:])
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
check('action as a list', call('', {'action[]': 'products'})[0] == 400)
check('unknown action', call('drop')[0] == 400)
check('unknown action without a key', http({'action': 'drop'})[0] == 401)

# ---------------------------------------------------------------- requests without a key do not fill the table
inside('refused_lines', True)
visitors = inside('count', 'customer_visitor')
with ThreadPoolExecutor(5) as pool:
    list(pool.map(lambda i: http(QUERY, {} if i % 2 else None), range(45)))
check('requests of DoWaba are not visitors of the shop', inside('count', 'customer_visitor') == visitors)
check('at most 30 refused requests are written, and a few that came at the same moment', 30 <= inside('refused_lines') <= 35, inside('refused_lines'))
status, _ = ask('mgm_category_list')
check('requests with a key are still written', inside('audit')[0]['function_slug'] == 'mgm_category_list')
inside('refused_lines', True)
inside('settings', {'dowaba_ai/general/status': 0})
check('module switched off', ask_status(QUERY) == 503 and inside('refused_lines') == 0)
inside('settings', {'dowaba_ai/general/status': 1})

# ---------------------------------------------------------------- list of allowed addresses
MINE = inside('audit')[0]['request_ip']
for allowed, expected in {'10.9.9.9': 403, f'10.9.9.9, {MINE}': 200, f'::ffff:{MINE}': 200, 'text': 403}.items():
    inside('settings', {'dowaba_ai/general/ip_whitelist': allowed})
    check(f'allowed addresses "{allowed}"', ask_status(QUERY) == expected)
inside('settings', {'dowaba_ai/general/ip_whitelist': ''})

# ---------------------------------------------------------------- settings page: a new key only by POST with the form key
class Cookies(urllib.request.BaseHandler):
    """The cookie jar of Python refuses cookies for "localhost", so this one keeps names and values."""
    jar = {}

    def http_request(self, request):
        request.add_unredirected_header('Cookie', '; '.join(f'{name}={value}' for name, value in self.jar.items()))
        return request

    def http_response(self, request, response):
        for cookie in response.headers.get_all('Set-Cookie') or []:
            name, value = cookie.split(';')[0].split('=', 1)
            self.jar[name] = value
        return response


browser = urllib.request.build_opener(Cookies)


def page(url, fields=None, **headers):
    request = urllib.request.Request(url, urllib.parse.urlencode(fields).encode() if fields else None, headers)
    try:
        with browser.open(request, timeout=120) as response:
            return response.status, response.read().decode(), response.headers
    except urllib.error.HTTPError as error:
        return error.code, error.read().decode(), error.headers


def attribute(name, text):
    return html.unescape(re.search(rf'{name}="([^"]+)"', text)[1])


def sign_in(admin):
    """Returns the first page that this administrator sees."""
    Cookies.jar.clear()
    login = page(f'{SHOP}/admin')[1]
    return page(f'{SHOP}/admin', {'form_key': re.search(r'name="form_key"[^>]*value="(\w+)"', login)[1],
                                  'login[username]': admin['user'], 'login[password]': admin['password']})[1]


owner = inside('admin')
dashboard = sign_in(owner)
settings_page = page(re.search(r'href="([^"]*dowaba_ai/settings[^"]*)"', dashboard)[1])[1]
regenerate, form_key = attribute('data-regenerate-url', settings_page), attribute('data-form-key', settings_page)
check('address on the settings page', attribute('id="dwb-manifest-url" readonly value', settings_page) == f'{SHOP}/dowaba_ai/manifest')
before = inside('key_hash')
page(regenerate)
check('GET does not replace the key', inside('key_hash') == before)
page(regenerate, {'x': 1})
check('POST without the form key does not replace the key', inside('key_hash') == before)
status, text, headers = page(regenerate, {'form_key': form_key})
new_key = json.loads(text)['plain_key']
check('POST with the form key makes a new key', status == 200 and hashlib.sha256(new_key.encode()).hexdigest() == inside('key_hash'))
check('the new key is not stored in a cache', 'no-store' in headers.get('Cache-Control', ''))
check('the new key works, the old one does not', http(QUERY, headers={'X-Dowaba-Key': new_key})[0] == 200 and ask_status(QUERY) == 401)
save = re.search(r'<form action="([^"]+)" method="post" id="dwb-settings-form"', settings_page)[1]
page(html.unescape(save), {'form_key': form_key, 'status': 1, 'scope_read': 1, 'manifest_base_url': 'javascript:alert(1)'})
check('invalid address is not saved', http({}, url=f'{SHOP}/dowaba_ai/manifest')[1]['connection']['base_url'] == SHOP)

# ---------------------------------------------------------------- the button "Connect to DoWaba"
PUBLIC = 'https://magento-test.dowaba.com'
inside('settings', {'admin/security/use_form_key': 0})  # addresses without a secret, so that a refusal comes from the permission
settings_url, connect_url = f'{SHOP}/admin/dowaba_ai/settings/index', f'{SHOP}/admin/dowaba_ai/settings/connect'


def press(fields, **headers):
    status, text, headers = page(connect_url, fields, **headers)
    try:
        return status, json.loads(text), headers
    except ValueError:
        return status, {}, headers


sign_in(owner)
form_key = attribute('data-form-key', page(settings_url)[1])


def no_button(shop_name, words, **headers):
    before, text, answer = inside('key_hash'), page(settings_url, **headers)[1], press({'form_key': form_key}, **headers)[1]
    check(f'no button for {shop_name}', 'id="dwb-connect"' not in text and words in text and '<details class="dwb-manual" open>' in text)
    check(f'no new key for {shop_name}', answer.get('success') is False and words in answer['error'] and inside('key_hash') == before, answer)


no_button('a shop on this computer', 'local address')
inside('settings', {'dowaba_ai/general/manifest_base_url': PUBLIC.replace('https', 'http')})
no_button('a shop without https', 'does not use https')
inside('settings', {'dowaba_ai/general/manifest_base_url': None})
real = inside('base_url', '{{base_url}}')
no_button('a shop without a fixed address', 'no fixed address', Host='localhost')  # Magento then knows itself only without a port
inside('base_url', real)

off = {f'dowaba_ai/{name}': 0 for name in ('general/status', 'scope/read', 'scope/write')}
inside('settings', {'dowaba_ai/general/manifest_base_url': PUBLIC, **off})
before, text = inside('key_hash'), page(settings_url)[1]
check('button on the settings page', 'id="dwb-connect"' in text and 'id="dwb-connect-problem"' not in text and '<details class="dwb-manual">' in text)
press(None)
press({'x': 1})
check('button: GET and a POST without the form key change nothing', inside('key_hash') == before and ask_status(QUERY) == 503)
sign_in(inside('admin', True))
orders_page = page(f'{SHOP}/admin/sales/order/index')[1]
status, answer, _ = press({'form_key': re.search(r"FORM_KEY = '(\w+)'", orders_page)[1]})
check('button: an administrator without the permission is refused', status == 403 and not answer and inside('key_hash') == before, (status, answer))
sign_in(owner)
status, answer, headers = press({'form_key': attribute('data-form-key', page(settings_url)[1])})
address, _, shop['key'] = answer.get('connect_url', '').partition('#k=')
check('button: address of the DoWaba page', address == 'https://dowaba.com/admin/connect?platform=magento&manifest='
      + urllib.parse.quote(f'{PUBLIC}/dowaba_ai/manifest', safe=''), answer)
check('button: the shop keeps only the hash of the new key', hashlib.sha256(shop['key'].encode()).hexdigest() == inside('key_hash')
      and 'no-store' in headers.get('Cache-Control', ''), headers)
check('button: the old key stops working', http(QUERY, headers={'X-Dowaba-Key': new_key})[0] == 401)
check('button: module and reading are on, orders stay off', ask_status(QUERY) == 200 and call('order_preview', body={})[0] == 403, call('order_preview', body={}))
inside('settings', {'dowaba_ai/general/manifest_base_url': None, 'dowaba_ai/scope/write': 1, 'admin/security/use_form_key': None})

finish()
