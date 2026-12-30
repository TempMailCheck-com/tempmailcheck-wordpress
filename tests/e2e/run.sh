#!/bin/sh
# End-to-end test on a real WordPress 7.2 + SQLite site with WooCommerce, Contact Form 7 and WPForms.
# The TempMailCheck API is mocked by mu-plugin-test-harness.php; the only network use is the downloads.
#
# Usage: tests/e2e/run.sh <work dir>     Needs PHP 7.4+ (pdo_sqlite, curl), curl and unzip. PORT defaults to 8899.
set -eu

WORK=$(mkdir -p "$1" && cd "$1" && pwd)
HERE=$(cd "$(dirname "$0")" && pwd)
PKG=$(cd "$HERE/../.." && pwd)
PORT=${PORT:-8899}
URL="http://127.0.0.1:$PORT"
WP_ROOT="$WORK/wp"

mkdir -p "$WORK/dl"
cd "$WORK/dl"
[ -f wordpress-7.2.zip ] || curl -fsSL -o wordpress-7.2.zip https://wordpress.org/wordpress-7.2.zip
for p in woocommerce.11.4.2 contact-form-7.6.2.7 wpforms-lite.2.0.6 sqlite-database-integration.3.2.1; do
	[ -f "$p.zip" ] || curl -fsSL -o "$p.zip" "https://downloads.wordpress.org/plugin/$p.zip"
done
[ -f wp-cli.phar ] || curl -fsSL -o wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar

rm -rf "$WP_ROOT" "$WORK/wordpress"
unzip -q wordpress-7.2.zip -d "$WORK"
mv "$WORK/wordpress" "$WP_ROOT"
for p in woocommerce.11.4.2 contact-form-7.6.2.7 wpforms-lite.2.0.6 sqlite-database-integration.3.2.1; do
	unzip -q "$p.zip" -d "$WP_ROOT/wp-content/plugins/"
done
mkdir -p "$WP_ROOT/wp-content/plugins/tempmailcheck" "$WP_ROOT/wp-content/mu-plugins" "$WP_ROOT/wp-content/database"
cp -R "$PKG/tempmailcheck/." "$WP_ROOT/wp-content/plugins/tempmailcheck/"
cp "$HERE/mu-plugin-test-harness.php" "$WP_ROOT/wp-content/mu-plugins/tmc-test-harness.php"

SQ="$WP_ROOT/wp-content/plugins/sqlite-database-integration"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$SQ#g" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#g" "$SQ/db.copy" > "$WP_ROOT/wp-content/db.php"

cat > "$WP_ROOT/wp-config.php" <<'CONFIG'
<?php
define( 'DB_NAME', 'wordpress' );
define( 'DB_USER', 'x' );
define( 'DB_PASSWORD', 'x' );
define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'DB_DIR', __DIR__ . '/wp-content/database/' );
define( 'DB_FILE', '.ht.sqlite' );
foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $tmc_salt ) {
	define( $tmc_salt, 'e2e-' . $tmc_salt );
}
$table_prefix = 'wp_';
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', __DIR__ . '/wp-content/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'DISABLE_WP_CRON', true );
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
CONFIG

printf '#!/bin/sh\nexec php -d memory_limit=1024M "%s/dl/wp-cli.phar" --path="%s" "$@"\n' "$WORK" "$WP_ROOT" > "$WORK/wp.sh"
chmod +x "$WORK/wp.sh"
WP="$WORK/wp.sh"

"$WP" core install --url="$URL" --title="Acme Store" --admin_user=admin --admin_password=admin-pass-123 --admin_email=admin@example.com --skip-email
"$WP" plugin activate sqlite-database-integration woocommerce contact-form-7 wpforms-lite tempmailcheck
IDS=$("$WP" eval-file "$HERE/setup.php" | tail -n 1)
FORM=$("$WP" eval-file "$HERE/setup-wpforms.php" --user=admin | tail -n 1)
IDS=$(php -r '$i = json_decode( $argv[1], true ); $i["wpforms"] = (int) $argv[2]; echo json_encode( $i );' "$IDS" "$FORM")

PHP_CLI_SERVER_WORKERS=4 php -d memory_limit=1024M -S "127.0.0.1:$PORT" -t "$WP_ROOT" > "$WORK/server.log" 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null' EXIT INT TERM
sleep 2

php "$HERE/e2e.php" "$URL" "$WP_ROOT" "$WP" "$IDS"
