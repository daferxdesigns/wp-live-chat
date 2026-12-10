/**
 * Leads screen: inline lead-stage editing.
 */
(function () {
	'use strict';

	var config = window.WPLC_LEADS;

	if (!config || !config.ajaxUrl) {
		return;
	}

	var selects = document.querySelectorAll('.wplc-lead-select');
	var i18n = config.i18n || {};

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
})();
