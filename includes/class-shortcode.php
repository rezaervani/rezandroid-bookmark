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
        // Mengambil data bookmarks dari user meta rezaerva_utama
        $bookmarks = Rezandroid_Bookmark_Store::read($user_id);
        if (is_wp_error($bookmarks)) {
            return '<p>' . esc_html($bookmarks->get_error_message()) . '</p>';
        }
        
        // Memastikan data adalah array dan memfilter data format lama (numeric) 
        // agar hanya memproses format array baru yang berisi konteks situs
        $valid_bookmarks = is_array($bookmarks) ? array_filter($bookmarks, function($item) { 
            return is_array($item); 
        }) : array();
        
        // Cek apakah data kosong
        if (empty($valid_bookmarks)) {
            return '<div style="padding: 20px; text-align: center; background: #f9f9f9; border-radius: 8px; border: 1px dashed #ccc;">
                        <h3 style="margin-top:0; color:#555;">Daftar Bacaan Kosong</h3>
                        <p style="color:#777;">Anda belum menandai bacaan apa pun. Jelajahi web dan klik tombol "Simpan ke Daftar Bacaan".</p>
                    </div>';
        }

        // Membalik urutan agar artikel yang paling baru disimpan muncul di atas
        $valid_bookmarks = array_reverse($valid_bookmarks);

        // Variabel penampung HTML
        $html = '<div class="rezandroid-dashboard-wrapper">';
        
        // Bagian Header/Statistik
        $html .= '<div style="margin-bottom: 20px; padding: 15px; background: #e3f2fd; border-radius: 8px; border-left: 5px solid #2196f3;">';
        $html .= '<strong>Statistik Anda:</strong> Terdapat <strong>' . count($valid_bookmarks) . '</strong> bacaan dalam daftar bacaan Anda.';
        $html .= '</div>';

        // Bagian List Artikel
        $html .= '<ul class="rezandroid-bookmark-list" style="list-style: none; padding: 0; margin: 0;">';

        foreach ($valid_bookmarks as $data) {
            // Mengambil data langsung dari array (Self-Contained) untuk mencegah ID Collision
            $key          = esc_attr($data['key']);
            $permalink    = esc_url($data['link']);
            $title        = esc_html($data['title']);
            $display_date = isset($data['display_date']) ? esc_html($data['display_date']) : esc_html($data['date']);
            $cat_name     = isset($data['category']) ? esc_html($data['category']) : 'Umum';
            
            // Menentukan Label Situs (Utama, Palestina, Dunia Islam)
            $site_path  = parse_url($data['site'], PHP_URL_PATH);
            $site_label = $site_path ? trim(strtoupper($site_path), '/') : 'UTAMA';
            if (empty($site_label)) { $site_label = 'UTAMA'; }

            $html .= '<li id="rez-bookmark-item-' . $key . '" style="padding: 15px; margin-bottom: 10px; border: 1px solid #eee; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">';
            
            // Info Artikel
            $html .= '<div style="flex-grow: 1; padding-right: 15px;">';
            $html .= '<span style="font-size: 10px; background: #2196f3; padding: 2px 8px; border-radius: 10px; color: #fff; text-transform: uppercase; font-weight: bold; margin-right: 5px;">' . esc_html($site_label) . '</span>';
            $html .= '<span style="font-size: 10px; background: #eee; padding: 2px 8px; border-radius: 10px; color: #555; text-transform: uppercase;">' . $cat_name . '</span>';
            $html .= '<h4 style="margin: 8px 0 3px 0; font-size: 16px;"><a href="' . $permalink . '" target="_blank" style="text-decoration: none; color: #333; font-weight: bold;">' . $title . '</a></h4>';
            $date_label = ($data['type'] ?? 'wp_post') === 'wp_post' ? 'Terbit: ' : 'Disimpan: ';
            $html .= '<small style="color: #888;">' . $date_label . $display_date . '</small>';
            $html .= '</div>';

            // Tombol Hapus (Mengirimkan Key MD5 sebagai ID untuk dihapus dari array)
            $html .= '<div>';
            $html .= '<button class="rez-remove-bookmark-btn" data-post-id="' . $key . '" style="background: #ffebee; color: #c62828; border: 1px solid #ffcdd2; border-radius: 4px; padding: 6px 12px; cursor: pointer; font-size: 12px; transition: 0.2s;">Hapus ✖</button>';
            $html .= '</div>';

            $html .= '</li>';
        }

        $html .= '</ul>';
        $html .= '</div>';

        return $html;
    }
}