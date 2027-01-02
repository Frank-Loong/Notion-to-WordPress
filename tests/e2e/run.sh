#!/usr/bin/env bash
# End-to-end checks on disposable WordPress sites, with a stand-in for the Notion API.
#
#   tests/e2e/run.sh                      all PHP scenarios, four at a time
#   tests/e2e/run.sh webhook              scenarios whose name contains "webhook"
#   tests/e2e/run.sh --network            a network of sites; also part of the first line
#   tests/e2e/run.sh --plugins            with the real Advanced Custom Fields, Meta Box, Pods, All in One SEO, Polylang, WooCommerce and MCP Adapter
#   tests/e2e/run.sh --packages           the built archives: update from the last release, both editions, Plugin Check
#   tests/e2e/run.sh --live               one database in the real Notion, see live.php
#   tests/e2e/run.sh --benchmark          time, requests and memory for a large database
#   tests/e2e/run.sh --browser [folder]   published page and settings in Chromium,
#                                         optionally saving screenshots to a folder
#   tests/e2e/run.sh --demo images        the pictures of the documentation, see demo.js
#   tests/e2e/run.sh --demo images films  and the films for other websites, see demo-promo.js
#
# Needs PHP with curl, gd and mysqli, Node.js, and a MySQL or MariaDB server:
#
#   FOLDSHIP_DB_HOST (127.0.0.1)  FOLDSHIP_DB_USER (root)  FOLDSHIP_DB_PASSWORD (empty)
#   FOLDSHIP_WP_VERSION (latest)  FOLDSHIP_E2E_DIR (<temporary folder>/foldship-e2e)
#
# --browser also needs Playwright with Chromium.
#
# Only touches that folder and the databases foldship_e2e_1 to foldship_e2e_8, which it recreates.
set -euo pipefail

export FOLDSHIP_DB_HOST="${FOLDSHIP_DB_HOST:-127.0.0.1}" FOLDSHIP_DB_USER="${FOLDSHIP_DB_USER:-root}" FOLDSHIP_DB_PASSWORD="${FOLDSHIP_DB_PASSWORD:-}"
version="${FOLDSHIP_WP_VERSION:-latest}"
root="$(cd "$(dirname "$0")/../.." && pwd)"
folder="${FOLDSHIP_E2E_DIR:-${TMPDIR:-/tmp}/foldship-e2e}"
export FOLDSHIP_TEST_WP_ROOT="$folder/wordpress-$version"

if [ ! -f "$FOLDSHIP_TEST_WP_ROOT/wp-load.php" ]; then
  mkdir -p "$FOLDSHIP_TEST_WP_ROOT"
  [ "$version" = latest ] && archive=latest || archive="wordpress-$version"
  curl -fsSL "https://wordpress.org/$archive.tar.gz" | tar -xz --strip-components=1 -C "$FOLDSHIP_TEST_WP_ROOT"
fi
ln -sfn "$root" "$FOLDSHIP_TEST_WP_ROOT/wp-content/plugins/foldship"
cat > "$FOLDSHIP_TEST_WP_ROOT/wp-config.php" <<'PHP'
<?php
// Every lane has its own database, uploads folder, web port and Notion stand-in.
$lane = (int) getenv( 'FOLDSHIP_LANE' );
define( 'DB_NAME', 'foldship_e2e_' . $lane );
define( 'DB_USER', getenv( 'FOLDSHIP_DB_USER' ) );
define( 'DB_PASSWORD', getenv( 'FOLDSHIP_DB_PASSWORD' ) );
define( 'DB_HOST', getenv( 'FOLDSHIP_DB_HOST' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'UPLOADS', 'wp-content/uploads-' . $lane );
if ( 6 !== $lane ) {
	define( 'WP_HOME', 'http://127.0.0.1:' . ( 8100 + $lane ) );
	define( 'WP_SITEURL', WP_HOME );
} elseif ( ! defined( 'WP_INSTALLING' ) ) { // A network of sites.
	define( 'MULTISITE', true );
	define( 'SUBDOMAIN_INSTALL', false );
	define( 'DOMAIN_CURRENT_SITE', '127.0.0.1' );
	define( 'PATH_CURRENT_SITE', '/' );
	define( 'SITE_ID_CURRENT_SITE', 1 );
	define( 'BLOG_ID_CURRENT_SITE', 1 );
}
if ( 8 === $lane ) { // Installed from the archives.
	define( 'WP_PLUGIN_DIR', __DIR__ . '/wp-content/plugins-8' );
	define( 'WP_PLUGIN_URL', WP_HOME . '/wp-content/plugins-8' );
}
define( 'FOLDSHIP_INTEGRATION_TEST', true );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_DEBUG_LOG', __DIR__ . '/debug-' . $lane . '.log' );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
if ( getenv( 'FOLDSHIP_NOTION_API_BASE' ) ) { // Otherwise the real Notion.
	define( 'FOLDSHIP_NOTION_API_BASE', getenv( 'FOLDSHIP_NOTION_API_BASE' ) );
	define( 'WP_HTTP_BLOCK_EXTERNAL', true );
	define( 'WP_ACCESSIBLE_HOSTS', '127.0.0.1,localhost' . getenv( 'FOLDSHIP_MORE_HOSTS' ) );
}
$table_prefix = 'wp_';
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
PHP

# Every server gets its own process group, because PHP's workers outlive their parent.
set -m
pids=()
stop() { for pid in "${pids[@]}"; do kill -- "-$pid" 2> /dev/null || true; done; }
trap stop EXIT

lane_env() { env FOLDSHIP_LANE="$1" FOLDSHIP_NOTION_API_BASE="http://127.0.0.1:$((9110 + $1))/v1/" FOLDSHIP_TEST_BASE_URL="http://127.0.0.1:$((8100 + $1))" "${@:2}"; }

# The plugin must not cause any PHP message, on any page.
clean_log() {
  local messages
  messages="$(grep -h '\] PHP ' "$FOLDSHIP_TEST_WP_ROOT/debug-$1.log" | grep -F -e "$root/" -e "$FOLDSHIP_TEST_WP_ROOT/wp-content/plugins/" | sed 's/^\[[^]]*\] //' | sort | uniq -c || true)"
  [ -z "$messages" ] || { printf '\n  FAIL PHP messages\n%s\n' "$messages"; return 1; }
}

install() {
  : > "$FOLDSHIP_TEST_WP_ROOT/debug-$1.log"
  rm -rf "$FOLDSHIP_TEST_WP_ROOT/wp-content/uploads-$1"
  lane_env "$1" php -r '
    mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
    $lane = (int) getenv( "FOLDSHIP_LANE" );
    $database = new mysqli( getenv( "FOLDSHIP_DB_HOST" ), getenv( "FOLDSHIP_DB_USER" ), getenv( "FOLDSHIP_DB_PASSWORD" ) );
    $database->query( "DROP DATABASE IF EXISTS foldship_e2e_$lane" );
    $database->query( "CREATE DATABASE foldship_e2e_$lane CHARACTER SET utf8mb4" );
    $_SERVER["HTTP_HOST"] = "127.0.0.1:" . ( 8100 + $lane );
    define( "WP_INSTALLING", true );
    require getenv( "FOLDSHIP_TEST_WP_ROOT" ) . "/wp-load.php";
    require ABSPATH . "wp-admin/includes/upgrade.php";
    wp_install( "Test", "admin", "admin@example.test", true, "", "admin" );
    if ( 6 === $lane ) {
      foreach ( $wpdb->tables( "ms_global" ) as $table => $name ) {
        $wpdb->$table = $name;
      }
      install_network();
      populate_network( 1, "127.0.0.1", "admin@example.test", "Network", "/" );
      return;
    }
    update_option( "active_plugins", array( "foldship/foldship.php" ) );
    update_option( "timezone_string", "Asia/Shanghai" );
  '
}

serve() {
  FOLDSHIP_MOCK_PORT=$((9110 + $1)) node "$root/tests/e2e/mock-notion.js" > /dev/null &
  pids+=($!)
  (cd "$FOLDSHIP_TEST_WP_ROOT" && PHP_CLI_SERVER_WORKERS=3 lane_env "$1" php -S "127.0.0.1:$((8100 + $1))" > "$folder/web-$1.log" 2>&1) &
  pids+=($!)
  for url in "http://127.0.0.1:$((9110 + $1))/v1/users/me" "http://127.0.0.1:$((8100 + $1))/readme.html"; do
    for _ in $(seq 50); do curl -s -o /dev/null "$url" && break || sleep 0.1; done
  done
}

if [ "${1:-}" = '--browser' ]; then
  install 4 & install 5 & wait
  serve 4
  serve 5
  lane_env 4 node "$root/tests/e2e/browser.js" "${2:-}" pages > "$folder/result-4.txt" 2>&1 &
  pages=$!
  status=0
  lane_env 5 node "$root/tests/e2e/browser.js" "${2:-}" settings || status=1
  wait "$pages" || status=1
  cat "$folder/result-4.txt"
  clean_log 4 || status=1
  clean_log 5 || status=1
  exit $status
fi
if [ "${1:-}" = '--demo' ]; then
  languages="$FOLDSHIP_TEST_WP_ROOT/wp-content/languages"
  if [ ! -f "$languages/zh_CN.mo" ]; then
    release="$(php -r 'require getenv( "FOLDSHIP_TEST_WP_ROOT" ) . "/wp-includes/version.php"; echo $wp_version;')"
    curl -fsSL "https://downloads.wordpress.org/translation/core/$release/zh_CN.zip" -o "$folder/chinese.zip"
    unzip -qo "$folder/chinese.zip" -d "$languages"
  fi
  export FOLDSHIP_MORE_HOSTS=',*.wikipedia.org,*.spotify.com' # For previews and the player.
  install 4 & install 5 & wait
  serve 4
  serve 5
  lane_env 4 node "$root/tests/e2e/demo.js" "${2:-$root/images}" zh "${3:-}" &
  chinese=$!
  lane_env 5 node "$root/tests/e2e/demo.js" "${2:-$root/images}" en "${3:-}"
  wait "$chinese"
  exit
fi
if [ "${1:-}" = '--network' ]; then
  install 6
  serve 6
  lane_env 6 php "$root/tests/e2e/network.php"
  clean_log 6
  exit
fi
if [ "${1:-}" = '--packages' ]; then
  plugins="$FOLDSHIP_TEST_WP_ROOT/wp-content/plugins-8"
  mkdir -p "$plugins"
  if [ ! -d "$plugins/plugin-check" ]; then
    curl -fsSL https://downloads.wordpress.org/plugin/plugin-check.latest-stable.zip -o "$folder/plugin-check.zip"
    unzip -q "$folder/plugin-check.zip" -d "$plugins"
  fi
  # Somebody who unpacked an earlier version into a folder with another name.
  [ -f "$folder/2.3.1.zip" ] || curl -fsSL https://github.com/Frank-Loong/Foldship/releases/download/v2.3.1/foldship-2.3.1.zip -o "$folder/2.3.1.zip"
  rm -rf "$plugins/foldship" "$plugins/foldship-github"
  unzip -q "$folder/2.3.1.zip" -d "$plugins"
  mv "$plugins/foldship" "$plugins/foldship-github"
  install 8
  lane_env 8 php -r 'require getenv( "FOLDSHIP_TEST_WP_ROOT" ) . "/wp-load.php"; update_option( "active_plugins", array() );'
  serve 8
  lane_env 8 php "$root/tests/e2e/packages.php"
  clean_log 8
  wp() { lane_env 8 "${FOLDSHIP_WP_CLI:-wp}" --path="$FOLDSHIP_TEST_WP_ROOT" --allow-root "$@"; }
  wp plugin activate plugin-check
  unzip -qo "$root/build/wordpress-org/foldship.zip" -d "$plugins"
  # WordPress.org refuses plugins with errors. The warnings are about its own style.
  report="$(wp plugin check foldship --ignore-warnings || true)"
  grep -q '^Success: Checks complete' <<< "$report" || { printf '%s\n' "$report"; exit 1; }
  echo 'Plugin Check: no errors'
  exit
fi
if [ "${1:-}" = '--live' ]; then
  install 7
  FOLDSHIP_LANE=7 php "$root/tests/e2e/live.php"
  clean_log 7
  exit
fi
if [ "${1:-}" = '--plugins' ]; then
  plugins="$FOLDSHIP_TEST_WP_ROOT/wp-content/plugins"
  for plugin in advanced-custom-fields all-in-one-seo-pack mcp-adapter meta-box pods polylang woocommerce; do
    [ ! -d "$plugins/$plugin" ] || continue
    curl -fsSL "https://downloads.wordpress.org/plugin/$plugin.zip" -o "$folder/$plugin.zip"
    unzip -q "$folder/$plugin.zip" -d "$plugins"
  done
  install 1
  lane_env 1 php -r '
    require getenv( "FOLDSHIP_TEST_WP_ROOT" ) . "/wp-load.php";
    update_option( "active_plugins", array( "advanced-custom-fields/acf.php", "all-in-one-seo-pack/all_in_one_seo_pack.php", "foldship/foldship.php", "mcp-adapter/mcp-adapter.php", "meta-box/meta-box.php", "pods/init.php", "polylang/polylang.php", "woocommerce/woocommerce.php" ) );
  '
  lane_env 1 php -r '
    list( $_SERVER["HTTP_HOST"], $_SERVER["REQUEST_URI"] ) = array( "127.0.0.1", "/" );
    require getenv( "FOLDSHIP_TEST_WP_ROOT" ) . "/wp-load.php";
    WC_Install::install();
  '
  lane_env 1 php -r '
    define( "WP_ADMIN", true ); // Polylang only starts here as long as it has no languages.
    require getenv( "FOLDSHIP_TEST_WP_ROOT" ) . "/wp-load.php";
    foreach ( array( "en" => array( "English", "en_US" ), "fr" => array( "Français", "fr_FR" ), "zh" => array( "中文 (中国)", "zh_CN" ) ) as $code => list( $name, $locale ) ) {
      PLL()->model->add_language( array( "name" => $name, "slug" => $code, "locale" => $locale, "rtl" => 0, "term_group" => 0 ) );
    }
  '
  serve 1
  lane_env 1 php "$root/tests/e2e/run.php" 'with the real'
  clean_log 1
  exit
fi
if [ -n "${1:-}" ]; then
  install 1
  serve 1
  lane_env 1 php "$root/tests/e2e/run.php" "$1"
  clean_log 1
  exit
fi

lanes=(1 2 3 4 6)
installs=()
for lane in "${lanes[@]}"; do
  install "$lane" &
  installs+=($!)
done
for run in "${installs[@]}"; do wait "$run"; done
runs=()
for lane in "${lanes[@]}"; do
  serve "$lane"
  script=(run.php "--shard=$lane/4")
  [ "$lane" != 6 ] || script=(network.php)
  lane_env "$lane" php "$root/tests/e2e/${script[0]}" "${script[@]:1}" > "$folder/result-$lane.txt" 2>&1 &
  runs+=($!)
done
status=0
for run in "${runs[@]}"; do wait "$run" || status=1; done
for lane in "${lanes[@]}"; do
  cat "$folder/result-$lane.txt"
  clean_log "$lane" || status=1
done
exit $status
