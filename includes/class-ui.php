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
            $site_url = untrailingslashit(home_url());
            $bookmark_key = md5($site_url . '_' . $post_id);
            
            // BACA LANGSUNG DARI DB
            global $wpdb;
            $meta_val = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = 'rezandroid_bookmarks'", $user_id));
            $bookmarks = $meta_val ? maybe_unserialize($meta_val) : array();
            
            // Cek apakah ada di format baru (key hash) ATAU format lama (angka)
            $is_bookmarked = (is_array($bookmarks) && (isset($bookmarks[$bookmark_key]) || in_array($post_id, $bookmarks)));
            
            $btn_text  = $is_bookmarked ? '★ Tersimpan di Daftar Bacaan' : '☆ Simpan ke Daftar Bacaan';
            $btn_class = $is_bookmarked ? 'is-bookmarked' : '';

            $button_html = '
            <div class="rezandroid-bookmark-wrapper" style="margin: 20px 0; padding: 15px; background: #f9f9f9; border-left: 5px solid #0073aa; border-radius: 4px;">
                <p style="margin: 0 0 10px 0; font-size: 14px; color: #555;">Sukai artikel ini? Simpan untuk dibaca nanti:</p>
                <button id="rez-bookmark-btn" class="' . esc_attr($btn_class) . '" data-post-id="' . esc_attr($post_id) . '" style="cursor:pointer; padding:10px 20px; border:1px solid #0073aa; background:#fff; border-radius:4px; font-weight:bold; color:#0073aa; transition: 0.3s;">
                    ' . esc_html($btn_text) . '
                </button>
                <span id="rez-bookmark-loading" style="display:none; margin-left:12px; font-size:13px; color:#666; font-style: italic;">Memproses...</span>
            </div>';

            return $button_html . $content;
        }
        return $content;
    }

    public function enqueue_scripts() {
        if (is_single() && is_user_logged_in()) {
            wp_enqueue_script('rezandroid-bookmark-js', REZANDROID_BOOKMARK_URL . 'assets/js/bookmark.js', array(), '1.4.0', true);
            wp_localize_script('rezandroid-bookmark-js', 'rezBookmarkData', array('apiUrl' => esc_url_raw(rest_url('rezandroid/v1/bookmark')), 'nonce' => wp_create_nonce('wp_rest')));
            wp_add_inline_style('rezandroid-bookmark-js', '
                #rez-bookmark-btn.is-bookmarked { background: #0073aa !important; color: #fff !important; }
                #rez-bookmark-btn:hover { background: #f0f8ff; }
                #rez-bookmark-btn.is-bookmarked:hover { background: #005177 !important; }
            ');
        }
    }
}