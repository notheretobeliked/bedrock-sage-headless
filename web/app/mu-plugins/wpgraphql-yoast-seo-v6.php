<?php

/**
 * Plugin Name: WPGraphQL Yoast SEO v6 folder move
 * Description: Keeps "Add WPGraphQL SEO" active across its v6 rename.
 *
 * ashhitch/wp-graphql-yoast-seo v6 installs to plugins/add-wpgraphql-seo/ instead
 * of plugins/wp-graphql-yoast-seo/, so WordPress drops it from the active list and
 * the `seo` field disappears from the GraphQL schema, which breaks frontend builds.
 * Must-use plugins load before regular ones, so swapping the entry here takes
 * effect on the same request. Safe to delete once every site has run it.
 */

$old = 'wp-graphql-yoast-seo/wp-graphql-yoast-seo.php';
$new = 'add-wpgraphql-seo/wp-graphql-yoast-seo.php';

$active = (array) get_option('active_plugins', []);
$index = array_search($old, $active, true);

if ($index !== false && file_exists(WP_PLUGIN_DIR . '/' . $new)) {
    $active[$index] = $new;
    update_option('active_plugins', array_values(array_unique($active)));
}
