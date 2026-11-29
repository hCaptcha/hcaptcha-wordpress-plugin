const globals = require( 'globals' );
const wordpress = require( '@wordpress/eslint-plugin' );
const reactAndJsxConfigs = new Set( [
	...wordpress.configs.react,
	...wordpress.configs[ 'jsx-a11y' ],
] );

module.exports = [
	{
		ignores: [ 'assets/js/apps/*.js', 'assets/js/*.min.js' ],
	},
	{
		languageOptions: {
			ecmaVersion: 2022,
			sourceType: 'module',
			globals: {
				...globals.browser,
				...globals.jest,
			},
		},
	},
	...wordpress.configs[ 'recommended-with-formatting' ].filter(
		( config ) => ! reactAndJsxConfigs.has( config ),
	),
];
