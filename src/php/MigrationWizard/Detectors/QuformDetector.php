<?php
/**
 * QuformDetector class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;
use Quform_Repository;
use TypeError;

/**
 * Detects old CAPTCHA providers selected in active Quform forms.
 */
class QuformDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'quform/quform.php';
	}

	/**
	 * Get the source display name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Quform';
	}

	/**
	 * Check whether Quform is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect provider elements in active form configurations.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( 'quform_options', [] );

		if ( ! is_array( $options ) ) {
			return [];
		}

		$enabled = [];

		if ( ! empty( $options['recaptchaSiteKey'] ) && ! empty( $options['recaptchaSecretKey'] ) ) {
			$enabled[] = 'recaptcha';
		}

		if ( ! empty( $options['turnstileSiteKey'] ) && ! empty( $options['turnstileSecretKey'] ) ) {
			$enabled[] = 'turnstile';
		}

		if ( [] === $enabled ) {
			return [];
		}

		$found = [];

		foreach ( $this->get_active_forms() as $form ) {
			if ( is_array( $form ) ) {
				$this->collect_providers( $form, $enabled, $found );
				if ( count( $found ) === count( $enabled ) ) {
					break;
				}
			}
		}

		$results = [];

		foreach ( array_keys( $found ) as $provider ) {
			$results[] = $this->build_result( $provider, 'quform_form', DetectionResult::CONFIDENCE_MEDIUM );
		}

		return $results;
	}

	/**
	 * Read only active Quform forms from its repository.
	 *
	 * @return iterable
	 */
	protected function get_active_forms(): iterable {
		if ( ! class_exists( Quform_Repository::class ) ) {
			return;
		}

		$repository = new Quform_Repository();
		$args       = [
			'active'  => true,
			'trashed' => false,
			'orderby' => 'id',
			'order'   => 'ASC',
			'limit'   => 10,
			'offset'  => 0,
		];

		do {
			$rows  = (array) $repository->getForms( $args );
			$count = count( $rows );
			if ( $rows ) {
				$ids = array_column( $rows, 'id' );

				try {
					yield from $repository->getFormsById( $ids );
				} catch ( TypeError $exception ) {
					// Quform 2.21 rejects the whole batch for a malformed config. getConfig() returns null for that form.
					foreach ( $ids as $id ) {
						yield $repository->getConfig( $id );
					}
				}
			}
			$args['offset'] += $args['limit'];
		} while ( $count === $args['limit'] );
	}

	/**
	 * Find reCAPTCHA elements and their selected provider in form settings.
	 *
	 * @param array $config  Form or element configuration.
	 * @param array $enabled Providers with configured keys.
	 * @param array $found   Detected providers.
	 *
	 * @return void
	 */
	private function collect_providers( array $config, array $enabled, array &$found ): void {
		if ( 'recaptcha' === ( $config['type'] ?? '' ) ) {
			$provider = $config['provider'] ?? 'recaptcha';

			if ( in_array( $provider, $enabled, true ) ) {
				$found[ $provider ] = true;
			}
		}

		foreach ( $config as $value ) {
			if ( is_array( $value ) ) {
				$this->collect_providers( $value, $enabled, $found );
			}
		}
	}
}
