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

        register_rest_route('rezandroid/v1', '/bookmarks', array(
            'methods'  => 'GET',
            'callback' => array($this, 'get_bookmarks'),
            'permission_callback' => function() { return is_user_logged_in(); }
        ));
    }

    public function toggle_bookmark($request) {
        $user_id = get_current_user_id();
        $post_id_or_key = sanitize_text_field($request->get_param('post_id'));
        
        $target_site = esc_url_raw($request->get_param('site')); 
        $target_site = empty($target_site) ? untrailingslashit(home_url()) : untrailingslashit($target_site);
        
        // PARAMETER BARU: Deteksi apakah ini entri kustom (seperti IQRO)
        $type = sanitize_text_field($request->get_param('type')); 

        global $wpdb;
        $meta_val = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = 'rezandroid_bookmarks'", $user_id));
        $bookmarks = $meta_val ? maybe_unserialize($meta_val) : array();
        if (!is_array($bookmarks)) $bookmarks = array();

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

            update_user_meta($user_id, 'rezandroid_bookmarks', $bookmarks);
            return rest_ensure_response(array('success' => true, 'action' => $action));
        }

        // =============================================================
        // LOGIKA LAMA: WordPress Post (Tidak diubah sama sekali)
        // =============================================================
        // 1. Hapus via Hash Key
        if (!is_numeric($post_id_or_key) && isset($bookmarks[$post_id_or_key])) {
            unset($bookmarks[$post_id_or_key]);
            update_user_meta($user_id, 'rezandroid_bookmarks', $bookmarks);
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

        update_user_meta($user_id, 'rezandroid_bookmarks', $bookmarks);
        return rest_ensure_response(array('success' => true, 'action' => $action));
    }

    public function get_bookmarks($request) {
        $user_id = get_current_user_id();
        global $wpdb;
        $meta_val = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = 'rezandroid_bookmarks'", $user_id));
        $bookmarks = $meta_val ? maybe_unserialize($meta_val) : array();

        if (!is_array($bookmarks)) return rest_ensure_response(array('success' => true, 'data' => array()));

        $bookmarked_posts = array();
        foreach (array_reverse($bookmarks) as $data) {
            if (is_numeric($data)) continue; 
            $bookmarked_posts[] = array(
                'id' => $data['id'], 'key' => $data['key'], 'title' => $data['title'],
                'date' => $data['display_date'] ?? $data['date'], 'link' => $data['link'],
                'site' => $data['site'], 'category' => $data['category'] ?? 'Umum',
                'type' => $data['type'] ?? 'wp_post' // Sisipkan type ke output
            );
        }
        return rest_ensure_response(array('success' => true, 'data' => $bookmarked_posts));
    }
}