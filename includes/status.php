<?php
/**
 * Account connection status.
 *
 * Answers one question: does an AlwaysPass account exist for this site's
 * domain? The answer gates both the admin screen and script injection, so it
 * has to be cheap to read and safe to be wrong about in one direction only.
 *
 * The module only talks to AlwaysPass after an administrator has connected.
 *
 * @package AlwaysPass
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The site's domain, in the form the API expects: no scheme, no leading www.
 *
 * @return string Lowercased host, or an empty string if it can't be determined.
 */
function alwayspass_current_domain() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );

	if ( ! is_string( $host ) || '' === $host ) {
		return '';
	}

	$host = strtolower( $host );

	return preg_replace( '/^www\./', '', $host );
}

/**
 * Whether AlwaysPass can check this domain at all.
 *
 * Mirrors the rule the site-status API applies: labels of letters, digits and
 * hyphens, ending in an alphabetic TLD. localhost, IP addresses and single-label
 * intranet names fail it, and the API answers 400 for them on every attempt.
 * Checking first means a local install sends nothing and is told why, instead
 * of retrying a request that can never succeed.
 *
 * @param string $domain Domain as returned by alwayspass_current_domain().
 * @return bool
 */
function alwayspass_is_checkable_domain( $domain ) {
	return 1 === preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*\.[a-z]{2,}$/i', (string) $domain );
}

/**
 * The status endpoint URL.
 *
 * Filterable so a local or staging AlwaysPass instance can be targeted without
 * editing the plugin; ALWAYSPASS_STATUS_URL may also be defined in wp-config.php.
 *
 * @return string
 */
function alwayspass_status_endpoint() {
	return apply_filters( 'alwayspass_status_url', ALWAYSPASS_STATUS_URL );
}

/**
 * Whether an administrator has connected this site to AlwaysPass.
 *
 * The single gate every outbound path checks. Consent is the Unix time Connect
 * was clicked; it is absent until then and removed again by Disconnect and by
 * deactivation.
 *
 * @return bool
 */
function alwayspass_has_consent(): bool {
	return (bool) get_option( ALWAYSPASS_CONSENT_OPTION );
}

/**
 * Asks the API whether this domain has an account, and records the answer.
 *
 * Without consent this is a no-op that returns false before any request or
 * transient write. That also neutralizes a cron event scheduled by an earlier
 * build that did not ask first.
 *
 * On success the stored status is replaced and marked fresh. On any failure the
 * stored status is left exactly as it was — a site that was connected stays
 * connected through an outage — and a short back-off is set so a broken
 * endpoint isn't retried on every admin page load.
 *
 * @return bool True when the remote check succeeded.
 */
function alwayspass_fetch_site_status() {
	if ( ! alwayspass_has_consent() ) {
		return false;
	}

	$domain = alwayspass_current_domain();

	if ( '' === $domain ) {
		set_transient( ALWAYSPASS_STATUS_RETRY_TRANSIENT, 1, ALWAYSPASS_STATUS_RETRY_TTL );
		return false;
	}

	if ( ! alwayspass_is_checkable_domain( $domain ) ) {
		return false;
	}

	$response = wp_remote_get(
		add_query_arg( 'domain', rawurlencode( $domain ), alwayspass_status_endpoint() ),
		[
			'timeout'    => 5,
			'user-agent' => 'AlwaysPass-WP/' . ALWAYSPASS_VERSION,
		]
	);

	$connected = null;

	if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_array( $body ) && array_key_exists( 'connected', $body ) ) {
			$connected = (bool) $body['connected'];
		}
	}

	if ( null === $connected ) {
		set_transient( ALWAYSPASS_STATUS_RETRY_TRANSIENT, 1, ALWAYSPASS_STATUS_RETRY_TTL );
		return false;
	}

	update_option(
		ALWAYSPASS_STATUS_OPTION,
		[
			'connected'  => $connected,
			'domain'     => $domain,
			'checked_at' => time(),
		]
	);

	delete_transient( ALWAYSPASS_STATUS_RETRY_TRANSIENT );
	set_transient( ALWAYSPASS_STATUS_FRESH_TRANSIENT, 1, ALWAYSPASS_STATUS_TTL );

	return true;
}

/**
 * Asks the API now, regardless of freshness or back-off.
 *
 * An explicit admin request overrides both the freshness window and the
 * back-off: the admin has asked, so ask. Clearing them first also keeps a stale
 * retry transient from an earlier failure from blocking the request. Consent is
 * still required; without it the fetch is a no-op.
 *
 * @return bool True when the remote check succeeded.
 */
function alwayspass_force_fetch_site_status(): bool {
	delete_transient( ALWAYSPASS_STATUS_FRESH_TRANSIENT );
	delete_transient( ALWAYSPASS_STATUS_RETRY_TRANSIENT );

	return alwayspass_fetch_site_status();
}

/**
 * The stored status, with staleness derived.
 *
 * Never performs a request. Callers that want a refresh must ask for one — see
 * alwayspass_maybe_refresh_site_status().
 *
 * @return array {
 *     @type bool   $connected      Whether an account was found at the last successful check.
 *     @type string $domain         The domain that answer belongs to.
 *     @type int    $checked_at     Unix timestamp of the last successful check, 0 if never.
 *     @type bool   $ever_checked   Whether a check has ever succeeded.
 *     @type bool   $is_stale       Whether the stored answer is past its TTL.
 *     @type bool   $domain_changed Whether the site moved since the last check.
 * }
 */
function alwayspass_get_site_status() {
	$stored  = get_option( ALWAYSPASS_STATUS_OPTION );
	$current = alwayspass_current_domain();

	if ( ! is_array( $stored ) || ! isset( $stored['connected'] ) ) {
		return [
			'connected'      => false,
			'domain'         => $current,
			'checked_at'     => 0,
			'ever_checked'   => false,
			'is_stale'       => true,
			'domain_changed' => false,
		];
	}

	$stored_domain  = isset( $stored['domain'] ) ? (string) $stored['domain'] : '';
	$domain_changed = $stored_domain !== $current;

	return [
		// A stored "connected" belongs to the domain it was checked against. If
		// the site has since moved, that answer says nothing about the new one.
		'connected'      => (bool) $stored['connected'] && ! $domain_changed,
		'domain'         => $current,
		'checked_at'     => isset( $stored['checked_at'] ) ? (int) $stored['checked_at'] : 0,
		'ever_checked'   => true,
		'is_stale'       => ! get_transient( ALWAYSPASS_STATUS_FRESH_TRANSIENT ) || $domain_changed,
		'domain_changed' => $domain_changed,
	];
}

/**
 * Refreshes the stored status if it's due and we're not backing off.
 *
 * Only ever called from admin context and from cron — never from a front-end
 * request, where an outbound HTTP call would cost the visitor page time.
 *
 * Opening the plugin screen before consent sends nothing.
 *
 * @return void
 */
function alwayspass_maybe_refresh_site_status() {
	if ( ! alwayspass_has_consent() ) {
		return;
	}

	if ( get_transient( ALWAYSPASS_STATUS_FRESH_TRANSIENT ) && ! alwayspass_get_site_status()['domain_changed'] ) {
		return;
	}

	if ( get_transient( ALWAYSPASS_STATUS_RETRY_TRANSIENT ) ) {
		return;
	}

	alwayspass_fetch_site_status();
}

/**
 * Whether this site has an AlwaysPass account.
 *
 * A pure read of stored state — safe to call on every front-end request.
 *
 * A site that has never been checked successfully reads as not connected: with
 * no evidence an account exists, the script shouldn't be collecting data the
 * client can't see. Once a check has succeeded, that answer survives later
 * failures, so an API outage doesn't silently stop a paying client's monitoring.
 *
 * Consent is required as well. That way Disconnect stops injection even if a
 * stored answer survived, and a site upgraded from a build that never asked
 * stops injecting until an administrator clicks Connect.
 *
 * @return bool
 */
function alwayspass_is_account_connected() {
	$status = alwayspass_get_site_status();

	return alwayspass_has_consent() && $status['ever_checked'] && $status['connected'];
}

/**
 * Clears everything this module stores. Used on deactivation.
 *
 * @return void
 */
function alwayspass_clear_site_status() {
	delete_option( ALWAYSPASS_STATUS_OPTION );
	delete_transient( ALWAYSPASS_STATUS_FRESH_TRANSIENT );
	delete_transient( ALWAYSPASS_STATUS_RETRY_TRANSIENT );
}

add_action( ALWAYSPASS_CRON_HOOK, 'alwayspass_fetch_site_status' );
