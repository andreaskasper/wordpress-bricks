import { useId, useRef } from 'preact/hooks';
import { data, t, type Site, type Token } from './env';
import { Checked, Color, Fonts, styleValue } from './fields';
import { newId } from './tree';

type Group = 'colors' | 'fonts' | 'sizes';
const kinds: Record<Group, { title: string; add: string; property: string; value: string }> = {
  colors: { title: 'Colors', add: 'Add color', property: 'color', value: '#808080' },
  fonts: { title: 'Fonts', add: 'Add font', property: 'font-family', value: 'system-ui, sans-serif' },
  sizes: { title: 'Sizes', add: 'Add size', property: 'font-size', value: '16px' },
};

/** Colors, fonts, sizes and classes of the whole website. */
export function SitePanel({ site, set }: { site: Site; set: (site: Site, key?: string) => void }) {
  return <>
    <h2>{t('Design of the website')}</h2>
    <p>{t('Changes here show on all pages as soon as you save.')}</p>
    <Fonts site={site} own={false} />
    {(Object.keys(kinds) as Group[]).map((group) => <Tokens key={group} group={group} list={site[group]} set={(list, key) => set({ ...site, [group]: list }, key)} />)}
    <details open={site.classes.length > 0}><summary>{t('Classes')}</summary>
      {site.classes.length ? null : <p>{t('Give an element a class in its design settings. All elements with this class then look the same.')}</p>}
      {site.classes.map((c, i) => <div class="token-row" key={c.name}><code>.{c.name}</code><button onClick={() => set({ ...site, classes: site.classes.toSpliced(i, 1) })}>{t('Remove')}</button></div>)}
    </details>
    {data.css ? <OwnCss value={site.css} set={(css) => set({ ...site, css }, 'site css')} /> : null}
  </>;
}

function Tokens({ group, list, set }: { group: Group; list: Token[]; set: (list: Token[], key?: string) => void }) {
  const kind = kinds[group], fresh = useRef('');
  const change = (i: number, values: Partial<Token>) => set(list.with(i, { ...list[i], ...values }), `site ${group} ${i} ${Object.keys(values)[0]}`);
  return <details open><summary>{t(kind.title)}</summary>
    {list.map((token, i) => <div class="token-row" key={token.id}>
      <input aria-label={t('Name')} value={t(token.name)} ref={(e) => { if (e && token.id === fresh.current) { fresh.current = ''; e.focus(); e.select(); } }} onInput={(e) => change(i, { name: e.currentTarget.value })} />
      <span class="color">{group === 'colors' ? <Color value={token.value} label={t('Pick a color')} set={(value) => change(i, { value })} /> : null}
        <Checked label={`${t(token.name)}: ${t('Value')}`} list={group === 'fonts' ? 'families' : undefined} value={token.value} check={(v) => (v ? styleValue(kind.property, v) : null)} set={(value) => { if (value) change(i, { value }); }} /></span>
      <button aria-label={`${t('Remove')}: ${t(token.name)}`} title={t('Remove')} onClick={() => set(list.toSpliced(i, 1))}>×</button>
    </div>)}
    <div class="buttons"><button onClick={() => { const id = newId(); fresh.current = id; set([...list, { id, name: t('New'), value: kind.value }]); }}>{t(kind.add)}</button>
      {group === 'fonts' && data.fontPage ? <a class="button" href={data.fontPage} target="_blank" rel="noopener">{t('Install fonts')}</a> : null}</div>
    {group === 'fonts' ? <p>{t('Installed fonts are loaded from your own server. Reload the editor after installing one.')}</p> : null}
  </details>;
}

function OwnCss({ value, set }: { value: string; set: (css: string) => void }) {
  const id = useId();
  return <details open={value !== ''}><summary><label for={id}>{t('Own CSS')}</label></summary><textarea id={id} class="code" rows={10} spellcheck={false} value={value} onInput={(e) => set(e.currentTarget.value)} /></details>;
}
