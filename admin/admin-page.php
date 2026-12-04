<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$status                 = alwayspass_get_site_status();
$alwayspass_has_consent = alwayspass_has_consent();
$alwayspass_connected   = alwayspass_is_account_connected();
$alwayspass_checkable   = alwayspass_is_checkable_domain( $status['domain'] );
$alwayspass_is_enabled  = '1' === get_option( ALWAYSPASS_OPTION_KEY );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display value. It only selects which notice to render after alwayspass_handle_toggle() redirects here; it changes no state, and that handler already checks the capability and the nonce before acting.
$alwayspass_notice      = isset( $_GET['notice'] ) ? sanitize_text_field( wp_unslash( $_GET['notice'] ) ) : '';

// "Active" means the script is actually being served, which needs both an
// account and the admin's intent. The two are shown separately below so it is
// always clear which one is missing.
$alwayspass_is_active = $alwayspass_connected && $alwayspass_is_enabled;
?>
<div class="wrap alwayspass-wrap">

	<div class="alwayspass-header">
		<img
			src="<?php echo esc_url( plugin_dir_url( dirname( __FILE__ ) ) . 'assets/logo.svg' ); ?>"
			alt="<?php esc_attr_e( 'AlwaysPass', 'alwayspass' ); ?>"
			class="alwayspass-logo"
		>
		<p class="alwayspass-tagline"><?php esc_html_e( 'Core Web Vitals monitoring for your WordPress site.', 'alwayspass' ); ?></p>
	</div>

	<?php if ( 'enabled' === $alwayspass_notice ) : ?>
		<div class="notice notice-success is-dismissible alwayspass-notice">
			<p><?php esc_html_e( 'AlwaysPass script has been enabled and is now injected in your site\'s <head>.', 'alwayspass' ); ?></p>
		</div>
	<?php elseif ( 'disabled' === $alwayspass_notice ) : ?>
		<div class="notice notice-warning is-dismissible alwayspass-notice">
			<p><?php esc_html_e( 'AlwaysPass script has been disabled and removed from your site\'s <head>.', 'alwayspass' ); ?></p>
		</div>
	<?php elseif ( 'not_connected' === $alwayspass_notice ) : ?>
		<div class="notice notice-error is-dismissible alwayspass-notice">
			<p><?php esc_html_e( 'The script cannot be enabled until this site is registered in AlwaysPass.', 'alwayspass' ); ?></p>
		</div>
	<?php elseif ( 'rechecked' === $alwayspass_notice ) : ?>
		<div class="notice notice-success is-dismissible alwayspass-notice">
			<p><?php esc_html_e( 'Account status refreshed.', 'alwayspass' ); ?></p>
		</div>
	<?php elseif ( 'recheck_failed' === $alwayspass_notice && $status['ever_checked'] ) : ?>
		<div class="notice notice-error is-dismissible alwayspass-notice">
			<p><?php esc_html_e( 'Could not reach AlwaysPass. Please try again in a few minutes.', 'alwayspass' ); ?></p>
		</div>
	<?php elseif ( 'connected' === $alwayspass_notice ) : ?>
		<div class="notice notice-success is-dismissible alwayspass-notice">
			<p><?php esc_html_e( 'Connected. An AlwaysPass account was found for this site.', 'alwayspass' ); ?></p>
		</div>
	<?php elseif ( 'disconnected' === $alwayspass_notice ) : ?>
		<div class="notice notice-success is-dismissible alwayspass-notice">
			<p><?php esc_html_e( 'Disconnected. The plugin no longer contacts AlwaysPass and the monitoring script is not loaded.', 'alwayspass' ); ?></p>
		</div>
	<?php elseif ( 'consent_required' === $alwayspass_notice ) : ?>
		<div class="notice notice-error is-dismissible alwayspass-notice">
			<p><?php esc_html_e( 'Connect this site to AlwaysPass first.', 'alwayspass' ); ?></p>
		</div>
	<?php endif; ?>

	<?php
	// Only once a check has succeeded: before that, the card itself says the
	// site is not verified yet and offers Check again.
	if ( $alwayspass_has_consent && $status['ever_checked'] && $status['is_stale'] && 'recheck_failed' !== $alwayspass_notice ) :
		?>
		<div class="notice notice-warning alwayspass-notice alwayspass-notice--stale">
			<p><?php esc_html_e( 'We could not verify your AlwaysPass account just now. The status below is from the last successful check.', 'alwayspass' ); ?></p>
			<?php alwayspass_render_recheck_button( __( 'Check again', 'alwayspass' ), 'alwayspass-link-btn' ); ?>
		</div>
	<?php endif; ?>

	<div class="alwayspass-card">

		<?php if ( ! $alwayspass_has_consent && ! $alwayspass_checkable ) : ?>

			<div class="alwayspass-status-row">
				<div class="alwayspass-status-label"><?php esc_html_e( 'Not connected', 'alwayspass' ); ?></div>
				<div class="alwayspass-status-badge alwayspass-status-badge--inactive">
					<span class="alwayspass-status-dot"></span>
					<?php esc_html_e( 'Inactive', 'alwayspass' ); ?>
				</div>
			</div>

			<div class="alwayspass-info-panel">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
				<div>
					<p class="alwayspass-info-title"><?php esc_html_e( 'This site cannot be connected from a local address', 'alwayspass' ); ?></p>
					<p class="alwayspass-info-body">
						<?php
						printf(
							/* translators: %s: the site's address, e.g. localhost */
							esc_html__( 'AlwaysPass monitors sites on a public domain, such as example.com. This site\'s address, %s, is not a public domain, so nothing is sent to AlwaysPass and no script is loaded. Install the plugin on your live site to connect it.', 'alwayspass' ),
							'<code>' . esc_html( '' !== $status['domain'] ? $status['domain'] : home_url() ) . '</code>'
						);
						?>
					</p>
				</div>
			</div>

		<?php elseif ( ! $alwayspass_has_consent ) : ?>

			<div class="alwayspass-status-row">
				<div class="alwayspass-status-label"><?php esc_html_e( 'Not connected', 'alwayspass' ); ?></div>
				<div class="alwayspass-status-badge alwayspass-status-badge--inactive">
					<span class="alwayspass-status-dot"></span>
					<?php esc_html_e( 'Inactive', 'alwayspass' ); ?>
				</div>
			</div>

			<div class="alwayspass-info-panel">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
				<div>
					<p class="alwayspass-info-title"><?php esc_html_e( 'Connect this site to AlwaysPass', 'alwayspass' ); ?></p>
					<p class="alwayspass-info-body">
						<?php
						printf(
							/* translators: %s: the site's domain */
							esc_html__( 'To check whether this site has an AlwaysPass account, the plugin sends this site\'s domain, %s, to app.alwayspass.io.', 'alwayspass' ),
							'<code>' . esc_html( $status['domain'] ) . '</code>'
						);
						?>
					</p>
					<p class="alwayspass-info-body">
						<?php esc_html_e( 'Nothing is sent until you click Connect. After you connect, the check repeats once a day, and again when you open this screen if the last answer is older than 12 hours. If an account is found for this domain, the AlwaysPass monitoring script starts loading on your public pages for visitors, not for administrators, and measures Core Web Vitals in their browsers.', 'alwayspass' ); ?>
					</p>
					<p class="alwayspass-info-body">
						<?php
						printf(
							/* translators: %s: link to the AlwaysPass Privacy Policy */
							esc_html__( 'You can disconnect at any time from this screen. See the %s.', 'alwayspass' ),
							'<a href="' . esc_url( 'https://app.alwayspass.io/privacy-policy' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'AlwaysPass Privacy Policy', 'alwayspass' ) . '</a>'
						);
						?>
					</p>
				</div>
			</div>

			<hr class="alwayspass-divider">

			<div class="alwayspass-actions">
				<?php alwayspass_render_action_button( 'connect', __( 'Connect to AlwaysPass', 'alwayspass' ), 'alwayspass-btn alwayspass-btn--primary' ); ?>

				<a href="<?php echo esc_url( ALWAYSPASS_SIGNUP_URL ); ?>" target="_blank" rel="noopener noreferrer" class="alwayspass-btn alwayspass-btn--success">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
					<?php esc_html_e( 'Don\'t have an account? Sign up', 'alwayspass' ); ?>
				</a>
			</div>

		<?php elseif ( $alwayspass_connected ) : ?>

			<div class="alwayspass-status-row">
				<div class="alwayspass-status-label"><?php esc_html_e( 'Script status', 'alwayspass' ); ?></div>
				<div class="alwayspass-account-chip alwayspass-account-chip--connected">
					<?php esc_html_e( 'Account connected', 'alwayspass' ); ?>
					<span class="alwayspass-status-dot"></span>
				</div>
			</div>

			<div class="alwayspass-state-heading">
				<?php if ( $alwayspass_is_active ) : ?>
					<svg class="alwayspass-state-icon alwayspass-state-icon--ok" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="9 12 11.5 14.5 16 10"/></svg>
					<div>
						<span class="alwayspass-state-title alwayspass-state-title--ok"><?php esc_html_e( 'Active', 'alwayspass' ); ?></span>
						<span class="alwayspass-state-sub"><?php esc_html_e( 'Your site is connected and being monitored.', 'alwayspass' ); ?></span>
					</div>
				<?php else : ?>
					<svg class="alwayspass-state-icon alwayspass-state-icon--muted" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
					<div>
						<span class="alwayspass-state-title"><?php esc_html_e( 'Inactive', 'alwayspass' ); ?></span>
						<span class="alwayspass-state-sub"><?php esc_html_e( 'Your site is connected, but the script is turned off.', 'alwayspass' ); ?></span>
					</div>
				<?php endif; ?>
			</div>

			<div class="alwayspass-detail-row">
				<span class="alwayspass-detail-label"><?php esc_html_e( 'Site', 'alwayspass' ); ?></span>
				<span class="alwayspass-detail-value">
					<code id="alwayspass-site-domain"><?php echo esc_html( $status['domain'] ); ?></code>
					<button
						type="button"
						class="alwayspass-copy-btn"
						data-alwayspass-copy="<?php echo esc_attr( $status['domain'] ); ?>"
						data-copied-label="<?php esc_attr_e( 'Copied', 'alwayspass' ); ?>"
						aria-label="<?php esc_attr_e( 'Copy domain to clipboard', 'alwayspass' ); ?>"
						hidden
					>
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
					</button>
				</span>
			</div>

			<div class="alwayspass-detail-row">
				<span class="alwayspass-detail-label"><?php esc_html_e( 'Script URI', 'alwayspass' ); ?></span>
				<span class="alwayspass-detail-value"><code><?php echo esc_url( ALWAYSPASS_SCRIPT_URL ); ?></code></span>
			</div>

			<hr class="alwayspass-divider">

			<div class="alwayspass-actions">

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="alwayspass_toggle">
					<?php wp_nonce_field( 'alwayspass_toggle_nonce' ); ?>

					<?php if ( $alwayspass_is_enabled ) : ?>
						<input type="hidden" name="alwayspass_action" value="disable">
						<button type="submit" class="alwayspass-btn alwayspass-btn--danger">
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
							<?php esc_html_e( 'Disable script', 'alwayspass' ); ?>
						</button>
					<?php else : ?>
						<input type="hidden" name="alwayspass_action" value="enable">
						<button type="submit" class="alwayspass-btn alwayspass-btn--primary">
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
							<?php esc_html_e( 'Enable script', 'alwayspass' ); ?>
						</button>
					<?php endif; ?>
				</form>

				<a href="<?php echo esc_url( ALWAYSPASS_DASHBOARD_URL ); ?>" target="_blank" rel="noopener noreferrer" class="alwayspass-btn alwayspass-btn--success">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
					<?php esc_html_e( 'Go to dashboard', 'alwayspass' ); ?>
				</a>

				<button
					type="button"
					class="alwayspass-btn alwayspass-btn--outline"
					data-alwayspass-details-toggle
					aria-expanded="false"
					aria-controls="alwayspass-connection-details"
				>
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
					<?php esc_html_e( 'Connection details', 'alwayspass' ); ?>
				</button>

			</div>

			<?php
			// Ships expanded: with no JavaScript the toggle does nothing, so
			// the panel must already be reachable.
			?>
			<div class="alwayspass-details-panel" id="alwayspass-connection-details">
				<dl>
					<dt><?php esc_html_e( 'Domain checked', 'alwayspass' ); ?></dt>
					<dd><code><?php echo esc_html( $status['domain'] ); ?></code></dd>

					<dt><?php esc_html_e( 'Last checked', 'alwayspass' ); ?></dt>
					<dd>
						<?php
						if ( $status['checked_at'] ) {
							printf(
								/* translators: %s: human-readable time difference, e.g. "5 mins" */
								esc_html__( '%s ago', 'alwayspass' ),
								esc_html( human_time_diff( $status['checked_at'], time() ) )
							);
						} else {
							esc_html_e( 'Never', 'alwayspass' );
						}
						?>
					</dd>

					<dt><?php esc_html_e( 'Checked against', 'alwayspass' ); ?></dt>
					<dd><code><?php echo esc_html( alwayspass_status_endpoint() ); ?></code></dd>

					<dt><?php esc_html_e( 'Re-checked', 'alwayspass' ); ?></dt>
					<dd>
						<?php
						printf(
							/* translators: %s: human-readable duration, e.g. "12 hours" */
							esc_html__( 'Once a day, and when this screen is opened if the last answer is older than %s', 'alwayspass' ),
							esc_html( human_time_diff( 0, ALWAYSPASS_STATUS_TTL ) )
						);
						?>
					</dd>
				</dl>

				<?php alwayspass_render_recheck_button( __( 'Re-check now', 'alwayspass' ), 'alwayspass-btn alwayspass-btn--outline' ); ?>
				<?php alwayspass_render_action_button( 'disconnect', __( 'Disconnect', 'alwayspass' ), 'alwayspass-btn alwayspass-btn--outline' ); ?>
			</div>

		<?php else : ?>

			<div class="alwayspass-status-row">
				<div class="alwayspass-status-label">
					<?php
					if ( $status['ever_checked'] ) {
						esc_html_e( 'Account not found', 'alwayspass' );
					} else {
						esc_html_e( 'Not verified yet', 'alwayspass' );
					}
					?>
				</div>
				<div class="alwayspass-status-badge alwayspass-status-badge--inactive">
					<span class="alwayspass-status-dot"></span>
					<?php esc_html_e( 'Inactive', 'alwayspass' ); ?>
				</div>
			</div>

			<?php if ( $status['ever_checked'] ) : ?>
				<p class="alwayspass-warning-line">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
					<?php
					printf(
						/* translators: %s: the site's domain */
						esc_html__( '%s is not registered in AlwaysPass.', 'alwayspass' ),
						'<strong>' . esc_html( $status['domain'] ) . '</strong>'
					);
					?>
				</p>

				<p class="alwayspass-warning-sub">
					<?php esc_html_e( 'An AlwaysPass account is required to enable monitoring and view your Core Web Vitals data.', 'alwayspass' ); ?>
				</p>

				<div class="alwayspass-info-panel">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
					<div>
						<p class="alwayspass-info-title"><?php esc_html_e( 'What to do next?', 'alwayspass' ); ?></p>
						<p class="alwayspass-info-body">
							<?php esc_html_e( 'Create an AlwaysPass account for this site. Once it is registered, come back here and check again — you will then be able to enable the script and start monitoring.', 'alwayspass' ); ?>
						</p>
					</div>
				</div>
			<?php else : ?>
				<div class="alwayspass-info-panel">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
					<div>
						<p class="alwayspass-info-title"><?php esc_html_e( 'Could not verify this site with AlwaysPass yet', 'alwayspass' ); ?></p>
						<p class="alwayspass-info-body">
							<?php esc_html_e( 'The plugin could not get an answer from AlwaysPass. Press Check again in a few minutes. Nothing is loaded on your pages until this site is verified.', 'alwayspass' ); ?>
						</p>
					</div>
				</div>
			<?php endif; ?>

			<hr class="alwayspass-divider">

			<div class="alwayspass-actions">
				<?php if ( $status['ever_checked'] ) : ?>
					<a href="<?php echo esc_url( ALWAYSPASS_SIGNUP_URL ); ?>" target="_blank" rel="noopener noreferrer" class="alwayspass-btn alwayspass-btn--success">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
						<?php esc_html_e( 'Sign up for AlwaysPass', 'alwayspass' ); ?>
					</a>

				<?php endif; ?>

				<?php alwayspass_render_recheck_button( __( 'Check again', 'alwayspass' ), 'alwayspass-btn alwayspass-btn--outline' ); ?>
				<?php alwayspass_render_action_button( 'disconnect', __( 'Stop checking', 'alwayspass' ), 'alwayspass-link-btn' ); ?>
			</div>

			<?php if ( $status['ever_checked'] ) : ?>
			<p class="alwayspass-lock-note">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
				<?php esc_html_e( 'The monitoring script is not active and is not added to your site.', 'alwayspass' ); ?>
			</p>
			<?php endif; ?>

		<?php endif; ?>

	</div>

	<p class="alwayspass-footer-note">
		<?php
		printf(
			/* translators: %s: AlwaysPass website URL */
			esc_html__( 'Need help? Visit %s', 'alwayspass' ),
			'<a href="' . esc_url( ALWAYSPASS_DASHBOARD_URL ) . '" target="_blank" rel="noopener noreferrer">app.alwayspass.io</a>'
		);
		?>
	</p>

</div>
