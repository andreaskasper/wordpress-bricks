import type { JSX } from 'preact';

const icons: Record<string, string> = {
  price: 'M8 2.500h5.500V8L8 13.500 2.500 8zM11 5v.1',
  addtocart: 'M2 3h1.700l1.800 7h6.500l1.500-5H4.200M6.500 13.200v.1M11.200 13.200v.1M8.700 6v3M7.200 7.500h3',
  cart: 'M2 3h1.700l1.800 7h6.500l1.500-5H4.200M6.500 13.200v.1M11.200 13.200v.1',
  gallery: 'M2.500 2.500h11v7h-11zM2.500 11.500h3v2h-3zM6.500 11.500h3v2h-3zM10.500 11.500h3v2h-3z',
  details: 'M2.500 6h11v7.500h-11zM2.500 6V3h4v3M6.500 3.500h3.500V6',
  rating: 'M8 2.500l1.700 3.500 3.800.5-2.800 2.700.7 3.800L8 11.200 4.600 13l.7-3.800L2.500 6.500 6.300 6z',
  sale: 'M4 12L12 4M5 6a1 1 0 100-2 1 1 0 000 2M11 12a1 1 0 100-2 1 1 0 000 2',
  filter: 'M2 3h12l-4.500 5.500V13l-3-1.500V8.500Z',
  sorting: 'M5 3v10M2.500 10.500L5 13l2.500-2.500M9 4h5M9 8h3.500M9 12h2',
  breadcrumb: 'M2 8h2M6 5.500L8.500 8 6 10.500M10.500 8H14',
  shop: 'M2.500 6l1-3.500h9l1 3.500zM3.500 6v7.500h9V6M6.500 13.500V9.500h3v4',
  products: 'M2.500 2.500h4.500v5h-4.500zM9 2.500h4.500v5H9zM2.500 10h4.500M9 10h4.500M2.500 12.500h2.500M9 12.500h2.500',
  container: 'M2.500 3.500h11v9h-11zM5 6h6v4H5z', heading: 'M4 3v10M12 3v10M4 8h8', text: 'M2.500 4h11M2.500 8h11M2.500 12h7',
  part: 'M2.500 5.500L8 2.500l5.500 3L8 8.500zM2.500 8L8 11l5.500-3M2.500 10.500l5.500 3 5.500-3',
  menu: 'M2.500 4h11M2.500 8h11M2.500 12h11', posts: 'M2.500 3h4v4h-4zM9 4h4.500M9 6h3M2.500 9.500h4v4h-4zM9 10.500h4.500M9 12.500h3',
  pages: 'M2 6h3v4H2zM6.500 6h3v4h-3zM11 6h3v4h-3z', content: 'M3.500 2.500h9v11h-9zM5.500 5.500h5M5.500 8h5M5.500 10.500h3', comments: 'M2.500 3.500h11v7H7l-3 2.500v-2.500H2.500z', search: 'M10.500 7a3.500 3.500 0 11-7 0 3.500 3.500 0 017 0M9.500 9.500l4 4',
  grid: 'M2.500 3.500h11v9h-11zM6.200 3.500v9M9.800 3.500v9', divider: 'M2 8h12M5 5h6M5 11h6', spacer: 'M3 3h10M3 13h10M8 5v6M6.500 6.500L8 5l1.500 1.500M6.500 9.500L8 11l1.500-1.500',
  video: 'M2.500 3.500h11v9h-11zM7 6l3 2-3 2z', icon: 'M8 2.500l1.700 3.500 3.800.5-2.800 2.700.7 3.800L8 11.200 4.600 13l.7-3.800L2.500 6.500 6.300 6z',
  iconlist: 'M2.500 4l1 1 1.500-2M2.500 8.500l1 1 1.500-2M2.500 13l1 1 1.500-2M7.500 4h6M7.500 8.500h6M7.500 13h6', iconbox: 'M8 2l2.500 2.500L8 7 5.500 4.500zM3 10h10M5 13h6',
  imagebox: 'M3.500 2.500h9v5h-9zM3 10.500h10M5 13.500h6', social: 'M5.500 8a2 2 0 11-4 0 2 2 0 014 0M14.500 4a2 2 0 11-4 0 2 2 0 014 0M14.500 12a2 2 0 11-4 0 2 2 0 014 0M5.300 7l5.400-2.200M5.300 9l5.400 2.200',
  shortcode: 'M5 3H3v10h2M11 3h2v10h-2M9 5l-2 6', html: 'M5 4.500L1.500 8 5 11.500M11 4.500L14.500 8 11 11.500M9 3.500l-2 9',
  form: 'M2.500 2.500h11v3h-11zM2.500 7.500h11v3h-11zM2.500 13.500h5', accordion: 'M2.500 3h11v3h-11zM2.500 8.500h11M2.500 12.500h11', popup: 'M2.500 4.500h8v8h-8zM12 2.500h1.500V4M9.500 6.500l4-4', carousel: 'M5 3.500h6v9H5zM3 6L1.500 8 3 10M13 6l1.500 2-1.500 2',
  slideshow: 'M4.500 2.500h9v7h-9zM2.500 5v7.500h9M5 9l2.500-3 2 2 1.500-1.500 2.500 2.500',
  image: 'M2.500 3.500h11v9h-11zM3 11.500l3.500-4 2.500 3 2-2 2.500 3', button: 'M2.500 5h11v6h-11zM5.500 8h5',
  // the editor itself
  plus: 'M8 3v10M3 8h10', undo: 'M5.500 3L2.500 6l3 3M2.500 6H10a3.500 3.500 0 010 7H6', redo: 'M10.500 3l3 3-3 3M13.500 6H6a3.500 3.500 0 000 7h4',
  desktop: 'M2 3h12v8H2zM6 13.500h4M8 11v2.500', tablet: 'M3.500 2h9v12h-9zM7.500 12h1', phone: 'M5 2h6v12H5zM7.500 12h1',
  site: 'M8 2a6 6 0 100 12c1.200 0 1.500-.8 1.100-1.600-.5-1 .1-1.900 1.200-1.900H12A2 2 0 0014 8.500C14 4.900 11.300 2 8 2zM5 8.500v.1M6 5.500v.1M9.500 5v.1',
  layers: 'M8 2.500l6 3-6 3-6-3zM2 8l6 3 6-3M2 10.500l6 3 6-3', eye: 'M1.500 8S4 3.500 8 3.500 14.500 8 14.500 8 12 12.500 8 12.500 1.500 8 1.500 8zM10 8a2 2 0 11-4 0 2 2 0 014 0',
  pencil: 'M3 13l.6-2.600L10.800 3.200l2 2-7.200 7.200zM9.500 4.500l2 2', style: 'M8 2a6 6 0 100 12A6 6 0 008 2zM8 2v12M8 5h4.500M8 8h6M8 11h4.500',
  gear: 'M10 8a2 2 0 11-4 0 2 2 0 014 0M8 1.500v2M8 12.500v2M1.500 8h2M12.500 8h2M3.400 3.400l1.400 1.400M11.200 11.200l1.400 1.400M3.400 12.600l1.400-1.400M11.200 4.800l1.400-1.400',
  up: 'M8 13V3M4 7l4-4 4 4', down: 'M8 3v10M4 9l4 4 4-4', copy: 'M5.500 5.500h8v8h-8zM10.500 5.500v-3h-8v8h3', trash: 'M2.500 4.500h11M6 4.500v-2h4v2M4 4.500l.6 9h6.800l.6-9M6.700 7v4M9.300 7v4',
  save: 'M8 2.500l5.500 3L8 8.500 2.500 5.500zM2.500 9L8 12M11.500 9v5M9 11.500h5', open: 'M4 6l4 4 4-4', back: 'M10 4L6 8l4 4', next: 'M6 4l4 4-4 4', close: 'M4 4l8 8M12 4l-8 8',
  grip: 'M4 6v.1M8 6v.1M12 6v.1M4 10v.1M8 10v.1M12 10v.1', globe: 'M8 2a6 6 0 100 12A6 6 0 008 2zM2 8h12M8 2c-4 4-4 8 0 12M8 2c4 4 4 8 0 12',
  start: 'M2.500 3.500h11M2.500 6.500h7M2.500 9.500h11M2.500 12.500h7', center: 'M2.500 3.500h11M4.500 6.500h7M2.500 9.500h11M4.500 12.500h7', end: 'M2.500 3.500h11M6.500 6.500h7M2.500 9.500h11M6.500 12.500h7', justify: 'M2.500 3.500h11M2.500 6.500h11M2.500 9.500h11M2.500 12.500h11',
};
/** The outline of an element or a tool. Elements of other plugins get a plain block. */
export const Icon = ({ type }: { type: string }) => <svg viewBox="0 0 16 16" aria-hidden="true" class={type === 'grip' ? 'dots' : undefined}><path d={icons[type] ?? 'M8 2.500l5 2.750v5.500L8 13.500l-5-2.750v-5.500z'} /></svg>;


/** A button that shows an icon and says its name to screen readers and in the tooltip. */
export const Tool = ({ icon, label, ...rest }: { icon: string; label: string } & Omit<JSX.IntrinsicElements['button'], 'icon' | 'label'>) =>
  <button type="button" {...rest} class={`tool ${rest.class ?? ''}`} aria-label={label} title={label}><Icon type={icon} /></button>;
