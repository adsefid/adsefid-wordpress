const defaultConfig = require('@wordpress/scripts/config/webpack.config');
const DependencyExtractionWebpackPlugin = require('@wordpress/dependency-extraction-webpack-plugin');

module.exports = {
	...defaultConfig,
	entry: {
		index: './assets/src/index.tsx',
		otp: './assets/src/otp.ts',
		'order-box': './assets/src/order-box.ts',
	},
	plugins: defaultConfig.plugins.map((plugin) =>
		plugin?.constructor?.name === 'DependencyExtractionWebpackPlugin'
			? new DependencyExtractionWebpackPlugin({
					// Bundle @wordpress/theme because it does not exist in WordPress 6.9 core.
					requestToExternal: (request) =>
						request === '@wordpress/theme' || request.startsWith('@wordpress/theme/') ? false : undefined,
				})
			: plugin,
	),
};
