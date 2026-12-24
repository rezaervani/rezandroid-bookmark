<?php
if (!defined('ABSPATH')) exit;

class Rezandroid_Bookmark_API {

    public function __construct() {
        add_action('rest_api_init', array($this, 'register_endpoints'));
    }

    public function register_endpoints() {
        register_rest_route('rezandroid/v1', '/bookmark', array(
            'methods'  => 'POST',
            'callback' => array($this, 'toggle_bookmark'),
            'permission_callback' => function() { return is_user_logged_in(); },
            'args' => array('post_id' => array('required' => true))
        ));

        register_rest_route('rezandroid/v1', '/bookmark/maktabah', array(
            'methods' => 'POST',
            'callback' => array('Rezandroid_Maktabah_Bookmark', 'set'),
            'permission_callback' => function() { return is_user_logged_in(); }
        ));

        register_rest_route('rezandroid/v1', '/bookmarks', array(
            'methods'  => 'GET',
            'callback' => array($this, 'get_bookmarks'),
            'permission_callback' => function() { return is_user_logged_in(); }
        ));
    }

    public function toggle_bookmark($request) {
        $user_id = get_current_user_id();
        return Rezandroid_Bookmark_Store::with_lock($user_id, function() use ($request, $user_id) {
            return $this->toggle_locked($request, $user_id);
        });
    }

    private function toggle_locked($request, $user_id) {
        $post_id_or_key = sanitize_text_field($request->get_param('post_id'));
        
        $target_site = esc_url_raw($request->get_param('site')); 
        $target_site = empty($target_site) ? untrailingslashit(home_url()) : untrailingslashit($target_site);
        
        // PARAMETER BARU: Deteksi apakah ini entri kustom (seperti IQRO)
        $type = sanitize_text_field($request->get_param('type')); 

        if ($type === Rezandroid_Maktabah_Bookmark::TYPE) {
            return new WP_Error('invalid', 'Gunakan endpoint bookmark Maktabah.', array('status' => 400));
        }
        $bookmarks = Rezandroid_Bookmark_Store::read($user_id);
        if (is_wp_error($bookmarks)) return $bookmarks;

        // =============================================================
        // LOGIKA BARU: Penanganan Entri Kustom (Bypass Cek Post WP)
        // =============================================================
        if ($type === 'custom') {
            // Gunakan ID mentah (contoh: 'iqro_1_5') untuk membuat hash unik
            $bookmark_key = md5($target_site . '_custom_' . $post_id_or_key);

            if (isset($bookmarks[$bookmark_key])) {
                unset($bookmarks[$bookmark_key]);
                $action = 'removed';
            } else {
                $custom_title = sanitize_text_field($request->get_param('custom_title'));
                $custom_link = esc_url_raw($request->get_param('custom_link'));
                $custom_category = sanitize_text_field($request->get_param('custom_category'));

                $bookmarks[$bookmark_key] = array(
                    'id' => $post_id_or_key, 
                    'key' => $bookmark_key, 
                    'site' => $target_site,
                    'title' => $custom_title ? $custom_title : 'Tanpa Judul', 
                    'link' => $custom_link ? $custom_link : '#',
                    'date' => date('Y-m-d'), 
                    'display_date' => date('d M Y'), 
                    'category' => $custom_category ? $custom_category : 'Lainnya',
                    'type' => 'custom'
                );
                $action = 'added';
            }

            $result = Rezandroid_Bookmark_Store::write($user_id, $bookmarks);
            if (is_wp_error($result)) return $result;
            return rest_ensure_response(array('success' => true, 'action' => $action));
        }

        // =============================================================
        // WordPress Post: pertahankan format dan toggle lama.
        // =============================================================
        // 1. Hapus via Hash Key
        if (preg_match('/^[a-f0-9]{32}$/D', $post_id_or_key) && isset($bookmarks[$post_id_or_key])) {
            unset($bookmarks[$post_id_or_key]);
            $result = Rezandroid_Bookmark_Store::write($user_id, $bookmarks);
            if (is_wp_error($result)) return $result;
            return rest_ensure_response(array('success' => true, 'action' => 'removed'));
        }

        // A repeated dashboard removal must not turn a hash into a post ID.
        if (preg_match('/^[a-f0-9]{32}$/D', $post_id_or_key)) {
            return rest_ensure_response(array('success' => true, 'action' => 'removed'));
        }
        // 2. Tambah via ID
        $post_id = intval($post_id_or_key);
        $bookmark_key = md5($target_site . '_' . $post_id);

        if (isset($bookmarks[$bookmark_key])) {
            unset($bookmarks[$bookmark_key]);
            $action = 'removed';
        } else {
            $main_site_url = untrailingslashit(home_url());
            
            if ($target_site === $main_site_url) {
                $post = get_post($post_id);
                if (!$post || $post->post_status !== 'publish') return new WP_Error('invalid', 'Artikel tidak valid.', array('status' => 404));
                $cats = get_the_category($post->ID);
                $bookmarks[$bookmark_key] = array(
                    'id' => $post->ID, 'key' => $bookmark_key, 'site' => $target_site,
                    'title' => get_the_title($post->ID), 'link' => get_permalink($post->ID),
                    'date' => get_the_date('Y-m-d', $post->ID), 'display_date' => get_the_date('d M Y', $post->ID),
                    'category' => !empty($cats) ? $cats[0]->name : 'Umum'
                );
            } else {
                $response = wp_remote_get($target_site . '/wp-json/wp/v2/posts/' . $post_id);
                if (is_wp_error($response) || wp_remote_retrieve_response_code($response) != 200) {
                    return new WP_Error('remote_failed', 'Gagal memuat data dari sub-situs.', array('status' => 404));
                }
                $body = json_decode(wp_remote_retrieve_body($response), true);
                $bookmarks[$bookmark_key] = array(
                    'id' => $post_id, 'key' => $bookmark_key, 'site' => $target_site,
                    'title' => wp_strip_all_tags($body['title']['rendered']), 'link' => $body['link'],
                    'date' => substr($body['date'], 0, 10), 'display_date' => date('d M Y', strtotime($body['date'])), 'category' => 'Sub-Site'
                );
            }
            $action = 'added';
        }

        $result = Rezandroid_Bookmark_Store::write($user_id, $bookmarks);
        if (is_wp_error($result)) return $result;
        return rest_ensure_response(array('success' => true, 'action' => $action));
    }

    public function get_bookmarks($request) {
        $user_id = get_current_user_id();
        $bookmarks = Rezandroid_Bookmark_Store::read($user_id);
        if (is_wp_error($bookmarks)) return $bookmarks;

        // REZANDROID 5.0.0 does not know this type. Opt in explicitly.
        $include_maktabah = $request->get_param('include_maktabah') === '1';
        $bookmarked_posts = array();
        foreach (array_reverse($bookmarks) as $data) {
            if (!is_array($data)) continue;
            $type = $data['type'] ?? 'wp_post';
            if ($type === Rezandroid_Maktabah_Bookmark::TYPE && !$include_maktabah) continue;

            $entry = array(
                'id' => $data['id'], 'key' => $data['key'], 'title' => $data['title'],
                'date' => $data['display_date'] ?? $data['date'], 'link' => $data['link'],
                'site' => $data['site'], 'category' => $data['category'] ?? 'Umum',
                'type' => $type
            );
            if ($type === Rezandroid_Maktabah_Bookmark::TYPE) {
                foreach (array('book_id', 'record_id', 'slug', 'page', 'no', 'book_title', 'web_url') as $field) {
                    $entry[$field] = $data[$field] ?? null;
                }
            }
            $bookmarked_posts[] = $entry;
        }
        $response = rest_ensure_response(array('success' => true, 'data' => $bookmarked_posts));
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }
}
