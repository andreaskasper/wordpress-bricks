// Walks through the prototype in a real browser. Needs a WordPress at BASE with page POST.
import { createRequire } from 'node:module';
import assert from 'node:assert/strict';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const BASE = process.env.BASE ?? 'http://localhost:8080', POST = process.env.POST_ID ?? '5', OUT = process.env.OUT ?? '/tmp';
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 860 }, deviceScaleFactor: 2 }); page.setDefaultTimeout(8000);
const errors = []; page.on('pageerror', (e) => errors.push(e.message));
await page.goto(`${BASE}/wp-login.php`);
await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'admin'); await page.click('#wp-submit'); await page.waitForURL(/wp-admin/);
const edit = async () => { await page.goto(`${BASE}/wp-admin/admin.php?action=gwb_edit&post=${POST}`); await page.frameLocator('iframe').locator('body').waitFor(); await page.waitForTimeout(500); };
await edit();
const frame = page.frameLocator('iframe');
const status = () => page.locator('output').innerText();
const field = (n) => page.locator('aside label', { hasText: new RegExp(`^${n}`) }).locator('input,select').first();
const set = async (n, v) => { const f = field(n); (await f.evaluate((e) => e.tagName)) === 'SELECT' ? await f.selectOption(v) : await f.fill(v); };
if (!(await page.locator('nav > ul li').count())) {
  await page.click('nav .add >> text=Container');
  await set('background-color', '#fff1e6'); await set('padding', '48px'); await set('gap', '12px'); await set('border-radius', '16px');
  await page.click('nav .add >> text=Heading');
  await set('font-size', '56px'); await set('color', '#d63a00');
  // edit the text on the page itself
  const h = frame.locator('h2', { hasText: 'Heading' });
  await h.dblclick(); await page.keyboard.press('ControlOrMeta+a'); await page.keyboard.type('Größe "zählt" & mehr');
  await page.click('aside h2 >> nth=0');
  await page.click('nav > ul > li > button >> nth=0');
  await page.click('nav .add >> text=Heading'); await set('level', 'h3'); await set('text', 'Zweite Zeile');
  // phone size
  await page.click('nav li button >> text=Größe'); await page.click('header >> text=Phone'); await set('font-size', '30px'); await page.click('header >> text=Desktop');
  // invalid values never reach the page
  await set('color', 'red;}'); await page.waitForSelector('aside input[aria-invalid=true]'); await set('color', '#d63a00');
  // undo and redo
  await page.click('nav li button >> text=Zweite'); await page.click('aside >> text=Delete'); await frame.locator('h3', { hasText: 'Zweite' }).waitFor({ state: 'detached' });
  await page.click('text=Undo'); await frame.locator('h3', { hasText: 'Zweite' }).waitFor();
  await page.click('text=Redo'); await page.click('text=Undo');
}
await page.click('nav li button >> text=Größe'); await page.waitForTimeout(200);
await page.screenshot({ path: `${OUT}/editor.png` });
await page.click('button.primary'); await page.waitForFunction(() => /^Saved|failed/.test(document.querySelector('output').textContent));
assert.equal(await status(), 'Saved');
const canvas = await frame.locator('h2[class^=g-]').evaluate((e) => e.parentElement.outerHTML);
const look = (e) => { const s = getComputedStyle(e); return [s.color, s.fontSize, s.fontFamily, s.lineHeight, s.marginTop, e.getBoundingClientRect().width, e.getBoundingClientRect().height].join('|'); };
const inEditor = await frame.locator('h2[class^=g-]').evaluate(look);
// editing again after saving must keep values (empty objects survive the round trip)
await page.click('nav li button >> text=Zweite'); await set('text', 'Zweite Zeile!'); await page.click('button.primary'); await page.waitForTimeout(800);
await edit(); assert.match(await page.locator('nav').innerText(), /Zweite Zeile!/);
await page.click('nav li button >> text=Zweite'); await set('text', 'Zweite Zeile'); await page.click('button.primary'); await page.waitForTimeout(800);
// the public page, logged out, same frame width
const anon = await (await browser.newContext({ viewport: { width: await page.locator('iframe').evaluate((e) => e.clientWidth), height: 860 }, deviceScaleFactor: 2 })).newPage();
const scripts = []; anon.on('request', (r) => { if (/gwb|goo1/.test(r.url())) scripts.push(r.url().replace(BASE, '')); });
const url = await page.locator('header a').getAttribute('href');
await anon.goto(url);
const published = await anon.locator('h2[class^=g-]').evaluate((e) => e.parentElement.outerHTML);
assert.equal(published, canvas); assert.equal(await anon.locator('h2[class^=g-]').evaluate(look), inEditor);
await anon.screenshot({ path: `${OUT}/page.png` });
await anon.setViewportSize({ width: 390, height: 800 }); assert.equal(await anon.locator('h2[class^=g-]').evaluate((e) => getComputedStyle(e).fontSize), '30px');
// a visitor gets neither the canvas nor write access
await anon.goto(`${url}?gwb_canvas=${POST}`); assert.equal(await anon.content().then((c) => c.includes('gwb:start')), false);
const denied = await anon.request.post(`${BASE}/wp-json/gwb-proto/v1/pages/${POST}`, { data: { root: [] } }); assert.equal(denied.status(), 401);
assert.deepEqual(errors, []);
console.log('ok', { inEditor, published, builderRequests: scripts });
await browser.close();
