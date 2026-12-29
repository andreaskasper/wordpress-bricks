<img src="assets/logo.svg" alt="" width="96" height="96">

# Bricks

A visual page builder for WordPress whose finished pages carry almost no
builder at all. You edit on the real page; on save it is compiled to plain
HTML and one small stylesheet.

> **Status: early development.** Pages can be built in the visual editor with 26
> elements, from containers and grids to menus, post lists, forms and popups, plus 13 for shops with WooCommerce. Colors, fonts, sizes and classes
> apply to the whole site, sections can be reused on many pages, and clients get a simple
> view for texts and images. Headers, footers and templates for posts and archives can be
> built as well, also in other themes. Product pages, the shop, cart, checkout and
> account can be designed too. A setup page prepares new websites. Pages made with Elementor
> or Bricks Builder can be imported, the latter not yet tested with a real installation. Claude and other
> programs can read and change pages through the Abilities API of WordPress. What follows is in the
> [plan](docs/PLAN.md) and the [decisions](docs/ENTSCHEIDUNGEN.md) (German). The
> format may still change, so please do not use it on live websites yet.
>
> This project is not affiliated with Bricks Builder (bricksbuilder.io).

## Why

Page builders make editing easy, but every visitor pays for it. Six home pages
of sites running Elementor, measured on 29 December 2026, link to this much:

| | Range |
|---|---|
| Stylesheets | 15 to 45 files, 86 to 154 KB |
| Scripts | 11 to 38 files, 224 to 369 KB |
| HTML elements | 299 to 2,086 |

Sizes are compressed transfer sizes of everything linked on the page, so theme
and other plugins are included.

## Approach

- **Compile on save.** The page is stored as structured data and turned into
  HTML and CSS once, when you save. Visitors get the result.
- **No JavaScript by default.** Scripts load only on pages with an element that needs one.
- **Edit what you get.** The canvas is the real page with your theme's styles.
- **Open to developers.** A custom element is a short JSON description in a plugin or child theme.
- **No lock-in.** The compiled HTML lives in the normal WordPress content, so
  the text and structure stay when the plugin is switched off.
- **Clean markup.** A heading is one `<h2>`, without wrapper `<div>`s.
- **Automatic updates** from GitHub releases, shown in the normal WordPress update screen.

Version 1.0 will cover whole sites, WooCommerce and importing existing Elementor and
Bricks Builder pages. Bricks Base is the lightweight theme made for it.

## Performance budget

What the builder itself may add to a page, on top of the theme. The release
build is meant to fail when a test page exceeds it.

| | Limit |
|---|---|
| JavaScript, static page | 0 KB |
| JavaScript, page with menu, popup and form | 10 KB gzip |
| CSS per page | 15 KB gzip |
| Extra database queries, static page | 0 |
| Wrapper elements per content element | 0 |

## Requirements

WordPress 7.1 or newer, PHP 8.1 or newer.

## Development

    composer install
    npm ci && npm run build
    composer unit
    composer stan
    npm run golden              # PHP and TypeScript compilers return the same bytes
    tests/integration/run.sh   # needs WP-CLI and an empty database, see the file

`plugin/` and `theme/` are the two packages, `tools/build.php` builds and signs them.

## Documentation

- Guide: [English](docs/GUIDE.md), [German](docs/ANLEITUNG.md)
- [Page format and custom elements](docs/FORMAT.md)
- [Plan and architecture](docs/PLAN.md) (German)
- [Decisions](docs/ENTSCHEIDUNGEN.md) (German)

## License

[GPL-2.0-or-later](LICENSE)

## Author

[Andreas Kasper](https://goo1.de)
