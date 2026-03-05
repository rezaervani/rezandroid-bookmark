<?php
if (!defined('ABSPATH')) exit;

class Rezandroid_Bookmark_API {

    public function __construct() {
        add_action('rest_api_init', array($this, 'register_endpoints'));
    }

    public function register_endpoints() {
        $namespace = 'rezandroid/v1';

        register_rest_route($namespace, '/bookmark', array(
            'methods'  => 'POST',
            'callback' => array($this, 'toggle_bookmark'),
            'permission_callback' => function() { return is_user_logged_in(); },
            'args' => array(
                'post_id' => array('required' => true, 'validate_callback' => function($param) { return is_numeric($param); })
            )
        ));

        register_rest_route($namespace, '/bookmarks', array(
            'methods'  => 'GET',
            'callback' => array($this, 'get_bookmarks'),
            'permission_callback' => function() { return is_user_logged_in(); }
        ));
    }

    public function toggle_bookmark($request) {
        $user_id = get_current_user_id();
        $post_id = intval($request->get_param('post_id'));

        if (get_post_status($post_id) !== 'publish') {
            return new WP_Error('invalid_post', 'Artikel tidak valid.', array('status' => 404));
        }

        $bookmarks = get_user_meta($user_id, 'rezandroid_bookmarks', true) ?: array();
        $index = array_search($post_id, $bookmarks);

        if ($index !== false) {
            unset($bookmarks[$index]);
            $bookmarks = array_values($bookmarks);
            $action = 'removed';
        } else {
            array_unshift($bookmarks, $post_id);
            $action = 'added';
        }

        update_user_meta($user_id, 'rezandroid_bookmarks', $bookmarks);
        return rest_ensure_response(array('success' => true, 'action' => $action));
    }

    public function get_bookmarks($request) {
        $user_id = get_current_user_id();
        $bookmarks = get_user_meta($user_id, 'rezandroid_bookmarks', true);
        
        if (!is_array($bookmarks) || empty($bookmarks)) {
            return rest_ensure_response(array('success' => true, 'data' => array()));
        }

        $bookmarked_posts = array();
        foreach ($bookmarks as $post_id) {
            $post = get_post($post_id);
            if ($post && $post->post_status === 'publish') {
                $bookmarked_posts[] = array(
                    'id'    => $post->ID,
                    'title' => get_the_title($post->ID),
                    'date'  => get_the_date('Y-m-d', $post->ID),
                    'link'  => get_permalink($post->ID)
                );
            }
        }
        return rest_ensure_response(array('success' => true, 'data' => $bookmarked_posts));
    }
}