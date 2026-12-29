# Page format and elements

Version 1, not yet final. Until 1.0 it can change between previews.

## Page

A page is stored as JSON in a hidden child post. Visitors never load it.

```json
{
  "v": 1,
  "root": [
    {
      "id": "k3x9a1",
      "type": "heading",
      "props": { "text": "Hello <em>world</em>", "level": "h1" },
      "styles": {
        "base": { "color": "var(--gwb-accent)", "font-size": "clamp(2rem, 4vw + 1rem, 4rem)" },
        "sm": { "text-align": "center" },
        "base:hover": { "color": "#a32c00" }
      },
      "classes": ["intro"],
      "anchor": "start",
      "name": "Page title"
    }
  ]
}
```

- `props` holds only strings, except for `link`, `image` and `list`. Missing values use the default of the element.
- `styles` keys are `[part/]breakpoint[:hover]`. Breakpoints are `base`, `md` (up to 1024 px) and `sm` (up to 767 px).
- Allowed style properties and values are in [`styles.json`](../plugin/elements/styles.json). Anything else is dropped when saving.
- `classes`, `anchor` (the HTML id), `name` (label in the editor) and `children` are optional.
- An element whose plugin is switched off keeps its data. Only its children are printed.
- A page saved by a newer plugin version is not opened, so nothing gets lost.

## Design of the website

The option `gwb_design` holds what applies to all pages. On save it becomes one stylesheet,
`uploads/gwb/site-HASH.css`, which loads before the one of the page.

| Key | Content |
|---|---|
| `colors`, `fonts`, `sizes` | Lists of `{id, name, value}`. Pages use them as `var(--gwb-color-ID)`, `var(--gwb-font-ID)` and `var(--gwb-size-ID)`. |
| `classes` | Lists of `{name, styles}` with the same style keys as an element, without parts. |
| `css` | Own CSS, only for users who may write HTML. |

The styles of an element win against its classes, and classes win against the basics of the element type.
`text`, `background` and `link` (colors), `body` and `heading` (fonts) are used by the Bricks Base theme.

## Reusable sections

A section is a post of the type `gwb_part` with a tree like a page. Pages contain an element
`{"type": "part", "props": {"ref": "123"}}`, which is saved as the block `<!-- wp:gwb/part {"id":123} /-->`
and filled in on every request.

## Dynamic values

A text or address can contain names like `{{post.title}}`, `{{post.url}}`, `{{site.year}}` or
`{{post.meta.price}}`. They are filled in on every request and always escaped. Custom fields need
permission: a plugin registered them with `show_in_rest`, they are listed under Settings → Bricks, or the
filter `gwb_meta_keys` adds them. Own values:

```php
add_filter( 'gwb_field_names', fn( $names ) => $names + [ 'shop.phone' => 'Phone' ] );
add_filter( 'gwb_field', fn( $value, $name ) => 'shop.phone' === $name ? '+49 30 1234' : $value, 10, 2 );
```

## Elements that differ on every request

An entry `{"block": "acme/events", "attrs": ["count"]}` in the view is saved as a block comment. Register
the block with a `render_callback` in PHP, and the editor shows its output too. Attributes come from
properties of the kinds `enum`, `bool`, `number` and `ref`. With `body` the block gets content,
for example a template for each entry of a list.

## More for the view

- `"if": "type", "is": ["a", "b"]` prints an entry only for these values, otherwise its `else`.
- An attribute can have `before` and `after`, for example `{"prop": "key", "after": "[]"}`.
  `{"own": true}` is the id of the element, for names that must be unique on a page.
- `"lines": "options"` repeats its `body` for every line of a property of kind `lines`. The line is `{"prop": "line"}`.
- `"anchor": "popup"` gives every new element an anchor like `popup-ab12`.

Further kinds: `lines` (one value per line), `mail` (email addresses, changed by full editors only) and
`key` (inside a list: a fixed name for every item, given by the server). `when` shows a property in the panel only
if another one has certain values. `translate` puts the default into new elements in the language of the user.

## Forms

A form is posted to the page it is on. The server reads its fields from the stored tree, checks the answers
stores them as an entry (post type `gwb_entry`, unless `store` is empty) and sends them by email. Against spam there are a hidden field, a signed time, the
disallowed words from Settings → Discussion and a limit of 20 messages in ten minutes for every form and visitor.

```php
// Another check, for example a captcha.
add_filter( 'gwb_form_spam', fn( $spam, $answers, $post ) => $spam || ! my_captcha_ok( $post ), 10, 3 );
// Change the email: to, subject, message, headers.
add_filter( 'gwb_form_mail', fn( $mail, $answers, $props ) => $mail, 10, 3 );
// Pass the answers on. Each has key, label, type and value.
add_action( 'gwb_form_sent', function ( $answers, $form, $props ) {}, 10, 3 );
```

In the browser a sent form fires the event `gwb:sent`, for example for statistics.

## Header, footer and templates

The option `gwb_places` maps places to sections: `header`, `footer`, `single-TYPE`, `archive-TYPE`, `search`
and `notfound`. Pages made with the builder keep their own layout, other posts get the template of their type around
their content. The page template `gwb-blank` shows a page without header and footer, `gwb-wide` shows it between them in full width and without its title.

## Shop

With WooCommerce there are the elements `products`, `price`, `addtocart`, `gallery`, `details`, `rating`, `summary`,
`sale`, `cart`, `sorting`, `filter`, `breadcrumb` and `shop` (cart, checkout or account). Without it they are not registered
and nothing is loaded. The places `single-product` and `archive-product` take the page of a product and the lists.
The usual hooks `woocommerce_before_single_product`, `woocommerce_after_single_product` and the tabs filter still run.
Further values: `{{post.price}}`, `{{post.saving}}`, `{{post.sku}}`, `{{post.stock}}`, `{{post.weight}}`, `{{post.size}}`.

```php
// Change which products a list shows.
add_filter( 'gwb_products_query', fn( $query, $attributes ) => $query, 10, 2 );
```

Parts of an element whose HTML comes from another plugin get their selector from `select`,
for example `"select": {"button": ".button"}`.

## Who may change what

Administrators have the whole editor. Under Settings → Bricks other roles can get it too, or a filter decides:

```php
add_filter( 'gwb_full_editor', fn( $full ) => $full || current_user_can( 'my_design_right' ) );
```

Everyone else changes texts, links, images and icons of pages they may edit. The server takes over only those.

## Your own element

An element is a description. PHP uses it when saving, the browser uses it while editing.

```php
add_action( 'gwb_elements', fn( $elements ) => $elements->register( __DIR__ . '/card.json' ) );
```

```json
{
  "type": "acme/card",
  "label": "Card",
  "group": "Acme",
  "props": {
    "title": { "kind": "text", "default": "Title" },
    "link": { "kind": "link" },
    "points": { "kind": "list", "props": { "text": { "kind": "inline" } } }
  },
  "view": [{
    "tag": "article",
    "body": [
      { "tag": "h3", "part": "title", "body": [{ "prop": "title" }] },
      { "if": "points", "tag": "ul", "body": [{ "each": "points", "body": [{ "tag": "li", "body": [{ "prop": "text" }] }] }] },
      { "if": "link.url", "tag": "a", "attrs": { "href": { "prop": "link.url" } }, "body": [{ "raw": "More" }] }
    ]
  }],
  "base": { "": { "display": "block" }, "title": { "margin": "0" } },
  "styles": { "": ["@place", "@box"], "title": ["@text"] },
  "script": "acme-card"
}
```

`start` (optional) holds styles a new element gets in the editor, with the same keys as in the tree, for example `{ "base": { "row-gap": "16px" } }`. They are stored with the element and can be changed or removed like any other style. `label` names an element or a property in the editor. `group` (optional) is the heading the element is listed under: `basic`, `more`, `site`, `shop` or a name of your own.

| Kind | Value | Printed |
|---|---|---|
| `text`, `number` | text | escaped |
| `inline` | text with links, bold and similar | as HTML, filtered |
| `rich` | HTML as in a post | as HTML, filtered |
| `html` | any HTML | filtered unless the user has `unfiltered_html` |
| `enum` | one of `values`, needs a `default` | may be used as a tag |
| `bool` | `"1"` or `""` | for `if` and `map` |
| `url` | http, https, mailto, tel, sms or relative | the only kind allowed in `href` and `src` |
| `link` | `url`, `target`, `rel` | `link.url` and so on |
| `image` | `id`, `url`, `alt`, `width`, `height`, `srcset`, `sizes` | `image.url` and so on |
| `icon` | outline of an icon in a 16 by 16 box | in the `d` of a `path` |
| `list` | items with their own `props` | with `each` |

Entries of a view:

- `tag` with `attrs`, `body` and `part`. The view has exactly one outer tag. A `part` can be styled on its own.
- `prop` prints a value, `raw` prints fixed HTML, `children` prints nested elements.
- Text is escaped, but quotes stay as they are, so shortcodes work in any text.
- `each` repeats its `body` for every item of a list. Inside, names refer to the item.
- `if` prints the entry only when the value is not empty, otherwise its `else`.
- An attribute with an empty value is left out unless it has `"keep": true`. `map` translates values.

`base` is CSS every instance gets, printed once per page. `styles` lists what users may change;
`@place`, `@layout`, `@box` and `@text` are groups. `script` is the handle of a registered
script, loaded only on pages with this element. Mistakes in a description are
reported with `_doing_it_wrong()` and the element is left out.

For output that differs on every request see "Elements that differ on every request" above.

## Checked against real Elementor pages

How often settings occur in the published Elementor data of four sites with about
7,300 elements. Not every setting was counted on every site, so the numbers are minimums.

| Elementor setting | Found | In this format |
|---|---|---|
| Column width | 1,467 | `width` per breakpoint |
| Padding and margin, all sides, per device | 2,235 | yes |
| Global colors and fonts | 811 | `var(--gwb-…)`, defined in M5 |
| Background color, gradient, image, overlay | 1,148 | yes, an overlay is a gradient layer above the image |
| Fixed background | 54 | yes |
| Font size, family, spacing, case | 1,361 | yes |
| CSS classes and ids | 400 | `classes`, `anchor` |
| Border, radius, shadow, text shadow | 299 | yes |
| Hide on a device | 50 | `display` per breakpoint |
| Dynamic values | 273 | M6 |
| Custom CSS | 143 | M5 |
| Background video | 56 | video element with `position: absolute` in a container |
| Entrance animation | 53 | `animation-name`, `animation-duration`, `animation-delay` |
| Background slideshow | 4 | element `slideshow` in a container |

## Import

`Import\Elementor` and `Import\BricksBuilder` turn the data of one page into this format without touching
WordPress. `Import\Kit` and `Import\BricksKit` do the same for colors, fonts and classes of the website. An
`Import\Source` knows where a builder keeps its data, and `Import\Importer` does the rest for both: copies,
the report and the way back.

- A page becomes a draft copy, a template becomes a published section (`gwb_part`). The source of a
  copy is stored in `_gwb_source`, its report in `_gwb_notes`.
- "Use this version" writes the copy into the original page, which keeps its address. The old content,
  template and mode are kept in `_gwb_elementor` or `_gwb_bricks_builder` until "Back to …" restores them.
  The data of the other builder is never changed.
- Elementor: colors become `--gwb-color-e-<id>`, fonts become classes `e-<name>`.
- Bricks Builder: colors and variables get names that start with `b-`, the look of its theme styles becomes classes
  such as `b-body` and `b-h1`. Global classes keep their names. Settings the editor does not offer become CSS in
  an HTML element at the end of the page.
- Taking the design over again replaces only what the import made.

## Abilities

Programs change pages through the [Abilities API](https://developer.wordpress.org/apis/abilities-api/) of WordPress.
All names start with `goo1-builder/`. Reading works with `GET` and `input[…]` in the address, writing with `POST` and
`{"input": {…}}` to `/wp-json/wp-abilities/v1/abilities/goo1-builder/NAME/run`.

| Name | What it does |
|---|---|
| `list-pages` | Pages, posts or sections, 50 at a time |
| `get-page` | Outline with ids, one element, or everything, and the `version` |
| `describe-elements` | Elements, their values, style properties and allowed values |
| `change-page` | `set`, `insert`, `move`, `copy` and `remove` for single elements, all or nothing |
| `create-page` | A new page or post (draft) or section |
| `get-design`, `change-design` | Colors, fonts, sizes, classes and own CSS |

Writing needs the `version` that was read (409 if it is out of date) and fails with 423 while somebody else has the
page open. Values that are not allowed are left out as in the editor and listed in `ignored`.
