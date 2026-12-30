=== hCaptcha for WP ===
Contributors: hcaptcha, kaggdesign
Tags: captcha, hcaptcha, recaptcha, antispam, spam
Requires at least: 6.1
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 5.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The strongest CAPTCHA. Switch from reCAPTCHA and Turnstile for free.
Works with 60+ integrations: Contact Form 7, Elementor, WooCommerce, Divi, etc.

== Description ==

The strongest CAPTCHA. Switch from reCAPTCHA and Turnstile for free.

**Unique REST API protection:** In our October 2026 review of the 10 most-installed WordPress.org plugins tagged `captcha`, none offered this combination: hCaptcha protects selected content in WordPress REST post, page, collection, and search responses; requires hCaptcha for native REST comments; and blocks REST post-password attempts. Each safeguard applies when its corresponding protection is enabled.

A built-in Migration Wizard helps you move from Google reCAPTCHA or Cloudflare Turnstile to hCaptcha in just a few clicks.

[hCaptcha](https://www.hcaptcha.com/) is a drop-in replacement for reCAPTCHA that puts user privacy first.

Need to keep out bots? hCaptcha protects privacy while offering better protection against spam and abuse. Help build a better web.

hCaptcha for WP [makes security easy](https://www.hcaptcha.com/integration-hcaptcha-for-wp) with broad integration support, detailed analytics, and strong protection. Start protecting logins, forms, and more in minutes.

== Benefits ==

* **Privacy First:** hCaptcha is designed to protect user privacy. It doesn't retain or sell personal data, unlike platforms that **g**ather, **o**wn, and m**o**netize **gl**obal b**e**havior.
* **Better Security:** hCaptcha offers better protection against bots and abuse than other anti-abuse systems.
* **Easy to Use:** hCaptcha is easy to install and use with WordPress and popular plugins.
* **Broad Integration:** hCaptcha works with WordPress Core, WooCommerce, Contact Form 7, Elementor, and over 60 other plugins and themes.

== Features ==

**Highlights**

* **Migration Wizard:** Migrate from Google reCAPTCHA or Cloudflare Turnstile to hCaptcha in just a few clicks.
* **Built-in Anti-Spam:** Honeypot fields and minimum submit time catch bots before the hCaptcha challenge, reducing friction for real users.
* **Detailed Analytics:** Get detailed analytics on hCaptcha events and form submissions.
* **AI-Ready Security:** Selected security actions are exposed via the WordPress Abilities API for automation and AI-driven workflows.
* **Pro and Enterprise:** Supports Pro and Enterprise versions of hCaptcha.
* **No Challenge Modes:** 99.9% passive and passive modes in Pro and Enterprise versions reduce user friction.
* **Protect Site Content:** Protects selected site URLs from bots with hCaptcha. Works best with Pro 99.9% passive mode.
* **REST API Protection:** Keeps protected posts and pages out of WordPress REST responses and search, verifies native REST comments, and blocks REST post-password attempts when the corresponding protections are enabled.
* **Logged-in Users:** Optionally turn off hCaptcha for logged-in users.
* **Delayed API Loading:** Load the hCaptcha API instantly or on user interaction for zero page loading impact.
* **IP Access Control:** Allowlist trusted IPs to skip hCaptcha and denylist abusive IPs to block form submissions.
* **Country Access Control:** Allowlist or denylist countries to control where hCaptcha protections apply.
* **Multisite Support:** Sync hCaptcha settings across a Multisite Network.

**Anti-Spam**

* **Honeypot Protection:** A hidden field catches bots before they reach the hCaptcha challenge, reducing friction for real users.
* **Minimum Submit Time:** Blocks instant form submissions from automated scripts.
* **IP Denylist:** Block abusive IPs from submitting any protected form.
* **Country Blocking:** Restrict form submissions by country to stop region-specific spam campaigns.

**Customization**

* **Language Support:** Supports multiple languages.
* **Custom Themes:** Customize the appearance of hCaptcha to match your site.
* **Custom Themes Editor:** Edit custom themes directly in the plugin.
* **Login Compatibility:** Compatible with all major hide login, custom login, and 2FA login plugins.
* **Login Attempts:** Protect your site from brute force attacks.

**Ease of Use**

* **Test Modes:** Use hCaptcha in live and Pro/Enterprise test modes.
* **Activation and Deactivation:** Activate and deactivate plugins and themes with hCaptcha in one click.
* **Forced Verification:** Optionally force hCaptcha verification before form submission.
* **Check Config:** Check hCaptcha configuration before saving keys and settings.
* **Auto-Verification:** Automatically verify custom forms.
* **Standard Sizes and Themes:** Choose the size and theme of the hCaptcha widget.

== How hCaptcha Works ==

The purpose of a CAPTCHA is to distinguish between people and machines via a challenge-response test and thus increase the cost of spamming or otherwise abusing websites by keeping out bots.

To use this plugin, install it and enter your sitekey and secret in the Settings → hCaptcha menu after signing up on hCaptcha.com.

[hCaptcha Free](https://www.hcaptcha.com/) lets websites block bots and other forms of abuse via humanity challenges.

[hCaptcha Pro](https://www.hcaptcha.com/pro) goes beyond the free hCaptcha service with advanced machine learning to reduce the challenge rate, delivering high security and low friction along with more features like UI customization.

[hCaptcha Enterprise](https://www.hcaptcha.com/) delivers a complete advanced security platform, including fraud protection and more to address both human and automated abuse.

== Screenshots ==

1. hCaptcha on a Contact Form 7 form.
2. Select a Contact Form 7 reCAPTCHA integration in the Migration Wizard.
3. Protected content.
4. WooCommerce Login/Register page.
5. Contact Form 7 live form in the admin editor.
6. WordPress login protected by hCaptcha.
7. Elementor Pro Form in admin editor.
8. hCaptcha on an Elementor Pro form.
9. General settings page.
10. Anti-Spam settings page.
11. Choose which forms to protect in the Integrations tab.
12. Activating plugin from the Integrations' settings page.
13. An hCaptcha challenge on the WordPress login page.
14. (Optional) Local Forms statistics.
15. (Optional) Local Events statistics.

== Installation ==

Sign up at [hCaptcha.com](https://www.hcaptcha.com/) to get your sitekey and secret, then:

1. Install hCaptcha either via the WordPress.org plugin repository (best) or by uploading the files to your server. ([Upload instructions](https://www.wpbeginner.com/beginners-guide/step-by-step-guide-to-install-a-wordpress-plugin-for-beginners/))
2. Activate the hCaptcha plugin on the Plugins admin page
3. Enter your site key and secret on the Settings→hCaptcha→General page
4. Enable desired Integrations on the Settings→hCaptcha→Integrations page

== Frequently Asked Questions ==

= How do I use Protect Content with a page cache or CDN? =

Exclude protected URLs from shared page caches, including any CDN or reverse proxy. Bypass caching for requests with the `hcaptcha_content_protection` or `hcaptcha_content_protection_session` cookie. Purge existing entries at every cache layer when you enable Protect Content, change its rules, or update the plugin. A cache hit can serve an old page before WordPress runs.

= What does Protect Content cover? =

A visitor has to pass a challenge before a page at a protected URL opens. Until then, the text of this page is also hidden in search results, archives, feeds, embeds, comments and the REST API.

Links to this page are hidden in menus and page lists too. If visitors need a link, put it in the text of an open page.

A theme or a plugin can still show parts of this text, for example an excerpt, on another page. WordPress does not apply filters to a list that comes from `get_posts()` or from a direct database query. Add the URL of the page with such a list to the protected URLs, or ask the developer to pass `'suppress_filters' => false` to `get_posts()`.

Protect Content keeps bots away from public content. It is not a replacement for access rules: anyone who passes the challenge can read the page.

= How do I use the hCaptcha plugin? =

The hCaptcha plugin supports WordPress core and many plugins with forms automatically. You should select the supported forms on the hCaptcha Integrations settings page.

For non-standard cases, you can use the `[hcaptcha]` shortcode provided by the plugin.

For example, we support Contact Forms 7 automatically. However, sometimes a theme can modify the form. In this case, you can manually add the `[cf7-hcaptcha]` shortcode to the CF7 form.

To make hCaptcha work, the shortcode must be inside the <form ...> ... </form> tag.

= How do I protect WordPress and frontend login forms? =

Each login integration has its own protection setting. On Settings → hCaptcha → Integrations, WP Core → Login Form controls the standard WordPress login form, and Elementor Pro → Login controls Elementor Pro login widgets.

For maximum login protection, enable protection on all login forms available on your site, including the standard WordPress form and any frontend login forms you use.

Both forms can submit to `wp-login.php`. Sharing this address does not combine their protection settings:

<pre>
WordPress setting | Elementor Pro setting | WordPress login | Elementor Pro login
----------------- | --------------------- | --------------- | -------------------
On                | On                    | Protected       | Protected
On                | Off                   | Protected       | Unprotected
Off               | On                    | Unprotected     | Protected
Off               | Off                   | Unprotected     | Unprotected
</pre>

To protect both forms, turn on both settings. Mixed configurations, with protection enabled for some login forms and disabled for others, are not recommended because disabled forms remain available without CAPTCHA verification.

Protected forms follow the Login Attempts Before hCaptcha setting, so a challenge is not necessarily required on every login attempt.

= How do I add hCaptcha to an Elementor Pro form? =

Enable Elementor Pro → Form and Atomic Form on the Settings → hCaptcha → Integrations page. In the Elementor editor, add a field to a regular Form widget and set its Type to hCaptcha. For an Atomic Form, drag the hCaptcha element from the Atomic Form group into the form. Save the page. Add hCaptcha to each form you want to protect; it is not inserted automatically.

= How do I migrate from reCAPTCHA or Turnstile? =

Go to Settings → hCaptcha → Tools and use the Migration Wizard.

It scans your site for existing CAPTCHA providers, shows what can be migrated, and applies the changes in one click.

= How do I use the new AI / Abilities features? =

hCaptcha exposes selected security actions via the WordPress Abilities API for use with automation tools, WP-CLI, and AI agents, making it suitable for agencies managing multiple WordPress sites. Requires WordPress 6.9 or newer.

The typical workflow consists of two steps: inspect threats and block offenders.

** 1. Inspect recent threat activity **

You can request an aggregated threat snapshot for a given time window.

Using WP-CLI:

`
wp ability run hcaptcha/get-threat-snapshot --input='{"window":"55d"}' --user=admin
`

Using REST API (authenticated):

`
curl --globoff -u "USER:APP_PASSWORD" \
"https://example.com/wp-json/wp-abilities/v1/abilities/hcaptcha/get-threat-snapshot/run?input[window]=55d"
`

The response includes:
* overall metrics (total requests, failure rate)
* confidence and top error vectors
* breakdown by error type and form source
* a list of top offenders (if present)

Example (simplified):
`
{
  "metrics": { "total": 353, "failed": 215, "fail_rate": "0.61" },
  "signals": { "confidence": "high", "top_vectors": ["empty", "spam"] },
  "breakdown": {
    "errors": { "empty": 160, "spam": 16 },
    "offenders": [
      {
        "offender_id": "a1376a016c4156933c4d49b0bc56fa01",
        "type": "ip",
        "count": 2
      }
    ]
  }
}
`

** 2. Block abusive offenders **

If an offender appears suspicious, you can block it using its offender_id.

Using WP-CLI:

`
wp ability run hcaptcha/block-offenders \
--input='{"offender_ids":["a1376a016c4156933c4d49b0bc56fa01"]}' \
--user=admin
`

Using REST API (authenticated):
`
curl --globoff -u "USER:APP_PASSWORD" \
"https://example.com/wp-json/wp-abilities/v1/abilities/hcaptcha/block-offenders/run?input[offender_ids][]=a1376a016c4156933c4d49b0bc56fa01"
`

Example response:

`
{
  "blocked": ["a1376a016c4156933c4d49b0bc56fa01"],
  "effective_until": "2026-01-01T22:22:09Z"
}
`

** What is offender_id? **

`offender_id` is a stable hash of the IP address.
Raw IP addresses are never exposed to automation clients or AI agents.

This allows privacy-safe analysis and blocking, while still enabling deterministic enforcement.

** Can AI agents use this automatically? **

Yes.
You can point an AI agent to a WordPress site with Abilities enabled and instruct it to:
* discover available abilities
* collect threat statistics
* decide whether activity looks abusive
* block the most active offenders

Internally, the agent performs the same commands shown above (`wp ability list`, `get-threat-snapshot`, `block-offenders`).

** 3. Export plugin settings **

You can export current plugin settings as JSON (optionally including keys) for backup or migration.

Using WP-CLI:

`
wp ability run hcaptcha/export-settings --include_keys --user=admin
`

Using REST API (authenticated):

`
curl --globoff -u "USER:APP_PASSWORD" \
"https://example.com/wp-json/wp-abilities/v1/abilities/hcaptcha/export-settings/run?input[include_keys]=1"
`

** 4. Import plugin settings **

Import settings from a JSON file path with WP-CLI or send the exported settings payload in a REST request. Use `allow_keys` to apply the keys block and `dry_run` to validate without saving.

Using WP-CLI:

`
wp ability run hcaptcha/import-settings --allow_keys --user=igor --input_file=1.json
`

Using REST API (authenticated):

`
curl -u "USER:APP_PASSWORD" \
  -H "Content-Type: application/json" \
  -d '{"input":{"payload":{"meta":{"plugin":"hCaptcha for WP","schema_version":"1.0"},"settings":{"theme":"light"}},"dry_run":true}}' \
  "https://example.com/wp-json/wp-abilities/v1/abilities/hcaptcha/import-settings/run"
`

= WP-CLI commands for exporting and importing settings =

The plugin also adds the `wp hcaptcha export` and `wp hcaptcha import` commands.

**Export settings**

```
wp hcaptcha export --pretty > hcaptcha-settings.json
wp hcaptcha export --include-keys --file=./hcaptcha-settings.json
```

Parameters:
* `--include-keys` — include the `site_key` and `secret_key` values.
* `--pretty` — pretty-print JSON for readability.
* `--file=<path>` — write JSON to a file instead of STDOUT.

**Import settings**

```
wp hcaptcha import ./hcaptcha-settings.json
wp hcaptcha import ./hcaptcha-settings.json --dry-run
wp hcaptcha import ./hcaptcha-settings.json --allow-keys
```

Parameters:
* `--dry-run` — validate the JSON without saving.
* `--allow-keys` — allow importing keys from the `keys` block.

= You don't support plugin X. How can I get support for it added? =

[Open a PR on GitHub](https://github.com/hCaptcha/hcaptcha-wordpress-plugin): or just email the authors of plugin X. Adding hCaptcha support is typically quite a quick task for most plugins.

= Does the [hcaptcha] shortcode have arguments? =

Full list of arguments:

`
[hcaptcha action="my_hcap_action" name="my_hcap_name" auto="true|false" ajax="true|false" force="true|false" theme="light|dark|auto" size="normal|compact|invisible" honeypot="true|false"]
`

The shortcode adds not only the hCaptcha div to the form but also a nonce field. You can set your own nonce action and name. For this, use arguments in the shortcode:

`
[hcaptcha action="my_hcap_action" name="my_hcap_name"]
`

and in the verification:

`
$result = \HCaptcha\Helpers\API::verify_post( 'my_hcap_name', 'my_hcap_action' );
`

For the explanation of the auto="true|false" argument, see the section *"How to automatically verify an arbitrary form"*. By default, `auto="false"`.

The argument force="true|false" allows forcing verification of hCaptcha widget before submitting the form. By default, `force="false"`.

The argument size="normal|compact|invisible" allows setting the size of hCaptcha widget. By default, `size="normal"`.

The argument honeypot="true|false" allows enabling or disabling the honeypot for the shortcode form. By default, it follows the global Honeypot setting.

= How to add hCaptcha to an arbitrary form =

First, add the hCaptcha snippet to the form.

If you create the form as an HTML block in the post content, insert the shortcode `[hcaptcha]` inside it. It may look like this:

`
<form method="post">
	<input type="text" name="test_input">
	<input type="submit" value="Send">
    [hcaptcha]
</form>
`

If you create the form programmatically, insert the following statement inside it:

`
?>
<form method="post">
	<input type="text" name="test_input">
	<input type="submit" value="Send">
    <?php echo do_shortcode( '[hcaptcha]' ); ?>
</form>
<?php
`

Secondly, verify the result of hCaptcha challenge.

`
$result = \HCaptcha\Helpers\API::verify_request();

if ( null !== $result ) {
    echo esc_html( $result );
    // Block processing of the form.
}
`

= How to honor per-form protection exemptions in custom handlers =

Custom verification helpers always require a valid CAPTCHA response unless the server supplies the expected form identity. To honor a per-form `hcap_protect_form` exemption, pass the same server-selected `source` and `form_id` used to render the widget: `API::verify_post( $nonce_name, $nonce_action, $expected_id )`, `API::verify_post_html( $nonce_name, $nonce_action, $expected_id )`, or `API::verify_post_data( $nonce_name, $nonce_action, $post_data, $expected_id )`. For `API::verify_request()` and `API::verify()`, use the entry's `expected_id` key. Derive that identity from the native form being processed, independently of the submitted `hcaptcha-widget-id`.

When a handler cannot identify the submitted form independently, set `mandatory` to `true` in the arguments passed to `HCaptcha::form()` or `HCaptcha::form_display()`. This keeps the required challenge and nonce visible even when a per-form exemption is configured. Asgaros, Passster, and PayPal order creation use this mode; PayPal also requires the checkout widget it shares. Icegram's generic form without a native form ID requires the challenge too. Other forms with a matching server-selected identity retain their per-form exemptions.

= How to automatically verify an arbitrary form =

Arbitrary user forms can be verified easily. Just add `auto="true"` or `auto="1"` to the shortcode:

`
[hcaptcha auto="true"]
`

and insert this shortcode into your form.

Auto-verification works with forms sent by POST on frontend only. It works with forms in the post content and in widgets.

A form with the widget is verified at any address of the site. A request without the fields of the widget is rejected only at the address of the post or page that has the form. If your code accepts the form at any address, it must verify the response itself with `\HCaptcha\Helpers\API::verify_post()`.

You can add also `force="true"` or `force="1"` argument to prevent sending a form without checking the hCaptcha.

`
[hcaptcha auto="true" force="true"]
`

Arbitrary forms can also be submitted via AJAX using the `ajax` argument. For backward compatibility, the shortcode enables automatic verification when `ajax="true"` is set and `auto` is omitted.

`
[hcaptcha ajax="true"]
`

If your code verifies the form itself, use `[hcaptcha ajax="true" auto="false"]`. The same applies to `HCaptcha::form()` in PHP: specify `auto=false` to use AJAX submission with your own verifier.

= How to block hCaptcha entirely on a specific page? =

hCaptcha starts early, so you cannot use standard WP functions to determine the page. For instance, to block it on `my-account` page, add the following code to your plugin's (or mu-plugin's) main file. This code won't work being added to a theme's functions.php file.

`
/**
 * Filter hCaptcha activation flag.
 *
 * @param bool|mixed $activate The activate flag.
 *
 * @return bool
 */
function my_hcap_activate( $activate ): bool {
  $activate = (bool) $activate;

  $url = isset( $_SERVER['REQUEST_URI'] ) ?
    filter_var( wp_unslash( $_SERVER['REQUEST_URI'] ), FILTER_SANITIZE_FULL_SPECIAL_CHARS ) :
    '';

  if ( '/my-account/' === $url ) {
    return false;
  }

  return $activate;
}

add_filter( 'hcap_activate', 'my_hcap_activate' );
`

= Why is Adaptive Pricing of Stripe turned off at the WooCommerce checkout? =

With Adaptive Pricing, Stripe starts the payment session when a visitor opens the page, before hCaptcha is solved. The plugin turns this feature off while hCaptcha protects the WooCommerce checkout or the Pay for Order page. The prices are then shown in the currency of the store.

If you need Adaptive Pricing more than this protection, add the following code to your plugin's (or mu-plugin's) main file:

`
add_action(
  'init',
  static function () {
    // WooCommerce Stripe Gateway.
    remove_filter( 'wc_stripe_is_adaptive_pricing_supported', '__return_false' );

    // Payment Plugins for Stripe WooCommerce.
    remove_filter( 'wc_stripe_adaptive_pricing_is_available', '__return_false' );
  }
);
`

= How do I block hCaptcha scripts everywhere except on a specific page? =

As an example, to block hCaptcha scripts everywhere except on the `contact` page:

`
/**
 * Filter hCaptcha print hCaptcha scripts status.
 *
 * @param bool|mixed $status Current print status.
 *
 * @return bool
 */
function my_hcap_print_hcaptcha_scripts( $status ): bool {
  if ( is_page( 'contact' ) ) {
    return (bool) $status;
  }

  return false;
}

add_filter( 'hcap_print_hcaptcha_scripts', 'my_hcap_print_hcaptcha_scripts' );
`

= How do I keep hCaptcha inline styles and DNS prefetch on just one page? =

This example removes the inline styles and the DNS prefetch hint from every page except `contact`.
The hCaptcha scripts and API loader still run wherever a protected form appears.

`
/**
 * Block inline styles.
 *
 * @return void
 */
function hcap_block_inline_styles() {
	if ( is_page( 'contact' ) ) {
		return;
	}

	$hcaptcha = hcaptcha();

	remove_action( 'wp_head', [ $hcaptcha, 'print_inline_styles' ] );
	remove_filter( 'wp_resource_hints', [ $hcaptcha, 'prefetch_hcaptcha_dns' ] );
}

add_action( 'wp_head', 'hcap_block_inline_styles', 0 );
`

= Skipping hCaptcha verification on a specific form =

The plugin has a filter to skip adding and verifying hCaptcha on a specific form. The filter receives three parameters: current protection status ('true' by default), source, and form_id.

The source is the plugin's slug (like 'directory/main-plugin-file.php'), the theme name (like 'Avada') or the WordPress core (like 'WordPress').

The form_id is the form_id for plugins like Gravity Forms or WPForms, the post id for comments, or a general name of the form when the form does not have an id (like WordPress core login form).

Filter arguments for some plugins/forms are listed below.

Affiliates
`$source: 'affiliates/affiliates.php'`
`$form_id: 'login' or 'register'`

Back In Stock Notifier
`$source: 'back-in-stock-notifier-for-woocommerce/cwginstocknotifier.php'`
`$form_id: product_id`

BBPress
`$source: 'bbpress/bbpress.php'`
`$form_id: 'new_topic', 'reply', 'login', 'register' or 'lost_password'`

Beaver Builder
`$source: 'bb-plugin/fl-builder.php'`
`$form_id: 'contact', 'login' or 'subscribe'`

Blocksy
`$source: 'blocksy'`
`$form_id: 'newsletter-subscribe', '$layer["__id"]', or 'product_id`

Brizy
`$source: 'brizy/brizy.php'`
`$form_id: 'form'`

BuddyPress
`$source: 'buddypress/bp-loader.php'`
`$form_id: 'create_group' or 'register'`

These forms also cover members and groups created via the BuddyPress REST API. Only users with the `bp_moderate` capability can create them without hCaptcha. An application password does not remove the check, as any member can have one. To let a trusted application create members or groups, return `false` from the filter for its requests: check `rest_get_authenticated_app_password()` and the current user.

Classified Listing
`$source: 'classified-listing/classified-listing.php'`
`$form_id: 'contact', 'login', 'lost_password' or 'register'`

Divi
`$source: 'Divi'`
`$form_id: post_id for comment form, 'contact', 'email_optin', or 'login'`

Download Manager
`$source: 'download-manager/download-manager.php'`
`$form_id: post_id of the download item, 'login' or 'register'`

Easy Digital Downloads
`$source: 'easy-digital-downloads/easy-digital-downloads.php'`
`$form_id: 'checkout', 'login', 'lost_password' or 'register'`

Elementor Pro
`$source: 'elementor-pro/elementor-pro.php'`
`$form_id: Form ID set for the form Content->Additional Options or 'login'`

Events Manager
`$source: 'events-manager/events-manager.php'`
`$form_id: event_id`

Icegram Express (including Max)
`$source: [ 'email-subscribers-premium/email-subscribers-premium.php', 'email-subscribers/email-subscribers.php' ]`
`$form_id: form_id`

Customer Reviews for WooCommerce
`$source: 'customer-reviews-woocommerce/ivole.php'`
`$form_id: review or q&a`

Jetpack
`$source: 'jetpack/jetpack.php'`
`$form_id: 'contact_$form_hash'`

Kadence Form
`$source: 'kadence-blocks/kadence-blocks.php'`
`$form_id: post_id`

Kadence Advanced Form
`$source: 'kadence-blocks/kadence-blocks.php'`
`$form_id: form_id`

LearnDash
`$source: 'sfwd-lms/sfwd_lms.php'`
`$form_id: 'login', 'lost_password' or 'register'`

LearnPress
`$source: 'learnpress/learnpress.php'`
`$form_id: 'checkout', 'login' or 'register'`

These forms also cover login, registration and checkout via the LearnPress REST API. To let your own mobile app in, see "How do I let my LearnPress mobile app work without hCaptcha?"

Login/Signup Popup
`$source: 'easy-login-woocommerce/xoo-el-main.php'`
`$form_id: 'login', or 'register'`

MemberPress
`$source: 'memberpress/memberpress.php'`
`$form_id: 'login', 'lost_password' or 'register'`

Modern Events Calendar Pro
`$source: 'modern-events-calendar/mec.php'`
`$form_id: event_id for a booking, 0 for a new event or 'fes-{event_id}' for editing an event`

Passster
`$source: 'content-protector/content-protector.php'`
`$form_id: area_id`

Password Protected
`$source: 'password-protected/password-protected.php'`
`$form_id: 'protect'`

Profile Builder
`$source: 'profile-builder/index.php'`
`$form_id: 'login', 'lost_password' or 'register'`

Simple Membership
`$source: 'simple-membership/simple-wp-membership.php'`
`$form_id: 'login', 'lost_password' or 'register'`

Subscriber
`$source: 'subscriber/subscriber.php'`
`$form_id: 'form'`

Support Candy
`$source: 'supportcandy/supportcandy.php'`
`$form_id: 'form', 'login', 'register', 'profile' or 'upload'`

Theme My Login
`$source: 'theme-my-login/theme-my-login.php'`
`$form_id: 'login', 'lost_password' or 'register'`

Tutor LMS
`$source: 'tutor/tutor.php'`
`$form_id: 'checkout', ''login', 'lost_password' or 'register'`

Ultimate Addons
`$source: 'ultimate-elementor/ultimate-elementor.php'`
`$form_id: 'login' or 'register'`

Ultimate Member
`$source: 'ultimate-member/ultimate-member.php'`
`$form_id: form_id or 'password'`

UsersWP
`$source: 'userswp/userswp.php'`
`$form_id: 'forgot', 'login' or 'register'`

WooCommerce Germanized
`$source: 'woocommerce-germanized/woocommerce-germanized.php'`
`$form_id: 'return_request'`

WooCommerce Wishlist
`$source: 'woocommerce-wishlists/woocommerce-wishlists.php'`
`$form_id: 'form'`

wpDiscuz
`$source: 'wpdiscuz/class.WpdiscuzCore.php'`
`$form_id: post_id`

WPForms
`$source: 'wpforms-lite/wpforms.php' or 'wpforms/wpforms.php'`
`$form_id: form_id`

wpForo
`$source: 'wpforo/wpforo.php'`
`$form_id: 'login', 'register', 'lost_password', 'new_topic' for a new topic or the numeric topicid from 'data-topicid' for a reply`

Wordfence Login Security
`$source: 'wordfence-login-security/wordfence-login-security.php'`
`$form_id: 'login'`

Wordfence Security
`$source: 'wordfence/wordfence.php'`
`$form_id: 'login'`

WordPress Core
`$source: 'WordPress'`
`$form_id: post_id for comment form, 'login', 'lost_password', 'password_protected', or 'register'`

WooCommerce
`$source: 'woocommerce/woocommerce.php'`
`$form_id: 'checkout', 'login', 'lost_password', 'order_pay', 'order_tracking', or 'register'`

Enable **WooCommerce → Pay for Order Form** in the Integrations tab to protect payment links for existing orders. The same setting covers Store API payments to `POST /wc/store/v1/checkout/{id}`. Custom storefronts using this endpoint must copy `hcaptcha-widget-id`, `h-captcha-response`, `hcaptcha_wc_order_pay_nonce`, and any enabled anti-spam fields from the rendered payment form into the top level of the request body.

Below is an example of how to skip the hCaptcha widget on a Gravity Form with id = 1.

`
/**
 * Filters the protection status of a form.
 *
 * @param string|mixed $value   The protection status of a form.
 * @param string[]     $source  Plugin(s) serving the form.
 * @param int|string   $form_id Form id.
 *
 * @return bool
 */
function hcap_protect_form_filter( $value, $source, $form_id ): bool {
  $value = (bool) $value;

  if ( ! in_array( 'gravityforms/gravityforms.php', $source, true ) ) {
    // The form is not sourced by Gravity Forms plugin.
    return $value;
  }

  if ( 1 !== (int) $form_id ) {
    // The form has id !== 1.
    return $value;
  }

  // Turn off protection for a Gravity form with id = 1.
  return false;
}

add_filter( 'hcap_protect_form', 'hcap_protect_form_filter', 10, 3 );
`

= How can I show the hCaptcha widget instantly? =

The plugin loads the hCaptcha script with a delay until user interaction: mouseenter, click, scroll, or touch. This significantly improves Google Pagespeed Insights score.

To load the hCaptcha widget instantly, you can use the following filter:

`
/**
 * Filters delay time for hCaptcha API script.
 *
 * Any negative value will prevent the API script from loading at all,
 * until user interaction: mouseenter, click, scroll, or touch.
 * This significantly improves Google Pagespeed Insights score.
 *
 * @param int|mixed $delay Number of milliseconds to delay hCaptcha API script.
 *                         Any negative value means delay until user interaction.
 */
function my_hcap_delay_api( $delay ): int {
  return 0;
}

add_filter( 'hcap_delay_api', 'my_hcap_delay_api' );
`

= How can I load the hCaptcha API script only when a specific element is visible? =

To load the hCaptcha API script only when a WordPress comment form is visible, you can use the followign filter:

`
/**
 * Filters delay API selector.
 *
 * When set, the hcaptcha.js script will be loaded only when the specified element is visible.
 * This can improve page load performance by deferring the API script until it's necessary.
 *
 * @param string|mixed $delay_api_selector CSS selector of the element to observe.
 */
add_filter( 'hcap_delay_api_selector', static function ( $delay_api_selector ) {
	$delay_api_selector = (string) $delay_api_selector;

	if ( is_admin() || is_login() ) {
		return $delay_api_selector;
	}

	$selectors = [
		'.comment-form', // WP comment form.
		'.elementor-form', // Elementor Pro.
		'.wpcf7-form', // Contact Form 7.
		'.fluentform, .frm-fluent-form', // Fluent Forms.
		'.nf-form-cont', // Ninja Forms.
		'.es_subscription_form, .es-form-field-container, .ig_popup', // Icegram Express Forms.
		'.cr-reviews-ajax-reviews, .cr-qna-block', // Customer Reviews.
	];

	return implode( ', ', $selectors );
} );
`

= How can I delay the hCaptcha API script until a custom event? =

By default, the API follows the delay configured in the plugin settings. Use the `hcap_delay_api_event` filter to wait for interaction with a protected form or for a custom event.

Return `true` to use the built-in trigger. It loads the API after pointer or keyboard interaction with a protected form. Tab navigation into the form is supported, while programmatic focus is ignored. The trigger also supports forms built with containers, such as Back In Stock Notifier and Simple Download Monitor.

`
add_filter( 'hcap_delay_api_event', '__return_true' );
`

Non-empty strings remain custom event names. In that mode, hCaptcha waits for `hCaptchaBeforeAPI`, then listens for the returned event on `document`. The integration is responsible for dispatching the event:

`
add_filter(
  'hcap_delay_api_event',
  static function (): string {
    return 'my-consent-event';
  }
);

// Later:
// document.dispatchEvent( new CustomEvent( 'my-consent-event' ) );
`

= How to set hCaptcha language programmatically? =

With Auto-Detect selected, the plugin uses the current WordPress locale to choose a supported hCaptcha language. If no language matches, the plugin omits the `hl` parameter and lets hCaptcha choose the language. An explicit language setting takes precedence over Auto-Detect.

On multilingual sites, use the `hcap_language` filter to override the setting for the current page.

`
/**
 * Filters hCaptcha language.
 *
 * @param string|mixed $language Language.
 */
function my_hcap_language( $language ): string {
  $language = (string) $language;

  // Detect page language and return it.
  $page_language = 'some lang'; // Detection depends on the multilingual plugin used.

  return $page_language;
}

add_filter( 'hcap_language', 'my_hcap_language' );
`

= How can I customize hCaptcha parameters for an individual widget? =

Use the `hcap_widget_params` filter. It supports `sitekey`, `theme`, `size`, `hl`, `tabindex`, `callback`, `expired-callback`, `chalexpired-callback`, `open-callback`, `close-callback`, `error-callback`, and Enterprise `orientation`. The success callback runs after the plugin's internal callback so it does not replace form handling.

`
/**
 * Filters hCaptcha render parameters for an individual widget.
 *
 * @param array $params hCaptcha render parameters.
 * @param array $args   Validated hCaptcha form arguments, including the form id.
 */
add_filter(
  'hcap_widget_params',
  static function ( array $params, array $args ): array {
    $params['tabindex']         = 0;
    $params['expired-callback'] = 'myHCaptchaExpired';

    // Enterprise only.
    $params['orientation'] = 'landscape';

    return $params;
  },
  10,
  2
);
`

= How can I display the disclosure for invisible hCaptcha? =

The disclosure is disabled by default. Enable it with the `hcap_print_invisible_disclosure` filter. The standard disclosure is printed next to each widget whose effective size is `invisible`; visible widgets are not affected.

`
add_filter( 'hcap_print_invisible_disclosure', '__return_true' );
`

= How to denylist certain IPs =

You can use the following filter. It should be added to your plugin's (or mu-plugin's) main file. This filter won't work being added to a theme's functions.php file.

`
/**
 * Filter the user IP to check if it is denylisted.
 * For denylisted IPs, any form submission fails.
 *
 * @param bool|mixed $denylisted Whether IP is denylisted.
 * @param string     $ip         IP.
 *
 * @return bool
 */
function my_hcap_denylist_ip( $denylisted, $ip ): bool {
  $denylisted = (bool) $denylisted;

  // Denylist some IPs.
  if ( '8.8.8.8' === $ip ) {
    return true;
  }

  return $denylisted;
}

add_filter( 'hcap_blacklist_ip', 'my_hcap_denylist_ip', 10, 2 );
`

= How does hCaptcha determine the visitor IP address? =

hCaptcha uses `REMOTE_ADDR` by default. If your site is behind a trusted proxy or CDN, go to Settings → hCaptcha → Anti-Spam → Access Control and select only the IP headers your edge service overwrites or strips from direct client requests.

Forwarding headers such as `X-Forwarded-For`, `CF-Connecting-IP`, and `X-Real-IP` can be spoofed when they pass through from the browser unchanged. Do not enable a header unless your hosting stack makes it trustworthy before WordPress receives the request.

On upgrade, custom `hcap_trusted_address_headers` filters are migrated into this setting. Otherwise the setting starts empty and an admin notice asks you to review it.

= How to allowlist certain IPs =

You can use the following filter. It should be added to your plugin's (or mu-plugin's) main file. This filter won't work being added to a theme's functions.php file.

`
/**
 * Filter user IP to check if it is allowlisted.
 * For allowlisted IPs, hCaptcha will not be shown.
 *
 * @param bool|mixed $allowlisted Whether IP is allowlisted.
 * @param string     $ip          IP.
 *
 * @return bool
 */
function my_hcap_allowlist_ip( $allowlisted, $ip ): bool {
  $allowlisted = (bool) $allowlisted;

  // Allowlist local IPs.
  if ( false === $ip ) {
    return true;
  }

  // Allowlist some other IPs.
  if ( '1.1.1.1' === $ip ) {
    return true;
  }

  return $allowlisted;
}

add_filter( 'hcap_whitelist_ip', 'my_hcap_allowlist_ip', 10, 2 );
`

= How do I let my LearnPress mobile app work without hCaptcha? =

Bots can use the REST API instead of a form. So when the LearnPress forms are protected, a mobile app also needs hCaptcha to log in, register a student or place an order. An app that does not show hCaptcha gets the `invalid_hcaptcha` error.

If it is your own app, let it send a secret key in the `X-My-App-Key` header. Add the same key to the `wp-config.php` file:

`
define( 'MY_APP_KEY', '' ); // Put a long random string between the quotes.
`

Then turn off the protection for requests with this key:

`
/**
 * Filters the protection status of a form.
 *
 * @param string|mixed $value   The protection status of a form.
 * @param string[]     $source  Plugin(s) serving the form.
 * @param int|string   $form_id Form id.
 *
 * @return bool
 */
function my_hcap_trusted_app( $value, $source, $form_id ): bool {
  $value = (bool) $value;

  if ( ! in_array( 'learnpress/learnpress.php', $source, true ) ) {
    // The form is not sourced by LearnPress plugin.
    return $value;
  }

  $key = (string) wp_unslash( $_SERVER['HTTP_X_MY_APP_KEY'] ?? '' );

  if ( ! defined( 'MY_APP_KEY' ) || '' === $key || ! hash_equals( MY_APP_KEY, $key ) ) {
    // The request is not from our app.
    return $value;
  }

  // Turn off protection for our app.
  return false;
}

add_filter( 'hcap_protect_form', 'my_hcap_trusted_app', 10, 3 );
`

Anyone who has the key can skip hCaptcha. Do not publish the key, and replace it if bots start to use it: a key can be extracted from an app installed on a phone.

= How do I change the appearance of the admin menu? =

Starting from 4.1.0, the admin menu was moved to the top level with subpages.

You can customize this by returning it to the previous location in the admin Settings section or tweaking its appearance.

To do this, use the following filter to your plugin's (or mu-plugin's) main file. This code won't work being added to a theme's functions.php file.

`
/**
 * Filter the settings system initialization arguments.
 *
 * @param array|mixed $args Settings system initialization arguments.
 */
function hcap_settings_init_args_filter( $args ): array {
  $args = (array) $args;

  $args['mode'] = 'tabs';

  return $args;
}

add_filter( 'hcap_settings_init_args', 'hcap_settings_init_args_filter' );
`

`$args` array has the following fields:

`mode`: 'pages' or 'tabs' (default 'pages') — the appearance of the admin menu;
`parent`: a string — the parent menu item. Default '' for 'pages' mode and 'options-general.php' for 'tabs' mode;
`position`: a number — the position of the menu item. Default 58.990225 for 'pages' mode. It Has no effect on 'tabs' mode;

= Where do I report security bugs found in this plugin? =

Please report security vulnerabilities by email to:

**security@hcaptcha.com**

When reporting a vulnerability, please include as much information as possible to help us reproduce and investigate the issue, such as:

- A clear description of the vulnerability
- Steps to reproduce
- Proof-of-concept or exploit code (if available)
- Affected versions

We will review your report and respond as quickly as possible.

= Where can I get more information about hCaptcha? =

Please see our [website](https://hcaptcha.com/).

= How can I rerun the setup wizard? =

Use the plugin-generated "Restart wizard" onboarding link from the admin area. Onboarding setup URLs are nonce-protected and should not be crafted manually.

== Privacy Notices ==

hCaptcha is designed to comply with privacy laws in every country, including GDPR, LGPD, CCPA, and more.

For example, hCaptcha has been certified under ISO 27001 and 27701 and is enrolled in the EU-US, UK-US, and Swiss-US Data Privacy Framework for GDPR compliance.

Details are available at [www.hcaptcha.com/certifications](https://www.hcaptcha.com/certifications) and [www.hcaptcha.com/gdpr](https://www.hcaptcha.com/gdpr).

With the default configuration, this plugin does not:

* track users by stealth;
* write any user's personal data to the database;
* send any data to external servers;
* use cookies.

If you enable CAPTCHA protection for native WordPress password-protected posts, the plugin sets a first-party `hcaptcha_postpass_` cookie after successful verification. It contains signed proof of the password scope without the password itself and follows the native post-password cookie lifetime, including session cookies. Existing post-password cookies without this proof require another password-form submission with CAPTCHA. REST password attempts are rejected while this protection is enabled; editor authorization remains available.

Once you activate this plugin, the hCaptcha-answering user's IP address and browser data may be sent to the hCaptcha service on pages where you have activated hCaptcha protection. However, hCaptcha is designed to minimize data used, process it very close to the user, and rapidly discard it after analysis.
For more details, please see the hCaptcha privacy policy at:

* [hCaptcha.com](https://hCaptcha.com/privacy)

If you enable the optional plugin-local statistics feature, the following additional data will be recorded in your database:

* counts of challenge verifications per form
* **only if you enable this optional feature:** the IP address challenged on each form
* **only if you enable this optional feature:** the User Agent challenged on each form

We recommend leaving IP and User Agent recording off. In that configuration, the local event records do not contain either value.

The separate Collect Anonymously setting controls only local event storage. If IP address or User Agent collection is enabled, this setting stores those values as salted hashes instead of their original values.

Statistics is optional and off by default. Enabling it sends the visitor IP of the current request (X-Forwarded-For), the full site URL with /plugin-stats appended, and plugin configuration to hCaptcha at https://a.hcaptcha.com/api/event to help prioritize plugin development. Configuration includes the plugin version, license type, active integrations and their enabled forms, multisite status, and site/secret key presence flags, without key values. Reports are sent when Statistics is turned on and on initialization after plugin updates. The IP belongs to the request triggering the report, which may be an administrator or cron request; if no public IP is available, 127.0.0.1 is sent as a fallback. The recipient also receives ordinary network metadata, such as the server IP. Collect Anonymously, Collect IP, and Collect User Agent affect only local event storage, not these reports. Custom code can force or filter sends even with Statistics off.

The existing telemetry transport is retained for compatibility. It posts JSON with `Content-Type: application/json`, a fixed browser-style `User-Agent` (not the visitor browser value), and `X-Forwarded-For` containing the IP selected by the plugin from the current request using its trusted IP header settings/filter, or the `127.0.0.1` fallback. This fallback is not an anonymized visitor IP. The JSON fields are `d` (`wp-plugin.hcaptcha.com`), `n` (`plugin-stats`), `u` (the full `home_url('plugin-stats')`, including any installation path), `r` (`null`), `w` (the fixed value `1024`), and `props` (configuration). The configuration fields are `hCaptcha`, `License`, `Site key`, `Secret key`, `Multisite`, `Active`, and active integration names with their enabled form identifiers. At most 30 configuration fields are sent, with `Active` limited to 2000 characters. `Site key` and `Secret key` are presence flags (`0` or `1`); their values are not sent. Local event records are not included in the remote report.

For developers, ordinary calls to `hcap_send_plugin_stats` require Statistics to be enabled. The plugin forces a send when the setting changes from off to on, before the new value is saved; other code can also explicitly request a forced send. The `hcap_allow_send_plugin_stats` filter can allow or block any send, including a forced send. The Playground integration uses this filter to block telemetry. Collect Anonymously does not change the remote report.

== Plugins, Themes, and Forms Supported ==

* WordPress Login, Register, Lost Password, Comment, and Post/Page Password Forms, plus Signup on multisite
* ACF Extended Form
* Affiliates Login and Register Forms
* Asgaros Forum New Topic and Reply Form
* Avada standard and multistep Forms
* Back In Stock Notifier Form
* bbPress New Topic, Reply, Login, Register, and Lost Password Forms
* Beaver Builder Contact, Login, and Subscribe Forms
* Blocksy Companion Newsletter Subscribe, Waitlist, and Product Review Forms
* Brizy Form
* BuddyPress — Create Group and Registration Forms
* Classified Listing — Contact, Login, Lost Password, Register, Report Abuse, and Listing Forms
* CoBlocks Form
* Colorlib Customizer Login, Lost Password, and Customizer Register Forms
* Contact Form 7
* Cookies and Content Security Policy
* Customer Reviews for WooCommerce Review and Q&A Forms
* Divi Comment, Contact, Email Optin, and Login Forms
* Divi Builder Comment, Contact, Email Optin, and Login Forms
* Download Manager — Download Button, Login Form, and Register Form
* Droit Dark Mode
* Easy Digital Downloads Checkout, Login, Lost Password, and Register Forms
* Elementor Pro Form, Atomic Form, and Login Form
* Essential Addons for Elementor Login, Lost Password, and Register Forms
* Essential Blocks Form
* Events Manager Booking Form
* Extra Comment, Contact, Email Optin, and Login Forms
* Fluent Forms, including Conversational, Multi-Step, and Login Forms
* Forminator Forms
* Formidable Forms
* GiveWP Donation Form and Donor Dashboard Email Access
* Gravity Forms
* Gravity Perks Nested Forms
* HTML Forms
* Icegram Express Form
* Jetpack Forms
* Kadence Form and Advanced Form
* LearnDash Login, Lost Password, and Register Forms
* LearnPress Checkout, Login, and Register Forms
* Login/Signup Popup Login and Register Forms
* Mailchimp for WP Form
* MailPoet Form
* Maintenance Login Form
* MemberPress Login, Forgot Password, and Register Forms
* MetForm
* Modern Events Calendar Pro Booking and Frontend Event Submission Forms
* Ninja Forms
* Otter Blocks Forms
* Passster Protection Form
* Password Protected Form
* Payment Plugins for Stripe WooCommerce — Express Checkout and Pay for Order
* Profile Builder Login, Recover Password, and Register Forms
* Really Simple CAPTCHA
* Quform Forms
* Sendinblue Form
* Simple Download Monitor Form
* Simple Membership Login, Lost Password, and Register Forms
* Spectra — WordPress Gutenberg Blocks Form
* Subscriber Form
* Support Candy New Ticket, Portal Login, Portal Registration, and Profile Forms, plus File Upload
* Theme My Login — Login, Lost Password, and Register (Signup on multisite) Forms
* Tutor LMS — Checkout, Login, Lost Password, and Register Form
* Ultimate Addons for Elementor Login and Register Forms
* Ultimate Member Login, Lost Password, and Member Register Forms
* UsersWP Forgot Password, Login, and Register Forms
* WooCommerce Login, Registration, Lost Password, Checkout, Add Payment Method, Pay for Order, Order Tracking, and Order Withdrawal Forms
* WooCommerce Germanized Return Request Form
* WooCommerce PayPal Payments — PayPal Button
* WooCommerce Stripe Gateway — Express Checkout and Pay for Order
* WooCommerce Wishlist Form
* Wordfence Security Login Form
* Wordfence Login Security Login Form
* WP Dark Mode
* WP Job Openings Form
* WPForms Form
* wpDiscuz Comment and Subscribe Forms
* wpForo Login, Lost Password, Register, New Topic, and Reply Forms

=== Please note ===

**NOTE:** This is a community-developed plugin. Your PRs are welcome.

For feature requests and issue reports, please
[open a pull request](https://github.com/hCaptcha/hcaptcha-wordpress-plugin).

We also suggest emailing the authors of plugins you'd like to support hCaptcha: it will usually take them only an hour or two to add native support. This will simplify your use of hCaptcha and is the best solution in the long run.

You may use native hCaptcha support if available for your plugin. Please check with your plugin author if native support is not yet available.

However, the hCaptcha plugin provides a broader set of options and features so that you can use it with any form on your site.

Instructions for popular native integrations are below:

* [WPForms native integration: instructions to enable hCaptcha](https://wpforms.com/docs/how-to-set-up-and-use-hcaptcha-in-wpforms)

== Changelog ==

= 5.8.0 =
* Clear the page cache and CDN cache after the update. Pages cached before it contain old hCaptcha signatures and scripts, so forms on them can be rejected.
* Fixed Apple Pay and Google Pay purchases in Easy Digital Downloads, including purchases from product pages.
* Fixed adding saved payment methods with WooCommerce Stripe when checkout protection is enabled.
* Fixed Stripe payment initialization when a Forminator form is embedded more than once.
* Improved content visibility indexing across administrative and public requests.
* Reduced database queries when checking frontend form submissions.
* Fixed MetForm forms disappearing when hCaptcha was enabled.
* Fixed duplicate hCaptcha widgets and failed submissions on Jetpack Classic forms when Contact Form 7 was active.
* Preserved existing CAPTCHA keys when saving other Formidable Forms settings.
* Preserved existing CAPTCHA keys when saving other MetForm settings.
* Improved cleanup of temporary files after failed GeoIP database updates.
* Fixed bulk actions for forms whose IDs contain special characters.
* Fixed integration activation requests incorrectly installing missing plugins.
* Fixed the block-offenders ability reporting success when IP bans could not be saved.

= 5.7.0 =
* Clear the page cache and CDN cache after the update. Pages cached before it load the old hCaptcha scripts, so file uploads and some forms on them can be rejected.
* Added support for express checkout with WooCommerce Stripe Gateway. This fixes the “Bad hCaptcha signature!” error for guests using Apple Pay, Google Pay, or Link.
* Improved form and checkout handling across 30 integrations, preserved site-specific settings during imports, and fixed uninstall cleanup on multisite networks with more than 100 sites.
* Fixed GitHub links for long reports. The Help dialog now copies the full report when you continue to GitHub or WordPress.org.
* Fixed an intermittent issue where Jetpack forms could lose fields or fail to submit while WordPress initialized the form.
* Fixed password resets for accounts with a disposable email address when the site does not accept such addresses.
* Fixed comments and product reviews being rejected on Divi and Extra sites where hCaptcha protects only one of the WordPress and Divi comment forms.

= 5.6.0 =
* Raised the minimum required WordPress version to 6.1.
* Added Elementor Pro Atomic Form support with a manually placed hCaptcha element.
* Added compatibility with All-In-One Security (AIOS).
* Added compatibility with the CF7 Apps hCaptcha module.
* Added compatibility with PHP 8.6.
* Added hCaptcha verification results to the Gravity Forms debug log.
* Added reCAPTCHA and Turnstile migration detection for Avada and Quform forms, and reCAPTCHA detection for Brizy and Password Protected.
* Added Divi, Extra, and Divi Builder reCAPTCHA detection for Divi 4 contact and email opt-in forms and Divi 5 contact forms to the Migration Wizard.
* Added migration detection for 22 integrations.
* Added hCaptcha to the Easy Digital Downloads checkout block.
* Added optional hCaptcha protection for WooCommerce payment links and Store API payments for existing orders.
* Added hCaptcha coverage for additional forms in Avada, Essential Addons, Beaver Builder, Download Manager, GiveWP, MemberPress, Simple Download Monitor, wpForo, SupportCandy, and Classified Listing.
* Added Modern Events Calendar Pro booking and frontend event submission form support.
* Added Modern Events Calendar Pro reCAPTCHA and MTCaptcha detection to the Migration Wizard.
* Added notices and locked native hCaptcha settings for 16 integrations when their hCaptcha integrations are enabled.
* Extended optional form-interaction API loading to 29 more integrations.
* Expanded migration detection for Avada, Beaver Builder, Classified Listing, Download Manager, Easy Digital Downloads, Essential Addons, GiveWP, SupportCandy, and wpForo.
* Improved migration detection for existing reCAPTCHA and Turnstile integrations by checking active protection settings and configured keys.
* Limited wizard application to forms confirmed by the saved site scan.
* Preserved native MEC CAPTCHA on forms not selected for hCaptcha.
* Kept minimum submit time protection active on supported forms when the honeypot is disabled.
* Prevented duplicate GiveWP PayPal verification grants from emitting database errors during AJAX requests.
* Prevented duplicate CAPTCHA checks on classic WooCommerce checkout login and on My Account pages where hCaptcha protects all displayed login and registration forms.
* Avoided a JavaScript error when a form was removed before password manager detection completed.
* Fixed a jQuery Migrate deprecation warning in the wpForo integration on WordPress 7.2.
* Fixed Abilities API compatibility with WordPress 7.2.
* Fixed the contrast of the inactive hCaptcha admin menu icon on WordPress 7.2.
* Fixed the JQMIGRATE `readonly` warning and prevented other JQMIGRATE messages from appearing as hCaptcha errors on the General settings page.
* Fixed Gravity Forms Advanced Honeypot rejecting AJAX submissions when hCaptcha added a relative referrer field.
* Fixed DNS prefetch to target the hCaptcha API script host, including custom API URLs.
* Fixed delayed API loading when typing in iframe editors in Asgaros Forum, SupportCandy, and wpForo.
* Fixed hCaptcha verification for Brizy fetch submissions and Passster REST unlock forms.
* Fixed missing hCaptcha widgets in Icegram Express forms with customized submit buttons.
* Fixed hCaptcha placement in MailPoet subscription forms, including popups, and AJAX submissions when the same form appears twice.
* Fixed an AutoVerify error that prevented MetaSlider from saving slideshow changes.
* Fixed Otter Forms requiring a second CAPTCHA when hCaptcha replaces Turnstile or reCAPTCHA.
* Fixed missing hCaptcha widgets on Download Manager cards and incorrect download URLs when link masking is disabled.
* Fixed first-click API loading in iframe editors and on direct Simple Download Monitor downloads.
* Fixed inline Passster unlock signatures and wpDiscuz subscription verification.
* Fixed hCaptcha submission for SupportCandy registration, profiles, and ticket attachments.
* Fixed hCaptcha submission and validation retries for Classified Listing forms.
* Fixed password recovery in Easy Digital Downloads when WordPress password recovery protection is enabled.
* Fixed Wordfence migration surface mapping.
* Fixed Wordfence Login Security rejecting hCaptcha-protected WordPress logins when Wordfence reCAPTCHA was enabled, including logins with two-factor authentication.
* Fixed login retries after an incorrect password by refreshing hCaptcha on the submitted form.
* Fixed the Migration Wizard failing on the first use of an integration and leaving only some of the selected forms enabled.
* Fixed migration of hCaptcha keys and enabled forms when updating directly from 1.19.0.
* Fixed server-side hCaptcha verification for Divi 5 contact forms.

= 5.5.0 =
* Added compatibility with Contact Form 7 6.2.0.
* Added support for Icegram Express Max.
* Added safe entry data processing across supported integrations, including native form payloads and email addresses.
* Protected configured content in WordPress REST post, page, collection, and search responses.
* Required hCaptcha for native WordPress REST comment creation.
* Blocked REST password attempts that bypassed the protected post and page password form.
* Extended signed hCaptcha widget ID verification to integrations and form paths that previously skipped it.
* Preserved WPForms spam checks and submission-time validation when hCaptcha replaces its native CAPTCHA.
* Preserved the visible hCaptcha widget in Essential Addons registration after its form markup is sanitized.
* Kept wpDiscuz comment reCAPTCHA active when hCaptcha protects subscriptions only.
* Avoided duplicate CAPTCHA challenges on Wordfence-protected WordPress registration forms.
* Simplified the settings screen with keys and setup guidance first, an optional setup wizard, and an Advanced tab for less common options.
* Recovered form submissions on long-open pages by refreshing expired timing tokens and retrying token requests with a fresh nonce.
* Removed the Show Anti-Spam Indicators setting and indicators from the Integrations page, because all integrations now use the Anti-Spam protection.
* Fixed error responses for rejected hCaptcha checks in WooCommerce Store API checkout.
* Fixed Easy Digital Downloads checkout to show hCaptcha errors in its standard notices.
* Fixed content protection on sites using plain permalinks.
* Fixed adaptive hCaptcha after failed login attempts in Fluent Forms, Simple Membership, Ultimate Member, Beaver Builder, and Ultimate Addons.
* Fixed rendering and validation of existing Ninja Forms hCaptcha fields alongside the plugin's own field.
* Fixed hCaptcha rendering in Brevo signup widgets.
* Fixed hCaptcha rendering in Formidable Forms when the CAPTCHA field label is set to "None".
* Fixed Kadence form CAPTCHA settings changing when saving content.
* Fixed adaptive hCaptcha on Theme My Login AJAX login forms.
* Fixed multisite settings being saved to the wrong scope during background updates.
* Fixed missing Events entries for requests with long User-Agent values.
* Fixed content protection URL patterns and preserved regular expressions in settings.
* Fixed Automatic Verification on forms with nonstandard action URLs.
* Fixed hCaptcha disappearing from ACF Extended forms after page load.
* Fixed "Token replayed or expired" errors during ACF Extended form submissions.
* Fixed "Signature mismatch" errors when guests submit custom Auto-Verification forms with Form Submit Time enabled.
* Fixed a fatal error when rendering the "Theme My Login" login form.
* Fixed form submission while a Form Submit Time token is loading and added retryable connection error messages.
* Fixed automatic verification rejecting forms with nested or array input names.
* Fixed Simple Download Monitor downloads with WordPress script debugging (`SCRIPT_DEBUG`) enabled by loading its source script as a module.

= 5.4.1 =
* Fixed WordPress login authentication when login integrations have different protection settings.
* Improved Auto-Verification compatibility with forms on query-based page URLs and Brevo forms, while simplifying form registration storage.

= 5.4.0 =
* Added optional AJAX submission for standard WordPress comment forms, with inline error messages.
* Added form data processing for anti-spam checks in 10 popular integrations: WordPress Core, WooCommerce, Divi, Ultimate Addons for Elementor, Essential Addons, Mailchimp, Maintenance, Ultimate Member, bbPress, and GiveWP.
* Added filtering of form fields identified as passwords, verification tokens, or payment details before anti-spam processing.
* Improved an anti-spam entry collection to retain additional non-sensitive fields and avoid overwriting fields with duplicate labels.
* Added Tutor LMS Pro integration.
* Added Tutor LMS form data processing for anti-spam checks on login, registration, password recovery, and checkout.
* Added Tutor LMS login, registration, password recovery, and checkout forms to the optional form-interaction API loading.
* Added hCaptcha protection to the WooCommerce Order Withdrawal Form.
* Added Essential Blocks form migration from Google reCAPTCHA to the Migration Wizard.
* Added Tutor LMS Pro reCAPTCHA migration for Tutor LMS and WordPress login and registration forms.
* Added an optional invisible hCaptcha disclosure controlled by the `hcap_print_invisible_disclosure` filter.
* Added Montenegrin and Brazilian Portuguese hCaptcha widget locales.
* Added support for documented per-widget hCaptcha render parameters through the `hcap_widget_params` filter.
* Updated the Custom Themes editor and default theme to match the latest documented hCaptcha theme schema.
* Improved plugin and theme dependency management on the Integrations page with activation notices and safe, selectable dependency deactivation.
* Improved compatibility with Plugin Check (PCP).
* Improved server-side verification.
* Removed Paid Memberships Pro and Simple Basic Contact Form integrations after their WordPress.org closures.
* Fixed Auto-Verification bypass after its transient expires or evicts a protected form and prevented other pages from removing its registration.
* Fixed automatically added CSP sources, allowing unsafe JavaScript sources only for Enterprise accounts.
* Fixed the Form Submit Time token lifecycle across page reloads and failed submissions to prevent stale tokens from exhausting issuance limits.
* Fixed license detection when switching between Live and test modes.
* Fixed saving credentials after an automatic site configuration check.
* Fixed the Secret Key field appearing empty when a key is configured.
* Fixed LearnPress checkout verification fatal error and prevented account creation before hCaptcha validation.
* Fixed Google reCAPTCHA appearing in the Beaver Builder editor when its reCAPTCHA field is disabled.
* Fixed reusing an expired token after a failed AJAX submission for several integrations.

= 5.3.0 =
* Added the Advanced Theme Editor with a live widget and challenge previews and direct JSON editing.
* Added an Anti-Spam option to disable authenticated XML-RPC requests.
* Added a honeypot argument to the hCaptcha shortcode.
* Expanded delayed hCaptcha API loading on form interaction to 34 third-party integrations and WordPress Core, covering 65 protected form scenarios.
* Fixed “Bad hCaptcha signature” errors on WordPress and bbPress login, registration, and lost password forms.
* Fixed duplicate hCaptcha widgets on Profile Builder login forms that could block valid sign-ins.
* Fixed LearnDash registrations being blocked by “Bad hCaptcha signature” errors when WordPress registration protection is also enabled.
* Fixed a fatal error that prevented Affiliates registration forms from loading before their first submission.
* Fixed hCaptcha reinitialization after Login/Signup Popup AJAX submissions using FormData.
* Fixed misplaced hCaptcha widgets and unreadable error messages on two-column BuddyPress registration forms.
* Fixed Elementor Pro form submit buttons remaining disabled after client-side validation failures.
* Fixed delayed hCaptcha loading after interaction with Beaver Builder login forms.
* Fixed GiveWP compatibility.
* Fixed Paid Membership Pro compatibility.
* Fixed Gravity Forms block submissions to prevent the “Unsupported submission flow” warning.

= 5.2.0 =
* Added MetForm integration.
* Added MetForm migration to the Migration Wizard.
* Added an option to delay the hCaptcha API until the user interacts with a protected form.
* Added hCaptcha settings shortcuts to the WordPress Command Palette for quick navigation to plugin options.
* Added validation of hCaptcha keys before making requests to fix the missing keys' scenario.
* Added support for custom login URLs in Perfmatters 2.5.8 and later.
* Fixed unbounded growth of the auto-verification form registry transient by limiting its size with LRU eviction.
* Fixed hCaptcha placement above express payment buttons on WooCommerce cart pages.
* Fixed hCaptcha signature verification for nested Kadence Advanced Forms and pages with multiple Advanced Forms.
* Fixed hCaptcha signature verification for Divi Comment Forms when the WordPress Comment Form integration is disabled.
* Fixed fatal errors on Gravity Forms submissions containing Multi Select fields.
* Fixed compatibility with Maintenance 4.32.

= 5.1.0 =
* Added version switching to the What's New popup.
* Added a Help button on hCaptcha admin pages to generate support reports for GitHub or WordPress.org, with optional System Info included.
* Added hcap_delay_api_event filter for delayed loading of the hCaptcha API upon user interaction.
* Hardened form verification for 22 integrations.
* Fixed hcap_delay_api_selector filter for delayed loading of hCaptcha in the Jetpack contact forms.
* Fixed hCaptcha auto-insertion for Jetpack block contact forms that render the Submit button with core Button block markup.
* Fixed hCaptcha auto-insertion for WooCommerce Checkout blocks when the Return to Cart link is enabled.
* Fixed manually added hCaptcha shortcodes inside Jetpack contact forms to use the proper form signature.
* Fixed Events statistics table indexes for MariaDB/MyISAM databases with a 1000-byte key length limit.
* Fixed System Info migration entries to show that older migrations were not required instead of displaying the Unix epoch date.
* Fixed hCaptcha token refresh for Blocksy newsletter and waitlist forms after failed submissions.
* Fixed ACF Extended Forms integration to prevent reCAPTCHA from loading when hCaptcha is used to avoid submission errors.
* Fixed hCaptcha verification for upgraded GiveWP donation forms.
* Fixed FST token replay errors after submitting GiveWP forms without completing hCaptcha.

= 5.0.1 =
* Fixed Elementor Pro Forms validation when the optional Form ID is empty or differs from the Elementor widget ID.
* Fixed Events statistics table handling to avoid runtime table-existence checks and recreate the table during activation or maintenance when needed.

= 5.0.0 =
* Added Trusted IP Headers settings. hCaptcha uses REMOTE_ADDR by default; custom `hcap_trusted_address_headers` filters are migrated into the setting during upgrade.
* Added Cloudflare detection to help identify when CF-Connecting-IP should be selected as a Trusted IP Header.
* Added Trash support for Forms and Events statistics, including restore/permanent delete actions, 30-day Trash cleanup, and migration for existing event tables.
* Added WooCommerce PayPal Payments integration for product, cart, mini-cart, and checkout express flows.
* Added site icon on protected content pages.
* Hardened form verification for some popular forms.
* Fixed returning unexpected results by REST API in some cases.
* Fixed Avada Forms integration so internal hCaptcha fields are excluded from `[all_fields]` notification emails.
* Fixed sending statistics at the plugin update in some rare cases when the switch is off.
* Fixed an issue in some custom Gravity Forms layouts.
* Fixed an issue where a What's New modal action could scroll the current Integrations page before opening the target integration in a new tab.
* Fixed errors when resubmitting Essential Addons login and registration forms.

[See changelog for all versions](https://plugins.svn.wordpress.org/hcaptcha-for-forms-and-more/trunk/changelog.txt).
