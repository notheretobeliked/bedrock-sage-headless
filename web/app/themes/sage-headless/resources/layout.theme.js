/**
 * Editor layout widths, read from the site's design tokens so they are defined
 * once: --container-content and --container-wide in resources/css/site/theme.css.
 * The frontend caps content at the same two values from the same file.
 */
import fs from 'node:fs';

const tokens = fs.readFileSync(new URL('./css/site/theme.css', import.meta.url), 'utf8');
const token = (name, fallback) =>
  tokens.match(new RegExp(`--${name}:\\s*([^;]+);`))?.[1].trim() ?? fallback;

export default {
  // `styles` must be present (even empty) for the generator to merge `settings`.
  styles: {},
  settings: {
    layout: {
      contentSize: token('container-content', '768px'),
      wideSize: token('container-wide', '1100px'),
    },
  },
};
