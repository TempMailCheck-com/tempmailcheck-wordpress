/**
 * TempMailCheck settings page: "Test connection" button.
 *
 * @package TempMailCheck
 */
( function () {
	'use strict';

	var config = window.tempmailcheckAdmin;
	var button = document.getElementById( 'tempmailcheck-test' );
	var output = document.getElementById( 'tempmailcheck-test-result' );
	var keyField = document.getElementById( 'tempmailcheck-api-key' );

	if ( ! config || ! button || ! output ) {
		return;
	}

	function show( message, ok ) {
		output.textContent = message;
		output.classList.remove( 'is-success', 'is-error' );
		if ( typeof ok === 'boolean' ) {
			output.classList.add( ok ? 'is-success' : 'is-error' );
		}
	}

	button.addEventListener( 'click', function () {
		var body = new URLSearchParams();
		body.append( 'action', config.action );
		body.append( 'nonce', config.nonce );
		// Test the key being typed, if any; otherwise the server tests the saved key.
		if ( keyField && ! keyField.disabled && keyField.value.trim() !== '' ) {
			body.append( 'api_key', keyField.value.trim() );
		}

		button.disabled = true;
		show( config.i18n.testing );

		window.fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				var message = json && json.data && json.data.message ? json.data.message : config.i18n.failed;
				show( message, !! ( json && json.success ) );
			} )
			.catch( function () {
				show( config.i18n.failed, false );
			} )
			.then( function () {
				button.disabled = false;
			} );
	} );
}() );
