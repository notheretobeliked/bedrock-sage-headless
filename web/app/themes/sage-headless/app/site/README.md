# Site code

Every `.php` file in this folder is loaded automatically (alphabetical order)
after the template's own files. The template never changes this folder, so
nothing here conflicts with a template update.

Put here whatever is specific to this site:

- hooks and filters
- custom GraphQL fields (`register_graphql_field`)
- changes to template behaviour through its filters:
  - `sage/allowed_block_types` – add or remove editor blocks (ACF blocks in
    `app/Blocks` are allowed automatically)
  - `sage/frontend_rebuild_post_types` – which post types trigger a frontend rebuild
  - `sage/post_title_block` – the post title block new posts start with, per
    post type; return `false` to leave a post type without one

Classes (ACF Composer blocks, fields, options) still go in `app/Blocks`,
`app/Fields` and `app/Options`; post types and taxonomies in `config/poet.php`.
Files here share the `App` namespace if you declare it.
