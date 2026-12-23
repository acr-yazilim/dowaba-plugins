#!/usr/bin/env python3
"""Makes the manual in every language of the product sheet.

    python3 marketing/guide/build.py

Input:  texts_<language>.json (texts) and panel-<language>-*.png (pictures of the real module page,
        made by test/admin_test.py). Output: marketing/INTEGRATION_GUIDE_<LANGUAGE>.html and
        src/dowaba_ai/docs/readme_<language>.pdf. The Marketplace requires the names readme_en.pdf, readme_fr.pdf...

Never write a user name or password into the manual: it is public.
Needs: pip install playwright.
"""
import base64
import html
import json
import re
from pathlib import Path

from playwright.sync_api import sync_playwright

HERE = Path(__file__).resolve().parent
ROOT = HERE.parent.parent
VERSION = re.search(r"this->version = '([\d.]+)'", (ROOT / 'src/dowaba_ai/dowaba_ai.php').read_text()).group(1)
# Files with an older name. Kept identical to the English manual, so that no old copy stays around.
COPIES = [ROOT / 'src/dowaba_ai/docs/DoWaba_AI_PrestaShop_Integration_Guide.pdf',
          ROOT / 'marketing/DoWaba_AI_PrestaShop_Integration_Guide.pdf', ROOT / 'marketing/readme_en.pdf']
STYLE = """
@page { size: A4; margin: 16mm 15mm; }
* { box-sizing: border-box; }
body { font-family: -apple-system, 'Helvetica Neue', Arial, sans-serif; color: #1f2430; font-size: 12px; line-height: 1.55; margin: 0 1px; }
header { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #6d4ad8; padding-bottom: 12px; }
header img { width: 52px; } h1 { font-size: 23px; margin: 0; } header p { margin: 2px 0 0; color: #525873; }
h2 { font-size: 16px; margin: 20px 0 6px; color: #4c2fb0; break-after: avoid; }
p, li { margin: 5px 0; } ol, ul { margin: 5px 0; padding-left: 20px; }
figure { margin: 10px 0; break-inside: avoid; } figure img { width: 100%; border: 1px solid #d8dae0; border-radius: 6px; }
figcaption { font-size: 10px; color: #6b7280; }
table { width: 100%; border-collapse: collapse; font-size: 11px; } th, td { border: 1px solid #e6e4dc; padding: 5px 8px; text-align: left; vertical-align: top; }
th { background: #f2f0fb; color: #4c2fb0; } tr { break-inside: avoid; }
footer { margin-top: 18px; border-top: 1px solid #e6e4dc; padding-top: 6px; color: #6b7280; font-size: 10px; }
"""


def image(path):
    return 'data:image/png;base64,' + base64.b64encode(path.read_bytes()).decode()


def text(value):
    """Escapes HTML; **word** becomes bold."""
    return re.sub(r'\*\*(.+?)\*\*', r'<b>\1</b>', html.escape(value))


def block(part, language):
    if isinstance(part, str):
        return f'<p>{text(part)}</p>'
    kind, value = next(iter(part.items()))
    if kind in ('ol', 'ul'):
        return f'<{kind}>' + ''.join(f'<li>{text(v)}</li>' for v in value) + f'</{kind}>'
    if kind == 'table':
        head, *rows = value
        return '<table><tr>' + ''.join(f'<th>{text(v)}</th>' for v in head) + '</tr>' + ''.join(
            '<tr>' + ''.join(f'<td>{text(v)}</td>' for v in row) + '</tr>' for row in rows) + '</table>'
    if kind == 'image':
        name, caption = value
        return f'<figure><img src="{image(HERE / f"panel-{language}-{name}.png")}" alt=""><figcaption>{text(caption)}</figcaption></figure>'
    raise ValueError(kind)


def page_html(language, data):
    sections = ''.join(f'<h2>{text(title)}</h2>' + ''.join(block(p, language) for p in parts) for title, parts in data['sections'])
    return (f'<!DOCTYPE html><html lang="{language}"><head><meta charset="utf-8"><title>{text(data["title"])}</title><style>{STYLE}</style></head><body>'
            f'<header><img src="{image(ROOT / "marketing/logo.png")}" alt="DoWaba"><div><h1>{text(data["title"])}</h1><p>{text(data["subtitle"].replace("{version}", VERSION))}</p></div></header>'
            f'{sections}<footer>DoWaba AI {VERSION}</footer></body></html>')


with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_page()
    for source in sorted(HERE.glob('texts_*.json')):
        language = source.stem.split('_')[1]
        content = page_html(language, json.loads(source.read_text()))
        (ROOT / f'marketing/INTEGRATION_GUIDE_{language.upper()}.html').write_text(content)
        page.set_content(content)
        pdf = page.pdf(format='A4', print_background=True, prefer_css_page_size=True)
        (ROOT / f'src/dowaba_ai/docs/readme_{language}.pdf').write_bytes(pdf)
        if language == 'en':
            for copy in COPIES:
                copy.write_bytes(pdf)
        print(f'readme_{language}.pdf {len(pdf) // 1024} KB')
    browser.close()
