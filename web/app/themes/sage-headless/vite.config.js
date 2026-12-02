import fs from 'node:fs';
import path from 'node:path';
import { defineConfig, loadEnv } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { wordpressPlugin, wordpressThemeJson } from '@roots/vite-plugin';
import { withFontSizeRules } from './resources/font-sizes.js';

// The dev server needs the WordPress URL. Take it from Bedrock's .env (WP_HOME)
// so no site has to edit this file.
if (!process.env.APP_URL) {
  const bedrock = loadEnv('', path.resolve(import.meta.dirname, '../../../..'), '');
  process.env.APP_URL = bedrock.WP_HOME || 'http://example.test';
}

/**
 * Generates public/build/assets/theme.json from:
 *   - theme.json in the theme folder (the editor's fixed settings),
 *   - the design tokens in resources/css/site/theme.css (its @theme block),
 *   - every *.theme.js partial under resources/ (layout widths, site styles).
 *
 * The generator only reads CSS files Vite processes directly, and the tokens
 * file is pulled in by @import, so hand it over ourselves.
 */
function themeJson() {
  const tokens = path.resolve(import.meta.dirname, 'resources/css/site/theme.css');
  const plugin = wordpressThemeJson({ cssFile: tokens });

  return {
    ...plugin,
    buildStart() {
      this.addWatchFile(tokens);
      plugin.transform(fs.readFileSync(tokens, 'utf8'), tokens);
    },
  };
}

/**
 * Appends a `.has-{size}-font-size` rule for every --text-* token in
 * resources/css/site/theme.css to the stylesheets (see resources/font-sizes.js),
 * before Tailwind compiles them. The frontend build does the same, so a size an
 * editor picks is drawn from one definition on both sides.
 */
function fontSizes() {
  const tokens = path.resolve(import.meta.dirname, 'resources/css/site/theme.css');
  const stylesheets = ['resources/css/editor.css', 'resources/css/app.css'].map((file) =>
    path.resolve(import.meta.dirname, file),
  );

  return {
    name: 'site-font-sizes',
    enforce: 'pre',
    transform(code, id) {
      if (!stylesheets.includes(path.normalize(id.split('?')[0]))) return null;
      this.addWatchFile(tokens);
      return { code: withFontSizeRules(code, fs.readFileSync(tokens, 'utf8')), map: null };
    },
  };
}

export default defineConfig({
  base: `/app/themes/${path.basename(import.meta.dirname)}/public/build/`,
  plugins: [
    // Before Tailwind, which compiles what this adds.
    fontSizes(),
    tailwindcss(),
    laravel({
      input: [
        'resources/css/app.css',
        'resources/js/app.js',
        'resources/css/editor.css',
        'resources/js/editor.js',
      ],
      refresh: true,
      assets: ['resources/images/**', 'resources/fonts/**'],
    }),

    wordpressPlugin(),

    themeJson(),
  ],
  resolve: {
    alias: {
      '@scripts': '/resources/js',
      '@styles': '/resources/css',
      '@fonts': '/resources/fonts',
      '@images': '/resources/images',
    },
  },
});
