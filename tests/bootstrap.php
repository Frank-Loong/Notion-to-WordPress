<?php
/**
 * Just enough of WordPress to test classes without it. tests/e2e uses the real one.
 *
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

if (!defined('MB_IN_BYTES')) {
    define('MB_IN_BYTES', 1048576);
}

if (!defined('DAY_IN_SECONDS')) {
    define('DAY_IN_SECONDS', 86400);
}

if (!defined('MINUTE_IN_SECONDS')) {
    define('MINUTE_IN_SECONDS', 60);
}

if (!defined('HOUR_IN_SECONDS')) {
    define('HOUR_IN_SECONDS', 3600);
}

if (!defined('WEEK_IN_SECONDS')) {
    define('WEEK_IN_SECONDS', 604800);
}

if (!defined('FOLDSHIP_VERSION')) {
    define('FOLDSHIP_VERSION', '2.0.0-beta.1');
}

// Unit tests must never use the network. tests/e2e exercises the actual
// WordPress transport, MIME validation and media persistence.
foreach (['wp_remote_get', 'wp_safe_remote_get', 'wp_remote_request'] as $network_function) {
    if (!function_exists($network_function)) {
        eval("function {$network_function}(\$url, \$args = []) { return new WP_Error('unit_test_network_disabled', 'Network disabled in unit tests'); }");
    }
}

if (!function_exists('wp_http_validate_url')) {
    // Unit tests do not use the network: no name is looked up, so nothing is downloaded.
    function wp_http_validate_url($url) {
        return filter_var(trim((string) parse_url((string) $url, PHP_URL_HOST), '[]'), FILTER_VALIDATE_IP) ? $url : false;
    }
}

/**
 * Call a private method of an object, or a static one of a class.
 *
 * @param object|class-string $target
 */
function foldship_call($target, string $method, ...$arguments) {
    $call = static fn() => is_object($target) ? $target->$method(...$arguments) : $target::$method(...$arguments);
    return Closure::bind($call, null, is_object($target) ? get_class($target) : $target)();
}

// What WordPress keeps in its database.
$GLOBALS['__wp_post_meta'] = [];
$GLOBALS['__wp_options'] = [];
$GLOBALS['__wp_posts'] = [];
$GLOBALS['__wp_registered_post_types'] = ['post', 'page'];

if (!class_exists('WP_Error')) {
    class WP_Error {
        private string $code;
        private string $message;
        /** @var mixed */
        private $data;

        public function __construct(string $code = '', string $message = '', $data = '') {
            $this->code    = $code;
            $this->message = $message;
            $this->data    = $data;
        }

        public function get_error_data() {
            return $this->data;
        }

        public function get_error_code(): string {
            return $this->code;
        }

        public function get_error_message(): string {
            return $this->message;
        }
    }
}

if (!class_exists('WP_Block_Type_Registry')) {
    class WP_Block_Type_Registry {
        public static function get_instance(): self {
            return new self();
        }

        public function get_registered($name) {
            return null;
        }
    }
}

if (!function_exists('wp_oembed_get')) {
    function wp_oembed_get($url, $args = '') {
        return false;
    }
}

if (!function_exists('wp_check_filetype')) {
    function wp_check_filetype($filename, $mimes = null): array {
        $extension = strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION));
        return ['ext' => $extension, 'type' => $mimes[$extension] ?? false];
    }

    function wp_get_mime_types(): array {
        return ['mp4' => 'video/mp4'];
    }
}

if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($text): string {
        return trim(strip_tags((string) $text));
    }
}

if (!function_exists('esc_url_raw')) {
    function esc_url_raw($url, $protocols = null): string {
        return in_array(parse_url((string) $url, PHP_URL_SCHEME), $protocols ?? ['http', 'https'], true) ? (string) $url : '';
    }
}

if (!function_exists('sanitize_key')) {
    function sanitize_key($key): string {
        return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error($thing): bool {
        return $thing instanceof WP_Error;
    }
}

if (!isset($GLOBALS['wpdb'])) {
    $GLOBALS['wpdb'] = new class {
        public string $postmeta = 'wp_postmeta';
        public string $posts = 'wp_posts';

        public function prepare(string $query, ...$arguments): string {
            return $query;
        }

        public function get_var(string $query) {
            return 0;
        }

        /** @return array<int, object> */
        public function get_results(string $query, string $output = 'OBJECT'): array {
            return [];
        }
    };
}

if (!function_exists('get_post_meta')) {
    function get_post_meta($post_id, $key = '', $single = false) {
        $meta = $GLOBALS['__wp_post_meta'][$post_id] ?? [];
        if ($key === '') {
            return $single ? ($meta ?: '') : $meta;
        }
        if ($single) {
            return $meta[$key] ?? '';
        }
        return isset($meta[$key]) ? [$meta[$key]] : [];
    }
}

if (!function_exists('update_post_meta')) {
    function update_post_meta($post_id, $key, $value) {
        if (!isset($GLOBALS['__wp_post_meta'][$post_id])) {
            $GLOBALS['__wp_post_meta'][$post_id] = [];
        }
        $GLOBALS['__wp_post_meta'][$post_id][$key] = $value;
        return true;
    }
}

if (!function_exists('get_option')) {
    function get_option($option, $default = false) {
        return $GLOBALS['__wp_options'][$option] ?? $default;
    }
}

if (!function_exists('update_option')) {
    function update_option($option, $value, $autoload = null) {
        $GLOBALS['__wp_options'][$option] = $value;
        return true;
    }
}

if (!function_exists('wp_cache_delete')) {
    function wp_cache_delete($key, $group = ''): bool {
        return true;
    }
}

if (!function_exists('wp_unslash')) {
    function wp_unslash($value) {
        return is_string($value) ? stripslashes($value) : $value;
    }
}

if (!function_exists('absint')) {
    function absint($value): int {
        return abs((int) $value);
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($text): string {
        return trim(strip_tags((string) $text));
    }
}

if (!class_exists('WP_Http')) {
    class WP_Http {
        public static function make_absolute_url($maybe_relative_path, $url) {
            return $maybe_relative_path;
        }
    }
}

if (!function_exists('get_transient')) {
    function get_transient($transient) {
        return $GLOBALS['__wp_options']['_transient_' . $transient] ?? false;
    }
}

if (!function_exists('set_transient')) {
    function set_transient($transient, $value, $expiration = 0): bool {
        $GLOBALS['__wp_options']['_transient_' . $transient] = $value;
        return true;
    }
}

if (!function_exists('get_the_title')) {
    function get_the_title($post_id = 0) {
        return $GLOBALS['__wp_posts'][$post_id]['post_title'] ?? '';
    }
}

if (!function_exists('get_post')) {
    function get_post($post_id) {
        return isset($GLOBALS['__wp_posts'][$post_id]) ? (object) $GLOBALS['__wp_posts'][$post_id] : null;
    }
}

if (!function_exists('current_time')) {
    function current_time($type, $gmt = 0) {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('wp_timezone')) {
    function wp_timezone() {
        return new DateTimeZone('UTC');
    }
}
if (!function_exists('wp_date')) {
    function wp_date($format, $timestamp = null, $timezone = null) {
        return gmdate($format, $timestamp ?? time());
    }
}

if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data, $options = 0, $depth = 512) {
        return json_encode($data, $options, $depth);
    }
}

if (!function_exists('wp_rand')) {
    function wp_rand($min = 0, $max = 0): int {
        return (int) $min;
    }
}

if (!function_exists('post_type_exists')) {
    function post_type_exists($post_type): bool {
        return in_array($post_type, $GLOBALS['__wp_registered_post_types'], true);
    }
}

if (!function_exists('wp_parse_url')) {
    function wp_parse_url($url, $component = -1) {
        return parse_url($url, $component);
    }
}

if (!function_exists('home_url')) {
    function home_url($path = ''): string {
        return 'https://example.test' . $path;
    }
}

if (!function_exists('wp_kses_allowed_html')) {
    function wp_kses_allowed_html($context = 'post'): array {
        return [
            'a' => [ 'href' => true, 'class' => true, 'id' => true ],
            'div' => [ 'class' => true, 'id' => true ],
            'span' => [ 'class' => true, 'id' => true ],
            'p' => [ 'class' => true, 'id' => true ],
        ];
    }
}

if (!function_exists('wp_kses')) {
    function wp_kses($content, $allowed_html): string {
        return (string) $content;
    }
}

if (!function_exists('__')) {
    function __($text, $domain = 'default') {
        return $text;
    }
}

if (!function_exists('esc_html__')) {
    function esc_html__($text, $domain = 'default') {
        return esc_html($text);
    }
}

if (!function_exists('esc_attr__')) {
    function esc_attr__($text, $domain = 'default') {
        return esc_attr($text);
    }
}

if (!function_exists('number_format_i18n')) {
    function number_format_i18n($number, $decimals = 0) {
        return number_format((float) $number, (int) $decimals);
    }
}

if (!function_exists('esc_html')) {
    function esc_html($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_attr')) {
    function esc_attr($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_url')) {
    function esc_url($url) {
        return filter_var((string) $url, FILTER_SANITIZE_URL);
    }
}

if (!function_exists('sanitize_file_name')) {
    function sanitize_file_name($filename) {
        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $filename);
        return trim((string) $filename, '-');
    }
}

$GLOBALS['__wp_actions'] = [];
$GLOBALS['__wp_filters'] = [];
$GLOBALS['__wp_cleaned_posts'] = [];

if (!function_exists('apply_filters')) {
    function apply_filters($tag, $value, ...$args) {
        foreach ($GLOBALS['__wp_filters'][$tag] ?? [] as $callback) {
            $value = $callback($value, ...$args);
        }
        return $value;
    }
}

if (!function_exists('do_action')) {
    function do_action($tag, ...$args): void {
        $GLOBALS['__wp_actions'][] = [$tag, $args];
    }
}

if (!function_exists('clean_post_cache')) {
    function clean_post_cache($post_id): void {
        $GLOBALS['__wp_cleaned_posts'][] = (int) $post_id;
    }
}

if (!function_exists('get_permalink')) {
    function get_permalink($post_id = 0) {
        return 'https://example.test/?p=' . (int) $post_id;
    }
}

$GLOBALS['__wp_get_posts_result'] = [];
$GLOBALS['__wp_revisions_enabled'] = true;
$GLOBALS['__wp_saved_revisions'] = [];

if (!function_exists('sanitize_title')) {
    function sanitize_title($title): string {
        $slug = strtolower(trim((string) $title));
        $slug = (string) preg_replace('/[^a-z0-9\-]+/', '-', $slug);
        return trim($slug, '-');
    }
}

if (!function_exists('get_posts')) {
    function get_posts($args = null): array {
        return $GLOBALS['__wp_get_posts_result'];
    }
}

if (!function_exists('wp_revisions_enabled')) {
    function wp_revisions_enabled($post): bool {
        return (bool) $GLOBALS['__wp_revisions_enabled'];
    }
}

if (!function_exists('wp_save_post_revision')) {
    function wp_save_post_revision($post_id) {
        $GLOBALS['__wp_saved_revisions'][] = (int) $post_id;
        return count($GLOBALS['__wp_saved_revisions']);
    }
}

require_once __DIR__ . '/../vendor/autoload.php';
