/**
 * TEMPLATE-OWNED, and shared: this file is byte-identical in the frontend
 * (src/lib/font-sizes.js) and the backend theme (resources/font-sizes.js).
 * Change one and copy it to the other.
 *
 * The font sizes an editor can pick, as CSS. WordPress marks a block that has a
 * size with a `has-{slug}-font-size` class; the frontend's blocks carry the same
 * class. This turns every `--text-*` token of the site's theme.css into the
 * rule for its class, so the site and the editor draw a size from one
 * definition and no site writes the rules by hand. Each build (vite.config)
 * appends the result to its stylesheet.
 */

/** Sub-tokens of a size (`--text-lg--line-height`), and Tailwind's text shadows. */
const NOT_A_SIZE = ['line-height', 'letter-spacing', 'font-weight', 'shadow']

/**
 * A size's slug as WordPress writes it into class names and custom properties:
 * kebab case, with letters and digits apart (`2xl` is `2-xl`, `h1` is `h-1`).
 *
 * @param {string} slug
 * @returns {string}
 */
export function presetSlug(slug) {
	return slug
		.replace(/([a-z])([A-Z])/g, '$1-$2')
		.replace(/([a-zA-Z])(\d)/g, '$1-$2')
		.replace(/(\d)([a-zA-Z])/g, '$1-$2')
		.replace(/[^a-zA-Z0-9]+/g, '-')
		.replace(/^-+|-+$/g, '')
		.toLowerCase()
}

/**
 * The class WordPress gives a block with this font size.
 *
 * @param {string} slug
 * @returns {string}
 */
export function fontSizeClass(slug) {
	return `has-${presetSlug(slug)}-font-size`
}

/**
 * The `--text-*` tokens declared in a theme.css.
 *
 * @param {string} themeCss
 * @returns {{ name: string, lineHeight: boolean, letterSpacing: boolean, fontWeight: boolean }[]}
 */
export function fontSizeTokens(themeCss) {
	const css = themeCss.replace(/\/\*[\s\S]*?\*\//g, '')
	const declared = new Set()
	for (const match of css.matchAll(/(?:^|[;{}])\s*--text-([\w-]+)\s*:/gm)) declared.add(match[1])

	return [...declared]
		.filter((name) => !NOT_A_SIZE.some((part) => name.includes(part)))
		.map((name) => ({
			name,
			lineHeight: declared.has(`${name}--line-height`),
			letterSpacing: declared.has(`${name}--letter-spacing`),
			fontWeight: declared.has(`${name}--font-weight`)
		}))
}

/**
 * The stylesheet: one `.has-{slug}-font-size` rule per size.
 *
 * A rule sets what Tailwind's `text-{size}` utility sets. Two extras make a size
 * adjustable from the shared typography.css, on the site and in the editor alike:
 *
 * - `--block-font-size` and `--block-line-height`, when a rule sets them on the
 *   class (per breakpoint, say), replace the token's values. They don't inherit,
 *   so a size set on a group never leaks into a block inside it. A size whose
 *   token has no `--line-height` leaves the line height alone, as Tailwind does.
 * - The rule points WordPress's own preset property at the result. In the
 *   editor WordPress draws a size with `font-size: var(--wp--preset--font-size--…)
 *   !important`; that declaration now resolves to the same value.
 *
 * The rules are not in a layer. A size an editor chose beats the block's default
 * type (typography.css, utility classes) on the site, and in the editor it beats
 * WordPress's own resets, such as the line height of a button.
 *
 * @param {string} themeCss
 * @returns {string}
 */
export function fontSizeRules(themeCss) {
	const rules = fontSizeTokens(themeCss).map((token) => {
		const slug = presetSlug(token.name)
		const size = `var(--block-font-size, var(--text-${token.name}))`
		const lines = [`--wp--preset--font-size--${slug}: ${size};`, `font-size: ${size};`]
		if (token.lineHeight) {
			lines.push(
				`line-height: var(--tw-leading, var(--block-line-height, var(--text-${token.name}--line-height)));`
			)
		}
		if (token.letterSpacing) {
			lines.push(`letter-spacing: var(--tw-tracking, var(--text-${token.name}--letter-spacing));`)
		}
		if (token.fontWeight) {
			lines.push(`font-weight: var(--tw-font-weight, var(--text-${token.name}--font-weight));`)
		}
		return `.has-${slug}-font-size {\n${lines.map((line) => `\t${line}`).join('\n')}\n}`
	})

	if (!rules.length) return ''

	return [
		'@property --block-font-size {\n\tsyntax: "*";\n\tinherits: false;\n}',
		'@property --block-line-height {\n\tsyntax: "*";\n\tinherits: false;\n}',
		...rules
	].join('\n')
}

/**
 * A stylesheet with the rules appended. Used by the Vite plugin in each build.
 *
 * @param {string} stylesheet
 * @param {string} themeCss
 * @returns {string}
 */
export function withFontSizeRules(stylesheet, themeCss) {
	const rules = fontSizeRules(themeCss)
	return rules
		? `${stylesheet}\n\n/* Generated from the --text-* tokens. */\n${rules}\n`
		: stylesheet
}
