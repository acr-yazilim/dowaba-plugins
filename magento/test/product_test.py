#!/usr/bin/env python3
"""Prices and stock that the assistant tells the customer, in a real Magento. They must be the ones of the order.

    python3 test/product_test.py http://localhost:8087 dwb-mag-web

Do not run it at the same time as shop_test.py in one shop: both change settings.
"""
import time

from client import GERMAN, SHOPPER, ask, buy, check, finish, inside, shop, summary

one, two = shop['products']


def told(product, query='DWB-ONE', listed=True):
    """Price fields of a product. Search, details and comparison must give the same ones. The search leaves out a product that is sold out, like the shop."""
    details = ask('mgm_product_detail', {'product_id': product})[1]['data']
    fields = ['price', 'original_price', 'currency', 'price_from', 'price_without_tax', 'stock', 'in_stock']
    answer = {name: details[name] for name in fields if name in details}
    found = [row for row in ask('mgm_product_search', {'query': query})[1]['data'] if row['product_id'] == product]
    compared = ask('mgm_product_compare', {'product_ids': f'{product},{two}'})[1]['data']['products'][0]
    check(f'search finds {query}', bool(found) is listed, found)
    for name, row in {**({'search': found[0]} if found else {}), 'comparison': compared}.items():
        check(f'{name} and details of {query} agree', answer == {field: row[field] for field in fields if field in row}, (answer, row))
    return answer


def price_check(name, price, original=None, currency='TRY', customer=SHOPPER, order=True, **more):
    """The assistant must tell this price, and the order must have the same one."""
    answer = told(one)
    expected = {'price': price, 'original_price': original, 'currency': currency, 'price_from': False, **more}
    check(name, {field: answer.get(field) for field in expected} == expected and ('price_without_tax' in answer) == ('price_without_tax' in more), answer)
    if order:
        status, answer = summary(customer)
        line = answer.get('summary', {}).get('items', [{}])[0]
        check(f'{name}: the order has the same price', status == 200 and (line['unit_price'], answer['summary']['currency']) == (price, currency), answer)


# ---------------------------------------------------------------- discounts
price_check('normal price', 100)
for name, dates, price, original in [
    ('special price', (None, None), 80, 100),
    ('special price from yesterday to tomorrow', ('-1 day', '+1 day'), 80, 100),
    ('special price that has ended', ('-9 days', '-2 days'), 100, None),
    ('special price that has not started', ('+2 days', '+9 days'), 100, None),
]:
    inside('special_price', 'DWB-ONE', 80, *dates)
    price_check(name, price, original)
inside('special_price', 'DWB-ONE', 130)
price_check('special price that is higher than the normal one', 100)
inside('catalog_rule', 'DWB-ONE', 25)
price_check('discount rule of the shop', 75, 100)
inside('special_price', 'DWB-ONE', 60)
price_check('the lowest of two discounts', 60, 100)
inside('special_price', 'DWB-ONE', None)
inside('catalog_rule', 'DWB-ONE', 100)
inside('settings', {'tax/defaults/country': 'DE', 'tax/display/type': 2})
price_check('gift: the old price has the tax only once', 0, 119, order=False)
inside('settings', {'tax/defaults/country': 'TR', 'tax/display/type': 1})
inside('special_price', 'DWB-ONE', 60)
inside('catalog_rule', 'DWB-ONE', 0)

# ---------------------------------------------------------------- currency
inside('currency_rate', 'TRY', 'USD', 0.0313)
inside('settings', {'currency/options/allow': 'TRY,USD,EUR', 'currency/options/default': 'USD'})
price_check('shop that shows dollars', 1.88, 3.13, 'USD')
inside('settings', {'currency/options/default': 'EUR'})
price_check('currency without an exchange rate', 60, 100)
inside('settings', {'currency/options/allow': 'TRY', 'currency/options/default': 'TRY'})
inside('special_price', 'DWB-ONE', None)

# ---------------------------------------------------------------- tax: 19% in Germany
inside('settings', {'tax/defaults/country': 'DE', 'shipping/origin/country_id': 'DE'})
for display, name in {1: 'without tax', 2: 'with tax', 3: 'both ways'}.items():
    inside('settings', {'tax/display/type': display, 'tax/calculation/price_includes_tax': 0})
    price_check(f'shop shows prices {name}', 119, customer=GERMAN, **({'price_without_tax': 100} if display == 1 else {}))
    inside('settings', {'tax/calculation/price_includes_tax': 1})
    price_check(f'shop enters prices with tax and shows them {name}', 100, customer=GERMAN, **({'price_without_tax': 84.03} if display == 1 else {}))
inside('settings', {'tax/calculation/price_includes_tax': 0, 'tax/display/type': 1})
inside('currency_rate', 'TRY', 'USD', 0.0313)
inside('settings', {'currency/options/allow': 'TRY,USD', 'currency/options/default': 'USD'})
inside('special_price', 'DWB-ONE', 80)
price_check('discount, dollars and tax together', 2.98, 3.72, 'USD', GERMAN, price_without_tax=2.5)
inside('special_price', 'DWB-ONE', None)
inside('settings', {'currency/options/allow': 'TRY', 'currency/options/default': 'TRY', 'tax/defaults/country': 'TR', 'shipping/origin/country_id': 'TR'})

# ---------------------------------------------------------------- product with a choice
sizes = inside('choices')
answer = told(sizes, 'DWB-SIZES')
check('product in two sizes: price of the cheapest one', (answer['price'], answer.get('price_from'), answer['original_price']) == (50, True, None), answer)
inside('special_price', 'DWB-S', 40)
answer = told(sizes, 'DWB-SIZES')
check('discount for one size', (answer['price'], answer.get('price_from')) == (40, True), answer)
inside('special_price', 'DWB-S', None)
for sku in ['DWB-S', 'DWB-L']:
    inside('stock_settings', sku, {'qty': 0, 'is_in_stock': 0})
answer = told(sizes, 'DWB-SIZES', listed=False)
check('all sizes are sold out: no price instead of 0', answer['price'] is None and answer['in_stock'] is False, answer)
for sku in ['DWB-S', 'DWB-L']:
    inside('stock_settings', sku, {'qty': 1000, 'is_in_stock': 1})
engraved = told(shop['special']['option'], 'DWB-OPT')
check('product with an option that the customer must choose', (engraved['price'], engraved['price_from']) == (30, True), engraved)
free = told(shop['special']['free'], 'DWB-FREE')
check('free product', free['price'] == 0 and free['original_price'] is None, free)

# ---------------------------------------------------------------- stock
few = shop['special']['few']


def stock(product, sku):
    status, answer = ask('mgm_stock_check', {'product_id': product})
    result = answer['data']['stock'], answer['data']['in_stock']
    check(f'stock check and details of {sku} agree', result == tuple(ask('mgm_product_detail', {'product_id': product})[1]['data'][name] for name in ('stock', 'in_stock')))
    check(f'delivery days of {sku}', answer['data']['eta_days'] == (0 if result[0] else None), answer)
    return result


check('stock of a product', stock(few, 'DWB-FEW') == (3, True), stock(few, 'DWB-FEW'))
several = inside('has_inventory')
# Without the modules for several stocks, a product without its own quantity looks sold out.
uncounted = (None, True) if several else (0, False)
check('stock of a product in two sizes', stock(sizes, 'DWB-SIZES') == uncounted, stock(sizes, 'DWB-SIZES'))
inside('stock_settings', 'DWB-FREE', {'use_config_manage_stock': 0, 'manage_stock': 0, 'qty': 0})
check('the shop does not count this product', stock(shop['special']['free'], 'DWB-FREE') == uncounted, stock(shop['special']['free'], 'DWB-FREE'))
if several:
    inside('stock_settings', 'DWB-FREE', {'use_config_manage_stock': 1, 'manage_stock': 1, 'qty': 5, 'is_in_stock': 0})
    check('the shop owner took it out of sale', stock(shop['special']['free'], 'DWB-FREE') == (0, False), stock(shop['special']['free'], 'DWB-FREE'))
    inside('stock_settings', 'DWB-FREE', {'use_config_manage_stock': 1, 'manage_stock': 1, 'qty': 3, 'is_in_stock': 1, 'use_config_min_qty': 0, 'min_qty': 5})
    check('the shop does not sell the last five', stock(shop['special']['free'], 'DWB-FREE') == (0, False), stock(shop['special']['free'], 'DWB-FREE'))
    inside('stock_settings', 'DWB-FREE', {'use_config_min_qty': 1, 'min_qty': 0})
inside('stock_settings', 'DWB-FREE', {'use_config_manage_stock': 1, 'manage_stock': 1, 'qty': 0, 'is_in_stock': 1, 'use_config_backorders': 0, 'backorders': 1})
check('sold out, but the shop takes orders', stock(shop['special']['free'], 'DWB-FREE') == uncounted, stock(shop['special']['free'], 'DWB-FREE'))
inside('stock_settings', 'DWB-FREE', {'use_config_manage_stock': 1, 'manage_stock': 1, 'qty': 1000, 'is_in_stock': 1, 'use_config_backorders': 1, 'backorders': 0})

status, answer = summary(SHOPPER, {few: 2})
order = ask('mgm_order_confirm', {'preview_id': answer['preview_id'], 'confirmed': True})[1]
check('stock after an order of two', stock(few, 'DWB-FEW') == (1, True), stock(few, 'DWB-FEW'))
status, answer = summary(SHOPPER, {few: 2})
check('available quantity after the order', status == 409 and answer.get('available') == 1, answer)

if several:
    inside('two_warehouses', {'DWB-ONE': [100, 0], 'DWB-TWO': [0, 40], 'DWB-FEW': [3, 7], 'DWB-FREE': [0, 0]})
    check('two warehouses', stock(few, 'DWB-FEW') == (10, True), stock(few, 'DWB-FEW'))
    check('only in the second warehouse', stock(two, 'DWB-TWO') == (40, True), stock(two, 'DWB-TWO'))
    check('in no warehouse', stock(shop['special']['free'], 'DWB-FREE') == (0, False), stock(shop['special']['free'], 'DWB-FREE'))
    status, answer = summary(SHOPPER, {few: 50})
    check('available quantity of both warehouses', status == 409 and answer.get('available') == 10, answer)
    check('order from both warehouses', summary(SHOPPER, {few: 9})[0] == 200)
    inside('two_warehouses', {})

started = time.time()
status, answer = ask('mgm_product_search', {'query': 'DWB', 'limit': 50})
print(f'search with {len(answer["data"])} products: {time.time() - started:.2f} seconds')
finish()
