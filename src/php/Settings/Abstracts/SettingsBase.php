<?php
/**
 * SettingsBase class file.
 *
 * @package kagg-settings
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpIllegalPsrClassPathInspection */

namespace KAGG\Settings\Abstracts;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\Settings\SettingsStorage;
use HCaptcha\Settings\SettingsTransfer;

/**
 * Class SettingsBase
 *
 * This is an abstract class to create the settings page in any plugin.
 * It uses WordPress Settings API and general output any type of fields.
 * A similar approach is used in many plugins, including WooCommerce.
 */
abstract class SettingsBase {

	/**
	 * Admin script handle.
	 */
	public const HANDLE = 'settings-base';

	/**
	 * Plugin prefix.
	 */
	public const PREFIX = 'kagg';

	/**
	 * Network-wide option suffix.
	 */
	public const NETWORK_WIDE = '_network_wide';

	/**
	 * Suffix of the submitted flag that removes a saved removable sensitive value.
	 */
	public const REMOVE_SUFFIX = '__remove';

	/**
	 * State updated by the plugin outside the editable fields of a settings tab.
	 */
	protected const MAINTENANCE_KEYS = [];

	/**
	 * Pages mode.
	 */
	public const MODE_PAGES = 'pages';

	/**
	 * Tabs mode.
	 */
	public const MODE_TABS = 'tabs';

	/**
	 * Menu position.
	 *
	 * A number after 58.9 (WPForms),
	 * but before 59 (Separator) and 60 (Appearance) to avoid conflicts with other plugins.
	 */
	private const POSITION = 58.99;

	/**
	 * Network-wide menu position.
	 *
	 * A number before 25 (Settings) to avoid conflicts with other plugins.
	 */
	private const NETWORK_WIDE_POSITION = 24.99;

	/**
	 * Form fields.
	 *
	 * @var array|null
	 */
	protected ?array $form_fields = null;

	/**
	 * Plugin options.
	 *
	 * @var array|null
	 */
	protected ?array $settings = null;

	/**
	 * Tabs of this settings page.
	 *
	 * @var array|null
	 */
	protected ?array $tabs = null;

	/**
	 * Suffix for minified files.
	 *
	 * @var string
	 */
	protected string $min_suffix = '';

	/**
	 * Fields and their print methods.
	 *
	 * @var array
	 */
	protected array $fields = [];

	/**
	 * Parent slug.
	 * By default, add menu pages to an Options menu.
	 *
	 * @var string|null
	 */
	protected ?string $parent_slug = null;

	/**
	 * Mode of the settings page, e.g. 'pages' or 'tabs'.
	 *
	 * @var string
	 */
	protected string $admin_mode = self::MODE_PAGES;

	/**
	 * Position of the menu.
	 *
	 * @var float
	 */
	protected float $position = 0.0;

	/**
	 * Get an option group.
	 *
	 * @return string
	 */
	abstract protected function option_group(): string;

	/**
	 * Get option page.
	 *
	 * @return string
	 */
	abstract protected function option_page(): string;

	/**
	 * Get option name.
	 *
	 * @return string
	 */
	abstract protected function option_name(): string;

	/**
	 * Get a plugin base name.
	 *
	 * @return string
	 */
	abstract protected function plugin_basename(): string;

	/**
	 * Get plugin url.
	 *
	 * @return string
	 */
	abstract protected function plugin_url(): string;

	/**
	 * Get plugin version.
	 *
	 * @return string
	 */
	abstract protected function plugin_version(): string;

	/**
	 * Get settings link label.
	 *
	 * @return string
	 */
	abstract protected function settings_link_label(): string;

	/**
	 * Get settings link text.
	 *
	 * @return string
	 */
	abstract protected function settings_link_text(): string;

	/**
	 * Get page title.
	 *
	 * @return string
	 */
	abstract protected function page_title(): string;

	/**
	 * Get menu title.
	 *
	 * @return string
	 */
	abstract protected function menu_title(): string;

	/**
	 * Show setting page.
	 */
	abstract public function settings_page();

	/**
	 * Get section title.
	 *
	 * @return string
	 */
	abstract protected function section_title(): string;

	/**
	 * Show section.
	 *
	 * @param array $arguments Arguments.
	 */
	abstract public function section_callback( array $arguments );

	/**
	 * Get text domain.
	 *
	 * @return string
	 */
	abstract protected function text_domain(): string;

	/**
	 * SettingsBase constructor.
	 *
	 * @param array|null $tabs Tabs of this settings page.
	 * @param array      $args Arguments.
	 *
	 * @noinspection PhpMissingParamTypeInspection
	 */
	public function __construct( $tabs = [], $args = [] ) {
		$this->tabs = $tabs;

		$this->process_args( $args );

		$this->fields = [
			'text'     => [ $this, 'print_text_field' ],
			'password' => [ $this, 'print_text_field' ],
			'hidden'   => [ $this, 'print_text_field' ],
			'number'   => [ $this, 'print_number_field' ],
			'textarea' => [ $this, 'print_textarea_field' ],
			'checkbox' => [ $this, 'print_checkbox_field' ],
			'radio'    => [ $this, 'print_radio_field' ],
			'select'   => [ $this, 'print_select_field' ],
			'multiple' => [ $this, 'print_multiple_select_field' ],
			'file'     => [ $this, 'print_file_field' ],
			'table'    => [ $this, 'print_table_field' ],
			'button'   => [ $this, 'print_button_field' ],
		];

		if ( self::MODE_PAGES === $this->admin_mode || ! $this->is_tab() ) {
			add_action( 'current_screen', [ $this, 'setup_tabs_section' ], 9 );

			$tag = $this->is_network_wide() ? 'network_admin_menu' : 'admin_menu';

			add_action( $tag, [ $this, 'add_settings_page' ] );
		}

		$this->init();
	}

	/**
	 * Init class.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->min_suffix = defined( 'SCRIPT_DEBUG' ) && constant( 'SCRIPT_DEBUG' ) ? '' : '.min';

		$this->form_fields();
		$this->init_settings();

		if ( is_admin() && ( $this->is_main_menu_page() || $this->is_tab_active( $this ) ) ) {
			$this->init_hooks();
		}
	}

	/**
	 * Init class hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		add_action( 'admin_enqueue_scripts', [ $this, 'base_admin_enqueue_scripts' ] );
		add_action( 'admin_page_access_denied', [ $this, 'base_admin_page_access_denied' ] );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );
		add_filter( 'option_page_capability_' . $this->option_group(), [ $this, 'get_settings_capability' ], 10, 0 );

		if ( $this->is_main_menu_page() ) {
			add_action( 'plugins_loaded', [ $this, 'load_plugin_textdomain' ] );
			add_filter( 'plugin_action_links_' . $this->plugin_basename(), [ $this, 'add_settings_link' ] );
			add_filter( 'network_admin_plugin_action_links_' . $this->plugin_basename(), [ $this, 'add_settings_link' ] );
		}

		if ( $this->is_tab_active( $this ) ) {
			add_filter( 'pre_update_option_' . $this->option_name(), [ $this, 'pre_update_option_filter' ], 10, 2 );
			add_filter(
				'pre_update_site_option_' . $this->option_name(),
				[ $this, 'pre_update_option_filter' ],
				10,
				2
			);

			add_action( 'current_screen', [ $this, 'setup_fields' ] );
			add_action( 'current_screen', [ $this, 'setup_sections' ], 11 );
		}
	}

	/**
	 * Init form fields.
	 *
	 * @return void
	 */
	public function init_form_fields(): void {
		$this->form_fields = [];
	}

	/**
	 * Process arguments.
	 *
	 * @param array $args Arguments.
	 *
	 * @return void
	 */
	protected function process_args( array $args ): void {
		$args = wp_parse_args(
			$args,
			[
				'mode'     => $this->get_menu_position(),
				'parent'   => null,
				'position' => null,
			]
		);

		$this->admin_mode = in_array( $args['mode'], [ self::MODE_PAGES, self::MODE_TABS ], true ) ?
			$args['mode'] :
			self::MODE_PAGES;

		if ( null === $args['parent'] ) {
			$wp_settings_slug  = is_multisite() && $this->is_network_wide() ? 'settings.php' : 'options-general.php';
			$this->parent_slug = self::MODE_PAGES === $this->admin_mode ? '' : $wp_settings_slug;
		} else {
			$this->parent_slug = $args['parent'];
		}

		if ( null === $args['position'] ) {
			// Seven hex digits fit in a 32-bit integer. Restore the original scale for the menu offset.
			$digest         = sha1( self::PREFIX );
			$hash           = hexdec( substr( $digest, 0, 7 ) ) * 16 ** ( strlen( $digest ) - 7 );
			$pow            = floor( log10( $hash ) );
			$position       = is_multisite() && $this->is_network_wide() ? self::NETWORK_WIDE_POSITION : self::POSITION;
			$this->position = round( $position + $hash / 10 ** ( $pow + 4 ), 6, PHP_ROUND_HALF_UP );
		} else {
			$this->position = (float) $args['position'];
		}
	}

	/**
	 * Is this the main menu page?
	 *
	 * @return bool
	 */
	protected function is_main_menu_page(): bool {
		// The main menu page has tabs as an array.
		return null !== $this->tabs;
	}

	/**
	 * Get tab name.
	 *
	 * @return string
	 * @noinspection PhpUnused
	 */
	public function tab_name(): string {
		return $this->get_class_name();
	}

	/**
	 * Get a class name without a namespace.
	 *
	 * @return string
	 */
	protected function get_class_name(): string {
		$path = explode( '\\', get_class( $this ) );

		return array_pop( $path );
	}

	/**
	 * Is this a tab?
	 *
	 * @return bool
	 */
	protected function is_tab(): bool {
		// Tab has null in tabs property.
		return null === $this->tabs;
	}

	/**
	 * Add a link to the plugin setting page on the plugins' page.
	 *
	 * @param array|mixed $actions An array of plugin action links.
	 *                             By default, this can include 'activate', 'deactivate', and 'delete'.
	 *                             With Multisite active, this can also include 'network_active' and 'network_only'
	 *                             items.
	 *
	 * @return array|string[] Plugin links
	 */
	public function add_settings_link( $actions ): array {
		$url = is_multisite() && $this->is_network_wide()
			? $this->tab_url( $this )
			: admin_url( $this->parent_slug . '?page=' . $this->option_page() );

		$new_actions = [
			'settings' =>
				'<a href="' . esc_url( $url ) .
				'" aria-label="' . esc_attr( $this->settings_link_label() ) . '">' .
				esc_html( $this->settings_link_text() ) . '</a>',
		];

		return array_merge( $new_actions, (array) $actions );
	}

	/**
	 * Initialize Settings.
	 *
	 * Store all settings in a single database entry
	 * and make sure the $settings array is either the default
	 * or the settings stored in the database.
	 *
	 * @return void
	 */
	public function init_settings(): void {
		$settings = $this->get_raw_settings();

		$settings_exist                       = is_array( $settings );
		$this->settings                       = (array) $settings;
		$form_fields                          = $this->form_fields();
		$network_wide_setting                 = array_key_exists( self::NETWORK_WIDE, $this->settings )
			? $this->settings[ self::NETWORK_WIDE ]
			: $this->get_network_wide();
		$this->settings[ self::NETWORK_WIDE ] = $network_wide_setting;

		if ( $settings_exist ) {
			$this->settings = array_merge(
				wp_list_pluck( $form_fields, 'default' ),
				$this->settings
			);

			return;
		}

		// If there are no settings defined, use defaults.
		$this->settings = array_merge(
			array_fill_keys( array_keys( $form_fields ), '' ),
			wp_list_pluck( $form_fields, 'default' )
		);
	}

	/**
	 * Get settings.
	 *
	 * @return array|null
	 */
	public function get_raw_settings(): ?array {
		$settings = $this->is_network_wide()
				? get_site_option( $this->option_name(), null )
				: get_option( $this->option_name(), null );

		return $settings ? (array) $settings : null;
	}

	/**
	 * Get all form fields.
	 *
	 * @return array
	 */
	protected function all_form_fields(): array {
		$form_fields[] = $this->form_fields();
		$tabs          = $this->tabs ?: [];

		/**
		 * Tab.
		 *
		 * @var SettingsBase $tab
		 */
		foreach ( $tabs as $tab ) {
			$form_fields[] = $tab->form_fields();
		}

		return array_merge( [], ...$form_fields );
	}

	/**
	 * Get the form fields after initialization.
	 *
	 * @return array of options
	 */
	protected function form_fields(): array {
		if ( null !== $this->form_fields ) {
			return $this->form_fields;
		}

		$this->init_form_fields();
		array_walk( $this->form_fields, [ $this, 'set_defaults' ] );

		/**
		 * Filter the form fields.
		 *
		 * @param array $form_fields Form fields.
		 * @param array $this        Settings class instance.
		 */
		$this->form_fields = (array) apply_filters( 'hcap_form_fields', $this->form_fields, $this );

		return $this->form_fields;
	}

	/**
	 * Set default required properties for each field.
	 *
	 * @param array  $field Settings field.
	 * @param string $id    Settings field id.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	protected function set_defaults( array &$field, string $id ): void {
		$field = wp_parse_args(
			$field,
			[
				'default'  => '',
				'disabled' => false,
				'field_id' => '',
				'label'    => '',
				'section'  => '',
				'title'    => '',
			]
		);
	}

	/**
	 * Add the settings' page to the menu.
	 *
	 * @return void
	 */
	public function add_settings_page(): void {
		$capability = $this->get_settings_capability();

		if ( $this->parent_slug ) {
			add_submenu_page(
				$this->parent_slug,
				$this->get_active_tab()->page_title(),
				self::MODE_PAGES === $this->admin_mode ? $this->page_title() : $this->menu_title(),
				$capability,
				$this->option_page(),
				[ $this, 'settings_base_page' ]
			);
		} elseif ( $this->is_main_menu_page() ) {
			$this->position += 1e-6;

			add_menu_page(
				$this->page_title(),
				$this->menu_title(),
				$capability,
				$this->option_page(),
				[ $this, 'settings_base_page' ],
				$this->icon_url(),
				$this->position
			);

			if ( self::MODE_TABS === $this->admin_mode ) {
				return;
			}

			add_submenu_page(
				$this->option_page(),
				$this->page_title(),
				$this->page_title(),
				$capability,
				$this->option_page(),
				[ $this, 'settings_base_page' ]
			);

			foreach ( $this->tabs as $tab ) {
				add_submenu_page(
					$this->option_page(),
					$tab->page_title(),
					$tab->page_title(),
					$capability,
					$tab->option_page(),
					[ $tab, 'settings_base_page' ]
				);
			}
		}
	}

	/**
	 * Invoke relevant settings_page() basing on tabs.
	 *
	 * @return void
	 * @noinspection ForgottenDebugOutputInspection
	 * @noinspection PhpUnreachableStatementInspection
	 */
	public function settings_base_page(): void {
		if ( ! $this->can_manage_settings() ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'hcaptcha-for-forms-and-more' ) );

			return; // For testing purposes.
		}

		echo '<div class="wrap">';

		$this->get_active_tab()->settings_page();

		echo '</div>';
	}

	/**
	 * Enqueue scripts in admin.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts(): void {
	}

	/**
	 * Enqueue relevant admin_enqueue_scripts() basing on tabs.
	 * Enqueue admin style.
	 *
	 * @return void
	 */
	public function base_admin_enqueue_scripts(): void {
		wp_enqueue_style(
			static::PREFIX . '-settings-admin',
			$this->plugin_url() . "/assets/css/settings-admin$this->min_suffix.css",
			[],
			$this->plugin_version()
		);

		if ( ! $this->is_options_screen() ) {
			return;
		}

		wp_enqueue_script(
			static::PREFIX . '-' . self::HANDLE,
			$this->plugin_url() . "/assets/js/settings-base$this->min_suffix.js",
			[],
			$this->plugin_version(),
			true
		);

		$style_version = $this->plugin_version();

		if ( '' === $this->min_suffix ) {
			$style_mtime    = filemtime( dirname( __DIR__, 4 ) . '/assets/css/settings-base.css' );
			$style_version .= false === $style_mtime ? '' : '-' . $style_mtime;
		}

		wp_enqueue_style(
			static::PREFIX . '-' . self::HANDLE,
			$this->plugin_url() . "/assets/css/settings-base$this->min_suffix.css",
			[],
			$style_version
		);

		$this->get_active_tab()->admin_enqueue_scripts();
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

		if ( ( static::PREFIX . '-' . self::HANDLE ) !== $handle ) {
			return $tag;
		}

		return HCaptcha::add_type_module( $tag );
	}

	/**
	 * Filter denied access to the settings page.
	 * It is necessary when switching the network-wide option.
	 *
	 * @return void
	 */
	public function base_admin_page_access_denied(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

		if ( ! str_starts_with( $page, static::PREFIX ) ) {
			return;
		}

		$url = is_multisite() && $this->is_network_wide() ?
			network_admin_url( 'admin.php?page=' . $this->option_page() ) :
			admin_url( 'admin.php?page=' . $this->option_page() );

		if ( wp_get_raw_referer() === $url ) {
			// Prevent infinite loop.
			return;
		}

		wp_safe_redirect( $url );
		$this->exit();
	}

	/**
	 * Exit wrapper for test purposes.
	 *
	 * @return void
	 */
	protected function exit(): void {
		// @codeCoverageIgnoreStart
		exit();
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Setup settings sections.
	 *
	 * @return void
	 */
	public function setup_sections(): void {
		if ( ! $this->is_options_screen() ) {
			return;
		}

		$tab = $this->get_active_tab();

		if ( empty( $this->form_fields ) ) {
			add_settings_section(
				$this->section_title(),
				'',
				[ $tab, 'section_callback' ],
				$tab->option_page()
			);

			return;
		}

		foreach ( $this->form_fields as $form_field ) {
			add_settings_section(
				$form_field['section'],
				$form_field['title'],
				[ $tab, 'section_callback' ],
				$tab->option_page()
			);
		}
	}

	/**
	 * Setup tabs section.
	 *
	 * @return void
	 */
	public function setup_tabs_section(): void {
		if ( ! $this->is_main_menu_page() ) {
			return;
		}

		$tab = $this->get_active_tab();

		if ( ! $this->is_options_screen( [ $tab->option_page() ] ) ) {
			return;
		}

		add_settings_section(
			'tabs_section',
			'',
			[ $this, 'tabs_callback' ],
			$tab->option_page()
		);
	}

	/**
	 * Show tabs.
	 */
	public function tabs_callback(): void {
		if ( ! count( $this->tabs ?? [] ) ) {
			return;
		}

		?>
		<div class="<?php echo esc_attr( static::PREFIX . '-settings-tabs' ); ?>">
			<span class="<?php echo esc_attr( static::PREFIX . '-settings-links' ); ?>">
			<?php

			$this->tab_link( $this );

			foreach ( $this->tabs as $tab ) {
				$this->tab_link( $tab );
			}

			?>
			</span>
			<?php

			/**
			 * Fires before the settings tab closing tag.
			 */
			do_action( 'kagg_settings_tab' );

			?>
		</div>
		<?php
	}

	/**
	 * Get tab url.
	 *
	 * @param self $tab Tabs of the current settings page.
	 *
	 * @return string
	 */
	public function tab_url( self $tab ): string {
		$url = is_multisite() && $this->is_network_wide() ?
			network_admin_url( 'admin.php?page=' . $tab->option_page() ) :
			menu_page_url( $tab->option_page(), false );

		// AJAX requests do not register the admin menu used by menu_page_url().
		if ( '' === $url && wp_doing_ajax() ) {
			$parent = $tab->parent_slug ?: 'admin.php';
			$url    = admin_url( add_query_arg( 'page', $tab->option_page(), $parent ) );
		}

		if ( self::MODE_TABS === $this->admin_mode ) {
			$url = add_query_arg( 'tab', strtolower( $tab->tab_name() ), $url );
		}

		return $url;
	}

	/**
	 * Show a tab link.
	 *
	 * @param self $tab Tabs of the current settings page.
	 *
	 * @return void
	 */
	private function tab_link( self $tab ): void {
		$url    = $this->tab_url( $tab );
		$active = $tab->is_tab_active( $tab ) ? ' active' : '';
		$class  = static::PREFIX . '-settings-tab' . $active;

		?>
		<a class="<?php echo esc_attr( $class ); ?>" href="<?php echo esc_url( $url ); ?>">
			<?php echo esc_html( $tab->page_title() ); ?>
		</a>
		<?php
	}

	/**
	 * Check if the tab is active.
	 *
	 * @param self $tab Tab of the current settings page.
	 *
	 * @return bool
	 */
	protected function is_tab_active( self $tab ): bool {
		switch ( $this->admin_mode ) {
			case self::MODE_PAGES:
				$current_page_name = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

				if ( null === $current_page_name ) {
					$names             = $this->get_names_from_referer();
					$current_page_name = $names['page'];
				}

				return $tab->option_page() === $current_page_name;
			case self::MODE_TABS:
				$current_page_name = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
				$current_tab_name  = filter_input( INPUT_GET, 'tab', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

				if ( null === $current_page_name ) {
					$names             = $this->get_names_from_referer();
					$current_page_name = $names['page'];
					$current_tab_name  = $names['tab'];
				}

				if ( $current_page_name !== $this->option_page() || null === $current_tab_name ) {
					return ! $tab->is_tab();
				}

				return strtolower( $tab->tab_name() ) === $current_tab_name;
			default:
				return false;
		}
	}

	/**
	 * Get page and tab names from the referer.
	 *
	 * @return array
	 */
	protected function get_names_from_referer(): array {
		if ( wp_doing_ajax() ) {
			$query = wp_get_referer();
		} else {
			$query = filter_input( INPUT_POST, '_wp_http_referer', FILTER_SANITIZE_URL );
		}

		$query = wp_parse_url( (string) $query, PHP_URL_QUERY ) ?: '';
		$args  = $this->wp_parse_str( $query );

		return [
			'page' => $args['page'] ?? null,
			'tab'  => $args['tab'] ?? null,
		];
	}

	// @codeCoverageIgnoreStart

	/**
	 * Polyfill of the wp_parse_str().
	 * Added for test reasons.
	 *
	 * @param string $input_string Input string.
	 *
	 * @return array
	 */
	protected function wp_parse_str( string $input_string ): array {
		wp_parse_str( $input_string, $result );

		return $result;
	}

	// @codeCoverageIgnoreEnd

	/**
	 * Get tabs.
	 *
	 * @return array
	 */
	public function get_tabs(): array {
		return $this->tabs;
	}

	/**
	 * Get an active tab.
	 *
	 * @return self
	 */
	public function get_active_tab(): self {
		if ( ! empty( $this->tabs ) ) {
			foreach ( $this->tabs as $tab ) {
				if ( $this->is_tab_active( $tab ) ) {
					return $tab;
				}
			}
		}

		return $this;
	}

	/**
	 * Setup settings fields.
	 * The options.php screen needs them too: it saves only the registered settings.
	 *
	 * @return void
	 */
	public function setup_fields(): void {
		if ( ! $this->is_options_screen( 'options' ) ) {
			return;
		}

		$args = [
			'sanitize_callback' => [ $this, 'sanitize_option_callback' ],
		];

		register_setting( $this->option_group(), $this->option_name(), $args );

		/**
		 * Filters fields and their print methods to allow custom fields.
		 *
		 * @param array $fields Fields.
		 */
		$this->fields = (array) apply_filters( 'kagg_settings_fields', $this->fields );

		foreach ( $this->form_fields as $key => $field ) {
			$field['field_id'] = $key;

			add_settings_field(
				$key,
				$this->get_field_title( $field ),
				[ $this, 'field_callback' ],
				$this->option_page(),
				$field['section'],
				$field
			);
		}
	}

	/**
	 * Get the title displayed by the WordPress Settings API.
	 *
	 * @param array $field Settings field.
	 */
	protected function get_field_title( array $field ): string {
		return $field['label'];
	}

	/**
	 * Sanitize an option value.
	 *
	 * @param array|mixed $settings The option value.
	 *
	 * @return array
	 */
	public function sanitize_option_callback( $settings ): array {
		$settings = (array) $settings;

		foreach ( $settings as $key => $setting ) {
			if ( ! isset( $this->form_fields[ $key ] ) ) {
				// Here we can have the current tab fields only.
				// Ignore settings which are not related to the current tab fields.
				// The whole set of fields of all tabs appears here during saving the site option.
				continue;
			}

			$type = $this->form_fields[ $key ]['type'] ?? '';

			switch ( $type ) {
				case 'multiple':
				case 'checkbox':
					$settings[ $key ] = array_map( 'sanitize_text_field', (array) $setting );
					break;
				case 'textarea':
					$setting = is_scalar( $setting ) ? (string) $setting : '';

					// Plain configuration text can contain regex groups resembling HTML tags.
					$settings[ $key ] = empty( $this->form_fields[ $key ]['preserve_text'] ) ?
						wp_kses_post( $setting ) : wp_check_invalid_utf8( $setting );
					break;
				default:
					$settings[ $key ] = sanitize_text_field( $setting );
			}
		}

		return $settings;
	}

	/**
	 * Print the text / password field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 */
	protected function print_text_field( array $arguments ): void {
		$value           = $this->get( $arguments['field_id'] );
		$placeholder     = $arguments['placeholder'];
		$autocomplete    = '';
		$lp_ignore       = '';
		$one_pass_ignore = '';

		if ( 'password' === $arguments['type'] ) {
			$autocomplete    = 'new-password';
			$lp_ignore       = 'true';
			$one_pass_ignore = 'true';
		}

		$saved_value = $value;

		if ( ! empty( $arguments['sensitive'] ) ) {
			$placeholder = empty( $value ) ? '' : $placeholder;
			$value       = '';
		}

		$autocomplete = $arguments['autocomplete'] ?? $autocomplete;
		$lp_ignore    = $arguments['lp_ignore'] ?? $lp_ignore;

		printf(
			'<input %1$s name="%2$s[%3$s]" id="%3$s" type="%4$s"' .
			' placeholder="%5$s" value="%6$s" autocomplete="%7$s" data-lpignore="%8$s" data-1p-ignore="%9$s" class="regular-text" />',
			disabled( $arguments['disabled'], true, false ),
			esc_html( $this->option_name() ),
			esc_attr( $arguments['field_id'] ),
			esc_attr( $arguments['type'] ),
			esc_attr( $placeholder ),
			esc_html( $value ),
			esc_attr( $autocomplete ),
			esc_attr( $lp_ignore ),
			esc_attr( $one_pass_ignore )
		);

		// A blank sensitive field keeps its saved value, so removal needs its own control.
		if ( ! empty( $arguments['sensitive'] ) && ! empty( $arguments['removable'] ) && ! empty( $saved_value ) ) {
			printf(
				'<label class="kagg-remove-sensitive"><input type="checkbox" name="%1$s[%2$s]" value="1" /> %3$s</label>',
				esc_attr( $this->option_name() ),
				esc_attr( $arguments['field_id'] . self::REMOVE_SUFFIX ),
				esc_html__( 'Remove the saved key', 'hcaptcha-for-forms-and-more' )
			);
		}
	}

	/**
	 * Print number field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 */
	protected function print_number_field( array $arguments ): void {
		$value = $this->get( $arguments['field_id'] );
		$min   = $arguments['min'];
		$max   = $arguments['max'];
		$step  = $arguments['step'];

		printf(
			'<input %1$s name="%2$s[%3$s]" id="%3$s" type="%4$s"' .
			' placeholder="%5$s" value="%6$s" class="regular-text" min="%7$s" max="%8$s" step="%9$s" />',
			disabled( $arguments['disabled'], true, false ),
			esc_html( $this->option_name() ),
			esc_attr( $arguments['field_id'] ),
			esc_attr( $arguments['type'] ),
			esc_attr( $arguments['placeholder'] ),
			esc_html( $value ),
			esc_attr( $min ),
			esc_attr( $max ),
			esc_attr( $step )
		);
	}

	/**
	 * Print textarea field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 * @noinspection HtmlUnknownAttribute
	 */
	protected function print_textarea_field( array $arguments ): void {
		$value = $this->get( $arguments['field_id'] );

		printf(
			'<textarea %1$s name="%2$s[%3$s]" id="%3$s" placeholder="%4$s" rows="5" cols="50">%5$s</textarea>',
			disabled( $arguments['disabled'], true, false ),
			esc_html( $this->option_name() ),
			esc_attr( $arguments['field_id'] ),
			esc_attr( $arguments['placeholder'] ),
			empty( $arguments['preserve_text'] ) ? wp_kses_post( $value ) : esc_textarea( $value )
		);
	}

	/**
	 * Print the checkbox field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 * @noinspection HtmlUnknownAttribute
	 * @noinspection HtmlWrongAttributeValue
	 */
	protected function print_checkbox_field( array $arguments ): void {
		$value = (array) $this->get( $arguments['field_id'] );

		if ( empty( $arguments['options'] ) || ! is_array( $arguments['options'] ) ) {
			$arguments['options'] = [ 'on' => '' ];
		}

		$options_markup = '';
		$iterator       = 0;

		if ( is_bool( $arguments['disabled'] ) ) {
			$arguments['disabled'] = $arguments['disabled'] ? $arguments['options'] : [];
		}

		foreach ( $arguments['options'] as $key => $label ) {
			++$iterator;

			$data     = $arguments['data'][ $key ] ?? [];
			$data_str = '';

			foreach ( $data as $data_key => $data_value ) {
				$data_str .= "data-$data_key=\"$data_value\" ";
			}

			$helper     = $arguments['helpers'][ $key ] ?? '';
			$helper_str = $helper ? $this->get_helper( $helper ) : '';

			$options_markup .= sprintf(
				'<label for="%2$s_%7$s" %9$s>' .
				'<input id="%2$s_%7$s" name="%1$s[%2$s][]" type="%3$s" value="%4$s" %5$s %8$s />' .
				'%6$s' .
				'</label>' .
				'%10$s' .
				'<br/>',
				esc_html( $this->option_name() ),
				$arguments['field_id'],
				$arguments['type'],
				$key,
				checked( in_array( $key, $value, true ), true, false ),
				$label,
				$iterator,
				disabled( in_array( $label, $arguments['disabled'], true ), true, false ),
				rtrim( $data_str ),
				$helper_str
			);
		}

		$element_disabled = empty( array_diff( $arguments['options'], $arguments['disabled'] ) );

		printf(
			'<fieldset %1$s>%2$s</fieldset>',
			disabled( $element_disabled, true, false ),
			wp_kses(
				$options_markup,
				[
					'label' => [
						'for'    => [],
						'data-*' => true,
					],
					'input' => [
						'id'       => [],
						'name'     => [],
						'type'     => [],
						'value'    => [],
						'checked'  => [],
						'disabled' => [],
					],
					'span'  => [
						'class'    => [],
						'role'     => [],
						'tabindex' => [],
					],
					'br'    => [],
				]
			)
		);
	}

	/**
	 * Print radio field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 * @noinspection HtmlUnknownAttribute
	 * @noinspection HtmlWrongAttributeValue
	 */
	protected function print_radio_field( array $arguments ): void {
		$value = $this->get( $arguments['field_id'] );

		if ( empty( $arguments['options'] ) || ! is_array( $arguments['options'] ) ) {
			return;
		}

		$options_markup = '';
		$iterator       = 0;

		if ( is_bool( $arguments['disabled'] ) ) {
			$arguments['disabled'] = $arguments['disabled'] ? $arguments['options'] : [];
		}

		foreach ( $arguments['options'] as $key => $label ) {
			++$iterator;
			$options_markup .= sprintf(
				'<label for="%2$s_%7$s">' .
				'<input id="%2$s_%7$s" name="%1$s[%2$s]" type="%3$s" value="%4$s" %5$s %8$s />' .
				'%6$s' .
				'</label>' .
				'<br/>',
				esc_html( $this->option_name() ),
				$arguments['field_id'],
				$arguments['type'],
				$key,
				checked( $value, $key, false ),
				$label,
				$iterator,
				disabled( in_array( $label, $arguments['disabled'], true ), true, false )
			);
		}

		$element_disabled = empty( array_diff( $arguments['options'], $arguments['disabled'] ) );

		printf(
			'<fieldset %1$s>%2$s</fieldset>',
			disabled( $element_disabled, true, false ),
			wp_kses(
				$options_markup,
				[
					'label' => [
						'for' => [],
					],
					'input' => [
						'id'       => [],
						'name'     => [],
						'type'     => [],
						'value'    => [],
						'checked'  => [],
						'disabled' => [],
					],
					'br'    => [],
				]
			)
		);
	}

	/**
	 * Print select field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 * @noinspection HtmlUnknownAttribute
	 */
	protected function print_select_field( array $arguments ): void {
		$value = $this->get( $arguments['field_id'] );

		if ( empty( $arguments['options'] ) || ! is_array( $arguments['options'] ) ) {
			return;
		}

		$options_markup = '';

		if ( is_bool( $arguments['disabled'] ) ) {
			$arguments['disabled'] = $arguments['disabled'] ? $arguments['options'] : [];
		}

		foreach ( $arguments['options'] as $key => $label ) {
			$options_markup .= sprintf(
				'<option value="%s" %s %s>%s</option>',
				$key,
				selected( $value, $key, false ),
				disabled( in_array( $label, $arguments['disabled'], true ), true, false ),
				$label
			);
		}

		$element_disabled = empty( array_diff( $arguments['options'], $arguments['disabled'] ) );

		printf(
			'<select %1$s name="%2$s[%3$s]" id="%3$s">%4$s</select>',
			disabled( $element_disabled, true, false ),
			esc_html( $this->option_name() ),
			esc_html( $arguments['field_id'] ),
			wp_kses(
				$options_markup,
				[
					'option' => [
						'value'    => [],
						'selected' => [],
						'disabled' => [],
					],
				]
			)
		);
	}

	/**
	 * Print multiple select field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 * @noinspection HtmlUnknownAttribute
	 */
	protected function print_multiple_select_field( array $arguments ): void {
		$value = $this->get( $arguments['field_id'] );

		if ( empty( $arguments['options'] ) || ! is_array( $arguments['options'] ) ) {
			return;
		}

		$options_markup = '';

		if ( is_bool( $arguments['disabled'] ) ) {
			$arguments['disabled'] = $arguments['disabled'] ? $arguments['options'] : [];
		}

		foreach ( $arguments['options'] as $key => $label ) {
			$selected = '';

			if ( is_array( $value ) && in_array( $key, $value, true ) ) {
				$selected = selected( $key, $key, false );
			}

			$options_markup .= sprintf(
				'<option value="%s" %s %s>%s</option>',
				$key,
				$selected,
				disabled( in_array( $label, $arguments['disabled'], true ), true, false ),
				$label
			);
		}

		$element_disabled = empty( array_diff( $arguments['options'], $arguments['disabled'] ) );

		printf(
			'<select %1$s multiple="multiple" name="%2$s[%3$s][]" id="%3$s">%4$s</select>',
			disabled( $element_disabled, true, false ),
			esc_html( $this->option_name() ),
			esc_html( $arguments['field_id'] ),
			wp_kses(
				$options_markup,
				[
					'option' => [
						'value'    => [],
						'selected' => [],
						'disabled' => [],
					],
				]
			)
		);
	}

	/**
	 * Print file field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 * @noinspection HtmlUnknownAttribute
	 */
	protected function print_file_field( array $arguments ): void {
		$multiple = (bool) ( $arguments['multiple'] ?? '' );
		$accept   = $arguments['accept'] ?? '';

		printf(
			'<input %1$s name="%2$s[%3$s]%4$s" id="%3$s" type="file" %5$s %6$s/>',
			disabled( $arguments['disabled'], true, false ),
			esc_html( $this->option_name() ),
			esc_attr( $arguments['field_id'] ),
			esc_attr( $multiple ? '[]' : '' ),
			esc_attr( $multiple ? 'multiple' : '' ),
			$accept ? 'accept="' . esc_attr( $accept ) . '"' : ''
		);
	}

	/**
	 * Print table field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 * @noinspection HtmlUnknownAttribute
	 */
	protected function print_table_field( array $arguments ): void {
		$value = $this->get( $arguments['field_id'] );

		if ( ! is_array( $value ) ) {
			return;
		}

		printf(
			'<fieldset %s>',
			disabled( $arguments['disabled'], true, false )
		);

		$iterator = 0;

		foreach ( $value as $key => $cell_value ) {
			$id = $arguments['field_id'] . '-' . $iterator;

			echo '<div class="' . esc_attr( self::PREFIX . '-table-cell' ) . '">';
			printf(
				'<label for="%1$s">%2$s</label>',
				esc_html( $id ),
				esc_html( $key )
			);
			printf(
				'<input name="%1$s[%2$s][%3$s]" id="%4$s" type="%5$s"' .
				' placeholder="%6$s" value="%7$s" class="regular-text" />',
				esc_html( $this->option_name() ),
				esc_attr( $arguments['field_id'] ),
				esc_attr( $key ),
				esc_attr( $id ),
				'text',
				esc_attr( $arguments['placeholder'] ),
				esc_html( $cell_value )
			);
			echo '</div>';

			++$iterator;
		}

		echo '</fieldset>';
	}

	/**
	 * Print button field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 * @noinspection HtmlUnknownAttribute
	 */
	protected function print_button_field( array $arguments ): void {
		$disabled = $arguments['disabled'] ?? '';
		$field_id = $arguments['field_id'] ?? '';
		$text     = $arguments['text'] ?? '';

		printf(
			'<button %1$s id="%2$s" class="button button-secondary" type="button"/>%3$s</button>',
			disabled( $disabled, true, false ),
			esc_attr( $field_id ),
			esc_attr( $text )
		);
	}

	/**
	 * Output settings field.
	 *
	 * @param array $arguments Field arguments.
	 *
	 * @return void
	 */
	public function field_callback( array $arguments ): void {
		if ( empty( $arguments['field_id'] ) ) {
			return;
		}

		$type = $arguments['type'] ?? '';

		if ( ! array_key_exists( $type, $this->fields ) ) {
			return;
		}

		$method = $this->fields[ $type ];

		if ( ! is_callable( $method ) ) {
			return;
		}

		$arguments = wp_parse_args(
			$arguments,
			[
				'field_id'     => '',
				'helper'       => '',
				'label'        => '',
				'max'          => '',
				'min'          => '',
				'step'         => '',
				'options'      => [],
				'placeholder'  => '',
				'supplemental' => '',
				'sensitive'    => false,
				'removable'    => false,
				'type'         => '',
				'text'         => '',
				'data'         => [],
				'helpers'      => [],
			]
		);

		$method( $arguments );

		$this->print_helper( $arguments['helper'] );
		$this->print_supplemental( $arguments['supplemental'] );
	}

	/**
	 * Get a plugin option.
	 *
	 * @param string $key         Setting name.
	 * @param mixed  $empty_value Empty value for this setting.
	 *
	 * @return string|array The value specified for the option or a default value for the option.
	 */
	public function get( string $key, $empty_value = null ) {
		if ( empty( $this->settings ) ) {
			$this->init_settings();
		}

		// Get option default if unset.
		if ( ! isset( $this->settings[ $key ] ) ) {
			$form_fields            = $this->all_form_fields();
			$this->settings[ $key ] = isset( $form_fields[ $key ] ) ? $this->field_default( $form_fields[ $key ] ) : '';
		}

		if ( '' === $this->settings[ $key ] && ! is_null( $empty_value ) ) {
			$this->settings[ $key ] = $empty_value;
		}

		return $this->settings[ $key ];
	}

	/**
	 * Set plugin option.
	 *
	 * @param string $key   Setting name.
	 * @param mixed  $value Value for this setting.
	 *
	 * @return bool
	 */
	public function set( string $key, $value ): bool {
		if ( ! isset( $this->settings[ $key ] ) ) {
			return false;
		}

		$this->settings[ $key ] = $value;

		return true;
	}

	/**
	 * Get a field default value. Defaults to '' if not set.
	 *
	 * @param array $field Setting field default value.
	 *
	 * @return mixed
	 */
	protected function field_default( array $field ) {
		return empty( $field['default'] ) ? '' : $field['default'];
	}

	/**
	 * Set field.
	 *
	 * @param string $key       Setting name.
	 * @param string $field_key Field key.
	 * @param mixed  $value     Value.
	 *
	 * @return bool True if done.
	 */
	public function set_field( string $key, string $field_key, $value ): bool {
		if ( ! array_key_exists( $key, $this->form_fields ) ) {
			return false;
		}

		$this->form_fields[ $key ][ $field_key ] = $value;

		return true;
	}

	/**
	 * Update plugin option.
	 *
	 * @param string $key   Setting name.
	 * @param mixed  $value Setting value.
	 *
	 * @return void
	 */
	public function update_option( string $key, $value ): void {
		$network_wide = $this->is_network_wide();

		if ( $network_wide && ! Request::is_cli() && ! $this->can_manage_settings() ) {
			return;
		}

		// Local settings may have changed since switch_blog populated the tab cache.
		if ( empty( $this->settings ) || ( is_multisite() && ! $network_wide ) ) {
			$this->init_settings();
		}

		$this->settings[ $key ] = $value;

		// Saving a tab keeps only its own fields, so a field of another tab goes directly to the storage.
		$is_foreign = $this->form_fields && ! isset( $this->form_fields[ $key ] );

		if ( $is_foreign || in_array( $key, static::MAINTENANCE_KEYS, true ) ) {
			SettingsStorage::update( [ $key => $value ] );

			return;
		}

		update_option( $this->option_name(), $this->settings );
	}

	/**
	 * Filter plugin option update.
	 *
	 * @param mixed $value     New option value.
	 * @param mixed $old_value Old option value.
	 * @param bool  $import    Whether all tabs were sanitized by the importer.
	 *
	 * @return mixed
	 */
	public function pre_update_option_filter( $value, $old_value, bool $import = false ) {
		if ( $value === $old_value || SettingsStorage::is_internal_write( $this->option_name(), $value ) ) {
			return $value;
		}

		// Reject native writes before form preparation can copy credentials or change ownership.
		if ( $this->is_network_wide() && ! Request::is_cli() && ! $this->can_manage_settings() ) {
			return $old_value;
		}

		$value = $this->prepare_value( $value, $old_value, $import );

		if ( is_multisite() ) {
			$network = [ 'on' ] === $value[ self::NETWORK_WIDE ];

			if ( $network !== $this->is_network_wide() ) {
				$this->switch_settings_scope( $value, $network );

				return $old_value;
			}

			// Update the network-wide site option.
			update_site_option( $this->option_name() . self::NETWORK_WIDE, $value[ self::NETWORK_WIDE ] );

			// Check if the network-wide setting is on.
			if ( [ 'on' ] === $value[ self::NETWORK_WIDE ] ) {
				$hook     = 'pre_update_site_option_' . $this->option_name();
				$callback = [ $this, 'pre_update_option_filter' ];
				$priority = has_filter( $hook, $callback );

				// Prevent endless loop.
				if ( false !== $priority ) {
					remove_filter( $hook, $callback, $priority );
				}

				// Save the current settings in the site option.
				try {
					if ( $import ) {
						// The permissions of an import differ from those of a form and have been checked already.
						SettingsStorage::write_prepared( $value, true );
					} else {
						update_site_option( $this->option_name(), $value );
					}
				} finally {
					if ( false !== $priority ) {
						add_filter( $hook, $callback, $priority, 2 );
					}
				}

				// Report a failed import separately from a no-op, without updating the blog option.
				if ( $import && get_site_option( $this->option_name(), [] ) !== $value ) {
					return false;
				}

				return $old_value;
			}
		}

		return $value;
	}

	/**
	 * Write and verify the destination before exposing it to the other sites.
	 * Restore the inactive settings if changing the scope fails.
	 *
	 * @param array $value   Prepared settings.
	 * @param bool  $network Destination scope.
	 */
	private function switch_settings_scope( array $value, bool $network ): void {
		$option   = $this->option_name();
		$previous = $network ? get_site_option( $option, null ) : get_option( $option, null );

		SettingsStorage::write_prepared( $value, $network );

		if ( SettingsStorage::get( $network ) === $value ) {
			update_site_option( $option . self::NETWORK_WIDE, $value[ self::NETWORK_WIDE ] );

			if ( $this->is_network_wide() === $network ) {
				return;
			}
		}

		if ( null !== $previous ) {
			SettingsStorage::write_prepared( (array) $previous, $network );
		} elseif ( $network ) {
			delete_site_option( $option );
		} else {
			delete_option( $option );
		}

		add_settings_error( $option, 'scope_change_failed', __( 'Failed to save settings.', 'hcaptcha-for-forms-and-more' ) );
	}

	/**
	 * Load plugin text domain.
	 *
	 * @return void
	 */
	public function load_plugin_textdomain(): void {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
		load_plugin_textdomain(
			$this->text_domain(),
			false,
			dirname( $this->plugin_basename() ) . '/languages/'
		);
	}

	/**
	 * Whether the current admin screen is the plugin options screen.
	 *
	 * @param string|array $ids Additional screen id or ids to check.
	 *
	 * @return bool
	 */
	public function is_options_screen( $ids = [] ): bool {
		$ids = (array) $ids;

		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$current_screen = get_current_screen();

		if ( ! $current_screen ) {
			return false;
		}

		$current_suffix = preg_replace( '/.+_page_/', '', $current_screen->id );

		if ( is_multisite() && $this->is_network_wide() ) {
			$current_suffix = preg_replace( '/-network$/', '', $current_suffix );
		}

		return $this->option_page() === $current_suffix || in_array( $current_suffix, $ids, true );
	}

	/**
	 * Print help text if it exists.
	 *
	 * @param string $helper Helper.
	 *
	 * @return void
	 */
	protected function print_helper( string $helper ): void {
		if ( ! $helper ) {
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->get_helper( $helper );
	}

	/**
	 * Print help text if it exists.
	 *
	 * @param string $helper Helper.
	 *
	 * @return string
	 */
	protected function get_helper( string $helper ): string {
		return sprintf(
			'<span class="helper" tabindex="0"><span class="helper-content" role="tooltip">%s</span></span>',
			wp_kses_post( $helper )
		);
	}

	/**
	 * Print supplemental id if it exists.
	 *
	 * @param string $supplemental Supplemental.
	 *
	 * @return void
	 */
	protected function print_supplemental( string $supplemental ): void {
		if ( ! $supplemental ) {
			return;
		}

		printf(
			'<p class="description">%s</p>',
			wp_kses_post( $supplemental )
		);
	}

	/**
	 * Get the network-wide setting.
	 * On a single site, always returns [].
	 *
	 * @return array
	 */
	protected function get_network_wide(): array {
		return is_multisite()
			? array_filter( (array) get_site_option( $this->option_name() . self::NETWORK_WIDE, [] ) )
			: [];
	}

	/**
	 * Whether the network_wide setting is on.
	 * On a single site, it always returns false.
	 *
	 * @return bool
	 */
	public function is_network_wide(): bool {
		return [ 'on' ] === $this->get_network_wide();
	}

	/**
	 * Get the capability required to manage the active settings scope.
	 *
	 * @return string
	 */
	public function get_settings_capability(): string {
		return $this->is_network_wide() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * Check whether the current user can manage the active settings scope.
	 *
	 * @return bool
	 */
	public function can_manage_settings(): bool {
		return current_user_can( $this->get_settings_capability() );
	}

	/**
	 * Get menu position.
	 *
	 * @return string
	 */
	protected function get_menu_position(): string {
		return [ 'on' ] === $this->get( 'menu_position' ) ? self::MODE_TABS : self::MODE_PAGES;
	}

	/**
	 * Print header.
	 *
	 * @return void
	 */
	protected function print_header(): void {
		?>
		<div class="<?php echo esc_attr( static::PREFIX . '-header-bar' ); ?>">
			<div class="<?php echo esc_attr( static::PREFIX . '-header' ); ?>">
				<h2>
					<?php echo esc_html( $this->page_title() ); ?>
				</h2>
			</div>
			<?php

			/**
			 * Fires before the settings tab closing tag.
			 */
			do_action( 'kagg_settings_header' );

			?>
		</div>

		<div id="hcaptcha-admin-notices">
			<?php do_action( 'hcap_admin_notices' ); ?>
		</div>
		<div id="hcaptcha-message"></div>
		<?php
	}

	/**
	 * Get savable for fields.
	 *
	 * @return array
	 */
	protected function get_savable_form_fields(): array {
		$not_savable_form_fields = [ 'button', 'file' ];

		return array_filter(
			$this->form_fields,
			static function ( $field ) use ( $not_savable_form_fields ) {
				return ! in_array( $field['type'] ?? '', $not_savable_form_fields, true );
			}
		);
	}

	/**
	 * Prepare values for update_option_filter.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Old value.
	 * @param bool  $import    Whether the submitted fields span all tabs.
	 *
	 * @return array
	 */
	private function prepare_value( $value, $old_value, bool $import ): array {
		$active_value = $this->is_network_wide()
			? (array) get_site_option( $this->option_name(), [] )
			: (array) $old_value;

		[ $value, $old_value, $network_wide ] = $this->prepare_network_wide_values( $value, $old_value );

		$old_value = $this->copy_active_fields( $active_value, $old_value, $network_wide );

		$fields = $import ? array_intersect_key( $this->all_form_fields(), $value ) : $this->form_fields();

		foreach ( $fields as $key => $form_field ) {
			if ( 'file' === $form_field['type'] ) {
				unset( $value[ $key ], $old_value[ $key ] );
				continue;
			}

			$remove_key = $key . self::REMOVE_SUFFIX;
			$remove     = ! empty( $form_field['sensitive'] ) && ! empty( $form_field['removable'] ) && ! empty( $value[ $remove_key ] );

			unset( $value[ $remove_key ] );

			if ( $remove ) {
				$value[ $key ] = '';
			} elseif (
				! empty( $form_field['sensitive'] ) &&
				array_key_exists( $key, $active_value ) &&
				'' === ( $value[ $key ] ?? '' )
			) {
				$value[ $key ] = $active_value[ $key ];
			}

			if ( isset( $value[ $key ] ) || ! in_array( $form_field['type'], [ 'checkbox', 'multiple' ], true ) ) {
				continue;
			}

			// Checkbox/multiple status is not set in the $value array.
			if ( ! $form_field['disabled'] || ! isset( $old_value[ $key ] ) ) {
				$value[ $key ] = [];
			}
		}

		$value = array_merge( $old_value, $this->keep_own_fields( $value, $fields, $import ) );

		$value[ self::NETWORK_WIDE ] = $network_wide;

		return $value;
	}

	/**
	 * Keep fields owned by other tabs and local maintenance state intact when a form of one tab is saved.
	 *
	 * Other code can save any settings in the admin, as it can outside the admin.
	 *
	 * @param array $value  New value.
	 * @param array $fields Fields of the tab or of the import.
	 * @param bool  $import Whether the settings are imported.
	 *
	 * @return array
	 */
	private function keep_own_fields( array $value, array $fields, bool $import ): array {
		if ( ! $import && ! $this->is_form_submission() ) {
			return $value;
		}

		return SettingsTransfer::filter_fields( $value, $fields + [ self::NETWORK_WIDE => [ 'type' => 'checkbox' ] ], $import );
	}

	/**
	 * Whether WordPress is saving a form on the options.php screen.
	 *
	 * @return bool
	 */
	protected function is_form_submission(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && 'options' === $screen->id;
	}

	/**
	 * Copy settings from every tab, keeping destination-specific maintenance data.
	 *
	 * @param array $active      Previously active settings.
	 * @param array $destination Inactive settings.
	 * @param array $mode        Requested network mode.
	 *
	 * @return array
	 */
	private function copy_active_fields( array $active, array $destination, array $mode ): array {
		if ( ! is_multisite() || ( [ 'on' ] === $mode ) === $this->is_network_wide() ) {
			return $destination;
		}

		$fields = [ 'license' => true ];

		foreach ( hcaptcha()->settings()->get_tabs() as $tab ) {
			$fields += $tab->get_savable_form_fields();
		}

		return array_diff_key( $destination, $fields ) + array_intersect_key( $active, $fields );
	}

	/**
	 * Prepare network wide values.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Old value.
	 *
	 * @return array
	 */
	private function prepare_network_wide_values( $value, $old_value ): array {
		$value = is_array( $value ) ? $value : [];

		// A present value may come from Advanced or a combined settings import.
		$network_wide = isset( $this->form_fields()[ self::NETWORK_WIDE ] ) ? [] : $this->get_network_wide();
		$network_wide = array_key_exists( self::NETWORK_WIDE, $value )
			? (array) $value[ self::NETWORK_WIDE ]
			: $network_wide;

		$can_manage_network = current_user_can( 'manage_network_options' ) || Request::is_cli();
		$network_wide       = $can_manage_network ? $network_wide : [];

		if ( $network_wide ) {
			$old_value = (array) get_site_option( $this->option_name(), [] );
		} else {
			$old_value = is_array( $old_value ) ? $old_value : [];
		}

		return [ $value, $old_value, $network_wide ];
	}
}
