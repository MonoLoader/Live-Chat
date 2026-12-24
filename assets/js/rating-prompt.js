/**
 * Captain Live Chat - Rating Prompt Interactive Logic
 */

( function ( $ ) {
	'use strict';

	$( document ).ready( function () {
		var $card = $( '#captlc-rating-card' );
		if ( ! $card.length || typeof captlcRatingData === 'undefined' ) {
			return;
		}

		var ajaxUrl      = captlcRatingData.ajax_url;
		var nonce        = captlcRatingData.nonce;
		var selectedRate = 0;

		function closeCard() {
			$card.css( {
				transform: 'translateY(20px) scale(0.95)',
				opacity: '0',
				transition: 'all 0.22s ease',
			} );
			setTimeout( function () {
				$card.remove();
			}, 240 );
		}

		/* ─── 1 to 5 Rating Click ─── */
		$card.on( 'click', '.captlc-scale-btn', function () {
			selectedRate = parseInt( $( this ).data( 'rating' ), 10 ) || 0;
			if ( selectedRate < 1 || selectedRate > 5 ) {
				return;
			}

			var consent = $( '#captlc-consent-checkbox' ).is( ':checked' ) ? '1' : '0';

			// Submit rating immediately
			$.post( ajaxUrl, {
				action: 'captlc_submit_rating',
				nonce: nonce,
				rating: selectedRate,
				consent: consent,
			} );

			// Transition steps
			$( '#captlc-step-ask' ).slideUp( 160, function () {
				if ( selectedRate >= 4 ) {
					$( '#captlc-step-high' ).fadeIn( 180 );
				} else {
					$( '#captlc-step-low' ).fadeIn( 180 );
				}
			} );
		} );

		/* ─── Low Rating: Send Feedback ─── */
		$card.on( 'click', '#captlc-btn-submit-feedback', function () {
			var feedback = $( '#captlc-feedback-text' ).val() || '';
			var consent  = $( '#captlc-consent-checkbox' ).is( ':checked' ) ? '1' : '0';
			var $btn     = $( this );

			$btn.prop( 'disabled', true ).text( 'Sending...' );

			$.post( ajaxUrl, {
				action: 'captlc_submit_rating',
				nonce: nonce,
				rating: selectedRate,
				consent: consent,
				feedback: feedback,
			} ).always( function () {
				$btn.text( 'Thank you! ❤️' );
				setTimeout( closeCard, 1000 );
			} );
		} );

		/* ─── High Rating: Done or Review Click ─── */
		$card.on( 'click', '#captlc-btn-wporg', function () {
			setTimeout( closeCard, 800 );
		} );

		$card.on( 'click', '#captlc-btn-high-done, #captlc-btn-low-done', function () {
			closeCard();
		} );

		/* ─── Close / Maybe Later / Never ─── */
		$card.on( 'click', '#captlc-rate-close, #captlc-action-later', function () {
			$.post( ajaxUrl, {
				action: 'captlc_dismiss_rating',
				nonce: nonce,
				type: 'later',
			} );
			closeCard();
		} );

		$card.on( 'click', '#captlc-action-never', function () {
			$.post( ajaxUrl, {
				action: 'captlc_dismiss_rating',
				nonce: nonce,
				type: 'never',
			} );
			closeCard();
		} );
	} );
} )( jQuery );
