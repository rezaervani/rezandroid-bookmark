<?php
if (!defined('ABSPATH')) exit;

class Rezandroid_Maktabah_Bookmark {
    const TYPE = 'maktabah_page';
    const SITE = 'https://rezaervani.com/maktabah';
    const API = 'https://rezaervani.com/api/mobile/v1';

    private static function positive_id($value) {
        // Require a JSON integer within the native 64-bit integer range.
        return is_int($value) && $value > 0;
    }

    public static function key($book_id, $record_id) {
        return md5(self::SITE . '_' . self::TYPE . '_' . $book_id . '_' . $record_id);
    }

    public static function set($request) {
        $body = $request->get_json_params();
        $fields = array('book_id', 'record_id', 'saved');
        if (!is_array($body) || array_diff(array_keys($body), $fields) ||
            !isset($body['book_id'], $body['record_id'], $body['saved']) ||
            !self::positive_id($body['book_id']) || !self::positive_id($body['record_id']) ||
            !is_bool($body['saved']) || $request->get_query_params()) {
            return new WP_Error('invalid_maktabah_bookmark', 'ID kitab, ID record, dan status bookmark tidak valid.', array('status' => 400));
        }

        $book_id = $body['book_id'];
        $record_id = $body['record_id'];
        $saved = $body['saved'];
        $user_id = get_current_user_id();
        $key = self::key($book_id, $record_id);

        // Resolve only when saving; removal must work even if a book is
        // withdrawn from the public whitelist or Maktabah is unavailable.
        $target = null;
        if ($saved) {
            $target = self::resolve($book_id, $record_id);
            if (is_wp_error($target)) return $target;
        }

        return Rezandroid_Bookmark_Store::with_lock($user_id, function() use ($user_id, $key, $book_id, $record_id, $saved, $target) {
            $bookmarks = Rezandroid_Bookmark_Store::read($user_id);
            if (is_wp_error($bookmarks)) return $bookmarks;

            $exists = array_key_exists($key, $bookmarks);
            if ($exists && (!is_array($bookmarks[$key]) ||
                ($bookmarks[$key]['type'] ?? '') !== self::TYPE ||
                ($bookmarks[$key]['book_id'] ?? null) !== $book_id ||
                ($bookmarks[$key]['record_id'] ?? null) !== $record_id)) {
                return new WP_Error('bookmark_conflict', 'Identitas bookmark bertabrakan.', array('status' => 409));
            }
            if ($saved && !$exists) {
                $book_title = sanitize_text_field($target['title']);
                $page = $target['page'];
                $no = $target['no'];
                $label = $no !== null ? $no : $page;
                $bookmarks[$key] = array(
                    'id' => 'maktabah_' . $book_id . '_' . $record_id,
                    'key' => $key,
                    'site' => self::SITE,
                    'type' => self::TYPE,
                    'title' => $book_title . ' — Halaman ' . $label,
                    'book_title' => $book_title,
                    'link' => $target['web_url'] ?? self::SITE . '/',
                    'web_url' => $target['web_url'],
                    'date' => current_time('Y-m-d'),
                    'display_date' => current_time('d M Y'),
                    'category' => 'Maktabah',
                    'book_id' => $book_id,
                    'record_id' => $record_id,
                    'slug' => $target['slug'],
                    'page' => $page,
                    'no' => $no,
                );
            } elseif (!$saved && $exists) {
                unset($bookmarks[$key]);
            }
            $changed = $saved !== $exists;
            if ($changed) {
                $result = Rezandroid_Bookmark_Store::write($user_id, $bookmarks);
                if (is_wp_error($result)) return $result;
            }

            $response = rest_ensure_response(array(
                'success' => true, 'saved' => $saved, 'changed' => $changed,
                'key' => $key,
            ));
            $response->header('Cache-Control', 'private, no-store');
            return $response;
        });
    }

    private static function resolve($book_id, $record_id) {
        // URL is server-controlled; no forwarding of user JWT or API key.
        $url = self::API . '/kitab/id/' . $book_id . '/record/' . $record_id;
        $response = wp_safe_remote_get($url, array(
            'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 32768,
        ));
        if (is_wp_error($response)) {
            return new WP_Error('maktabah_unavailable', 'Maktabah sementara tidak tersedia.', array('status' => 503));
        }
        $status = wp_remote_retrieve_response_code($response);
        if ($status === 404) {
            return new WP_Error('maktabah_not_found', 'Kitab atau halaman tidak ditemukan.', array('status' => 404));
        }
        if ($status !== 200) {
            return new WP_Error('maktabah_unavailable', 'Maktabah sementara tidak tersedia.', array('status' => 503));
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) ||
            ($data['book_id'] ?? null) !== $book_id ||
            ($data['record_id'] ?? null) !== $record_id ||
            !is_string($data['title'] ?? null) || trim($data['title']) === '' ||
            !is_string($data['slug'] ?? null) || !preg_match('/\A[A-Za-z0-9_]+\z/', $data['slug']) ||
            !self::positive_id($data['page'] ?? null) || $data['page'] > 100000 ||
            !array_key_exists('no', $data) || ($data['no'] !== null && !self::positive_id($data['no'])) ||
            !array_key_exists('web_url', $data)) {
            return new WP_Error('maktabah_invalid_response', 'Respons Maktabah tidak valid.', array('status' => 502));
        }

        // Never store a URL outside the canonical Maktabah web route.
        if ($data['web_url'] !== null && (
            $data['no'] === null ||
            !preg_match('/\A[a-z][a-z0-9_]*\z/', $data['slug']) ||
            $data['web_url'] !== self::SITE . '/' . $data['slug'] . '/' . $data['no']
        )) {
            return new WP_Error('maktabah_invalid_response', 'Tautan Maktabah tidak valid.', array('status' => 502));
        }
        return $data;
    }
}
