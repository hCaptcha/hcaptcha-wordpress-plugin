<?php
/**
 * Uninstall file.
 *
 * @package hcaptcha-wp
 */

use HCaptcha\Abilities\Abilities;
use HCaptcha\Admin\Notifications;
use HCaptcha\AutoVerify\AutoVerify;
use HCaptcha\EasyDigitalDownloads\CheckoutGrant;
use HCaptcha\EventsManager\BookingGrant;
use HCaptcha\Forminator\PaymentGrant;
use HCaptcha\GiveWP\DonationGrant;
use HCaptcha\GiveWP\PayPalGrant;
use HCaptcha\Helpers\FormSubmitTimeStore;
use HCaptcha\Helpers\LoginAttempts;
use HCaptcha\Helpers\Playground;
use HCaptcha\MemberPress\SignupGrant;
use HCaptcha\Migrations\Migrations;
use HCaptcha\NF\UploadGrant;
use HCaptcha\Passster\UnlockGrant;
use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Settings\SettingsStorage;
use HCaptcha\SupportCandy\ChatbotGrant;
use HCaptcha\WC\OrderPayGrant;
use HCaptcha\Wordfence\LoginGrant;
use KAGG\Settings\Abstracts\SettingsBase;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	// @codeCoverageIgnoreStart
	exit();
	// @codeCoverageIgnoreEnd
}

/**
 * Path to the plugin dir.
 */
if ( ! defined( 'HCAPTCHA_PATH' ) ) {
	define( 'HCAPTCHA_PATH', __DIR__ );
}

/**
 * Delete several options from 'sitemeta' table.
 *
 * @param array $options Options.
 *
 * @return void
 */
function hcap_delete_site_meta_options( array $options ): void {
	foreach ( $options as $option ) {
		delete_site_option( $option );
	}
}

/**
 * Delete several options from the site 'options' table.
 *
 * @param array $options Options.
 *
 * @return void
 */
function hcap_delete_options( array $options ): void {
	foreach ( $options as $option ) {
		delete_option( $option );
	}
}

/**
 * Delete 'hcaptcha_events' table.
 *
 * @return void
 */
function hcap_delete_events_table(): void {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}hcaptcha_events`" );
}

/**
 * Cancel pending actions on the current site without starting a queue runner during uninstall.
 */
function hcap_cancel_scheduled_actions(): void {
	global $wpdb;

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', [], 'hcaptcha' );

		return;
	}

	// WordPress can load uninstall.php without any active Action Scheduler provider.
	// Only touch an existing store. Some sites in a network have never used the queue.
	foreach ( [ 'actionscheduler_actions', 'actionscheduler_groups' ] as $suffix ) {
		$table = $wpdb->prefix . $suffix;

		// A store may already have registered its tables without loading the procedural API.
		if ( ( $wpdb->$suffix ?? null ) === $table ) {
			continue;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return;
		}
	}

	// Match ActionScheduler_DBStore::cancel_actions_by_group(), including actions with arguments.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		"UPDATE `{$wpdb->prefix}actionscheduler_actions` a
		INNER JOIN `{$wpdb->prefix}actionscheduler_groups` g ON g.group_id = a.group_id
		SET a.status = 'canceled'
		WHERE a.status = 'pending' AND g.slug = 'hcaptcha'"
	);
}

/**
 * Cleanup site data.
 *
 * @param array $options Options.
 *
 * @return void
 */
function hcap_cleanup_site_data( array $options ): void {
	hcap_cancel_scheduled_actions();
	hcap_delete_options( $options );
	AutoVerify::delete_all();
	ProtectContent::delete_index();
	FormSubmitTimeStore::delete_all();
	LoginAttempts::delete_all();
	BookingGrant::delete_all();
	CheckoutGrant::delete_all();
	DonationGrant::delete_all();
	ChatbotGrant::delete_all();
	LoginGrant::delete_all();
	PaymentGrant::delete_all();
	PayPalGrant::delete_all();
	OrderPayGrant::delete_all();
	SignupGrant::delete_all();
	UnlockGrant::delete_all();
	UploadGrant::delete_all();
	hcap_delete_events_table();
}

/**
 * Stream site IDs in a stable order without loading an entire network into memory.
 *
 * @return Generator
 */
function hcap_uninstall_site_ids(): Generator {
	$offset = 0;
	$limit  = 100;

	do {
		$ids = get_sites(
			[
				'fields'  => 'ids',
				'orderby' => 'id',
				'order'   => 'ASC',
				'number'  => $limit,
				'offset'  => $offset,
			]
		);

		yield from $ids;
		$count   = count( $ids );
		$offset += $count;
	} while ( $count === $limit );
}

/**
 * Delete options from all sites.
 *
 * @return void
 * @noinspection DisconnectedForeachInstructionInspection
 */
function hcap_cleanup_data(): void {
	$options              = SettingsStorage::get();
	$cleanup_on_uninstall = $options['cleanup_on_uninstall'] ?? '';

	if ( [ 'on' ] !== $cleanup_on_uninstall ) {
		return;
	}

	// Perform plugin cleanup tasks.
	delete_metadata( 'user', 0, PluginSettingsBase::USER_SETTINGS_META, '', true );
	delete_metadata( 'user', 0, Notifications::HCAPTCHA_DISMISSED_META_KEY, '', true );

	$settings    = [ PluginSettingsBase::OPTION_NAME, PluginSettingsBase::OPTION_NAME . SettingsBase::NETWORK_WIDE ];
	$other       = [
		Abilities::OPTION_OFFENDER_BLOCKS,
		Migrations::MIGRATED_VERSIONS_OPTION_NAME,
		Migrations::LEGACY_OPTIONS_CHECKED,
		Migrations::LEGACY_IMPORT_FIELDS,
		Migrations::LEGACY_IMPORT_COMPLETE,
		Playground::SETUP_OPTION,
	];
	$all_options = array_merge( $settings, $other, Migrations::get_legacy_option_names() );

	if ( ! is_multisite() ) {
		// If not multisite, just delete the option from the single site.
		hcap_cleanup_site_data( $all_options );

		return;
	}

	// Delete site meta options.
	hcap_delete_site_meta_options( $settings );

	foreach ( hcap_uninstall_site_ids() as $site_id ) {
		// Switch to each site and delete options.
		switch_to_blog( (int) $site_id );
		try {
			hcap_cleanup_site_data( $all_options );
		} finally {
			restore_current_blog();
		}
	}
}

require_once HCAPTCHA_PATH . '/vendor/autoload.php';

hcap_cleanup_data();
