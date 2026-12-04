<?php
/**
 * Plugin Name:       AlwaysPass
 * Plugin URI:        https://alwayspass.io/
 * Description:       Injects the AlwaysPass monitoring script into the <head> of your WordPress site.
 * Version:           1.2.2
 * Requires at least: 5.0
 * Requires PHP:      7.4
 * Author:            OneRhino
 * Author URI:        https://onerhino.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       alwayspass
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Prevent direct access.
}

define( 'ALWAYSPASS_VERSION', '1.2.2' );
define( 'ALWAYSPASS_OPTION_KEY', 'alwayspass_script_enabled' );
define( 'ALWAYSPASS_SCRIPT_URL', 'https://app.alwayspass.io/script.min.js' );
define( 'ALWAYSPASS_SCRIPT_HANDLE', 'alwayspass-tracking' );
define( 'ALWAYSPASS_DASHBOARD_URL', 'https://app.alwayspass.io' );
define( 'ALWAYSPASS_SIGNUP_URL', ALWAYSPASS_DASHBOARD_URL . '/register' );
define( 'ALWAYSPASS_PLUGIN_FILE', __FILE__ );

// Account status. ALWAYSPASS_STATUS_URL is guarded so wp-config.php can point a
// local or staging site at another AlwaysPass instance; there is also an
// 'alwayspass_status_url' filter for the same purpose.
if ( ! defined( 'ALWAYSPASS_STATUS_URL' ) ) {
	define( 'ALWAYSPASS_STATUS_URL', ALWAYSPASS_DASHBOARD_URL . '/api/site-status' );
}
define( 'ALWAYSPASS_STATUS_OPTION', 'alwayspass_account_status' );
define( 'ALWAYSPASS_STATUS_FRESH_TRANSIENT', 'alwayspass_status_fresh' );
define( 'ALWAYSPASS_STATUS_RETRY_TRANSIENT', 'alwayspass_status_retry' );
define( 'ALWAYSPASS_STATUS_TTL', 12 * HOUR_IN_SECONDS );
define( 'ALWAYSPASS_STATUS_RETRY_TTL', 15 * MINUTE_IN_SECONDS );
define( 'ALWAYSPASS_CRON_HOOK', 'alwayspass_refresh_site_status' );
// Unix time an administrator clicked Connect; nothing is sent to AlwaysPass without it.
define( 'ALWAYSPASS_CONSENT_OPTION', 'alwayspass_connect_consent' );

require_once plugin_dir_path( __FILE__ ) . 'includes/status.php';

// ---------------------------------------------------------------------------
// Activation / Deactivation
// ---------------------------------------------------------------------------

register_activation_hook( __FILE__, 'alwayspass_activate' );
register_deactivation_hook( __FILE__, 'alwayspass_deactivate' );

/**
 * On activation: record the default intent to run the script, and nothing else.
 *
 * The option records the admin's intent to run the script. It is not on its own
 * enough to inject anything — see alwayspass_should_inject_script().
 *
 * Activation contacts no server and schedules nothing. The first contact with
 * AlwaysPass happens only when an administrator clicks Connect on the plugin's
 * own screen, so the site's domain is never sent without consent (WordPress.org
 * Guideline 7).
 */
function alwayspass_activate() {
	if ( false === get_option( ALWAYSPASS_OPTION_KEY ) ) {
		add_option( ALWAYSPASS_OPTION_KEY, '1' );
	}
}

/**
 * On deactivation: clean up the option, consent, the stored status, and the cron event.
 *
 * Consent is removed too, so reactivating the plugin requires clicking Connect
 * again before anything is sent to AlwaysPass.
 */
function alwayspass_deactivate() {
	delete_option( ALWAYSPASS_OPTION_KEY );
	delete_option( ALWAYSPASS_CONSENT_OPTION );
	alwayspass_clear_site_status();
	alwayspass_unschedule_cron();
}

/**
 * Removes the scheduled daily status check, if there is one.
 *
 * Shared by deactivation and Disconnect, so both leave no event behind that
 * could fire a request after consent is gone.
 *
 * @return void
 */
function alwayspass_unschedule_cron() {
	$timestamp = wp_next_scheduled( ALWAYSPASS_CRON_HOOK );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, ALWAYSPASS_CRON_HOOK );
	}
}

// ---------------------------------------------------------------------------
// Script injection
// ---------------------------------------------------------------------------

add_action( 'wp_enqueue_scripts', 'alwayspass_inject_script' );

/**
 * Enqueues the AlwaysPass script when it should load on this request.
 *
 * Enqueued rather than echoed into wp_head so the script goes through the
 * normal dependency pipeline and other code can deregister or filter it.
 *
 * The version argument is null on purpose: ALWAYSPASS_SCRIPT_URL points at a
 * remote file we do not version, and passing one would append a ?ver= query
 * string to somebody else's URL. $in_footer is false to keep the tag in <head>,
 * where it sat before, so measurement still starts as early as it used to.
 */
function alwayspass_inject_script() {
	if ( ! alwayspass_should_inject_script() ) {
		return;
	}

	// With a consent plugin present, the visitor decides in the browser; see
	// alwayspass_consent_loader_js(). The handle has no src, so WordPress prints
	// only the inline loader.
	if ( alwayspass_consent_api_active() ) {
		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No src, so there is nothing to version.
		wp_register_script( ALWAYSPASS_SCRIPT_HANDLE, false, array(), null, false );
		wp_enqueue_script( ALWAYSPASS_SCRIPT_HANDLE );
		wp_add_inline_script( ALWAYSPASS_SCRIPT_HANDLE, alwayspass_consent_loader_js() );
		return;
	}

	// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The plugin version is the wrong version to stamp here: script.min.js is versioned by the service, not by this plugin. Pinning ?ver= to the plugin version would keep a stale script cached after the service ships a new one, and re-fetch an unchanged script every time the plugin releases. Cache policy belongs to the headers app.alwayspass.io sends for the file.
	wp_enqueue_script( ALWAYSPASS_SCRIPT_HANDLE, ALWAYSPASS_SCRIPT_URL, array(), null, false );
}

/**
 * Whether the WP Consent API is installed.
 *
 * Complianz, CookieYes, Cookiebot and other consent plugins report the visitor's
 * choice through this API. Without it there is no consent signal to wait for,
 * so the script loads as it always has.
 *
 * @return bool
 */
function alwayspass_consent_api_active() {
	return function_exists( 'wp_has_consent' );
}

/**
 * The inline loader that injects the script once the visitor allows statistics.
 *
 * Consent is read in the browser rather than with wp_has_consent() in PHP: the
 * PHP answer comes from a cookie, and a page cache would serve one visitor's
 * answer to everyone. The check runs at once and again on DOMContentLoaded,
 * because the Consent API's own script may print after this one; a choice made
 * on the page arrives through the wp_listen_for_consent_change event. The
 * script is injected at most once.
 *
 * @return string JavaScript, without <script> tags.
 */
function alwayspass_consent_loader_js() {
	return '(function () {
	var loaded = false;
	function load() {
		if ( loaded ) { return; }
		loaded = true;
		var s = document.createElement( "script" );
		s.src = ' . wp_json_encode( ALWAYSPASS_SCRIPT_URL ) . ';
		document.head.appendChild( s );
	}
	function check() {
		if ( typeof window.wp_has_consent === "function" && window.wp_has_consent( \'statistics\' ) ) { load(); }
	}
	document.addEventListener( "wp_listen_for_consent_change", function ( e ) {
		if ( e.detail && "allow" === e.detail.statistics ) { load(); }
	} );
	check();
	if ( "loading" === document.readyState ) { document.addEventListener( "DOMContentLoaded", check ); }
})();';
}

// Tells the WP Consent API that this plugin waits for consent, so it is not
// listed among the plugins that ignore it.
add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );

add_filter( 'script_loader_tag', 'alwayspass_script_tag_attributes', 10, 2 );

/**
 * Adds the attributes the monitoring tag needs, on our handle only.
 *
 * - `async`         — the script runs as soon as it arrives and never holds
 *                     DOMContentLoaded, so the site's own page-ready code does
 *                     not wait for AlwaysPass (`defer` would). wp_enqueue_script()
 *                     grew a 'strategy' argument for this in WordPress 6.3, but
 *                     this plugin supports 5.0.
 * - `nowprocket`    — WP Rocket's "Delay JavaScript Execution" skips the tag.
 * - `nitro-exclude` — NitroPack leaves the tag alone instead of re-hosting a
 *                     frozen copy of the script on its own CDN.
 *
 * The last two matter because Core Web Vitals are measured in the visitor's
 * browser: a script that never runs, or runs only after the first click,
 * produces no data or data that is not representative. Three client sites were
 * found serving a months-old copy of the script that NitroPack had re-hosted.
 *
 * Perfmatters honours no tag attribute and is handled separately, by the
 * `perfmatters_delay_js_exclusions` filter registered below.
 *
 * @param string $tag    The script tag markup.
 * @param string $handle The registered handle for the script.
 * @return string The tag, with the missing attributes added when it is ours.
 */
function alwayspass_script_tag_attributes( $tag, $handle ) {
	if ( ALWAYSPASS_SCRIPT_HANDLE !== $handle ) {
		return $tag;
	}

	foreach ( array( 'async', 'nowprocket', 'nitro-exclude' ) as $attribute ) {
		if ( false === strpos( $tag, ' ' . $attribute ) ) {
			$tag = str_replace( '<script ', '<script ' . $attribute . ' ', $tag );
		}
	}

	return $tag;
}

add_filter( 'perfmatters_delay_js_exclusions', 'alwayspass_perfmatters_exclusions' );

/**
 * Keeps the monitoring script out of Perfmatters' "Delay JavaScript" feature.
 *
 * Perfmatters recognises no tag attribute for this — unlike WP Rocket and
 * NitroPack, handled in alwayspass_script_tag_attributes() — so its filter is
 * the only way to opt out without the site owner configuring anything.
 *
 * The term is matched as a substring of the script's src, so `alwayspass`
 * covers both script.js and script.min.js.
 *
 * @param array $exclusions Patterns Perfmatters already excludes from delaying.
 * @return array The same list, with the AlwaysPass script added.
 */
function alwayspass_perfmatters_exclusions( $exclusions ) {
	if ( ! is_array( $exclusions ) ) {
		return array( 'alwayspass' );
	}

	// Perfmatters may apply this filter more than once per request; adding the
	// term unconditionally would grow the array on every pass.
	if ( ! in_array( 'alwayspass', $exclusions, true ) ) {
		$exclusions[] = 'alwayspass';
	}

	return $exclusions;
}

/**
 * Whether the tracking script should be injected on the current request.
 *
 * Requires an AlwaysPass account for this domain, then excludes the WordPress
 * admin and administrator (manage_options) sessions so that internal/admin
 * activity is kept out of real-user Core Web Vitals data. Logged-out visitors
 * and non-admin logged-in users are unaffected.
 *
 * @return bool True when the script should be output.
 */
function alwayspass_should_inject_script() {
	// Only when the plugin is enabled.
	if ( '1' !== get_option( ALWAYSPASS_OPTION_KEY ) ) {
		return false;
	}

	// Without an account, collected data is unreachable for the client, so
	// there is no point gathering it. A pure read of stored state — this runs
	// on every front-end request and must not make an HTTP call.
	if ( ! alwayspass_is_account_connected() ) {
		return false;
	}

	// Skip any admin-context request. wp_head normally only fires on the front
	// end, but is_admin() is also true for admin-ajax and admin-post requests.
	if ( is_admin() ) {
		return false;
	}

	// Exclude administrator sessions. current_user_can() returns false for
	// logged-out users, so no separate is_user_logged_in() check is needed.
	if ( current_user_can( 'manage_options' ) ) {
		return false;
	}

	return true;
}

// ---------------------------------------------------------------------------
// Admin menu & page
// ---------------------------------------------------------------------------

add_action( 'admin_menu', 'alwayspass_register_admin_menu' );

function alwayspass_register_admin_menu() {
	add_menu_page(
		__( 'AlwaysPass', 'alwayspass' ),
		__( 'AlwaysPass', 'alwayspass' ),
		'manage_options',
		'alwayspass',
		'alwayspass_render_admin_page',
		'dashicons-performance',
		80
	);
}

add_action( 'admin_init', 'alwayspass_add_privacy_policy_content' );

/**
 * Suggests a section for the site's privacy policy (Settings → Privacy → Policy Guide).
 *
 * It describes what the monitoring script collects from visitors, so a site
 * owner can copy it into their own policy. The text mirrors the "External
 * services" section of readme.txt; keep the two in step.
 *
 * @return void
 */
function alwayspass_add_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}

	$content = sprintf(
		'<p>%1$s</p><p>%2$s</p><p>%3$s</p><p>%4$s</p>',
		esc_html__( 'This site uses AlwaysPass to measure how fast its pages load for visitors (Core Web Vitals).', 'alwayspass' ),
		esc_html__( 'When you visit a page, your browser loads a script from app.alwayspass.io and sends performance measurements to crux-api.vercel.app. The measurements include the address of the page, the loading times recorded, whether the device is a mobile or a desktop, and your browser\'s user agent. As with any request, your IP address is visible to these servers.', 'alwayspass' ),
		esc_html__( 'No cookies are set, no identifier is assigned to you, and nothing is stored in your browser. The data is not used for advertising.', 'alwayspass' ),
		sprintf(
			/* translators: %s: link to the AlwaysPass Privacy Policy */
			esc_html__( 'For more information, see the %s.', 'alwayspass' ),
			'<a href="' . esc_url( 'https://app.alwayspass.io/privacy-policy' ) . '">' . esc_html__( 'AlwaysPass Privacy Policy', 'alwayspass' ) . '</a>'
		)
	);

	wp_add_privacy_policy_content( 'AlwaysPass', wp_kses_post( $content ) );
}

// Refresh the account status when the plugin's own admin screen is opened, so
// the page never renders a stale answer. This happens only after Connect: the
// refresh is a no-op without consent. Deliberately not on every admin page, and
// never on the front end.
add_action( 'load-toplevel_page_alwayspass', 'alwayspass_maybe_refresh_site_status' );

// ---------------------------------------------------------------------------
// Handle form actions
// ---------------------------------------------------------------------------

add_action( 'admin_post_alwayspass_toggle', 'alwayspass_handle_toggle' );

/**
 * Applies one admin action and returns the notice key to show afterwards.
 *
 * Returns an empty string for an unknown verb. Callers must already have
 * verified the capability and the nonce. It is separate from the handler so the
 * behaviour can be tested without the redirect and exit.
 *
 * @param string $action The verb: connect, disconnect, recheck, enable or disable.
 * @return string Notice key, or an empty string for an unknown verb.
 */
function alwayspass_apply_admin_action( string $action ): string {
	if ( 'connect' === $action ) {
		// Nothing to consent to: the API rejects this address on every attempt,
		// so no consent, request or daily check is recorded.
		if ( ! alwayspass_is_checkable_domain( alwayspass_current_domain() ) ) {
			return 'invalid_domain';
		}

		update_option( ALWAYSPASS_CONSENT_OPTION, time() );

		// Consent is written above, before the fetch, because the fetch is a
		// no-op without it.
		$ok = alwayspass_force_fetch_site_status();

		// Consent and cron are kept on failure so the daily check recovers
		// without another click. The cron event is always replaced, so a
		// leftover event cannot fire a second request soon after Connect.
		alwayspass_unschedule_cron();
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', ALWAYSPASS_CRON_HOOK );

		if ( ! $ok ) {
			return 'recheck_failed';
		}

		return alwayspass_is_account_connected() ? 'connected' : 'connect_not_found';
	}

	if ( 'disconnect' === $action ) {
		// The script option is deliberately left as is: turning the script off
		// and disconnecting are separate choices, and a later Connect that finds
		// an account resumes as before.
		delete_option( ALWAYSPASS_CONSENT_OPTION );
		alwayspass_clear_site_status();
		alwayspass_unschedule_cron();
		return 'disconnected';
	}

	if ( 'recheck' === $action ) {
		if ( ! alwayspass_has_consent() ) {
			return 'consent_required';
		}

		return alwayspass_force_fetch_site_status() ? 'rechecked' : 'recheck_failed';
	}

	if ( 'enable' === $action ) {
		// The UI hides the enable control without an account, but the endpoint
		// must not trust that — a nonce-bearing POST can still arrive.
		if ( ! alwayspass_is_account_connected() ) {
			return 'not_connected';
		}
		update_option( ALWAYSPASS_OPTION_KEY, '1' );
		return 'enabled';
	}

	if ( 'disable' === $action ) {
		update_option( ALWAYSPASS_OPTION_KEY, '0' );
		return 'disabled';
	}

	return '';
}

/**
 * The one endpoint for every admin action.
 *
 * Security checks live here; the behaviour lives in alwayspass_apply_admin_action().
 */
function alwayspass_handle_toggle() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'alwayspass' ) );
	}

	check_admin_referer( 'alwayspass_toggle_nonce' );

	$action = isset( $_POST['alwayspass_action'] ) ? sanitize_text_field( wp_unslash( $_POST['alwayspass_action'] ) ) : '';

	$notice = alwayspass_apply_admin_action( $action );

	wp_safe_redirect(
		add_query_arg(
			[ 'page' => 'alwayspass', 'notice' => $notice ],
			admin_url( 'admin.php' )
		)
	);
	exit;
}

// ---------------------------------------------------------------------------
// Enqueue admin styles
// ---------------------------------------------------------------------------

add_action( 'admin_enqueue_scripts', 'alwayspass_enqueue_admin_styles' );

function alwayspass_enqueue_admin_styles( $hook ) {
	if ( 'toplevel_page_alwayspass' !== $hook ) {
		return;
	}
	wp_enqueue_style(
		'alwayspass-admin',
		plugin_dir_url( __FILE__ ) . 'assets/admin-style.css',
		[],
		ALWAYSPASS_VERSION
	);
	wp_enqueue_script(
		'alwayspass-admin',
		plugin_dir_url( __FILE__ ) . 'assets/admin.js',
		[],
		ALWAYSPASS_VERSION,
		true
	);
}

// ---------------------------------------------------------------------------
// Render admin page
// ---------------------------------------------------------------------------

function alwayspass_render_admin_page() {
	include plugin_dir_path( __FILE__ ) . 'admin/admin-page.php';
}

/**
 * Renders a submit button that performs one admin action.
 *
 * A form rather than a link because every action changes stored state, and
 * some of them (connect, recheck) send a request, so each must be a POST
 * carrying the nonce that alwayspass_handle_toggle() verifies.
 *
 * @param string $action Verb handled by alwayspass_handle_toggle().
 * @param string $label  Button label; escaped on output.
 * @param string $class  Class attribute for the button.
 * @return void
 */
function alwayspass_render_action_button( $action, $label, $class ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alwayspass-inline-form">
		<input type="hidden" name="action" value="alwayspass_toggle">
		<input type="hidden" name="alwayspass_action" value="<?php echo esc_attr( $action ); ?>">
		<?php wp_nonce_field( 'alwayspass_toggle_nonce' ); ?>
		<button type="submit" class="<?php echo esc_attr( $class ); ?>">
			<?php echo esc_html( $label ); ?>
		</button>
	</form>
	<?php
}

/**
 * Renders a "re-check the account status now" submit button.
 *
 * @param string $label Button label.
 * @param string $class Class attribute for the button.
 * @return void
 */
function alwayspass_render_recheck_button( $label, $class ) {
	alwayspass_render_action_button( 'recheck', $label, $class );
}
