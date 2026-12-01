import fs from 'node:fs';
import path from 'node:path';
import { defineConfig, loadEnv } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { wordpressPlugin, wordpressThemeJson } from '@roots/vite-plugin';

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

export default defineConfig({
  base: `/app/themes/${path.basename(import.meta.dirname)}/public/build/`,
  plugins: [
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
