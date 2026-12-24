<?php
if (!defined('ABSPATH')) exit;

class Rezandroid_Bookmark_Admin {

    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }

    public function add_admin_menu() {
        add_menu_page('Daftar Bacaan Saya', 'Daftar Bacaan', 'read', 'rezandroid-bookmarks', array($this, 'render_admin_page'), 'dashicons-book-alt', 30);
    }

    public function enqueue_admin_scripts($hook) {
        if ($hook != 'toplevel_page_rezandroid-bookmarks') return;
        wp_enqueue_script('rezandroid-bookmark-js', REZANDROID_BOOKMARK_URL . 'assets/js/bookmark.js', array(), '1.0', true);
        wp_localize_script('rezandroid-bookmark-js', 'rezBookmarkData', array('apiUrl' => esc_url_raw(rest_url('rezandroid/v1/bookmark')), 'nonce' => wp_create_nonce('wp_rest')));
    }

    public function render_admin_page() {
        $user_id = get_current_user_id();
        
        // Serialize legacy migration with REST writers. Preserve all
        // unrecognized numeric entries rather than replacing the entire list.
        $valid_bookmarks = Rezandroid_Bookmark_Store::with_lock($user_id, function() use ($user_id) {
            $bookmarks = Rezandroid_Bookmark_Store::read($user_id);
            if (is_wp_error($bookmarks)) return $bookmarks;
            $stored = $bookmarks;
            $valid = array();
            $main_site_url = untrailingslashit(home_url());

            foreach ($bookmarks as $old_key => $item) {
                if (is_numeric($item)) {
                    $post = get_post($item);
                    if (!$post || $post->post_status !== 'publish') continue;
                    $cats = get_the_category($post->ID);
                    $new_key = md5($main_site_url . '_' . $post->ID);
                    if (!isset($stored[$new_key])) {
                        $stored[$new_key] = array(
                            'id' => $post->ID, 'key' => $new_key, 'site' => $main_site_url,
                            'title' => get_the_title($post->ID), 'link' => get_permalink($post->ID),
                            'date' => get_the_date('Y-m-d', $post->ID),
                            'display_date' => get_the_date('d M Y', $post->ID),
                            'category' => !empty($cats) ? $cats[0]->name : 'Umum'
                        );
                    }
                    unset($stored[$old_key]);
                    $valid[$new_key] = $stored[$new_key];
                } elseif (is_array($item)) {
                    $valid[$item['key']] = $item;
                }
            }
            if ($stored !== $bookmarks) {
                $result = Rezandroid_Bookmark_Store::write($user_id, $stored);
                if (is_wp_error($result)) return $result;
            }
            return $valid;
        });
        if (is_wp_error($valid_bookmarks)) {
            echo '<div class="notice notice-error"><p>' . esc_html($valid_bookmarks->get_error_message()) . '</p></div>';
            return;
        }

        $total = count($valid_bookmarks);

        // --- RENDER UI ---
        echo '<div class="wrap"><h1 class="wp-heading-inline">Daftar Bacaan Saya</h1>';
        echo '<div style="display:flex; margin: 20px 0;"><div style="background:#fff; border:1px solid #ccd0d4; padding:15px 20px; border-left: 4px solid #2271b1;">';
        echo '<h3 style="margin-top:0;">Total Disimpan</h3><p style="font-size: 28px; font-weight: bold; margin:0; color:#2271b1;">' . esc_html($total) . '</p></div></div>';
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr><th style="width: 45%;">Judul Bacaan</th><th style="width: 25%;">Kategori & Situs</th><th style="width: 15%;">Tanggal</th><th style="width: 15%;">Aksi</th></tr></thead><tbody id="the-list">';

        if (empty($valid_bookmarks)) {
            echo '<tr><td colspan="4" style="text-align:center; padding: 20px;">Daftar bacaan masih kosong.</td></tr>';
        } else {
            foreach (array_reverse($valid_bookmarks) as $data) {
                $site_label = parse_url($data['site'], PHP_URL_PATH) ? trim(strtoupper(parse_url($data['site'], PHP_URL_PATH)), '/') : 'UTAMA';
                echo '<tr id="rez-bookmark-item-' . esc_attr($data['key']) . '">';
                echo '<td><strong><a href="' . esc_url($data['link']) . '" target="_blank">' . esc_html($data['title']) . '</a></strong></td>';
                echo '<td>' . esc_html($data['category']) . '<br><small style="color:#888; font-weight:bold;">[' . esc_html($site_label) . ']</small></td>';
                echo '<td>' . esc_html($data['display_date'] ?? $data['date']) . '</td>';
                echo '<td><button type="button" class="button button-link-delete rez-remove-bookmark-btn" data-post-id="' . esc_attr($data['key']) . '">Hapus</button></td>';
                echo '</tr>';
            }
        }
        echo '</tbody></table></div>';
    }
}