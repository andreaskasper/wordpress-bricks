=== Bricks ===
Tested up to: 7.2
License: GPL-2.0-or-later

Visual website builder that compiles pages to plain HTML and CSS when you save.

Icons: Bootstrap Icons, MIT License, https://icons.getbootstrap.com

== Changelog ==

= 0.1.0-alpha.16 =

* The editor is easier to find your way around in: icons at the top, elements in groups that open and close, a panel you can make wider or hide.
* Handles on the page: add something above a section, drag or delete it, open an element with the pencil. A plus in empty containers and at the end of the page.
* The title of the page opens a list of pages edited recently, a search and a way to a new page.
* Each setting shows the screen size it applies to and lets you change it. The globe takes a value of the website.
* "Edit with Bricks" in the bar at the top of the website also leads to the header, the footer, sections and the design. "Renew files" writes all pages and stylesheets again.

= 0.1.0-alpha.15 =

* New page template: full width, without title. Pages Elementor shows in full width get it with the import.
* With the theme Hello Elementor, pages made with Bricks are as wide as those made with Elementor.
* Whoever installed a preview version by hand is offered the next one, without changing a setting first.
* The import no longer warns about visitors when only the time zone of a restriction is set.
* Four German texts were missing, among them the number of remarks in the import.

= 0.1.0-alpha.14 =

* Form entries are kept in WordPress as well as sent by email, under Bricks → Form entries: search, filter by page, export as CSV. This also applies to forms you already have. Switch off "Save entries in WordPress" in a form that should only send email.
* Under Settings → Bricks you choose which roles read entries and after how many days they are deleted. The privacy tools of WordPress export and erase them. Deleting the plugin deletes the entries.
* Entrance animations for every element: fade in, from four sides or zoom in, when a visitor scrolls to it.
* New element: background slideshow for containers.
* Visitors who asked for less motion see neither of the two move.
* The imports from Elementor and Bricks Builder take over entrance animations, the one from Elementor background slideshows too.

= 0.1.0-alpha.13 =

* Claude and other programs can read, create and change pages, sections and the design, through the Abilities API of WordPress. They have the same rights as the user they are signed in as, new pages start as drafts, and a page somebody is editing is left alone.

= 0.1.0-alpha.12 =

* New element for shops: Product filter. Visitors narrow the shop down by category, price, attributes, rating, stock and sale, without JavaScript. Use one element for each filter in the template of the shop, next to a product list that shows "Current".

= 0.1.0-alpha.11 =

* Bricks → Setup prepares a new website: colors, fonts, header, footer, templates, first pages and, if you like, the theme. Nothing that exists is overwritten.
* Import from Bricks Builder: pages, templates, popups, colors, variables, theme styles and global classes. It follows the data format of Bricks Builder and has not been tested with a real installation yet.
* A guide in English and German, linked on the start page.
* The page in the editor no longer has an empty strip at the top.

= 0.1.0-alpha.10 =

* Shop with WooCommerce: 12 new elements for product lists, price, add to cart, product pictures, details, rating, short description, sale badge, cart, sorting, breadcrumb and the pages cart, checkout and account.
* Ready-made templates for the product page and the shop under Settings → Bricks → Parts of the website.
* Without WooCommerce none of this is loaded.
* The import from Elementor takes over the widgets of a shop.

= 0.1.0-alpha.9 =

* Import from Elementor: Bricks → Import from Elementor turns pages, posts, templates and popups into pages of Bricks, with colors and fonts of the website.
* The import works on a copy and lists what could not be taken over. Your website changes only when you choose "Use this version", and you can go back at any time.
* Lengths can use calc(), min() and max(). Corners can have four different radii.
* Pages whose template came from a former theme can be saved.

= 0.1.0-alpha.8 =

* Bricks has its own entry in the menu, with a start page that lists your pages and opens them in the editor.
* A hint with a button to the first page after activation.
* A button "Edit with Bricks" at the top of the editor of WordPress, in the block editor and the classic one.
* In the editor, elements and settings are on the left. Settings have three tabs: Content, Design and Advanced. The structure is on the right and can be hidden.
* The download is called goo1-bricks.zip. Updates work as before.

= 0.1.0-alpha.7 =

* New element: form. It sends an email, works without JavaScript and keeps spam out without a captcha or outside services.
* New elements: popup, accordion and carousel. Popups open from a link, after some time, after scrolling or when leaving.
* Scripts load only on pages that need them, less than 3 KB together.

= 0.1.0-alpha.6 =

* Build the header, the footer and templates for posts, archives, search results and missing pages. Choose them under Settings, Bricks. This works in other themes too.
* New elements: menu, post list, page numbers, post content, comments and search.
* Dynamic values in texts, links and images, for example the title or the picture of a post.
* The menu for phones works without JavaScript.

= 0.1.0-alpha.5 =

* Colors, fonts, sizes and classes for the whole website.
* Reusable sections: change once, updated on every page.
* A simple view for clients: they change texts, links and images, the layout stays. Choose the roles for the whole editor under Settings, Bricks. Until then only administrators have it.

= 0.1.0-alpha.4 =
* New elements: grid, divider, spacer, video, icon, icon list, icon box, image box, social icons, shortcode and HTML.
* More than 2,000 icons to choose from. Only the ones you use become part of the page.
* YouTube and Vimeo load only after a click.
* Phones load smaller versions of images. Choose existing images again to get them.

= 0.1.0-alpha.3 =
* The visual editor: drag and drop, text typed on the page, styles for desktop, tablet and phone, undo, copy and paste, images from the media library.
* Changes that are not saved yet are kept and can be restored.

= 0.1.0-alpha.2 =
* Pages are stored in their own format and compiled to HTML and CSS. No editor yet.
* Developers can register their own elements.
* Versions the selected channel does not offer can be installed by hand again.

= 0.1.0-alpha.1 =
* Plugin scaffold with settings page and signed updates from GitHub. No editor yet.
