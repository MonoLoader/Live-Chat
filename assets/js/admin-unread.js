/**
 * Captain Live Chat - live unread badge for the WordPress admin menu.
 *
 * - Polls a lightweight endpoint on admin screens other than the plugin's
 *   own dashboard (once a minute while the tab is in the background). The
 *   same request keeps an online agent's presence fresh.
 * - Updates the red number next to the plugin's menu item.
 * - Publishes every update as a `captlc:unread` window event so other code
 *   (the dashboard app, Captain Live Chat Pro alerts) can react.
 */
( function () {
	'use strict';

	var cfg = window.captlcUnread;

	if ( ! cfg || ! cfg.ajaxUrl ) {
		return;
	}

	// Elements that carry the number: the main menu name and the "Inbox"
	// submenu link.
	function getTargets() {
		var targets = [];
		var name = document.querySelector( '#' + cfg.menuId + ' .wp-menu-name' );

		if ( name ) {
			targets.push( name );
		}

		var links = document.querySelectorAll( '#' + cfg.menuId + ' .wp-submenu a' );

		for ( var i = 0; i < links.length; i++ ) {
			var href = links[ i ].getAttribute( 'href' ) || '';

			// The Inbox entry points at the bare plugin page (no #/route).
			if ( /[?&]page=captain-live-chat$/.test( href ) ) {
				targets.push( links[ i ] );
				break;
			}
		}

		return targets;
	}

	function setBubble( count ) {
		getTargets().forEach( function ( target ) {
			var bubble = target.querySelector( '.captlc-menu-bubble' );

			if ( count < 1 ) {
				if ( bubble ) {
					bubble.remove();
				}
				return;
			}

			if ( ! bubble ) {
				bubble = document.createElement( 'span' );
				bubble.className = 'update-plugins captlc-menu-bubble';

				var num = document.createElement( 'span' );
				num.className = 'plugin-count';
				num.setAttribute( 'aria-hidden', 'true' );
				bubble.appendChild( num );

				target.appendChild( document.createTextNode( ' ' ) );
				target.appendChild( bubble );
			}

			bubble.className = 'update-plugins captlc-menu-bubble count-' + count;
			bubble.querySelector( '.plugin-count' ).textContent = count > 99 ? '99+' : String( count );
		} );
	}

	// Anyone (this script, the dashboard app) can publish; the badge follows.
	window.addEventListener( 'captlc:unread', function ( event ) {
		if ( event && event.detail && typeof event.detail.threads === 'number' ) {
			setBubble( event.detail.threads );
		}
	} );

	if ( ! cfg.poll ) {
		return;
	}

	var delay = Math.max( 10, parseInt( cfg.interval, 10 ) || 20 ) * 1000;
	var HIDDEN_DELAY = 60000;
	var current = delay;
	var timer = null;
	var stopped = false;

	function publish( summary ) {
		window.dispatchEvent( new CustomEvent( 'captlc:unread', { detail: summary } ) );
	}

	function schedule() {
		clearTimeout( timer );

		if ( stopped ) {
			return;
		}

		// Keep going in a background tab, about once a minute: the request
		// is also the agent's presence heartbeat, so an online agent does not
		// look offline just because they switched to another tab.
		timer = setTimeout( tick, document.hidden ? Math.max( current, HIDDEN_DELAY ) : current );
	}

	function tick() {
		var body = new URLSearchParams( { action: 'captlc_get_unread_summary', nonce: cfg.nonce } );

		fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString(),
		} )
			.then( function ( res ) {
				// Expired login / nonce: back off heavily instead of hammering the server or dying forever.
				if ( 403 === res.status ) {
					throw new Error( 'auth_error' );
				}
				return res.json();
			} )
			.then( function ( res ) {
				if ( res && res.success && res.data ) {
					current = delay;
					publish( res.data );
				}
			} )
			.catch( function () {
				// Back off on errors (up to 2 minutes), then try again.
				current = Math.min( current * 2, 120000 );
			} )
			.then( schedule );
	}

	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden && ! stopped ) {
			tick(); // Coming back to the tab: refresh straight away.
		}
	} );

	tick();
}() );
