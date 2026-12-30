<?php
/**
 * End-to-end HTTP tests against a real WordPress 7.2 + SQLite site with WooCommerce, CF7 and WPForms.
 * The TempMailCheck API is mocked by the scratch mu-plugin tmc-test-harness.php.
 *
 * Usage: php e2e.php <base url> <wp root> <wp-cli wrapper>
 */

$base = $argv[1];
$root = $argv[2];
$wp   = $argv[3];
$tmp_dir = dirname( rtrim( $root, '/' ) ) . '/e2e-tmp';
if ( ! is_dir( $tmp_dir ) ) {
	mkdir( $tmp_dir, 0700, true );
}

$pass = 0;
$fail = 0;
function check( $name, $ok, $detail = '' ) {
	global $pass, $fail;
	if ( $ok ) {
		$pass++;
		echo "PASS  $name\n";
	} else {
		$fail++;
		echo "FAIL  $name" . ( $detail ? "\n      " . substr( preg_replace( '/\s+/', ' ', $detail ), 0, 600 ) : '' ) . "\n";
	}
}

function http( $method, $url, $data = null, array $opts = array() ) {
	global $base;
	$ch = curl_init( 0 === strpos( $url, 'http' ) ? $url : $base . $url );
	$headers = $opts['headers'] ?? array();
	curl_setopt_array( $ch, array(
		CURLOPT_CUSTOMREQUEST  => $method,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HEADER         => true,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_TIMEOUT        => 120,
	) );
	if ( isset( $opts['jar'] ) ) {
		curl_setopt( $ch, CURLOPT_COOKIEJAR, $opts['jar'] );
		curl_setopt( $ch, CURLOPT_COOKIEFILE, $opts['jar'] );
	}
	if ( null !== $data ) {
		if ( ! empty( $opts['json'] ) ) {
			$headers[] = 'Content-Type: application/json';
			curl_setopt( $ch, CURLOPT_POSTFIELDS, json_encode( $data ) );
		} elseif ( ! empty( $opts['multipart'] ) ) {
			curl_setopt( $ch, CURLOPT_POSTFIELDS, $data );
		} else {
			curl_setopt( $ch, CURLOPT_POSTFIELDS, http_build_query( $data ) );
		}
	}
	curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
	$raw    = curl_exec( $ch );
	$status = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	$hsize  = curl_getinfo( $ch, CURLINFO_HEADER_SIZE );
	return array(
		'status'  => $status,
		'headers' => substr( $raw, 0, $hsize ),
		'body'    => substr( $raw, $hsize ),
	);
}

function header_value( $headers, $name ) {
	return preg_match( '/^' . preg_quote( $name, '/' ) . ':\s*(.+)$/mi', $headers, $m ) ? trim( $m[1] ) : '';
}

function wpcli( $args ) {
	global $wp;
	return trim( (string) shell_exec( escapeshellarg( $wp ) . ' ' . $args . ' 2>/dev/null' ) );
}

function settings_update( array $changes ) {
	$settings = json_decode( wpcli( 'option get tempmailcheck_settings --format=json' ), true );
	$settings = array_replace_recursive( $settings, $changes );
	global $tmp_dir;
	file_put_contents( $tmp_dir . '/tmc-settings.json', json_encode( $settings ) );
	wpcli( 'option update tempmailcheck_settings --format=json < ' . escapeshellarg( $tmp_dir . '/tmc-settings.json' ) );
}

function new_jar( $name ) {
	global $tmp_dir;
	$file = $tmp_dir . '/' . $name . '.jar';
	@unlink( $file );
	return $file;
}

$ids = json_decode( $argv[4], true );
$msg_disposable = 'mailinator.com is a disposable (temporary) email provider. Please use a different email address.';
@unlink( $root . '/wp-content/tmc-http.log' );
wpcli( 'option delete tempmailcheck_stats' );
wpcli( 'transient delete --all' );

// ---------------------------------------------------------------- WordPress registration.
$r = http( 'POST', '/wp-login.php?action=register', array( 'user_login' => 'e2e_disp', 'user_email' => 'jane@mailinator.com', 'wp-submit' => 'Register' ) );
check( 'wp-login register: disposable refused with reason', 200 === $r['status'] && false !== strpos( $r['body'], '<strong>Error:</strong> ' . $msg_disposable ), $r['status'] . ' ' . strip_tags( $r['body'] ) );
check( 'wp-login register: no user created for disposable', '' === wpcli( 'user get e2e_disp --field=ID' ) );

$r = http( 'POST', '/wp-login.php?action=register', array( 'user_login' => 'e2e_nomx', 'user_email' => 'jane@nomx-example.com', 'wp-submit' => 'Register' ) );
check( 'wp-login register: undeliverable refused', false !== strpos( $r['body'], 'has no mail server' ) );

$r = http( 'POST', '/wp-login.php?action=register', array( 'user_login' => 'e2e_legit', 'user_email' => 'jane.legit@gmail.com', 'wp-submit' => 'Register' ) );
check( 'wp-login register: legit accepted (redirect to checkemail)', 302 === $r['status'] && false !== strpos( header_value( $r['headers'], 'Location' ), 'checkemail=registered' ), $r['status'] . ' ' . header_value( $r['headers'], 'Location' ) );

$r = http( 'POST', '/wp-login.php?action=register', array( 'user_login' => 'e2e_relay', 'user_email' => 'x7k2@privaterelay.appleid.com', 'wp-submit' => 'Register' ) );
check( 'wp-login register: privacy relay accepted by default', 302 === $r['status'] );

foreach ( array( 'timeout', 'quota', 'ratelimit', 'servererror' ) as $failure ) {
	$r = http( 'POST', '/wp-login.php?action=register', array( 'user_login' => 'e2e_' . $failure, 'user_email' => 'jane@' . $failure . '.example.com', 'wp-submit' => 'Register' ) );
	check( "wp-login register: fails open on $failure", 302 === $r['status'], $r['status'] . ' ' . strip_tags( $r['body'] ) );
}

$r = http( 'POST', '/wp-login.php?action=register', array( 'user_login' => 'e2e_allow', 'user_email' => 'jane@partner-example.com', 'wp-submit' => 'Register' ) );
check( 'wp-login register: allowlisted domain accepted', 302 === $r['status'] );

settings_update( array( 'block_relay' => true ) );
$r = http( 'POST', '/wp-login.php?action=register', array( 'user_login' => 'e2e_relay2', 'user_email' => 'y8z3@privaterelay.appleid.com', 'wp-submit' => 'Register' ) );
check( 'wp-login register: privacy relay refused when enabled', 200 === $r['status'] && false !== strpos( $r['body'], 'Apple Hide My Email' ) );
settings_update( array( 'block_relay' => false ) );

// ---------------------------------------------------------------- Comments.
$r = http( 'POST', '/wp-comments-post.php', array( 'comment_post_ID' => $ids['post'], 'author' => 'Jane', 'email' => 'jane@mailinator.com', 'comment' => 'Hello there from a temp inbox', 'submit' => 'Post Comment' ) );
check( 'comment: disposable refused with HTTP 403 and reason', 403 === $r['status'] && false !== strpos( $r['body'], $msg_disposable ), $r['status'] . ' ' . strip_tags( $r['body'] ) );
$r = http( 'POST', '/wp-comments-post.php', array( 'comment_post_ID' => $ids['post'], 'author' => 'Jane', 'email' => 'jane.comment@gmail.com', 'comment' => 'Hello there from gmail', 'submit' => 'Post Comment' ) );
check( 'comment: legit accepted', 302 === $r['status'], $r['status'] . ' ' . strip_tags( $r['body'] ) );
$r = http( 'POST', '/?rest_route=/wp/v2/comments', array( 'post' => $ids['post'], 'author_name' => 'Jane', 'author_email' => 'jane2@mailinator.com', 'content' => 'REST comment from temp inbox' ) );
$j = json_decode( $r['body'], true );
check( 'comment via REST API: refused with 403 JSON', 403 === $r['status'] && 'tempmailcheck_blocked' === ( $j['code'] ?? '' ), $r['status'] . ' ' . $r['body'] );

// ---------------------------------------------------------------- WooCommerce My Account registration.
$jar = new_jar( 'myaccount' );
$r   = http( 'GET', '/?page_id=' . $ids['myaccount'], null, array( 'jar' => $jar ) );
preg_match( '/name="woocommerce-register-nonce" value="([^"]+)"/', $r['body'], $m );
$nonce = $m[1] ?? '';
check( 'my account: register form present', '' !== $nonce );
$r = http( 'POST', '/?page_id=' . $ids['myaccount'], array( 'email' => 'shopper@mailinator.com', 'woocommerce-register-nonce' => $nonce, '_wp_http_referer' => '/?page_id=' . $ids['myaccount'], 'register' => 'Register' ), array( 'jar' => $jar ) );
check( 'my account: disposable refused with notice', false !== strpos( $r['body'], $msg_disposable ), $r['status'] . ' ' . substr( strip_tags( $r['body'] ), 0, 300 ) );
check( 'my account: no customer created', '' === wpcli( 'user get shopper@mailinator.com --field=ID' ) );
$r = http( 'POST', '/?page_id=' . $ids['myaccount'], array( 'email' => 'shopper.legit@gmail.com', 'woocommerce-register-nonce' => $nonce, '_wp_http_referer' => '/?page_id=' . $ids['myaccount'], 'register' => 'Register' ), array( 'jar' => $jar ) );
check( 'my account: legit customer created', '' !== wpcli( 'user get shopper.legit@gmail.com --field=ID' ), $r['status'] );

// ---------------------------------------------------------------- WooCommerce classic checkout.
$billing = array(
	'billing_first_name' => 'Jane', 'billing_last_name' => 'Doe', 'billing_country' => 'US', 'billing_address_1' => '1 Main St',
	'billing_city' => 'San Francisco', 'billing_state' => 'CA', 'billing_postcode' => '94105', 'billing_phone' => '5555555555',
	'payment_method' => 'bacs', 'terms' => '1', 'terms-field' => '1',
);
function classic_checkout( $email, $name ) {
	global $ids, $billing;
	$jar = new_jar( 'classic-' . $name );
	http( 'GET', '/?add-to-cart=' . $ids['product'], null, array( 'jar' => $jar ) );
	$r = http( 'GET', '/?page_id=' . $ids['classic_checkout'], null, array( 'jar' => $jar ) );
	preg_match( '/name="woocommerce-process-checkout-nonce" value="([^"]+)"/', $r['body'], $m );
	$fields = $billing + array( 'billing_email' => $email, 'woocommerce-process-checkout-nonce' => $m[1] ?? '', '_wp_http_referer' => '/?wc-ajax=update_order_review' );
	$r      = http( 'POST', '/?wc-ajax=checkout', $fields, array( 'jar' => $jar ) );
	return json_decode( $r['body'], true ) ?: array( 'raw' => $r['body'] );
}
$j = classic_checkout( 'buyer@mailinator.com', 'disp' );
check( 'classic checkout: disposable refused', 'failure' === ( $j['result'] ?? '' ) && false !== strpos( $j['messages'] ?? '', $msg_disposable ), json_encode( $j ) );
$j = classic_checkout( 'buyer.legit@gmail.com', 'legit' );
check( 'classic checkout: legit order placed', 'success' === ( $j['result'] ?? '' ), json_encode( $j ) );

// ---------------------------------------------------------------- WooCommerce Checkout block (Store API).
function store_api_checkout( $email, $name, array $extra = array() ) {
	global $ids;
	$jar   = new_jar( 'store-' . $name );
	$r     = http( 'GET', '/?rest_route=/wc/store/v1/cart', null, array( 'jar' => $jar ) );
	$nonce = header_value( $r['headers'], 'Nonce' );
	$token = header_value( $r['headers'], 'Cart-Token' );
	$h     = array( 'Nonce: ' . $nonce, 'Cart-Token: ' . $token );
	http( 'POST', '/?rest_route=/wc/store/v1/cart/add-item', array( 'id' => $ids['product'], 'quantity' => 1 ), array( 'jar' => $jar, 'json' => true, 'headers' => $h ) );
	$address = array( 'first_name' => 'Jane', 'last_name' => 'Doe', 'address_1' => '1 Main St', 'city' => 'San Francisco', 'state' => 'CA', 'postcode' => '94105', 'country' => 'US', 'phone' => '5555555555' );
	$body    = array_merge( array( 'billing_address' => $address + array( 'email' => $email ), 'shipping_address' => $address, 'payment_method' => 'bacs' ), $extra );
	$r       = http( 'POST', '/?rest_route=/wc/store/v1/checkout', $body, array( 'jar' => $jar, 'json' => true, 'headers' => $h ) );
	return array( $r['status'], json_decode( $r['body'], true ) ?: array( 'raw' => $r['body'] ) );
}
list( $status, $j ) = store_api_checkout( 'blockbuyer@mailinator.com', 'disp' );
check( 'block checkout (Store API): disposable refused with 400', 400 === $status && $msg_disposable === ( $j['message'] ?? '' ), $status . ' ' . json_encode( $j ) );
list( $status, $j ) = store_api_checkout( 'blockbuyer.legit@gmail.com', 'legit' );
check( 'block checkout (Store API): legit order placed', 200 === $status && ! empty( $j['order_id'] ), $status . ' ' . json_encode( $j ) );
list( $status, $j ) = store_api_checkout( 'blockbuyer@timeout.example.com', 'timeout' );
check( 'block checkout (Store API): fails open on timeout', 200 === $status && ! empty( $j['order_id'] ), $status . ' ' . json_encode( $j ) );

// Apostrophe in the message: WooCommerce escapes once; we must not escape again.
settings_update( array( 'message' => "We don't accept this: {reason}" ) );
list( $status, $j ) = store_api_checkout( 'blockbuyer2@mailinator.com', 'apos' );
check( 'block checkout (Store API): message escaped once, not twice', 400 === $status && 'We don&#039;t accept this: mailinator.com is a disposable (temporary) email provider.' === ( $j['message'] ?? '' ), json_encode( $j ) );
wpcli( 'option update woocommerce_enable_signup_and_login_from_checkout yes' );
list( $status, $j ) = store_api_checkout( 'newacct@mailinator.com', 'acct', array( 'create_account' => true, 'customer_password' => 'Sup3r-Secret-pass!' ) );
check( 'block checkout with account creation: refused once-escaped', 400 === $status && 'We don&#039;t accept this: mailinator.com is a disposable (temporary) email provider.' === ( $j['message'] ?? '' ), $status . ' ' . json_encode( $j ) );
settings_update( array( 'message' => '' ) );

// ---------------------------------------------------------------- Contact Form 7 (REST feedback endpoint).
function cf7_submit( $email ) {
	global $ids;
	$fields = array(
		'_wpcf7' => $ids['cf7'], '_wpcf7_version' => '6.2.7', '_wpcf7_locale' => 'en_US', '_wpcf7_unit_tag' => 'wpcf7-f' . $ids['cf7'] . '-o1',
		'_wpcf7_container_post' => '0', 'your-name' => 'Jane', 'your-email' => $email, 'your-subject' => 'Hello', 'your-message' => 'Testing the form.',
	);
	$r = http( 'POST', '/?rest_route=/contact-form-7/v1/contact-forms/' . $ids['cf7'] . '/feedback', $fields, array( 'multipart' => true ) );
	return json_decode( $r['body'], true ) ?: array( 'raw' => $r['body'] );
}
$j = cf7_submit( 'jane@mailinator.com' );
$messages = array_column( $j['invalid_fields'] ?? array(), 'message' );
check( 'cf7: disposable refused on the email field', 'validation_failed' === ( $j['status'] ?? '' ) && in_array( $msg_disposable, $messages, true ), json_encode( $j ) );
$j = cf7_submit( 'jane.cf7@gmail.com' );
check( 'cf7: legit passes validation', isset( $j['status'] ) && 'validation_failed' !== $j['status'], json_encode( $j ) );

// ---------------------------------------------------------------- WPForms (AJAX submit).
function wpforms_submit( $email ) {
	global $ids;
	$fields = array(
		'action' => 'wpforms_submit', 'wpforms[id]' => $ids['wpforms'], 'wpforms[post_id]' => $ids['wpforms_page'],
		'wpforms[fields][1]' => 'Jane', 'wpforms[fields][2]' => $email, 'wpforms[submit]' => 'wpforms-submit', 'page_url' => 'http://127.0.0.1:8899/?page_id=' . $ids['wpforms_page'],
		'page_title' => 'WPForms', 'page_id' => $ids['wpforms_page'],
	);
	$r = http( 'POST', '/wp-admin/admin-ajax.php', $fields, array( 'multipart' => true ) );
	return json_decode( $r['body'], true ) ?: array( 'raw' => $r['body'] );
}
$j = wpforms_submit( 'jane@mailinator.com' );
$flat = json_encode( $j );
check( 'wpforms: disposable refused on the email field', false === ( $j['success'] ?? true ) && false !== strpos( $flat, 'mailinator.com is a disposable' ), $flat );
$j = wpforms_submit( 'jane.wpforms@gmail.com' );
check( 'wpforms: legit accepted', true === ( $j['success'] ?? false ), json_encode( $j ) );

// ---------------------------------------------------------------- Admin: settings page, test connection, user creation.
$admin = new_jar( 'admin' );
http( 'GET', '/wp-login.php', null, array( 'jar' => $admin ) );
file_put_contents( $admin, "127.0.0.1\tFALSE\t/\tFALSE\t0\twordpress_test_cookie\tWP%20Cookie%20check\n", FILE_APPEND );
$r = http( 'POST', '/wp-login.php', array( 'log' => 'admin', 'pwd' => 'admin-pass-123', 'wp-submit' => 'Log In', 'testcookie' => '1' ), array( 'jar' => $admin ) );
check( 'admin login', 302 === $r['status'], $r['status'] );

// WPForms shows its first-run setup wizard on the first admin page view after activation; load again after it.
for ( $i = 0; $i < 3; $i++ ) {
	$r = http( 'GET', '/wp-admin/options-general.php?page=tempmailcheck', null, array( 'jar' => $admin ) );
	if ( false !== strpos( $r['body'], 'Where to check' ) ) {
		break;
	}
}
check( 'settings page renders', 200 === $r['status'] && false !== strpos( $r['body'], 'Where to check' ), $r['status'] . ' ' . substr( trim( preg_replace( '/\s+/', ' ', strip_tags( preg_replace( '#<(script|style)\b.*?</\1>#s', '', $r['body'] ) ) ) ), 0, 400 ) );
check( 'settings page never prints the key', false === strpos( $r['body'], 'abcdef0123456789abcdef0123456789abcdef0123456789' ) && false !== strpos( $r['body'], '••••••••6789' ) );
check( 'settings page: all six integrations available (not disabled)', 0 === preg_match_all( '/id="tempmailcheck-integration-[a-z_0-9]+"[^>]*disabled/', $r['body'] ) && 6 === preg_match_all( '/id="tempmailcheck-integration-/', $r['body'] ) );
check( 'settings page: counter shows blocks', 1 === preg_match( '/<span class="tempmailcheck-count">(\d+)<\/span>/', $r['body'], $cm ) && (int) $cm[1] > 5, $cm[1] ?? '' );
check( 'settings page: no external assets', 0 === preg_match( '#<(script|link)[^>]+(src|href)="https?://(?!127\.0\.0\.1)[^"]+#', $r['body'] ) );
preg_match( '/var tempmailcheckAdmin = \{[^;]*"nonce":"([a-f0-9]+)"/', $r['body'], $am );
$ajax_nonce = $am[1] ?? '';
preg_match( '/name=["\']option_page["\'] value=["\']tempmailcheck["\'].*?name="_wpnonce" value="([a-f0-9]+)"/s', $r['body'], $sm );
check( 'settings page: only one _wpnonce field (no duplicate IDs)', 1 === substr_count( $r['body'], 'id="_wpnonce"' ) );
$options_nonce = $sm[1] ?? '';

$r = http( 'POST', '/wp-admin/admin-ajax.php', array( 'action' => 'tempmailcheck_test_connection', 'nonce' => $ajax_nonce ), array( 'jar' => $admin ) );
$j = json_decode( $r['body'], true );
check( 'test connection with saved key', true === ( $j['success'] ?? false ) && 'Connected. Plan: Free. Checks left: 88.' === ( $j['data']['message'] ?? '' ), $r['body'] );
$r = http( 'POST', '/wp-admin/admin-ajax.php', array( 'action' => 'tempmailcheck_test_connection', 'nonce' => $ajax_nonce, 'api_key' => str_repeat( 'f', 40 ) ), array( 'jar' => $admin ) );
$j = json_decode( $r['body'], true );
check( 'test connection with a wrong typed key reports 401', false === ( $j['success'] ?? true ) && false !== strpos( $j['data']['message'] ?? '', 'HTTP 401' ), $r['body'] );
$r = http( 'POST', '/wp-admin/admin-ajax.php', array( 'action' => 'tempmailcheck_test_connection', 'nonce' => 'bad' ), array( 'jar' => $admin ) );
check( 'test connection without valid nonce: 403 -1', 403 === $r['status'] && '-1' === trim( $r['body'] ), $r['status'] . ' ' . $r['body'] );
$r = http( 'POST', '/wp-admin/admin-ajax.php', array( 'action' => 'tempmailcheck_test_connection', 'nonce' => $ajax_nonce ) );
check( 'test connection logged out: refused', in_array( $r['status'], array( 400, 403 ), true ) && false === strpos( $r['body'], 'Connected' ), $r['status'] . ' ' . $r['body'] );

// Subscriber: no access to the page or the AJAX action.
wpcli( 'user create e2e_sub sub@example.org --role=subscriber --user_pass=sub-pass-123' );
$sub = new_jar( 'sub' );
http( 'GET', '/wp-login.php', null, array( 'jar' => $sub ) );
file_put_contents( $sub, "127.0.0.1\tFALSE\t/\tFALSE\t0\twordpress_test_cookie\tWP%20Cookie%20check\n", FILE_APPEND );
http( 'POST', '/wp-login.php', array( 'log' => 'e2e_sub', 'pwd' => 'sub-pass-123', 'wp-submit' => 'Log In', 'testcookie' => '1' ), array( 'jar' => $sub ) );
$r = http( 'GET', '/wp-admin/options-general.php?page=tempmailcheck', null, array( 'jar' => $sub ) );
check( 'subscriber cannot open the settings page', 403 === $r['status'] || false === strpos( $r['body'], 'Where to check' ), $r['status'] );
$sub_nonce = http( 'GET', '/?tmc_nonce=tempmailcheck_test_connection', null, array( 'jar' => $sub ) )['body'];
$r = http( 'POST', '/wp-admin/admin-ajax.php', array( 'action' => 'tempmailcheck_test_connection', 'nonce' => $sub_nonce ), array( 'jar' => $sub ) );
$j = json_decode( $r['body'], true );
check( 'subscriber with a valid nonce is refused by the capability check', 403 === $r['status'] && false === ( $j['success'] ?? true ), $r['status'] . ' ' . $r['body'] );

// Save settings through options.php: blank key keeps the saved key.
$post = array(
	'option_page' => 'tempmailcheck', 'action' => 'update', '_wpnonce' => $options_nonce, '_wp_http_referer' => '/wp-admin/options-general.php?page=tempmailcheck',
	'tempmailcheck_settings[api_key]' => '', 'tempmailcheck_settings[block_disposable]' => '1', 'tempmailcheck_settings[block_undeliverable]' => '1',
	'tempmailcheck_settings[block_invalid]' => '1', 'tempmailcheck_settings[block_relay]' => '1',
	'tempmailcheck_settings[integrations][wp_registration]' => '1', 'tempmailcheck_settings[integrations][woo_registration]' => '1',
	'tempmailcheck_settings[integrations][woo_checkout]' => '1', 'tempmailcheck_settings[integrations][comments]' => '1',
	'tempmailcheck_settings[integrations][cf7]' => '1', 'tempmailcheck_settings[integrations][wpforms]' => '1',
	'tempmailcheck_settings[message]' => '<b>Nope</b> {reason}', 'tempmailcheck_settings[allowlist]' => "Partner-Example.com\n@other.org\nnot a domain",
);
$r = http( 'POST', '/wp-admin/options.php', $post, array( 'jar' => $admin ) );
$saved = json_decode( wpcli( 'option get tempmailcheck_settings --format=json' ), true );
check( 'options.php save: redirect', 302 === $r['status'], $r['status'] );
check( 'options.php save: blank key keeps the saved key', 'abcdef0123456789abcdef0123456789abcdef0123456789' === ( $saved['api_key'] ?? '' ) );
check( 'options.php save: sanitized values', true === $saved['block_relay'] && 'Nope {reason}' === $saved['message'] && array( 'partner-example.com', 'other.org' ) === $saved['allowlist'], json_encode( $saved ) );
$r = http( 'GET', '/wp-admin/options-general.php?page=tempmailcheck&settings-updated=true', null, array( 'jar' => $admin ) );
check( 'options.php save: invalid allowlist entry reported', false !== strpos( $r['body'], 'not valid domains' ) );
$bad = $post;
$bad['_wpnonce'] = 'bad';
$r = http( 'POST', '/wp-admin/options.php', $bad + array( 'tempmailcheck_settings[block_relay]' => '0' ), array( 'jar' => $admin ) );
check( 'options.php with a bad nonce is refused', in_array( $r['status'], array( 403, 200 ), true ) && false === strpos( header_value( $r['headers'], 'Location' ), 'settings-updated' ), $r['status'] );
$post['tempmailcheck_settings[block_relay]'] = '0';
$post['tempmailcheck_settings[message]']     = '';
unset( $post['tempmailcheck_settings[block_relay]'] );
http( 'POST', '/wp-admin/options.php', $post, array( 'jar' => $admin ) );

// Admin creates a user with a disposable address: never blocked.
$r = http( 'GET', '/wp-admin/user-new.php', null, array( 'jar' => $admin ) );
preg_match( '/name="_wpnonce_create-user" value="([a-f0-9]+)"/', $r['body'], $um );
$r = http( 'POST', '/wp-admin/user-new.php', array( 'action' => 'createuser', '_wpnonce_create-user' => $um[1] ?? '', 'user_login' => 'admin_made', 'email' => 'staff@mailinator.com', 'pass1' => 'Adm1n-made-pass!', 'pass2' => 'Adm1n-made-pass!', 'pw_weak' => 'on', 'role' => 'subscriber', 'createuser' => 'Add User' ), array( 'jar' => $admin ) );
check( 'admin can create a user with a disposable address', '' !== wpcli( 'user get admin_made --field=ID' ), $r['status'] );

// Reset counters through admin-post.
$r = http( 'GET', '/wp-admin/options-general.php?page=tempmailcheck', null, array( 'jar' => $admin ) );
preg_match( '/name="tempmailcheck_reset_nonce" value="([a-f0-9]+)"/', $r['body'], $rm );
$r = http( 'POST', '/wp-admin/admin-post.php', array( 'action' => 'tempmailcheck_reset_stats', 'tempmailcheck_reset_nonce' => $rm[1] ?? '' ), array( 'jar' => $sub ) );
check( 'reset counters as subscriber is refused', 403 === $r['status'] && '' !== wpcli( 'option get tempmailcheck_stats --format=json' ), $r['status'] );
$r = http( 'POST', '/wp-admin/admin-post.php', array( 'action' => 'tempmailcheck_reset_stats', 'tempmailcheck_reset_nonce' => 'bad' ), array( 'jar' => $admin ) );
check( 'reset counters with a bad nonce is refused', 403 === $r['status'] && '' !== wpcli( 'option get tempmailcheck_stats --format=json' ), $r['status'] );

// ---------------------------------------------------------------- HTTP layer as seen by the mock.
$log = array_map( 'json_decode', array_filter( explode( "\n", (string) @file_get_contents( $root . '/wp-content/tmc-http.log' ) ) ) );
$checks = array_values( array_filter( $log, function ( $l ) { return false !== strpos( $l->url, '/v1/check' ); } ) );
check( 'every API request uses a 3 second timeout', $log && ! array_filter( $log, function ( $l ) { return 3 !== $l->timeout; } ) );
check( 'every API request sends the key header and plugin user agent', $log && ! array_filter( $log, function ( $l ) { return 0 !== strpos( (string) $l->{'user-agent'}, 'TempMailCheck-WordPress/1.0.0' ); } ) );
$urls = array_map( function ( $l ) { return $l->url; }, $checks );
check( 'answers are cached: each address checked at most once', count( $urls ) === count( array_unique( $urls ) ), json_encode( array_count_values( $urls ) ) );
check( 'allowlisted and admin-submitted addresses never sent', ! preg_grep( '/partner-example|staff%40mailinator/', $urls ) );

$stats = json_decode( wpcli( 'option get tempmailcheck_stats --format=json' ), true );
check( 'stats: blocked and skipped counted', ( $stats['blocked'] ?? 0 ) >= 10 && ( $stats['skipped'] ?? 0 ) >= 4, json_encode( $stats ) );
$transients = (int) wpcli( 'db query "SELECT COUNT(*) FROM wp_options WHERE option_name LIKE \'_transient_tempmailcheck_r_%\'" --skip-column-names' );
check( 'cached answers stored as transients', $transients > 5, (string) $transients );

$debug = (string) @file_get_contents( $root . '/wp-content/debug.log' );
$ours  = preg_grep( '/tempmailcheck/i', explode( "\n", $debug ) );
check( 'no PHP notices or warnings from the plugin in debug.log', ! $ours, implode( "\n", array_slice( $ours, 0, 5 ) ) );

$r = http( 'POST', '/wp-admin/admin-post.php', array( 'action' => 'tempmailcheck_reset_stats', 'tempmailcheck_reset_nonce' => $rm[1] ?? '' ), array( 'jar' => $admin ) );
check( 'reset counters as admin works', 302 === $r['status'] && false !== strpos( header_value( $r['headers'], 'Location' ), 'tempmailcheck-reset=1' ) && '' === wpcli( 'option get tempmailcheck_stats --format=json' ), $r['status'] . ' ' . header_value( $r['headers'], 'Location' ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
