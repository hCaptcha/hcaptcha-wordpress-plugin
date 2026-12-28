<?php
/**
 * Brizy detector integration tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\MigrationWizard;

use HCaptcha\MigrationWizard\Detectors\BrizyDetector;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Test the placement of forms stored in compiled Brizy sections.
 *
 * @group migration-wizard
 */
class BrizyDetectorTest extends HCaptchaWPTestCase {
	private const FORM = '<form class="brz-form"></form>';
	private const LINK = '{{ brizy_dc_global_block uid="contact" }}';

	/**
	 * Register the non-searchable document types used by Brizy.
	 */
	public function setUp(): void {
		parent::setUp();

		foreach ( [ 'brizy-global-block', 'editor-popup', 'brizy-saved-block' ] as $type ) {
			register_post_type( $type, [ 'exclude_from_search' => true ] );
		}
	}

	/**
	 * Remove the test post types.
	 */
	public function tearDown(): void {
		foreach ( [ 'brizy-global-block', 'editor-popup', 'brizy-saved-block' ] as $type ) {
			unregister_post_type( $type );
		}

		parent::tearDown();
	}

	/**
	 * Create a document with Brizy's placeholder content and compiled HTML.
	 *
	 * @param string $type   Post type.
	 * @param string $html   Section HTML.
	 * @param string $uid    Brizy document ID.
	 * @param string $status Post status.
	 *
	 * @return int
	 */
	private function document( string $type, string $html, string $uid = '', string $status = 'publish' ): int {
		$id = self::factory()->post->create(
			[
				'post_type'    => $type,
				'post_status'  => $status,
				'post_content' => '<div class="brz-root__container"></div>',
			]
		);

		$sections = [ 'blocks' => [ [ 'html' => $html ] ] ];
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Brizy stores compiled JSON as base64.
		update_post_meta( $id, 'brizy-compiled-sections', base64_encode( wp_json_encode( $sections ) ) );
		update_post_meta( $id, 'brizy_post_uid', $uid );

		return $id;
	}

	/**
	 * Scan with an existing reCAPTCHA account.
	 *
	 * @return string[]
	 */
	private function scan(): array {
		$detector = new class() extends BrizyDetector {
			/** Simulate a configured Brizy service account. */
			protected function has_recaptcha_account(): bool {
				return true;
			}
		};

		return array_map(
			static function ( $result ) {
				return $result->get_surface();
			},
			$detector->detect()
		);
	}

	/** Match the exact UID on a published page, even when multiple pages use the same block. */
	public function test_global_block_requires_a_live_reference(): void {
		$this->document( 'brizy-global-block', self::FORM, 'contact' );
		$this->document( 'page', '{{ brizy_dc_global_block uid="contact-other" }}' );
		$this->document( 'page', self::LINK, '', 'draft' );
		$this->document( 'brizy-saved-block', self::LINK );
		self::assertSame( [], $this->scan() );

		$this->document( 'page', self::LINK );
		$this->document( 'page', self::LINK );
		self::assertSame( [ 'brizy_form' ], $this->scan() );
	}

	/** Exclusion rules do not place a block. Older Brizy sites use a different meta key. */
	public function test_block_display_rules(): void {
		$id = $this->document( 'brizy-global-block', self::FORM, 'contact' );
		update_post_meta( $id, 'brizy-template-rules', [ [ 'type' => 1 ] ] );
		self::assertSame( [ 'brizy_form' ], $this->scan() );

		update_post_meta( $id, 'brizy-rules', [ [ 'type' => 2 ] ] );
		self::assertSame( [], $this->scan() );

		update_post_meta( $id, 'brizy-rules', [ [ 'type' => '1' ] ] );
		self::assertSame( [ 'brizy_form' ], $this->scan() );
	}

	/** Only follow nested references from live documents, even when blocks form a cycle. */
	public function test_nested_blocks(): void {
		$this->document( 'brizy-global-block', self::FORM, 'contact' );
		$this->document( 'brizy-global-block', '{{ brizy_dc_global_block uid="inner" }}', 'outer' );
		$this->document( 'brizy-global-block', '{{ brizy_dc_global_block uid="outer" }}' . self::LINK, 'inner' );
		self::assertSame( [], $this->scan() );

		$this->document( 'page', "{{ brizy_dc_global_block uid='outer' }}" );
		self::assertSame( [ 'brizy_form' ], $this->scan() );
	}

	/** A published popup can also embed a global block. */
	public function test_popup_reference(): void {
		$this->document( 'editor-popup', self::LINK );
		$this->document( 'brizy-global-block', self::FORM, 'contact', 'draft' );
		self::assertSame( [], $this->scan() );

		$this->document( 'brizy-global-block', self::FORM, 'contact' );
		self::assertSame( [ 'brizy_form' ], $this->scan() );
	}
}
