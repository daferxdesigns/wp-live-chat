/**
 * Leads screen: inline lead-stage editing and the details drawer.
 */
(function () {
	'use strict';

	var config = window.WPLC_LEADS;

	if (!config || !config.ajaxUrl) {
		return;
	}

	var selects = document.querySelectorAll('.wplc-lead-select');
	var i18n = config.i18n || {};
	var drawer = document.getElementById('wplc-lead-drawer');
	var overlay = document.getElementById('wplc-lead-overlay');
	var closeBtn = document.getElementById('wplc-lead-drawer-close');
	var titleEl = document.getElementById('wplc-lead-drawer-title');
	var copyBtn = document.getElementById('wplc-lead-copy-email');
	var currentEmail = '';

	function request(action, data, done, fail) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', config.nonce);

		Object.keys(data || {}).forEach(function (key) {
			body.append(key, data[key]);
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

	Array.prototype.forEach.call(selects, function (select) {
		var previous = select.value;

		select.addEventListener('change', function () {
			var next = select.value;

			select.disabled = true;

			request('wplc_admin_lead', { id: select.getAttribute('data-id'), status: next }, function () {
				select.disabled = false;
				select.classList.add('is-saved');
				select.className = select.className.replace(/wplc-stage--[a-z]+/g, '').trim() + ' wplc-stage--' + next;

				window.setTimeout(function () {
					select.classList.remove('is-saved');
				}, 1200);

				previous = next;
			}, function (error) {
				select.disabled = false;
				select.value = previous;
				window.alert((error && error.message) || i18n.error || 'Error');
			});
		});
	});

	function text(value) {
		return value && value !== '' ? value : '—';
	}

	function setField(name, value) {
		var el = drawer ? drawer.querySelector('[data-field="' + name + '"]') : null;

		if (!el) {
			return;
		}

		el.textContent = '';

		if (el.tagName === 'A' && el.getAttribute('data-field') === 'page' && value) {
			el.href = value;
			el.target = '_blank';
			el.rel = 'noopener noreferrer';
			el.textContent = value;
			return;
		}

		el.textContent = value;
	}

	function openDrawer(button) {
		if (!drawer || !overlay) {
			return;
		}

		var email = button.getAttribute('data-email') || '';
		var phone = button.getAttribute('data-phone') || '';
		var page = button.getAttribute('data-page') || '';
		var rating = parseInt(button.getAttribute('data-rating'), 10) || 0;
		var status = button.getAttribute('data-status') || '';

		currentEmail = email;
		titleEl.textContent = button.getAttribute('data-name') || '';

		setField('email', text(email));
		setField('phone', text(phone));
		setField('stage', text(button.getAttribute('data-stage')));
		setField('status', status === 'open' ? (i18n.open || 'Open') : (i18n.closed || 'Closed'));
		setField('messages', text(button.getAttribute('data-messages')));
		setField('rating', rating > 0 ? rating + ' / 5' : (i18n.noRating || 'No rating'));
		setField('created', text(button.getAttribute('data-created')));
		setField('page', page);

		var chat = drawer.querySelector('[data-field="chat"]');
		if (chat) {
			chat.href = button.getAttribute('data-chat') || '#';
		}

		if (copyBtn) {
			copyBtn.hidden = !email;
		}

		overlay.hidden = false;
		drawer.classList.add('is-open');
		drawer.setAttribute('aria-hidden', 'false');
	}

	function closeDrawer() {
		if (!drawer || !overlay) {
			return;
		}

		drawer.classList.remove('is-open');
		drawer.setAttribute('aria-hidden', 'true');
		overlay.hidden = true;
	}

	Array.prototype.forEach.call(document.querySelectorAll('.wplc-lead-details'), function (button) {
		button.addEventListener('click', function () {
			openDrawer(button);
		});
	});

	if (closeBtn) {
		closeBtn.addEventListener('click', closeDrawer);
	}

	if (overlay) {
		overlay.addEventListener('click', closeDrawer);
	}

	document.addEventListener('keydown', function (event) {
		if ('Escape' === event.key) {
			closeDrawer();
		}
	});

	if (copyBtn) {
		copyBtn.addEventListener('click', function () {
			if (!currentEmail) {
				return;
			}

			var done = function () {
				var original = copyBtn.textContent;
				copyBtn.textContent = i18n.copied || 'Copied';
				window.setTimeout(function () {
					copyBtn.textContent = original;
				}, 1400);
			};

			try {
				window.navigator.clipboard.writeText(currentEmail).then(done);
			} catch (e) {
				window.prompt(i18n.copy || 'Copy email', currentEmail);
			}
		});
	}
})();
