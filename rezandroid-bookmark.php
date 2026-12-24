<?php
/**
 * Plugin Name: Rezandroid Bookmark API
 * Plugin URI:  https://rezaervani.com
 * Description: REST API modular untuk aplikasi rezandroid, tombol web, shortcode frontend, dan dashboard statistik di WP Admin.
 * Version:     1.5.0
 * Author:      Reza Ervani
 * Author URI:  https://rezaervani.com
 */

if (!defined('ABSPATH')) {
    exit;
}

// Definisikan konstanta path agar mudah dipanggil
define('REZANDROID_BOOKMARK_PATH', plugin_dir_path(__FILE__));
define('REZANDROID_BOOKMARK_URL', plugin_dir_url(__FILE__));

// Panggil file modul
require_once REZANDROID_BOOKMARK_PATH . 'includes/class-store.php';
require_once REZANDROID_BOOKMARK_PATH . 'includes/class-maktabah.php';
require_once REZANDROID_BOOKMARK_PATH . 'includes/class-api.php';
require_once REZANDROID_BOOKMARK_PATH . 'includes/class-ui.php';
require_once REZANDROID_BOOKMARK_PATH . 'includes/class-shortcode.php'; // Modul untuk dashboard frontend (shortcode)
require_once REZANDROID_BOOKMARK_PATH . 'includes/class-admin.php';     // Modul baru untuk dashboard WP Admin

// Inisialisasi Kelas
function rezandroid_bookmark_init() {
    new Rezandroid_Bookmark_API();
    new Rezandroid_Bookmark_UI();
    new Rezandroid_Bookmark_Shortcode();
    new Rezandroid_Bookmark_Admin(); // Inisialisasi menu admin
}
add_action('plugins_loaded', 'rezandroid_bookmark_init');