<?php
/**
 * Global Codeception bootstrap file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests;

use Codeception\Suite;
use lucatume\WPBrowser\Utils\Packer;
use ReflectionClass;

$hcaptcha_path = dirname( __DIR__, 2 );

require_once $hcaptcha_path . '/vendor/autoload.php';

if ( PHP_VERSION_ID >= 80500 ) {
	// These dependencies can emit deprecations before Codeception installs its suite error handler.
	$dependency_deprecations = [
		( new ReflectionClass( Suite::class ) )->getFileName() => [ 'Function spl_object_hash() is deprecated' ],
	];

	if ( class_exists( Packer::class ) ) {
		$dependency_deprecations[ ( new ReflectionClass( Packer::class ) )->getFileName() ] = [
			'Function spl_object_hash() is deprecated',
			'Method ReflectionProperty::setAccessible() is deprecated',
		];
	}

	$previous_error_handler = null;
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- This filter runs in the test bootstrap.
	$previous_error_handler = set_error_handler(
		static function (
			int $severity,
			string $message,
			string $file,
			int $line
		) use (
			$dependency_deprecations,
			&$previous_error_handler
		): bool {
			if ( E_DEPRECATED === $severity ) {
				foreach ( $dependency_deprecations[ $file ] ?? [] as $deprecation ) {
					if ( 0 === strpos( $message, $deprecation ) ) {
						return true;
					}
				}
			}

			return null !== $previous_error_handler &&
				false !== $previous_error_handler( $severity, $message, $file, $line );
		}
	);
}

require_once $hcaptcha_path . '/.codeception/_support/FunctionMockerExtension.php';

// WooCommerce creates the same placeholder in each process. WPBrowser deletes its files after the test.
$test_uploads = getenv( 'HCAPTCHA_TEST_UPLOADS' );
if ( $test_uploads ) {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Register before WPLoader boots WordPress.
	$GLOBALS['wp_filter']['upload_dir'][10][] = [
		'accepted_args' => 1,
		'function'      => static function ( array $uploads ) use ( $test_uploads ): array {
			$uploads['basedir'] = $test_uploads;
			$uploads['path']    = $test_uploads . $uploads['subdir'];

			return $uploads;
		},
	];
}

// WordPress's test bootstrap removes core ability categories, which active themes may need.
// This global bootstrap runs before WPLoader, while the suite bootstraps run after WordPress.
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Register the hook before WordPress loads its hook API.
$GLOBALS['wp_filter']['after_setup_theme'][0][] = [
	'accepted_args' => 0,
	'function'      => static function (): void {
		remove_action( 'wp_abilities_api_categories_init', '_unhook_core_ability_categories_registration', 1 );
	},
];
