// Writes plugin/build/icons.json from Bootstrap Icons: { name: outline }. Runs with npm run build.
import { copyFileSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';

const dir = new URL('../node_modules/bootstrap-icons/icons/', import.meta.url);
/** Joined into one path these would look different, or are not made of paths. */
const skip = new Set(readFileSync(new URL('icons-skip.txt', import.meta.url), 'utf8').split(/\s+/));
/** Each path starts on its own, so a relative start has to become an absolute one. */
export const outline = (svg) => [...svg.matchAll(/ d="([^"]+)"/g)].map(([, d]) => d.replace(/^m\s*(-?(?:\d+\.?\d*|\.\d+))[ ,]?(-?(?:\d+\.?\d*|\.\d+))(?=(\s*[-\d.])?)/, (_, x, y, more) => `M${x} ${y}${more ? 'l' : ''}`)).join('');
const icons = {};
for (const file of readdirSync(dir)) {
  const name = file.slice(0, -4), d = outline(readFileSync(new URL(file, dir), 'utf8'));
  if (file.endsWith('.svg') && !skip.has(name) && d) icons[name] = d;
}
writeFileSync(new URL('../plugin/build/icons.json', import.meta.url), JSON.stringify(icons));
copyFileSync(new URL('../node_modules/bootstrap-icons/LICENSE', import.meta.url), new URL('../plugin/build/icons-license.txt', import.meta.url));
