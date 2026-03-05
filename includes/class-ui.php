<?php
if (!defined('ABSPATH')) exit;

class Rezandroid_Bookmark_UI {

    public function __construct() {
        add_filter('the_content', array($this, 'add_button_to_content'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
    }

    public function add_button_to_content($content) {
        if (is_single() && is_user_logged_in()) {
            $post_id = get_the_ID();
            $user_id = get_current_user_id();
            
            $bookmarks = get_user_meta($user_id, 'rezandroid_bookmarks', true) ?: array();
            $is_bookmarked = in_array($post_id, $bookmarks);
            
            $btn_text = $is_bookmarked ? '★ Tersimpan di Daftar Bacaan' : '☆ Simpan ke Daftar Bacaan';
            $btn_class = $is_bookmarked ? 'is-bookmarked' : '';

            $button_html = '
            <div class="rezandroid-bookmark-wrapper" style="margin: 20px 0; padding: 10px; background: #f9f9f9; border-left: 4px solid #0073aa;">
                <button id="rez-bookmark-btn" class="' . esc_attr($btn_class) . '" data-post-id="' . esc_attr($post_id) . '" style="cursor:pointer; padding:8px 15px; border:1px solid #ccc; background:#fff; border-radius:4px; font-weight:bold; color:#333;">
                    ' . esc_html($btn_text) . '
                </button>
                <span id="rez-bookmark-loading" style="display:none; margin-left:10px; font-size:12px; color:#666;">Memproses...</span>
            </div>';

            return $button_html . $content;
        }
        return $content;
    }

    public function enqueue_scripts() {
        // Hanya muat JS jika di halaman single post dan user login
        if (is_single() && is_user_logged_in()) {
            wp_enqueue_script(
                'rezandroid-bookmark-js',
                REZANDROID_BOOKMARK_URL . 'assets/js/bookmark.js',
                array(),
                '1.0',
                true
            );

            // Lempar variabel dari PHP ke JS (Nonce & URL API) secara aman
            wp_localize_script('rezandroid-bookmark-js', 'rezBookmarkData', array(
                'apiUrl' => esc_url_raw(rest_url('rezandroid/v1/bookmark')),
                'nonce'  => wp_create_nonce('wp_rest')
            ));
        }
    }
}