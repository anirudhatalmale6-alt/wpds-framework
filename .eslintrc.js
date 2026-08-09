/**
 * ESLint configuration.
 *
 * Extends the WordPress ruleset. The only addition is an override for the E2E specs:
 * their `page.evaluate()` callbacks execute in the BROWSER, so `document`,
 * `getComputedStyle` and friends are legitimately in scope there even though the
 * surrounding file runs under Node.
 */
module.exports = {
	extends: [ 'plugin:@wordpress/eslint-plugin/recommended' ],
	env: {
		browser: true,
	},
	overrides: [
		{
			files: [ 'tests/e2e/**/*.js', 'playwright.config.js' ],
			env: {
				browser: true,
				node: true,
				es2022: true,
			},
			rules: {
				// Playwright specs address the DOM through evaluated callbacks; the
				// no-undef check cannot follow them across the boundary.
				'no-undef': 'off',
			},
		},
		{
			files: [ 'webpack.config.js', '.eslintrc.js' ],
			env: { node: true },
		},
	],
};
