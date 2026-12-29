# Guide

[Deutsch](ANLEITUNG.md)

For everyone who builds websites with Bricks. Custom elements and the data format are described in
[FORMAT.md](FORMAT.md).

## Install

1. Download `goo1-bricks.zip` from the [releases](https://github.com/andreaskasper/wordpress-bricks/releases).
2. In WordPress: Plugins → Add Plugin → Upload Plugin. Then activate it.

Bricks needs WordPress 7.1 and PHP 8.1. Updates appear under Dashboard → Updates like those of any other
plugin. As long as there are only preview versions, choose "Preview versions too" under Settings → Bricks.

At first the plugin changes nothing on your website. It works with any theme. **Bricks Base**, the theme made
for this builder, loads the least (`goo1-base.zip` on the same page).

## Set up a new website

Under **Bricks → Setup** you choose colors and fonts and tick what you want:

- header and footer, templates for posts, search and "Page not found", with WooCommerce also the product page and the shop
- the pages Home, About us, Contact (with a form) and Imprint
- if you like, the theme Bricks Base

Existing pages, menus and sections are not overwritten. "Publish the pages …" puts the pages online, adds them
to a menu if there is none yet and makes Home the front page. Without that tick the pages are drafts. The
imprint is always a draft because your details are missing. Colors, fonts and the parts you ticked apply
right away in either case.

## Edit a page

**Bricks → New page** creates one. Existing pages have a button **Edit with Bricks** at the top of the
WordPress editor.

- **On the left** are the elements in groups. Click one or drag it onto the page. Drag the right edge of the panel to make it wider, or hide it there.
- **In the middle** is the real page. Double-click a text to change it.
- **On the page** handles appear under the pointer: on a section, "+" adds something above it, and you can drag or delete it. The pencil opens the settings of an element. A "+" in an empty container or at the end of the page asks what to put there.
- When an element is selected, the left side shows its settings in three tabs: Content, Style, Advanced. The small device next to a setting switches between desktop, tablet and phone. The globe takes a color, font or size of the website.
- **On the right** you can show the structure, the tree of all elements. It also reaches elements hidden behind others.

The title of the page is at the top in the middle. Click it to change it, or to go to pages edited recently or to
a new one. Next to it you switch between desktop, tablet and phone. Tablet styles apply up to a width of 1024 pixels,
phone styles up to 767. Everything else comes from the desktop.

The editor keeps changes you have not saved and offers them the next time. Older states are in the
revisions of WordPress.

| Keys | |
|---|---|
| Ctrl/⌘ + S | Save |
| Ctrl/⌘ + Z | Undo, with Shift redo |
| Ctrl/⌘ + C, X, V | Copy, cut and paste an element, also to another page |
| Ctrl/⌘ + D | Duplicate |
| Alt + arrow up, down | Move an element |
| Delete | Remove |

## Colors, fonts and classes

**Design of the website** at the top of the editor holds colors, fonts, sizes and classes. A change there
applies to all pages after saving.

A class is a design with a name. Give it to elements and they all look the same. Install more fonts under
Appearance → Fonts, they come from your own server.

## Header, footer and templates

Under **Settings → Bricks → Parts of the website** you choose a section for each place or make one with
"Create". "From the theme" switches back.

Templates use dynamic values, such as the title or the picture of the post. The editor offers custom fields only
once their names are in the settings, so internal fields do not end up on the website by accident.

On the website itself, **Edit with Bricks** in the bar at the top leads to the page, its header and footer, and the
design. "Renew files" writes all pages and stylesheets again from what is stored, in case something looks wrong after
a move or an update.

You can save a part of a page as a section and use it on many pages. Change it once and it changes everywhere.

## Forms

The element "Form" sends an email to the address of the website or to the one you enter. Send a test
message to check that your website can send email. If nothing arrives, an SMTP plugin usually helps.

Every message is also listed under **Bricks → Form entries**, even if the email did not arrive. There you can search
them, filter them by page, export them as CSV and delete them. Administrators can read them, and the roles you choose
under Settings → Bricks.

Entries are personal data. Under Settings → Bricks you set after how many days they are deleted. By default they stay
until somebody deletes them. The tools of WordPress for exporting and erasing personal data find them by email address.
If a form should only send email, switch off "Save entries in WordPress" in that form.

## Animations and slideshows

**Entrance animation:** Choose an element and open **Advanced → Entrance animation**. The element comes in when a
visitor scrolls to it. Without a duration this takes 0.6 seconds.

**Background slideshow:** Drag the element "Background slideshow" into a container and choose the pictures. It fills
the container behind its content. The overlay above the pictures keeps texts readable.

Visitors who asked their system for less motion see the page without animations and only the first picture.

## For clients

Only administrators have the whole editor. Everyone else changes texts, links and images on pages they may
edit and cannot break the layout. Allow more roles under Settings → Bricks.

## Edit with Claude

Claude and other programs can read and change pages. Bricks registers seven abilities with WordPress: list,
read, create and change pages, describe the elements, read and change the design. Claude needs a connection
to your website, for example the plugin goo1 Claude Bridge or the MCP adapter of WordPress.

- Claude has the rights of the user it is signed in as, and never more.
- New pages start as drafts. Changes to a published page are visible at once. The revisions of WordPress
  bring the old version back.
- A page somebody has open in the editor is not changed.

For example, say: "Read the home page and shorten the headings."

## Move from Elementor or Bricks Builder

Make a backup first and leave the old plugin or theme switched on.

1. Open **Bricks → Import from Elementor** or **Import from Bricks Builder**. The entry appears when there are
   such pages.
2. Import a page. This makes a copy, the original stays as it is. Colors, fonts and classes come with the first page.
3. Read the remarks. They list what is missing or looks different, such as scroll effects, custom code or features of
   other extensions.
4. Compare the copy with the original and improve it in the editor.
5. **Use this version** puts it in the place of the original, at the same address. "Back to …" brings the original back.
6. Templates for header, footer and the like become sections. Choose them under Settings → Bricks.

Switch the old builder off only when all pages have been moved and checked.

The import from Bricks Builder follows its data format and was tested with pages made for that purpose, not yet
with a real installation. Check the result with extra care.

## Shop

With WooCommerce there are more elements, for product lists, price, pictures, cart and others. Templates for the product
page and the shop are made like header and footer. Orders and payments still run through WooCommerce.

**Filters:** Put one element "Product filter" per filter into the template of the shop and choose what it filters by:
category, price, attribute, rating, stock and sale. "Chosen" shows what is active, to be removed one by one. Filters
work on product lists whose "Which products" is set to "Current". On phones they fit well into a popup, otherwise
they are above the products.

## Remove the plugin

Your pages stay as normal WordPress content with texts, images and structure. The design, forms and everything that
changes on every visit need the plugin.

Form entries are deleted together with the plugin. Export them first if you still need them.
