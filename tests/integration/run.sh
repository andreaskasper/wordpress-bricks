#!/bin/bash
# Installs the built packages into a real WordPress and updates them through WordPress' own updater.
# Usage: WP_SRC=<dir with WordPress files> DB_HOST=localhost DB_USER=.. DB_PASS=.. DB_NAME=.. tests/integration/run.sh
# Everything in the database DB_NAME is deleted.
set -euo pipefail
export WP_CLI_ALLOW_ROOT=1
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
WORK=$(mktemp -d); export WP_CLI_CACHE_DIR=$WORK/cache; SITE=$WORK/site; REL=$WORK/web/releases; PORT=${PORT:-8099}; SPORT=${SPORT:-8098}
trap 'kill $(jobs -p) 2>/dev/null; rm -rf "$WORK"' EXIT
BASE=http://localhost:$PORT/releases/
pass=0
ok() { pass=$((pass + 1)); echo "ok   $1"; }
die() { echo "FAIL $1"; tail -5 "$WORK/php.log" 2>/dev/null || true; exit 1; }
is() { [ "$2" = "$3" ] && ok "$1" || die "$1: expected '$3', got '$2'"; }
w() { wp --path="$SITE" "$@"; }

php "$ROOT/tools/keygen.php" >"$WORK/key" 2>"$WORK/pub"; PUB=$(sed 's/.*: //' "$WORK/pub"); export GWB_SIGNING_KEY=$(cat "$WORK/key")

# release <version> <channel dirs...>: builds that version from a copy of the source
release() {
	local v=$1; shift
	rm -rf "$WORK/src"; mkdir "$WORK/src"; cp -r "$ROOT"/{plugin,theme,tools,LICENSE} "$WORK/src"
	sed -i -E "s/^( \* Version: +).*/\1$v/" "$WORK/src/plugin/goo1-builder.php"
	sed -i -E "s/^(Version: +).*/\1$v/" "$WORK/src/theme/style.css"
	printf '\n= %s =\n* Test <b>release</b> %s.\n' "$v" "$v" >>"$WORK/src/plugin/readme.txt"
	php "$WORK/src/tools/build.php" "$REL/download/v$v" "$BASE" >/dev/null
	for c in "$@"; do mkdir -p "$REL/$c"; cp "$REL/download/v$v/"*.json "$REL/$c/"; done
}
release 0.0.1 latest/download download/channel-beta
php -S "localhost:$PORT" -t "$WORK/web" >/dev/null 2>&1 &

mkdir "$SITE"; cp -r "$WP_SRC"/{wp-admin,wp-includes,*.php} "$SITE"; rm -f "$SITE/wp-config.php"
mkdir -p "$SITE"/wp-content/{plugins,themes,mu-plugins}
cat >"$SITE/wp-content/mu-plugins/test.php" <<'PHP'
<?php
// WordPress.org is not part of this test, and WordPress refuses local addresses for downloads.
add_filter( 'pre_http_request', fn( $r, $a, $url ) => preg_match( '~//[^/]*(wordpress\.(org|com)|woocommerce\.com)/~', $url ) ? [ 'headers' => [], 'cookies' => [], 'response' => [ 'code' => 200, 'message' => 'OK' ], 'body' => '{"plugins":[],"themes":[],"no_update":[],"translations":[],"offers":[]}' ] : $r, 10, 3 );
add_filter( 'http_allowed_safe_ports', fn( $ports ) => [ ...$ports, (int) parse_url( GWB_UPDATE_BASE, PHP_URL_PORT ) ] );
add_filter( 'http_request_host_is_external', '__return_true' );
PHP
w config create --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PASS" --dbhost="${DB_HOST:-localhost}" --skip-check --extra-php <<PHP
define( 'WP_DEBUG', true ); define( 'WP_DEBUG_DISPLAY', false ); define( 'WP_DEBUG_LOG', '$WORK/php.log' );
define( 'DISABLE_WP_CRON', true );
define( 'NEVE_IGNORE_SOURCE_CHECK', true ); // Neve from its repository switches to another theme otherwise.
define( 'GWB_UPDATE_BASE', '$BASE' ); define( 'GWB_UPDATE_KEYS', '$PUB' );
PHP
w db reset --yes >/dev/null
w core install --url="http://localhost:$SPORT" --title=Test --admin_user=admin --admin_password=admin --admin_email=a@example.org --skip-email >/dev/null
w plugin install "$REL/download/v0.0.1/goo1-builder.zip" --activate >/dev/null
w theme install "$REL/download/v0.0.1/goo1-base.zip" --activate >/dev/null
pv() { w plugin get goo1-builder --field=version; }; tv() { w theme get goo1-base --field=version; }
check() { w eval 'Goo1\Builder\Updater\Updater::forget(); wp_update_plugins(); wp_update_themes();'; }
offer() { check; w eval 'echo get_site_transient("update_plugins")->response["goo1-builder/goo1-builder.php"]->new_version ?? "none", " ", get_site_transient("update_themes")->response["goo1-base"]["new_version"] ?? "none";'; }
is 'a hint is waiting after activation' "$(w option get gwb_welcome)" 1
is 'packages install' "$(pv) $(tv)" '0.0.1 0.0.1'
is 'no offer for the installed version' "$(offer)" 'none none'

release 0.0.2 latest/download
is 'new version is offered' "$(offer)" '0.0.2 0.0.2'
w plugin update goo1-builder >/dev/null; w theme update goo1-base >/dev/null
is 'plugin and theme update' "$(pv) $(tv)" '0.0.2 0.0.2'
is 'plugin stays active' "$(w plugin get goo1-builder --field=status)" active
is 'no second folder' "$(ls "$SITE/wp-content/plugins" | tr '\n' ' ')" 'goo1-builder '

release 0.1.0-beta.1 download/channel-beta
is 'stable channel ignores previews' "$(offer)" 'none none'
out=$(w plugin install "${BASE}download/v0.1.0-beta.1/goo1-builder.zip" --force 2>&1 || true)
is 'a preview can be installed by hand on the stable channel' "$(pv)" '0.1.0-beta.1'
is 'and then waits for the next preview' "$(w eval 'echo Goo1\Builder\Settings::channel();')" beta
w plugin install "${BASE}download/v0.0.2/goo1-bricks.zip" --force >/dev/null
is 'an older version can be installed by hand' "$(pv)" '0.0.2'
w option update gwb_update_channel beta >/dev/null
is 'beta channel offers previews' "$(offer)" '0.1.0-beta.1 0.1.0-beta.1'
is 'details window shows escaped changelog' "$(w eval 'require_once ABSPATH."wp-admin/includes/plugin-install.php"; $d = plugins_api("plugin_information", ["slug"=>"goo1-builder"]); echo $d->version, str_contains($d->sections["changelog"], "&lt;b&gt;") ? " escaped" : " raw";')" '0.1.0-beta.1 escaped'

# a ZIP changed after signing
cp "$REL/download/v0.1.0-beta.1/goo1-builder.zip" "$WORK/good.zip"; echo x >>"$REL/download/v0.1.0-beta.1/goo1-builder.zip"
out=$(w plugin update goo1-builder 2>&1 || true)
cp "$REL/download/v0.1.0-beta.1/goo1-builder.zip" "$REL/download/v0.1.0-beta.1/goo1-bricks.zip"
bad=$(w plugin install "${BASE}download/v0.1.0-beta.1/goo1-bricks.zip" --force 2>&1 || true)
grep -q 'does not match its signature' <<<"$bad" && ok 'changed ZIP is refused under its other name too' || die "changed ZIP: $bad"
grep -q 'does not match its signature' <<<"$out" && ok 'changed ZIP is refused' || die "changed ZIP: $out"
is 'installed version is untouched' "$(pv) $(w plugin get goo1-builder --field=status)" '0.0.2 active'
cp "$WORK/good.zip" "$REL/download/v0.1.0-beta.1/goo1-builder.zip"

# the offer was cached, then a newer release replaced the manifest
check; release 0.1.0-beta.2 download/channel-beta
out=$(w eval 'require_once ABSPATH."wp-admin/includes/class-wp-upgrader.php"; $u = new Plugin_Upgrader(new Automatic_Upgrader_Skin()); $r = $u->upgrade("goo1-builder/goo1-builder.php"); echo is_wp_error($r) ? $r->get_error_message() : var_export($r, true);' 2>&1 || true)
is 'an offer from before a newer release still installs' "$(pv)" '0.1.0-beta.1'
w plugin activate goo1-builder >/dev/null # only the update screen reactivates it
is 'next check offers the newer release' "$(offer)" '0.1.0-beta.2 0.1.0-beta.2'

# a manifest signed with a foreign key
GWB_SIGNING_KEY=$(php "$ROOT/tools/keygen.php" 2>/dev/null) release 9.0.0 download/channel-beta
is 'foreign key is ignored' "$(offer)" 'none none'
release 0.1.0 latest/download download/channel-beta
is 'beta channel moves on to the stable version' "$(offer)" '0.1.0 0.1.0'
w plugin update goo1-builder >/dev/null; w theme update goo1-base >/dev/null
is 'update from beta channel' "$(pv) $(tv)" '0.1.0 0.1.0'

# unreachable server
mv "$REL" "$REL.off"; is 'unreachable server gives no offer and no error' "$(offer)" 'none none'; mv "$REL.off" "$REL"

# front end
# Without JIT, as PHP is set up by default: with it PHP 8.1 crashes now and then on products of WooCommerce, also without this plugin.
php -d opcache.jit=disable -d opcache.jit_buffer_size=0 -S "localhost:$SPORT" -t "$SITE" >/dev/null 2>&1 &
sleep 1
id=$(w post create --post_type=page --post_status=publish --post_title='Built page' --post_content='<!-- wp:gwb/page {"css":"1-000000000000"} --><h1>Built</h1><!-- /wp:gwb/page -->' --porcelain)
for url in / '/?p=1' "/?page_id=$id" '/?s=hello' '/?s=nothinghere' '/?p=99999' '/?cat=1'; do
	want=200; [ "$url" = '/?p=99999' ] && want=404
	code=$(curl -s -o "$WORK/page.html" -w '%{http_code}' "http://localhost:$SPORT$url")
	is "theme renders $url" "$code $(grep -c '</html>' "$WORK/page.html") $(grep -c '<h1' "$WORK/page.html" | sed 's/^[1-9]$/h1/')" "$want 1 $([ "$url" = / ] && echo 0 || echo h1)"
done
curl -s "http://localhost:$SPORT/?page_id=$id" >"$WORK/page.html"
is 'built page has no script files' "$(grep -c '<script[^>]*src=' "$WORK/page.html" || true)" 0
is 'built page shows only its own heading' "$(grep -o '<h1[^<]*' "$WORK/page.html")" '<h1>Built'

# pages: storage, rights and what visitors get
cat >"$SITE/wp-content/mu-plugins/acme.php" <<'PHP'
<?php
add_action( 'gwb_elements', function ( $elements ) {
	$elements->register( [ 'type' => 'acme/card', 'props' => [ 'title' => [ 'kind' => 'text' ] ], 'script' => 'acme-card', 'view' => [ [ 'tag' => 'article', 'body' => [ [ 'prop' => 'title' ] ] ] ] ] );
	add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
	$elements->register( [ 'type' => 'acme/broken' ] );
	remove_filter( 'doing_it_wrong_trigger_error', '__return_false' );
} );
add_action( 'init', fn() => wp_register_script( 'acme-card', '/card.js', [], null ) );
add_action( 'shutdown', function () {
	if ( isset( $_GET['queries'] ) ) {
		echo '<!--queries:' . get_num_queries() . '-->';
	}
} );
PHP
IDS=$WORK/ids w eval-file "$ROOT/tests/integration/pages.php" || die 'pages'
source "$WORK/ids"
get() { curl -s "http://localhost:$SPORT/?page_id=$1&queries"; }
get "$LARGE" >/dev/null; get "$PLAIN" >/dev/null
built=$(get "$LARGE"); plain=$(get "$PLAIN"); count() { grep -o 'queries:[0-9]*' <<<"$1"; }
is 'no extra database queries' "$(count "$built")" "$(count "$plain")"
is 'only the script of the element that needs one' "$(grep -o '<script[^>]*src=[^ >]*' <<<"$built" | grep -o '/[^/]*js')" '/card.js'
is 'pages without a form get none of its files' "$(grep -c 'gwb-form' <<<"$built" || true)" 0
# forms: "send PAGE FORM field=value ..." answers as JSON
MAIL=$WORK/mail.txt
cat >"$SITE/wp-content/mu-plugins/mail.php" <<PHP
<?php add_filter( 'pre_wp_mail', function ( \$x, \$mail ) { file_put_contents( '$MAIL', wp_json_encode( [ \$mail['to'], \$mail['subject'], \$mail['message'], \$mail['headers'] ], JSON_UNESCAPED_SLASHES ) . "\n", FILE_APPEND ); return ! file_exists( '$MAIL.off' ); }, 10, 2 );
PHP
page=$(get "$FORM")
token() { grep -o "value=\"$1\"><input type=\"hidden\" name=\"gwb_time\" value=\"[^\"]*" <<<"$page" | sed 's/.*"//'; }
send() { local id=$1 form=$2; shift 2; local args=(); for f in "$@"; do args+=(--form-string "$f"); done; curl -s -H 'Accept: application/json' "http://localhost:$SPORT/?page_id=$id" --form-string "gwb_form=$form" "${args[@]}"; }
is 'only the scripts of the elements on the page' "$(grep -o 'assets/[a-z]*\.js' <<<"$page" | sort | tr '\n' ' ')" 'assets/carousel.js assets/entrance.js assets/form.js assets/popup.js assets/slideshow.js '
t=$(token "$FORM.form01")
is 'a form sent at once is refused' "$(send "$FORM" "$FORM.form01" "gwb_time=$t" f2=me@example.com | grep -o 'spam')" spam
sleep 2
is 'missing and wrong answers are named' "$(send "$FORM" "$FORM.form01" "gwb_time=$t" f2=nobody f3=Nothing)" '{"message":"Please check: Email, Topic","fields":["f2","f3"],"ok":false}'
is 'the hidden field catches robots' "$(send "$FORM" "$FORM.form01" "gwb_time=$t" f2=me@example.com gwb_more=x | grep -o spam)" spam
is 'a made up time is refused' "$(send "$FORM" "$FORM.form01" "gwb_time=1.abc" f2=me@example.com | grep -o spam)" spam
is 'no mail so far' "$([ -e "$MAIL" ] && echo mail || echo none)" none
is 'a form is sent' "$(send "$FORM" "$FORM.form01" "gwb_time=$t" $'f1=Eve\r\nBcc: z@example.org' f2=me@example.com f3=Shop 'f4[]=Tue' 'f4[]=Bad' $'f5=One\nTwo' extra=1)" '{"message":"Thank you. Your message has been sent.","ok":true}'
is 'the mail holds the answers' "$(cat "$MAIL")" '[["a@example.org","b@example.org"],"From Test","Name: Eve Bcc: z@example.org\n\nEmail: me@example.com\n\nTopic: Shop\n\nDays: Tue\n\nText:\nOne\nTwo\n\n-- \n'"http://localhost:$SPORT"'/",["Reply-To: me@example.com"]]'
is 'without scripts the visitor comes back to the form' "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "http://localhost:$SPORT/?page_id=$FORM" -d "gwb_form=$FORM.form01" -d "gwb_time=$t" -d f2=me@example.com)" "303 http://localhost:$SPORT/?page_id=$FORM&gwb_sent=$FORM.form01#gwb-form01"
is 'and reads the thanks there' "$(curl -s "http://localhost:$SPORT/?page_id=$FORM&gwb_sent=$FORM.form01" | grep -o 'id="gwb-form01">[^<]*')" 'id="gwb-form01">Thank you. Your message has been sent.'
is 'without scripts mistakes show on the page' "$(curl -s "http://localhost:$SPORT/?page_id=$FORM" -d "gwb_form=$FORM.form01" -d "gwb_time=$t" | grep -o 'id="gwb-form01">[^<]*')" 'id="gwb-form01">Please check: Email'
touch "$MAIL.off"
is 'a stored message has arrived without the mail' "$(send "$FORM" "$FORM.form01" "gwb_time=$t" $'f1==1+1 "\\ü😀' f2=NoMail@example.com f3=Shop | grep -o '"ok":true')" '"ok":true'
page=$(get "$AROUND"); t=$(token "$SHARED.form02"); sleep 2
is 'a mail that fails is reported when nothing is stored' "$(send "$AROUND" "$SHARED.form02" "gwb_time=$t" f1=me@example.com | grep -o '"ok":false')" '"ok":false'
rm "$MAIL.off"
FORM=$FORM AROUND=$AROUND SHARED=$SHARED w eval-file "$ROOT/tests/integration/entries.php" || die 'entries'
is 'a form in a section leads to the next page' "$(send "$AROUND" "$SHARED.form02" "gwb_time=$t" f1= )" '{"message":"Thank you. Your message has been sent.","next":"https:\/\/example.com\/thanks","ok":true}'
is 'a form on a hidden page does not answer' "$(send "$FORM" "$SECRET.form03" "gwb_time=$t" | grep -o 'reload')" reload
for i in $(seq 25); do last=$(send "$AROUND" "$SHARED.form02" "gwb_time=$t" f1=); done
is 'too many messages are stopped' "$(grep -o 'Too many' <<<"$last")" 'Too many'
is 'text stays as written' "$(grep -c "It's \"one\" :) Wordpress" <<<"$built")" 1
is 'the stylesheet is linked or printed' "$(grep -cE "gwb-$LARGE(-inline)?-css" <<<"$built")" 1
is 'the design comes before the page' "$(grep -oE "id=['\"]gwb-[a-z0-9]+(-inline)?-css" <<<"$built" | grep -oE 'gwb-(design|[0-9]+)' | tr '\n' ' ')" "gwb-design gwb-$LARGE "
uses=$(get "$USES")
is 'a section brings its stylesheet' "$(grep -cE "gwb-$PART(-inline)?-css" <<<"$uses")$(grep -c Changed <<<"$uses")" 11
is 'visitors do not see a section on its own' "$(curl -s -o /dev/null -w '%{http_code}' "http://localhost:$SPORT/?post_type=gwb_part&p=$PART")" 404
is 'a page does not contain itself' "$(get "$SELF" | grep -o '>Once<' | wc -l)" 1
w eval 'update_option("gwb_places", get_option("gwb_test_places"), true);'
for theme in goo1-base ${THEMES:-}; do
	# Others come from the WordPress folder: THEMES="twentytwentyfive neve"
	[ -e "$SITE/wp-content/themes/$theme" ] || cp -r "$WP_SRC/wp-content/themes/$theme" "$SITE/wp-content/themes/"
	w theme activate "$theme" >/dev/null 2>&1
	for url in "/?p=$SECOND" '/?s=second' '/?p=99999' '/?cat=1' "/?page_id=$LARGE"; do
		html=$(curl -s "http://localhost:$SPORT$url")
		is "$theme $url: one header, footer, menu, document" "$(grep -c '<html' <<<"$html") $(grep -o '<header[^>]*>' <<<"$html" | grep -vc 'entry-header') $(grep -o '<footer[^>]*>' <<<"$html" | wc -l) $(grep -o '>Menu entry<' <<<"$html" | wc -l) $(grep -c '</html>' <<<"$html")" '1 1 1 1 1'
	done
	is "$theme: single template" "$(curl -s "http://localhost:$SPORT/?p=$SECOND" | grep -oE '<h1[^>]*>Second|Body of the second post|id="commentform"' | sed 's/<h1[^>]*>/h1 /' | tr '\n' '|')" 'h1 Second|Body of the second post|id="commentform"|'
	is "$theme: archive lists posts" "$(curl -s "http://localhost:$SPORT/?cat=1" | grep -oE '<h3[^>]*><a[^>]*>Second' | wc -l)" 1
	is "$theme: page without header" "$(curl -s "http://localhost:$SPORT/?page_id=$BLANK" | grep -cE '<header|<footer|Menu entry')" 0
	wide=$(curl -s "http://localhost:$SPORT/?page_id=$WIDE")
	is "$theme: page in full width" "$(grep -c 'Menu entry' <<<"$wide") $(grep -o 'Whole width' <<<"$wide" | wc -l) $(grep -cE '<h[12][^>]*>Wide title' <<<"$wide")" '1 1 0'
	is "$theme: still active" "$(w option get stylesheet)" "$theme"
	# Notices of foreign themes are not ours.
	if [ "$theme" != goo1-base ] && [ -e "$WORK/php.log" ]; then
		if grep -q 'plugins/goo1-builder' "$WORK/php.log"; then die "$theme: PHP log"; fi
		rm "$WORK/php.log"
	fi
done
w theme activate goo1-base >/dev/null 2>&1
w eval 'delete_option("gwb_places");'
rm "$SITE"/wp-content/uploads/gwb/"$LARGE"-*; get "$LARGE" >/dev/null
is 'a lost stylesheet comes back' "$(ls "$SITE"/wp-content/uploads/gwb/"$LARGE"-* | wc -l)" 1

is 'without WooCommerce there are no elements for a shop' "$(w eval 'echo Goo1\Builder\Elements::get()->find("price") ? "there" : "none", " ", WP_Block_Type_Registry::get_instance()->is_registered("gwb/price") ? "there" : "none";')" 'none none'
# A shop, if the WordPress folder contains WooCommerce
if [ -e "$WP_SRC/wp-content/plugins/woocommerce" ]; then
	cp -r "$WP_SRC/wp-content/plugins/woocommerce" "$SITE/wp-content/plugins/"
	w plugin activate woocommerce >/dev/null 2>&1
	IDS=$WORK/ids w eval-file "$ROOT/tests/integration/shop.php" || die 'shop'
	source "$WORK/ids"
	rm -f "$WORK/php.log"
	open() { curl -s -b "$WORK/jar" -c "$WORK/jar" "http://localhost:$SPORT/$1" "${@:2}"; }
	for theme in goo1-base ${THEMES:-}; do
		w theme activate "$theme" >/dev/null 2>&1; rm -f "$WORK/jar"
		html=$(open "?p=$MUG&post_type=product")
		is "$theme: product page" "$(grep -c '<html' <<<"$html") $(grep -oE '<h1[^>]*>Mug' <<<"$html" | wc -l) $(grep -o '<form class="cart"' <<<"$html" | wc -l) $(grep -o '<p>About the mug' <<<"$html" | wc -l) $(grep -o '"@type":"Product"' <<<"$html" | wc -l) $(grep -o '\-25%' <<<"$html" | wc -l) $(grep -c '</html>' <<<"$html")" '1 1 1 1 1 1 1'
		is "$theme: only the scripts of our gallery" "$(grep -oE 'woocommerce/assets/js/(photoswipe|zoom)/' <<<"$html" | wc -l)" 0
		is "$theme: one script of ours" "$(grep -oE 'plugins/goo1-builder/[a-z/]*[a-z]+\.js' <<<"$html" | sort -u)" 'plugins/goo1-builder/assets/gallery.js'
		html=$(open "?p=$SHIRT&post_type=product")
		is "$theme: product with a choice" "$(grep -c '<form class="variations_form' <<<"$html") $(grep -oE 'add-to-cart-variation(\.min)?\.js' <<<"$html" | wc -l)" '1 1'
		is "$theme: a product with a password" "$(open "?p=$LOCKED&post_type=product" | grep -cE '77\.00|77,00|class="cart"')" 0
		html=$(open '?post_type=product')
		is "$theme: shop page" "$(grep -oE '<h1[^>]*>Shop' <<<"$html" | wc -l) $(grep -oE '<h3[^>]*><a[^>]*>(Mug|Cap|Shirt|Hidden thing)' <<<"$html" | sed 's/.*>//' | sort | tr '\n' ' ')$(grep -o 'class="orderby"' <<<"$html" | wc -l)" '1 Cap Mug Shirt 1'
		is "$theme: sorted by price" "$(open '?post_type=product&orderby=price' | grep -oE '<h3[^>]*><a[^>]*>(Mug|Cap|Shirt)' | sed 's/.*>//' | tr '\n' ' ')" 'Cap Mug Shirt '
		names() { { grep -oE '<h3[^>]*><a[^>]*>(Mug|Cap|Shirt)' || true; } | sed 's/.*>//' | sort | tr '\n' ' '; }
		href() { { grep -oE "<a class=\"gp-link\"[^>]*>$1( |<)" || true; } | head -1 | sed -E 's/.*href="([^"]*)".*/\1/;s/&#038;/\&/g'; }
		html=$(open '?post_type=product')
		is "$theme: filter by attribute with numbers" "$(grep -oE '>(Small|Groß|Синий) <span class="gp-number">\([0-9]+\)' <<<"$html" | sed 's/<[^>]*>//;s/>//' | sort | tr '\n' ' ')" 'Groß (1) Small (2) Синий (1) '
		one=$(curl -s "$(href 'Синий' <<<"$html")"); two=$(curl -s "$(href 'Groß' <<<"$one")")
		is "$theme: one value, then a second" "$(names <<<"$one")| $(names <<<"$two")| $(grep -c 'aria-current="true">Синий' <<<"$two") $(grep -c "noindex" <<<"$two")" 'Shirt | Mug Shirt | 1 1'
		is "$theme: and back" "$(curl -s "$(href 'Remove all filters' <<<"$two")" | names)" 'Cap Mug Shirt '
		is "$theme: filter by price" "$(open '?post_type=product&min_price=10&max_price=16' | names)" 'Mug '
		is "$theme: filter by sale and category" "$(curl -s "$(href 'On sale' <<<"$html")" | names)$(curl -s "$(href 'Cups' <<<"$html")" | names)" 'Mug Mug '
		is "$theme: a hostile address does no harm" "$(open '?post_type=product&min_price=%22%3E%3Cscript%3Ealert(1)&filter_size[]=x&rating_filter=%3Cb%3E&filter_nope=1&on_sale[]=1' | grep -cE '<script>alert|Fatal error')" 0
		html=$(open "?p=$MUG&post_type=product" -L -d "add-to-cart=$MUG" -d quantity=2)
		is "$theme: into the cart" "$(grep -cE '(“|&ldquo;)Mug(”|&rdquo;) (has|have) been added to your cart\.' <<<"$html") $(grep -oE 'gp-count">[0-9]+' <<<"$html" | head -1)" '1 gp-count">2'
		is "$theme: cart" "$(open "?page_id=$CART" | grep -oE 'woocommerce-cart-form"|class="checkout-button|>Mug</a>' | sort -u | wc -l)" 3
		is "$theme: checkout" "$(open "?page_id=$CHECKOUT" | grep -oE 'name="billing_email"|payment_method_cod"' | sort -u | wc -l)" 2
		is "$theme: account" "$(open "?page_id=$ACCOUNT" | grep -c 'name="login"')" 1
		if grep -q 'plugins/goo1-builder' "$WORK/php.log" 2>/dev/null; then die "$theme: PHP log of the shop"; fi
		rm -f "$WORK/php.log"
	done
	is 'the script of the gallery stays under 1 KB' "$([ "$(gzip -c "$SITE/wp-content/plugins/goo1-builder/assets/gallery.js" | wc -c)" -lt 1024 ] && echo yes)" yes
	is 'other pages load no gallery' "$(get "$LARGE" | grep -c 'gallery.js')" 0
	w theme activate goo1-base >/dev/null 2>&1
	w plugin deactivate woocommerce >/dev/null 2>&1
	is 'pages survive without WooCommerce' "$(curl -s -o /dev/null -w '%{http_code}' "http://localhost:$SPORT/?page_id=$CART")" 200
	rm -f "$WORK/php.log"
fi

w eval-file "$ROOT/tests/integration/abilities.php" || die 'abilities'
IDS=$WORK/ids w eval-file "$ROOT/tests/integration/setup.php" || die 'setup'
source "$WORK/ids"
html=$(curl -s "http://localhost:$SPORT/")
is 'the new front page' "$(grep -c '<h1' <<<"$html") $(grep -o '<header' <<<"$html" | wc -l) $(grep -o '<footer' <<<"$html" | wc -l) $(grep -c '</html>' <<<"$html")" '1 1 1 1'
is 'the new contact page' "$(curl -s "http://localhost:$SPORT/?page_id=$CONTACT" -L | grep -oE '<(form|textarea)' | sort -u | wc -l)" 2
is 'a draft stays hidden' "$(curl -s -o /dev/null -w '%{http_code}' "http://localhost:$SPORT/?page_id=$ABOUT")" 404

w plugin uninstall goo1-builder --deactivate >/dev/null
is 'uninstall removes the settings' "$(w option get gwb_update_channel 2>/dev/null || w option get gwb_full_roles 2>/dev/null || echo gone)" gone
is 'and the entries of forms' "$(w db query "SELECT COUNT(*) FROM wp_posts WHERE post_type='gwb_entry'" --skip-column-names)" 0
if [ -s "$WORK/php.log" ]; then cat "$WORK/php.log"; die 'PHP log is not empty'; fi
ok 'no PHP notices'
echo "$pass checks passed"
