# Site editor scripts

Every `.js` file in this folder is loaded into the block editor automatically
(see `../editor.js`). The template never changes this folder.

- A plain module runs as it is: call `wp.hooks.addFilter`, `wp.plugins.registerPlugin`,
  `wp.blocks.registerBlockStyle` and so on.
- A `*.filter.js` file can instead export `hook`, `name` and `callback`, like
  `../filters/button.filter.js`, and is registered for you.

`@wordpress/*` imports work and are loaded from WordPress, not bundled.
