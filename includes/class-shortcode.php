<?php
if (!defined('ABSPATH')) exit;

class Rezandroid_Bookmark_Shortcode {

    public function __construct() {
        // Mendaftarkan shortcode [rezandroid_bookmarks]
        add_shortcode('rezandroid_bookmarks', array($this, 'render_dashboard'));
    }

    public function render_dashboard($atts) {
        // Jika belum login, tampilkan pesan peringatan
        if (!is_user_logged_in()) {
            return '<div style="padding: 15px; background: #fff3cd; border: 1px solid #ffeeba; border-radius: 4px; color: #856404;">
                        Silakan <strong>Login</strong> terlebih dahulu untuk melihat Daftar Bacaan Anda.
                    </div>';
        }

        $user_id = get_current_user_id();
        $bookmarks = get_user_meta($user_id, 'rezandroid_bookmarks', true);
        
        // Cek apakah data kosong
        if (!is_array($bookmarks) || empty($bookmarks)) {
            return '<div style="padding: 20px; text-align: center; background: #f9f9f9; border-radius: 8px; border: 1px dashed #ccc;">
                        <h3 style="margin-top:0; color:#555;">Daftar Bacaan Kosong</h3>
                        <p style="color:#777;">Anda belum menandai artikel apa pun. Jelajahi web dan klik tombol "Simpan ke Daftar Bacaan".</p>
                    </div>';
        }

        // Variabel penampung HTML
        $html = '<div class="rezandroid-dashboard-wrapper">';
        
        // Bagian Header/Statistik
        $html .= '<div style="margin-bottom: 20px; padding: 15px; background: #e3f2fd; border-radius: 8px; border-left: 5px solid #2196f3;">';
        $html .= '<strong>Statistik Anda:</strong> Terdapat <strong>' . count($bookmarks) . '</strong> artikel dalam daftar bacaan.';
        $html .= '</div>';

        // Bagian List Artikel
        $html .= '<ul class="rezandroid-bookmark-list" style="list-style: none; padding: 0; margin: 0;">';

        foreach ($bookmarks as $post_id) {
            $post = get_post($post_id);
            if ($post && $post->post_status === 'publish') {
                $permalink = get_permalink($post->ID);
                $title = get_the_title($post->ID);
                $date = get_the_date('d M Y', $post->ID);
                
                // Ambil Kategori Pertama
                $categories = get_the_category($post->ID);
                $cat_name = !empty($categories) ? esc_html($categories[0]->name) : 'Umum';

                $html .= '<li id="rez-bookmark-item-' . esc_attr($post->ID) . '" style="padding: 15px; margin-bottom: 10px; border: 1px solid #eee; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">';
                
                // Info Artikel
                $html .= '<div style="flex-grow: 1; padding-right: 15px;">';
                $html .= '<span style="font-size: 11px; background: #eee; padding: 2px 8px; border-radius: 10px; color: #555; text-transform: uppercase;">' . $cat_name . '</span>';
                $html .= '<h4 style="margin: 5px 0 0 0;"><a href="' . esc_url($permalink) . '" style="text-decoration: none; color: #333;">' . esc_html($title) . '</a></h4>';
                $html .= '<small style="color: #888;">Disimpan pada: ' . esc_html($date) . '</small>';
                $html .= '</div>';

                // Tombol Hapus (Aksi AJAX)
                $html .= '<div>';
                $html .= '<button class="rez-remove-bookmark-btn" data-post-id="' . esc_attr($post->ID) . '" style="background: #ffebee; color: #c62828; border: 1px solid #ffcdd2; border-radius: 4px; padding: 5px 10px; cursor: pointer; font-size: 12px; transition: 0.2s;">Hapus ✖</button>';
                $html .= '</div>';

                $html .= '</li>';
            }
        }

        $html .= '</ul>';
        $html .= '</div>';

        return $html;
    }
}