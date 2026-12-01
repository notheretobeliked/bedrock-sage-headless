<?php

/**
 * Plugin Name: Headless hardening
 * Description: Turns off public WordPress features a headless site doesn't use.
 */

defined('ABSPATH') || exit;

// XML-RPC: unused, and a common target for password guessing and pingback abuse.
if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) {
    status_header(403);
    exit;
}
add_filter('xmlrpc_enabled', '__return_false');

// The REST users list hands out login names. Editors (logged in) still need it.
add_filter('rest_endpoints', function ($endpoints) {
    if (!is_user_logged_in()) {
        unset($endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)']);
    }

    return $endpoints;
});

// Comments and pingbacks: the frontend shows none, and the theme hides the
// Comments screen, so spam would pile up unseen.
add_filter('comments_open', '__return_false', 20);
add_filter('pings_open', '__return_false', 20);
