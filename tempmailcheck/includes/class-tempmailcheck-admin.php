<?php
/**
 * Settings page, connection test and counters.
 *
 * @package TempMailCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens. Everything here requires the manage_options capability.
 */
class TempMailCheck_Admin {

	/**
	 * Settings page slug.
	 */
	const PAGE = 'tempmailcheck';

	/**
	 * Admin-ajax action (and nonce action) for "Test connection".
	 */
	const AJAX_ACTION = 'tempmailcheck_test_connection';

	/**
	 * Admin-post action (and nonce action) for resetting the counters.
	 */
	const RESET_ACTION = 'tempmailcheck_reset_stats';

	/**
	 * Nonce field name of the reset form (not _wpnonce, which the settings form on the same page uses).
	 */
	const RESET_NONCE = 'tempmailcheck_reset_nonce';

	/**
	 * Capability needed for everything on the settings page.
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Adds the admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_notices', array( __CLASS__, 'missing_key_notice' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_test_connection' ) );
		add_action( 'admin_post_' . self::RESET_ACTION, array( __CLASS__, 'handle_reset_stats' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TEMPMAILCHECK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Adds Settings > TempMailCheck.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_options_page(
			__( 'TempMailCheck', 'tempmailcheck' ),
			__( 'TempMailCheck', 'tempmailcheck' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Registers the option. options.php checks the nonce and manage_options before saving.
	 *
	 * @return void
	 */
	public static function register_setting() {
		register_setting(
			TempMailCheck_Settings::GROUP,
			TempMailCheck_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'TempMailCheck_Settings', 'sanitize' ),
				'default'           => TempMailCheck_Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Suggests text for the site's privacy policy (Settings > Privacy > Policy Guide).
	 *
	 * @return void
	 */
	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = sprintf(
			'<p class="privacy-policy-tutorial">%1$s</p><p><strong class="privacy-policy-tutorial">%2$s</strong> %3$s</p>',
			esc_html__( 'TempMailCheck checks email addresses entered in the forms you enabled. If you use it, consider adding text like this:', 'tempmailcheck' ),
			esc_html__( 'Suggested text:', 'tempmailcheck' ),
			sprintf(
				/* translators: 1: link to the TempMailCheck privacy policy. */
				esc_html__( 'When you register, place an order, comment or send a message, the email address you enter is sent to TempMailCheck to check that it is not a disposable or undeliverable address. TempMailCheck keeps a log of checked addresses for 90 days. See the %1$s.', 'tempmailcheck' ),
				'<a href="https://tempmailcheck.com/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'TempMailCheck privacy policy', 'tempmailcheck' ) . '</a>'
			)
		);

		wp_add_privacy_policy_content( 'TempMailCheck', wp_kses_post( $content ) );
	}

	/**
	 * URL of the settings page.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$settings = sprintf( '<a href="%s">%s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'tempmailcheck' ) );
		array_unshift( $links, $settings );
		return $links;
	}

	/**
	 * Loads the settings page script and styles, on that page only. Both ship with the plugin.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ) {
		if ( 'settings_page_' . self::PAGE !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'tempmailcheck-admin', plugins_url( 'assets/admin.css', TEMPMAILCHECK_FILE ), array(), TEMPMAILCHECK_VERSION );
		wp_enqueue_script( 'tempmailcheck-admin', plugins_url( 'assets/admin.js', TEMPMAILCHECK_FILE ), array(), TEMPMAILCHECK_VERSION, true );
		wp_localize_script(
			'tempmailcheck-admin',
			'tempmailcheckAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::AJAX_ACTION ),
				'i18n'    => array(
					'testing' => __( 'Testing…', 'tempmailcheck' ),
					'failed'  => __( 'The test could not run. Reload the page and try again.', 'tempmailcheck' ),
				),
			)
		);
	}

	/**
	 * On the Plugins screen, reminds admins to add a key.
	 *
	 * @return void
	 */
	public static function missing_key_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( self::CAPABILITY ) || '' !== TempMailCheck_Settings::api_key() ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'TempMailCheck has no API key yet, so no email addresses are checked.', 'tempmailcheck' ),
			esc_url( self::page_url() ),
			esc_html__( 'Add your API key', 'tempmailcheck' )
		);
	}

	/**
	 * AJAX: tests the typed key, or the saved one, against GET /account.
	 *
	 * @return void
	 */
	public static function ajax_test_connection() {
		check_ajax_referer( self::AJAX_ACTION, 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'tempmailcheck' ) ), 403 );
		}

		$key = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
		if ( '' === $key ) {
			$key = TempMailCheck_Settings::api_key();
		}
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Enter your API key first.', 'tempmailcheck' ) ), 400 );
		}
		if ( ! TempMailCheck_Settings::is_valid_key_format( $key ) ) {
			wp_send_json_error( array( 'message' => __( 'That does not look like a TempMailCheck API key (32 to 64 letters and digits).', 'tempmailcheck' ) ), 400 );
		}

		$api     = new TempMailCheck_API( $key );
		$account = $api->get_account();
		if ( is_wp_error( $account ) ) {
			wp_send_json_error( array( 'message' => $account->get_error_message() ) );
		}

		$plan = '' !== $account['plan'] ? ucfirst( $account['plan'] ) : __( 'unknown', 'tempmailcheck' );
		if ( null === $account['credits_remaining'] ) {
			/* translators: %s: plan name, e.g. "Free" or "Pro". */
			$message = sprintf( __( 'Connected. Plan: %s.', 'tempmailcheck' ), $plan );
		} else {
			$message = sprintf(
				/* translators: 1: plan name, e.g. "Free" or "Pro". 2: number of checks left. */
				__( 'Connected. Plan: %1$s. Checks left: %2$s.', 'tempmailcheck' ),
				$plan,
				number_format_i18n( $account['credits_remaining'] )
			);
		}

		wp_send_json_success(
			array(
				'message' => $message,
				'plan'    => $account['plan'],
			)
		);
	}

	/**
	 * Admin-post: resets the counters, then returns to the settings page.
	 *
	 * @return void
	 */
	public static function handle_reset_stats() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'tempmailcheck' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::RESET_ACTION, self::RESET_NONCE );

		TempMailCheck_Stats::reset();

		wp_safe_redirect( add_query_arg( 'tempmailcheck-reset', '1', self::page_url() ) );
		exit;
	}

	/**
	 * Last four characters of a key, for display. The full key is never printed.
	 *
	 * @param string $key API key.
	 * @return string
	 */
	public static function mask_key( $key ) {
		$key = (string) $key;
		if ( strlen( $key ) <= 8 ) {
			return str_repeat( '•', 8 );
		}
		return str_repeat( '•', 8 ) . substr( $key, -4 );
	}

	/**
	 * Renders Settings > TempMailCheck.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$settings = TempMailCheck_Settings::get();
		$name     = TempMailCheck_Settings::OPTION;
		?>
		<div class="wrap tempmailcheck-wrap">
			<h1><?php esc_html_e( 'TempMailCheck', 'tempmailcheck' ); ?></h1>
			<p class="tempmailcheck-intro">
				<?php esc_html_e( 'Refuses disposable, temporary and undeliverable email addresses on the forms you choose below. If TempMailCheck cannot answer (timeout, outage, used-up quota), the address is accepted, so real visitors are never blocked by a problem on our side.', 'tempmailcheck' ); ?>
			</p>
			<?php
			// Display-only flag set by handle_reset_stats(), which checks a nonce before redirecting here.
			if ( isset( $_GET['tempmailcheck-reset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Counters reset.', 'tempmailcheck' ) . '</p></div>';
			}

			self::render_stats();
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
				<?php settings_fields( TempMailCheck_Settings::GROUP ); ?>

				<h2><?php esc_html_e( 'API key', 'tempmailcheck' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="tempmailcheck-api-key"><?php esc_html_e( 'API key', 'tempmailcheck' ); ?></label></th>
						<td><?php self::render_key_field( $settings ); ?></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'What to block', 'tempmailcheck' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Refuse addresses that are', 'tempmailcheck' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Refuse addresses that are', 'tempmailcheck' ); ?></legend>
								<?php
								foreach ( self::block_options() as $key => $option ) {
									self::render_checkbox( $name . '[' . $key . ']', 'tempmailcheck-' . $key, $settings[ $key ], $option['label'], $option['description'] );
								}
								?>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Where to check', 'tempmailcheck' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Forms', 'tempmailcheck' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Forms', 'tempmailcheck' ); ?></legend>
								<?php self::render_integrations( $settings ); ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Administrators and other users who can manage users are never checked.', 'tempmailcheck' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Message and exceptions', 'tempmailcheck' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="tempmailcheck-message"><?php esc_html_e( 'Error message', 'tempmailcheck' ); ?></label></th>
						<td>
							<input type="text" class="large-text" id="tempmailcheck-message" name="<?php echo esc_attr( $name ); ?>[message]" value="<?php echo esc_attr( $settings['message'] ); ?>" placeholder="<?php echo esc_attr( TempMailCheck_Settings::default_message() ); ?>" maxlength="<?php echo esc_attr( (string) TempMailCheck_Settings::MESSAGE_MAX_LENGTH ); ?>">
							<p class="description">
								<?php
								printf(
									/* translators: %s: the {reason} placeholder. */
									esc_html__( 'Shown to the visitor when an address is refused. %s is replaced by the reason, for example "mailinator.com is a disposable (temporary) email provider." Reasons are in English; leave the placeholder out to show only your own text. Leave the field empty for the default.', 'tempmailcheck' ),
									'<code>{reason}</code>'
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="tempmailcheck-allowlist"><?php esc_html_e( 'Always allow these domains', 'tempmailcheck' ); ?></label></th>
						<td>
							<textarea class="large-text code" rows="4" id="tempmailcheck-allowlist" name="<?php echo esc_attr( $name ); ?>[allowlist]" placeholder="example.com"><?php echo esc_textarea( implode( "\n", $settings['allowlist'] ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One domain per line. Addresses at these domains and their subdomains are accepted without calling the API.', 'tempmailcheck' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<p class="tempmailcheck-privacy">
				<?php
				printf(
					/* translators: 1: link to the TempMailCheck privacy policy, 2: link to the terms of service. */
					esc_html__( 'Addresses entered in the forms you select are sent to TempMailCheck (api.tempmailcheck.com) to be checked. See the %1$s and %2$s.', 'tempmailcheck' ),
					'<a href="https://tempmailcheck.com/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'privacy policy', 'tempmailcheck' ) . '</a>',
					'<a href="https://tempmailcheck.com/terms" target="_blank" rel="noopener noreferrer">' . esc_html__( 'terms of service', 'tempmailcheck' ) . '</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * The "what to block" options.
	 *
	 * @return array[]
	 */
	private static function block_options() {
		return array(
			'block_disposable'    => array(
				'label'       => __( 'Disposable', 'tempmailcheck' ),
				'description' => __( 'Temporary inboxes such as Mailinator or 10 Minute Mail.', 'tempmailcheck' ),
			),
			'block_undeliverable' => array(
				'label'       => __( 'Undeliverable', 'tempmailcheck' ),
				'description' => __( 'The domain has no mail server, so mail sent there is lost.', 'tempmailcheck' ),
			),
			'block_invalid'       => array(
				'label'       => __( 'Invalid', 'tempmailcheck' ),
				'description' => __( 'Not a valid email address format.', 'tempmailcheck' ),
			),
			'block_relay'         => array(
				'label'       => __( 'Privacy relays', 'tempmailcheck' ),
				'description' => __( 'Forwarding aliases such as Apple Hide My Email, Firefox Relay or DuckDuckGo. They reach a real, long-lived inbox, so most sites accept them.', 'tempmailcheck' ),
			),
			'block_random'        => array(
				'label'       => __( 'Random-looking (Pro and Premium plans)', 'tempmailcheck' ),
				'description' => __( 'The part before the @ looks machine-generated (xkqzvbtrw@...), common in scripted signups.', 'tempmailcheck' ),
			),
			'block_risky'         => array(
				'label'       => __( 'Any other risky address (Pro and Premium plans)', 'tempmailcheck' ),
				'description' => __( 'Also refuses likely typos, domains registered in the last 30 days and role accounts such as info@. Privacy relays follow their own setting above.', 'tempmailcheck' ),
			),
		);
	}

	/**
	 * Renders a checkbox with a label and description.
	 *
	 * @param string $field_name  Input name.
	 * @param string $id          Input ID.
	 * @param bool   $checked     Whether it is checked.
	 * @param string $label       Label.
	 * @param string $description Description.
	 * @param bool   $disabled    Whether it is disabled.
	 * @param string $note        Extra note shown after the description.
	 * @return void
	 */
	private static function render_checkbox( $field_name, $id, $checked, $label, $description, $disabled = false, $note = '' ) {
		?>
		<p class="tempmailcheck-option<?php echo $disabled ? ' tempmailcheck-unavailable' : ''; ?>">
			<label for="<?php echo esc_attr( $id ); ?>">
				<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field_name ); ?>" value="1" <?php checked( $checked ); ?> <?php disabled( $disabled ); ?>>
				<strong><?php echo esc_html( $label ); ?></strong>
			</label>
			<br><span class="description"><?php echo esc_html( $description ); ?></span>
			<?php if ( '' !== $note ) : ?>
				<br><span class="description tempmailcheck-note"><?php echo esc_html( $note ); ?></span>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Renders the integration checkboxes. Plugins that are not active are shown disabled.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private static function render_integrations( array $settings ) {
		foreach ( TempMailCheck_Settings::integrations() as $id => $integration ) {
			$available = TempMailCheck_Settings::is_available( $id );
			$note      = '';

			if ( ! $available ) {
				$note = sprintf(
					/* translators: %s: plugin name, e.g. "WooCommerce". */
					__( 'Not available: %s is not active.', 'tempmailcheck' ),
					$integration['plugin']
				);
			} elseif ( 'wp_registration' === $id && ! get_option( 'users_can_register' ) && ! is_multisite() ) {
				$note = __( 'Registration is currently closed ("Anyone can register" is off in Settings > General).', 'tempmailcheck' );
			} elseif ( 'woo_checkout' === $id && defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '9.9', '<' ) ) {
				$note = __( 'Your WooCommerce version only supports the classic checkout here. Update to WooCommerce 9.9 or later to check the Checkout block too.', 'tempmailcheck' );
			}

			self::render_checkbox(
				TempMailCheck_Settings::OPTION . '[integrations][' . $id . ']',
				'tempmailcheck-integration-' . $id,
				$available && $settings['integrations'][ $id ],
				$integration['label'],
				$integration['description'],
				! $available,
				$note
			);
		}
	}

	/**
	 * Renders the API key field. The saved key is never printed, only its last four characters.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private static function render_key_field( array $settings ) {
		$name          = TempMailCheck_Settings::OPTION;
		$from_constant = TempMailCheck_Settings::key_from_constant();
		$key           = TempMailCheck_Settings::api_key();

		if ( $from_constant ) {
			$placeholder = sprintf(
				/* translators: %s: masked API key, e.g. "••••••••1a2b". */
				__( 'Set in wp-config.php (%s)', 'tempmailcheck' ),
				self::mask_key( $key )
			);
		} elseif ( '' !== $key ) {
			$placeholder = sprintf(
				/* translators: %s: masked API key, e.g. "••••••••1a2b". */
				__( 'Saved (%s). Leave blank to keep it.', 'tempmailcheck' ),
				self::mask_key( $key )
			);
		} else {
			$placeholder = __( 'Paste your API key', 'tempmailcheck' );
		}
		?>
		<input type="password" class="regular-text" id="tempmailcheck-api-key" name="<?php echo esc_attr( $name ); ?>[api_key]" value="" autocomplete="off" spellcheck="false" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php disabled( $from_constant ); ?>>
		<button type="button" class="button" id="tempmailcheck-test"><?php esc_html_e( 'Test connection', 'tempmailcheck' ); ?></button>
		<span id="tempmailcheck-test-result" class="tempmailcheck-test-result" role="status" aria-live="polite"></span>
		<?php if ( '' !== $settings['api_key'] && ! $from_constant ) : ?>
			<p>
				<label for="tempmailcheck-api-key-remove">
					<input type="checkbox" id="tempmailcheck-api-key-remove" name="<?php echo esc_attr( $name ); ?>[api_key_remove]" value="1">
					<?php esc_html_e( 'Remove the saved key', 'tempmailcheck' ); ?>
				</label>
			</p>
		<?php endif; ?>
		<p class="description">
			<?php
			if ( $from_constant ) {
				esc_html_e( 'The key comes from the TEMPMAILCHECK_API_KEY constant in wp-config.php. Change it there.', 'tempmailcheck' );
			} else {
				printf(
					/* translators: %s: link to the TempMailCheck dashboard. */
					esc_html__( 'Get a free key from the %s. It is stored in your database and only sent to api.tempmailcheck.com. You can also define TEMPMAILCHECK_API_KEY in wp-config.php instead.', 'tempmailcheck' ),
					'<a href="https://tempmailcheck.com/dashboard/login" target="_blank" rel="noopener noreferrer">' . esc_html__( 'TempMailCheck dashboard', 'tempmailcheck' ) . '</a>'
				);
			}
			?>
		</p>
		<?php
	}

	/**
	 * Renders the counters and the reset button.
	 *
	 * @return void
	 */
	private static function render_stats() {
		$stats        = TempMailCheck_Stats::get();
		$integrations = TempMailCheck_Settings::integrations();
		?>
		<div class="tempmailcheck-stats">
			<h2><?php esc_html_e( 'Blocked so far', 'tempmailcheck' ); ?></h2>
			<p>
				<span class="tempmailcheck-count"><?php echo esc_html( number_format_i18n( $stats['blocked'] ) ); ?></span>
				<?php
				if ( $stats['since'] ) {
					printf(
						/* translators: %s: date the counters started. */
						esc_html__( 'addresses refused since %s', 'tempmailcheck' ),
						esc_html( wp_date( get_option( 'date_format' ), $stats['since'] ) )
					);
				} else {
					esc_html_e( 'addresses refused', 'tempmailcheck' );
				}
				?>
			</p>
			<?php if ( $stats['contexts'] ) : ?>
				<ul class="tempmailcheck-breakdown">
					<?php foreach ( $stats['contexts'] as $context => $count ) : ?>
						<li><?php echo esc_html( isset( $integrations[ $context ] ) ? $integrations[ $context ]['label'] : $context ); ?>: <?php echo esc_html( number_format_i18n( $count ) ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $stats['skipped'] ) : ?>
				<p>
					<?php
					printf(
						/* translators: %s: number of checks. */
						esc_html__( 'Let through because TempMailCheck could not answer: %s', 'tempmailcheck' ),
						esc_html( number_format_i18n( $stats['skipped'] ) )
					);
					?>
				</p>
			<?php endif; ?>
			<?php if ( $stats['last_error'] && ! empty( $stats['last_error']['message'] ) ) : ?>
				<p class="tempmailcheck-last-error">
					<?php
					printf(
						/* translators: 1: error message, 2: date and time. */
						esc_html__( 'Last problem: %1$s (%2$s)', 'tempmailcheck' ),
						esc_html( $stats['last_error']['message'] ),
						esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), absint( $stats['last_error']['time'] ) ) )
					);
					?>
				</p>
			<?php endif; ?>
			<?php if ( $stats['blocked'] || $stats['skipped'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::RESET_ACTION ); ?>">
					<?php wp_nonce_field( self::RESET_ACTION, self::RESET_NONCE ); ?>
					<?php submit_button( __( 'Reset counters', 'tempmailcheck' ), 'secondary small', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
