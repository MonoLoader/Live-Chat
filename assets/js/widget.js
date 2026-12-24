/**
 * Captain Live Chat - Frontend widget behaviour.
 * Vanilla JS only.
 *
 * @package Captain_Live_Chat
 */

( function () {
	'use strict';

	if ( typeof captlcData === 'undefined' ) {
		return;
	}

	// Device display rules (Widget Settings > Display Rules). Breakpoints
	// match the CSS in widget.css: mobile up to 767px, tablet 768-1024px,
	// desktop 1025px and wider. The widget markup is already hidden by CSS
	// on blocked devices; this stops the script from starting (no polling,
	// no requests) and starts it later if the screen changes to an allowed
	// size (rotating a tablet, resizing a desktop window).
	var deviceFlags = ( captlcData.visibility && captlcData.visibility.devices ) || {};
	var mqMobile    = window.matchMedia ? window.matchMedia( '(max-width: 767px)' ) : null;
	var mqTablet    = window.matchMedia ? window.matchMedia( '(min-width: 768px) and (max-width: 1024px)' ) : null;

	function currentDevice() {
		if ( mqMobile && mqMobile.matches ) {
			return 'mobile';
		}
		return mqTablet && mqTablet.matches ? 'tablet' : 'desktop';
	}

	function deviceAllowed() {
		return false !== deviceFlags[ currentDevice() ];
	}

	var booted = false;

	// Translated string from captlcData.i18n, with an English fallback for
	// pages cached before the string was added.
	function t( key, fallback ) {
		return ( captlcData.i18n && captlcData.i18n[ key ] ) || fallback;
	}

	function boot() {
		if ( booted ) {
			return;
		}
		booted = true;

	var STORAGE_KEY_VISITOR = 'captlc_visitor_id';
	var STORAGE_KEY_THREAD  = 'captlc_thread_id';

	// Screen views
	var widget          = document.getElementById( 'captlc-widget' );

	// If this script somehow executes more than once against the same
	// widget markup (a caching/asset-optimization plugin duplicating the
	// enqueued script, a theme or page builder re-including it, etc.),
	// every addEventListener call below would attach a second, identical
	// listener to the same DOM elements - so a single click or Enter
	// press would fire two AJAX calls and appendMessage() twice. Bail out
	// on any run after the first.
	if ( ! widget || widget.getAttribute( 'data-captlc-initialized' ) ) {
		return;
	}
	widget.setAttribute( 'data-captlc-initialized', '1' );

	var toggleBtn       = document.getElementById( 'captlc-widget-toggle' );
	var panelEl         = document.getElementById( 'captlc-widget-panel' );
	
	// Welcome Screen Elements
	var welcomeScreen      = document.getElementById( 'captlc-screen-welcome' );
	var welcomeClassicWrap = document.getElementById( 'captlc-welcome-classic-wrap' );
	var welcomeGleapWrap   = document.getElementById( 'captlc-welcome-gleap-wrap' );
	var gleapTitle         = document.getElementById( 'captlc-gleap-title' );
	var gleapSubtitle      = document.getElementById( 'captlc-gleap-subtitle' );
	var gleapCardsList     = document.getElementById( 'captlc-gleap-cards-list' );
	var homeTabBtns        = widget.querySelectorAll( '.captlc-widget__footer-tab[data-tab="home"]' );
	var welcomeTitle       = document.getElementById( 'captlc-welcome-title' );
	var welcomeSubtitle = document.getElementById( 'captlc-welcome-subtitle' );
	var welcomeAvatar   = document.getElementById( 'captlc-welcome-avatar' );
	var welcomeStatusDot   = welcomeScreen ? welcomeScreen.querySelector( '.captlc-widget__welcome-status-dot' ) : null;
	var welcomeStatusLabel = document.getElementById( 'captlc-welcome-status-label' );
	var welcomeMessage  = document.getElementById( 'captlc-welcome-message' );
	var startChatBtn    = document.getElementById( 'captlc-btn-start-chat' );
	var resumeChatBtn   = document.getElementById( 'captlc-btn-resume-chat' );

	// Pre-chat Form Elements
	var prechatScreen   = document.getElementById( 'captlc-screen-prechat' );
	var prechatForm     = document.getElementById( 'captlc-prechat-form' );
	var prechatBack     = document.getElementById( 'captlc-prechat-back' );
	var prechatTitle    = document.getElementById( 'captlc-prechat-title' );
	var prechatSubtitle = document.getElementById( 'captlc-prechat-subtitle' );
	var prechatOfflineNote = document.getElementById( 'captlc-prechat-offline-note' );
	var nameInput       = document.getElementById( 'captlc-input-name' );
	var emailInput      = document.getElementById( 'captlc-input-email' );
	var messageInput    = document.getElementById( 'captlc-input-message' );
	var submitBtn       = document.getElementById( 'captlc-prechat-submit' );

	// Active Chat Elements
	var chatScreen      = document.getElementById( 'captlc-screen-chat' );
	var chatBack        = document.getElementById( 'captlc-chat-back' );
	var chatHeaderAvatar = document.getElementById( 'captlc-chat-header-avatar' );
	var chatAgentName   = document.getElementById( 'captlc-chat-agent-name' );
	var statusDot       = document.getElementById( 'captlc-widget-status-dot' );
	var statusText      = document.getElementById( 'captlc-widget-status-text' );
	var threadBox       = document.getElementById( 'captlc-widget-thread' );
	var messagesBox     = document.getElementById( 'captlc-widget-messages' );
	var typingBox       = document.getElementById( 'captlc-widget-typing' );
	var seenBox         = document.getElementById( 'captlc-widget-seen' );
	var closedNotice    = document.getElementById( 'captlc-widget-closed-notice' );
	var newChatBtn      = document.getElementById( 'captlc-btn-new-chat' );
	var threadClosed    = false;
	var replyForm       = document.getElementById( 'captlc-reply-form' );
	var replyInput      = document.getElementById( 'captlc-reply-input' );

	// Post-Chat Survey & Email Transcript Elements (Pro)
	var surveyBox         = document.getElementById( 'captlc-widget-survey' );
	var surveyRatingsEl   = document.getElementById( 'captlc-survey-ratings' );
	var surveyResolvedEl  = document.getElementById( 'captlc-survey-resolved' );
	var surveyCommentWrap = document.getElementById( 'captlc-survey-comment-wrap' );
	var surveyCommentEl   = document.getElementById( 'captlc-survey-comment' );
	var surveySubmitBtn   = document.getElementById( 'captlc-survey-submit-btn' );
	var surveySkipBtn     = document.getElementById( 'captlc-survey-skip-btn' );
	var surveyThanksEl    = document.getElementById( 'captlc-survey-thanks' );
	var surveyThanksMsg   = document.getElementById( 'captlc-survey-thanks-msg' );
	var currentSelectedRating = 5;
	var currentResolvedAnswer = null;

	var transcriptBox      = document.getElementById( 'captlc-widget-transcript-box' );
	var transcriptToggle   = document.getElementById( 'captlc-btn-email-transcript-toggle' );
	var transcriptForm     = document.getElementById( 'captlc-transcript-form' );
	var transcriptEmail    = document.getElementById( 'captlc-transcript-email' );
	var transcriptSubmit   = document.getElementById( 'captlc-transcript-submit' );
	var transcriptCancel   = document.getElementById( 'captlc-transcript-cancel' );
	var transcriptFeedback = document.getElementById( 'captlc-transcript-feedback' );

	// FAQ Elements
	var faqScreen       = document.getElementById( 'captlc-screen-faq' );
	var faqSearchInput  = document.getElementById( 'captlc-faq-search-input' );
	var faqQrContainer  = document.getElementById( 'captlc-faq-quick-replies' );
	var faqQrChips      = document.getElementById( 'captlc-faq-qr-chips' );
	var faqListBox      = document.getElementById( 'captlc-faq-list' );
	var faqEmpty        = document.getElementById( 'captlc-faq-empty' );
	var faqLoaded       = false;
	var faqsListCache   = [];
	var openFaqIndex    = 0;

	if ( ! widget ) {
		return;
	}

	// Apply saved widget design settings (from Widget Designer page).
	var design = captlcData.widgetDesign || {};
	var enableGrad = ( false !== design.enable_gradient && '0' !== design.enable_gradient && 0 !== design.enable_gradient );
	var gradStart  = design.gradient_start || design.accent_color || '#000000';
	var gradEnd    = design.gradient_end || '#ffffff';
	var gleapBg    = enableGrad
		? ( 'linear-gradient(180deg, ' + gradStart + ' 0%, #0a1122 38%, ' + gradEnd + ' 100%)' )
		: gradStart;

	widget.style.setProperty( '--captlcw-grad-start', gradStart );
	widget.style.setProperty( '--captlcw-grad-end', gradEnd );
	widget.style.setProperty( '--captlcw-gleap-bg', gleapBg );

	if ( design.accent_color ) {
		widget.style.setProperty( '--captlcw-accent', design.accent_color );
		widget.style.setProperty( '--captlcw-accent-hover', design.accent_color );
		widget.style.setProperty( '--captlcw-bubble-visitor-bg', design.visitor_bubble_color || design.accent_color );
		try {
			var hex = design.accent_color.replace( '#', '' );
			if ( 3 === hex.length ) hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
			var n = parseInt( hex, 16 );
			if ( ! isNaN( n ) ) {
				var rgbaShadow = '0 8px 24px rgba(' + ( n >> 16 ) + ',' + ( ( n >> 8 ) & 255 ) + ',' + ( n & 255 ) + ', 0.32), 0 2px 8px rgba(0,0,0,0.12)';
				widget.style.setProperty( '--captlcw-toggle-shadow', rgbaShadow );
			}
		} catch ( e ) {}
	}
	if ( design.agent_bubble_color ) {
		widget.style.setProperty( '--captlcw-bubble-agent-bg', design.agent_bubble_color );
		widget.style.setProperty( '--captlcw-bubble-agent-text', '#1c2233' );
	}

	// Chat style: "classic" (default) or "modern" (Widget Settings > Chat View).
	widget.setAttribute( 'data-chat-style', 'modern' === design.chat_style ? 'modern' : 'classic' );

	// Position: left or right.
	if ( design.position === 'left' ) {
		widget.classList.add( 'captlc-widget--left' );
		widget.style.left  = '24px';
		widget.style.right = 'auto';
	} else {
		widget.style.right = '24px';
		widget.style.left  = 'auto';
	}

	// Panel size - default / large (Widget Designer setting).
	if ( 'large' === design.widget_size ) {
		widget.classList.add( 'captlc-widget--size-large' );
	}

	// Set launcher icon
	var iconWrap = document.getElementById( 'captlc-toggle-icon-chat' );
	if ( iconWrap ) {
		iconWrap.setAttribute( 'data-icon', design.button_icon || 'chat1' );
	}
	if ( 'custom' === design.button_icon && design.button_icon_custom_url ) {
		var customIconEl = document.getElementById( 'captlc-toggle-icon-custom' );
		if ( customIconEl ) {
			customIconEl.src = design.button_icon_custom_url;
		}
	}

	var isChannelsOnly = ( 'channels_only' === captlcData.launcherState ) || ! panelEl;

	// In channels_only mode:
	// Do NOT create visitor session, do NOT poll, do NOT register chat forms.
	// Only handle dial open/close and click tracking.
	if ( isChannelsOnly ) {
		var dialContainer = widget.querySelector( '.captlc-cb--dial' );
		var hasSpeedDial  = !! dialContainer;

		function setChannelsDialOpen( open ) {
			if ( ! dialContainer ) return;
			if ( open ) {
				widget.classList.add( 'captlc-widget--dial-open' );
				dialContainer.removeAttribute( 'hidden' );
				if ( toggleBtn ) toggleBtn.setAttribute( 'aria-expanded', 'true' );
			} else {
				widget.classList.remove( 'captlc-widget--dial-open' );
				dialContainer.setAttribute( 'hidden', '' );
				if ( toggleBtn ) toggleBtn.setAttribute( 'aria-expanded', 'false' );
			}
		}

		if ( toggleBtn && hasSpeedDial ) {
			toggleBtn.setAttribute( 'aria-haspopup', 'true' );
			toggleBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				var dialIsOpen = widget.classList.contains( 'captlc-widget--dial-open' );
				setChannelsDialOpen( ! dialIsOpen );
			} );

			document.addEventListener( 'click', function ( e ) {
				if ( widget.classList.contains( 'captlc-widget--dial-open' ) ) {
					if ( ! widget.contains( e.target ) ) {
						setChannelsDialOpen( false );
					}
				}
			} );

			document.addEventListener( 'keydown', function ( e ) {
				if ( 'Escape' === e.key || 27 === e.keyCode ) {
					if ( widget.classList.contains( 'captlc-widget--dial-open' ) ) {
						setChannelsDialOpen( false );
						if ( toggleBtn ) toggleBtn.focus();
					}
				}
			} );
		}

		var chButtons = widget.querySelectorAll( '.captlc-cb-btn' );
		Array.prototype.forEach.call( chButtons, function ( btn ) {
			if ( btn.getAttribute( 'data-cb-bound' ) ) return;
			btn.setAttribute( 'data-cb-bound', '1' );
			btn.addEventListener( 'click', function () {
				try {
					localStorage.setItem( 'captlc_cb_clicked', String( Date.now() ) );
				} catch ( err ) {}
				try {
					window.dispatchEvent( new CustomEvent( 'captlc_chat_button_clicked', {
						detail: { channel: btn.getAttribute( 'data-channel' ) }
					} ) );
				} catch ( err ) {}
			} );
		} );

		return;
	}

	var pollTimer     = null;
	var presenceTimer = null;
	var agentStatusTimer = null;
	var lastMsgId     = 0;
	var lastTypingSent = 0;
	var currentTid    = getStored( STORAGE_KEY_THREAD );
	var visitorId     = getStored( STORAGE_KEY_VISITOR ) || generateUuid();

	setStored( STORAGE_KEY_VISITOR, visitorId );

	// Populate welcome text content
	if ( welcomeTitle ) {
		welcomeTitle.textContent = design.welcome_title || t( 'welcomeTitle', '👋 Our team is here for you' );
	}
	if ( welcomeSubtitle ) {
		welcomeSubtitle.textContent = design.welcome_subtitle || t( 'welcomeSubtitle', 'We typically reply in a few minutes.' );
	}
	var faqHeaderTitle = document.getElementById( 'captlc-faq-header-title' );
	if ( faqHeaderTitle && design.faq_title ) {
		faqHeaderTitle.textContent = design.faq_title;
	}
	var faqHeaderBadge = document.getElementById( 'captlc-faq-header-badge' );
	if ( faqHeaderBadge && design.faq_badge ) {
		faqHeaderBadge.textContent = design.faq_badge;
	}
	if ( welcomeMessage ) {
		welcomeMessage.textContent = design.welcome_message || t( 'welcomeMessage', 'Hi, how can we help?' );
	}

	// Localize strings on forms
	if ( nameInput ) nameInput.placeholder         = captlcData.i18n.namePlaceholder;
	if ( emailInput ) emailInput.placeholder        = captlcData.i18n.emailPlaceholder;
	if ( messageInput ) messageInput.placeholder      = captlcData.i18n.messagePlaceholder;
	if ( submitBtn ) submitBtn.textContent         = captlcData.i18n.startChat;
	if ( replyInput ) replyInput.placeholder        = captlcData.i18n.typeMessage;
	if ( chatAgentName ) chatAgentName.textContent  = captlcData.i18n.supportAgent || 'Support Agent';

	// Render avatars
	if ( design.show_avatar ) {
		if ( welcomeAvatar ) renderAvatar( welcomeAvatar, design );
		if ( chatHeaderAvatar ) renderAvatar( chatHeaderAvatar, design );
	} else {
		if ( welcomeAvatar ) welcomeAvatar.style.display = 'none';
		if ( chatHeaderAvatar ) chatHeaderAvatar.style.display = 'none';
	}

	// Quick reply buttons - shown on the Welcome Screen (matching the admin
	// Widget Settings preview), right above "Start a new chat". Clicking one
	// jumps straight to the pre-chat message form with that text pre-filled,
	// instead of making the visitor type it themselves.
	// captlcData.quickReplies already falls back to the general settings list.
	var quickReplies = design.quick_replies && design.quick_replies.length ? design.quick_replies : ( captlcData.quickReplies || [] );

	if ( quickReplies && quickReplies.length && startChatBtn && startChatBtn.parentNode ) {
		var qrWrap = document.createElement( 'div' );
		qrWrap.className = 'captlc-widget-quick-replies';

		quickReplies.forEach( function ( label ) {
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'captlc-widget-qr-btn';
			btn.textContent = label;

			btn.addEventListener( 'click', function () {
				showScreen( 'captlc-screen-prechat' );
				if ( messageInput ) {
					messageInput.value = label;
					messageInput.focus();
				}
			} );

			qrWrap.appendChild( btn );
		} );

		startChatBtn.parentNode.insertBefore( qrWrap, startChatBtn );
	}

	// Screen Transition Helper
	function updateActiveFooterTab( activeTab ) {
		var allTabs = widget.querySelectorAll( '.captlc-widget__footer-tab' );
		Array.prototype.forEach.call( allTabs, function ( btn ) {
			if ( btn.getAttribute( 'data-tab' ) === activeTab ) {
				btn.classList.add( 'is-active' );
				btn.setAttribute( 'aria-pressed', 'true' );
			} else {
				btn.classList.remove( 'is-active' );
				btn.setAttribute( 'aria-pressed', 'false' );
			}
		} );
	}

	function showScreen( screenId ) {
		var screens = [ welcomeScreen, prechatScreen, chatScreen, faqScreen ];
		screens.forEach( function ( scr ) {
			if ( scr ) {
				scr.style.display = 'none';
				scr.classList.remove( 'is-active' );
			}
		} );

		var target = document.getElementById( screenId );
		if ( target ) {
			target.style.display = 'flex';
			target.classList.add( 'is-active' );
		}

		if ( 'captlc-screen-welcome' === screenId ) {
			updateActiveFooterTab( 'gleap' === design.template ? 'home' : 'chat' );
		} else if ( 'captlc-screen-faq' === screenId ) {
			updateActiveFooterTab( 'faq' );
		} else if ( 'captlc-screen-chat' === screenId || 'captlc-screen-prechat' === screenId ) {
			updateActiveFooterTab( 'chat' );
		}
	}

	function getCardIconSvg( icon ) {
		switch ( icon ) {
			case 'bug':
				return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="8" height="14" x="8" y="6" rx="4"/><path d="m19 7-3 2"/><path d="m5 7 3 2"/><path d="m19 19-3-2"/><path d="m5 19 3-2"/><path d="M20 13h-4"/><path d="M4 13h4"/><path d="m10 4 1 2"/><path d="m14 4-1 2"/></svg>';
			case 'bulb':
				return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"/><path d="M9 18h6"/><path d="M10 22h4"/></svg>';
			case 'doc':
				return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>';
			case 'help':
				return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
			case 'star':
				return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>';
			case 'link':
				return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>';
			case 'message':
			default:
				return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
		}
	}

	function renderGleapCards() {
		if ( ! gleapCardsList ) {
			return;
		}
		gleapCardsList.innerHTML = '';

		var defaultCards = [
			{ id: 'report_bug', icon: 'bug', title: t( 'reportIssue', 'Report an issue' ), subtitle: t( 'foundBug', 'Found a bug? Let us know.' ), action: 'chat', prefill: 'Bug report: ', url: '' },
			{ id: 'request_feature', icon: 'bulb', title: t( 'requestFeature', 'Request a feature' ), subtitle: t( 'whatNext', 'What would you like to see next?' ), action: 'chat', prefill: 'Feature request: ', url: '' },
			{ id: 'send_message', icon: 'message', title: t( 'sendMessage', 'Send us a message' ), subtitle: t( 'hereToHelp', 'We are here to help.' ), action: 'chat', prefill: '', url: '' },
			{ id: 'docs', icon: 'doc', title: t( 'documentation', 'Documentation' ), subtitle: t( 'browseGuides', 'Browse guides & documentation' ), action: 'link', prefill: '', url: ( design.docs_url || '' ) },
			{ id: 'helpdesk', icon: 'help', title: t( 'helpFaqs', 'Help & FAQs' ), subtitle: t( 'quickAnswers', 'Quick answers and self-service' ), action: 'faq', prefill: '', url: '' }
		];

		var cards = ( design.action_cards && design.action_cards.length ) ? design.action_cards : defaultCards;

		cards.forEach( function ( card ) {
			var cardBtn = document.createElement( 'button' );
			cardBtn.type = 'button';
			cardBtn.className = 'captlc-widget__gleap-card';
			cardBtn.setAttribute( 'data-action', card.action || 'chat' );

			var info = document.createElement( 'div' );
			info.className = 'captlc-widget__gleap-card-info';

			var titleEl = document.createElement( 'div' );
			titleEl.className = 'captlc-widget__gleap-card-title';
			titleEl.textContent = card.title || '';
			info.appendChild( titleEl );

			if ( card.subtitle ) {
				var subEl = document.createElement( 'div' );
				subEl.className = 'captlc-widget__gleap-card-sub';
				subEl.textContent = card.subtitle;
				info.appendChild( subEl );
			}

			var iconWrap = document.createElement( 'div' );
			iconWrap.className = 'captlc-widget__gleap-card-icon captlc-widget__gleap-card-icon--' + ( card.icon || 'message' );
			iconWrap.innerHTML = getCardIconSvg( card.icon || 'message' );

			cardBtn.appendChild( info );
			cardBtn.appendChild( iconWrap );

			cardBtn.addEventListener( 'click', function () {
				if ( 'faq' === card.action ) {
					showScreen( 'captlc-screen-faq' );
					loadFaqs();
				} else if ( 'link' === card.action ) {
					if ( card.url && '#' !== card.url ) {
						window.open( card.url, '_blank', 'noopener,noreferrer' );
					}
				} else {
					// 'chat'
					if ( currentTid ) {
						showScreen( 'captlc-screen-chat' );
					} else {
						showScreen( 'captlc-screen-prechat' );
					}
					if ( card.prefill && messageInput ) {
						messageInput.value = card.prefill;
						messageInput.focus();
					}
				}
			} );

			gleapCardsList.appendChild( cardBtn );
		} );
	}

	function renderAvatar( containerEl, design ) {
		containerEl.innerHTML = '';
		var isHeader = containerEl.classList.contains( 'captlc-widget__header-agent-avatar' );
		var size = isHeader ? 32 : 44;
		
		var avatar = document.createElement( 'div' );
		avatar.style.width = size + 'px';
		avatar.style.height = size + 'px';
		avatar.style.borderRadius = '50%';
		avatar.style.background = design.avatar_bg_color || '#9ca3af';
		avatar.style.display = 'flex';
		avatar.style.alignItems = 'center';
		avatar.style.justifyContent = 'center';
		avatar.style.color = '#fff';
		avatar.style.fontWeight = '700';
		avatar.style.fontSize = ( size * 0.4 ) + 'px';
		avatar.style.overflow = 'hidden';
		avatar.style.flexShrink = '0';

		if ( design.avatar_image_url ) {
			var img = document.createElement( 'img' );
			img.src = design.avatar_image_url;
			img.style.width = '100%';
			img.style.height = '100%';
			img.style.objectFit = 'cover';
			avatar.appendChild( img );
		} else {
			avatar.textContent = ( design.avatar_initials || 'A' ).charAt( 0 ).toUpperCase();
		}
		containerEl.appendChild( avatar );
	}

	// Template layout (classic vs gleap)
	if ( 'gleap' === design.template ) {
		if ( welcomeClassicWrap ) welcomeClassicWrap.style.display = 'none';
		if ( welcomeGleapWrap ) {
			welcomeGleapWrap.style.display = 'flex';
			welcomeGleapWrap.style.setProperty( 'background', gleapBg, 'important' );
			var gHead = welcomeGleapWrap.querySelector( '.captlc-widget__gleap-head' );
			if ( gHead ) {
				gHead.style.background = 'transparent';
			}
		}

		// Logo handling in gleap topbar
		var defLogo  = document.getElementById( 'captlc-gleap-default-logo' );
		var custLogo = document.getElementById( 'captlc-gleap-custom-logo' );
		var brandUrl = ( design.brand_logo_url && typeof design.brand_logo_url === 'string' ) ? design.brand_logo_url.trim() : '';
		if ( brandUrl && custLogo ) {
			custLogo.src = brandUrl;
			custLogo.style.display = 'block';
			if ( defLogo ) defLogo.style.display = 'none';
		} else {
			if ( custLogo ) {
				custLogo.removeAttribute( 'src' );
				custLogo.style.display = 'none';
			}
			if ( defLogo ) defLogo.style.display = 'block';
		}

		// Expand/Compress button listener
		var gleapExpandBtn = document.getElementById( 'captlc-gleap-expand-btn' );
		if ( gleapExpandBtn && panelEl && ! gleapExpandBtn.getAttribute( 'data-bound' ) ) {
			gleapExpandBtn.setAttribute( 'data-bound', '1' );
			gleapExpandBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				var isExpanded = panelEl.classList.toggle( 'captlc-widget__panel--expanded' );
				var expSvg = gleapExpandBtn.querySelector( '.captlc-icon-expand' );
				var compSvg = gleapExpandBtn.querySelector( '.captlc-icon-compress' );
				if ( expSvg && compSvg ) {
					expSvg.style.display = isExpanded ? 'none' : 'block';
					compSvg.style.display = isExpanded ? 'block' : 'none';
				}
				gleapExpandBtn.setAttribute( 'title', isExpanded ? t( 'collapse', 'Collapse' ) : t( 'expand', 'Expand' ) );
			} );
		}

		// Close button listener in gleap top actions
		var gleapCloseBtn = welcomeGleapWrap ? welcomeGleapWrap.querySelector( '.captlc-widget__panel-close' ) : null;
		if ( gleapCloseBtn && ! gleapCloseBtn.getAttribute( 'data-bound' ) ) {
			gleapCloseBtn.setAttribute( 'data-bound', '1' );
			gleapCloseBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				if ( toggleBtn ) {
					toggleBtn.click();
				}
			} );
		}

		// Render Team Member Avatars cluster
		var gleapAvatarsCluster = welcomeGleapWrap ? welcomeGleapWrap.querySelector( '.captlc-widget__gleap-avatars' ) : null;
		if ( gleapAvatarsCluster ) {
			var defaultAvatarLetters = [ 'A', 'B', 'C' ];
			var defaultAvatarColors  = [ '#ec4899', '#3b82f6', '#10b981' ];
			var teamAvatars          = design.team_avatars ? design.team_avatars.filter( Boolean ) : [];
			var teamNames            = design.team_avatar_names || defaultAvatarLetters;

			gleapAvatarsCluster.innerHTML = '';

			var slotsToRender = 3;
			for ( var aIdx = 0; aIdx < slotsToRender; aIdx++ ) {
				var avSpan = document.createElement( 'span' );
				avSpan.className = 'captlc-widget__gleap-avatar';

				var imgUrl = teamAvatars[ aIdx ] || '';
				if ( imgUrl ) {
					// Show uploaded photo
					avSpan.style.background = 'transparent';
					var avImg = document.createElement( 'img' );
					avImg.src = imgUrl;
					avImg.alt = '';
					avImg.style.cssText = 'width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;';
					avSpan.appendChild( avImg );
				} else {
					// Show first letter of team member name
					var rawName   = teamNames[ aIdx ] || defaultAvatarLetters[ aIdx ] || String.fromCharCode( 65 + aIdx );
					var letter    = rawName.charAt( 0 ).toUpperCase();
					avSpan.style.background = defaultAvatarColors[ aIdx ] || '#9ca3af';
					avSpan.style.color      = '#ffffff';
					avSpan.style.display    = 'flex';
					avSpan.style.alignItems = 'center';
					avSpan.style.justifyContent = 'center';
					avSpan.style.fontWeight = '700';
					avSpan.style.fontSize   = '13px';
					avSpan.textContent      = letter;
				}

				gleapAvatarsCluster.appendChild( avSpan );
			}
		}

		// Configure Bottom Navigation Tabs
		var bNav = design.bottom_nav || {};
		Array.prototype.forEach.call( homeTabBtns, function ( btn ) {
			btn.style.display = ( bNav.show_home !== false ) ? 'flex' : 'none';
		} );

		var chatTabBtn = document.getElementById( 'captlc-tab-btn-chat' );
		if ( chatTabBtn ) {
			chatTabBtn.style.display = ( bNav.show_messages !== false ) ? 'flex' : 'none';
			var chatSpan = chatTabBtn.querySelector( 'span' );
			if ( chatSpan ) {
				chatSpan.textContent = 'Messages';
			}
		}

		var faqTabBtn = document.getElementById( 'captlc-tab-btn-faq' );
		if ( faqTabBtn ) {
			faqTabBtn.style.display = ( bNav.show_help !== false ) ? 'flex' : 'none';
			var faqSpan = faqTabBtn.querySelector( 'span' );
			if ( faqSpan ) {
				faqSpan.textContent = 'Help';
			}
		}

		var newsTabBtn = document.getElementById( 'captlc-tab-btn-news' );
		if ( newsTabBtn ) {
			newsTabBtn.style.display = ( bNav.show_news !== false ) ? 'flex' : 'none';
			if ( bNav.news_url ) {
				newsTabBtn.onclick = function () { window.open( bNav.news_url, '_blank', 'noopener,noreferrer' ); };
			}
		}

		var roadmapTabBtn = document.getElementById( 'captlc-tab-btn-roadmap' );
		if ( roadmapTabBtn ) {
			roadmapTabBtn.style.display = ( bNav.show_roadmap !== false ) ? 'flex' : 'none';
			if ( bNav.roadmap_url ) {
				roadmapTabBtn.onclick = function () { window.open( bNav.roadmap_url, '_blank', 'noopener,noreferrer' ); };
			}
		}

		if ( gleapTitle ) {
			gleapTitle.textContent = design.welcome_title || 'Hi 👋';
		}
		if ( gleapSubtitle ) {
			gleapSubtitle.textContent = design.welcome_subtitle || t( 'howCanWeHelp', 'How can we help?' );
		}
		renderGleapCards();
	} else {
		if ( welcomeClassicWrap ) welcomeClassicWrap.style.display = 'flex';
		if ( welcomeGleapWrap ) welcomeGleapWrap.style.display = 'none';
		Array.prototype.forEach.call( homeTabBtns, function ( btn ) {
			btn.style.display = 'none';
		} );
		var newsBtn = document.getElementById( 'captlc-tab-btn-news' );
		if ( newsBtn ) newsBtn.style.display = 'none';
		var roadmapBtn = document.getElementById( 'captlc-tab-btn-roadmap' );
		if ( roadmapBtn ) roadmapBtn.style.display = 'none';
	}

	function getStored( key ) {
		try {
			return window.localStorage.getItem( key );
		} catch ( e ) {
			return null;
		}
	}

	function setStored( key, value ) {
		try {
			window.localStorage.setItem( key, value );
		} catch ( e ) {
		}
	}

	function generateUuid() {
		// The visitor ID is the secret that proves ownership of a chat
		// thread, so use the browser's cryptographic random source rather
		// than Math.random(), which is predictable.
		var cryptoObj = window.crypto || window.msCrypto;
		var bytes = null;

		if ( cryptoObj && cryptoObj.getRandomValues ) {
			bytes = new Uint8Array( 16 );
			cryptoObj.getRandomValues( bytes );
		}

		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c, i ) {
			var r = bytes ? bytes[ i % 16 ] & 15 : ( Math.random() * 16 ) | 0;
			var v = 'x' === c ? r : ( r & 0x3 ) | 0x8;
			return v.toString( 16 );
		} );
	}

	// A page served from a cache can outlive the nonce printed in it (nonces
	// last 12-24 hours). WordPress then answers HTTP 403 with the body "-1".
	// Instead of failing for good, fetch a fresh nonce once and retry.
	var nonceRefresh = null;

	function refreshNonce() {
		if ( ! nonceRefresh ) {
			nonceRefresh = fetch( captlcData.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: 'action=captlc_refresh_nonce',
			} )
				.then( function ( res ) {
					return res.ok ? res.json() : null;
				} )
				.then( function ( res ) {
					if ( res && res.success && res.data && res.data.nonce ) {
						captlcData.nonce = res.data.nonce;
						return true;
					}
					return false;
				} )
				.catch( function () {
					return false;
				} )
				.then( function ( ok ) {
					nonceRefresh = null;
					return ok;
				} );
		}

		return nonceRefresh;
	}

	// True when the response is WordPress's "bad / expired nonce" answer.
	function isNonceFailure( res ) {
		if ( 403 !== res.status ) {
			return Promise.resolve( false );
		}

		return res.clone().text().then( function ( text ) {
			return '-1' === String( text ).trim();
		} );
	}

	function ajax( action, data, isRetry ) {
		var body = new URLSearchParams(
			Object.assign(
				{
					action: action,
					nonce: captlcData.nonce,
					// Tells the backend this request came from the public-facing
					// widget, not the agent inbox - see class-captlc-ajax.php.
					// Without this, a developer/agent testing the widget while
					// logged into wp-admin in the same browser has their own
					// widget messages misclassified as agent replies (since
					// is_user_logged_in() is true for them either way), so the
					// message renders on the wrong side of the chat.
					widget_context: '1',
				},
				data || {}
			)
		);

		return fetch( captlcData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString(),
		} ).then( function ( res ) {
			if ( res.ok ) {
				return res.json();
			}

			return isNonceFailure( res ).then( function ( expired ) {
				if ( expired && ! isRetry ) {
					return refreshNonce().then( function ( refreshed ) {
						if ( refreshed ) {
							return ajax( action, data, true );
						}
						throw httpError( res.status, true );
					} );
				}

				throw httpError( res.status, expired );
			} );
		} );
	}

	function httpError( status, isNonce ) {
		var err = new Error( 'HTTP ' + status );
		err.status = status;
		err.isNonce = !! isNonce;
		return err;
	}

	// The stored conversation no longer exists for this visitor (removed by
	// an agent or by data retention). Forget it so the visitor can start a
	// new chat instead of being stuck on an empty "Resume chat".
	function forgetThread() {
		if ( pollTimer ) {
			pollTimer.stop();
			pollTimer = null;
		}
		if ( presenceTimer ) {
			presenceTimer.stop();
			presenceTimer = null;
		}

		currentTid = null;
		threadClosed = false;
		lastMsgId = 0;
		lastMessageDateKey = null;

		try {
			window.localStorage.removeItem( STORAGE_KEY_THREAD );
		} catch ( e ) {
		}

		if ( messagesBox ) messagesBox.innerHTML = '';
		if ( closedNotice ) closedNotice.hidden = true;
		if ( newChatBtn ) newChatBtn.hidden = true;
		if ( surveyBox ) surveyBox.hidden = true;
		if ( transcriptBox ) transcriptBox.hidden = true;

		setupButtonsState();

		if ( chatScreen && chatScreen.classList.contains( 'is-active' ) ) {
			showScreen( 'captlc-screen-welcome' );
		}
	}

	// 404: the conversation is gone. 403 (not a nonce problem): it no
	// longer belongs to this visitor id.
	function isThreadGone( err ) {
		return !! err && ! err.isNonce && ( 404 === err.status || 403 === err.status );
	}

	function handleThreadError( err ) {
		if ( isThreadGone( err ) ) {
			forgetThread();
		}
	}

	function showWidgetError( msg ) {
		var existing = document.getElementById( 'captlc-widget-error' );
		if ( existing ) existing.remove();

		var el = document.createElement( 'div' );
		el.id = 'captlc-widget-error';
		el.className = 'captlc-widget__error';
		var msgEl = document.createElement( 'span' );
		msgEl.textContent = msg;

		var closeBtn = document.createElement( 'button' );
		closeBtn.type = 'button';
		closeBtn.className = 'captlc-widget__error-close';
		closeBtn.setAttribute( 'aria-label', t( 'dismiss', 'Dismiss' ) );
		closeBtn.textContent = '\u2715';
		closeBtn.addEventListener( 'click', function () { el.remove(); } );

		el.appendChild( msgEl );
		el.appendChild( closeBtn );

		var replyF = document.getElementById( 'captlc-reply-form' );
		if ( replyF && chatScreen && chatScreen.style.display !== 'none' ) {
			replyF.parentNode.insertBefore( el, replyF );
		} else {
			var activePanel = welcomeScreen.style.display !== 'none' ? welcomeScreen : prechatScreen;
			activePanel.appendChild( el );
		}

		setTimeout( function () { if ( el.parentNode ) el.remove(); }, 5000 );
	}

	// Resolves a message's timestamp to a real Date object in the visitor's
	// own local timezone. Shared by formatMessageTime() and formatMessageDate().
	function resolveMessageDate( msg ) {
		var d;

		if ( msg.created_at_gmt ) {
			d = new Date( msg.created_at_gmt );
		} else if ( msg.created_at ) {
			d = new Date( String( msg.created_at ).replace( ' ', 'T' ) );
		} else {
			d = new Date();
		}

		return isNaN( d.getTime() ) ? null : d;
	}

	// Converts a message's timestamp into a time string in the *visitor's own*
	// local timezone. `created_at_gmt` is a proper UTC/ISO-8601 string from the
	// server, so `new Date()` parses it correctly and `toLocaleTimeString()`
	// then renders it using the visitor's own system clock/timezone - not the
	// server's time. If no timestamp is given at all (e.g. our own message,
	// shown the instant we send it) we just use "now" on the visitor's device.
	function formatMessageTime( msg ) {
		var d = resolveMessageDate( msg );
		return d ? d.toLocaleTimeString( undefined, { hour: '2-digit', minute: '2-digit' } ) : '';
	}

	// "Today", "Yesterday", or "14 Sept 2026" - shown as a divider pill
	// whenever the calendar day changes between messages, same idea as the
	// admin Inbox's date dividers (see formatMessageDate() in inbox.jsx).
	function formatMessageDate( msg ) {
		var d = resolveMessageDate( msg );
		if ( ! d ) {
			return '';
		}

		var today = new Date();
		if ( d.toDateString() === today.toDateString() ) {
			return captlcData.i18n.today || 'Today';
		}

		var yesterday = new Date();
		yesterday.setDate( yesterday.getDate() - 1 );
		if ( d.toDateString() === yesterday.toDateString() ) {
			return captlcData.i18n.yesterday || 'Yesterday';
		}

		return d.toLocaleDateString( undefined, { day: 'numeric', month: 'short', year: 'numeric' } );
	}

	// Tracks the calendar day of the last message appended, so a divider is
	// inserted the moment the day changes mid-conversation (e.g. visitor
	// replies the next day) - not just once at the very start.
	var lastMessageDateKey = null;

	function maybeInsertDateDivider( msg ) {
		var d = resolveMessageDate( msg );
		if ( ! d ) {
			return;
		}

		var key = d.toDateString();
		if ( key === lastMessageDateKey ) {
			return;
		}
		lastMessageDateKey = key;

		var divider = document.createElement( 'div' );
		divider.className = 'captlc-widget__date-divider';

		var pill = document.createElement( 'span' );
		pill.className = 'captlc-widget__date-pill';
		pill.textContent = formatMessageDate( msg );

		divider.appendChild( pill );
		messagesBox.appendChild( divider );
	}

	function buildClosedNoticeText( data ) {
		var base = captlcData.offlineMessage;

		if ( data.closed_by ) {
			var when = formatMessageTime( { created_at_gmt: data.closed_at_gmt } );
			var closedLine = when
				? ( captlcData.i18n.closedByAt || 'Conversation closed by %1$s at %2$s.' )
					.replace( '%1$s', data.closed_by ).replace( '%2$s', when )
				: ( captlcData.i18n.closedBy || 'Conversation closed by %s.' ).replace( '%s', data.closed_by );
			return closedLine + ( base ? ' ' + base : '' );
		}

		return base;
	}

	/**
	 * Reconciles an optimistically-rendered bubble (appended before the
	 * server confirmed the message, so it has no id yet) with the real
	 * message id once the send request resolves. Two orderings are
	 * possible, since AI auto-reply generation can take several seconds
	 * and a poll cycle can land in that window:
	 *  - our own request resolves first: tag the existing bubble with the
	 *    real id, so a poll that fetches this row afterward is skipped by
	 *    appendMessage()'s de-dup guard instead of rendering a duplicate.
	 *  - a poll already rendered this id first: a second, real bubble now
	 *    exists for it, so remove our optimistic placeholder instead of
	 *    leaving two copies on screen.
	 *
	 * @param {Element|null} pendingEl The optimistic bubble, if one exists.
	 * @param {number|string} messageId The real id returned by the server.
	 */
	function reconcilePendingMessage( pendingEl, messageId ) {
		if ( ! pendingEl || ! messageId ) {
			return;
		}

		var existing = messagesBox.querySelector( '[data-captlc-msg-id="' + messageId + '"]' );

		if ( existing && existing !== pendingEl ) {
			if ( pendingEl.parentNode ) {
				pendingEl.parentNode.removeChild( pendingEl );
			}
		} else {
			pendingEl.setAttribute( 'data-captlc-msg-id', messageId );
		}

		lastMsgId = Math.max( lastMsgId, parseInt( messageId, 10 ) );
	}

	// The "Conversation reopened." note is saved just before the visitor's
	// message that reopened the chat, so it belongs above the bubble that
	// was already shown for that message (a poll may have added it already).
	function appendSystemNoteBefore( msg, pendingEl ) {
		var noteEl = appendMessage( msg ) || ( msg.id ? messagesBox.querySelector( '[data-captlc-msg-id="' + msg.id + '"]' ) : null );

		if ( noteEl && pendingEl && pendingEl.parentNode === messagesBox ) {
			messagesBox.insertBefore( noteEl, pendingEl );
		}
	}

	// Round avatar used next to agent messages (image or initials from the design).
	function buildAvatar( className ) {
		var el = document.createElement( 'span' );
		el.className = className;

		if ( design.avatar_image_url ) {
			var im = document.createElement( 'img' );
			im.src = design.avatar_image_url;
			im.alt = '';
			el.appendChild( im );
		} else {
			el.textContent = ( design.avatar_initials || 'A' ).charAt( 0 ).toUpperCase();
		}

		return el;
	}

	function appendMessage( msg ) {
		// De-dup guard #1: send_message's AJAX response doesn't return
		// until AI auto-reply generation finishes (can take several
		// seconds), but the message is already saved to the DB the moment
		// it's sent - so a poll cycle firing during that window can fetch
		// and render this same row before the sender's own request
		// resolves. If a bubble for this exact message id is already on
		// screen, skip re-rendering it.
		if ( msg.id && messagesBox.querySelector( '[data-captlc-msg-id="' + msg.id + '"]' ) ) {
			var idNum = parseInt( msg.id, 10 );
			if ( idNum > lastMsgId ) {
				lastMsgId = idNum;
			}
			return null;
		}

		// De-dup guard #2: a visitor message we ourselves rendered
		// optimistically (see the reply/pre-chat submit handlers) has no
		// id yet at the moment it's shown. If THIS call is the poll
		// delivering that same message's real id first - before our own
		// request has resolved and tagged it via reconcilePendingMessage()
		// - adopt the existing untagged bubble instead of creating a
		// second one. Whichever side (our own response or the poll)
		// arrives first "wins" and tags the one bubble that exists; the
		// other side then finds it already tagged via guard #1 above.
		if ( msg.id && 'visitor' === msg.sender_type && msg.message ) {
			var pendingBubbles = messagesBox.querySelectorAll( '.captlc-msg--visitor:not([data-captlc-msg-id])' );
			var candidate       = pendingBubbles.length ? pendingBubbles[ pendingBubbles.length - 1 ] : null;

			if ( candidate && candidate.getAttribute( 'data-captlc-pending-text' ) === msg.message ) {
				candidate.setAttribute( 'data-captlc-msg-id', msg.id );
				lastMsgId = Math.max( lastMsgId, parseInt( msg.id, 10 ) );
				return candidate;
			}
		}

		maybeInsertDateDivider( msg );

		// System notes ("Conversation reopened.", "Conversation closed.")
		// are real, persisted rows in the messages table - not client-side
		// UI state - so they arrive here through the normal history load
		// and poll(), same as any chat message, and survive reloads.
		if ( 'system' === msg.sender_type ) {
			var noteDivider = document.createElement( 'div' );
			noteDivider.className = 'captlc-widget__date-divider captlc-widget__system-divider';

			var notePill = document.createElement( 'span' );
			notePill.className = 'captlc-widget__date-pill captlc-widget__system-pill';
			notePill.textContent = msg.message || '';

			noteDivider.appendChild( notePill );
			messagesBox.appendChild( noteDivider );
			messagesBox.scrollTop = messagesBox.scrollHeight;

			if ( msg.id ) {
				noteDivider.setAttribute( 'data-captlc-msg-id', msg.id );
				lastMsgId = Math.max( lastMsgId, parseInt( msg.id, 10 ) );
			}
			return noteDivider;
		}

		var isAgent = 'agent' === msg.sender_type;
		var bubble  = document.createElement( 'div' );
		bubble.className = 'captlc-msg captlc-msg--' + ( isAgent ? 'agent' : 'visitor' );

		if ( ! msg.id && 'visitor' === msg.sender_type && msg.message ) {
			bubble.setAttribute( 'data-captlc-pending-text', msg.message );
		}

		var showAvatar = false !== design.show_thread_avatar;
		var showTime   = false !== design.show_timestamps;
		var timeLabel  = formatMessageTime( msg );

		// Layout: [avatar] [ name row | bubble | time row ]. The "Classic" and
		// "Modern" chat styles (Widget Settings > Chat View) only differ in
		// which of these pieces CSS shows and where, so both share this markup.
		if ( isAgent && showAvatar ) {
			bubble.appendChild( buildAvatar( 'captlc-msg__avatar' ) );
		}

		var content = document.createElement( 'div' );
		content.className = 'captlc-msg__content';

		if ( isAgent ) {
			var head = document.createElement( 'div' );
			head.className = 'captlc-msg__head';

			if ( showAvatar ) {
				head.appendChild( buildAvatar( 'captlc-msg__avatar captlc-msg__avatar--inline' ) );
			}

			var nameEl = document.createElement( 'span' );
			nameEl.className = 'captlc-msg__name';
			nameEl.textContent = msg.sender_name || ( captlcData.i18n && captlcData.i18n.supportAgent ) || 'Support Agent';
			head.appendChild( nameEl );
			content.appendChild( head );
		}

		var body = document.createElement( 'div' );
		body.className = 'captlc-msg__bubble';

		if ( msg.message ) {
			var textNode = document.createElement( 'span' );
			textNode.innerHTML = formatMessageText( msg.message );
			body.appendChild( textNode );
		}

		if ( msg.attachment_url ) {
			var isImage = /\.(jpe?g|png|gif|webp)$/i.test( msg.attachment_url );
			var link = document.createElement( 'a' );
			link.href = msg.attachment_url;
			link.target = '_blank';
			link.rel = 'noopener noreferrer';
			link.style.display = 'block';
			link.style.marginTop = msg.message ? '6px' : '0';

			if ( isImage ) {
				var img = document.createElement( 'img' );
				img.src = msg.attachment_url;
				img.alt = '';
				img.style.maxWidth = '200px';
				img.style.maxHeight = '180px';
				img.style.borderRadius = '8px';
				img.style.display = 'block';
				link.appendChild( img );
			} else {
				link.textContent = '📎 ' + msg.attachment_url.split( '/' ).pop();
				link.style.fontSize = '12px';
				link.style.color = 'inherit';
			}

			body.appendChild( link );
		}

		content.appendChild( body );

		if ( showTime && timeLabel ) {
			var foot = document.createElement( 'div' );
			foot.className = 'captlc-msg__foot';

			var timeEl = document.createElement( 'span' );
			timeEl.className = 'captlc-msg__time';
			timeEl.textContent = timeLabel;
			foot.appendChild( timeEl );

			if ( ! isAgent ) {
				var tick = document.createElement( 'span' );
				tick.className = 'captlc-msg__tick';
				tick.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
				foot.appendChild( tick );
			}

			content.appendChild( foot );
		}

		bubble.appendChild( content );

		messagesBox.appendChild( bubble );
		messagesBox.scrollTop = messagesBox.scrollHeight;

		if ( msg.id ) {
			bubble.setAttribute( 'data-captlc-msg-id', msg.id );
			lastMsgId = Math.max( lastMsgId, parseInt( msg.id, 10 ) );
		}

		return bubble;
	}

	/**
	 * Repeats fn on a timer that slows down while the browser tab is hidden
	 * and fires once immediately when the tab becomes visible again. A
	 * background tab then costs a few requests a minute instead of one every
	 * few seconds. Returns { stop() }.
	 *
	 * @param {Function} fn        Work to repeat.
	 * @param {number}   visibleMs Delay while the tab is visible.
	 * @param {number}   hiddenMs  Delay while the tab is hidden.
	 */
	function repeatWhileVisible( fn, visibleMs, hiddenMs ) {
		var timer   = null;
		var stopped = false;

		function schedule() {
			if ( stopped ) {
				return;
			}
			timer = setTimeout( function () {
				fn();
				schedule();
			}, document.hidden ? hiddenMs : visibleMs );
		}

		function onVisibility() {
			if ( stopped || document.hidden ) {
				return;
			}
			clearTimeout( timer );
			fn();
			schedule();
		}

		document.addEventListener( 'visibilitychange', onVisibility );
		schedule();

		return {
			stop: function () {
				stopped = true;
				clearTimeout( timer );
				document.removeEventListener( 'visibilitychange', onVisibility );
			},
		};
	}

	function startPolling() {
		if ( pollTimer ) {
			pollTimer.stop();
		}

		poll();
		pollTimer = repeatWhileVisible( poll, captlcData.pollInterval || 3000, 30000 );
	}

	function poll() {
		if ( ! currentTid ) {
			return;
		}

		ajax( 'captlc_get_messages', { thread_id: currentTid, since_id: lastMsgId, visitor_id: visitorId } ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				return;
			}

			res.data.messages.forEach( appendMessage );

			typingBox.hidden = ! res.data.typing;
			seenBox.hidden = ! res.data.seen;

			if ( res.data.seen ) {
				seenBox.textContent = captlcData.i18n.seen || 'Seen';
			}

			if ( 'closed' === res.data.status ) {
				closedNotice.hidden = false;
				closedNotice.textContent = buildClosedNoticeText( res.data );
				// Let the visitor begin a fresh conversation instead of only
				// leaving a message on the closed one.
				threadClosed = true;
				if ( newChatBtn ) newChatBtn.hidden = false;
				setupButtonsState();
				renderPostChatSurvey( currentTid );
				renderEmailTranscriptBox( currentTid );
				// Intentionally NOT disabling the reply input here - the
				// closed notice itself invites the visitor to "leave your
				// message", so the input has to stay usable for that.
			} else {
				closedNotice.hidden = true;
				if ( newChatBtn ) newChatBtn.hidden = true;
				if ( surveyBox ) surveyBox.hidden = true;
				if ( transcriptBox ) transcriptBox.hidden = true;
				if ( threadClosed ) {
					threadClosed = false;
					setupButtonsState();
				}
			}
		} ).catch( handleThreadError );
	}

	function sendTypingPing() {
		if ( ! currentTid ) {
			return;
		}

		var now = Date.now();
		if ( now - lastTypingSent < 2000 ) {
			return;
		}
		lastTypingSent = now;

		ajax( 'captlc_update_typing', { thread_id: currentTid, visitor_id: visitorId } ).catch( function () {} );
	}

	function startPresenceHeartbeat() {
		if ( presenceTimer ) {
			presenceTimer.stop();
		}

		var send = function () {
			if ( currentTid ) {
				ajax( 'captlc_update_presence', { thread_id: currentTid, url: window.location.href, visitor_id: visitorId } ).catch( function () {} );
			}
		};

		send();
		presenceTimer = repeatWhileVisible( send, 10000, 60000 );
	}

	function refreshAgentStatus() {
		return ajax( 'captlc_widget_status', {} ).then( function ( res ) {
			var online = !! ( res && res.success && res.data.online );
			
			// Update active chat header status
			if ( statusDot ) statusDot.classList.toggle( 'is-online', online );
			if ( statusText ) statusText.textContent = online ? captlcData.i18n.online : captlcData.i18n.offline;

			// Update welcome screen card status
			if ( welcomeStatusDot ) welcomeStatusDot.classList.toggle( 'is-online', online );
			if ( welcomeStatusLabel ) welcomeStatusLabel.textContent = online ? captlcData.i18n.online : captlcData.i18n.offline;

			return online;
		} ).catch( function () {
			return false;
		} );
	}

	// The pre-chat form doubles as the "no one's online" lead-capture screen
	// (Widget Settings → Offline Experience) - same form, same
	// captlc_start_thread submit, just re-labelled and with the configured
	// fields shown/hidden, so nothing new has to be built to save the lead.
	function setPrechatOfflineMode( isOffline ) {
		if ( prechatBack ) prechatBack.style.display = isOffline ? 'none' : '';

		if ( prechatTitle ) {
			prechatTitle.textContent = isOffline
				? ( design.offline_title || captlcData.i18n.offlineTitle || 'Offline' )
				: captlcData.i18n.startChat;
		}

		if ( prechatSubtitle ) {
			prechatSubtitle.hidden = ! isOffline;
			prechatSubtitle.textContent = isOffline ? ( design.offline_subtitle || captlcData.i18n.offlineSubtitle || '' ) : '';
		}

		if ( prechatOfflineNote ) {
			prechatOfflineNote.hidden = ! isOffline;
			prechatOfflineNote.textContent = isOffline ? ( captlcData.offlineMessage || '' ) : '';
		}

		if ( nameInput ) {
			nameInput.style.display = ( isOffline && false === captlcData.offlineCollectName ) ? 'none' : '';
		}
		if ( emailInput ) {
			emailInput.style.display = ( isOffline && false === captlcData.offlineCollectEmail ) ? 'none' : '';
		}

		if ( submitBtn ) {
			submitBtn.textContent = isOffline && captlcData.offlineBtnText
				? captlcData.offlineBtnText
				: captlcData.i18n.startChat;
		}
	}

	// Without this, refreshAgentStatus() only ever ran once (right when the
	// visitor opened the panel), so an agent coming online/offline *while*
	// the widget was already open never updated the "Online"/"Offline" text
	// until the visitor closed and reopened it. Poll it periodically instead,
	// same pattern as the message poll / presence heartbeat above.
	function startAgentStatusPolling() {
		if ( agentStatusTimer ) {
			agentStatusTimer.stop();
		}
		agentStatusTimer = repeatWhileVisible( refreshAgentStatus, 30000, 120000 );
	}

	function setupButtonsState() {
		if ( currentTid ) {
			// A closed conversation can be resumed (to leave a message) or replaced by a new chat.
			if ( startChatBtn ) startChatBtn.style.display = threadClosed ? 'flex' : 'none';
			if ( resumeChatBtn ) resumeChatBtn.style.display = 'flex';
		} else {
			if ( startChatBtn ) startChatBtn.style.display = 'flex';
			if ( resumeChatBtn ) resumeChatBtn.style.display = 'none';
		}
	}

	var dialContainer   = widget.querySelector( '.captlc-cb--dial' );
	var hasSpeedDial    = !! dialContainer;

	if ( hasSpeedDial && toggleBtn ) {
		toggleBtn.setAttribute( 'aria-haspopup', 'true' );
	}

	function setDialOpen( open ) {
		if ( ! dialContainer ) return;
		if ( open ) {
			widget.classList.add( 'captlc-widget--dial-open' );
			dialContainer.removeAttribute( 'hidden' );
			if ( toggleBtn ) toggleBtn.setAttribute( 'aria-expanded', 'true' );
		} else {
			widget.classList.remove( 'captlc-widget--dial-open' );
			dialContainer.setAttribute( 'hidden', '' );
			if ( toggleBtn && 'open' !== widget.getAttribute( 'data-state' ) ) {
				toggleBtn.setAttribute( 'aria-expanded', 'false' );
			}
		}
	}

	function openPanel() {
		setDialOpen( false );
		setWidgetOpen( true );

		startAgentStatusPolling();
		setupButtonsState();

		// Show Welcome Screen immediately (don't make the visitor wait on
		// the status check) - if it turns out no one's online and there's
		// no existing conversation, refreshAgentStatus() below swaps it
		// for the offline lead-capture screen a moment later.
		showScreen( 'captlc-screen-welcome' );

		refreshAgentStatus().then( function ( online ) {
			if ( ! online && ! currentTid && 'gleap' !== design.template ) {
				setPrechatOfflineMode( true );
				showScreen( 'captlc-screen-prechat' );
			} else {
				setPrechatOfflineMode( false );
			}
		} );

		if ( currentTid ) {
			// Keep polling messages in background if thread exists
			startPolling();
			startPresenceHeartbeat();
		}
	}

	// Keeps aria-hidden/aria-expanded in sync with data-state, and handles
	// focus: move focus into the panel on open, return it to the launcher
	// button on close (standard "dialog" accessibility pattern).
	function setWidgetOpen( open ) {
		if ( open ) {
			setDialOpen( false );
		}
		widget.setAttribute( 'data-state', open ? 'open' : 'closed' );
		if ( toggleBtn ) {
			toggleBtn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			toggleBtn.setAttribute( 'aria-label', open ? captlcData.i18n.closeChat || 'Close chat' : captlcData.i18n.openChat || 'Open chat' );
		}

		if ( panelEl ) {
			panelEl.setAttribute( 'aria-hidden', open ? 'false' : 'true' );
		}

		if ( open ) {
			try {
				window.dispatchEvent( new CustomEvent( 'captlc:widget-open' ) );
			} catch ( e ) {}
			// Focus the first sensible control in the now-visible screen
			// (short delay lets the CSS transition/display:flex apply first).
			setTimeout( function () {
				var target = widget.querySelector( '.captlc-widget__screen.is-active input, .captlc-widget__screen.is-active button, .captlc-widget__screen.is-active textarea' );
				if ( target ) target.focus();
			}, 50 );
		} else {
			try {
				window.dispatchEvent( new CustomEvent( 'captlc:widget-close' ) );
			} catch ( e ) {}
			if ( toggleBtn ) toggleBtn.focus();
		}
	}

	// Public JavaScript API to open or close the widget from buttons, shortcodes, or custom links.
	window.captlcOpenChat = function () {
		if ( ! widget ) return;
		if ( 'open' !== widget.getAttribute( 'data-state' ) ) {
			openPanel();
		}
	};

	window.captlcCloseChat = function () {
		if ( ! widget ) return;
		if ( 'open' === widget.getAttribute( 'data-state' ) ) {
			setWidgetOpen( false );
		}
	};

	// Toggle panel open/close
	if ( toggleBtn ) {
		toggleBtn.addEventListener( 'click', function () {
			var isOpen = 'open' === widget.getAttribute( 'data-state' );
			if ( isOpen ) {
				setWidgetOpen( false );
				setDialOpen( false );
				return;
			}

			// In speed_dial mode with dial container present, toggling the launcher
			// opens/closes the dial stack instead of opening the chat panel directly.
			if ( hasSpeedDial ) {
				var dialIsOpen = widget.classList.contains( 'captlc-widget--dial-open' );
				setDialOpen( ! dialIsOpen );
			} else {
				openPanel();
			}
		} );
	}

	// Speed Dial interactions
	if ( dialContainer ) {
		var dialLiveChatBtn = dialContainer.querySelector( '[data-captlc-action="open-chat"]' );
		if ( dialLiveChatBtn ) {
			dialLiveChatBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				openPanel();
			} );
		}

		var dialLinks = widget.querySelectorAll( '.captlc-cb-btn' );
		Array.prototype.forEach.call( dialLinks, function ( btn ) {
			if ( btn.getAttribute( 'data-cb-bound' ) ) return;
			btn.setAttribute( 'data-cb-bound', '1' );
			btn.addEventListener( 'click', function () {
				try {
					localStorage.setItem( 'captlc_cb_clicked', String( Date.now() ) );
				} catch ( err ) {}
				try {
					window.dispatchEvent( new CustomEvent( 'captlc_chat_button_clicked', {
						detail: { channel: btn.getAttribute( 'data-channel' ) }
					} ) );
				} catch ( err ) {}
			} );
		} );

		document.addEventListener( 'click', function ( e ) {
			if ( widget.classList.contains( 'captlc-widget--dial-open' ) ) {
				if ( ! widget.contains( e.target ) ) {
					setDialOpen( false );
				}
			}
		} );

		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key || 27 === e.keyCode ) {
				if ( widget.classList.contains( 'captlc-widget--dial-open' ) ) {
					setDialOpen( false );
					if ( toggleBtn ) toggleBtn.focus();
				}
			}
		} );
	}

	// In-panel channel clicks interaction
	var inPanelLinks = widget.querySelectorAll( '.captlc-welcome-channel-btn' );
	Array.prototype.forEach.call( inPanelLinks, function ( btn ) {
		btn.addEventListener( 'click', function () {
			try {
				localStorage.setItem( 'captlc_cb_clicked', String( Date.now() ) );
			} catch ( err ) {}
			try {
				window.dispatchEvent( new CustomEvent( 'captlc_chat_button_clicked', {
					detail: { channel: btn.getAttribute( 'data-channel' ) }
				} ) );
			} catch ( err ) {}
		} );
	} );

	// Close panel buttons inside screens
	var closeButtons = widget.querySelectorAll( '.captlc-widget__panel-close' );
	closeButtons.forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			setWidgetOpen( false );
		} );
	} );

	// Keyboard: Escape closes the panel; Tab is trapped inside the dialog
	// while it's open (panel is role="dialog" aria-modal="true").
	widget.addEventListener( 'keydown', function ( e ) {
		if ( 'open' !== widget.getAttribute( 'data-state' ) ) {
			return;
		}

		if ( 'Escape' === e.key ) {
			setWidgetOpen( false );
			return;
		}

		if ( 'Tab' === e.key && panelEl ) {
			var focusable = panelEl.querySelectorAll(
				'a[href], button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'
			);
			if ( ! focusable.length ) {
				return;
			}
			var first = focusable[ 0 ];
			var last  = focusable[ focusable.length - 1 ];

			if ( e.shiftKey && document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		}
	} );

	// Action button: Start new chat
	if ( startChatBtn ) {
		startChatBtn.addEventListener( 'click', function () {
			showScreen( 'captlc-screen-prechat' );
		} );
	}

	// Closed conversation: forget it and go straight to the new chat form.
	if ( newChatBtn ) {
		newChatBtn.addEventListener( 'click', function () {
			forgetThread();
			showScreen( 'captlc-screen-prechat' );
		} );
	}

	// Action button: Resume existing chat
	if ( resumeChatBtn ) {
		resumeChatBtn.addEventListener( 'click', function () {
			showScreen( 'captlc-screen-chat' );
			// Scroll to bottom
			if ( messagesBox ) {
				messagesBox.scrollTop = messagesBox.scrollHeight;
			}
		} );
	}

	// ── Post-Chat Survey Rating (Pro) ──────────────────────────────────
	function renderPostChatSurvey( threadId ) {
		if ( ! surveyBox || ! captlcData.survey || ! captlcData.survey.enabled ) {
			if ( surveyBox ) surveyBox.hidden = true;
			return;
		}

		try {
			var state = localStorage.getItem( 'captlc_survey_' + threadId );
			if ( state ) {
				surveyBox.hidden = true;
				return;
			}
		} catch ( e ) {}

		var conf = captlcData.survey;
		var rType = conf.ratingType || 'stars';

		if ( surveyRatingsEl ) {
			surveyRatingsEl.innerHTML = '';
			var items = [];
			if ( 'thumbs' === rType ) {
				items = [
					{ val: 1, label: '👍' },
					{ val: 0, label: '👎' }
				];
			} else if ( 'emoji' === rType ) {
				items = [
					{ val: 1, label: '😡' },
					{ val: 2, label: '🙁' },
					{ val: 3, label: '😐' },
					{ val: 4, label: '🙂' },
					{ val: 5, label: '😍' }
				];
			} else {
				items = [
					{ val: 1, label: '★' },
					{ val: 2, label: '★' },
					{ val: 3, label: '★' },
					{ val: 4, label: '★' },
					{ val: 5, label: '★' }
				];
			}

			items.forEach( function ( it ) {
				var btn = document.createElement( 'button' );
				btn.type = 'button';
				btn.className = 'captlc-widget__survey-rating-btn';
				btn.setAttribute( 'data-value', it.val );
				btn.setAttribute( 'aria-label', String( it.val ) );
				btn.textContent = it.label;

				if ( it.val === currentSelectedRating ) {
					btn.classList.add( 'is-active' );
				}

				btn.addEventListener( 'click', function () {
					currentSelectedRating = it.val;
					var allBtns = surveyRatingsEl.querySelectorAll( '.captlc-widget__survey-rating-btn' );
					allBtns.forEach( function ( b ) {
						var v = parseInt( b.getAttribute( 'data-value' ), 10 );
						if ( 'stars' === rType ) {
							b.classList.toggle( 'is-active', v <= currentSelectedRating );
						} else {
							b.classList.toggle( 'is-active', v === currentSelectedRating );
						}
					} );
				} );

				surveyRatingsEl.appendChild( btn );
			} );
		}

		if ( surveyResolvedEl ) {
			surveyResolvedEl.hidden = ! conf.askResolved;
			var resBtns = surveyResolvedEl.querySelectorAll( '.captlc-widget__survey-btn-resolved' );
			resBtns.forEach( function ( b ) {
				b.classList.remove( 'is-active' );
				b.onclick = function () {
					resBtns.forEach( function ( rb ) { rb.classList.remove( 'is-active' ); } );
					b.classList.add( 'is-active' );
					currentResolvedAnswer = b.getAttribute( 'data-resolved' );
				};
			} );
		}

		if ( surveyCommentWrap ) {
			surveyCommentWrap.hidden = ( 'hidden' === conf.commentMode );
		}

		if ( surveyThanksEl ) {
			surveyThanksEl.hidden = true;
		}

		surveyBox.hidden = false;
	}

	if ( surveySubmitBtn ) {
		surveySubmitBtn.addEventListener( 'click', function () {
			if ( ! currentTid ) return;
			surveySubmitBtn.disabled = true;

			var params = {
				thread_id: currentTid,
				visitor_id: visitorId,
				rating: currentSelectedRating,
				rating_type: captlcData.survey ? captlcData.survey.ratingType : 'stars',
				comment: surveyCommentEl ? surveyCommentEl.value.trim() : '',
				issue_resolved: currentResolvedAnswer !== null ? currentResolvedAnswer : ''
			};

			ajax( 'captlc_submit_survey_rating', params ).then( function ( res ) {
				if ( res && res.success ) {
					try {
						localStorage.setItem( 'captlc_survey_' + currentTid, 'submitted' );
					} catch ( e ) {}

					if ( surveyRatingsEl ) surveyRatingsEl.hidden = true;
					if ( surveyResolvedEl ) surveyResolvedEl.hidden = true;
					if ( surveyCommentWrap ) surveyCommentWrap.hidden = true;
					if ( surveySubmitBtn ) surveySubmitBtn.hidden = true;
					if ( surveySkipBtn ) surveySkipBtn.hidden = true;
					if ( surveyThanksEl ) surveyThanksEl.hidden = false;

					setTimeout( function () {
						if ( surveyBox ) surveyBox.hidden = true;
					}, 2500 );
				} else {
					surveySubmitBtn.disabled = false;
				}
			} ).catch( function () {
				surveySubmitBtn.disabled = false;
			} );
		} );
	}

	if ( surveySkipBtn ) {
		surveySkipBtn.addEventListener( 'click', function () {
			if ( currentTid ) {
				try {
					localStorage.setItem( 'captlc_survey_' + currentTid, 'skipped' );
				} catch ( e ) {}
			}
			if ( surveyBox ) surveyBox.hidden = true;
		} );
	}

	// ── Visitor Email Transcript (Pro) ──────────────────────────────────
	function renderEmailTranscriptBox( threadId ) {
		if ( ! transcriptBox ) return;
		var enabled = captlcData.survey && captlcData.survey.emailTranscriptEnabled !== false;
		if ( ! enabled ) {
			transcriptBox.hidden = true;
			return;
		}

		transcriptBox.hidden = false;
		if ( transcriptForm ) transcriptForm.hidden = true;
		if ( transcriptFeedback ) transcriptFeedback.hidden = true;

		// Pre-fill email if known.
		if ( transcriptEmail && ! transcriptEmail.value ) {
			var prechatEmail = document.getElementById( 'captlc-input-email' );
			if ( prechatEmail && prechatEmail.value ) {
				transcriptEmail.value = prechatEmail.value;
			}
		}
	}

	if ( transcriptToggle && transcriptForm ) {
		transcriptToggle.addEventListener( 'click', function () {
			var isHidden = transcriptForm.hidden;
			transcriptForm.hidden = ! isHidden;
			if ( isHidden && transcriptEmail ) {
				transcriptEmail.focus();
			}
		} );
	}

	if ( transcriptCancel && transcriptForm ) {
		transcriptCancel.addEventListener( 'click', function () {
			transcriptForm.hidden = true;
			if ( transcriptFeedback ) transcriptFeedback.hidden = true;
		} );
	}

	if ( transcriptForm ) {
		transcriptForm.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( ! currentTid || ! transcriptEmail ) return;

			var emailVal = transcriptEmail.value.trim();
			if ( ! emailVal ) return;

			transcriptSubmit.disabled = true;
			if ( transcriptFeedback ) {
				transcriptFeedback.hidden = false;
				transcriptFeedback.className = 'captlc-widget__transcript-feedback';
				transcriptFeedback.textContent = ( captlcData.i18n && captlcData.i18n.sendingTranscript ) || 'Sending transcript...';
			}

			ajax( 'captlc_send_email_transcript', {
				thread_id: currentTid,
				visitor_id: visitorId,
				email: emailVal
			} ).then( function ( res ) {
				transcriptSubmit.disabled = false;
				if ( transcriptFeedback ) {
					if ( res && res.success ) {
						transcriptFeedback.className = 'captlc-widget__transcript-feedback is-success';
						transcriptFeedback.textContent = ( res.data && res.data.message ) ? res.data.message : 'Transcript sent to your email!';
						setTimeout( function () {
							if ( transcriptForm ) transcriptForm.hidden = true;
						}, 3000 );
					} else {
						transcriptFeedback.className = 'captlc-widget__transcript-feedback is-error';
						transcriptFeedback.textContent = ( res && res.data && res.data.message ) ? res.data.message : ( ( captlcData.i18n && captlcData.i18n.transcriptFailed ) || 'Could not deliver email.' );
					}
				}
			} ).catch( function () {
				transcriptSubmit.disabled = false;
				if ( transcriptFeedback ) {
					transcriptFeedback.className = 'captlc-widget__transcript-feedback is-error';
					transcriptFeedback.textContent = captlcData.i18n.networkError || 'Network error.';
				}
			} );
		} );
	}

	// ── Agent-Initiated Live Chat Invite Listener (Pro) ─────────────────
	function handleIncomingAgentInvite( detail ) {
		if ( ! detail || ! detail.thread_id ) return;
		currentTid = detail.thread_id;
		try {
			localStorage.setItem( STORAGE_KEY_THREAD, String( currentTid ) );
		} catch ( e ) {}

		setWidgetOpen( true );
		showScreen( 'captlc-screen-chat' );
		pollThread();
	}

	window.addEventListener( 'captlc:agent_invite', function ( e ) {
		handleIncomingAgentInvite( e.detail );
	} );

	try {
		var pending = sessionStorage.getItem( 'captlc_pending_invite' );
		if ( pending ) {
			sessionStorage.removeItem( 'captlc_pending_invite' );
			var inviteObj = JSON.parse( pending );
			handleIncomingAgentInvite( inviteObj );
		}
	} catch ( e ) {}

	// ── FAQ tab ─────────────────────────────────────────────────────────
	function escapeHtml( str ) {
		return String( str == null ? '' : str )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	/**
	 * Renders a chat message's text as safe HTML with minimal formatting.
	 * The AI (and sometimes agents) send **bold** markdown-style emphasis
	 * and multi-line replies; textContent showed the literal asterisks and
	 * collapsed line breaks. Escapes the raw text FIRST so nothing in the
	 * message itself can inject markup, then re-introduces only <strong>
	 * and <br> ourselves - so this stays just as safe as textContent was.
	 */
	function formatMessageText( str ) {
		var escaped = escapeHtml( str );

		// **bold** -> <strong>bold</strong>. Non-greedy, no line breaks
		// inside a single match, so an unmatched stray "**" is just left
		// as literal text instead of swallowing the rest of the message.
		escaped = escaped.replace( /\*\*([^\n*]+)\*\*/g, '<strong>$1</strong>' );

		// Preserve the line breaks the AI/agent actually typed.
		escaped = escaped.replace( /\n/g, '<br>' );

		return escaped;
	}

	function renderFaqs( faqsToRender ) {
		if ( ! faqListBox ) return;

		if ( ! faqsToRender || ! faqsToRender.length ) {
			faqListBox.innerHTML = '';
			if ( faqEmpty ) {
				faqEmpty.hidden = false;
				faqEmpty.textContent = ( faqSearchInput && faqSearchInput.value.trim() )
					? t( 'noMatchingFaqs', 'No matching help articles found.' )
					: t( 'noFaqsYet', 'No FAQs have been added yet.' );
			}
			return;
		}

		if ( faqEmpty ) faqEmpty.hidden = true;

		var accent = ( design && design.accent_color ) ? design.accent_color : '#2f6ef0';

		faqListBox.innerHTML = faqsToRender.map( function ( faq, i ) {
			var isOpen = ( openFaqIndex === i );
			var itemClass = 'captlc-widget__faq-accordion-item' + ( isOpen ? ' is-open' : '' );
			var chevron = isOpen
				? '<svg class="captlc-widget__faq-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="' + accent + '" stroke-width="2.5"><polyline points="18 15 12 9 6 15"/></svg>'
				: '<svg class="captlc-widget__faq-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>';

			return '<div class="' + itemClass + '" data-index="' + i + '">' +
				'<button type="button" class="captlc-widget__faq-accordion-head" aria-expanded="' + ( isOpen ? 'true' : 'false' ) + '">' +
					'<span class="captlc-widget__faq-accordion-title">' +
						'<span class="captlc-widget__faq-dot" style="background:' + accent + '; display:' + ( isOpen ? 'inline-block' : 'none' ) + ';"></span>' +
						'<span class="captlc-widget__faq-q-text">' + escapeHtml( faq.question ) + '</span>' +
					'</span>' +
					chevron +
				'</button>' +
				'<div class="captlc-widget__faq-accordion-body" style="display:' + ( isOpen ? 'block' : 'none' ) + ';">' +
					'<p class="captlc-widget__faq-a-text">' + formatMessageText( faq.answer || '' ) + '</p>' +
				'</div>' +
			'</div>';
		} ).join( '' );

		Array.prototype.forEach.call( faqListBox.querySelectorAll( '.captlc-widget__faq-accordion-head' ), function ( btn ) {
			btn.addEventListener( 'click', function () {
				var parent = btn.closest( '.captlc-widget__faq-accordion-item' );
				var idx = parseInt( parent.getAttribute( 'data-index' ), 10 );
				openFaqIndex = ( openFaqIndex === idx ) ? -1 : idx;
				renderFaqs( faqsToRender );
			} );
		} );
	}

	function renderFaqQuickReplies() {
		if ( ! faqQrContainer || ! faqQrChips ) return;
		var qrs = design.quick_replies || [];
		if ( ! qrs.length ) {
			faqQrContainer.style.display = 'none';
			return;
		}
		faqQrContainer.style.display = 'flex';
		faqQrChips.innerHTML = qrs.map( function ( qr ) {
			return '<button type="button" class="captlc-widget__faq-chip" data-label="' + escapeHtml( qr ) + '">' +
				escapeHtml( qr ) +
			'</button>';
		} ).join( '' );

		Array.prototype.forEach.call( faqQrChips.querySelectorAll( '.captlc-widget__faq-chip' ), function ( chip ) {
			chip.addEventListener( 'click', function () {
				var label = chip.getAttribute( 'data-label' ) || '';
				if ( faqSearchInput ) {
					faqSearchInput.value = label;
					handleFaqSearch();
				}
			} );
		} );
	}

	function handleFaqSearch() {
		var query = ( faqSearchInput ? faqSearchInput.value : '' ).toLowerCase().trim();
		if ( ! query ) {
			renderFaqs( faqsListCache );
			return;
		}
		var filtered = faqsListCache.filter( function ( f ) {
			var q = ( f.question || '' ).toLowerCase();
			var a = ( f.answer || '' ).toLowerCase();
			return q.indexOf( query ) !== -1 || a.indexOf( query ) !== -1;
		} );
		openFaqIndex = filtered.length > 0 ? 0 : -1;
		renderFaqs( filtered );
	}

	if ( faqSearchInput ) {
		faqSearchInput.addEventListener( 'input', handleFaqSearch );
	}

	function loadFaqs() {
		renderFaqQuickReplies();
		if ( faqLoaded ) return;
		faqLoaded = true;

		ajax( 'captlc_get_widget_faqs', {} ).then( function ( res ) {
			var list = ( res && res.success && res.data && res.data.faqs ) ? res.data.faqs : [];
			if ( ! list.length ) {
				list = [
					{
						question: 'Does this plugin require Elementor?',
						answer: 'No. Elementor is completely optional. Captain Feed works with any modern WordPress theme using shortcodes.'
					},
					{
						question: 'How do I embed the chat widget?',
						answer: 'The widget automatically appears across all pages of your site once activated. You can also configure specific Display Rules in the widget settings.'
					}
				];
			}
			faqsListCache = list;
			openFaqIndex = 0;
			renderFaqs( faqsListCache );
		} ).catch( function () {
			faqLoaded = false;
		} );
	}

	// Bottom "Home" / "Chat" / "FAQ" tabs - present on the Welcome and FAQ screens.
	var footerTabs = widget.querySelectorAll( '.captlc-widget__footer-tab' );
	Array.prototype.forEach.call( footerTabs, function ( btn ) {
		btn.addEventListener( 'click', function () {
			var tab = btn.getAttribute( 'data-tab' );

			if ( 'faq' === tab ) {
				showScreen( 'captlc-screen-faq' );
				loadFaqs();
			} else if ( 'home' === tab ) {
				showScreen( 'captlc-screen-welcome' );
			} else if ( 'chat' === tab ) {
				if ( currentTid ) {
					showScreen( 'captlc-screen-chat' );
				} else if ( 'gleap' === design.template ) {
					showScreen( 'captlc-screen-prechat' );
				} else {
					showScreen( 'captlc-screen-welcome' );
				}
			}
		} );
	} );

	// Back navigations
	if ( prechatBack ) {
		prechatBack.addEventListener( 'click', function () {
			showScreen( 'captlc-screen-welcome' );
		} );
	}
	if ( chatBack ) {
		chatBack.addEventListener( 'click', function () {
			showScreen( 'captlc-screen-welcome' );
		} );
	}

	// Pre-chat form submit
	var sendingPrechat = false;

	prechatForm.addEventListener( 'submit', function ( e ) {
		e.preventDefault();

		if ( sendingPrechat ) {
			return;
		}

		var name    = nameInput.value.trim();
		var email   = emailInput.value.trim();
		var message = messageInput.value.trim();

		// If the "Visitor Name Field" is switched off in Offline Experience
		// settings, the input is hidden and never gets filled in - fall back
		// to a generic label rather than blocking the submit (the backend
		// still requires a name to show something sensible in the Inbox).
		if ( ! name && nameInput && 'none' === nameInput.style.display ) {
			name = captlcData.i18n.offlineGuestName || 'Visitor';
		}

		if ( ! name || ! message ) {
			return;
		}

		sendingPrechat = true;
		submitBtn.disabled = true;

		// Move to the chat screen and show the visitor's own first message
		// immediately - captlc_start_thread also runs AI auto-reply
		// synchronously server-side (see the reply-form submit handler for
		// the full reasoning), so waiting for its response here would
		// leave the visitor staring at the pre-chat form for however long
		// that takes.
		showScreen( 'captlc-screen-chat' );
		var pendingEl = appendMessage( { sender_type: 'visitor', message: message } );

		ajax( 'captlc_start_thread', {
			visitor_id: visitorId,
			name: name,
			email: email,
			message: message,
			source_url: window.location.href,
		} ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				if ( pendingEl && pendingEl.parentNode ) {
					pendingEl.parentNode.removeChild( pendingEl );
				}
				showScreen( 'captlc-screen-prechat' );
				showWidgetError( ( res && res.data && res.data.message ) || t( 'startFailed', 'Could not start chat. Please try again.' ) );
				return;
			}

			currentTid = res.data.thread_id;
			setStored( STORAGE_KEY_THREAD, String( currentTid ) );

			reconcilePendingMessage( pendingEl, res.data.message_id );

			startPolling();
			startPresenceHeartbeat();
		} ).catch( function () {
			if ( pendingEl && pendingEl.parentNode ) {
				pendingEl.parentNode.removeChild( pendingEl );
			}
			showScreen( 'captlc-screen-prechat' );
			showWidgetError( t( 'networkError', 'Network error - please check your connection and try again.' ) );
		} ).finally( function () {
			sendingPrechat = false;
			submitBtn.disabled = false;
		} );
	} );

	// Typing ping
	replyInput.addEventListener( 'input', sendTypingPing );

	// Emoji picker
	var EMOJI_LIST = [
		'😀','😃','😄','😁','😆','😅','🤣','😂','🙂','😉',
		'😊','😇','🥰','😍','😘','😋','😛','😜','🤪','😝',
		'🤑','🤗','🤔','😐','😏','😒','🙄','😬','😔','😪',
		'😷','🤒','😵','😎','🥳','😕','😟','😢','😭','😱',
		'😤','😡','😠','💀','💩','👍','👎','👌','✅','❌',
		'⚠️','🔥','💯','❤️','🧡','💛','💚','💙','💜','🖤',
		'💔','💕','💖','💗','💓','💞','💘','💝','🎉','🎊',
		'👋','🙏','💪','✌️','🤞','👏','🙌','🤝','😸','🐶',
	];

	var emojiPickerEl   = null;
	var emojiOpenState  = false;

	function toggleEmojiPicker() {
		if ( emojiOpenState ) {
			if ( emojiPickerEl ) emojiPickerEl.remove();
			emojiPickerEl = null;
			emojiOpenState = false;
			return;
		}

		emojiPickerEl = document.createElement( 'div' );
		emojiPickerEl.className = 'captlc-widget-emoji-picker';

		var grid = document.createElement( 'div' );
		grid.className = 'captlc-widget-emoji-picker__grid';

		EMOJI_LIST.forEach( function ( emoji ) {
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'captlc-widget-emoji-picker__btn';
			btn.textContent = emoji;
			btn.addEventListener( 'click', function () {
				replyInput.value += emoji;
				replyInput.focus();
				if ( emojiPickerEl ) emojiPickerEl.remove();
				emojiPickerEl = null;
				emojiOpenState = false;
			} );
			grid.appendChild( btn );
		} );

		emojiPickerEl.appendChild( grid );
		// `.captlc-widget__thread` (the picker's positioned ancestor) spans the
		// whole chat body, not just the reply row, so anchor the picker using the
		// reply-form's own height rather than a CSS `bottom: 100%` (which would
		// measure against the whole thread and land at the top of the panel).
		emojiPickerEl.style.bottom = replyForm.offsetHeight + 'px';
		replyForm.parentNode.insertBefore( emojiPickerEl, replyForm );
		emojiOpenState = true;

		setTimeout( function () {
			document.addEventListener( 'click', function closeEmoji( e ) {
				if ( emojiPickerEl && ! emojiPickerEl.contains( e.target ) ) {
					emojiPickerEl.remove();
					emojiPickerEl = null;
					emojiOpenState = false;
					document.removeEventListener( 'click', closeEmoji );
				}
			} );
		}, 10 );
	}

	// Attachment Upload
	function handleWidgetAttachment( file ) {
		if ( ! currentTid ) return;

		var allowedTypes = [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf' ];
		if ( allowedTypes.indexOf( file.type ) === -1 ) {
			showWidgetError( t( 'fileTypeError', 'File type not allowed. Use JPG, PNG, GIF, WEBP or PDF.' ) );
			return;
		}

		var maxSize = captlcData.maxAttachmentSize || ( 3 * 1024 * 1024 );
		if ( file.size > maxSize ) {
			showWidgetError( t( 'fileSizeError', 'File too large. Maximum %s MB.' ).replace( '%s', Math.round( maxSize / ( 1024 * 1024 ) ) ) );
			return;
		}

		var formData = new FormData();
		formData.append( 'action', 'captlc_upload_attachment' );
		formData.append( 'nonce', captlcData.nonce );
		formData.append( 'thread_id', currentTid );
		formData.append( 'visitor_id', visitorId );
		formData.append( 'widget_context', '1' );
		formData.append( 'captlc_file', file );

		function sendUpload( isRetry ) {
			return fetch( captlcData.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData,
			} ).then( function ( res ) {
				if ( res.ok ) {
					return res.json();
				}

				return isNonceFailure( res ).then( function ( expired ) {
					if ( expired && ! isRetry ) {
						return refreshNonce().then( function ( refreshed ) {
							if ( refreshed ) {
								formData.set( 'nonce', captlcData.nonce );
								return sendUpload( true );
							}
							throw new Error( 'HTTP ' + res.status );
						} );
					}

					throw new Error( 'HTTP ' + res.status );
				} );
			} );
		}

		sendUpload( false )
			.then( function ( res ) {
				if ( ! res || ! res.success ) {
					showWidgetError( ( res && res.data && res.data.message ) || t( 'uploadFailed', 'Upload failed.' ) );
					return;
				}

				return ajax( 'captlc_send_message', {
					thread_id: currentTid,
					message: '',
					attachment_url: res.data.url,
					visitor_id: visitorId,
				} ).then( function ( msgRes ) {
					if ( msgRes && msgRes.success ) {
						if ( msgRes.data.reopened ) {
							closedNotice.hidden = true;
							if ( newChatBtn ) newChatBtn.hidden = true;
							threadClosed = false;
						}
						if ( msgRes.data.system_message ) {
							appendMessage( msgRes.data.system_message );
						}
						appendMessage( { sender_type: 'visitor', message: '', attachment_url: res.data.url, id: msgRes.data.message_id } );
					}
				} );
			} )
			.catch( function () {
				showWidgetError( t( 'uploadNetworkError', 'Network error - upload failed.' ) );
			} );
	}

	var emojiBtn  = document.getElementById( 'captlc-widget-emoji-btn' );
	var attachBtn = document.getElementById( 'captlc-widget-attach-btn' );
	var attachInput = document.getElementById( 'captlc-widget-attach-input' );

	if ( emojiBtn ) {
		emojiBtn.addEventListener( 'click', toggleEmojiPicker );
	}

	if ( attachBtn && attachInput ) {
		attachBtn.addEventListener( 'click', function () {
			attachInput.click();
		} );

		attachInput.addEventListener( 'change', function () {
			if ( this.files && this.files[0] ) {
				handleWidgetAttachment( this.files[0] );
				this.value = '';
			}
		} );
	}

	// Reply submit
	var sendingReply = false;

	replyForm.addEventListener( 'submit', function ( e ) {
		e.preventDefault();

		// Guards against a fast double Enter / double-tap on the send
		// button firing two overlapping requests before the first one's
		// response (and the UI state it drives) comes back.
		if ( sendingReply ) {
			return;
		}

		var text = replyInput.value.trim();

		if ( ! text || ! currentTid ) {
			return;
		}

		sendingReply = true;
		replyInput.value = '';

		// Show the visitor's own message immediately rather than waiting
		// for the AJAX round-trip - send_message's response doesn't come
		// back until AI auto-reply generation finishes server-side, which
		// can take several seconds, and there's no reason the visitor
		// should stare at nothing that whole time for a message that (from
		// their side) already sent. No id yet, so the de-dup guard in
		// appendMessage() doesn't apply here - it's reconciled below.
		var pendingEl = appendMessage( { sender_type: 'visitor', message: text } );

		ajax( 'captlc_send_message', { thread_id: currentTid, message: text, visitor_id: visitorId } ).then( function ( res ) {
			if ( res && res.success ) {
				if ( res.data.reopened ) {
					closedNotice.hidden = true;
					if ( newChatBtn ) newChatBtn.hidden = true;
					threadClosed = false;
				}
				if ( res.data.system_message ) {
					appendSystemNoteBefore( res.data.system_message, pendingEl );
				}
				reconcilePendingMessage( pendingEl, res.data.message_id );
			} else {
				if ( pendingEl && pendingEl.parentNode ) {
					pendingEl.parentNode.removeChild( pendingEl );
				}
				replyInput.value = text;
				showWidgetError( ( res && res.data && res.data.message ) || t( 'sendFailed', 'Message not sent. Please try again.' ) );
			}
		} ).catch( function ( err ) {
			if ( pendingEl && pendingEl.parentNode ) {
				pendingEl.parentNode.removeChild( pendingEl );
			}

			if ( err && 404 === err.status ) {
				forgetThread();
				return;
			}

			replyInput.value = text;
			showWidgetError( t( 'sendNetworkError', 'Network error - message not sent.' ) );
		} ).finally( function () {
			sendingReply = false;
		} );
	} );

	// When opening, if there is a thread, load history messages
	if ( currentTid ) {
		ajax( 'captlc_get_messages', { thread_id: currentTid, since_id: 0, visitor_id: visitorId } ).then( function ( res ) {
			if ( res && res.success ) {
				res.data.messages.forEach( appendMessage );
			}
		} ).catch( handleThreadError );
	}
	}

	if ( deviceAllowed() ) {
		boot();
		return;
	}

	function bootWhenAllowed() {
		if ( ! deviceAllowed() ) {
			return;
		}

		if ( mqMobile && mqMobile.removeEventListener ) {
			mqMobile.removeEventListener( 'change', bootWhenAllowed );
			mqTablet.removeEventListener( 'change', bootWhenAllowed );
		}

		boot();
	}

	if ( mqMobile && mqMobile.addEventListener ) {
		mqMobile.addEventListener( 'change', bootWhenAllowed );
		mqTablet.addEventListener( 'change', bootWhenAllowed );
	}
} )();
