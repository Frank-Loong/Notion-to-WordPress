#!/usr/bin/env bash
# End-to-end checks on disposable WordPress sites, with a stand-in for the Notion API.
#
#   tests/e2e/run.sh                      all PHP scenarios, four at a time
#   tests/e2e/run.sh webhook              scenarios whose name contains "webhook"
#   tests/e2e/run.sh --network            a network of sites; also part of the first line
#   tests/e2e/run.sh --acf                with the real Advanced Custom Fields, from WordPress.org
#   tests/e2e/run.sh --directory          the edition for WordPress.org, with its Plugin Check
#   tests/e2e/run.sh --live               one database in the real Notion, see live.php
#   tests/e2e/run.sh --benchmark          time, requests and memory for a large database
#   tests/e2e/run.sh --browser [folder]   published page and settings in Chromium,
#                                         optionally saving screenshots to a folder
#   tests/e2e/run.sh --demo images        the pictures of the documentation, see demo.js
#
# Needs PHP with curl, gd and mysqli, Node.js, and a MySQL or MariaDB server:
#
#   NTWP_DB_HOST (127.0.0.1)  NTWP_DB_USER (root)  NTWP_DB_PASSWORD (empty)
#   NTWP_WP_VERSION (latest)  NTWP_E2E_DIR (<temporary folder>/ntwp-e2e)
#
# --browser also needs Playwright with Chromium.
#
# Only touches that folder and the databases ntwp_e2e_1 to ntwp_e2e_8, which it recreates.
set -euo pipefail

export NTWP_DB_HOST="${NTWP_DB_HOST:-127.0.0.1}" NTWP_DB_USER="${NTWP_DB_USER:-root}" NTWP_DB_PASSWORD="${NTWP_DB_PASSWORD:-}"
version="${NTWP_WP_VERSION:-latest}"
root="$(cd "$(dirname "$0")/../.." && pwd)"
folder="${NTWP_E2E_DIR:-${TMPDIR:-/tmp}/ntwp-e2e}"
export NTWP_TEST_WP_ROOT="$folder/wordpress-$version"

if [ ! -f "$NTWP_TEST_WP_ROOT/wp-load.php" ]; then
  mkdir -p "$NTWP_TEST_WP_ROOT"
  [ "$version" = latest ] && archive=latest || archive="wordpress-$version"
  curl -fsSL "https://wordpress.org/$archive.tar.gz" | tar -xz --strip-components=1 -C "$NTWP_TEST_WP_ROOT"
fi
ln -sfn "$root" "$NTWP_TEST_WP_ROOT/wp-content/plugins/notion-to-wordpress"
cat > "$NTWP_TEST_WP_ROOT/wp-config.php" <<'PHP'
<?php
// Every lane has its own database, uploads folder, web port and Notion stand-in.
$lane = (int) getenv( 'NTWP_LANE' );
define( 'DB_NAME', 'ntwp_e2e_' . $lane );
define( 'DB_USER', getenv( 'NTWP_DB_USER' ) );
define( 'DB_PASSWORD', getenv( 'NTWP_DB_PASSWORD' ) );
define( 'DB_HOST', getenv( 'NTWP_DB_HOST' ) );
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
if ( 8 === $lane ) { // Both editions side by side.
	define( 'WP_PLUGIN_DIR', __DIR__ . '/wp-content/plugins-8' );
	define( 'WP_PLUGIN_URL', WP_HOME . '/wp-content/plugins-8' );
}
define( 'NTWP_INTEGRATION_TEST', true );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_DEBUG_LOG', __DIR__ . '/debug-' . $lane . '.log' );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
if ( getenv( 'NTWP_NOTION_API_BASE' ) ) { // Otherwise the real Notion.
	define( 'NTWP_NOTION_API_BASE', getenv( 'NTWP_NOTION_API_BASE' ) );
	define( 'WP_HTTP_BLOCK_EXTERNAL', true );
	define( 'WP_ACCESSIBLE_HOSTS', '127.0.0.1,localhost' );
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

lane_env() { env NTWP_LANE="$1" NTWP_NOTION_API_BASE="http://127.0.0.1:$((9110 + $1))/v1/" NTWP_TEST_BASE_URL="http://127.0.0.1:$((8100 + $1))" "${@:2}"; }

# The plugin must not cause any PHP message, on any page.
clean_log() {
  local messages
  messages="$(grep -h '\] PHP ' "$NTWP_TEST_WP_ROOT/debug-$1.log" | grep -F -e "$root/" -e "$NTWP_TEST_WP_ROOT/wp-content/plugins/" | sed 's/^\[[^]]*\] //' | sort | uniq -c || true)"
  [ -z "$messages" ] || { printf '\n  FAIL PHP messages\n%s\n' "$messages"; return 1; }
}

install() {
  : > "$NTWP_TEST_WP_ROOT/debug-$1.log"
  rm -rf "$NTWP_TEST_WP_ROOT/wp-content/uploads-$1"
  lane_env "$1" php -r '
    mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
    $lane = (int) getenv( "NTWP_LANE" );
    $database = new mysqli( getenv( "NTWP_DB_HOST" ), getenv( "NTWP_DB_USER" ), getenv( "NTWP_DB_PASSWORD" ) );
    $database->query( "DROP DATABASE IF EXISTS ntwp_e2e_$lane" );
    $database->query( "CREATE DATABASE ntwp_e2e_$lane CHARACTER SET utf8mb4" );
    $_SERVER["HTTP_HOST"] = "127.0.0.1:" . ( 8100 + $lane );
    define( "WP_INSTALLING", true );
    require getenv( "NTWP_TEST_WP_ROOT" ) . "/wp-load.php";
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
    update_option( "active_plugins", array( "notion-to-wordpress/notion-to-wordpress.php" ) );
    update_option( "timezone_string", "Asia/Shanghai" );
  '
}

serve() {
  NTWP_MOCK_PORT=$((9110 + $1)) node "$root/tests/e2e/mock-notion.js" > /dev/null &
  pids+=($!)
  (cd "$NTWP_TEST_WP_ROOT" && PHP_CLI_SERVER_WORKERS=3 lane_env "$1" php -S "127.0.0.1:$((8100 + $1))" > "$folder/web-$1.log" 2>&1) &
  pids+=($!)
  for url in "http://127.0.0.1:$((9110 + $1))/v1/users/me" "http://127.0.0.1:$((8100 + $1))/readme.html"; do
    for _ in $(seq 50); do curl -s -o /dev/null "$url" && break || sleep 0.1; done
  done
}

if [ "${1:-}" = '--browser' ]; then
  install 5
  serve 5
  lane_env 5 node "$root/tests/e2e/browser.js" "${2:-}"
  clean_log 5
  exit
fi
if [ "${1:-}" = '--demo' ]; then
  languages="$NTWP_TEST_WP_ROOT/wp-content/languages"
  if [ ! -f "$languages/zh_CN.mo" ]; then
    release="$(php -r 'require getenv( "NTWP_TEST_WP_ROOT" ) . "/wp-includes/version.php"; echo $wp_version;')"
    curl -fsSL "https://downloads.wordpress.org/translation/core/$release/zh_CN.zip" -o "$folder/chinese.zip"
    unzip -qo "$folder/chinese.zip" -d "$languages"
  fi
  install 5
  serve 5
  lane_env 5 node "$root/tests/e2e/demo.js" "${2:-$root/images}"
  exit
fi
if [ "${1:-}" = '--network' ]; then
  install 6
  serve 6
  lane_env 6 php "$root/tests/e2e/network.php"
  clean_log 6
  exit
fi
if [ "${1:-}" = '--directory' ]; then
  plugins="$NTWP_TEST_WP_ROOT/wp-content/plugins-8"
  mkdir -p "$plugins"
  ln -sfn "$root" "$plugins/notion-to-wordpress"
  if [ ! -d "$plugins/plugin-check" ]; then
    curl -fsSL https://downloads.wordpress.org/plugin/plugin-check.latest-stable.zip -o "$folder/plugin-check.zip"
    unzip -q "$folder/plugin-check.zip" -d "$plugins"
  fi
  rm -rf "$plugins/foldship"
  unzip -q "$root/build/wordpress-org/foldship.zip" -d "$plugins"
  install 8
  serve 8
  lane_env 8 php "$root/tests/e2e/directory.php"
  clean_log 8
  wp() { lane_env 8 "${NTWP_WP_CLI:-wp}" --path="$NTWP_TEST_WP_ROOT" --allow-root "$@"; }
  wp plugin activate plugin-check
  # WordPress.org refuses plugins with errors. The warnings are about its own style.
  report="$(wp plugin check foldship --ignore-warnings || true)"
  grep -q '^Success: Checks complete' <<< "$report" || { printf '%s\n' "$report"; exit 1; }
  echo 'Plugin Check: no errors'
  exit
fi
if [ "${1:-}" = '--live' ]; then
  install 7
  NTWP_LANE=7 php "$root/tests/e2e/live.php"
  clean_log 7
  exit
fi
if [ "${1:-}" = '--acf' ]; then
  plugins="$NTWP_TEST_WP_ROOT/wp-content/plugins"
  if [ ! -e "$plugins/advanced-custom-fields/acf.php" ]; then
    curl -fsSL https://downloads.wordpress.org/plugin/advanced-custom-fields.latest-stable.zip -o "$folder/acf.zip"
    unzip -q "$folder/acf.zip" -d "$plugins"
  fi
  install 1
  lane_env 1 php -r '
    require getenv( "NTWP_TEST_WP_ROOT" ) . "/wp-load.php";
    update_option( "active_plugins", array( "advanced-custom-fields/acf.php", "notion-to-wordpress/notion-to-wordpress.php" ) );
  '
  serve 1
  lane_env 1 php "$root/tests/e2e/run.php" 'Advanced Custom Fields shows'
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
