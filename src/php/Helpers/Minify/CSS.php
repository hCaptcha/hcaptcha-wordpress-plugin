<?php
/**
 * CSS class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Helpers\Minify;

use HCaptcha\Vendors\MatthiasMullie\Minify\CSS as MinifyCSS;

/**
 * Class CSS.
 */
class CSS extends MinifyCSS {

	/**
	 * Treat all plugin input as inline code and disable local imports.
	 *
	 * @param string $path A path.
	 *
	 * @return bool
	 * @noinspection PhpMissingReturnTypeInspection
	 * @noinspection ReturnTypeCanBeDeclaredInspection
	 * @noinspection PhpMissingParamTypeInspection
	 */
	protected function canImportFile( $path ) {
		return false;
	}
}
