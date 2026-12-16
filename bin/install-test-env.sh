#!/usr/bin/env bash
#
# Sets up WordPress + WooCommerce for the plugin's PHPUnit and Playwright tests.
#
# Everything is fetched from GitHub (git clones of WordPress/WordPress and WordPress/wordpress-develop,
# woocommerce/woocommerce and wp-cli/wp-cli release assets), so the same script runs in
# GitHub Actions and on a laptop. It needs PHP, git, curl, unzip and a reachable MySQL.
#
# Usage: bin/install-test-env.sh [phpunit|e2e|all]   (default: all)
#
# Environment variables (all optional):
#   WP_VERSION   WordPress version, e.g. 7.2 or 7.1.5, or "latest" (default)
#   WC_VERSION   WooCommerce version, e.g. 11.3.2, or "latest" (default)
#   DB_HOST      default 127.0.0.1
#   DB_USER      default root
#   DB_PASS      default root
#   FSE_TEST_ROOT  where to install everything (default /tmp/fse-test)
#   E2E_URL      site URL for the E2E site (default http://localhost:8889)
#   PLUGIN_ZIP   install this plugin zip (from bin/build-zip.sh) instead of symlinking the repo

set -euo pipefail

MODE="${1:-all}"
WP_VERSION="${WP_VERSION:-latest}"
WC_VERSION="${WC_VERSION:-latest}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-root}"
FSE_TEST_ROOT="${FSE_TEST_ROOT:-/tmp/fse-test}"
E2E_URL="${E2E_URL:-http://localhost:8889}"

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WP_CORE_DIR="$FSE_TEST_ROOT/wordpress"
WP_TESTS_DIR="$FSE_TEST_ROOT/wordpress-tests-lib"
WP_CLI="$FSE_TEST_ROOT/wp-cli.phar"
TMP_DIR="$FSE_TEST_ROOT/tmp"

log() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }

# Highest stable (x.y or x.y.z) tag of a GitHub repo.
latest_tag() {
	git ls-remote --tags --refs "https://github.com/$1" |
		awk -F/ '{print $3}' |
		grep -E "${2:-^v?[0-9]+\.[0-9]+(\.[0-9]+)?$}" |
		sort -V | tail -n 1
}

# Drop and create a database (uses PHP's mysqli, so no mysql client is needed).
recreate_db() {
	php -r '
		mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
		$host = $argv[1]; $port = null;
		if ( false !== strpos( $host, ":" ) ) { list( $host, $port ) = explode( ":", $host, 2 ); }
		$db = new mysqli( $host, $argv[2], $argv[3], "", (int) ( $port ?: 3306 ) );
		$db->query( "DROP DATABASE IF EXISTS `" . $argv[4] . "`" );
		$db->query( "CREATE DATABASE `" . $argv[4] . "`" );
	' "$DB_HOST" "$DB_USER" "$DB_PASS" "$1"
}

mkdir -p "$FSE_TEST_ROOT" "$TMP_DIR"

# --- Resolve versions --------------------------------------------------------
if [ "$WP_VERSION" = "latest" ]; then
	WP_VERSION="$(latest_tag WordPress/WordPress)"
fi
if [ "$WC_VERSION" = "latest" ]; then
	WC_VERSION="$(latest_tag woocommerce/woocommerce '^[0-9]+\.[0-9]+\.[0-9]+$')"
fi
# WordPress/WordPress tags "7.2" while wordpress-develop tags "7.2.0".
WP_DEVELOP_TAG="$WP_VERSION"
if [[ "$WP_VERSION" =~ ^[0-9]+\.[0-9]+$ ]]; then
	WP_DEVELOP_TAG="$WP_VERSION.0"
fi
log "WordPress $WP_VERSION, WooCommerce $WC_VERSION"

# --- WP-CLI ------------------------------------------------------------------
if [ ! -f "$WP_CLI" ]; then
	log "Downloading WP-CLI"
	WP_CLI_TAG="$(latest_tag wp-cli/wp-cli '^v[0-9]+\.[0-9]+\.[0-9]+$')"
	curl -fsSL -o "$WP_CLI" "https://github.com/wp-cli/wp-cli/releases/download/$WP_CLI_TAG/wp-cli-${WP_CLI_TAG#v}.phar"
fi
wp() { php "$WP_CLI" --allow-root --path="$WP_CORE_DIR" "$@"; }

# --- WordPress core ----------------------------------------------------------
if [ ! -f "$WP_CORE_DIR/wp-includes/version.php" ] || ! grep -q "wp_version = '$WP_VERSION'" "$WP_CORE_DIR/wp-includes/version.php"; then
	log "Downloading WordPress $WP_VERSION"
	rm -rf "$WP_CORE_DIR"
	git -c advice.detachedHead=false clone --quiet --depth 1 --branch "$WP_VERSION" https://github.com/WordPress/WordPress "$WP_CORE_DIR"
	rm -rf "$WP_CORE_DIR/.git"
fi

# --- WooCommerce -------------------------------------------------------------
WC_DIR="$WP_CORE_DIR/wp-content/plugins/woocommerce"
if [ ! -f "$WC_DIR/woocommerce.php" ] || ! grep -qE "^ \* Version: $WC_VERSION\s*$" "$WC_DIR/woocommerce.php"; then
	log "Downloading WooCommerce $WC_VERSION"
	rm -rf "$WC_DIR"
	curl -fsSL -o "$TMP_DIR/woocommerce.zip" "https://github.com/woocommerce/woocommerce/releases/download/$WC_VERSION/woocommerce.zip"
	unzip -q -o "$TMP_DIR/woocommerce.zip" -d "$WP_CORE_DIR/wp-content/plugins/"
fi

# --- This plugin ---------------------------------------------------------------
# By default it is symlinked so edits are picked up. With PLUGIN_ZIP set (CI), the
# release zip is installed instead, so the packaged plugin is what gets tested.
FSE_DIR="$WP_CORE_DIR/wp-content/plugins/free-shipping-excluder"
rm -rf "$FSE_DIR"
if [ -n "${PLUGIN_ZIP:-}" ]; then
	log "Installing plugin from $PLUGIN_ZIP"
	unzip -q -o "$PLUGIN_ZIP" -d "$WP_CORE_DIR/wp-content/plugins/"
else
	ln -sfn "$PLUGIN_DIR" "$FSE_DIR"
fi

# --- PHPUnit: WordPress test library ----------------------------------------
if [ "$MODE" = "phpunit" ] || [ "$MODE" = "all" ]; then
	if [ ! -f "$WP_TESTS_DIR/.version" ] || [ "$(cat "$WP_TESTS_DIR/.version")" != "$WP_DEVELOP_TAG" ]; then
		log "Downloading WordPress test library ($WP_DEVELOP_TAG)"
		rm -rf "$WP_TESTS_DIR" "$TMP_DIR/wordpress-develop"
		git -c advice.detachedHead=false clone --quiet --depth 1 --branch "$WP_DEVELOP_TAG" --filter=blob:none --sparse \
			https://github.com/WordPress/wordpress-develop "$TMP_DIR/wordpress-develop"
		git -C "$TMP_DIR/wordpress-develop" sparse-checkout set tests/phpunit/includes tests/phpunit/data
		mkdir -p "$WP_TESTS_DIR"
		cp -R "$TMP_DIR/wordpress-develop/tests/phpunit/includes" "$TMP_DIR/wordpress-develop/tests/phpunit/data" "$WP_TESTS_DIR/"
		cp "$TMP_DIR/wordpress-develop/wp-tests-config-sample.php" "$WP_TESTS_DIR/wp-tests-config-sample.php"
		echo "$WP_DEVELOP_TAG" > "$WP_TESTS_DIR/.version"
		rm -rf "$TMP_DIR/wordpress-develop"
	fi

	log "Writing wp-tests-config.php"
	sed \
		-e "s:dirname( __FILE__ ) . '/src/':'$WP_CORE_DIR/':" \
		-e "s:__DIR__ . '/src/':'$WP_CORE_DIR/':" \
		-e "s/youremptytestdbnamehere/wordpress_test/" \
		-e "s/yourusernamehere/$DB_USER/" \
		-e "s/yourpasswordhere/$DB_PASS/" \
		-e "s|localhost|$DB_HOST|" \
		"$WP_TESTS_DIR/wp-tests-config-sample.php" > "$WP_TESTS_DIR/wp-tests-config.php"

	log "Creating database wordpress_test"
	recreate_db wordpress_test
fi

# --- E2E: an installed, seeded site -----------------------------------------
if [ "$MODE" = "e2e" ] || [ "$MODE" = "all" ]; then
	log "Installing the E2E site at $E2E_URL"
	rm -f "$WP_CORE_DIR/wp-config.php"
	wp config create --dbname=wordpress_e2e --dbuser="$DB_USER" --dbpass="$DB_PASS" --dbhost="$DB_HOST" --skip-check --quiet
	wp config set WP_DEBUG true --raw --quiet
	wp config set WP_DEBUG_LOG true --raw --quiet
	wp config set WP_DEBUG_DISPLAY false --raw --quiet
	wp config set WP_ENVIRONMENT_TYPE local --quiet
	recreate_db wordpress_e2e
	wp core install --url="$E2E_URL" --title="Free Shipping Excluder E2E" \
		--admin_user=admin --admin_password=password --admin_email=admin@example.com --skip-email --quiet
	# WP-CLI can guess a sub-directory URL from the install path; pin both.
	wp option update home "$E2E_URL" --quiet
	wp option update siteurl "$E2E_URL" --quiet
	wp rewrite structure '/%postname%/' --hard --quiet
	wp plugin activate woocommerce
	# While this transient is set, WooCommerce redirects (and exits) on the next
	# plugin activation, which silently skips activating this plugin.
	wp transient delete _wc_activation_redirect --quiet || true
	wp plugin activate free-shipping-excluder
	wp plugin is-active free-shipping-excluder || { echo "free-shipping-excluder did not activate" >&2; exit 1; }
	log "Seeding store data"
	wp eval-file "$PLUGIN_DIR/tests/e2e/fixtures/seed.php"
fi

cat > "$FSE_TEST_ROOT/env.sh" <<ENV
export WP_TESTS_DIR="$WP_TESTS_DIR"
export WP_CORE_DIR="$WP_CORE_DIR"
export WC_PLUGIN_DIR="$WC_DIR"
export WP_CLI="$WP_CLI"
export E2E_URL="$E2E_URL"
ENV

log "Done. Run: source $FSE_TEST_ROOT/env.sh"
