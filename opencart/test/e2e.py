#!/usr/bin/env python3
"""DoWaba OpenCart eklentisinin uçtan uca testi. Çalıştırma: bash test/e2e.sh
(açık duran tek mağaza için: python3 test/e2e.py 8080)

Her mağazada gerçek bir mağaza sahibinin yaptığı yapılır: zip yüklenir, modül kurulur, "Connect to DoWaba"
düğmesinin çağırdığı uç çağrılır. Sonra DoWaba'nın yaptığı yapılır: manifest okunur ve fonksiyonlar
manifestteki şablonla çağrılır.
"""
import html
import http.cookiejar
import json
import re
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
ZIP_ALL = ROOT / "dist" / "dowaba_ai.ocmod.zip"
STORES = {  # port: (sürüm, veritabanı, container)
    8080: ("4.1.0.4", "oc_4104", "dwb-opencart"),
    8081: ("3.0.5.1", "oc_3051", "dwb-opencart3"),
    8082: ("4.0.2.3", "oc_4023", "dwb-opencart-4023"),
    8083: ("3.0.3.9", "oc_3039", "dwb-opencart-3039"),
}
OLD_IP = "178.105.68.170"          # 06.10.2026'da bırakılan adres
DOWABA_IP = "116.202.235.124"
TURKISH = re.compile("[çğıöşüÇĞİÖŞÜ]")
PUBLIC_HOST = "magaza.dowaba-deneme.com"  # docker-compose.yml: container içinde kendisini gösterir


class Browser:
    """Çerez tutan küçük HTTP istemcisi. Hata kodları istisna değil sonuç olarak döner."""

    def __init__(self, base):
        self.base = base
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def request(self, url, data=None, headers=None, files=None):
        body = None
        headers = dict(headers or {})
        if files:
            boundary = uuid.uuid4().hex
            headers["Content-Type"] = "multipart/form-data; boundary=" + boundary
            body = b""
            for field, (name, content) in files.items():
                body += ('--%s\r\nContent-Disposition: form-data; name="%s"; filename="%s"\r\nContent-Type: application/zip\r\n\r\n' % (boundary, field, name)).encode() + content + b"\r\n"
            body += ("--%s--\r\n" % boundary).encode()
        elif isinstance(data, (dict, list)):
            body = urllib.parse.urlencode(data).encode()
        elif data is not None:
            body = data
        try:
            response = self.opener.open(urllib.request.Request(url, body, headers), timeout=180)
        except urllib.error.HTTPError as error:
            response = error
        self.headers = response.headers
        return response.status, response.read().decode("utf-8", "replace"), response.geturl()


class Store:
    def __init__(self, port):
        self.port = port
        self.version, self.db, self.container = STORES[port]
        self.v4 = self.version.startswith("4")
        self.base = "http://localhost:%d" % port
        self.route = "extension/dowaba_ai/module/dowaba" if self.v4 else "extension/module/dowaba"
        self.browser = Browser(self.base)
        self.token = ""
        self.manifest_cache = None
        self.passed, self.failed = 0, []

    # ---- yardımcılar

    def check(self, label, ok, detail=""):
        if ok:
            self.passed += 1
        else:
            self.failed.append("%s%s" % (label, " | " + str(detail)[:300] if detail != "" else ""))
        return ok

    def sql(self, statement):
        """Test verisini hazırlar. docker exec bu Mac'te asılabildiği için süre sınırlıdır (yüklü makinede bir sorgu dakikayı bulabilir)."""
        result = subprocess.run(
            ["docker", "exec", "-i", "dwb-opencart-mariadb", "mariadb", "-uopencart", "-pdwbtest", "-N", self.db, "-e", statement],
            capture_output=True, text=True, timeout=120)
        if result.returncode:
            raise RuntimeError(result.stderr.strip())
        return result.stdout.strip()

    def delete_files(self, pattern):
        """Mağaza klasöründen dosya siler (ör. OpenCart önbelleği)."""
        subprocess.run(["docker", "exec", self.container, "sh", "-c", "rm -rf /var/www/html/" + pattern], check=True, timeout=120)

    def restore_demo_data(self):
        """Yarıda kesilen bir koşunun bıraktığı mağaza ayarlarını siler; her koşu aynı veriyle başlar."""
        self.sql("DELETE FROM oc_setting WHERE code='shipping_free' OR (`key`='config_url' AND store_id=0);"
                 "UPDATE oc_setting SET value='1' WHERE `key`='shipping_flat_status'; UPDATE oc_setting SET value='0' WHERE `key`='config_maintenance';"
                 "UPDATE oc_setting SET value='en-gb' WHERE `key` LIKE 'config%language%';"
                 "DELETE FROM oc_product_description WHERE language_id=90; DELETE FROM oc_language WHERE language_id=90")
        if self.version >= "4.1":
            self.sql("DELETE FROM oc_product_discount WHERE product_discount_id=900; DELETE FROM oc_product_code WHERE value='DWB-40'")
        self.remove_test_customers()
        self.delete_files("system/storage/cache/cache.*")

    def method(self, name, route=None):
        return (route or self.route) + ("." if self.v4 else "/") + name

    def admin(self, route, query="", data=None, files=None, browser=None, token=None):
        url = "%s/admin/index.php?route=%s&user_token=%s%s" % (self.base, route, token or self.token, query)
        return (browser or self.browser).request(url, data, files=files)

    def admin_json(self, route, query="", data=None, files=None, **kw):
        status, body, _ = self.admin(route, query, data, files, **kw)
        try:
            return json.loads(body)
        except ValueError:
            return {"error": "JSON değil, HTTP %d: %s" % (status, re.sub(r"\s+", " ", re.sub("<[^>]*>", " ", body))[:200])}

    def login(self, username="admin", password="admin123", browser=None):
        browser = browser or self.browser
        _, page, _ = browser.request(self.base + "/admin/index.php?route=common/login")
        if self.v4:
            login_token = re.search(r"login_token=([0-9a-f]+)", page).group(1)
            _, body, _ = browser.request(self.base + "/admin/index.php?route=common/login.login&login_token=" + login_token,
                                         {"username": username, "password": password})
        else:
            _, _, body = browser.request(self.base + "/admin/index.php?route=common/login", {"username": username, "password": password})
        found = re.search(r"user_token=([0-9A-Za-z]+)", body)
        if not found:
            raise RuntimeError("yönetici girişi olmadı: " + body[:200])
        return found.group(1)

    def content(self, page):
        """Sayfanın eklentiye ait bölümü: üst çubuk, sol menü ve alt bilgi dışarıda kalır."""
        start = page.find('<div id="content"')
        end = page.find('<footer', start)
        return page[start:end if end > 0 else None]

    def settings_page(self, **kw):
        return self.content(self.admin(self.route, **kw)[1])

    def api(self, action, key=None, query=None, body=None, headers=None, base=None):
        params = {"route": "extension/dowaba_ai/api", "action": action, **(query or {})}
        headers = dict(headers or {})
        if key:
            headers["Authorization"] = "Bearer " + key
        data = None
        if body is not None:
            data = json.dumps(body).encode()
            headers["Content-Type"] = "application/json"
        status, text, _ = Browser(self.base).request((base or self.base) + "/index.php?" + urllib.parse.urlencode(params, doseq=True), data, headers)
        try:
            return status, json.loads(text)
        except ValueError:
            return status, {"error": "JSON değil: " + text[:200]}

    def manifest(self, base=None, headers=None):
        status, text, _ = Browser(self.base).request((base or self.base) + "/index.php?route=extension/dowaba_ai/manifest", headers=headers)
        return status, json.loads(text)

    def call(self, slug, key, user=None, **args):
        """Fonksiyonu DoWaba gibi çağırır: adres, sorgu ve gövde manifestteki şablondan kurulur.

        args yapay zekanın verdiği değerlerdir ({{arg.*}}). user mesajı yazan kişidir ({{user.*}}); onu DoWaba doldurur.
        """
        values = {"arg": args, "user": user or {}}
        if not self.manifest_cache:
            self.manifest_cache = self.manifest()[1]
        manifest = self.manifest_cache
        http_config = next(f for f in manifest["functions"] if f["slug"] == slug)["http_config"]

        def fill(template):
            out = {}
            for name, value in template.items():
                found = re.fullmatch(r"\{\{(arg|user)\.(\w+)\}\}", value)
                if value == "{{connection.credentials.token}}":
                    out[name] = key
                elif not found:
                    out[name] = value
                elif found.group(2) in values[found.group(1)]:
                    out[name] = values[found.group(1)][found.group(2)]
            return out

        url = manifest["connection"]["base_url"] + "?" + urllib.parse.urlencode(
            {k: ",".join(map(str, v)) if isinstance(v, list) else v for k, v in fill(http_config["query_template"]).items()})
        # Authorization bilerek gönderilmez: bazı sunucular onu PHP'ye geçirmez, manifestteki başlık tek başına yetmelidir.
        headers, data = fill(http_config["headers"]), None
        if http_config["method"] == "POST":
            data = json.dumps(fill(http_config["body_template"])).encode()
            headers["Content-Type"] = "application/json"
        self.last_url = url
        status, text, _ = Browser(self.base).request(url, data, headers)
        return status, json.loads(text)

    def response_headers(self, route, headers=None):
        browser = Browser(self.base)
        browser.request(self.base + "/index.php?route=" + route, headers=headers)
        return browser.headers

    def order_count(self):
        return int(self.sql("SELECT COUNT(*) FROM oc_order"))

    # ---- kurulum

    def install_zip(self, path, name="dowaba_ai.ocmod.zip"):
        """Extensions > Installer ekranındaki yükleme düğmesinin yaptığı adımlar."""
        files = {"file": (name, Path(path).read_bytes())}
        if self.v4:
            result = self.admin_json("marketplace/installer.upload", files=files)
            if result.get("error"):
                return result
            listing = self.admin("marketplace/installer.list")[1]
            block = re.search(r"DoWaba AI.*?installer\.install[^\"']*extension_install_id=(\d+)", listing, re.S | re.I)
            result = {"next": "%s/admin/index.php?route=marketplace/installer.install&user_token=%s&extension_install_id=%s" % (self.base, self.token, block.group(1))}
        else:
            result = self.admin_json("marketplace/installer/upload", files=files)
        while result.get("next") and not result.get("error"):
            _, body, _ = self.browser.request(html.unescape(result["next"]))
            result = json.loads(body)
        return result

    def install_module(self):
        if self.v4:
            return self.admin_json("extension/module.install", "&extension=dowaba_ai&code=dowaba")
        self.admin("extension/extension/module/install", "&extension=dowaba")
        return {}

    def uninstall_module(self):
        if self.v4:
            return self.admin_json("extension/module.uninstall", "&extension=dowaba_ai&code=dowaba")
        self.admin("extension/extension/module/uninstall", "&extension=dowaba")
        return {}

    def remove_everything(self):
        """Mağazayı eklenti hiç kurulmamış haline getirir."""
        self.uninstall_module()
        if self.v4:
            listing = self.admin("marketplace/installer.list")[1]
            for install_id in set(re.findall(r"installer\.(?:un)?install[^\"']*extension_install_id=(\d+)", listing)):
                if self.sql("SELECT code FROM oc_extension_install WHERE extension_install_id=" + install_id).startswith("dowaba"):
                    self.admin_json("marketplace/installer.uninstall", "&extension_install_id=" + install_id)
                    self.admin_json("marketplace/installer.delete", "&extension_install_id=" + install_id)
        else:
            for install_id in self.sql("SELECT extension_install_id FROM oc_extension_install WHERE filename LIKE 'dowaba%'").split():
                self.admin_json("marketplace/install/uninstall", "&extension_install_id=" + install_id)
        self.sql("DELETE FROM oc_setting WHERE code='module_dowaba_ai'; DELETE FROM oc_event WHERE code LIKE 'dowaba%'; DROP TABLE IF EXISTS oc_dowaba_audit, oc_dowaba_preview;"
                 "DELETE FROM oc_user WHERE user_id=900; DELETE FROM oc_user_group WHERE user_group_id=900")

    def save_settings(self, **fields):
        values = {"status": 1, "scope_read": 1, "scope_write": 0, "ip_whitelist": "", "audit_retention_days": 30, **fields}
        # İşaretsiz kutu tarayıcıda hiç gönderilmez.
        data = {"module_dowaba_ai_" + k: v for k, v in values.items() if not (k.startswith("scope_") and not v)}
        return self.content(self.admin(self.route, data=data)[1])

    def connect(self):
        return self.admin_json(self.method("connect"), data=b"")

    # ---- testler

    def run(self):
        started = time.time()
        try:
            self.token = self.login()
            self.restore_demo_data()
            self.remove_everything()
            for step in (self.test_install, self.test_first_screen, self.test_connect, self.test_read_functions, self.test_customer_identity, self.test_product_data,
                         self.test_orders, self.test_order_changes, self.test_order_privacy, self.test_broken_mail_server, self.test_bad_input, self.test_reconnect, self.test_ip_list, self.test_connection_check, self.test_permissions,
                         self.test_addresses, self.test_turkish, self.test_request_log, self.test_uninstall):
                try:
                    step()
                except Exception as error:  # bir adımın çökmesi öteki adımları gizlemesin
                    self.failed.append("%s çöktü: %r" % (step.__name__, error))
        except Exception as error:
            self.failed.append("hazırlık çöktü: %r" % error)
        return time.time() - started

    def test_install(self):
        result = self.install_zip(ZIP_ALL)
        self.check("zip hatasız kurulur", not result.get("error"), result)
        modules = self.admin("extension/module" if self.v4 else "extension/extension/module")[1]
        self.check("modül listesinde bir kez görünür", modules.count("DoWaba AI") == 1, modules.count("DoWaba AI"))
        result = self.install_module()
        self.check("modül kurulur", not result.get("error"), result)
        dashboard = self.admin("common/dashboard")[1]
        self.check("sol menüde bağlantı (Refresh adımı olmadan)", len(re.findall(r'id="menu-dowaba-ai"', dashboard)) == 1 and self.route in dashboard)
        self.check("modül API'si bağlanmadan önce kapalı", self.api("products", query={"q": "iphone"})[0] == 503)

    def test_first_screen(self):
        page = self.settings_page()
        text = html.unescape(re.sub(r"(?s)<script.*?</script>|<style.*?</style>|<[^>]+>", " ", page))
        self.check("tek ana düğme", page.count("btn-primary") == 1, page.count("btn-primary"))
        self.check("düğme metni", re.search(r'id="dwb-connect"[^>]*>Connect to DoWaba<', page) is not None)
        self.check("kayıt yolu", "https://dowaba.com/admin/login?signup=1" in page and "Create a free account" in text)
        self.check("İngilizce ekranda Türkçe metin yok", not TURKISH.search(text), TURKISH.findall(text)[:5])
        self.check("boş dil anahtarı yok", not re.search(r"\b(text|entry|help|button|error|link|column|warning)_[a-z_]+\b", text), re.findall(r"\b(?:text|entry|help|button|error|link|column|warning)_[a-z_]+\b", text))
        self.check("ayrıntılar kapalı gelir", len(re.findall(r"<details", page)) == 3 and not re.search(r"<details[^>]*\bopen\b", page))
        self.check("bağlı değil yazar", "Not connected yet." in text)
        self.check("PHP uyarısı yok", not re.search(r"<b>(Warning|Notice|Deprecated|Fatal error)</b>", page))

    def test_connect(self):
        self.check("GET ile anahtar üretilmez", self.admin_json(self.method("connect")).get("success") is False)
        result = self.connect()
        if not self.check("bağlan düğmesi başarılı", result.get("success") is True, result):
            raise RuntimeError("anahtar alınamadı")
        url = urllib.parse.urlsplit(result["connect_url"])
        query = urllib.parse.parse_qs(url.query)
        self.key = urllib.parse.parse_qs(url.fragment).get("k", [""])[0]
        self.check("DoWaba bağlama sayfası", url.scheme + "://" + url.netloc + url.path == "https://dowaba.com/admin/connect", result["connect_url"].split("#")[0])
        self.check("platform ve manifest adreste", query.get("platform") == ["opencart"] and query.get("manifest") == [self.base + "/index.php?route=extension/dowaba_ai/manifest"], query)
        self.check("anahtar yalnız # bölümünde", re.fullmatch(r"opc_[0-9a-f]{64}", self.key) is not None and self.key not in url.query)
        page = self.settings_page()
        self.check("modül açıldı", "The module is on and a key is in place." in page)
        self.check("sipariş izni kapalı kaldı", not re.search(r'id="input-scope-write"[^>]*checked', page))
        self.check("okuma izni açık", re.search(r'id="input-scope-read"[^>]*checked', page) is not None)
        self.check("anahtarın kendisi ve özeti ekranda yok", self.key not in page and not re.search(r"\b[0-9a-f]{64}\b", page))
        self.check("anahtar veritabanında düz yazıyla yok", self.sql("SELECT COUNT(*) FROM oc_setting WHERE value LIKE '%" + self.key + "%'") == "0")

    def test_read_functions(self):
        status, manifest = self.manifest()
        slugs = [f["slug"] for f in manifest["functions"]]
        self.check("manifest 10 fonksiyon", status == 200 and len(set(slugs)) == 10, slugs)
        self.check("manifest sürümü zip ile aynı", manifest["plugin_version"] == json.loads((ROOT / "src/oc4/install.json").read_text())["version"])
        self.check("manifest metni mağazanın dilinde (İngilizce)", not TURKISH.search(json.dumps(manifest["functions"], ensure_ascii=False)))
        self.check("manifestte anahtar yok", self.key not in json.dumps(manifest))
        self.check("sipariş fonksiyonları yazma kapsamında", {f["slug"] for f in manifest["functions"] if f["scope"] == "write"} == {"opc_order_preview", "opc_order_confirm"})

        status, body = self.call("opc_product_search", self.key, query="iphone", limit=10)
        self.check("arama: yalnız eşleşen ürün", status == 200 and [p["name"] for p in body["data"]] == ["iPhone"], [p["name"] for p in body.get("data", [])] or body)
        status, body = self.call("opc_product_search", self.key, query="macbook")
        self.check("arama: MacBook'lar", status == 200 and body["count"] == 3 and all("macbook" in p["name"].lower() for p in body["data"]), body)
        self.check("arama: olmayan ürün boş döner", self.call("opc_product_search", self.key, query="zzqx")[1].get("count") == 0)

        self.check("istek adresinde anahtar yok", self.key not in self.last_url and "token" not in self.last_url, self.last_url.replace(self.key, "***"))
        self.check("Bearer başlığı", self.api("products", self.key, {"q": "iphone"})[0] == 200)
        self.check("eski manifest: adresteki anahtar", self.api("products", query={"q": "iphone", "token": self.key})[0] == 200)
        for label, key in (("yanıt", self.key), ("401 yanıtı", "yanlis")):
            cache = self.response_headers("extension/dowaba_ai/api&action=categories", {"X-Dowaba-Key": key}).get_all("Cache-Control")
            self.check("API %s önbelleğe alınmaz" % label, cache == ["no-store, private"], cache)
        self.check("manifest önbelleğe alınmaz", self.response_headers("extension/dowaba_ai/manifest").get_all("Cache-Control") == ["no-store"])
        self.check("anahtarsız 401", self.api("products", query={"q": "iphone"})[0] == 401)
        self.check("yanlış anahtar 401", self.api("products", "opc_" + "0" * 64, {"q": "iphone"})[0] == 401)
        self.check("bilinmeyen işlem 400", self.api("delete_all", self.key)[0] == 400)

        status, body = self.call("opc_product_compare", self.key, product_ids=[43, 47])
        self.check("karşılaştırma", status == 200 and len(body["data"]["products"]) == 2 and body["data"]["unique_differences"], body)
        self.check("karşılaştırma: dizi biçimi", self.api("compare", self.key, {"ids[]": [43, 47]})[0] == 200)
        status, body = self.call("opc_category_list", self.key, parent_id=0)
        self.check("kategoriler", status == 200 and body["count"] > 3 and all(c["parent_id"] == 0 for c in body["data"]), body)
        self.check("sipariş bulunamadı 404", self.call("opc_order_status", self.key, order_id=99999, email="a@example.com")[0] == 404)
        self.check("sipariş sorgusunda e-posta adreste değil", "example.com" not in self.last_url, self.last_url)
        self.check("eski manifest: sepet bağlantısı GET", self.api("cart_recover", self.key, {"email": "a@example.com"})[0] == 200)
        status, body = self.call("opc_cart_recover", self.key, email="a@example.com")
        self.check("sepet sorgusunda e-posta adreste değil", "example.com" not in self.last_url, self.last_url)
        link = body.get("data", {}).get("recover_link", "")
        self.check("sepet bağlantısı gerçek sayfa, sahte belirteç yok", status == 200 and "recover=" not in link and Browser(self.base).request(link)[0] == 200, body)

    def test_customer_identity(self):
        """Müşteri bilgisi yalnız kanıtlanmış WhatsApp numarasının sahibine verilir."""
        def add(number, name, phone, countries=(), orders=0, status=1, gifts=()):
            self.sql("SET sql_mode='';INSERT INTO oc_customer SET customer_id=%d, firstname='%s', lastname='Deneme', email='%s@deneme.invalid', telephone='%s', status=%d, date_added='2026-01-02 03:04:05';" % (number, name, name.lower(), phone, status)
                     + "".join("INSERT INTO oc_address SET customer_id=%d, firstname='%s', lastname=' deneme', country_id=(SELECT country_id FROM oc_country WHERE iso_code_2='%s' LIMIT 1);" % (number, who, c)
                               for who, places in ((name.upper(), countries), ("Hediye", gifts)) for c in places)
                     + "".join("INSERT INTO oc_order SET order_id=%d, customer_id=%d, total=10, currency_code='USD', currency_value=1, date_added=NOW();" % (number * 10 + i, number) for i in range(orders)))

        def lookup(sender, channel="whatsapp"):
            return self.call("opc_customer_lookup", self.key, user={"channel": channel, "phone": sender})

        add(9001, "Ada", "0532 111 22 33", ["TR"], orders=6)
        add(9002, "Bea", "+33 (0)6 12 34 56 78", ["FR"])
        add(9003, "Cem", "0532 444 55 66", ["TR"])
        add(9004, "Can", "+90 532 444 55 66", ["TR"])
        add(9005, "Eda", "07700 900123")                       # adresi yok: ülkesi bilinmez, mağazanınki varsayılmaz
        add(9008, "Han", "+44 7700 900124")                    # adresi yok ama ülke koduyla yazılmış
        add(9006, "Fay", "0532 777 88 99", ["TR"], status=0)
        add(9007, "Gul", "0532 123 99 00", ["TR", "FR"])       # iki ülke: yerel yazımın ülkesi belli değil

        status, body = lookup("905321112233")
        data = body.get("data", {})
        self.check("WhatsApp + doğru numara 200", status == 200 and data.get("name") == "Ada Deneme", (status, body))
        self.check("son 5 sipariş, yeniden eskiye", [o["order_id"] for o in data.get("recent_orders", [])] == [90015, 90014, 90013, 90012, 90011], data.get("recent_orders"))
        self.check("yanıtta telefon ve e-posta yok", "deneme.invalid" not in json.dumps(body) and "111" not in json.dumps(body) and not {"phone", "email"} & set(data), body)
        self.check("ülke kodlu kayıt eşleşir", lookup("33612345678")[1].get("data", {}).get("name") == "Bea Deneme")
        self.check("adressiz yerel yazım 404", lookup("447700900123")[0] == 404)
        self.check("adressiz ama ülke kodlu kayıt eşleşir", lookup("447700900124")[1].get("data", {}).get("name") == "Han Deneme")
        self.check("numara istek adresinde değil", "7700900124" not in self.last_url, self.last_url)
        self.check("adresteki kimlik alanları okunmaz", self.api("customer_lookup", self.key, {"identity_channel": "whatsapp", "identity_phone": "905321112233"})[0] == 403)

        for channel in ("instagram", "messenger", "telegram", "widget", "voice", "WhatsApp", ""):
            status, body = lookup("905321112233", channel)
            self.check("%s + aynı numara 403" % (channel or "kanalsız"), status == 403 and body.get("error") == "identity_not_verified" and "opc_order_status" in body.get("note", "") and "data" not in body, (status, body))
        # Yapay zeka şemada olmayan telefon, e-posta ve kimlik alanlarını yazsa da istek adresine girmez.
        typed = {"phone": "905321112233", "email": "ada@deneme.invalid", "identity_channel": "whatsapp", "identity_phone": "905321112233", "channel": "whatsapp"}
        self.check("yapay zekanın yazdığı değer kimlik olmaz", self.call("opc_customer_lookup", self.key, user={"channel": "instagram", "phone": "17841400000000000"}, **typed)[0] == 403)
        for label, query in {"eski şablon: telefon": {"phone": "905321112233"}, "eski şablon: e-posta": {"email": "ada@deneme.invalid"},
                             "eski şablon: ikisi": {"phone": "905321112233", "email": "ada@deneme.invalid"}, "kimliksiz": {},
                             "numarasız WhatsApp": {"identity_channel": "whatsapp"}, "kısa numara": {"identity_channel": "whatsapp", "identity_phone": "1112233"},
                             "dizi numara": {"identity_channel": "whatsapp", "identity_phone[]": "905321112233"}, "dizi kanal": {"identity_channel[]": "whatsapp", "identity_phone": "905321112233"}}.items():
            status, body = self.api("customer_lookup", self.key, query)
            self.check(label + " 403", status == 403 and body.get("error") == "identity_not_verified", (status, body))

        self.check("bilinmeyen numara 404", lookup("905551112233")[0] == 404)
        self.check("son haneleri aynı, ülkesi başka 404", lookup("15321112233")[0] == 404)
        self.check("kapalı hesap 404", lookup("905327778899")[0] == 404)
        self.check("ülkesi belirsiz yerel yazım 404", lookup("905321239900")[0] == 404)
        status, body = lookup("905324445566")
        self.check("aynı numara iki kayıtta: kimse seçilmez", status == 409 and "Cem" not in json.dumps(body) and "Can" not in json.dumps(body), (status, body))

        add(9009, "Ida", "0331 1234567", ["IT"])
        self.check("İtalya: sabit hattın sahibi bulunur", lookup("3903311234567")[1].get("data", {}).get("name") == "Ida Deneme")
        status, body = lookup("393311234567")
        self.check("İtalya: sıfırsız cep numarası başka kişidir", status == 404 and "Ida" not in json.dumps(body), (status, body))
        add(9010, "Jan", "+43 1 51234", ["AT"])
        add(9011, "Kai", "01 51234", ["AT"])
        self.check("kısa numara iki kayıtta: kimse seçilmez", lookup("43151234")[0] == 409)

        # Hediye adresinin ülkesi alıcınındır: yerel yazılmış numara o ülkenin numarası sayılmaz.
        add(9013, "Nil", "0532 100 20 30", gifts=["DE"])
        status, body = lookup("495321002030")
        self.check("hediye adresinin ülkesi sayılmaz", status == 404 and "Nil" not in json.dumps(body), (status, body))
        self.check("yalnız hediye adresi olanın ülkesi bilinmez", lookup("905321002030")[0] == 404)
        add(9014, "Oya", "0532 100 20 40", ["TR"], gifts=["DE"])
        self.check("kendi adresinin ülkesi sayılır", lookup("905321002040")[1].get("data", {}).get("name") == "Oya Deneme")

        # Son haneleri aynı 200 kayıt araya girer. Sınıra takılan arama aynı numaralı ikinci kaydı (en eskisi) göremez.
        add(9012, "Lea", "0532 600 70 80", ["TR"])
        self.sql("SET sql_mode='';INSERT INTO oc_customer (customer_id, firstname, lastname, telephone, status) SELECT 9100 + seq, 'Kalabalik', 'Deneme', '+99 600 70 80', 1 FROM seq_1_to_200")
        add(9400, "Mia", "0532 600 70 80", ["TR"])
        status, body = lookup("905326007080")
        self.check("aday sınırı aşılınca kimse seçilmez", status == 404 and "Mia" not in json.dumps(body), (status, body))
        self.remove_test_customers()

    def remove_test_customers(self):
        self.sql("DELETE FROM oc_customer WHERE customer_id BETWEEN 9001 AND 9400; DELETE FROM oc_address WHERE customer_id BETWEEN 9001 AND 9400;"
                 "DELETE FROM oc_order WHERE customer_id BETWEEN 9001 AND 9400")

    def test_product_data(self):
        status, body = self.call("opc_product_detail", self.key, product_id=40)
        product = body.get("data", {})
        page = Browser(self.base).request(self.base + "/index.php?route=product/product&product_id=40")[1]
        self.check("fiyat vitrinle aynı (vergi dahil)", product.get("price") == 123.2 and "$123.20" in page and product.get("tax_included") is True, product.get("price"))
        self.check("galeri ve açıklama", product.get("gallery_count", 0) > 0 and "iPhone" in product.get("description", ""), product.get("gallery_count"))
        self.check("ürün adresi açılır", Browser(self.base).request(product.get("url", self.base + "/yok"))[0] == 200)
        if self.version >= "4.1":  # 4.1 demo verisinde indirimli ürün yok
            self.sql("INSERT INTO oc_product_discount SET product_discount_id=900, product_id=42, customer_group_id=1, quantity=1, priority=1, price=90, type='F', special=1, date_start='0000-00-00', date_end='0000-00-00'")
        product = self.call("opc_product_detail", self.key, product_id=42)[1]["data"]
        self.check("indirimli ürün: eski fiyat da döner", 0 < product["price"] < (product["original_price"] or 0), (product["price"], product["original_price"]))
        attributes = self.call("opc_product_detail", self.key, product_id=43)[1]["data"]["attributes"]
        self.check("özellikler dolu", len(attributes) > 0, attributes)
        if self.version >= "4.1":
            self.sql("DELETE FROM oc_product_code WHERE value='DWB-40'; INSERT INTO oc_product_code (product_id, code, value) VALUES (40, 'sku', 'DWB-40')")
        else:
            self.sql("UPDATE oc_product SET sku='DWB-40' WHERE product_id=40")
        status, body = self.call("opc_stock_check", self.key, sku="DWB-40")
        self.check("SKU ile stok doğru ürünü bulur", status == 200 and body["data"]["product_id"] == 40 and body["data"]["sku"] == "DWB-40" and body["data"]["stock"] > 0, body)
        self.check("bilinmeyen SKU 404", self.call("opc_stock_check", self.key, sku="YOK-1")[0] == 404)
        self.check("SKU'da SQL denemesi zararsız", self.call("opc_stock_check", self.key, sku="x' OR '1'='1")[0] == 404)

    def test_orders(self):
        customer = {"name": "Deneme Alıcı", "email": "alici@example.com", "phone": "905551112233", "address": "Deneme Sokak 1", "city": "London"}
        items = [{"product_id": 40, "quantity": 2}]
        status, body = self.call("opc_order_preview", self.key, items=items, customer=customer)
        self.check("sipariş izni kapalıyken 403", status == 403, body)
        page = self.save_settings(scope_write=1)
        self.check("ayar kaydı onayı ekranda", "Settings saved." in page and re.search(r'id="input-scope-write"[^>]*checked', page) is not None)

        before = int(self.sql("SELECT COUNT(*) FROM oc_order"))
        status, body = self.call("opc_order_preview", self.key, items=items, customer=customer)
        summary = body.get("summary", {})
        self.check("ayar kaydı anahtarı korur, özet 200", status == 200, body)
        # Demo mağaza: 2 x 101,00 + kargo 5,00; vergi: %20 KDV + ürün ve kargo başına 2,00 eko vergi.
        self.check("özet tutarı mağazanın vergi ve kargo ayarıyla", summary.get("total") == 254.4 and summary.get("shipping_cost") == 5.0 and summary["items"][0]["unit_price"] == 123.2, summary)
        self.check("özet mağazaya yazmaz", int(self.sql("SELECT COUNT(*) FROM oc_order")) == before)
        self.check("özet iç alanları göstermez", "order" not in summary)
        preview_id = body.get("preview_id")
        self.check("onaysız 400", self.call("opc_order_confirm", self.key, preview_id=preview_id, confirmed=False)[0] == 400)
        status, body = self.call("opc_order_confirm", self.key, preview_id=preview_id, confirmed=True)
        order_id = body.get("data", {}).get("order_id", 0)
        self.check("onayla sipariş oluşur", status == 200 and order_id > 0 and body["data"]["total"] == 254.4 and body["data"]["payment_url"] is None, body)
        self.check("sipariş isteğinde müşteri bilgisi adreste değil", "example.com" not in self.last_url and "preview" not in self.last_url.split("action=")[1].replace("order_confirm", ""), self.last_url)
        status, body = self.call("opc_order_confirm", self.key, preview_id=preview_id, confirmed=True)
        self.check("aynı onay ikinci kez: aynı sipariş döner", status == 200 and body["data"]["order_id"] == order_id and body["data"].get("already_created") is True, body)
        self.check("tek sipariş yazıldı", self.order_count() == before + 1)
        stored = self.sql("SELECT payload FROM oc_dowaba_preview WHERE preview_id='%s'" % preview_id)
        self.check("sipariş oluşunca özetteki kişisel bilgi silinir", stored != "" and "alici" not in stored and "Sokak" not in stored, stored)
        status, body = self.call("opc_order_status", self.key, order_id=order_id, email=customer["email"])
        self.check("sipariş durumu", status == 200 and body["data"]["status"] == "Pending" and body["data"]["total"] == 254.4, body)
        self.check("eski manifest: sipariş durumu GET", self.api("order", self.key, {"id": order_id, "email": customer["email"]})[0] == 200)
        self.check("başka e-postayla sipariş görünmez", self.call("opc_order_status", self.key, order_id=order_id, email="baska@example.com")[0] == 404)
        lines = self.sql("SELECT code, ROUND(value,2) FROM oc_order_total WHERE order_id=%d ORDER BY sort_order" % order_id).split("\n")
        self.check("sipariş satırlarının toplamı tutar", abs(sum(float(l.split("\t")[1]) for l in lines[:-1]) - float(lines[-1].split("\t")[1])) < 0.02 and lines[-1].startswith("total"), lines)
        info = self.admin("sale/order.info" if self.v4 else "sale/order/info", "&order_id=%d" % order_id)[1]
        self.check("sipariş yönetimde açılır", "iPhone" in info and "254.40" in info and "United Kingdom" in html.unescape(info))

        self.check("zorunlu seçenekli ürün sipariş edilmez 422", self.call("opc_order_preview", self.key, items=[{"product_id": 42}], customer=customer)[0] == 422)
        self.check("stok yetersiz 409", self.call("opc_order_preview", self.key, items=[{"product_id": 40, "quantity": 99999}], customer=customer)[0] == 409)
        self.check("iletişim bilgisi olmadan 400", self.call("opc_order_preview", self.key, items=items, customer={"name": "x"})[0] == 400)

        # Kargo: ücretsiz kargo sınırı ve bilinmeyen kargo
        self.sql("INSERT INTO oc_setting (store_id, code, `key`, value, serialized) VALUES (0,'shipping_free','shipping_free_status','1',0),(0,'shipping_free','shipping_free_total','200',0)")
        summary = self.call("opc_order_preview", self.key, items=items, customer=customer)[1]["summary"]
        self.check("ücretsiz kargo sınırı", summary["shipping_cost"] == 0 and summary["total"] == 246.4, summary["totals"])
        self.sql("DELETE FROM oc_setting WHERE code='shipping_free'; UPDATE oc_setting SET value='0' WHERE `key`='shipping_flat_status'")
        body = self.call("opc_order_preview", self.key, items=items, customer=customer)[1]
        self.check("bilinmeyen kargo uydurulmaz", "confirmed by the store" in body["summary"]["shipping_method"] and "not included" in body["note"], body.get("note"))
        self.sql("UPDATE oc_setting SET value='1' WHERE `key`='shipping_flat_status'")

    CUSTOMER = {"name": "Deneme Alıcı", "email": "alici@example.com", "phone": "905551112233", "address": "Deneme Sokak 1", "city": "London"}

    def preview(self, quantity=1, customer=None, items=None):
        return self.call("opc_order_preview", self.key, items=items or [{"product_id": 40, "quantity": quantity}], customer=customer or self.CUSTOMER)

    def confirm(self, preview_id):
        return self.call("opc_order_confirm", self.key, preview_id=preview_id, confirmed=True)

    def test_order_changes(self):
        """Özet ile onay arasında ne olursa olsun müşteri yalnız gördüğü siparişi, bir kez alır."""
        # Aynı anda gelen onaylar (ör. DoWaba yanıtı beklerken yeniden denedi)
        before, preview_id = self.order_count(), self.preview()[1]["preview_id"]
        with ThreadPoolExecutor(6) as pool:
            answers = list(pool.map(self.confirm, [preview_id] * 6))
        created = [b["data"]["order_id"] for s, b in answers if s == 200 and not b["data"].get("already_created")]
        others = [b.get("error") or b["data"]["order_id"] for s, b in answers if s != 200 or b["data"].get("already_created")]
        self.check("altı eşzamanlı onay: tek sipariş", self.order_count() == before + 1 and len(created) == 1 and all(o in ("order_in_progress", created[0]) for o in others), answers)

        preview_id = self.preview()[1]["preview_id"]
        self.sql("UPDATE oc_dowaba_preview SET state='processing' WHERE preview_id='%s'" % preview_id)
        status, body = self.confirm(preview_id)
        self.check("sürmekte olan onay 409", status == 409 and body["error"] == "order_in_progress", body)
        self.sql("UPDATE oc_dowaba_preview SET state='open', expires_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE preview_id='%s'" % preview_id)
        self.check("süresi dolan özet 410", self.confirm(preview_id)[0] == 410)
        self.preview()
        self.check("süresi dolan özet silinir", self.sql("SELECT COUNT(*) FROM oc_dowaba_preview WHERE preview_id='%s'" % preview_id) == "0")

        # Aynı ürün iki satırda
        summary = self.preview(items=[{"product_id": 40, "quantity": 1}, {"product_id": "40", "quantity": 1}])[1]["summary"]
        self.check("aynı ürünün satırları toplanır", [i["quantity"] for i in summary["items"]] == [2] and summary["total"] == 254.4, summary)
        old_stock = self.sql("SELECT quantity FROM oc_product WHERE product_id=40")
        try:
            self.sql("UPDATE oc_product SET quantity=3 WHERE product_id=40")
            status, body = self.preview(items=[{"product_id": 40, "quantity": 2}, {"product_id": 40, "quantity": 2}])
            self.check("stok toplam adede göre", status == 409 and body["stock_issues"][0]["requested_qty"] == 4, body)
            self.sql("UPDATE oc_product SET minimum=2 WHERE product_id=40")
            self.check("asgari miktar toplam adede göre", self.preview(items=[{"product_id": 40}, {"product_id": 40}])[0] == 200 and self.preview(1)[0] == 422)
            self.sql("UPDATE oc_product SET minimum=1 WHERE product_id=40")

            # Fiyat değişti
            before, first = self.order_count(), self.preview(1)[1]
            self.sql("UPDATE oc_product SET price=price+10 WHERE product_id=40")
            status, body = self.confirm(first["preview_id"])
            self.check("fiyat değişince sipariş açılmaz", status == 409 and body["error"] == "total_changed" and body["new_total"] == round(first["summary"]["total"] + 12, 2) and self.order_count() == before, body)
            self.check("eski özet artık geçersiz", self.confirm(first["preview_id"])[0] == 410)
            status, body = self.confirm(body["preview_id"])
            self.check("yeni özet onaylanınca yeni tutarla sipariş", status == 200 and body["data"]["total"] == round(first["summary"]["total"] + 12, 2) and self.order_count() == before + 1, body)
            self.sql("UPDATE oc_product SET price=price-10 WHERE product_id=40")

            # Stok bitti, ürün kapandı
            before, preview_id = self.order_count(), self.preview(2)[1]["preview_id"]
            self.sql("UPDATE oc_product SET quantity=1 WHERE product_id=40")
            status, body = self.confirm(preview_id)
            self.check("stok bitince sipariş açılmaz", status == 409 and body["error"] == "insufficient stock" and body["order_created"] is False and self.order_count() == before, body)
            preview_id = self.preview(1)[1]["preview_id"]
            self.sql("UPDATE oc_product SET status=0 WHERE product_id=40")
            status, body = self.confirm(preview_id)
            self.check("satıştan kalkan ürün sipariş edilmez", status == 404 and self.order_count() == before, body)
        finally:
            self.sql("UPDATE oc_product SET quantity=%s, minimum=1, status=1, price=101 WHERE product_id=40" % old_stock)

    def test_order_privacy(self):
        """E-postasız sipariş kimseye gösterilmez; müşterinin yazdığı metin yönetim ekranında çalışmaz."""
        body = self.preview(customer={"name": "<script>alert(1)</script> O'Neil & Co", "phone": "905551112233", "address": '"><img src=x onerror=alert(2)>', "city": "London"})[1]
        order_id = self.confirm(body["preview_id"])[1]["data"]["order_id"]
        email, firstname, lastname, address = self.sql("SELECT email, firstname, lastname, payment_address_1 FROM oc_order WHERE order_id=%d" % order_id).split("\t")
        self.check("e-postasız siparişe rastgele adres", re.fullmatch(r"chat-[0-9a-f]{12}@no-email\.invalid", email) is not None, email)
        self.check("müşteri metni kodlanarak saklanır", "<" not in firstname + lastname + address and '"' not in address and "&lt;script&gt;" in firstname and "O'Neil &amp; Co" in lastname, (firstname, lastname, address))
        page = self.admin("sale/order.info" if self.v4 else "sale/order/info", "&order_id=%d" % order_id)[1]
        self.check("yönetim ekranında betik çalışmaz", "alert(1)" in page and "<script>alert(1)" not in page and "<img src=x" not in page)
        self.sql("SET sql_mode='';DELETE FROM oc_order WHERE order_id=99001; INSERT INTO oc_order SET order_id=99001, email='guest@dowaba.local', order_status_id=1, total=10, currency_code='USD', currency_value=1, language_id=1, date_added=NOW()")
        for number, address in ((order_id, email), (99001, "guest@dowaba.local"), (99001, "GUEST@dowaba.local "), (order_id, "guest@dowaba.local"), (order_id, "x")):
            self.check("sipariş durumu %s ile 404" % address.replace(email, "chat-…"), self.call("opc_order_status", self.key, order_id=number, email=address)[0] == 404)
        self.check("aynı adres eski GET ile de 404", self.api("order", self.key, {"id": 99001, "email": "guest@dowaba.local"})[0] == 404)
        self.sql("DELETE FROM oc_order WHERE order_id=99001")
        for address in ("yok", "guest@dowaba.local", "chat-000000000000@no-email.invalid"):
            self.check("özette geçersiz e-posta 400: " + address, self.preview(customer={"phone": "905551112233", "email": address})[0] == 400)

    def test_broken_mail_server(self):
        """Mağazanın e-posta sunucusu yanıt vermezse sipariş yine yönetimde görünür ve stok düşer."""
        names = ["config_mail_engine", "config_mail_smtp_hostname", "config_mail_smtp_username", "config_mail_smtp_password", "config_mail_smtp_port", "config_mail_smtp_timeout", "config_mail_alert"]
        keys = ",".join("'%s'" % n for n in names)
        self.sql("CREATE TABLE dwb_mail AS SELECT * FROM oc_setting WHERE `key` IN (%s); DELETE FROM oc_setting WHERE `key` IN (%s);" % (keys, keys)
                 + "".join("INSERT INTO oc_setting (store_id, code, `key`, value, serialized) VALUES (0,'config','%s','%s',%d);" % (n, v, s) for n, v, s in zip(names, ["smtp", "127.0.0.1", "x", "x", "9", "5", '["order"]'], [0] * 6 + [1])))
        try:
            self.store_log(clear=True)
            stock = int(self.sql("SELECT quantity FROM oc_product WHERE product_id=40"))
            status, body = self.confirm(self.preview()[1]["preview_id"])
            order_id = body.get("data", {}).get("order_id", 0)
            self.check("e-posta sunucusu kapalıyken sipariş", status == 200 and self.sql("SELECT order_status_id FROM oc_order WHERE order_id=%d" % order_id) == "1", body)
            self.check("e-posta sunucusu kapalıyken stok düşer", int(self.sql("SELECT quantity FROM oc_product WHERE product_id=40")) == stock - 1)
            self.check("e-posta hatası mağazanın günlüğünde", "status step failed" in self.store_log())
        finally:
            self.sql("DELETE FROM oc_setting WHERE `key` IN (%s); ALTER TABLE dwb_mail DROP COLUMN setting_id; INSERT INTO oc_setting (store_id, code, `key`, value, serialized) SELECT store_id, code, `key`, value, serialized FROM dwb_mail; DROP TABLE dwb_mail" % keys)

    def store_log(self, clear=False):
        """Mağazanın hata günlüğü. clear: önce boşaltır, böylece yalnız sonraki satırlar okunur."""
        path = "/var/www/html/system/storage/logs/error.log"
        return subprocess.run(["docker", "exec", self.container, "sh", "-c", (": > " if clear else "cat ") + path], capture_output=True, text=True, timeout=120).stdout

    def test_bad_input(self):
        """Beklenmeyen girdi temiz bir JSON hatası verir; iç ayrıntı yanıta yazılmaz."""
        for label, expected, action, query in (
                ("işlem adı", 400, "", {"action[]": "products"}), ("arama", 400, "products", {"q[]": "iphone"}), ("arama sınırı", 200, "products", {"q": "iphone", "limit[]": 3}),
                ("ürün no", 400, "product", {"id[]": 40}), ("iç içe karşılaştırma", 400, "compare", {"ids[0][]": 40, "ids[1][]": 41}), ("SKU", 400, "stock", {"sku[]": "DWB-40"}),
                ("sipariş", 400, "order", {"id[]": 1, "email[]": "a@example.com"}), ("üst kategori", 200, "categories", {"parent_id[]": 5}), ("sepet", 400, "cart_recover", {"email[]": "a@example.com"})):
            status, body = self.api(action, self.key, query)
            self.check("dizi girdi: " + label, status == expected and not str(body.get("error", "")).startswith("JSON"), (status, body))
        self.check("dizi girdi: anahtar 401", self.api("products", query={"q": "iphone", "token[]": self.key})[0] == 401)
        for label, body in (("ürünler metin", {"items": "x", "customer": self.CUSTOMER}), ("satır metin", {"items": ["x"], "customer": self.CUSTOMER}), ("adet dizi", {"items": [{"product_id": [40]}], "customer": self.CUSTOMER}),
                            ("müşteri dizi", {"items": [{"product_id": 40}], "customer": {"name": ["x"], "phone": ["1"]}}), ("aşırı adet", {"items": [{"product_id": 40, "quantity": 99999999}], "customer": self.CUSTOMER})):
            status, answer = self.api("order_preview", self.key, body=body)
            self.check("bozuk gövde: " + label, status == 400 and "JSON" not in str(answer.get("error")), (status, answer))
        status, answer = self.api("order_confirm", self.key, body={"preview_id": ["prv_"], "confirmed": [True]})
        self.check("bozuk gövde: onay", status == 400, answer)

        self.store_log(clear=True)
        self.sql("RENAME TABLE oc_category_description TO oc_category_description_x")
        try:
            status, body = self.api("categories", self.key)
        finally:
            self.sql("RENAME TABLE oc_category_description_x TO oc_category_description")
        self.check("iç hata: genel 500, ayrıntı yok", status == 500 and body.get("error") == "internal_error" and "oc_" not in json.dumps(body) and "/var/www" not in json.dumps(body), (status, body))
        self.check("iç hatanın ayrıntısı mağazanın günlüğünde", "opc_category_list failed" in self.store_log(), self.store_log()[-300:])

    def test_reconnect(self):
        old = self.key
        result = self.connect()
        self.key = result["connect_url"].split("#k=")[1]
        self.check("yeni anahtar çalışır, eski 401", self.api("categories", self.key)[0] == 200 and self.api("categories", old)[0] == 401)
        self.check("yeniden bağlanma izinleri değiştirmez", re.search(r'id="input-scope-write"[^>]*checked', self.settings_page()) is not None)
        manual = self.admin_json(self.method("regenerateKey"), data=b"")
        cache = self.browser.headers.get_all("Cache-Control") or []
        self.check("yeni anahtar önbelleğe alınmaz", "no-store, private" in cache, cache)
        self.check("elle anahtar üretme", re.fullmatch(r"opc_[0-9a-f]{64}", manual.get("plain_key", "")) is not None)
        self.key = manual["plain_key"]
        self.check("elle üretilen anahtar çalışır", self.api("categories", self.key)[0] == 200)
        self.save_settings(scope_read=0)
        self.check("okuma izni kapalıyken 403", self.api("categories", self.key)[0] == 403)
        self.save_settings()

    def test_ip_list(self):
        page = self.save_settings(ip_whitelist=OLD_IP)
        self.check("eski DoWaba adresi: uyarı", "does not contain any current DoWaba address" in page)
        self.check("listede olmayan adres 403", self.api("categories", self.key)[0] == 403)
        page = self.save_settings(ip_whitelist=DOWABA_IP + ", " + OLD_IP)
        self.check("güncel adres varsa uyarı yok", "does not contain any current DoWaba address" not in page and DOWABA_IP in page)
        page = self.save_settings(ip_whitelist=DOWABA_IP + ",2A01:04F8:2B02:02D5:0::2")
        self.check("IPv6 tek yazımla saklanır", "2a01:4f8:2b02:2d5::2" in page and "2A01" not in page)
        page = self.save_settings(ip_whitelist="bu-ip-degil")
        self.check("geçersiz adres reddedilir ve bölüm açık kalır", "Invalid IP address: bu-ip-degil" in page and re.search(r'id="dwb-settings"[^>]*open', page) is not None)
        self.save_settings()
        self.check("boş liste kısıtlamaz", self.api("categories", self.key)[0] == 200)

    def test_connection_check(self):
        def expect(label, *codes):
            result = self.admin_json(self.method("testConnection"))
            code = "ok" if result.get("success") else result.get("code", result)
            self.check("denetim: " + label, code in codes, code)

        expect("yerel adres", "local")
        self.save_settings(status=0)
        expect("modül kapalı", "disabled")
        self.save_settings()

        self.set_catalog_url("http://%s/" % PUBLIC_HOST)
        try:
            expect("açık adres başarılı", "ok")
            self.sql("UPDATE oc_setting SET value='1' WHERE `key`='config_maintenance'")
            expect("bakım kipi yakalanır", "http", "content")
            self.sql("UPDATE oc_setting SET value='0' WHERE `key`='config_maintenance'")
            self.set_catalog_url("http://%s:9/" % PUBLIC_HOST)
            expect("ulaşılamayan adres", "unreachable")
        finally:
            self.sql("UPDATE oc_setting SET value='0' WHERE `key`='config_maintenance'")
            self.set_catalog_url(None)

    def set_catalog_url(self, url):
        """Mağazanın adres ayarını değiştirir (None: geri al)."""
        self.sql("DELETE FROM oc_setting WHERE `key`='config_url' AND store_id=0")
        if url:
            self.sql("INSERT INTO oc_setting (store_id, code, `key`, value, serialized) VALUES (0,'config','config_url','%s',0)" % url)

    def test_permissions(self):
        group = self.sql("SELECT permission FROM oc_user_group WHERE user_group_id=1")
        permission = json.loads(group.replace("\\\\", "\\")) if group.startswith("{") else None
        if not self.check("izin kaydı okunur", permission is not None, group[:80]):
            return
        installer = "extension/module" if self.v4 else "extension/extension/module"
        limited = json.dumps({"access": permission["access"], "modify": [p for p in permission["modify"] if p not in (self.route, installer)]})
        self.sql("CREATE TEMPORARY TABLE g AS SELECT * FROM oc_user_group WHERE user_group_id=1; UPDATE g SET user_group_id=900, name='sinirli', permission='%s'; INSERT INTO oc_user_group SELECT * FROM g;"
                 "CREATE TEMPORARY TABLE u AS SELECT * FROM oc_user WHERE user_id=1; UPDATE u SET user_id=900, user_group_id=900, username='sinirli', email='sinirli@example.com'; INSERT INTO oc_user SELECT * FROM u" % limited.replace("\\", "\\\\"))
        browser = Browser(self.base)
        token = self.login("sinirli", browser=browser)
        as_limited = {"browser": browser, "token": token}
        page = self.settings_page(**as_limited)
        self.check("yetkisiz yönetici: uyarı görür", "You do not have permission to change the DoWaba AI module." in page, page[:200])
        for name in ("connect", "regenerateKey"):
            result = self.admin_json(self.method(name), data=b"", **as_limited)
            self.check("yetkisiz yönetici: %s reddedilir" % name, result.get("success") is False and "plain_key" not in result and "connect_url" not in result, result)
        self.admin(self.route, data={"module_dowaba_ai_status": 0}, **as_limited)
        self.admin(self.method("uninstall"), **as_limited)
        self.check("yetkisiz yönetici modülü kaldıramaz", 'id="menu-dowaba-ai"' in self.admin("common/dashboard")[1])
        self.sql("DELETE FROM oc_event WHERE code LIKE 'dowaba%'")
        self.admin(self.method("install"), **as_limited)
        self.check("yetkisiz yönetici modülü kuramaz", self.sql("SELECT COUNT(*) FROM oc_event WHERE code LIKE 'dowaba%'") == "0")
        self.admin(self.method("install"))
        self.check("yetkili yönetici modülü kurar", self.sql("SELECT COUNT(*) FROM oc_event WHERE code LIKE 'dowaba%'") != "0")
        self.check("yetkisiz yönetici ayar değiştiremez, anahtar bozulmaz", self.api("categories", self.key)[0] == 200)
        self.sql("DELETE FROM oc_user WHERE user_id=900; DELETE FROM oc_user_group WHERE user_group_id=900")
        status, body, _ = Browser(self.base).request(self.base + "/admin/index.php?route=" + self.method("connect"), b"")
        self.check("girişsiz bağlan isteği anahtar vermez", "opc_" not in body)

    def test_addresses(self):
        address = self.base + "/index.php"
        for label, headers in {"Host": {"Host": "kotu.example.com"}, "X-Forwarded-Host": {"X-Forwarded-Host": "kotu.example.com"}, "Forwarded": {"Forwarded": "host=kotu.example.com"}}.items():
            _, manifest = self.manifest(headers=headers)
            self.check("sahte %s adresi değiştirmez" % label, manifest["connection"]["base_url"] == address and "kotu" not in json.dumps(manifest), manifest["connection"])
        self.set_catalog_url(self.base + "/shop/")
        _, manifest = self.manifest()
        self.set_catalog_url(None)
        self.check("alt klasördeki mağaza", manifest["connection"]["base_url"] == self.base + "/shop/index.php", manifest["connection"]["base_url"])
        self.check("alt klasördeki API çalışır", self.api("categories", self.key, base=self.base + "/shop")[0] == 200)
        _, manifest = self.manifest(headers={"X-Forwarded-Proto": "https"})
        self.check("vekil arkasında https", manifest["connection"]["base_url"] == address.replace("http://", "https://"), manifest["connection"]["base_url"])

    def test_turkish(self):
        self.sql("CREATE TEMPORARY TABLE l AS SELECT * FROM oc_language WHERE code='en-gb'; UPDATE l SET language_id=90, code='tr-tr', name='Türkçe', locale='tr-TR,tr'; INSERT INTO oc_language SELECT * FROM l;"
                 "INSERT INTO oc_product_description SELECT product_id, 90, name, description, tag, meta_title, meta_description, meta_keyword FROM oc_product_description WHERE language_id=1 AND product_id=40;"
                 "UPDATE oc_setting SET value='tr-tr' WHERE `key` LIKE 'config%language%'")
        self.delete_files("system/storage/cache/cache.*")  # OpenCart dil listesini önbellekte tutar
        try:
            browser = Browser(self.base)
            page = html.unescape(self.settings_page(browser=browser, token=self.login(browser=browser)))
            self.check("Türkçe ekran", "DoWaba'ya bağlan" in page and "Ücretsiz hesap aç" in page and "Connect to DoWaba" not in page, page[:300])
            _, manifest = self.manifest()
            self.check("Türkçe manifest", manifest["functions"][0]["name"] == "Ürün ara", manifest["functions"][0]["name"])
        finally:
            self.restore_demo_data()

    def test_request_log(self):
        rows = self.admin_json(self.method("auditLog"), "&limit=100").get("rows", [])
        self.check("istek kaydı dolu", len(rows) > 20 and {200, 401, 403} <= {r["status_code"] for r in rows}, len(rows))
        self.check("istek kaydında anahtar yok", self.key not in json.dumps(rows))
        rows = self.admin_json(self.method("auditLog"), "&function_slug=opc_category_list&status=403").get("rows", [])
        self.check("istek kaydı süzgeci", rows and all(r["function_slug"] == "opc_category_list" and r["status_code"] == 403 for r in rows), rows[:1])
        self.check("son istek zamanı ekranda", "Last request from DoWaba:" in self.settings_page())

        with ThreadPoolExecutor(4) as pool:
            answers = list(pool.map(lambda _: self.api("products", "yanlis", {"q": "x"}), range(60)))
        # Eşzamanlı isteklerde OpenCart 4'ün dosya önbelleği yarışabilir (cache/file.php uyarısı) ve durum kodu 200 kalır;
        # o yanıtın gövdesi de hatadır. Bu yüzden gövdeye de bakılır.
        self.check("yanlış anahtarla hiçbir istek veri almaz", not any("data" in body for _, body in answers) and [s for s, _ in answers].count(401) >= 50, [a for a in answers if a[0] != 401])
        refused = int(self.sql("SELECT COUNT(*) FROM oc_dowaba_audit WHERE status_code=401 AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)"))
        self.check("anahtarsız istek seli kaydı şişirmez", 0 < refused <= 33, refused)  # sayım ile yazma arasında 4 istek yarışabilir
        self.check("bu sırada DoWaba'nın isteği kaydedilir", self.api("categories", self.key)[0] == 200 and self.sql("SELECT status_code FROM oc_dowaba_audit ORDER BY audit_id DESC LIMIT 1") == "200")
        self.save_settings(status=0)
        before = self.sql("SELECT COUNT(*) FROM oc_dowaba_audit")
        answers = {self.api("products", key, {"q": "x"})[0] for key in (self.key, "yanlis", None)}
        self.check("modül kapalıyken kayıt yazılmaz", answers == {503} and self.sql("SELECT COUNT(*) FROM oc_dowaba_audit") == before, answers)
        self.save_settings()
        self.sql("DROP TABLE oc_dowaba_audit, oc_dowaba_preview")
        self.check("tablo yokken API çalışır ve tabloyu oluşturmaz", self.api("categories", self.key)[0] == 200 and self.sql("SHOW TABLES LIKE 'oc_dowaba_audit'") == "")
        self.settings_page()
        self.check("yönetim ekranı tabloları oluşturur", len(self.sql("SHOW TABLES LIKE 'oc_dowaba%'").split()) == 2)

    def test_uninstall(self):
        self.uninstall_module()
        status, body = self.api("products", self.key, {"q": "iphone"})
        # OpenCart 4 kaldırılan modülün adresini kendisi kapatır (404); OpenCart 3'te bunu eklenti yapar (503).
        self.check("modül kaldırılınca API kapanır", status == (404 if self.v4 else 503) and "data" not in body, (status, body))
        status, dashboard, _ = self.admin("common/dashboard")
        self.check("modül kaldırılınca menü gider, yönetim çalışır", status == 200 and "menu-dowaba-ai" not in dashboard and 'id="content"' in dashboard)
        # Dosyalar silinmiş ama menü olayı kalmış mağaza (elle silme): yönetim yine açılmalı.
        self.install_module()
        self.delete_files("extension/dowaba_ai" if self.v4 else "admin/controller/extension/module/dowaba.php")
        status, dashboard, _ = self.admin("common/dashboard")
        self.check("dosyaları silinen eklenti yönetimi bozmaz", status == 200 and 'id="content"' in dashboard, dashboard[:200])
        self.remove_everything()
        result = self.install_zip(ZIP_ALL)
        self.install_module()
        self.check("yeniden kurulum", not result.get("error") and "Connect to DoWaba" in self.settings_page(), result)


def main():
    store = Store(int(sys.argv[1]))
    seconds = store.run()
    print("OpenCart %s (:%d)  %d geçti, %d kaldı, %.0f sn" % (store.version, store.port, store.passed, len(store.failed), seconds), flush=True)
    for failure in store.failed:
        print("   KALDI: " + failure, flush=True)
    sys.exit(1 if store.failed else 0)


if __name__ == "__main__":
    main()
