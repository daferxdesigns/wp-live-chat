/**
 * Front-end chat widget.
 *
 * Polls the AJAX endpoints for new messages and posts visitor replies.
 * All rendering uses textContent, so message bodies are never parsed as HTML.
 */
(function () {
	'use strict';

	// WordPress prints footer scripts at wp_footer:20 and the widget markup at
	// wp_footer:100, so this file can run before the widget exists. Bind later.
	function init() {

		var root = document.getElementById('wplc-root');
		var config = window.WPLC_WIDGET || {};

		/*
		 * Fall back to the data attributes printed on the widget root. Caching and
		 * optimisation plugins sometimes drop the inline WPLC_WIDGET data while
		 * still loading this file, which used to leave the launcher dead.
		 */
		if (root) {
			if (!config.ajaxUrl) {
				config.ajaxUrl = root.getAttribute('data-ajax-url') || '';
			}

			if (!config.nonce) {
				config.nonce = root.getAttribute('data-nonce') || '';
			}

			if (!config.pollEvery) {
				config.pollEvery = parseInt(root.getAttribute('data-poll'), 10) || 0;
			}

			if (config.collectEmail === undefined) {
				config.collectEmail = '1' === root.getAttribute('data-email');
			}

			if (config.state === undefined) {
				config.state = root.getAttribute('data-state') || 'away';
			}

			if (config.ratingEnabled === undefined) {
				config.ratingEnabled = '1' === root.getAttribute('data-rating');
			}

			if (config.contactForm === undefined) {
				// Missing attribute means the pre-chat form is on (older markup).
				config.contactForm = '0' !== root.getAttribute('data-contact');
			}

			if (!config.require) {
				config.require = {
					name: '1' === root.getAttribute('data-require-name'),
					last: '1' === root.getAttribute('data-require-last'),
					email: '1' === root.getAttribute('data-require-email'),
					phone: '1' === root.getAttribute('data-require-phone')
				};
			}
		}

		if (!config.ajaxUrl) {
			return;
		}

		var panel = document.getElementById('wplc-panel');
		var launcher = document.getElementById('wplc-launcher');
		var closeBtn = document.getElementById('wplc-close');
		var messagesEl = document.getElementById('wplc-messages');
		var form = document.getElementById('wplc-form');
		var input = document.getElementById('wplc-input');
		var sendBtn = document.getElementById('wplc-send');
		var contactForm = document.getElementById('wplc-contact');
		var contactName = document.getElementById('wplc-contact-name');
		var contactLast = document.getElementById('wplc-contact-last');
		var contactEmail = document.getElementById('wplc-contact-email');
		var contactPhone = document.getElementById('wplc-contact-phone');
		var contactError = document.getElementById('wplc-contact-error');
		var contactStart = document.getElementById('wplc-start');
		var errorEl = document.getElementById('wplc-error');
 		var closedEl = document.getElementById('wplc-closed');
		var newChatBtn = document.getElementById('wplc-new-chat');
		var badgeEl = document.getElementById('wplc-badge');
		var presenceEl = document.getElementById('wplc-presence');
		var presenceText = presenceEl ? presenceEl.querySelector('.wplc-presence-text') : null;
		var noticeEl = document.getElementById('wplc-notice');
		var typingEl = document.getElementById('wplc-typing');
		var ratingEl = document.getElementById('wplc-rating');
		var ratingThanks = document.getElementById('wplc-rating-thanks');
		var stars = ratingEl ? ratingEl.querySelectorAll('.wplc-star') : [];

		if (!root || !panel || !launcher || !messagesEl || !form || !input) {
			return;
		}

		var i18n = config.i18n || {};
		var tokenKey = 'wplc_token';
		var openKey = 'wplc_open';
		var token = readToken();
		var lastId = 0;
		var open = false;
		var badge = 0;
		var busy = false;
		var ready = false;
		var timer = null;
		var typingHide = null;
		var typingSent = 0;
		var interval = Math.max(2000, parseInt(config.pollEvery, 10) || 5000);
		var ratingOn = config.ratingEnabled !== false;
		var required = config.require || {};

		function store(key, value) {
			try {
				window.sessionStorage.setItem(key, value);
			} catch (e) {}
		}

		function readToken() {
			try {
				var stored = window.localStorage.getItem(tokenKey);
				if (stored) {
					return stored;
				}
			} catch (e) {}

			try {
				var match = document.cookie.match(/(?:^|;\s*)wplc_token=([a-f0-9]{32})/);
				if (match) {
					return match[1];
				}
			} catch (e) {}

			return '';
		}

		function saveToken(value) {
			token = value;

			try {
				window.localStorage.setItem(tokenKey, value);
			} catch (e) {}

			try {
				document.cookie = tokenKey + '=' + value + ';path=/;max-age=' + (60 * 60 * 24 * 180) + ';SameSite=Lax';
			} catch (e) {}
		}

		function request(action, data, done, fail) {
			var body = new URLSearchParams();
			body.append('action', action);
			body.append('nonce', config.nonce);

			Object.keys(data || {}).forEach(function (key) {
				var value = data[key];
				if (value !== undefined && value !== null) {
					body.append(key, value);
				}
			});

			window.fetch(config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			}).then(function (response) {
				return response.json();
			}).then(function (json) {
				if (json && json.success) {
					done(json.data || {});
				} else {
					fail((json && json.data) || {});
				}
			}).catch(function () {
				fail({});
			});
		}

		function formatTime(stamp) {
			if (!stamp) {
				return '';
			}

			var date = new Date(stamp * 1000);

			try {
				return date.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
			} catch (e) {
				return date.getHours() + ':' + ('0' + date.getMinutes()).slice(-2);
			}
		}

		function scrollToBottom(force) {
			var gap = messagesEl.scrollHeight - messagesEl.scrollTop - messagesEl.clientHeight;

			if (force || gap < 90) {
				messagesEl.scrollTop = messagesEl.scrollHeight;
			}
		}

		function renderBadge() {
			if (!badgeEl) {
				return;
			}

			if (badge > 0) {
				badgeEl.hidden = false;
				badgeEl.textContent = badge > 9 ? '9+' : String(badge);
			} else {
				badgeEl.hidden = true;
			}
		}

		function setOpen(next) {
			open = next;

			root.classList.toggle('wplc--open', open);
			launcher.setAttribute('aria-expanded', open ? 'true' : 'false');
			store(openKey, open ? '1' : '0');

			if (open) {
				badge = 0;
				renderBadge();
				scrollToBottom(true);
				window.setTimeout(function () {
					if (input.disabled) {
						return;
					}
					input.focus();
				}, 120);
				poll();
			} else {
				launcher.focus();
			}
		}

		function clearToken() {
			token = '';

			try {
				window.localStorage.removeItem(tokenKey);
			} catch (e) {}

			try {
				document.cookie = tokenKey + '=;path=/;max-age=0';
			} catch (e) {}
		}

		function showContact(show) {
			if (contactForm) {
				contactForm.hidden = !show;
			}

			messagesEl.hidden = show;

			if (show) {
				form.hidden = true;
				showTyping(false);
				showRating(false);
			}
		}

		function showContactError(message) {
			if (!contactError) {
				// No pre-chat form: surface the problem above the composer instead.
				showError(message);
				return;
			}

			contactError.textContent = message;
			contactError.hidden = false;
		}

		function startChat() {
			if (busy) {
				return;
			}

			var first = contactName ? contactName.value.trim() : '';
			var last = contactLast ? contactLast.value.trim() : '';
			var email = contactEmail ? contactEmail.value.trim() : '';
			var phone = contactPhone ? contactPhone.value.trim() : '';
			var digits = phone.replace(/[^0-9]/g, '');
			var emailValid = email.indexOf('@') > 0 && email.indexOf('.') > 0 && email.length >= 5;
			var phoneValid = digits.length >= 7 && digits.length <= 15;

			if (config.contactForm) {
				// Required fields are chosen in Live Chat → Settings → Pre-chat form.
				if (required.name && !first) {
					showContactError(i18n.nameRequired || 'Enter your first name.');
					if (contactName) {
						contactName.focus();
					}
					return;
				}

				if (required.last && !last) {
					showContactError(i18n.lastRequired || 'Enter your last name.');
					if (contactLast) {
						contactLast.focus();
					}
					return;
				}

				if (email && !emailValid) {
					showContactError(i18n.emailInvalid || 'Enter a valid email address.');
					if (contactEmail) {
						contactEmail.focus();
					}
					return;
				}

				if (required.email && !emailValid) {
					showContactError(i18n.emailRequired || 'Enter your email address.');
					if (contactEmail) {
						contactEmail.focus();
					}
					return;
				}

				if (phone && !phoneValid) {
					showContactError(i18n.phoneInvalid || 'Enter a valid contact number.');
					if (contactPhone) {
						contactPhone.focus();
					}
					return;
				}

				if (required.phone && !phoneValid) {
					showContactError(i18n.phoneRequired || 'Enter your contact number.');
					if (contactPhone) {
						contactPhone.focus();
					}
					return;
				}
			}

			busy = true;
			if (contactStart) {
				contactStart.disabled = true;
			}
			if (contactError) {
				contactError.hidden = true;
			}

			request('wplc_start', {
				name: first,
				last_name: last,
				email: email,
				phone: phone,
				page: window.location.href
			}, function (data) {
				busy = false;
				if (contactStart) {
					contactStart.disabled = false;
				}

				if (!data || !data.token) {
					showContactError(i18n.error || 'Error');
					return;
				}

				messagesEl.textContent = '';
				lastId = 0;
				saveToken(data.token);
				showContact(false);
				form.hidden = false;

				applyStatus(data);

				(data.messages || []).forEach(handleMessage);
				ready = true;
				hideError();
				input.focus();
			}, function (error) {
				busy = false;
				if (contactStart) {
					contactStart.disabled = false;
				}
				showContactError((error && error.message) || i18n.error || 'Error');
			});
		}

		function showError(message) {
			if (!errorEl) {
				return;
			}

			errorEl.textContent = message;
			errorEl.hidden = false;
		}

		function hideError() {
			if (errorEl) {
				errorEl.hidden = true;
			}
		}

 		function setClosed(isClosed) {
			if (closedEl) {
				closedEl.hidden = !isClosed;
			}

			if (newChatBtn) {
				newChatBtn.hidden = !isClosed;
			}

			input.disabled = isClosed;
			if (sendBtn) {
				sendBtn.disabled = isClosed;
			}

			if (isClosed) {
				showTyping(false);
			}
		}

		function setState(state, notice) {
			var online = 'online' === state;

			if (presenceEl) {
				presenceEl.classList.toggle('is-online', online);
				presenceEl.classList.toggle('is-offline', !online);
			}

			if (presenceText) {
				presenceText.textContent = online
					? (i18n.online || 'Online now')
					: ('closed' === state ? (i18n.closedStatus || 'Closed') : (i18n.away || 'Away'));
			}

			if (!noticeEl) {
				return;
			}

			var text = (notice === undefined || notice === null) ? noticeEl.textContent : String(notice);

			noticeEl.textContent = text;
			noticeEl.hidden = online || !text;
		}

		function showTyping(on) {
			if (!typingEl) {
				return;
			}

			window.clearTimeout(typingHide);
			typingEl.hidden = !on;

			if (on) {
				typingHide = window.setTimeout(function () {
					typingEl.hidden = true;
				}, 7000);
				scrollToBottom(false);
			}
		}

		function paintStars(value) {
			Array.prototype.forEach.call(stars, function (star) {
				star.classList.toggle('is-on', parseInt(star.getAttribute('data-value'), 10) <= value);
			});
		}

		function showRating(show) {
			if (ratingEl) {
				ratingEl.hidden = !show;
			}
		}

		function applyRating(rating, isClosed) {
			if (!ratingOn || !ratingEl) {
				return;
			}

			var value = parseInt(rating, 10) || 0;

			paintStars(value);

			if (ratingThanks) {
				ratingThanks.hidden = value < 1;
			}

			showRating(isClosed || value > 0);
		}

		function applyStatus(data) {
			setClosed('closed' === data.status);

			setState(
				data.online ? 'online' : (data.hours_open === false ? 'closed' : 'away'),
				data.notice || ''
			);

			applyRating(data.rating, 'closed' === data.status);
		}

		function rate(value) {
			if (!token || busy) {
				return;
			}

			busy = true;

			request('wplc_rate', { token: token, rating: value }, function (data) {
				busy = false;
				paintStars(parseInt(data.rating, 10) || value);

				if (ratingThanks) {
					ratingThanks.hidden = false;
				}
			}, function (error) {
				busy = false;

				if (ratingThanks) {
					ratingThanks.textContent = (error && error.message) || i18n.rateError || 'Error';
					ratingThanks.hidden = false;
				}

				paintStars(0);
			});
		}

		function notifyTyping() {
			if (!token) {
				return;
			}

			var now = Date.now();

			if (now - typingSent < 3500) {
				return;
			}

			typingSent = now;
			request('wplc_typing', { token: token }, function () {}, function () {});
		}

		function appendMessage(message) {
			var row = document.createElement('div');
			row.className = 'wplc-msg ' + (message.sender === 'visitor' ? 'wplc-msg--out' : 'wplc-msg--in');

			var bubble = document.createElement('div');
			bubble.className = 'wplc-bubble';
			bubble.textContent = message.body;

			var time = document.createElement('span');
			time.className = 'wplc-time';
			time.textContent = formatTime(message.time);

			row.appendChild(bubble);
			row.appendChild(time);
			messagesEl.appendChild(row);

			scrollToBottom(false);
		}

		function handleMessage(message) {
			if (!message || typeof message.id !== 'number' || message.id <= lastId) {
				return;
			}

			lastId = message.id;

			if (message.sender !== 'visitor') {
				showTyping(false);
			}

			appendMessage(message);

			if (ready && !open && message.sender !== 'visitor') {
				badge += 1;
				renderBadge();
			}
		}

		function poll() {
			// A conversation only exists once the visitor shared their details.
			if (!token) {
				if (config.contactForm) {
					showContact(true);
				} else if (!busy) {
					startChat();
				}
				return;
			}

			request('wplc_poll', { token: token, after: lastId, page: window.location.href }, function (data) {
				if (!data) {
					return;
				}

				if (data.token && data.token !== token) {
					if (token) {
						messagesEl.textContent = '';
						lastId = 0;
					}
					saveToken(data.token);
				}

				applyStatus(data);
				showTyping(!!data.typing && 'closed' !== data.status);

				(data.messages || []).forEach(handleMessage);
				ready = true;
			}, function (error) {
				// A stale token (conversation removed) sends the visitor back to the form.
				if (error && 'need_contact' === error.code) {
					clearToken();
					showContact(true);
				}
			});
		}

		function schedule() {
			window.clearTimeout(timer);
			timer = window.setTimeout(function () {
				if (!document.hidden && token) {
					poll();
				}
				schedule();
			}, interval);
		}

		function autosize() {
			input.style.height = 'auto';
			input.style.height = Math.min(input.scrollHeight, 120) + 'px';
		}

		function send() {
			if (busy) {
				return;
			}

			var text = input.value.trim();

			if (!text) {
				return;
			}

			hideError();
			busy = true;

			if (sendBtn) {
				sendBtn.disabled = true;
			}

			request('wplc_send', {
				token: token,
				message: text
			}, function (data) {
				busy = false;
				if (sendBtn) {
					sendBtn.disabled = false;
				}

				input.value = '';
				autosize();

				if (data && data.message) {
					handleMessage(data.message);
				}

				input.focus();
			}, function (error) {
				busy = false;
				if (sendBtn) {
					sendBtn.disabled = false;
				}

				showError((error && error.message) || i18n.error || 'Error');
				input.focus();
			});
		}

		// Force the hover colours over any theme styles.
		var launcherHoverBg = launcher.getAttribute('data-hover-bg') || '';
		var launcherHoverInk = launcher.getAttribute('data-hover-ink') || '';
		var launcherHoverCustom = '1' === launcher.getAttribute('data-hover-custom');

		function applyLauncherHover() {
			if (launcherHoverBg) {
				launcher.style.setProperty('background', launcherHoverBg, 'important');
			}
			if (launcherHoverInk) {
				launcher.style.setProperty('color', launcherHoverInk, 'important');
			}
			if (!launcherHoverCustom) {
				launcher.style.setProperty('filter', 'brightness(0.88)', 'important');
			}
		}

		function clearLauncherHover() {
			launcher.style.removeProperty('background');
			launcher.style.removeProperty('color');
			launcher.style.removeProperty('filter');
		}

		launcher.addEventListener('mouseenter', function () {
			applyLauncherHover();
		});

		launcher.addEventListener('mouseleave', function () {
			clearLauncherHover();
		});

		if (closeBtn) {
			closeBtn.addEventListener('mouseenter', function () {
				closeBtn.style.setProperty('background', 'rgba(255, 255, 255, 0.16)', 'important');
			});
			closeBtn.addEventListener('mouseleave', function () {
				closeBtn.style.removeProperty('background');
			});
		}

		launcher.addEventListener('click', function () {
			setOpen(!open);
		});

		if (closeBtn) {
			closeBtn.addEventListener('click', function () {
				setOpen(false);
			});
		}

		if (newChatBtn) {
			newChatBtn.addEventListener('click', function () {
				clearToken();
				messagesEl.textContent = '';
				lastId = 0;

				// Reset every piece of state that belonged to the old conversation.
				badge = 0;
				renderBadge();
				showTyping(false);
				ready = false;
				busy = false;
				typingSent = 0;
				window.clearTimeout(timer);
				timer = null;
				if (sendBtn) {
					sendBtn.disabled = false;
				}
				if (input) {
					input.disabled = false;
				}

				showContact(!!config.contactForm);
				if (!config.contactForm) {
					form.hidden = false;
					startChat();
				} else {
					form.hidden = true;
				}
				setClosed(false);
				showRating(false);
				if (ratingThanks) {
					ratingThanks.hidden = true;
				}
				paintStars(0);
				input.value = '';
				autosize();

				// Start polling again for the fresh conversation.
				schedule();
			});
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			send();
		});

		if (contactForm) {
			contactForm.addEventListener('submit', function (event) {
				event.preventDefault();
				startChat();
			});
		}

		Array.prototype.forEach.call(stars, function (star) {
			star.addEventListener('click', function () {
				rate(parseInt(star.getAttribute('data-value'), 10) || 0);
			});
		});

		input.addEventListener('input', function () {
			autosize();

			if (input.value.trim()) {
				notifyTyping();
			}
		});

		input.addEventListener('keydown', function (event) {
			if ('Enter' === event.key && !event.shiftKey && !event.isComposing) {
				event.preventDefault();
				send();
			}
		});

		document.addEventListener('keydown', function (event) {
			if ('Escape' === event.key && open) {
				setOpen(false);
			}
		});

		setState(config.state, noticeEl ? noticeEl.textContent : '');

		if (token) {
			showContact(false);
			form.hidden = false;
			poll();
		} else if (config.contactForm) {
			showContact(true);
		} else {
			// No pre-chat form: start the conversation as a guest straight away.
			showContact(false);
			form.hidden = false;
			startChat();
		}

		schedule();

		var wasOpen = false;
		try {
			wasOpen = '1' === window.sessionStorage.getItem(openKey);
		} catch (e) {}

		if (wasOpen) {
			setOpen(true);
		}
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
