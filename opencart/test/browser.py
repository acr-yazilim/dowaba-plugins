#!/usr/bin/env python3
"""Ayar ekranını gerçek tarayıcıda, mağaza sahibi gibi dener: giriş yapar, düğmeye basar, sonucu ekranda okur.

Kullanım (test/e2e.sh bunu her sürümde kendisi koşar; elle koşmak için önce: bash docker/setup.sh 8080):
    python3 test/browser.py 8080            Chromium ve WebKit, masaüstü ve telefon
    python3 test/browser.py --screenshots   marketing/screenshots/ görsellerini yeniden üretir (8080 açık olmalı)

Gerekli: pip install playwright && playwright install chromium webkit
dowaba.com'a istek gitmez; açılan sekmeye sahte bir sayfa verilir.
"""
import sys
import urllib.parse
from pathlib import Path

from playwright.sync_api import sync_playwright

from e2e import ZIP_ALL, Store

SIZES = {"masaüstü": {"width": 1280, "height": 900}, "telefon": {"width": 390, "height": 844}}
SHOTS = Path(__file__).resolve().parent.parent / "marketing" / "screenshots"


def prepare(port):
    """Eklentiyi sıfırdan kurar; ekran ilk açılıştaki haliyle başlar."""
    store = Store(port)
    store.token = store.login()
    store.remove_everything()
    result = store.install_zip(ZIP_ALL)
    if result.get("error"):
        raise RuntimeError("%d: %s" % (port, result))
    store.install_module()
    return store


def open_settings(browser, store, size, scale=1):
    """Tarayıcıda yönetici girişi yapar ve modüller listesindeki Edit bağlantısının adresini açar."""
    context = browser.new_context(viewport=size, device_scale_factor=scale, locale="en-US")
    context.route("https://dowaba.com/**", lambda route: route.fulfill(status=200, content_type="text/html", body="<title>DoWaba</title>ok"))
    context.set_default_timeout(120_000)  # yüklü makinede sayfa 30 saniyeden geç açılabilir
    page = context.new_page()
    page.goto(store.base + "/admin/", wait_until="domcontentloaded")
    page.fill("input[name=username]", "admin")
    page.fill("input[name=password]", "admin123")
    page.click("button[type=submit]")
    page.wait_for_url("**user_token=**", wait_until="domcontentloaded")
    token = urllib.parse.parse_qs(urllib.parse.urlparse(page.url).query)["user_token"][0]
    page.goto("%s/admin/index.php?route=%s&user_token=%s" % (store.base, store.route, token), wait_until="load")
    return context, page


def test_screen(port):
    store = prepare(port)
    try:
        walk_through(store)
    except Exception as error:  # bir mağazanın çökmesi öteki sonuçları gizlemesin
        store.failed.append("çöktü: %s" % str(error)[:600])
    return store


def walk_through(store):
    check = store.check

    with sync_playwright() as p:
        for engine in ("chromium", "webkit"):
            browser = getattr(p, engine).launch()
            for size_name, size in SIZES.items():
                where = "%s %s: " % (engine, size_name)
                context, page = open_settings(browser, store, size)
                errors = []
                page.on("pageerror", lambda error: errors.append(str(error)))

                button = page.locator("#dwb-connect")
                box = button.bounding_box()
                check(where + "bağlan düğmesi kaydırmadan görünür", box and box["y"] + box["height"] <= size["height"], box)
                visible = [b.inner_text() for b in page.locator("#content .btn-primary").all() if b.is_visible()]
                check(where + "tek ana düğme", visible == ["Connect to DoWaba"], visible)
                check(where + "ayar bölümleri kapalı gelir", not page.locator("#input-status").is_visible() and not page.locator("#dwb-manifest").is_visible())
                content_width = page.evaluate("document.querySelector('#content .container-fluid:last-child').scrollWidth")
                check(where + "içerik ekrana sığar", content_width <= size["width"], content_width)

                # Kayıt bağlantısı
                with context.expect_page() as opened:
                    page.click("#dwb-register")
                check(where + "kayıt bağlantısı", opened.value.url.startswith("https://dowaba.com/admin/login?signup=1&src=opencart&"), opened.value.url)
                opened.value.close()

                # Ana düğme. İlk basıştan sonra anahtar vardır; ekran önce sorar.
                questions = []
                page.on("dialog", lambda dialog: (questions.append(dialog.message), dialog.accept()))
                had_key = page.locator("#dwb-key-prefix").input_value() != "No key yet"
                with context.expect_page() as opened:
                    button.click()
                opened.value.wait_for_url("https://dowaba.com/**")
                url = urllib.parse.urlparse(opened.value.url)
                query, fragment = urllib.parse.parse_qs(url.query), urllib.parse.parse_qs(url.fragment)
                key = fragment.get("k", [""])[0]
                check(where + "DoWaba formu doldurulmuş açılır", url.path == "/admin/connect" and query.get("platform") == ["opencart"]
                      and query["manifest"][0].startswith(store.base) and key.startswith("opc_"), url.path + "?" + url.query)
                check(where + "yeniden bağlamadan önce sorar", bool(questions) == had_key, questions)
                opened.value.close()
                page.wait_for_selector("#dwb-connect-result.alert-success")
                check(where + "sonuç ekranda yazar", "Connect & Import" in page.inner_text("#dwb-connect-result"))
                status, _ = store.api("products", key, {"q": "iphone"})
                check(where + "düğmeden sonra başka adım kalmaz", status == 200, status)

                # Ayarlar: sipariş iznini aç, kaydet, ekran aynı sayfada kalır ve değeri gösterir
                page.click("#dwb-settings > summary")
                page.check("#input-scope-write")
                page.click("#dwb-save")
                page.wait_for_selector("#dwb-success")
                page.click("#dwb-settings > summary")
                check(where + "sipariş izni kaydedilir", page.is_checked("#input-scope-write"))
                page.uncheck("#input-scope-write")
                page.click("#dwb-save")
                page.wait_for_selector("#dwb-success")

                # Denetle: localhost mağazasında sebebi yazar
                page.click("#dwb-check")
                page.wait_for_selector("#dwb-check-result.alert")
                check(where + "yerel mağaza uyarısı", "local address" in page.inner_text("#dwb-check-result"), page.inner_text("#dwb-check-result"))

                # Elle bağlama ve istek kaydı
                page.click("#dwb-manual > summary")
                page.click("#dwb-regenerate")
                page.wait_for_selector("#dwb-key-once", state="visible")
                check(where + "elle üretilen anahtar bir kez görünür", page.locator("#dwb-key-plain").input_value().startswith("opc_"))
                page.click("#dwb-log > summary")
                page.wait_for_selector("#dwb-log-rows td")
                check(where + "istek kaydı dolu", "opc_product_search" in page.inner_text("#dwb-log-rows"), page.inner_text("#dwb-log-rows")[:120])
                check(where + "betik hatası yok", not errors, errors)
                context.close()
            browser.close()


def screenshots():
    """Marketplace sayfası için gerçek ekran görüntüleri (1280 x 720, iki kat çözünürlük)."""
    SHOTS.mkdir(parents=True, exist_ok=True)
    store = prepare(8080)
    with sync_playwright() as p:
        browser = p.chromium.launch()
        _, page = open_settings(browser, store, {"width": 1280, "height": 720}, scale=2)
        page.screenshot(path=SHOTS / "01-connect.png")
        page.click("#dwb-settings > summary")
        page.evaluate("document.querySelector('#dwb-settings').scrollIntoView({block: 'end', behavior: 'instant'})")
        page.screenshot(path=SHOTS / "02-settings.png")
        browser.close()
    print("Yazıldı: %s" % SHOTS)


def main():
    if "--screenshots" in sys.argv:
        return screenshots()
    store = test_screen(int(sys.argv[1]))
    print("OpenCart %s ekran: %d geçti, %d kaldı" % (store.version, store.passed, len(store.failed)), flush=True)
    for line in store.failed:
        print("  KALDI  " + line, flush=True)
    sys.exit(1 if store.failed else 0)


if __name__ == "__main__":
    main()
