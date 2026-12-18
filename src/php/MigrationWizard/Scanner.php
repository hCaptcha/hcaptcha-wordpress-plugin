<?php
/**
 * Scanner class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard;

use HCaptcha\MigrationWizard\Detectors\AbstractDetector;
use HCaptcha\MigrationWizard\Detectors\AdvancedGoogleRecaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\AdvancedNoCaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\CF7RecaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\ACFEDetector;
use HCaptcha\MigrationWizard\Detectors\AvadaDetector;
use HCaptcha\MigrationWizard\Detectors\BackInStockNotifierDetector;
use HCaptcha\MigrationWizard\Detectors\BeaverBuilderDetector;
use HCaptcha\MigrationWizard\Detectors\BrevoDetector;
use HCaptcha\MigrationWizard\Detectors\BrizyDetector;
use HCaptcha\MigrationWizard\Detectors\CoBlocksDetector;
use HCaptcha\MigrationWizard\Detectors\ClassifiedListingDetector;
use HCaptcha\MigrationWizard\Detectors\DownloadManagerDetector;
use HCaptcha\MigrationWizard\Detectors\DiviDetector;
use HCaptcha\MigrationWizard\Detectors\EasyDigitalDownloadsDetector;
use HCaptcha\MigrationWizard\Detectors\ElementorProDetector;
use HCaptcha\MigrationWizard\Detectors\EssentialAddonsDetector;
use HCaptcha\MigrationWizard\Detectors\EssentialBlocksDetector;
use HCaptcha\MigrationWizard\Detectors\FluentFormsDetector;
use HCaptcha\MigrationWizard\Detectors\FormidableFormsDetector;
use HCaptcha\MigrationWizard\Detectors\ForminatorDetector;
use HCaptcha\MigrationWizard\Detectors\ContactForm7CaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\CustomerReviewsDetector;
use HCaptcha\MigrationWizard\Detectors\GoogleCaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\GoogleCaptchaProDetector;
use HCaptcha\MigrationWizard\Detectors\GiveWPDetector;
use HCaptcha\MigrationWizard\Detectors\GravityFormsRecaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\HTMLFormsDetector;
use HCaptcha\MigrationWizard\Detectors\KadenceDetector;
use HCaptcha\MigrationWizard\Detectors\JobOpeningsDetector;
use HCaptcha\MigrationWizard\Detectors\MailPoetDetector;
use HCaptcha\MigrationWizard\Detectors\MailchimpProcaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\MECDetector;
use HCaptcha\MigrationWizard\Detectors\MetFormDetector;
use HCaptcha\MigrationWizard\Detectors\NinjaFormsDetector;
use HCaptcha\MigrationWizard\Detectors\OtterDetector;
use HCaptcha\MigrationWizard\Detectors\PasswordProtectedDetector;
use HCaptcha\MigrationWizard\Detectors\ProfileBuilderDetector;
use HCaptcha\MigrationWizard\Detectors\QuformDetector;
use HCaptcha\MigrationWizard\Detectors\ReallySimpleCaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\RecaptchaWooDetector;
use HCaptcha\MigrationWizard\Detectors\SpectraDetector;
use HCaptcha\MigrationWizard\Detectors\SimpleTurnstileDetector;
use HCaptcha\MigrationWizard\Detectors\SimpleDownloadMonitorDetector;
use HCaptcha\MigrationWizard\Detectors\SupportCandyDetector;
use HCaptcha\MigrationWizard\Detectors\TutorLMSDetector;
use HCaptcha\MigrationWizard\Detectors\UltimateAddonsDetector;
use HCaptcha\MigrationWizard\Detectors\WPFormsRecaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\WPDiscuzDetector;
use HCaptcha\MigrationWizard\Detectors\WPForoDetector;
use HCaptcha\MigrationWizard\Detectors\WooCommercePayPalPaymentsDetector;
use HCaptcha\MigrationWizard\Detectors\WordfenceDetector;

/**
 * Class Scanner.
 *
 * Orchestrates detection across all registered source detectors.
 */
class Scanner {

	/**
	 * Registered detectors.
	 *
	 * @var SourceDetectorInterface[]
	 */
	private array $detectors = [];

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->register_default_detectors();
	}

	/**
	 * Register the default set of detectors.
	 *
	 * @return void
	 */
	private function register_default_detectors(): void {
		$default_detectors = [
			new AdvancedGoogleRecaptchaDetector(),
			new AvadaDetector(),
			new BackInStockNotifierDetector(),
			new BrizyDetector(),
			new ElementorProDetector(),
			new DiviDetector(),
			new EssentialAddonsDetector(),
			new GoogleCaptchaDetector(),
			new GoogleCaptchaProDetector(),
			new AdvancedNoCaptchaDetector(),
			new SimpleTurnstileDetector(),
			new SimpleDownloadMonitorDetector(),
			new CF7RecaptchaDetector(),
			new CoBlocksDetector(),
			new ClassifiedListingDetector(),
			new ContactForm7CaptchaDetector(),
			new CustomerReviewsDetector(),
			new ReallySimpleCaptchaDetector(),
			new RecaptchaWooDetector(),
			new WPFormsRecaptchaDetector(),
			new FluentFormsDetector(),
			new FormidableFormsDetector(),
			new ForminatorDetector(),
			new GravityFormsRecaptchaDetector(),
			new GiveWPDetector(),
			new HTMLFormsDetector(),
			new KadenceDetector(),
			new JobOpeningsDetector(),
			new MailPoetDetector(),
			new MailchimpProcaptchaDetector(),
			new MECDetector(),
			new MetFormDetector(),
			new NinjaFormsDetector(),
			new OtterDetector(),
			new PasswordProtectedDetector(),
			new ProfileBuilderDetector(),
			new QuformDetector(),
			new ACFEDetector(),
			new BeaverBuilderDetector(),
			new BrevoDetector(),
			new DownloadManagerDetector(),
			new EasyDigitalDownloadsDetector(),
			new EssentialBlocksDetector(),
			new SpectraDetector(),
			new SupportCandyDetector(),
			new TutorLMSDetector(),
			new UltimateAddonsDetector(),
			new WordfenceDetector(),
			new WPDiscuzDetector(),
			new WPForoDetector(),
			new WooCommercePayPalPaymentsDetector(),
		];

		/**
		 * Filters the list of migration wizard detectors.
		 *
		 * @param SourceDetectorInterface[] $detectors Detector instances.
		 */
		$this->detectors = apply_filters( 'hcap_migration_wizard_detectors', $default_detectors );
	}

	/**
	 * Add a detector.
	 *
	 * @param SourceDetectorInterface $detector Detector instance.
	 *
	 * @return void
	 */
	public function add_detector( SourceDetectorInterface $detector ): void {
		$this->detectors[] = $detector;
	}

	/**
	 * Get all registered detectors.
	 *
	 * @return SourceDetectorInterface[]
	 */
	public function get_detectors(): array {
		return $this->detectors;
	}

	/**
	 * Run a full scan.
	 *
	 * @return ScanResult
	 */
	public function scan(): ScanResult {
		$all_results     = [];
		$scanned_sources = [];
		$skipped_sources = [];
		$incomplete      = [];

		foreach ( $this->detectors as $detector ) {
			$source_name = is_object( $detector ) ? get_class( $detector ) : 'Unknown';

			try {
				$source_name = $detector->get_source_name();

				if ( ! $detector->is_applicable() ) {
					$skipped_sources[] = $source_name;
					continue;
				}

				$results           = $detector->detect();
				$scanned_sources[] = $source_name;

				if ( $detector instanceof AbstractDetector && $detector->take_limit_reached() ) {
					$incomplete[] = $source_name;
				}
			} catch ( \Throwable $exception ) {
				$incomplete[] = $source_name;
				continue;
			}

			foreach ( $results as $result ) {
				if ( $result instanceof DetectionResult ) {
					$all_results[] = $result;
				}
			}
		}

		return new ScanResult( $all_results, $scanned_sources, $skipped_sources, $incomplete );
	}
}
