<?php
if (!defined('ABSPATH')) exit;

/** Shared storage and per-user serialization for all plugin writers. */
class Rezandroid_Bookmark_Store {
    const META_KEY = 'rezandroid_bookmarks';

    public static function with_lock($user_id, $callback) {
        global $wpdb;
        // MySQL/MariaDB named locks are connection-scoped, max 64 chars.
        $name = 'rezbm:' . substr(hash('sha256', DB_NAME . ':' . $wpdb->usermeta . ':' . $user_id), 0, 58);
        $acquired = $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 5)", $name));
        if ((string) $acquired !== '1') {
            return new WP_Error('bookmark_busy', 'Daftar bacaan sementara sibuk. Coba lagi.', array('status' => 503));
        }
        try {
            return call_user_func($callback);
        } finally {
            $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $name));
        }
    }

    public static function read($user_id) {
        global $wpdb;
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s",
            $user_id, self::META_KEY
        ));
        if ($wpdb->last_error || !is_array($rows) || count($rows) > 1) {
            return new WP_Error('bookmark_storage', 'Daftar bacaan tidak dapat dibaca.', array('status' => 503));
        }
        if (!$rows) return array();
        $bookmarks = maybe_unserialize($rows[0]);
        if (!is_array($bookmarks)) {
            return new WP_Error('bookmark_storage', 'Format daftar bacaan tidak valid.', array('status' => 503));
        }
        return $bookmarks;
    }

    /** Caller must hold the user lock. No write can replace an unreadable list. */
    public static function write($user_id, $bookmarks) {
        wp_cache_delete($user_id, 'user_meta');
        update_user_meta($user_id, self::META_KEY, wp_slash($bookmarks));
        $actual = self::read($user_id);
        if (is_wp_error($actual) || $actual !== $bookmarks) {
            return new WP_Error('bookmark_write_failed', 'Daftar bacaan gagal disimpan.', array('status' => 503));
        }
        return true;
    }
}
