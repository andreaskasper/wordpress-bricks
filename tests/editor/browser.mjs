// Walks through the editor in a real browser: node tests/editor/browser.mjs http://localhost:8080 admin password
// Needs Playwright. Creates its own pages and deletes them again.
import { createRequire } from 'node:module';
import assert from 'node:assert/strict';
import { writeFileSync } from 'node:fs';

const require = createRequire(process.env.PLAYWRIGHT_FROM ?? import.meta.url);
const { chromium } = require('playwright');
const [url, user, password, shots = ''] = process.argv.slice(2);
const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: shots ? 2 : 1 });
await context.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: url });
context.setDefaultTimeout(4000);
const deep = (a, b) => a.map((x, i) => (x === b[i] ? null : `${x} | ${b[i]}`)).filter(Boolean);
const errors = [];
// The admin area of WordPress reports view transitions it has cancelled.
const watch = (p) => { p.on('pageerror', (e) => { if (!/ViewTransition/.test(e.message)) errors.push(e.message); }); p.on('dialog', (d) => d.accept()); return p; };
const page = watch(await context.newPage());
await page.goto(`${url}/wp-login.php`);
await page.fill('#user_login', user);
await page.fill('#user_pass', password);
await Promise.all([page.waitForURL(/wp-admin/), page.click('#wp-submit')]);
await page.goto(`${url}/wp-admin/post-new.php?post_type=page`);
const nonce = await page.evaluate(() => wpApiSettings.nonce);
const api = (path, method = 'GET', data) => context.request.fetch(`${url}/index.php?rest_route=${path}`, { method, headers: { 'X-WP-Nonce': nonce }, ...(data ? { data } : {}) }).then((r) => r.json());
const pages = [], parts = [];
const create = async (data) => { const p = await api('/wp/v2/pages', 'POST', data); pages.push(p.id); return p.id; };

const edit = async (p, id) => { await p.goto(`${url}/wp-admin/admin.php?action=gwb_edit&post=${id}`); await p.frameLocator('iframe').locator('body').waitFor(); await p.waitForTimeout(500); };
const canvas = page.frameLocator('iframe');
const button = (type, p = page) => p.locator('.add').getByRole('button', { name: type, exact: true });
const palette = (p = page) => p.getByRole('button', { name: '+ Elements' }).click();
const add = async (type) => { await palette(); await button(type).click(); };
await context.addInitScript(() => { try { localStorage.setItem('gwb-structure', 'true'); } catch { /* the first empty page */ } });
const rows = () => page.locator('nav [data-row]').allTextContents();
const field = (label) => page.locator('aside').getByLabel(label, { exact: true });
const output = (text, p = page) => p.locator('output').filter({ hasText: text }).waitFor({ timeout: 8000 });
const shot = async (name) => { if (shots) await page.screenshot({ path: `${shots}/${name}.png` }); };
const middle = async (locator) => { const b = await locator.boundingBox(); return [b.x + b.width / 2, b.y + b.height / 2, b]; };
const drag = async (from, to, release = true) => {
  await page.mouse.move(...from); await page.mouse.down();
  await page.mouse.move(from[0] + 8, from[1] + 8, { steps: 2 }); await page.mouse.move(...to, { steps: 8 });
  if (release) await page.mouse.up();
};
async function test(name, run) {
  try { await run(); console.log(`ok   ${name}`); }
  catch (e) { process.exitCode = 1; console.log(`FAIL ${name}\n     ${e.message.split('\n').slice(0, 14).join('\n     ')}`); await page.screenshot({ path: '/tmp/failed.png' }); }
}

const id = await create({ title: 'Editor test', status: 'draft' });
await edit(page, id);

await test('adds elements by click', async () => {
  await add('Container'); await add('Heading'); await add('Text'); await add('Button');
  assert.deepEqual(await rows(), ['Container', 'Heading', 'Text', 'Button']);
  assert.equal(await canvas.locator('.gwb-container > *').count(), 3);
});
await test('text is typed on the page and in the panel', async () => {
  await canvas.locator('h2').dblclick();
  await page.keyboard.type('Hello & <welcome>');
  await page.keyboard.press('Enter');
  assert.equal(await canvas.locator('h2').innerText(), 'Hello & <welcome>');
  assert.equal((await rows())[1], 'Hello & <welcome>');
  await canvas.locator('.gwb-container > div').dblclick();
  await page.keyboard.type('First');
  await page.keyboard.press('Control+a');
  await page.locator('.format button').first().click();
  await page.locator('.format button').nth(2).click();
  await page.locator('#link-address').fill('https://example.org/');
  await page.getByRole('button', { name: 'Add link' }).click();
  await canvas.locator('.gwb-container > div a').waitFor();
  await page.keyboard.press('Escape');
  assert.match(await canvas.locator('.gwb-container > div').innerHTML(), /<(b|strong)><a href="https:\/\/example.org\/">First|<a href="https:\/\/example.org\/"><(b|strong)>First/);
  await shot('text');
});
await test('undo and redo', async () => {
  await page.locator('nav [data-row]').first().click();
  for (let i = 0; i < 9 && (await canvas.locator('.gwb-container > div').innerText()) !== 'Text'; i++) await page.keyboard.press('Control+z');
  assert.equal(await canvas.locator('.gwb-container > div').innerText(), 'Text');
  await page.keyboard.press('Control+y'); for (let i = 0; i < 9; i++) await page.keyboard.press('Control+Shift+z');
  assert.match(await canvas.locator('.gwb-container > div').innerHTML(), /<a href/);
});
await test('styles per screen size', async () => {
  await canvas.locator('h2').click();
  await page.locator('.tabs button').nth(1).click();
  await field('Font size').fill('40');
  await field('Color').fill('#ff0000');
  assert.equal(await canvas.locator('h2').evaluate((e) => getComputedStyle(e).fontSize), '40px');
  await page.getByRole('button', { name: 'Phone' }).click();
  assert.equal(await field('Font size').getAttribute('placeholder'), '40px');
  await field('Font size').fill('24px');
  await field('Color').fill('red;}');
  assert.equal(await field('Color').getAttribute('aria-invalid'), 'true');
  await page.waitForTimeout(150);
  assert.equal(await canvas.locator('h2').evaluate((e) => getComputedStyle(e).fontSize), '24px');
  await shot('phone');
  await page.getByRole('button', { name: 'Desktop' }).click();
  await page.waitForTimeout(150);
  assert.deepEqual(await canvas.locator('h2').evaluate((e) => [getComputedStyle(e).fontSize, getComputedStyle(e).color, innerWidth]), ['40px', 'rgb(255, 0, 0)', 1280]);
  await page.locator('.tabs button').first().click();
});
await test('drags on the page, from the list and in the structure', async () => {
  const [x, y] = await middle(canvas.locator('.gwb-button'));
  const [hx, , box] = await middle(canvas.locator('h2'));
  await drag([x, y], [hx, box.y + 3], false);
  assert.equal(await page.locator('.line').count(), 1);
  await shot('drag');
  await page.mouse.up();
  assert.deepEqual((await rows()).slice(0, 2), ['Container', 'Button']);
  const [, , text] = await middle(canvas.locator('.gwb-container > div'));
  await palette();
  await drag((await middle(button('Heading'))).slice(0, 2), [text.x + 100, text.y + text.height - 2]);
  assert.deepEqual(await rows(), ['Container', 'Button', 'Hello & <welcome>', 'First', 'Heading']);
  const [rx, , row] = await middle(page.locator('nav [data-row]').nth(1));
  await drag((await middle(page.locator('nav [data-row]').nth(4))).slice(0, 2), [rx, row.y + 2]);
  assert.deepEqual(await rows(), ['Container', 'Heading', 'Button', 'Hello & <welcome>', 'First']);
  await drag((await middle(page.locator('nav [data-row]').nth(4))).slice(0, 2), [rx, row.y + 2], false);
  await page.keyboard.press('Escape'); await page.mouse.up();
  assert.equal((await rows()).length, 5);
  // A container cannot go into itself.
  await drag((await middle(page.locator('nav [data-row]').first())).slice(0, 2), [rx, row.y + 2]);
  assert.equal((await rows())[0], 'Container');
});
await test('keyboard: duplicate, move, delete, parent', async () => {
  await page.locator('nav [data-row]').nth(1).click();
  await page.keyboard.press('Control+d');
  assert.equal((await rows()).length, 6);
  await page.keyboard.press('Delete');
  await page.locator('nav [data-row]').nth(1).click();
  await page.keyboard.press('Alt+ArrowDown');
  assert.deepEqual((await rows()).slice(0, 3), ['Container', 'Button', 'Heading']);
  await page.keyboard.press('Delete');
  assert.equal((await rows()).length, 4);
  await page.keyboard.press('Escape');
  assert.equal(await page.locator('nav [aria-current=true]').textContent(), 'Container');
});
await test('copy and paste, also of foreign content', async () => {
  await page.keyboard.press('Control+c'); await page.keyboard.press('Control+v');
  assert.equal((await rows()).filter((r) => r === 'Container').length, 2);
  assert.equal(await page.locator('nav > ul > li').count(), 2);
  await page.keyboard.press('Control+z');
  const evil = { gwb: 1, nodes: [{ id: 'x', type: 'text', props: { text: '<img src=x onerror="window.top.hacked=1"><b>ok</b>' }, styles: { base: { color: 'red;}*{display:none' } } }, { type: 'nope' }] };
  await page.evaluate((t) => navigator.clipboard.writeText(t), JSON.stringify(evil));
  await page.keyboard.press('Control+v');
  await page.waitForTimeout(300);
  assert.equal(await page.evaluate(() => window.hacked), undefined);
  await page.keyboard.press('Control+z');
  assert.equal((await rows()).length, 4);
});
await test('image from the media library', async () => {
  await add('Image');
  await page.locator('aside').getByRole('button', { name: 'Choose image' }).click();
  writeFileSync('/tmp/gwb-pixel.png', Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mP8z8BQz0AEYBxVSF+FABJADveWkH6oAAAAAElFTkSuQmCC', 'base64'));
  await page.locator('dialog input[type=file]').setInputFiles('/tmp/gwb-pixel.png');
  await page.locator('aside .preview').waitFor();
  assert.equal(await canvas.locator('img').getAttribute('width'), '10');
  await field('Alternative text').fill('A dot');
  await page.locator('aside').getByRole('button', { name: 'Replace image' }).click();
  await page.locator('dialog .grid button').first().waitFor();
  await shot('media');
  await page.locator('dialog').getByRole('button', { name: 'Close' }).click();
});
await test('unsaved changes are kept and restored', async () => {
  await output('Changes kept');
  const before = await rows();
  await edit(page, id);
  assert.equal((await rows()).length, 0);
  await page.getByRole('button', { name: 'Restore' }).click();
  assert.deepEqual(await rows(), before);
});
await test('published page looks like the editor', async () => {
  await page.locator('.title').fill('Editor test 2');
  await page.getByRole('button', { name: 'Publish' }).click();
  await output('Published');
  const visitor = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  await visitor.goto(`${url}/?page_id=${id}`);
  await page.locator('nav').click({ position: { x: 5, y: 5 } });
  const look = (e) => [...e.querySelectorAll('*')].map((n) => { const r = n.getBoundingClientRect(), s = getComputedStyle(n); return [n.tagName, n.className, Math.round(r.width), Math.round(r.height), s.color, s.fontSize]; });
  assert.deepEqual(await visitor.locator('.gwb-container').first().evaluate(look), await canvas.locator('.gwb-container').first().evaluate(look));
  assert.match(await visitor.title(), /Editor test 2/);
  assert.equal(await visitor.locator('script[src*=goo1-builder]').count(), 0);
  await shot('saved');
  await edit(page, id);
  assert.equal(await page.getByRole('button', { name: 'Restore' }).count(), 0);
});
await test('a second editor is noticed, nothing is overwritten silently', async () => {
  const other = watch(await context.newPage());
  await edit(other, id);
  await palette(other); await button('Heading', other).click();
  await other.keyboard.press('Control+s');
  await output('Saved', other);
  await other.close();
  await add('Text');
  await page.keyboard.press('Control+s');
  await page.getByRole('button', { name: 'Overwrite with my version' }).waitFor();
  await shot('conflict');
  await page.getByRole('button', { name: 'Overwrite with my version' }).click();
  await output('Saved');
});
await test('all elements work and look the same when published', async () => {
  const all = await create({ title: 'All elements', status: 'publish' });
  await edit(page, all);
  await palette();
  for (const type of await page.locator('.add button').allTextContents()) { if (/^(Post list|Page numbers|Comments)$/.test(type)) continue; await add(type); // they show samples in the editor
    await page.keyboard.press('Escape'); }
  const select = (name) => page.locator('nav [data-row]').filter({ has: page.locator('span').getByText(name, { exact: true }) }).first().click();
  await select('Video');
  await field('YouTube or Vimeo address').fill('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=42');
  await field('Privacy note').fill('A click loads YouTube.');
  await field('Title for screen readers').fill('Film');
  await select('Shortcode');
  await field('Shortcode').fill('[gwb_missing a="1"][caption width="100" caption="Works & runs"]x[/caption]');
  await select('HTML');
  await field('HTML').fill('<table><tr><td>Cell</td></tr></table>');
  await select('Icon');
  await page.locator('aside').getByRole('button', { name: /Choose icon/ }).click();
  await page.locator('dialog input').fill('house fill');
  await page.locator('dialog .grid button').first().waitFor();
  await shot('icons');
  await page.locator('dialog .grid').getByRole('button', { name: 'house-fill', exact: true }).click();
  await select('Icon list');
  await page.locator('aside summary').getByText('Second point').click();
  await page.locator('aside details[open]').getByLabel('Text', { exact: true }).fill('Changed');
  await page.locator('aside').getByRole('button', { name: 'Add item' }).click();
  // Double-click changes the text that was hit, also when an element has several.
  await canvas.locator('.gwb-iconbox .gp-text').dblclick();
  await page.keyboard.type('Typed'); await page.keyboard.press('Escape');
  assert.equal(await canvas.locator('.gwb-iconbox .gp-title').innerText(), 'Heading');
  assert.equal(await canvas.locator('.gwb-iconbox .gp-text').innerText(), 'Typed');
  await page.keyboard.press('Control+s');
  await output('Saved');
  await shot('elements');
  const visitor = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  const requests = [];
  visitor.on('request', (r) => requests.push(r.url()));
  await visitor.goto(`${url}/?page_id=${all}`);
  const look = (e) => [...e.querySelectorAll('[class*=gwb-], [class*=gwb-] *')].filter((n) => !n.matches('.gwb-container, .gwb-grid, .gwb-slideshow, .gwb-slideshow *, dialog, dialog *, [type=hidden], .gp-trap, .gp-trap *, .gp-status, .gp-nav, .gp-nav *')).map((n) => { const r = n.getBoundingClientRect(), s = getComputedStyle(n); return [n.tagName, Math.round(r.width), Math.round(r.height), s.color, s.fontSize].join(' '); });
  await page.locator('nav h2').first().click(); await page.waitForTimeout(200);
  assert.deepEqual(deep(await visitor.locator('body').evaluate(look), await canvas.locator('body').evaluate(look)), []);
  assert.match(await visitor.locator('.wp-caption').innerText(), /Works & runs/);
  assert.equal(await visitor.locator('td').innerText(), 'Cell');
  assert.ok(!requests.some((r) => /youtube|vimeo/.test(r)), 'nothing is loaded from YouTube before the click');
  await visitor.locator('a.gwb-video').click();
  assert.match(await visitor.locator('iframe.gwb-video').getAttribute('src'), /youtube-nocookie\.com\/embed\/dQw4w9WgXcQ\?.*start=42/);
  await visitor.setViewportSize({ width: 390, height: 800 });
  assert.equal(await visitor.evaluate(() => document.documentElement.scrollWidth), 390);
  if (shots) await visitor.screenshot({ path: `${shots}/elements-phone.png`, fullPage: true });
});
await test('design of the website, classes and sections', async () => {
  const before = (await api('/gwb/v1/design')), made = [];
  const styled = await create({ title: 'Design', status: 'publish' });
  try {
    await edit(page, styled);
    await add('Container'); await add('Heading'); await add('Text');
    await page.getByRole('button', { name: 'Design of the website' }).click();
    await page.locator('aside').getByRole('button', { name: 'Add color' }).click();
    await page.keyboard.type('Brand');
    await page.locator('aside').getByLabel(/^(New|Brand): Value/).fill('#0000ff');
    await shot('site');
    await page.getByRole('button', { name: 'Design of the website' }).click();
    await canvas.locator('h2').click();
    await page.locator('.tabs button').nth(1).click();
    await page.locator('aside').getByLabel('Class', { exact: true }).fill('loud');
    await page.locator('aside').getByRole('button', { name: 'Add class' }).click();
    await page.locator('aside .row:has(label:text-is("Color")) + .swatches').getByRole('button', { name: 'Brand' }).click();
    const color = (where, what) => where.locator(what).first().evaluate((e) => getComputedStyle(e).color);
    assert.equal(await color(canvas, 'h2.loud'), 'rgb(0, 0, 255)');
    await shot('class');
    await page.locator('aside').getByRole('button', { name: 'This element' }).click();
    await field('Color').fill('#00ff00');
    await page.waitForTimeout(150);
    assert.equal(await color(canvas, 'h2.loud'), 'rgb(0, 255, 0)', 'the element wins against its class');
    await field('Color').fill('');
    await page.locator('nav [data-row]').first().click();
    await page.locator('aside').getByRole('button', { name: 'Save as section' }).click();
    await page.locator('#part-name').fill('Hero');
    await page.locator('dialog').getByRole('button', { name: 'Save as section' }).click();
    await output('Saved as section');
    assert.deepEqual(await rows(), ['Hero']);
    await page.keyboard.press('Control+s');
    await output('Saved');
    const visitor = await (await browser.newContext()).newPage();
    await visitor.goto(`${url}/?page_id=${styled}`);
    assert.equal(await color(visitor, 'h2.loud'), 'rgb(0, 0, 255)');
    const [opened] = await Promise.all([context.waitForEvent('page'), page.locator('aside').getByRole('link', { name: 'Edit section' }).click()]);
    watch(opened);
    await opened.frameLocator('iframe').locator('h2').dblclick();
    await opened.keyboard.type('Everywhere'); await opened.keyboard.press('Escape'); await opened.keyboard.press('Control+s');
    await output('Saved', opened);
    await opened.close();
    await visitor.reload();
    assert.equal(await visitor.locator('h2.loud').innerText(), 'Everywhere');
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
    await canvas.getByText('Everywhere').waitFor();
    await page.locator('nav [data-row]').first().click();
    await page.locator('aside').getByRole('button', { name: 'Turn into a copy' }).click();
    assert.deepEqual(await rows(), ['Container', 'Everywhere', 'Text']);
    await page.keyboard.press('Control+z');
    assert.deepEqual(await rows(), ['Hero']);
  } finally {
    for (const part of await api('/gwb/v1/parts')) if (part.title === 'Hero') parts.push(part.id);
    const now = await api('/gwb/v1/design');
    await api('/gwb/v1/design', 'POST', { design: before.design, version: now.version });
  }
});
await test('post lists, dynamic values and menus', async () => {
  const posts = [];
  for (const title of ['Zebra & co', 'Yak']) posts.push((await api('/wp/v2/posts', 'POST', { title, status: 'publish', excerpt: `About ${title}` })).id);
  const list = await create({ title: 'Blog', status: 'publish' });
  try {
    await edit(page, list);
    await add('Post list');
    await canvas.getByText('Zebra & co', { exact: true }).waitFor();
    assert.equal(await canvas.locator('.gwb-posts > article').first().locator('h3').innerText(), 'Yak');
    await field('Number').fill('2');
    await page.waitForTimeout(400);
    assert.equal(await canvas.locator('.gwb-posts > article').count(), 2);
    await shot('posts');
    await canvas.locator('.gwb-posts h3').first().dblclick();
    await page.keyboard.press('End'); await page.keyboard.type('!'); await page.keyboard.press('Escape');
    assert.deepEqual(await canvas.locator('.gwb-posts h3').allInnerTexts(), ['Yak!', 'Zebra & co!']);
    await page.locator('nav').click({ position: { x: 3, y: 3 } });
    await page.keyboard.press('Escape'); await page.keyboard.press('Escape'); await page.keyboard.press('Escape');
    await add('Heading');
    await page.locator('aside').getByLabel('Text', { exact: true }).fill('From ');
    await page.locator('aside').getByLabel('Insert dynamic value').first().selectOption('site.year');
    await canvas.getByText(`From ${new Date().getFullYear()}`).waitFor();
    await page.keyboard.press('Control+s');
    await output('Saved');
    const visitor = await (await browser.newContext()).newPage();
    await visitor.goto(`${url}/?page_id=${list}`);
    assert.deepEqual(await visitor.locator('.gwb-posts h3').allInnerTexts(), ['Yak!', 'Zebra & co!']);
    assert.equal(await visitor.locator('h2').last().innerText(), `From ${new Date().getFullYear()}`);
  } finally { for (const p of posts) await api(`/wp/v2/posts/${p}&force=true`, 'DELETE'); }
});
await test('header made with the builder', async () => {
  const menu = await api('/wp/v2/menus', 'POST', { name: `Test ${Date.now()}` });
  for (const title of ['Home', 'About us']) await api('/wp/v2/menu-items', 'POST', { title, url: `${url}/#${title.length}`, menus: menu.id, status: 'publish' });
  try {
    await page.goto(`${url}/wp-admin/options-general.php?page=goo1-builder`);
    await shot('places');
    await page.locator('tr').filter({ has: page.locator('label').getByText('Header', { exact: true }) }).getByRole('link', { name: 'Create' }).click();
    await page.waitForURL(/gwb_edit/);
    parts.push(Number(new URL(page.url()).searchParams.get('post')));
    await page.frameLocator('iframe').locator('.gwb-menu .gp-link').first().waitFor();
    await page.locator('nav [data-row]').filter({ hasText: 'Menu' }).click();
    await field('Menu').selectOption(String(menu.id));
    await page.frameLocator('iframe').getByText('About us').first().waitFor();
    await api('/wp/v2/menu-items', 'POST', { title: 'Added later', url: `${url}/#later`, menus: menu.id, status: 'publish' });
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
    await page.frameLocator('iframe').getByText('Added later').first().waitFor();
    await canvas.getByText('About us').waitFor();
    await shot('header');
    await page.keyboard.press('Control+s');
    await output('Saved');
    const phone = await (await browser.newContext({ viewport: { width: 390, height: 700 } })).newPage();
    await phone.goto(`${url}/?page_id=${id}`);
    await phone.goto(`${url}/`);
    assert.equal(await phone.locator('header').count(), 1);
    assert.equal(await phone.getByText('About us').isVisible(), false);
    await phone.getByRole('button', { name: 'Menu' }).click();
    await phone.getByText('About us').waitFor();
    if (shots) await phone.screenshot({ path: `${shots}/menu-phone.png` });
    await phone.keyboard.press('Escape');
    await phone.getByText('About us').waitFor({ state: 'hidden' });
    await phone.setViewportSize({ width: 1300, height: 700 });
    assert.equal(await phone.getByText('About us').isVisible(), true);
    assert.equal(await phone.getByRole('button', { name: 'Menu' }).isVisible(), false);
  } finally { await api(`/wp/v2/menus/${menu.id}&force=true`, 'DELETE'); }
});
await test('clients change texts only', async () => {
  const name = `client${Date.now()}`, person = await api('/wp/v2/users', 'POST', { username: name, email: `${name}@example.org`, password: name, roles: ['editor'], locale: 'en_US' });
  const theirs = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  try {
    const own = watch(await theirs.newPage());
    await own.goto(`${url}/wp-login.php`);
    await own.fill('#user_login', name); await own.fill('#user_pass', name);
    await Promise.all([own.waitForURL(/wp-admin/), own.click('#wp-submit')]);
    await edit(own, id);
    const view = own.frameLocator('iframe');
    assert.equal(await own.locator('.add, .tabs').count(), 0);
    await view.locator('h2').first().dblclick();
    await own.keyboard.type('By the client'); await own.keyboard.press('Escape');
    const count = await own.locator('nav [data-row]').count();
    await own.keyboard.press('Delete'); await own.keyboard.press('Control+d');
    assert.equal(await own.locator('nav [data-row]').count(), count);
    if (shots) await own.screenshot({ path: `${shots}/client.png` });
    await own.keyboard.press('Control+s');
    await output('Saved', own);
    assert.match(JSON.stringify(await api(`/gwb/v1/pages/${id}`)), /By the client/);
  } finally { await theirs.close(); await api(`/wp/v2/users/${person.id}&force=true&reassign=1`, 'DELETE'); }
});
await test('form, popup, accordion and carousel', async () => {
  const id = await create({ title: 'Interaction', status: 'publish' });
  await edit(page, id);
  await add('Form');
  assert.deepEqual(await canvas.locator('.gwb-form .gp-label').allInnerTexts(), ['Name', 'Email *', 'Message *']);
  await page.locator('aside summary').filter({ hasText: 'Message' }).click();
  await page.locator('aside details[open]').getByLabel('Type', { exact: true }).selectOption('single-choice');
  await page.locator('aside details[open]').getByLabel('Options, one per line').fill('Red\nBlue');
  assert.deepEqual(await canvas.locator('.gwb-form input[type=radio]').evaluateAll((all) => all.map((r) => r.value)), ['Red', 'Blue']);
  await shot('form');
  await page.locator('nav [data-row]').first().click();
  await add('Accordion'); await add('Popup');
  const hint = await page.locator('aside').getByText(/^Links to #popup-/).innerText();
  const anchor = /#(popup-[a-z0-9]+)/.exec(hint)[1];
  await canvas.locator('dialog h2').getByText('Headline').waitFor();
  await page.locator('nav [data-row]').first().click();
  await add('Carousel');
  assert.equal(await canvas.locator('.gwb-carousel .gp-track > *').count(), 4);
  await canvas.locator('.gp-track').evaluate((track) => track.scrollTo({ left: 400, behavior: 'instant' }));
  const before = await canvas.locator('.gp-track').evaluate((track) => track.scrollLeft);
  await field('Name for screen readers').fill('Our work');
  assert.ok(before > 0 && await canvas.locator('.gp-track').evaluate((track) => track.scrollLeft) === before);
  await page.locator('aside').getByRole('button', { name: 'Design' }).click();
  await shot('carousel');
  await page.locator('nav [data-row]').first().click();
  await add('Button');
  await page.locator('aside').getByRole('button', { name: 'Content' }).click();
  await field('Address').fill(`#${anchor}`);
  await page.keyboard.press('Control+s');
  await output('Saved');

  const visitor = await browser.newContext({ viewport: { width: 1200, height: 900 } }), front = watch(await visitor.newPage());
  await front.goto(`${url}/?page_id=${id}`);
  const dialog = front.locator('dialog');
  assert.equal(await dialog.isVisible(), false);
  await front.getByRole('link', { name: 'Button' }).click();
  await dialog.getByText('Headline').waitFor();
  if (shots) await front.screenshot({ path: `${shots}/popup.png` });
  await dialog.getByRole('button', { name: 'Close' }).click();
  assert.equal(await dialog.isVisible(), false);
  await front.goto(`${url}/?page_id=${id}#${anchor}`); await front.reload();
  assert.equal(await dialog.isVisible(), true);
  await front.mouse.click(5, 5);
  assert.equal(await dialog.isVisible(), false);
  const items = front.locator('details');
  await items.nth(1).locator('summary').click();
  assert.deepEqual(await items.evaluateAll((all) => all.map((d) => d.open)), [false, true]);
  const next = front.getByRole('button', { name: 'Next' }), back = front.getByRole('button', { name: 'Previous' });
  assert.deepEqual([await back.isDisabled(), await next.isDisabled()], [true, false]);
  await next.click();
  await front.waitForFunction(() => document.querySelector('.gwb-carousel [data-step="1"]').disabled);
  assert.equal(await back.isDisabled(), false);
  if (shots) await front.screenshot({ path: `${shots}/interaction.png`, fullPage: true });
  await front.waitForTimeout(1500);
  await front.getByLabel('Name', { exact: true }).fill('Eve');
  await front.getByLabel('Email').fill('eve@example.com');
  await front.getByRole('button', { name: 'Send' }).click();
  assert.equal(await front.locator('.gp-status').innerText(), '');
  await front.getByLabel('Blue').check();
  await front.getByRole('button', { name: 'Send' }).click();
  await front.locator('.gp-status').filter({ hasText: /has been sent|could not be sent. Please contact/ }).waitFor();
  await visitor.close();
});
await test('warns before replacing content of the WordPress editor', async () => {
  const old = await create({ title: 'Old', status: 'publish', content: '<!-- wp:paragraph --><p>Old text</p><!-- /wp:paragraph -->' });
  await edit(page, old);
  assert.match(await page.locator('.notes').innerText(), /replaces it/);
});
await test('ways into the editor', async () => {
  const id = await create({ title: 'Way in', status: 'publish', content: '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->' });
  await page.goto(`${url}/wp-admin/post.php?post=${id}&action=edit`);
  const top = page.locator('.editor-header a#gwb-edit-button');
  assert.match(await top.getAttribute('href'), new RegExp(`gwb_edit&post=${id}$`));
  // A page that was never saved is saved as a draft on the way.
  await page.goto(`${url}/wp-admin/post-new.php?post_type=page`);
  await Promise.all([page.waitForURL(/gwb_edit/), top.evaluate((a) => a.click())]);
  const fresh = Number(new URL(page.url()).searchParams.get('post'));
  pages.push(fresh);
  assert.equal((await api(`/wp/v2/pages/${fresh}&context=edit`)).status, 'draft');
  assert.ok(await palette().then(() => button('Heading').isVisible()));
  await page.goto(`${url}/wp-admin/admin.php?page=gwb`);
  await shot('start');
  await Promise.all([page.waitForURL(new RegExp(`gwb_edit&post=${id}$`)), page.locator('tr', { hasText: 'Way in' }).getByRole('link').click()]);
  await page.goto(`${url}/wp-admin/admin.php?page=gwb`);
  await Promise.all([page.waitForURL(/gwb_edit/), page.locator('#toplevel_page_gwb').getByRole('link', { name: 'New page' }).click()]);
  pages.push(Number(new URL(page.url()).searchParams.get('post')));
});
await test('no errors in the console', async () => assert.deepEqual(errors, []));

for (const part of parts) {
  await page.goto(`${url}/wp-admin/edit.php?post_type=gwb_part`);
  await page.goto(await page.locator(`#post-${part} .trash a`).evaluate((a) => a.href));
}
const media = await api('/wp/v2/media&search=gwb-pixel');
for (const m of media) await api(`/wp/v2/media/${m.id}&force=true`, 'DELETE');
for (const p of pages) await api(`/wp/v2/pages/${p}&force=true`, 'DELETE');
await browser.close();
