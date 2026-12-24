/**
 * Festive Christmas Snow Effect (Standalone, Zero-Dependency)
 *
 * Self-contained falling snow overlay inspired by soft ice-blue ambient snow.
 * Automatically injects its own canvas, optional frosted bottom drift, and
 * "Hide snow x" pill button—no CSS file, build step, or React required.
 *
 * DISCONNECTING:
 *   Remove or comment out the single `wp_enqueue_script( 'captlc-christmas-snow', ... )`
 *   line in your plugin, or set `enabled: false` below.
 */
(function () {
	'use strict';

	if (window.__festiveSnowInitialized) {
		return;
	}
	window.__festiveSnowInitialized = true;

	/**
	 * Default configuration. Override directly here or define
	 * `window.FESTIVE_SNOW_CONFIG = { ... }` before this script loads.
	 */
	var DEFAULT_CONFIG = {
		enabled: true,

		// Active date window (YYYY-MM-DD in visitor's local date, inclusive).
		// Once the current date passes `endDate`, the effect hides automatically.
		startDate: '2026-12-01',
		endDate: '2027-01-05',

		// Unique key per plugin/season so "Hide snow x" stays remembered.
		storageKey: 'captlc_festive_christmas_snow_hidden_2026',

		// Restrict snow to a specific container (empty = auto-detect WP admin dashboard area).
		containerSelector: '',

		// Visual tuning.
		particleCount: 55,
		maxRadius: 2.8,
		minRadius: 1.1,
		fallSpeedMin: 0.45,
		fallSpeedMax: 1.2,
		showBottomFrost: true,
		showHideButton: true,
		zIndex: 99990
	};

	var userConfig = (window.FESTIVE_SNOW_CONFIG && typeof window.FESTIVE_SNOW_CONFIG === 'object')
		? window.FESTIVE_SNOW_CONFIG
		: {};

	var CONFIG = Object.assign({}, DEFAULT_CONFIG, userConfig);

	/**
	 * Parses YYYY-MM-DD cleanly in local time to avoid UTC midnight shift.
	 */
	function parseLocalDate(dateStr, endOfDay) {
		if (!dateStr || typeof dateStr !== 'string') {
			return null;
		}
		var parts = dateStr.trim().match(/^(\d{4})-(\d{2})-(\d{2})$/);
		if (!parts) {
			return null;
		}
		var year = parseInt(parts[1], 10);
		var month = parseInt(parts[2], 10) - 1;
		var day = parseInt(parts[3], 10);

		return endOfDay
			? new Date(year, month, day, 23, 59, 59, 999)
			: new Date(year, month, day, 0, 0, 0, 0);
	}

	function isWithinActiveDateRange() {
		var now = new Date();
		var start = parseLocalDate(CONFIG.startDate, false);
		var end = parseLocalDate(CONFIG.endDate, true);

		if (start && now < start) {
			return false;
		}
		if (end && now > end) {
			return false;
		}
		return true;
	}

	function isDismissed() {
		if (window.__captlcSnowDismissedThisSession) {
			return true;
		}
		try {
			return window.localStorage.getItem(CONFIG.storageKey) === '1';
		} catch (e) {
			return false;
		}
	}

	function persistDismissedSetting() {
		if (typeof window.captlc_data === 'undefined' || !window.captlc_data || !window.captlc_data.ajax_url || !window.captlc_data.nonce) {
			return;
		}
		try {
			var fd = new window.FormData();
			fd.append('action', 'captlc_set_christmas_snow');
			fd.append('nonce', window.captlc_data.nonce);
			fd.append('disabled', '1');
			window.fetch(window.captlc_data.ajax_url, {
				method: 'POST',
				body: fd,
				credentials: 'same-origin',
				keepalive: true
			}).catch(function () {});
		} catch (e) {
			// Ignore network errors; localStorage preference still persists.
		}
	}

	function markDismissed() {
		window.__captlcSnowDismissedThisSession = true;
		try {
			window.localStorage.setItem(CONFIG.storageKey, '1');
		} catch (e) {
			// Ignore storage failures in restricted contexts.
		}
		persistDismissedSetting();
		try {
			window.dispatchEvent(new CustomEvent('festive-snow:dismissed'));
		} catch (e) {
			// Ignore CustomEvent failures in legacy contexts.
		}
	}

	function clearDismissed() {
		window.__captlcSnowDismissedThisSession = false;
		try {
			window.localStorage.removeItem(CONFIG.storageKey);
		} catch (e) {
			// Ignore storage failures in restricted contexts.
		}
	}

	function isEditPageRoute() {
		var hash = (window.location.hash || '').toLowerCase();
		if (hash.indexOf('#/widget-settings/edit') === 0 || hash.indexOf('#/widget-settings/create') === 0) {
			return true;
		}
		return hash.indexOf('#/widget-settings/') === 0 && hash !== '#/widget-settings/';
	}

	var activeDestroyFn = null;

	function startSnow() {
		if (activeDestroyFn) {
			return true;
		}
		if (!CONFIG.enabled || !isWithinActiveDateRange() || isDismissed() || isEditPageRoute()) {
			return false;
		}
		initSnow();
		return true;
	}

	function stopSnow(savePreference) {
		if (activeDestroyFn) {
			activeDestroyFn(!!savePreference);
		}
	}

	function syncRouteVisibility() {
		if (isEditPageRoute()) {
			stopSnow(false);
		} else {
			startSnow();
		}
	}

	window.addEventListener('hashchange', syncRouteVisibility);
	window.addEventListener('popstate', syncRouteVisibility);
	window.addEventListener('captlc:route-change', syncRouteVisibility);

	window.FESTIVE_SNOW_CONTROL = {
		isActive: function () {
			return !!activeDestroyFn;
		},
		setEnabled: function (enabled) {
			CONFIG.enabled = !!enabled;
			if (enabled) {
				clearDismissed();
				startSnow();
			} else {
				stopSnow(false);
			}
		}
	};

	window.addEventListener('festive-snow:toggle', function (event) {
		if (event && event.detail && typeof event.detail.enabled === 'boolean') {
			window.FESTIVE_SNOW_CONTROL.setEnabled(event.detail.enabled);
		}
	});

	function isDarkSurface() {
		var app = document.getElementById('captain-live-chat-app');
		if (app && app.getAttribute('data-captlc-theme') === 'dark') {
			return true;
		}
		if (document.querySelector('[data-captlc-theme="dark"]')) {
			return true;
		}
		if (document.body.classList.contains('dark-mode') || document.documentElement.classList.contains('dark')) {
			return true;
		}
		return false;
	}

	function injectStyles() {
		if (document.getElementById('festive-snow-styles')) {
			return null;
		}
		var style = document.createElement('style');
		style.id = 'festive-snow-styles';
		style.textContent = [
			'.festive-snow-layer{position:fixed;top:0;left:0;width:100vw;height:100vh;pointer-events:none;z-index:' + CONFIG.zIndex + ';overflow:hidden;opacity:1;transition:opacity .25s ease;}',
			'.festive-snow-layer.is-hiding{opacity:0;}',
			'.festive-snow-canvas{display:block;width:100%;height:100%;pointer-events:none;}',
			'.festive-snow-frost{position:absolute;left:0;right:0;bottom:0;height:18px;pointer-events:none;}',
			'.festive-snow-frost svg{display:block;width:100%;height:100%;}',
			'.festive-snow-toggle{position:fixed;right:24px;bottom:24px;z-index:' + (CONFIG.zIndex + 2) + ';display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:9999px;border:1px solid #e3e7ef;background:rgba(255,255,255,.94);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);color:#475569;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:12px;font-weight:500;line-height:1;cursor:pointer;box-shadow:0 4px 14px rgba(15,23,42,.08);transition:opacity .2s ease,transform .15s ease,border-color .15s ease,color .15s ease;}',
			'.festive-snow-toggle:hover{color:#0f172a;border-color:#cbd5e1;transform:translateY(-1px);}',
			'.festive-snow-toggle svg{width:12px;height:12px;opacity:.75;}',
			'.festive-snow-toggle:hover svg{opacity:1;}',
			'body:has(.captain-qs) .festive-snow-toggle{right:86px;bottom:30px;}',
			'body:has(.captlc-app-main-content--inbox) .festive-snow-toggle{display:none;}',
			'body:has([data-captlc-theme="dark"]) .festive-snow-toggle{background:rgba(30,41,59,.92);border-color:#334155;color:#cbd5e1;box-shadow:0 4px 14px rgba(0,0,0,.35);}',
			'body:has([data-captlc-theme="dark"]) .festive-snow-toggle:hover{color:#f8fafc;border-color:#475569;}',
			'@media (max-width:600px){body:has(.captain-qs) .festive-snow-toggle{right:82px;bottom:26px;}}'
		].join('\n');
		document.head.appendChild(style);
		return style;
	}

	function createParticle(width, height, startFromTop) {
		var radius = CONFIG.minRadius + Math.random() * (CONFIG.maxRadius - CONFIG.minRadius);
		var speedY = CONFIG.fallSpeedMin + Math.random() * (CONFIG.fallSpeedMax - CONFIG.fallSpeedMin);
		return {
			x: Math.random() * width,
			y: startFromTop ? -Math.random() * 40 - 4 : Math.random() * height,
			r: radius,
			speedY: speedY,
			driftPhase: Math.random() * Math.PI * 2,
			driftSpeed: 0.008 + Math.random() * 0.015,
			driftAmplitude: 0.25 + Math.random() * 0.55,
			opacity: 0.32 + Math.random() * 0.55,
			tintIndex: Math.floor(Math.random() * 4)
		};
	}

	function initSnow() {
		if (!document.body || !document.head) {
			return;
		}

		var styleEl = injectStyles();

		var layer = document.createElement('div');
		layer.className = 'festive-snow-layer';
		layer.setAttribute('aria-hidden', 'true');

		var canvas = document.createElement('canvas');
		canvas.className = 'festive-snow-canvas';
		layer.appendChild(canvas);

		var frostEl = null;
		if (CONFIG.showBottomFrost) {
			frostEl = document.createElement('div');
			frostEl.className = 'festive-snow-frost';
			frostEl.innerHTML =
				'<svg viewBox="0 0 1440 24" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">' +
				'<path d="M0,18 C90,10 150,21 240,14 C330,7 410,19 510,13 C610,7 690,20 790,14 C890,8 970,19 1080,13 C1190,7 1280,18 1360,12 C1400,9 1425,13 1440,15 L1440,24 L0,24 Z" fill="rgba(147, 197, 253, 0.22)"/>' +
				'<path d="M0,18 C90,10 150,21 240,14 C330,7 410,19 510,13 C610,7 690,20 790,14 C890,8 970,19 1080,13 C1190,7 1280,18 1360,12 C1400,9 1425,13 1440,15" fill="none" stroke="rgba(96, 165, 250, 0.42)" stroke-width="1.3"/>' +
				'</svg>';
			layer.appendChild(frostEl);
		}

		document.body.appendChild(layer);

		var toggleBtn = null;
		if (CONFIG.showHideButton) {
			toggleBtn = document.createElement('button');
			toggleBtn.type = 'button';
			toggleBtn.className = 'festive-snow-toggle';
			toggleBtn.setAttribute('aria-label', 'Hide snow');
			toggleBtn.innerHTML =
				'<span>Hide snow</span>' +
				'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
				'<line x1="18" y1="6" x2="6" y2="18"></line>' +
				'<line x1="6" y1="6" x2="18" y2="18"></line>' +
				'</svg>';
			document.body.appendChild(toggleBtn);
		}

		var ctx = canvas.getContext('2d');
		if (!ctx) {
			return;
		}

		function getTargetContainer() {
			if (CONFIG.containerSelector) {
				var customEl = document.querySelector(CONFIG.containerSelector);
				if (customEl) {
					return customEl;
				}
			}
			var appEl = document.getElementById('captain-live-chat-app');
			if (appEl) {
				return appEl;
			}
			if (document.body.classList.contains('wp-admin')) {
				return document.getElementById('wpcontent') || document.getElementById('wpbody');
			}
			return null;
		}

		function getLayerBounds() {
			var vw = window.innerWidth;
			var vh = window.innerHeight;
			var adminBar = document.getElementById('wpadminbar');
			var adminBarBottom = adminBar ? Math.max(0, adminBar.getBoundingClientRect().bottom) : 0;
			var target = getTargetContainer();

			if (!target) {
				return {
					left: 0,
					top: adminBarBottom,
					width: vw,
					height: Math.max(0, vh - adminBarBottom)
				};
			}

			var rect = target.getBoundingClientRect();
			var left = Math.max(0, Math.round(rect.left));
			var top = Math.max(Math.round(adminBarBottom), Math.round(rect.top));
			var right = Math.min(vw, Math.round(rect.right));
			var width = Math.max(0, right - left);
			var height = Math.max(0, vh - top);

			return {
				left: left,
				top: top,
				width: width,
				height: height
			};
		}

		var width = window.innerWidth;
		var height = window.innerHeight;
		var particles = [];
		var rafId = null;
		var destroyed = false;
		var resizeObserver = null;
		var observedEl = null;

		var LIGHT_COLORS = [
			'rgba(96, 165, 250, ',
			'rgba(125, 190, 252, ',
			'rgba(59, 130, 246, ',
			'rgba(147, 197, 253, '
		];

		var DARK_COLORS = [
			'rgba(191, 227, 255, ',
			'rgba(224, 242, 254, ',
			'rgba(147, 197, 253, ',
			'rgba(186, 230, 253, '
		];

		function resize() {
			var dpr = Math.min(window.devicePixelRatio || 1, 2);
			var bounds = getLayerBounds();
			var nextWidth = bounds.width;
			var nextHeight = bounds.height;

			layer.style.left = bounds.left + 'px';
			layer.style.top = bounds.top + 'px';
			layer.style.width = nextWidth + 'px';
			layer.style.height = nextHeight + 'px';

			if (nextWidth !== width || nextHeight !== height || canvas.width !== Math.floor(nextWidth * dpr) || canvas.height !== Math.floor(nextHeight * dpr)) {
				width = nextWidth;
				height = nextHeight;
				canvas.width = Math.floor(width * dpr);
				canvas.height = Math.floor(height * dpr);
				canvas.style.width = width + 'px';
				canvas.style.height = height + 'px';
				ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
			}
		}

		function observeContainer() {
			if (typeof window.ResizeObserver !== 'function') {
				return;
			}
			var target = getTargetContainer();
			if (target && target !== observedEl) {
				if (resizeObserver) {
					resizeObserver.disconnect();
				}
				observedEl = target;
				resizeObserver = new window.ResizeObserver(function () {
					resize();
				});
				resizeObserver.observe(target);
			}
		}

		function seedParticles() {
			particles = [];
			for (var i = 0; i < CONFIG.particleCount; i++) {
				particles.push(createParticle(width, height, false));
			}
		}

		function renderFrame() {
			if (destroyed) {
				return;
			}
			if (document.hidden) {
				rafId = null;
				return;
			}

			// Re-check date expiry or edit route dynamically.
			if (!isWithinActiveDateRange() || isEditPageRoute()) {
				destroy(false);
				return;
			}

			ctx.clearRect(0, 0, width, height);
			var palette = isDarkSurface() ? DARK_COLORS : LIGHT_COLORS;

			for (var i = 0; i < particles.length; i++) {
				var p = particles[i];
				p.driftPhase += p.driftSpeed;
				p.x += Math.sin(p.driftPhase) * p.driftAmplitude;
				p.y += p.speedY;

				if (p.y > height + 10) {
					particles[i] = createParticle(width, height, true);
					continue;
				}
				if (p.x > width + 10) {
					p.x = -8;
				} else if (p.x < -10) {
					p.x = width + 8;
				}

				ctx.beginPath();
				ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
				ctx.fillStyle = palette[p.tintIndex] + p.opacity.toFixed(2) + ')';
				ctx.fill();
			}

			rafId = window.requestAnimationFrame(renderFrame);
		}

		function onVisibilityChange() {
			if (!document.hidden && !destroyed && rafId === null) {
				rafId = window.requestAnimationFrame(renderFrame);
			}
		}

		function destroy(savePreference) {
			if (destroyed) {
				return;
			}
			destroyed = true;
			activeDestroyFn = null;
			if (rafId !== null) {
				window.cancelAnimationFrame(rafId);
				rafId = null;
			}
			window.removeEventListener('resize', resize);
			window.removeEventListener('scroll', resize);
			document.removeEventListener('visibilitychange', onVisibilityChange);
			if (resizeObserver) {
				resizeObserver.disconnect();
				resizeObserver = null;
			}
			try {
				ctx.clearRect(0, 0, canvas.width, canvas.height);
			} catch (e) {
				// Ignore canvas clear errors.
			}
			layer.style.display = 'none';
			if (layer.parentNode) {
				layer.parentNode.removeChild(layer);
			}
			if (toggleBtn && toggleBtn.parentNode) {
				toggleBtn.parentNode.removeChild(toggleBtn);
			}
			if (styleEl && styleEl.parentNode) {
				styleEl.parentNode.removeChild(styleEl);
			}
			var leftovers = document.querySelectorAll('.festive-snow-layer, .festive-snow-toggle');
			for (var j = 0; j < leftovers.length; j++) {
				if (leftovers[j].parentNode) {
					leftovers[j].parentNode.removeChild(leftovers[j]);
				}
			}
			if (savePreference) {
				markDismissed();
			}
		}

		activeDestroyFn = destroy;

		if (toggleBtn) {
			toggleBtn.addEventListener('click', function (event) {
				event.preventDefault();
				event.stopPropagation();
				destroy(true);
			});
		}

		resize();
		observeContainer();
		seedParticles();
		window.addEventListener('resize', resize, { passive: true });
		window.addEventListener('scroll', resize, { passive: true });
		document.addEventListener('visibilitychange', onVisibilityChange);
		rafId = window.requestAnimationFrame(renderFrame);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', startSnow);
	} else {
		startSnow();
	}
})();
