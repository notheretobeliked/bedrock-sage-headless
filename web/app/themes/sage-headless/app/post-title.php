<?php

/**
 * The post title block.
 *
 * On the frontend a page is exactly its blocks, so a post's title shows where
 * its core/post-title block is, styled and placed by the editor like any other
 * block. To make sure a post has one:
 *
 * - every public post type with the block editor, except pages, gets a default
 *   block template that starts with the block, locked against removal (it can still be moved and
 *   styled). This covers post types a site registers, e.g. through Poet,
 *   without per-site code;
 * - `wp headless add-post-titles` adds the block to existing posts that lack it,
 *   leaving alone posts that already open with a heading of their own.
 *
 * Pages are left alone: a page's title is often not shown at all (a home page,
 * a landing page), so an editor adds the block where it is wanted.
 *
 * To change the block for a post type, or return false to leave a post type
 * out, filter it from app/site/:
 *
 *   add_filter('sage/post_title_block', fn ($block, $post_type) =>
 *       $post_type === 'event' ? false : $block, 10, 2);
 */

namespace App;

/**
 * The post title block for a post type, as a block template entry
 * (`[name, attributes]`), or null when the post type gets none.
 */
function post_title_block(string $post_type): ?array
{
    $type = get_post_type_object($post_type);

    if (! $type || ! $type->public || in_array($post_type, ['page', 'attachment'], true)) {
        return null;
    }

    // No block editor, no blocks: a post type edited through fields alone.
    if (! post_type_supports($post_type, 'editor')) {
        return null;
    }

    $block = apply_filters('sage/post_title_block', [
        'core/post-title',
        [
            'level' => 1,
            // Can be moved and styled, not removed.
            'lock' => ['move' => false, 'remove' => true],
        ],
    ], $post_type);

    return is_array($block) && ! empty($block[0]) ? $block : null;
}

/**
 * Whether a list of block template entries, or of parsed blocks, has a post
 * title block. Titles inside a query loop are other posts' titles, so those
 * don't count.
 */
function has_post_title_block(array $blocks): bool
{
    foreach ($blocks as $block) {
        $name = $block['blockName'] ?? $block[0] ?? null;
        $inner = $block['innerBlocks'] ?? $block[2] ?? [];

        if ($name === 'core/post-title') {
            return true;
        }

        if ($name !== 'core/query' && is_array($inner) && has_post_title_block($inner)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether parsed content opens with a hand-made title: a level 1 or 2 heading
 * as its first block. Content written before the post title block existed
 * often starts this way, and adding the block there would show two titles.
 */
function opens_with_heading(array $blocks): bool
{
    foreach ($blocks as $block) {
        // parse_blocks() yields nameless entries for whitespace between blocks.
        if (empty($block['blockName'])) {
            continue;
        }

        return $block['blockName'] === 'core/heading'
            && in_array((int) ($block['attrs']['level'] ?? 2), [1, 2], true);
    }

    return false;
}

/**
 * Start each post type's default block template with the post title block.
 *
 * Runs once every post type is registered, whoever registered it. A template a
 * site set itself is kept, with the block put first unless it already has one.
 */
add_action('wp_loaded', function () {
    foreach (get_post_types([], 'objects') as $type) {
        $block = post_title_block($type->name);
        $template = is_array($type->template) ? $type->template : [];

        if ($block && ! has_post_title_block($template)) {
            $type->template = [$block, ...$template];
        }
    }
});

/**
 * Adds the post title block to the top of existing posts that lack one.
 *
 * Writes the content directly: no revision, no change to the modified date, and
 * no content filters, so nothing else in a post changes.
 *
 * @param  array  $args
 * @param  array  $options
 */
function add_post_titles_command($args, $options): void
{
    global $wpdb;

    $dry_run = ! empty($options['dry-run']);
    $requested = isset($options['post-type'])
        ? array_filter(array_map('trim', explode(',', (string) $options['post-type'])))
        : array_keys(get_post_types(['public' => true]));

    $types = [];
    foreach ($requested as $post_type) {
        if (post_title_block($post_type)) {
            $types[] = $post_type;
        } elseif (isset($options['post-type'])) {
            \WP_CLI::warning("Skipping \"{$post_type}\": not a public post type with the block editor (or it is pages).");
        }
    }

    if (! $types) {
        \WP_CLI::success('No post types to update.');

        return;
    }

    $totals = ['posts' => 0, 'has' => 0, 'heading' => 0, 'added' => 0];
    $rows = [];

    foreach ($types as $post_type) {
        $block = post_title_block($post_type);
        $markup = get_comment_delimited_block_content($block[0], $block[1] ?? [], '');

        $ids = get_posts([
            'post_type' => $post_type,
            'post_status' => ['publish', 'future', 'draft', 'pending', 'private'],
            'posts_per_page' => -1,
            'orderby' => 'ID',
            'order' => 'ASC',
            'fields' => 'ids',
            'suppress_filters' => true,
        ]);

        $row = ['post type' => $post_type, 'posts' => count($ids), 'already have it' => 0, 'opens with a heading' => 0, 'added' => 0];

        foreach ($ids as $id) {
            $content = (string) get_post_field('post_content', $id, 'raw');
            $blocks = parse_blocks($content);

            if (has_post_title_block($blocks)) {
                $row['already have it']++;

                continue;
            }

            if (opens_with_heading($blocks)) {
                $row['opens with a heading']++;

                continue;
            }

            $row['added']++;

            if ($dry_run) {
                continue;
            }

            $wpdb->update(
                $wpdb->posts,
                ['post_content' => $markup.(trim($content) === '' ? '' : "\n\n".$content)],
                ['ID' => $id]
            );
            clean_post_cache($id);
        }

        $rows[] = $row;
        $totals['posts'] += $row['posts'];
        $totals['has'] += $row['already have it'];
        $totals['heading'] += $row['opens with a heading'];
        $totals['added'] += $row['added'];
    }

    if ($dry_run) {
        $rows = array_map(fn ($row) => [
            'post type' => $row['post type'],
            'posts' => $row['posts'],
            'already have it' => $row['already have it'],
            'opens with a heading' => $row['opens with a heading'],
            'would add' => $row['added'],
        ], $rows);
    }

    \WP_CLI\Utils\format_items('table', $rows, array_keys($rows[0]));

    $skipped = "{$totals['has']} already have it, {$totals['heading']} open with a heading of their own and were left alone";

    if ($dry_run) {
        \WP_CLI::success("Dry run: {$totals['added']} of {$totals['posts']} posts would get the title block; {$skipped}. Nothing was changed.");

        return;
    }

    if ($totals['added']) {
        // On staging/production this queues the frontend rebuild; elsewhere it does nothing.
        schedule_frontend_rebuild();
    }

    \WP_CLI::success("Added the title block to {$totals['added']} of {$totals['posts']} posts; {$skipped}.");
}

if (defined('WP_CLI') && WP_CLI) {
    \WP_CLI::add_command('headless add-post-titles', __NAMESPACE__.'\\add_post_titles_command', [
        'shortdesc' => 'Adds the post title block to the top of existing posts that lack one.',
        'longdesc' => implode("\n", [
            'Covers every public post type except pages (the ones whose new posts start',
            'with the block). Safe to run again: posts that have the block are skipped, and',
            'so is a post whose first block is a level 1 or 2 heading, since that heading',
            'is its title already. Drafts, scheduled, pending and private posts are',
            'included; trash is not.',
            '',
            '## EXAMPLES',
            '',
            '    # See what would change',
            '    $ wp headless add-post-titles --dry-run',
            '',
            '    # Add the block everywhere it is missing',
            '    $ wp headless add-post-titles',
            '',
            '    # Only some post types',
            '    $ wp headless add-post-titles --post-type=post,project',
        ]),
        'synopsis' => [
            [
                'type' => 'assoc',
                'name' => 'post-type',
                'description' => 'Comma-separated post types. Default: every public post type except pages.',
                'optional' => true,
            ],
            [
                'type' => 'flag',
                'name' => 'dry-run',
                'description' => 'Report what would change without changing anything.',
                'optional' => true,
            ],
        ],
    ]);
}
