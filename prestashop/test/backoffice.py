"""Steps in the PrestaShop back office that the browser tests share. Needs: pip install playwright."""
import os
import re
import urllib.parse


def sign_in(browser, admin, language, email='admin@example.com', **options):
    """Opens the back office. Returns the page and the address of the module list (None in PrestaShop 1.7.0)."""
    page = browser.new_page(**{'viewport': {'width': 1280, 'height': 1000}, 'locale': language, **options})
    page.set_default_timeout(240000)
    page.goto(admin + '/', wait_until='domcontentloaded')
    page.fill('input[type=email], #email', email)
    page.fill('input[type=password]', os.environ['ADMIN_PASSWORD'])
    page.click('button[type=submit], #submit_login')
    page.wait_for_selector('#nav-sidebar, .nav-bar')
    # Every back office page has a link to the module list; PrestaShop adds the token itself.
    return page, next((link for link in links(page) if 'improve/modules/manage' in link or 'AdminModulesSf' in link), None)


def links(page):
    return page.evaluate('[...document.querySelectorAll("a")].map(link => link.href)')


def upload(page, modules, zip_file):
    """Uploads a module ZIP with the button "Upload a module". Returns the answer of PrestaShop."""
    page.goto(modules, wait_until='domcontentloaded')
    page.click('#page-header-desc-configuration-add_module')
    with page.expect_response(lambda response: '/modules/import' in response.url, timeout=240000) as answer:
        page.locator('input.dz-hidden-input').set_input_files(zip_file)
    return answer.value.json()


def configure_address(page, modules):
    """Address behind the button "Configure" of the module."""
    if modules:
        page.goto(modules, wait_until='domcontentloaded')
        # The list shows only some modules of a category, so our own button can be missing in the page. The
        # button of any other module has the same address with another name.
        address = page.locator('a[href*="/action/configure/"], a[href*="&configure="]').first.get_attribute('href')
        address = re.sub(r'(/action/configure/|&configure=)\w+', r'\1dowaba_ai', address)
    else:  # PrestaShop 1.7.0 has another menu
        legacy = next(link for link in links(page) if 'controller=AdminModules&token=' in link)
        address = '&'.join(legacy.split('&')[:2]) + '&configure=dowaba_ai'
    return urllib.parse.urljoin(page.url, address)
