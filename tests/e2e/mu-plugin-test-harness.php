<?php
/**
 * Scratch-only test harness (never shipped): mocks api.tempmailcheck.com, logs requests,
 * blocks every other outbound request, and offers a local autologin for screenshots.
 */

const TMC_TEST_KEY = 'abcdef0123456789abcdef0123456789abcdef0123456789';

add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( 'api.tempmailcheck.com' !== $host ) {
		return new WP_Error( 'http_request_blocked', 'Blocked in test harness: ' . $url );
	}

	$log = array(
		'url'        => $url,
		'timeout'    => $args['timeout'] ?? null,
		'key'        => $args['headers']['X-API-Key'] ?? null,
		'user-agent' => $args['user-agent'] ?? null,
		'method'     => $args['method'] ?? null,
	);
	file_put_contents( WP_CONTENT_DIR . '/tmc-http.log', wp_json_encode( $log ) . "\n", FILE_APPEND );

	$reply = function ( $status, $body ) {
		return array( 'headers' => array(), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => $status, 'message' => '' ), 'cookies' => array(), 'filename' => null );
	};

	if ( ( $args['headers']['X-API-Key'] ?? '' ) !== TMC_TEST_KEY ) {
		return $reply( 401, array( 'status' => 401, 'error' => 'Invalid API key.' ) );
	}

	$path = wp_parse_url( $url, PHP_URL_PATH );
	if ( '/v1/account' === $path ) {
		return $reply( 200, array( 'status' => 200, 'plan' => 'free', 'requests_today' => 12, 'requests_month' => 140, 'daily_limit' => 100, 'monthly_limit' => 1000, 'rate_limit_per_second' => 1, 'credits_remaining' => 88 ) );
	}

	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	$email  = strtolower( $query['email'] ?? '' );
	$domain = substr( strrchr( $email, '@' ), 1 );

	if ( ! preg_match( '/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/', $email ) ) {
		return $reply( 422, array( 'status' => 422, 'error' => 'Invalid email format.', 'email' => $email, 'valid_syntax' => false, 'is_legit' => false, 'verdict' => 'invalid', 'reason' => 'Not a valid email address format.', 'flags' => array( 'invalid_syntax' ) ) );
	}
	switch ( $domain ) {
		case 'mailinator.com':
			return $reply( 200, array( 'status' => 200, 'email' => $email, 'domain' => $domain, 'is_legit' => false, 'verdict' => 'disposable', 'reason' => 'mailinator.com is a disposable (temporary) email provider.', 'valid_syntax' => true, 'disposable' => true, 'free_provider' => false, 'privacy_relay' => false, 'relay_service' => null, 'has_mx' => true, 'flags' => array( 'disposable_domain' ), 'score' => 0.2 ) );
		case 'nomx-example.com':
			return $reply( 200, array( 'status' => 200, 'email' => $email, 'domain' => $domain, 'is_legit' => false, 'verdict' => 'undeliverable', 'reason' => 'nomx-example.com has no mail server, so it cannot receive email.', 'valid_syntax' => true, 'disposable' => false, 'has_mx' => false, 'flags' => array( 'no_mx_records' ), 'score' => 0.1 ) );
		case 'privaterelay.appleid.com':
			return $reply( 200, array( 'status' => 200, 'email' => $email, 'domain' => $domain, 'is_legit' => true, 'verdict' => 'risky', 'reason' => 'This is an Apple Hide My Email address, which forwards to a real inbox.', 'valid_syntax' => true, 'disposable' => false, 'privacy_relay' => true, 'relay_service' => 'Apple Hide My Email', 'has_mx' => true, 'flags' => array( 'privacy_relay' ), 'score' => 0.7 ) );
		case 'timeout.example.com':
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 3001 milliseconds with 0 bytes received' );
		case 'quota.example.com':
			return $reply( 402, array( 'status' => 402, 'error' => 'Daily limit reached.' ) );
		case 'ratelimit.example.com':
			return $reply( 429, array( 'status' => 429, 'error' => 'Rate limit exceeded.', 'retry_after' => 1 ) );
		case 'servererror.example.com':
			return $reply( 503, array( 'status' => 503, 'error' => 'Service unavailable.' ) );
	}
	return $reply( 200, array( 'status' => 200, 'email' => $email, 'domain' => $domain, 'is_legit' => true, 'verdict' => 'legit', 'reason' => $domain . ' accepts email and is not a disposable provider.', 'valid_syntax' => true, 'disposable' => false, 'has_mx' => true, 'flags' => array(), 'score' => 0.9 ) );
}, 10, 3 );

// Local-only autologin for headless screenshots: ?tmc_autologin=<user id>.
add_action( 'init', function () {
	if ( isset( $_GET['tmc_autologin'] ) && in_array( $_SERVER['REMOTE_ADDR'] ?? '', array( '127.0.0.1', '::1' ), true ) ) {
		$user_id = (int) $_GET['tmc_autologin'];
		wp_set_auth_cookie( $user_id, true );
		wp_safe_redirect( remove_query_arg( 'tmc_autologin' ) );
		exit;
	}
} );

// Allow anonymous REST comments so the REST comment path can be tested.
add_filter( 'rest_allow_anonymous_comments', '__return_true' );

// Local-only: print a nonce for the logged-in user, e.g. ?tmc_nonce=tempmailcheck_test_connection.
add_action( 'init', function () {
	if ( isset( $_GET['tmc_nonce'] ) && in_array( $_SERVER['REMOTE_ADDR'] ?? '', array( '127.0.0.1', '::1' ), true ) ) {
		echo wp_create_nonce( sanitize_key( $_GET['tmc_nonce'] ) );
		exit;
	}
}, 99 );

// Comments in the e2e run come from one IP within seconds; switch off core's flood check.
remove_action( 'check_comment_flood', 'check_comment_flood_db' );
add_filter( 'wp_is_comment_flood', '__return_false', 99 );
