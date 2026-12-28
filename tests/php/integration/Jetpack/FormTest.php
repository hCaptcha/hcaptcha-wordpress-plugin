<?php
/**
 * FormTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Jetpack;

use HCaptcha\Jetpack\Form;

/**
 * Class FormTest.
 *
 * @group jetpack
 */
class FormTest extends JetpackTestCase {

	/**
	 * Test hCaptcha in a form rendered by the live Jetpack plugin.
	 *
	 * @return void
	 */
	public function test_live_jetpack_form_is_protected(): void {
		$subject = new Form();
		$html    = do_shortcode(
			'[contact-form id="13"][contact-field label="Name" type="name" required="1"/][contact-field label="Email" type="email" required="1"/][/contact-form]'
		);

		$hcaptcha_position = strpos( $html, 'grunion-field-hcaptcha-wrap' );
		$submit_position   = strpos( $html, "<button type='submit'" );

		self::assertNotFalse( $hcaptcha_position );
		self::assertNotFalse( $submit_position );
		self::assertSame( 10, has_filter( 'jetpack_contact_form_html', [ $subject, 'add_hcaptcha' ] ) );
		self::assertLessThan( $submit_position, $hcaptcha_position );
		self::assertStringContainsString( "class='contact-form commentsblock jetpack-contact-form__form", $html );
		self::assertStringContainsString( 'name="hcaptcha_jetpack_nonce"', $html );
		self::assertStringContainsString( "name='contact-form-hash'", $html );
		self::assertStringContainsString( "data-wp-interactive='jetpack/form'", $html );
		self::assertSame( 1, substr_count( $html, 'data-wp-init---hcaptcha="hcaptcha::callbacks.init"' ) );
	}

	/**
	 * Test add_captcha().
	 *
	 * @param string $content  Form content.
	 * @param string $expected Expected content.
	 *
	 * @dataProvider dp_test_add_captcha
	 * @noinspection UnnecessaryCastingInspection
	 */
	public function test_add_captcha( string $content, string $expected ): void {
		$this->open_page_with_references();

		$hash         = 'some hash';
		$args         = [
			'action' => 'hcaptcha_jetpack',
			'name'   => 'hcaptcha_jetpack_nonce',
			'id'     => [
				'source'  => [ 'jetpack/jetpack.php' ],
				'form_id' => 'contact_' . $hash,
			],
		];
		$replacements = [
			'{{hcaptcha}}'         => $this->get_hcap_form( $args ),
			'{{compact_hcaptcha}}' => $this->get_hcap_form(
				array_merge( $args, [ 'size' => 'compact' ] )
			),
			'{{wrong_hcaptcha}}'   => $this->get_hcap_form(
				[
					'action' => 'hcaptcha_action',
					'name'   => 'hcaptcha_nonce',
					'id'     => [
						'source'  => [],
						'form_id' => 0,
					],
					'size'   => 'compact',
				]
			),
		];
		$content      = strtr( $content, $replacements );
		$expected     = strtr( $expected, $replacements );
		$subject      = new Form();
		$expected     = (string) preg_replace_callback(
			'/(id="hcaptcha_jetpack_nonce" name="hcaptcha_jetpack_nonce" value=")[^"]+/',
			static function ( array $matches ): string {
				return $matches[1] . wp_create_nonce( 'hcaptcha_jetpack' );
			},
			$expected
		);

		self::assertSame( $expected, $subject->add_hcaptcha( $content ) );
	}

	/**
	 * Widget markup can contain other contact forms alongside Jetpack.
	 */
	public function test_unrelated_widget_forms(): void {
		$other   = "<form class='contact-form-custom'><button type='submit'>Send</button></form>";
		$classic = "<form class='contact-form commentsblock'><button type='submit'>Send</button><input name='contact-form-hash' value='hash'></form>";
		$subject = new Form();

		self::assertSame( $other . $other, $subject->add_hcaptcha( $other . $other ) );
		self::assertSame( $other . $subject->add_hcaptcha( $classic ), $subject->add_hcaptcha( $other . $classic ) );
	}

	/**
	 * A form with many fields must keep its markup and get hCaptcha.
	 *
	 * @param string $start Form start.
	 * @param string $end   Form end, starting with the button.
	 *
	 * @dataProvider dp_test_large_form
	 */
	public function test_large_form( string $start, string $end ): void {
		$fields = str_repeat( "<option value='some country'>Some country</option>\n", 5000 );
		$other  = '<form class="search-form"><button type="submit">Search</button></form>';
		$actual = ( new Form() )->add_hcaptcha( $start . $fields . $end . $other );

		self::assertStringStartsWith( $start . $fields . '<div class="grunion-field-hcaptcha-wrap grunion-field-wrap">', $actual );
		self::assertStringEndsWith( '</div>' . $end . $other, $actual );
	}

	/**
	 * Data provider for test_large_form().
	 *
	 * @return array
	 */
	public function dp_test_large_form(): array {
		$hash_input = "<input name='contact-form-hash' value='some hash'></form>";

		return [
			'classic' => [ "<form class='contact-form commentsblock'>", "<button type='submit'>Send</button>" . $hash_input ],
			'block'   => [ '<form class="wp-block-jetpack-contact-form">', '<div class="wp-block-button"><button type="submit">Send</button></div>' . $hash_input ],
		];
	}

	/**
	 * A form that cannot be processed must stay on the page.
	 */
	public function test_form_is_kept_on_pcre_error(): void {
		$content = "<form class='contact-form'><button type='submit'>Send</button><input name='contact-form-hash' value='some hash'></form>";
		$subject = new Form();
		$limit   = ini_set( 'pcre.backtrack_limit', '1' ); // phpcs:ignore WordPress.PHP.IniSet.Risky

		try {
			$actual = $subject->add_hcaptcha( $content );
		} finally {
			ini_set( 'pcre.backtrack_limit', $limit ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		}

		self::assertSame( $content, $actual );
	}

	/**
	 * Test add_captcha() with built-in form interaction.
	 *
	 * @return void
	 */
	public function test_add_captcha_with_form_interaction(): void {
		$subject = new Form();
		$content = '<form class="wp-block-jetpack-contact-form" <div class="wp-block-jetpack-button wp-block-button" <button type="submit">Contact Us</button></form>';

		add_filter( 'hcap_delay_api_event', '__return_true' );

		try {
			$actual = $subject->add_hcaptcha( $content );
		} finally {
			remove_filter( 'hcap_delay_api_event', '__return_true' );
		}

		self::assertStringContainsString( 'class="h-captcha hcaptcha-api-delayed"', $actual );
	}

	/**
	 * Data provider for test_add_captcha().
	 *
	 * @return array
	 * @noinspection HtmlUnknownAttribute
	 */
	public function dp_test_add_captcha(): array {
		$hash             = 'some hash';
		$hash_input       = "<input name='contact-form-hash' value='$hash'>";
		$hcaptcha         = '{{hcaptcha}}';
		$compact_hcaptcha = '{{compact_hcaptcha}}';
		$wrong_hcaptcha   = '{{wrong_hcaptcha}}';

		return [
			'Empty contact form'                           => [ '', '' ],
			'Classic contact form'                         => [
				'<form class=\'contact-form\' <button type=\'submit\'>Contact Us</button>' . $hash_input . '</form>',
				'<form class=\'contact-form\' <div class="grunion-field-hcaptcha-wrap grunion-field-wrap">' . $hcaptcha . '</div><button type=\'submit\'>Contact Us</button>' . $hash_input . '</form>',
			],
			'Classic contact form with hcaptcha shortcode' => [
				'<form class=\'contact-form\' <div class=\'manual\'>[hcaptcha size="compact"]</div><button type=\'submit\'>Contact Us</button>' . $hash_input . '</form>',
				'<form class=\'contact-form\' <div class=\'manual\'><div class="grunion-field-hcaptcha-wrap grunion-field-wrap">' . $compact_hcaptcha . '</div></div><button type=\'submit\'>Contact Us</button>' . $hash_input . '</form>',
			],
			'Classic contact form with hcaptcha markup'    => [
				'<form class=\'contact-form\' <div class=\'manual\'>' . $wrong_hcaptcha . '</div><button type=\'submit\'>Contact Us</button>' . $hash_input . '</form>',
				'<form class=\'contact-form\' <div class=\'manual\'><div class="grunion-field-hcaptcha-wrap grunion-field-wrap">' . $compact_hcaptcha . '</div></div><button type=\'submit\'>Contact Us</button>' . $hash_input . '</form>',
			],
			'Block contact form'                           => [
				'<form class="wp-block-jetpack-contact-form" <div class="wp-block-jetpack-button wp-block-button" <button type="submit">Contact Us</button>' . $hash_input . '</form>',
				'<form class="wp-block-jetpack-contact-form" <div class="grunion-field-hcaptcha-wrap grunion-field-wrap">' . $hcaptcha . '</div><div class="wp-block-jetpack-button wp-block-button" <button type="submit">Contact Us</button>' . $hash_input . '</form>',
			],
			'Block contact form with core button'          => [
				'<form class="wp-block-jetpack-contact-form" <div class="wp-block-button" <button class="wp-block-button__link wp-element-button" type="submit">Contact Us</button>' . $hash_input . '</form>',
				'<form class="wp-block-jetpack-contact-form" <div class="grunion-field-hcaptcha-wrap grunion-field-wrap">' . $hcaptcha . '</div><div class="wp-block-button" <button class="wp-block-button__link wp-element-button" type="submit">Contact Us</button>' . $hash_input . '</form>',
			],
			'Block contact form with submit button classes' => [
				'<form class="wp-block-jetpack-contact-form" <div class="wp-block-button form-button-submit is-submit" <button type="submit" class="wp-block-button__link wp-element-button">Contact Us</button>' . $hash_input . '</form>',
				'<form class="wp-block-jetpack-contact-form" <div class="grunion-field-hcaptcha-wrap grunion-field-wrap">' . $hcaptcha . '</div><div class="wp-block-button form-button-submit is-submit" <button type="submit" class="wp-block-button__link wp-element-button">Contact Us</button>' . $hash_input . '</form>',
			],
			'Block contact form with hcaptcha shortcode'   => [
				'<form class="wp-block-jetpack-contact-form" <div class="manual">[hcaptcha]</div><div class="wp-block-button" <button type="submit">Contact Us</button>' . $hash_input . '</form>',
				'<form class="wp-block-jetpack-contact-form" <div class="manual"><div class="grunion-field-hcaptcha-wrap grunion-field-wrap">' . $hcaptcha . '</div></div><div class="wp-block-button" <button type="submit">Contact Us</button>' . $hash_input . '</form>',
			],
			'Block contact form with hcaptcha markup'      => [
				'<form class="wp-block-jetpack-contact-form" <div class="wp-block-button" <button type="submit">Contact Us</button></div><div class="manual">' . $wrong_hcaptcha . '</div>' . $hash_input . '</form>',
				'<form class="wp-block-jetpack-contact-form" <div class="wp-block-button" <button type="submit">Contact Us</button></div><div class="manual"><div class="grunion-field-hcaptcha-wrap grunion-field-wrap">' . $compact_hcaptcha . '</div></div>' . $hash_input . '</form>',
			],
			'Block contact form and search form'           => [
				'<form class="wp-block-jetpack-contact-form" <div class="wp-block-jetpack-button wp-block-button" <button type="submit">Contact Us</button>' . $hash_input . '</form>' .
				'<form class="search-form" <input type="submit" class="search-submit" value="Search"></form>',
				'<form class="wp-block-jetpack-contact-form" <div class="grunion-field-hcaptcha-wrap grunion-field-wrap">' . $hcaptcha . '</div><div class="wp-block-jetpack-button wp-block-button" <button type="submit">Contact Us</button>' . $hash_input . '</form>' .
				'<form class="search-form" <input type="submit" class="search-submit" value="Search"></form>',
			],
		];
	}
}
