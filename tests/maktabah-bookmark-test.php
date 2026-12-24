<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Standalone contract tests, no WordPress or live database required.
// Run: php tests/maktabah-bookmark-test.php
define('ABSPATH', __DIR__);
define('DB_NAME', 'test_bookmarks');

class WP_Error {
    public $code;
    public $data;
    public function __construct($code, $message, $data) { $this->code = $code; $this->data = $data; }
}
class TestResponse {
    public $data;
    public $headers = array();
    public function __construct($data) { $this->data = $data; }
    public function header($key, $value) { $this->headers[$key] = $value; }
}
class TestRequest {
    private $body;
    private $query;
    public function __construct($body = array(), $query = array()) { $this->body = $body; $this->query = $query; }
    public function get_json_params() { return $this->body; }
    public function get_query_params() { return $this->query; }
    public function get_param($key) { return $this->query[$key] ?? $this->body[$key] ?? null; }
}
class TestDB {
    public $usermeta = 'wp_usermeta';
    public $last_error = '';
    public $locked = false;
    public $busy = false;
    public function prepare($sql, ...$args) { return array($sql, $args); }
    public function get_var($query) {
        if (strpos($query[0], 'GET_LOCK') !== false) {
            if ($this->busy || $this->locked) return '0';
            $this->locked = true;
            return '1';
        }
        if (strpos($query[0], 'RELEASE_LOCK') !== false) {
            $this->locked = false;
            return '1';
        }
        throw new RuntimeException('Unexpected SQL');
    }
    public function get_col($query) {
        $user = $query[1][0];
        return isset($GLOBALS['meta'][$user]) ? array(serialize($GLOBALS['meta'][$user])) : array();
    }
}

$GLOBALS['wpdb'] = new TestDB();
$GLOBALS['meta'] = array();
$GLOBALS['uid'] = 1;
$GLOBALS['fail_write'] = false;
$GLOBALS['resolver_status'] = 200;
$GLOBALS['resolver_calls'] = 0;
function add_action(...$args) {}
function get_current_user_id() { return $GLOBALS['uid']; }
function is_wp_error($x) { return $x instanceof WP_Error; }
function maybe_unserialize($x) { return unserialize($x); }
function sanitize_text_field($x) { return trim(strip_tags((string) $x)); }
function esc_url_raw($x) { return (string) $x; }
function untrailingslashit($x) { return rtrim($x, '/'); }
function home_url() { return 'https://rezaervani.com'; }
function wp_cache_delete(...$args) {}
function wp_slash($value) { return $value; }
function update_user_meta($uid, $key, $value) {
    if (!$GLOBALS['wpdb']->locked) throw new RuntimeException('Write without lock');
    if ($GLOBALS['fail_write']) return false;
    $GLOBALS['meta'][$uid] = $value;
    return true;
}
function current_time($format) { return date($format, 1700000000); }
function rest_ensure_response($x) { return new TestResponse($x); }
function wp_safe_remote_get($url, $options) {
    $GLOBALS['resolver_calls']++;
    if ($url !== 'https://rezaervani.com/api/mobile/v1/kitab/id/42/record/95' ||
        $options['redirection'] !== 0 || isset($options['headers'])) {
        throw new RuntimeException('Unexpected resolver request');
    }
    return array('status' => $GLOBALS['resolver_status'], 'body' => json_encode(array(
        'book_id' => 42, 'record_id' => 95, 'slug' => 'kitab_testing',
        'title' => 'Kitab A', 'page' => 3, 'no' => 7,
        'web_url' => 'https://rezaervani.com/maktabah/kitab_testing/7',
    )));
}
function wp_remote_retrieve_response_code($response) { return $response['status']; }
function wp_remote_retrieve_body($response) { return $response['body']; }

require __DIR__ . '/../includes/class-store.php';
require __DIR__ . '/../includes/class-maktabah.php';
require __DIR__ . '/../includes/class-api.php';

function check($value, $message) {
    if (!$value) throw new RuntimeException($message);
    echo "PASS: $message\n";
}

$api = new Rezandroid_Bookmark_API();
$saved = new TestRequest(array('book_id'=>42, 'record_id'=>95, 'saved'=>true));
$removed = new TestRequest(array('book_id'=>42, 'record_id'=>95, 'saved'=>false));
$custom = new TestRequest(array(
    'post_id'=>'iqro_1_5', 'type'=>'custom', 'site'=>'https://rezaervani.com',
    'custom_title'=>'IQRO', 'custom_link'=>'https://rezaervani.com/iqro', 'custom_category'=>'IQRO'
));
$article_key = md5('https://rezaervani.com_123');
$GLOBALS['meta'][1] = array($article_key => array(
    'id'=>123,'key'=>$article_key,'title'=>'Article','date'=>'2026-01-01',
    'site'=>'https://rezaervani.com','link'=>'https://rezaervani.com/article',
    'category'=>'Umum'
));
check($api->toggle_bookmark($custom)->data['action'] === 'added', 'Legacy IQRO add');
$r = Rezandroid_Maktabah_Bookmark::set($saved);
check($r->data['saved'] && $r->data['changed'], 'Save Maktabah page');
$key = $r->data['key'];
check($r->headers['Cache-Control'] === 'private, no-store', 'Private response');
check(!Rezandroid_Maktabah_Bookmark::set($saved)->data['changed'], 'Repeated save is idempotent');
check(count($GLOBALS['meta'][1]) === 3, 'Article and IQRO preserved');
$old = $api->get_bookmarks(new TestRequest())->data['data'];
check(count($old) === 2, 'Old client receives only known types');
$new = $api->get_bookmarks(new TestRequest(array(), array('include_maktabah'=>'1')))->data['data'];
check(count($new) === 3 && $new[0]['record_id'] === 95 && $new[0]['page'] === 3 && $new[0]['no'] === 7, 'New client receives typed page');
$GLOBALS['uid'] = 2;
check(count($api->get_bookmarks(new TestRequest(array(),array('include_maktabah'=>'1')))->data['data']) === 0, 'Users isolated');
check(!Rezandroid_Maktabah_Bookmark::set($removed)->data['changed'], 'Other user cannot remove bookmark');
$GLOBALS['uid'] = 1;
$invalid = new TestRequest(array('book_id'=>42,'record_id'=>95,'saved'=>true,'user_id'=>2));
check(Rezandroid_Maktabah_Bookmark::set($invalid)->data['status'] === 400, 'Reject client-supplied user ID');
$invalid = new TestRequest(array('book_id'=>42,'record_id'=>95,'saved'=>'false'));
check(Rezandroid_Maktabah_Bookmark::set($invalid)->data['status'] === 400, 'Reject string boolean');
$GLOBALS['resolver_status'] = 404;
$calls = $GLOBALS['resolver_calls'];
check(Rezandroid_Maktabah_Bookmark::set($removed)->data['changed'], 'Removal works after record withdrawn');
check($GLOBALS['resolver_calls'] === $calls, 'Removal does not call Maktabah');
check(!Rezandroid_Maktabah_Bookmark::set($removed)->data['changed'], 'Repeated removal is idempotent');
check(Rezandroid_Maktabah_Bookmark::set($saved)->data['status'] === 404, 'Reject unavailable record');
$GLOBALS['resolver_status'] = 200;
$GLOBALS['fail_write'] = true;
check(is_wp_error(Rezandroid_Maktabah_Bookmark::set($saved)), 'Failed database write is not success');
$GLOBALS['fail_write'] = false;
$GLOBALS['wpdb']->busy = true;
check(Rezandroid_Maktabah_Bookmark::set($saved)->data['status'] === 503, 'Lock contention fails safely');
$GLOBALS['wpdb']->busy = false;
Rezandroid_Maktabah_Bookmark::set($saved);
check($api->toggle_bookmark(new TestRequest(array('post_id'=>$key)))->data['action'] === 'removed', 'Web dashboard removes typed bookmark');
check($api->toggle_bookmark(new TestRequest(array('post_id'=>$key)))->data['action'] === 'removed', 'Web removal retry stays removed');
check(count($GLOBALS['meta'][1]) === 2 && !$GLOBALS['wpdb']->locked, 'Legacy entries preserved and lock released');
