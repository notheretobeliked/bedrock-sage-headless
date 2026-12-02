/**
 * Editor layout, read from the site's design tokens so each value is defined
 * once, in resources/css/site/theme.css, and the frontend reads the same file:
 *
 *   --container-content, --container-wide   the two content widths
 *   --columns-gap, --buttons-gap            the gap of a Columns or Buttons
 *                                           block an editor gave none
 */
import fs from 'node:fs';

const tokens = fs
  .readFileSync(new URL('./css/site/theme.css', import.meta.url), 'utf8')
  .replace(/\/\*[\s\S]*?\*\//g, '');

const declared = (name) => tokens.match(new RegExp(`--${name}:\\s*([^;]+);`))?.[1].trim();

/** A token's value. One that points at another token (`var(--spacing-4)`) is followed. */
const token = (name, fallback) => {
  let value = declared(name);
  for (let hops = 0; value && hops < 5; hops++) {
    const reference = value.match(/^var\(--([\w-]+)\)$/);
    if (!reference) break;
    value = declared(reference[1]);
  }
  return value ?? fallback;
};

const gaps = {
  'core/columns': token('columns-gap', '1rem'),
  'core/buttons': token('buttons-gap', '0.5rem'),
};

export default {
  // `styles` must be present for the generator to merge `settings`.
  styles: {
    // The default gap of each block.
    blocks: Object.fromEntries(
      Object.entries(gaps).map(([block, gap]) => [block, { spacing: { blockGap: gap } }]),
    ),
  },
  settings: {
    layout: {
      contentSize: token('container-content', '768px'),
      wideSize: token('container-wide', '1100px'),
    },
    // Offer "Block spacing" on these two blocks, so an editor can override the
    // default with Gutenberg's own control. Not enabled globally: that would
    // make WordPress space every block in the editor with top margins, and the
    // site spaces blocks with bottom margins (site/typography.css).
    blocks: Object.fromEntries(
      Object.keys(gaps).map((block) => [block, { spacing: { blockGap: true } }]),
    ),
  },
};
