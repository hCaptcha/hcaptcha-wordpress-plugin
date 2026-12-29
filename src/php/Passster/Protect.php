<?php
/**
 * The 'Protect' class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Passster;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Class Protect
 */
class Protect {

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-passster';

	/**
	 * Verify action.
	 */
	private const ACTION = 'hcaptcha_passster';

	/**
	 * Verify nonce.
	 */
	private const NONCE = 'hcaptcha_passster_nonce';

	/** Verified requests awaiting the native unlock result, keyed by request identity.
	 *
	 * @var array
	 */
	private array $pending = [];

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_filter( 'do_shortcode_tag', [ $this, 'do_shortcode_tag' ], 10, 4 );
		add_filter( 'render_block_passster/content-lock', [ $this, 'add_widget' ] );
		add_action( 'wp_ajax_validate_input', [ $this, 'verify' ], 9 );
		add_action( 'wp_ajax_nopriv_validate_input', [ $this, 'verify' ], 9 );
		add_filter( 'rest_pre_dispatch', [ $this, 'verify_rest' ], 9, 3 );
		add_filter( 'rest_request_after_callbacks', [ $this, 'after_unlock' ], 10, 3 );
		add_action( 'wp_footer', [ $this, 'print_link_widget' ] );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Verify a modern Passster REST unlock request.
	 *
	 * @param mixed           $result  Response to replace the requested version with.
	 * @param mixed           $server  Server instance.
	 * @param WP_REST_Request $request Request used to generate the response.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify_rest( $result, $server, WP_REST_Request $request ) {
		if (
			null !== $result ||
			'POST' !== $request->get_method() ||
			1 !== preg_match( '@^/passster/v1/(unlock|hash)$@i', $request->get_route(), $matches )
		) {
			return $result;
		}

		$post_data = $request->get_params();
		$post_id   = $this->get_numeric_id( $post_data, 'post_id' );

		if ( 'hash' === strtolower( $matches[1] ) ) {
			$grant = $post_data['hcaptcha_grant'] ?? '';

			if ( is_string( $grant ) && $post_id && UnlockGrant::redeem( $grant, [ $post_id ] ) ) {
				return null;
			}

			return $this->verify_link( $post_data, $post_id );
		}

		$expected_id   = $this->get_id( $this->get_unlock_area( $post_data ), $post_id );
		$error_message = API::verify_post_data(
			self::NONCE,
			self::ACTION,
			$post_data,
			$expected_id,
			$this->get_entry( $post_data )
		);

		if ( null !== $error_message ) {
			return $this->error_response( $error_message );
		}

		$siteverify = API::get_siteverify_response();
		if ( $post_id && true === ( $siteverify['success'] ?? false ) ) {
			$this->pending[ spl_object_id( $request ) ] = [ $request, $post_id, $siteverify ];
		}

		return null;
	}

	/**
	 * Verify the request of an unlock link, which Passster sends without its form.
	 *
	 * @param array $post_data REST parameters.
	 * @param int   $post_id   Post ID.
	 *
	 * @return WP_REST_Response|null
	 */
	private function verify_link( array $post_data, int $post_id ): ?WP_REST_Response {
		// The visitor fills out nothing, so a link is always too fast.
		$settings = hcaptcha()->settings();
		$timing   = $settings->get( 'set_min_submit_time' );
		$settings->set( 'set_min_submit_time', [ '' ] );

		try {
			$error_message = API::verify_post_data(
				self::NONCE,
				self::ACTION,
				$post_data,
				$this->get_id( 0, $post_id ),
				$this->get_entry( $post_data )
			);
		} finally {
			$settings->set( 'set_min_submit_time', $timing );
		}

		return null === $error_message ? null : $this->error_response( $error_message );
	}

	/**
	 * Authorize a follow-up only after Passster also accepted this unlock.
	 *
	 * @param mixed           $response Native callback result.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  REST request.
	 *
	 * @return mixed
	 */
	public function after_unlock( $response, $handler, WP_REST_Request $request ) {
		$key = spl_object_id( $request );

		if ( ! isset( $this->pending[ $key ] ) ) {
			return $response;
		}

		[ , $post_id, $siteverify ] = $this->pending[ $key ];
		unset( $this->pending[ $key ] );

		if ( $response instanceof WP_REST_Response && 200 === $response->get_status() && true === ( $response->get_data()['success'] ?? false ) ) {
			$grant = wp_generate_password( 48, false );
			if ( UnlockGrant::issue( $grant, [ $post_id ], $siteverify ) ) {
				$response->header( 'X-HCaptcha-Grant', $grant );
			}
		}

		return $response;
	}

	/**
	 * Return a failure in Passster's native format.
	 *
	 * @param string $error_message Verification error.
	 *
	 * @return WP_REST_Response
	 */
	private function error_response( string $error_message ): WP_REST_Response {
		return new WP_REST_Response(
			[
				'success' => false,
				'error'   => $error_message,
			]
		);
	}

	/**
	 * Filters the output created by a shortcode callback.
	 *
	 * @param string|mixed $output Shortcode output.
	 * @param string       $tag    Shortcode name.
	 * @param array|string $attr   Shortcode attribute array or empty string.
	 * @param array        $m      Regular expression match array.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function do_shortcode_tag( $output, string $tag, $attr, array $m ) {
		if ( ! in_array( $tag, [ 'passster', 'content_protector' ], true ) ) {
			return $output;
		}

		return $this->add_widget( $output );
	}

	/**
	 * Add a widget to a Passster shortcode or protected content block.
	 *
	 * @param string|mixed $output Form markup.
	 *
	 * @return mixed
	 */
	public function add_widget( $output ) {
		$search = '<button name="submit"';

		if ( ! is_string( $output ) || false === strpos( $output, $search ) || false !== strpos( $output, self::NONCE ) ) {
			return $output;
		}

		$area_id = preg_match( '/\bdata-area="(\d+)"/i', $output, $m ) ? absint( $m[1] ) : 0;
		$post_id = preg_match( '/\bdata-post-id="(\d+)"/i', $output, $m ) ? absint( $m[1] ) : 0;
		$args    = [
			'mandatory' => true,
			'action'    => self::ACTION,
			'name'      => self::NONCE,
			'auto'      => true,
			'id'        => $this->get_id( $area_id, $post_id ?: (int) get_the_ID() ),
		];

		$replace = HCaptcha::form( $args ) . $search;

		$output = str_replace(
			$search,
			$replace,
			(string) $output
		);

		/** This action is documented in src/php/Sendinblue/Sendinblue.php */
		do_action( 'hcap_auto_verify_register', $output );

		return $output;
	}

	/**
	 * Print a widget for an unlock link.
	 *
	 * Passster checks the password of a link by its script. The page can have no form at this time.
	 *
	 * @return void
	 */
	public function print_link_widget(): void {
		$data = (string) wp_scripts()->get_data( 'passster-public', 'data' );

		if ( ! preg_match( '/"link_pass":"[^"]/', $data ) || ! preg_match( '/"post_id":"?(\d+)/', $data, $m ) ) {
			return;
		}

		$args = [
			'mandatory' => true,
			'action'    => self::ACTION,
			'name'      => self::NONCE,
			'id'        => $this->get_id( 0, (int) $m[1] ),
		];

		?>
		<div class="hcaptcha-passster-link" hidden>
			<?php HCaptcha::form_display( $args ); ?>
		</div>
		<?php
	}

	/**
	 * Verify captcha.
	 *
	 * @param string|mixed $input Password input.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify( $input ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The API verifies the nonce below.
		$entry       = $this->get_entry( wp_unslash( $_POST ) );
		$expected_id = $this->get_id(
			$this->get_numeric_id( $_POST, 'area' ),
			$this->get_numeric_id( $_POST, 'post_id' )
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$error_message = API::verify_post( self::NONCE, self::ACTION, $expected_id, $entry );

		if ( null === $error_message ) {
			return;
		}

		echo wp_json_encode( [ 'error' => $error_message ] );
		exit;
	}

	/**
	 * Keep password and unlock input out of the anti-spam entry.
	 *
	 * @param array $submission Native unlock request.
	 *
	 * @return array
	 */
	private function get_entry( array $submission ): array {
		$context = array_intersect_key( $submission, array_flip( [ 'post_id', 'area', 'type' ] ) );

		return [
			'data' => array_replace( [ 'form' => 'protect' ], EntryData::from_array( $context, [] ) ),
		];
	}

	/**
	 * Get a native Passster ID from a submitted field.
	 *
	 * @param array  $submission Submitted data.
	 * @param string $key        Native ID field.
	 *
	 * @return int
	 */
	private function get_numeric_id( array $submission, string $key ): int {
		$value = $submission[ $key ] ?? 0;

		return is_scalar( $value ) ? absint( $value ) : 0;
	}

	/**
	 * Get the widget identity for a Passster area or an inline form on a post.
	 *
	 * @param int $area_id Area ID.
	 * @param int $post_id Post ID.
	 *
	 * @return array
	 */
	private function get_id( int $area_id, int $post_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			// Existing Passster pages sign positive area IDs as strings.
			'form_id' => $area_id > 0 ? (string) $area_id : $post_id,
		];
	}

	/**
	 * Enqueue script.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! hcaptcha()->form_shown ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-passster$min.js",
			[ 'jquery' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Add the type="module" attribute to the script tag.
	 *
	 * @param string|mixed $tag    Script tag.
	 * @param string       $handle Script handle.
	 * @param string       $src    Script source.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_type_module( $tag, string $handle, string $src ): string {
		$tag = (string) $tag;

		if ( static::HANDLE !== $handle ) {
			return $tag;
		}

		return HCaptcha::add_type_module( $tag );
	}

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function print_inline_styles(): void {
		/* language=CSS */
		$css = '
	.passster-form .h-captcha {
		margin-bottom: 5px;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Select an area only when Passster will check its password.
	 *
	 * @param array $post_data REST parameters.
	 *
	 * @return int
	 */
	private function get_unlock_area( array $post_data ): int {
		$area_target = empty( sanitize_text_field( $post_data['block_id'] ?? '' ) ) &&
			'area' === sanitize_text_field( $post_data['protection'] ?? '' );

		return $area_target ? $this->get_numeric_id( $post_data, 'area_id' ) : 0;
	}
}
