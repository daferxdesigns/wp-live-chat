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
		var contactEmail = document.getElementById('wplc-contact-email');
		var contactPhone = document.getElementById('wplc-contact-phone');
		var contactError = document.getElementById('wplc-contact-error');
		var contactStart = document.getElementById('wplc-start');
		var errorEl = document.getElementById('wplc-error');
		var closedEl = document.getElementById('wplc-closed');
		var badgeEl = document.getElementById('wplc-badge');
		var presenceEl = document.getElementById('wplc-presence');
		var presenceText = presenceEl ? presenceEl.querySelector('.wplc-presence-text') : null;
		var awayEl = document.getElementById('wplc-away');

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
		var interval = Math.max(2000, parseInt(config.pollEvery, 10) || 5000);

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

			var match = document.cookie.match(/(?:^|;\s*)wplc_token=([a-f0-9]{32})/);
			return match ? match[1] : '';
		}

		function saveToken(value) {
			token = value;

			try {
				window.localStorage.setItem(tokenKey, value);
			} catch (e) {}

			document.cookie = tokenKey + '=' + value + ';path=/;max-age=' + (60 * 60 * 24 * 180) + ';SameSite=Lax';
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

			document.cookie = tokenKey + '=;path=/;max-age=0';
		}

		function showContact(show) {
			if (contactForm) {
				contactForm.hidden = !show;
			}

			messagesEl.hidden = show;
			form.hidden = show;
		}

		function showContactError(message) {
			if (!contactError) {
				return;
			}

			contactError.textContent = message;
			contactError.hidden = false;
		}

		function startChat() {
			if (busy) {
				return;
			}

			var email = contactEmail ? contactEmail.value.trim() : '';
			var phone = contactPhone ? contactPhone.value.trim() : '';
			var digits = phone.replace(/[^0-9]/g, '');

			if (email.indexOf('@') < 1 || email.indexOf('.') < 0 || email.length < 5) {
				showContactError(i18n.emailRequired || 'Enter your email address.');
				if (contactEmail) {
					contactEmail.focus();
				}
				return;
			}

			if (digits.length < 7 || digits.length > 15) {
				showContactError(i18n.phoneRequired || 'Enter your contact number.');
				if (contactPhone) {
					contactPhone.focus();
				}
				return;
			}

			busy = true;
			if (contactStart) {
				contactStart.disabled = true;
			}
			if (contactError) {
				contactError.hidden = true;
			}

			request('wplc_start', {
				name: contactName ? contactName.value.trim() : '',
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
				setClosed('closed' === data.status);

				if ('boolean' === typeof data.online) {
					setPresence(data.online);
				}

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

			input.disabled = isClosed;
			if (sendBtn) {
				sendBtn.disabled = isClosed;
			}
		}

		function setPresence(online) {
			if (presenceEl) {
				presenceEl.classList.toggle('is-online', online);
				presenceEl.classList.toggle('is-offline', !online);
			}

			if (presenceText) {
				presenceText.textContent = online ? (i18n.online || 'Online now') : (i18n.away || 'Away');
			}

			if (awayEl) {
				awayEl.hidden = online;
			}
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
			appendMessage(message);

			if (ready && !open && message.sender !== 'visitor') {
				badge += 1;
				renderBadge();
			}
		}

		function poll() {
			// A conversation only exists once the visitor shared their details.
			if (!token) {
				showContact(true);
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

				setClosed('closed' === data.status);

				if ('boolean' === typeof data.online) {
					setPresence(data.online);
				}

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

		launcher.addEventListener('click', function () {
			setOpen(!open);
		});

		if (closeBtn) {
			closeBtn.addEventListener('click', function () {
				setOpen(false);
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

		input.addEventListener('input', autosize);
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

		if (token) {
			showContact(false);
			poll();
		} else {
			showContact(true);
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
