<?php
/**
 * SvelteKit Preview Integration - Token-Based Authentication
 */

namespace App\Preview;

add_post_type_support('page', 'revisions');

/**
 * Get frontend URLs based on FRONTEND_HOST environment variable
 */
function get_frontend_urls() {
    // Get FRONTEND_HOST from environment (set in .env)
    $frontend_host = env('FRONTEND_HOST') ?: 'http://localhost:5173';

    // Remove trailing slash if present
    $frontend_host = rtrim($frontend_host, '/');

    return [
        'frontend' => $frontend_host,
        'allowed_origins' => [$frontend_host]
    ];
}

/** How long a preview token works. The frontend fetches a fresh one when it expires. */
const PREVIEW_TOKEN_LIFETIME = 15 * MINUTE_IN_SECONDS;

/**
 * Transient name for a token. Only a hash is stored, so reading the database
 * (or a backup of it) doesn't yield usable tokens.
 */
function preview_token_key($token) {
    return 'preview_token_' . hash('sha256', (string) $token);
}

/**
 * Generate a preview token for one post.
 *
 * A token lets its holder read that post (and its revisions) over GraphQL for
 * PREVIEW_TOKEN_LIFETIME. It is not a login: it grants nothing else.
 */
function generate_preview_token($post_id = null) {
    $post_id = (int) $post_id;

    if (!$post_id || !is_user_logged_in() || !current_user_can('edit_post', $post_id)) {
        return false;
    }

    $token = wp_generate_password(32, false);

    set_transient(preview_token_key($token), [
        'user_id' => get_current_user_id(),
        'post_id' => $post_id,
        'timestamp' => time(),
    ], PREVIEW_TOKEN_LIFETIME);

    return $token;
}

/**
 * The preview token sent with this request, or ''. Header only: a token in a URL
 * ends up in server logs and browser history.
 */
function get_preview_token_from_request() {
    return (string) ($_SERVER['HTTP_X_PREVIEW_TOKEN'] ?? '');
}

/**
 * The data behind a valid preview token (user_id, post_id), or null.
 *
 * Valid means: issued, not expired, and its user can still edit its post, so
 * demoting or deleting a user revokes their tokens.
 */
function get_preview_token_data($token = null) {
    static $cache = [];

    $token = $token ?? get_preview_token_from_request();
    if ($token === '') {
        return null;
    }
    if (array_key_exists($token, $cache)) {
        return $cache[$token];
    }

    $data = get_transient(preview_token_key($token));
    $valid = is_array($data)
        && !empty($data['user_id'])
        && !empty($data['post_id'])
        && user_can((int) $data['user_id'], 'edit_post', (int) $data['post_id']);

    return $cache[$token] = $valid ? $data : null;
}

/**
 * The post ID a valid preview token (from the request) was generated for, or 0.
 */
function get_preview_token_post_id() {
    $data = get_preview_token_data();

    return $data ? (int) $data['post_id'] : 0;
}

/**
 * Whether the request may see preview content: a logged-in editor, or a valid
 * preview token (which is further limited to its own post, see below).
 */
function is_preview_authenticated() {
    if (is_user_logged_in() && (current_user_can('edit_posts') || current_user_can('edit_pages'))) {
        return true;
    }

    return get_preview_token_post_id() > 0;
}

/**
 * Backend preview URL for a post (?page_id=1&preview=true, ?p=1&preview=true).
 * The template_redirect handler below turns it into a tokenised frontend URL.
 */
function backend_preview_url($post) {
    $args = $post->post_type === 'page' ? ['page_id' => $post->ID] : ['p' => $post->ID];
    if (!in_array($post->post_type, ['page', 'post'], true)) {
        $args['post_type'] = $post->post_type;
    }
    $args['preview'] = 'true';

    return add_query_arg($args, home_url('/'));
}

/**
 * Frontend preview URL for a post, with a fresh token. False if the current
 * user may not edit the post.
 */
function frontend_preview_url($post) {
    $token = generate_preview_token($post->ID);
    if (!$token) {
        return false;
    }

    $args = $post->post_type === 'page' ? ['page_id' => $post->ID] : ['p' => $post->ID];
    if (!in_array($post->post_type, ['page', 'post'], true)) {
        $args['post_type'] = $post->post_type;
    }
    $args['token'] = $token;

    return add_query_arg($args, get_frontend_urls()['frontend'] . '/preview');
}

/**
 * Enable CORS for SvelteKit frontend
 */
add_action('init', function() {
    // Skip if this is a REST API request (handled by rest_api_init hook)
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return;
    }

    $urls = get_frontend_urls();
    $allowed_origins = $urls['allowed_origins'];

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    if (in_array($origin, $allowed_origins)) {
        header("Access-Control-Allow-Origin: $origin", true);
        header("Access-Control-Allow-Credentials: true", true);
        header("Access-Control-Allow-Headers: Content-Type, Authorization, X-WP-Nonce, X-Requested-With, X-Preview-Token", true);
        header("Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT, DELETE", true);

        // Handle preflight requests
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            status_header(200);
            exit();
        }
    }
});

/**
 * Additional CORS handling for REST API endpoints
 */
add_action('rest_api_init', function() {
    remove_filter('rest_pre_serve_request', 'rest_send_cors_headers');
    add_filter('rest_pre_serve_request', function($value) {
        $urls = get_frontend_urls();
        $allowed_origins = $urls['allowed_origins'];
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

        // Always remove any existing CORS headers first
        header_remove('Access-Control-Allow-Origin');
        header_remove('Access-Control-Allow-Credentials');
        header_remove('Access-Control-Allow-Headers');
        header_remove('Access-Control-Allow-Methods');

        if (in_array($origin, $allowed_origins)) {
            header("Access-Control-Allow-Origin: $origin");
            header("Access-Control-Allow-Credentials: true");
            header("Access-Control-Allow-Headers: Content-Type, Authorization, X-WP-Nonce, X-Requested-With, X-Preview-Token");
            header("Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT, DELETE");
        }

        return $value;
    }, 999);
});

/**
 * Preview links go through the backend preview URL, which creates the token at
 * the moment of the click. Links rendered in the admin therefore carry no token:
 * nothing to go stale, and no token written for every link that is merely shown.
 */
add_filter('preview_post_link', function($preview_link, $post) {
    return $post ? backend_preview_url($post) : $preview_link;
}, 10, 2);

/**
 * Customize page preview links
 */
add_filter('page_link', function($link, $post_id, $sample) {
    if ($sample && ($post = get_post($post_id))) { // This indicates it's a preview
        return backend_preview_url($post);
    }
    // Redirect "View Page" links in admin to frontend
    if (is_admin() && !wp_doing_ajax()) {
        $urls = get_frontend_urls();
        return str_replace(home_url(), $urls['frontend'], $link);
    }
    return $link;
}, 10, 3);

/**
 * Handle custom post types preview links using IDs
 */
add_filter('get_sample_permalink', function($permalink, $post_id, $title, $name, $post) {
    if (is_admin() && $post && isset($permalink[0])) {
        $permalink[0] = backend_preview_url($post);
    }
    return $permalink;
}, 10, 5);

/**
 * REST API endpoint the frontend uses to tell an expired token from a missing post.
 * Says only whether the token is valid.
 */
add_action('rest_api_init', function() {
    register_rest_route('sveltekit/v1', '/validate-token', array(
        'methods' => 'POST',
        'callback' => function($request) {
            if (!get_preview_token_data((string) $request->get_header('X-Preview-Token'))) {
                return new \WP_Error('invalid_token', 'Invalid or expired preview token', array('status' => 401));
            }

            return array('valid' => true);
        },
        'permission_callback' => '__return_true'
    ));
});

/**
 * What a preview token may read: the post it was issued for, that post's
 * revisions and autosaves (asPreview resolves to the latest one), and media
 * (featured images and image fields; their files are public once uploaded).
 * Nothing else: a token can't read other drafts, and it is not a login.
 */
function preview_token_can_read($data) {
    $post_id = get_preview_token_post_id();
    if (!$post_id || !$data instanceof \WP_Post) {
        return false;
    }

    if ((int) $data->ID === $post_id) {
        return true;
    }
    if ($data->post_type === 'revision' && (int) $data->post_parent === $post_id) {
        return true;
    }

    return $data->post_type === 'attachment';
}

/**
 * WPGraphQL hides unpublished content from requests without a user who may read
 * it, in two steps: private (the node is null) and restricted (only a few fields
 * are returned). A token request has no user, so lift both for what it may read.
 */
add_filter('graphql_pre_model_data_is_private', function($is_private, $model_name, $data) {
    if ('PostObject' === $model_name && preview_token_can_read($data)) {
        return false;
    }
    return $is_private;
}, 10, 3);

add_filter('graphql_restricted_data_cap', function($cap, $model_name, $data) {
    if ('PostObject' === $model_name && preview_token_can_read($data)) {
        return '';
    }
    return $cap;
}, 10, 3);

/**
 * Fix ACF single image fields returning null in preview context.
 *
 * WPGraphQL's sanitize_post_stati() strips non-publish statuses when the
 * current user can't edit_posts. A preview token is not a login (the user
 * stays 0), so attachments with 'inherit' status get filtered out. The Gallery resolver bypasses this by calling
 * set_query_arg('post_status','any') after sanitization, but the Image
 * resolver doesn't. This filter runs after sanitization and restores
 * 'any' status for attachment queries during preview.
 */
add_filter('graphql_connection_query_args', function($query_args) {
    if (
        is_preview_authenticated()
        && isset($query_args['post_type'])
        && $query_args['post_type'] === 'attachment'
    ) {
        $query_args['post_status'] = 'any';
    }
    return $query_args;
}, 10, 5);

/**
 * Backend preview URLs (?page_id=123&preview=true, ?p=123&post_type=x&preview=true).
 *
 * The block editor links there instead of preview_post_link for content that has
 * never been published, and the frontend sends editors there when their token is
 * missing or has expired. Send editors to the tokenised frontend preview, everyone
 * else to log in.
 *
 * Priority 1: WordPress's redirect_canonical runs on this hook at 10 and rewrites
 * ?page_id=123&preview=true to the page's permalink, dropping both the ID and the
 * preview flag, so a published page would land on the live frontend page instead.
 */
add_action('template_redirect', function() {
    if (!isset($_GET['preview']) || is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        return;
    }
    $req = $_SERVER['REQUEST_URI'] ?? '';
    if (strpos($req, '/graphql') !== false || strpos($req, '/wp-json/') !== false) {
        return;
    }

    $preview_post_id = absint($_GET['page_id'] ?? $_GET['p'] ?? $_GET['preview_id'] ?? 0);
    // A permalink with ?preview=true carries no ID; take it from the query.
    if (!$preview_post_id && is_singular()) {
        $preview_post_id = get_queried_object_id();
    }
    if (!$preview_post_id || !get_post($preview_post_id)) {
        return;
    }
    if (!current_user_can('edit_post', $preview_post_id)) {
        // Sends visitors to log in. It returns for someone already logged in who
        // simply may not edit this post, so stop them explicitly.
        auth_redirect();
        wp_die(__('Sorry, you are not allowed to preview this item.'), 403);
    }
    $preview_link = frontend_preview_url(get_post($preview_post_id));
    if ($preview_link) {
        nocache_headers();
        wp_redirect($preview_link, 302);
        exit;
    }
}, 1);

/**
 * Redirect public (non-admin, non-API) requests to the frontend.
 */
add_action('template_redirect', function() {
    // Don't redirect admin, AJAX, REST API, GraphQL, or cron requests
    if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
        return;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return;
    }
    // Don't redirect GraphQL or REST API endpoints
    if (strpos($_SERVER['REQUEST_URI'], '/graphql') !== false) {
        return;
    }
    if (strpos($_SERVER['REQUEST_URI'], '/wp-json/') !== false) {
        return;
    }
    // Don't redirect static assets: uploads / plugin / theme files under /app/,
    // WordPress core under /wp/, or anything with a static file extension. These
    // are served by the webserver; a missing one should 404, not 301 to the
    // frontend host (which has no such asset).
    $req = $_SERVER['REQUEST_URI'] ?? '';
    if (
        strpos($req, '/app/') !== false
        || strpos($req, '/wp/') === 0
        || preg_match('#\.(webp|avif|png|jpe?g|gif|svg|ico|css|js|mjs|woff2?|ttf|otf|eot|map|pdf|zip|mp4|webm|txt|xml)(\?|$)#i', $req)
    ) {
        return;
    }
    // Don't redirect robots.txt, sitemaps, or feeds
    if (is_robots() || is_feed()) {
        return;
    }

    $urls = get_frontend_urls();
    $frontend_url = $urls['frontend'];
    $path = wp_parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

    // Strip the /wp prefix if present (Bedrock structure)
    $wp_base = wp_parse_url(home_url(), PHP_URL_PATH) ?: '';
    if ($wp_base && strpos($path, $wp_base) === 0) {
        $path = substr($path, strlen($wp_base)) ?: '/';
    }

    wp_redirect($frontend_url . $path, 301);
    exit;
});

/**
 * Modify "View" links for custom post types in admin to point to frontend
 */
add_filter('post_type_link', function($permalink, $post) {
    if (is_admin() && !wp_doing_ajax()) {
        $urls = get_frontend_urls();
        return str_replace(home_url(), $urls['frontend'], $permalink);
    }
    return $permalink;
}, 10, 2);

/**
 * Add preview notice in WordPress admin (optional enhancement)
 */
add_action('admin_notices', function() {
    global $post;
    
    if (isset($post) && get_current_screen()->base === 'post') {
        $urls = get_frontend_urls();
        $frontend_url = $urls['frontend'];
        
        echo '<div class="notice notice-info is-dismissible">';
        echo '<p><strong>SvelteKit Integration:</strong> ';
        echo 'Preview links will open in your frontend at <code>' . esc_html($frontend_url) . '</code></p>';
        echo '</div>';
    }
});

/**
 * Modify the "View Post" link in admin to point to frontend (optional)
 */
add_filter('post_link', function($permalink, $post) {
    // Only modify in admin context, not for public links
    if (is_admin() && !wp_doing_ajax()) {
        $urls = get_frontend_urls();
        $frontend_url = $urls['frontend'];
        
        // Replace WordPress domain with frontend domain
        $wp_url = home_url();
        return str_replace($wp_url, $frontend_url, $permalink);
    }
    return $permalink;
}, 10, 2);
