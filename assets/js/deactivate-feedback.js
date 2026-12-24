/**
 * Captain Live Chat - Deactivation Feedback Modal Script
 */

( function ( $ ) {
	'use strict';

	$( document ).ready( function () {

		if ( typeof captlcDeactivate === 'undefined' ) {
			return;
		}

		var ajaxUrl        = captlcDeactivate.ajax_url;
		var nonce          = captlcDeactivate.nonce;
		var deactivateHref = '';
		var isSubmitting   = false;
		var AJAX_TIMEOUT   = 3500;

		/* ── Intercept Deactivate Link ───────────────────── */
		$( document ).on(
			'click',
			'tr[data-slug="captain-live-chat"] .deactivate a, tr[data-plugin*="captain-live-chat.php"] .deactivate a',
			function ( e ) {
				e.preventDefault();
				deactivateHref = $( this ).attr( 'href' );
				openModal();
			}
		);

		function openModal() {
			isSubmitting = false;
			$( '#captlc-submit-btn .captlc-btn-spinner' ).hide();
			$( '#captlc-submit-btn .captlc-btn-text' ).show();
			$( '#captlc-deactivate-overlay' ).fadeIn( 160 );
		}

		function closeModal() {
			$( '#captlc-deactivate-overlay' ).fadeOut( 130 );
		}

		var redirectTimer  = null;

		function doRedirect() {
			if ( redirectTimer ) {
				clearTimeout( redirectTimer );
				redirectTimer = null;
			}
			closeModal();
			if ( deactivateHref ) {
				window.location.href = deactivateHref;
			}
		}

		/* ── Close handlers ─────────────────────────────── */
		$( document ).on( 'click', '#captlc-modal-close', function () {
			if ( ! isSubmitting ) {
				closeModal();
			}
		} );

		$( document ).on( 'click', '#captlc-deactivate-overlay', function ( e ) {
			if ( ! isSubmitting && $( e.target ).is( '#captlc-deactivate-overlay' ) ) {
				closeModal();
			}
		} );

		/* ── Thumbs Toggle ───────────────────────────────── */
		$( document ).on( 'click', '.captlc-thumb-card', function () {
			if ( isSubmitting ) {
				return;
			}
			$( '.captlc-thumb-card' ).removeClass( 'captlc-thumb-active' );
			$( this ).addClass( 'captlc-thumb-active' );

			var val = $( this ).data( 'val' );

			if ( val === 'notlike' ) {
				$( '#captlc-like-view' ).slideUp( 140 );
				$( '#captlc-reason-view' ).slideDown( 160 );
			} else {
				$( '#captlc-reason-view' ).slideUp( 140 );
				$( '#captlc-like-view' ).slideDown( 160 );
				$( 'input[name="captlc_reason"]' ).prop( 'checked', false );
				$( '#captlc-reason-message-wrap' ).hide();
				$( '#captlc-reason-message' ).val( '' );
			}
		} );

		/* ── Reason Radio Selection ─────────────────────── */
		$( document ).on( 'change', 'input[name="captlc_reason"]', function () {
			var reason = $( this ).val();
			var $wrap  = $( '#captlc-reason-message-wrap' );
			var $msg   = $( '#captlc-reason-message' );

			var placeholders = {
				found_better:           'Which chat plugin did you choose? (optional)',
				could_not_work:         'What went wrong with the widget? (optional)',
				missing_features:       'Which feature did you miss most? (optional)',
				other:                  'Please share what happened... (optional)',
				temporary_deactivation: 'Want to share anything else? (optional)',
				no_longer_need:         'Want to share anything else? (optional)'
			};

			$msg.attr( 'placeholder', placeholders[ reason ] || 'Want to share anything else? (optional)' );
			$wrap.slideDown( 140 );
		} );

		/* ── Submit & Deactivate ────────────────────────── */
		$( document ).on( 'click', '#captlc-submit-btn', function ( e ) {
			e.preventDefault();
			if ( isSubmitting ) {
				return;
			}
			isSubmitting = true;

			// Disable buttons and show loading spinner
			$( '#captlc-submit-btn, #captlc-skip-btn' ).prop( 'disabled', true );
			$( '#captlc-submit-btn .captlc-btn-text' ).hide();
			$( '#captlc-submit-btn .captlc-btn-spinner' ).show();

			var activeThumb = $( '.captlc-thumb-card.captlc-thumb-active' ).data( 'val' ) || 'like';
			var issueType   = '';
			var message     = '';

			if ( activeThumb === 'like' ) {
				message = $.trim( $( '#captlc-like-message' ).val() );
			} else {
				var reason = $( 'input[name="captlc_reason"]:checked' ).val() || '';
				issueType  = reason;
				if ( reason === 'other' ) {
					message = $.trim( $( '#captlc-reason-message' ).val() );
				} else {
					message = $.trim( $( '#captlc-reason-message' ).val() ) || reason;
				}
			}

			// Safety Hard-Limit: Max 1.5 seconds me deactivate guaranteed hoga
			redirectTimer = setTimeout( function () {
				doRedirect();
			}, 1500 );

			$.ajax( {
				url:      ajaxUrl,
				type:     'POST',
				timeout:  AJAX_TIMEOUT,
				data: {
					action:     'captlc_deactive_feedback',
					nonce:      nonce,
					like_it:    activeThumb,
					issue_type: issueType,
					message:    message,
				}
			} ).always( function () {
				doRedirect();
			} );
		} );

		/* ── Skip & Deactivate ──────────────────────────── */
		$( document ).on( 'click', '#captlc-skip-btn', function ( e ) {
			e.preventDefault();
			if ( isSubmitting ) {
				return;
			}
			isSubmitting = true;

			// Disable buttons
			$( '#captlc-submit-btn, #captlc-skip-btn' ).prop( 'disabled', true );

			// Safety Hard-Limit: Max 1.2 seconds me deactivate guaranteed
			redirectTimer = setTimeout( function () {
				doRedirect();
			}, 1200 );

			$.ajax( {
				url:      ajaxUrl,
				type:     'POST',
				timeout:  AJAX_TIMEOUT,
				data: {
					action:  'captlc_deactive_feedback',
					nonce:   nonce,
					like_it: 'skip',
				}
			} ).always( function () {
				doRedirect();
			} );
		} );

	} );
} )( jQuery );
