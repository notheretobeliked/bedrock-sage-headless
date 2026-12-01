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
| `app/Blocks`, `app/Fields`, `app/Options` | ACF Composer classes. Blocks are allowed in the editor automatically. |
| `config/poet.php` | Post types and taxonomies. |
| `resources/views/blocks` | Blade previews for the site's blocks. |
| `resources/css/site/theme.css` | Design tokens: colors, fonts, sizes, content widths. Shared with the frontend. |
| `resources/css/site/fonts.css`, `typography.css` | Web fonts and base text styles. Shared with the frontend. |
| `resources/css/site/editor.css` | Editor-only styles. |
| `resources/js/site/*.js` | Editor scripts. Loaded automatically. |
| `resources/site/site.theme.js` | Additions to theme.json. |

`theme.css`, `fonts.css` and `typography.css` are the same three files as the
frontend's `src/site/` copies. Change them in one place and copy them across.

## theme.json

`theme.json` in this folder holds the editor's fixed settings. The build
generates the real one (`public/build/assets/theme.json`) by adding the colors,
fonts and font sizes from `resources/css/site/theme.css` and the content widths
(`--container-content`, `--container-wide`) from the same file.
