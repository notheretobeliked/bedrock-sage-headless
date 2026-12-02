# Headless theme

The WordPress theme for the headless template: block editor setup, WPGraphQL
fields and preview integration for the SvelteKit frontend. It renders no public
pages; visitors are redirected to the frontend. Built on Sage 11 and Acorn 6.

## Build

```
yarn install
yarn build   # or: yarn dev
```

Needs Node 22.13 or newer. The build (Vite + Tailwind 4) writes to
`public/build/`, which is not committed, so deploys must run it.

## Who owns what

The template owns everything except the paths below. Site-specific work goes in
these, and the template never changes them, so template updates merge cleanly.

| Site-owned path | What goes there |
|---|---|
| `app/site/*.php` | Hooks, filters, GraphQL fields. Loaded automatically. |
| `app/Blocks`, `app/Fields`, `app/Options`, `app/Partials`, `app/Widgets` | ACF Composer classes. Blocks are allowed in the editor automatically. |
| `app/Commands`, `app/Console`, `app/View/Components` | The site's Acorn console commands and Blade components. |
| `composer.json` | The site's own theme packages; the template updates versions. Expect to merge it by hand now and then. |
| `config/poet.php` | Post types and taxonomies. |
| `resources/views/blocks` | Blade previews for the site's blocks. |
| `resources/css/site/theme.css` | Design tokens: colors, fonts, sizes, content widths, default gaps. Shared with the frontend. |
| `resources/css/site/fonts.css`, `typography.css` | Web fonts and base text styles, written against the classes blocks have in the editor (`wp-block-paragraph`, `wp-block-heading`, …), which the frontend's blocks carry too. Shared with the frontend. |
| `resources/css/site/buttons.css` | The button block: its default look, colours and styles. Shared with the frontend, which renders the block with the same markup. |
| `resources/css/site/editor.css` | Editor-only styles. |
| `resources/js/site/*.js` | Editor scripts. Loaded automatically. |
| `resources/site/site.theme.js` | Additions to theme.json. |

`theme.css`, `fonts.css`, `typography.css` and `buttons.css` are the same four
files as the frontend's `src/site/` copies. Change them in one place and copy
them across.

## Post titles

The frontend draws a post's title where its content has a post title block
(`core/post-title`), so `app/post-title.php` makes sure posts have one:

- Every public post type with the block editor, except pages, starts new posts with the block, locked
  against removal (it can be moved and styled). Post types a site registers,
  through Poet or otherwise, are covered without any code; a block template
  the site set for a post type is kept, with the title block put first.
- `wp headless add-post-titles` adds the block to the top of existing posts
  that lack one. `--dry-run` reports the counts without changing anything,
  `--post-type=post,project` limits it, and running it again changes nothing.
  It writes the content directly: no revision, no new modified date. On staging
  and production it queues a frontend rebuild.

Filter `sage/post_title_block` (from `app/site/`) to change the block for a
post type, or return `false` to leave a post type out of both.

## Font sizes

A block with a font size has the class `has-{size}-font-size`, in the editor and
on the frontend. The build writes the rule for each class from the `--text-*`
tokens in `resources/css/site/theme.css` (`resources/font-sizes.js`, a file
shared byte-identically with the frontend's `src/lib/font-sizes.js`), so both
sides draw a size from one definition. A site makes a size responsive in the
shared `typography.css` by setting `--block-font-size` and
`--block-line-height` on the size's class; the generated rule points
WordPress's own preset property at the result, so that wins over the
`!important` size rule WordPress adds in the editor.

## theme.json

`theme.json` in this folder holds the editor's fixed settings. The build
generates the real one (`public/build/assets/theme.json`) by adding the colors,
fonts and font sizes from `resources/css/site/theme.css` and, through
`resources/layout.theme.js`, two more things from the same file:

- the content widths (`--container-content`, `--container-wide`),
- the default gap of a Columns and a Buttons block (`--columns-gap`,
  `--buttons-gap`), written as each block's `blockGap`. "Block spacing" is
  switched on for those two blocks only, so an editor can override the default.
  WordPress draws a block-level `blockGap` only when block spacing is on for the
  whole theme, which this theme leaves off (it would space every block with top
  margins), so the gap an editor sees comes from the same token through
  `resources/css/editor-base.css`.
