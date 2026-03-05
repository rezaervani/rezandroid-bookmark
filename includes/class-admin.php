<?php
if (!defined('ABSPATH')) exit;

class Rezandroid_Bookmark_Admin {

    public function __construct() {
        // Menambahkan menu ke dashboard admin
        add_action('admin_menu', array($this, 'add_admin_menu'));
        // Memuat file JavaScript untuk tombol hapus di dalam dashboard admin
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }

    public function add_admin_menu() {
        // add_menu_page( page_title, menu_title, capability, menu_slug, callback, icon, position )
        add_menu_page(
            'Daftar Bacaan Saya',
            'Daftar Bacaan',
            'read', // Kapabilitas 'read' memungkinkan semua user (termasuk Subscriber) melihatnya
            'rezandroid-bookmarks',
            array($this, 'render_admin_page'),
            'dashicons-book-alt', // Ikon buku bawaan WordPress
            30
        );
    }

    public function enqueue_admin_scripts($hook) {
        // Pastikan script hanya dimuat di halaman Daftar Bacaan saja agar tidak membebani wp-admin lain
        if ($hook != 'toplevel_page_rezandroid-bookmarks') {
            return;
        }

        wp_enqueue_script(
            'rezandroid-bookmark-js',
            REZANDROID_BOOKMARK_URL . 'assets/js/bookmark.js',
            array(),
            '1.0',
            true
        );

        // Lempar data Nonce dan API agar tombol hapus bisa menggunakan AJAX yang sama
        wp_localize_script('rezandroid-bookmark-js', 'rezBookmarkData', array(
            'apiUrl' => esc_url_raw(rest_url('rezandroid/v1/bookmark')),
            'nonce'  => wp_create_nonce('wp_rest')
        ));
    }

    public function render_admin_page() {
        $user_id = get_current_user_id();
        $bookmarks = get_user_meta($user_id, 'rezandroid_bookmarks', true) ?: array();
        $total = count($bookmarks);

        echo '<div class="wrap">';
        echo '<h1 class="wp-heading-inline">Daftar Bacaan Saya</h1>';
        echo '<p>Kelola artikel-artikel yang telah Anda simpan dari situs utama.</p>';

        // --- TAMPILAN STATISTIK BOX ---
        echo '<div style="display:flex; gap: 20px; margin: 20px 0;">';
        echo '<div style="background:#fff; border:1px solid #ccd0d4; padding:15px 20px; border-left: 4px solid #2271b1; min-width:200px; box-shadow: 0 1px 1px rgba(0,0,0,.04);">';
        echo '<h3 style="margin-top:0; color:#555;">Total Disimpan</h3>';
        echo '<p style="font-size: 28px; font-weight: bold; margin:0; color:#2271b1;">' . esc_html($total) . ' <span style="font-size:14px; font-weight:normal; color:#777;">Artikel</span></p>';
        echo '</div>';
        echo '</div>';

        // --- TABEL DAFTAR BACAAN (Gaya WP List Table) ---
        echo '<table class="wp-list-table widefat fixed striped table-view-list">';
        echo '<thead><tr>
                <th style="width: 50%;">Judul Artikel</th>
                <th style="width: 20%;">Kategori</th>
                <th style="width: 15%;">Tanggal Terbit</th>
                <th style="width: 15%;">Aksi</th>
              </tr></thead>';
        echo '<tbody id="the-list">';

        if (empty($bookmarks)) {
            echo '<tr><td colspan="4" style="text-align:center; padding: 20px;">Daftar bacaan masih kosong. Silakan jelajahi situs dan tandai artikel.</td></tr>';
        } else {
            foreach ($bookmarks as $post_id) {
                $post = get_post($post_id);
                if ($post && $post->post_status === 'publish') {
                    $cats = get_the_category($post->ID);
                    $cat_name = !empty($cats) ? esc_html($cats[0]->name) : '-';
                    $permalink = get_permalink($post->ID);
                    $title = get_the_title($post->ID);
                    $date = get_the_date('d M Y', $post->ID);

                    // Beri ID pada baris tabel agar script JS bisa menghilangkannya saat dihapus
                    echo '<tr id="rez-bookmark-item-' . esc_attr($post->ID) . '">';
                    echo '<td><strong><a href="' . esc_url($permalink) . '" target="_blank">' . esc_html($title) . '</a></strong>
                          <div class="row-actions"><span class="view"><a href="' . esc_url($permalink) . '" target="_blank">Baca Sekarang</a></span></div></td>';
                    echo '<td>' . esc_html($cat_name) . '</td>';
                    echo '<td>' . esc_html($date) . '</td>';
                    // Tombol Hapus (Class 'rez-remove-bookmark-btn' akan memicu bookmark.js)
                    echo '<td><button type="button" class="button button-link-delete rez-remove-bookmark-btn" data-post-id="' . esc_attr($post->ID) . '">Hapus</button></td>';
                    echo '</tr>';
                }
            }
        }

        echo '</tbody></table>';
        echo '</div>'; // End wrap
    }
}