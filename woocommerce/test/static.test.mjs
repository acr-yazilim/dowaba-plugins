// Checks files only: WordPress.org limits, versions, translations and the content of the zip.
// Run by test/run.sh after build.sh. No WordPress is needed.
import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const SLUG = 'dowaba-ai-chatbot-for-woocommerce';
const root = new URL('..', import.meta.url).pathname;
const read = (file) => readFileSync(root + file, 'utf8');
const main = read(`${SLUG}.php`);
const readme = read('readme.txt');
const header = (name) => main.match(new RegExp(`^ \\* ${name}:\\s+(.+)$`, 'm'))?.[1];
const field = (name) => readme.match(new RegExp(`^${name}:\\s*(.+)$`, 'm'))?.[1];

test('name and addresses pass the automatic checks of the upload form', () => {
  assert.equal(header('Plugin Name').toLowerCase().replaceAll(' ', '-'), SLUG);
  assert.match(readme, new RegExp(`^=== ${header('Plugin Name')} ===`));
  assert.equal(header('Text Domain'), SLUG);
  // A name with a foreign brand is refused. "for WooCommerce" at the end is the allowed form.
  assert.doesNotMatch(header('Plugin Name'), /whatsapp|instagram|facebook|tiktok|wordpress|^woo/i);
  assert.notEqual(header('Plugin URI'), header('Author URI'));
  assert.ok(header('Description').length < 140);
  assert.equal(header('Requires Plugins'), 'woocommerce');
});

test('the readme keeps the limits of the directory', () => {
  assert.ok(field('Tags').split(',').length <= 5);
  const short = readme.split('\n\n')[1];
  assert.ok(short.length <= 150, `short description: ${short.length}`);
  assert.ok(Buffer.byteLength(readme) < 10_000);
  assert.match(field('Tested up to'), /^\d+\.\d+$/);
  for (const name of ['Description', 'Installation', 'External services', 'Frequently Asked Questions', 'Screenshots', 'Changelog']) {
    assert.ok(readme.includes(`== ${name} ==`), name);
  }
  assert.match(readme, /https:\/\/dowaba\.com\/legal\/tos/);
  assert.match(readme, /https:\/\/dowaba\.com\/legal\/aydinlatma/);
  // Guideline 9: no promise of legal compliance.
  assert.doesNotMatch(readme, /compliant|GDPR|KVKK/i);
});

test('versions are the same everywhere', () => {
  assert.equal(field('Stable tag'), header('Version'));
  assert.equal(field('Requires at least'), header('Requires at least'));
  assert.equal(field('Requires PHP'), header('Requires PHP'));
  assert.ok(readme.includes(`= ${header('Version')} =`));
  assert.match(read('CHANGELOG.md'), new RegExp(`^## \\[${header('Version')}\\]`, 'm'));
});

test('the Turkish translation is complete and current', () => {
  const texts = (file) => [...read(file).matchAll(/^msgid "(.+)"$/gm)].map((m) => m[1]);
  const po = `languages/${SLUG}-tr_TR.po`;
  assert.deepEqual(texts(po), texts(`languages/${SLUG}.pot`));
  assert.doesNotMatch(read(po).split('\n\n').slice(1).join('\n\n'), /msgstr ""\n(?!")/);
  assert.doesNotMatch(read(po), /[âîûÂÎÛ]/);
});

test('the zip contains only plugin files', () => {
  const files = execFileSync('unzip', ['-Z1', `${root}dist/dowaba-ai-${header('Version')}.zip`], { encoding: 'utf8' }).trim().split('\n');
  const allowed = new RegExp(`^${SLUG}/(${SLUG}\\.php|uninstall\\.php|readme\\.txt|LICENSE|(includes|admin|admin/views)/([\\w-]+\\.php)?|assets/([\\w-]+\\.(css|js))?|languages/([\\w-]+\\.(po|mo|pot))?)?$`);
  assert.deepEqual(files.filter((file) => !allowed.test(file)), []);
  for (const file of [`${SLUG}.php`, 'readme.txt', 'LICENSE', 'uninstall.php', `languages/${SLUG}-tr_TR.mo`]) {
    assert.ok(files.includes(`${SLUG}/${file}`), file);
  }
});
