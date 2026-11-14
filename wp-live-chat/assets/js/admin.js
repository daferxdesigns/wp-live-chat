/**
 * Agent dashboard: conversation list, live thread polling and replies.
 */
(function () {
	'use strict';

	var config = window.WPLC_ADMIN;

	if (!config || !config.ajaxUrl) {
		return;
	}

	var listEl = document.getElementById('wplc-thread-list');
	var emptyEl = document.getElementById('wplc-thread-empty');
	var chatEmpty = document.getElementById('wplc-chat-empty');
	var chatBody = document.getElementById('wplc-chat-body');
	var nameEl = document.getElementById('wplc-chat-name');
	var metaEl = document.getElementById('wplc-chat-meta');
	var messagesEl = document.getElementById('wplc-messages');
	var statusBtn = document.getElementById('wplc-toggle-status');
	var form = document.getElementById('wplc-reply');
	var input = document.getElementById('wplc-reply-input');
	var sendBtn = document.getElementById('wplc-send-reply');
	var searchEl = document.getElementById('wplc-search');
	var statusEl = document.getElementById('wplc-agent-status');
	var statusText = document.getElementById('wplc-agent-status-text');
	var filters = document.querySelectorAll('.wplc-filter');
	var soundBtn = document.getElementById('wplc-sound');
	var leadSelect = document.getElementById('wplc-lead-stage');
	var ratingEl = document.getElementById('wplc-chat-rating');
	var typingEl = document.getElementById('wplc-visitor-typing');
	var quickEl = document.getElementById('wplc-quick');

	if (!listEl || !messagesEl) {
		return;
	}

	var i18n = config.i18n || {};
	var currentId = 0;
	var currentStatus = '';
	var lastId = 0;
	var filter = 'all';
	var search = '';
	var busy = false;
	var loading = false;
	var searchTimer = null;
	var listTimer = null;
	var unreadTotal = 0;
	var typingSent = 0;
	var audioCtx = null;
	var baseTitle = document.title;
	var soundOn = config.sound === undefined ? true : !!parseInt(config.sound, 10);

	try {
		var storedSound = window.sessionStorage.getItem('wplc_sound');
		if (storedSound !== null) {
			soundOn = '1' === storedSound;
		}
	} catch (e) {}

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
			return date.toLocaleString(undefined, {
				day: '2-digit',
				month: '2-digit',
				hour: '2-digit',
				minute: '2-digit'
			});
		} catch (e) {
			return date.toLocaleString();
		}
	}

	function shortUrl(url) {
		try {
			var parsed = new URL(url);
			return parsed.hostname + parsed.pathname;
		} catch (e) {
			return url;
		}
	}

	function stars(value) {
		var rating = parseInt(value, 10) || 0;
		var on = '';
		var off = '';
		var index = 0;

		for (index = 0; index < rating; index++) {
			on += '★';
		}

		for (index = rating; index < 5; index++) {
			off += '☆';
		}

		return on + off;
	}

	function beep() {
		if (!soundOn) {
			return;
		}

		try {
			var AudioCtx = window.AudioContext || window.webkitAudioContext;

			if (!AudioCtx) {
				return;
			}

			if (!audioCtx) {
				audioCtx = new AudioCtx();
			}

			var osc = audioCtx.createOscillator();
			var gain = audioCtx.createGain();

			osc.type = 'sine';
			osc.frequency.value = 880;
			gain.gain.value = 0.06;
			osc.connect(gain);
			gain.connect(audioCtx.destination);
			osc.start();
			osc.stop(audioCtx.currentTime + 0.14);
		} catch (e) {}
	}

	function applyTitle(unread) {
		document.title = unread > 0 ? '(' + unread + ') ' + baseTitle : baseTitle;
	}

	function renderThreads(threads) {
		var scroll = listEl.scrollTop;
		listEl.textContent = '';

		if (!threads.length) {
			if (emptyEl) {
				emptyEl.hidden = false;
				emptyEl.textContent = i18n.empty || '';
			}
			return;
		}

		if (emptyEl) {
			emptyEl.hidden = true;
		}

		threads.forEach(function (thread) {
			var row = document.createElement('button');
			row.type = 'button';
			row.className = 'wplc-thread' + (thread.id === currentId ? ' is-active' : '');
			row.dataset.id = String(thread.id);

			var top = document.createElement('div');
			top.className = 'wplc-thread-top';

			var name = document.createElement('span');
			name.className = 'wplc-thread-name';
			name.textContent = thread.name;

			var time = document.createElement('span');
			time.className = 'wplc-thread-time';
			time.textContent = formatTime(thread.time);

			top.appendChild(name);
			top.appendChild(time);

			var preview = document.createElement('p');
			preview.className = 'wplc-thread-preview';
			preview.textContent = thread.preview || '';

			row.appendChild(top);
			row.appendChild(preview);

			var contact = thread.phone || thread.email || '';
			if (contact) {
				var contactEl = document.createElement('span');
				contactEl.className = 'wplc-thread-contact';
				contactEl.textContent = contact;
				row.appendChild(contactEl);
			}

			if ('closed' === thread.status) {
				var tag = document.createElement('span');
				tag.className = 'wplc-closed-tag';
				tag.textContent = i18n.closed || 'Closed';
				row.appendChild(tag);
			}

			if (thread.unread > 0) {
				var badge = document.createElement('span');
				badge.className = 'wplc-unread';
				badge.textContent = thread.unread > 99 ? '99+' : String(thread.unread);
				row.appendChild(badge);
			}

			row.addEventListener('click', function () {
				openThread(thread.id);
			});

			listEl.appendChild(row);
		});

		listEl.scrollTop = scroll;
	}

	function refreshThreads() {
		request('wplc_admin_threads', { status: filter, search: search }, function (data) {
			renderThreads(data.threads || []);

			var total = parseInt(data.unread, 10) || 0;

			if (total > unreadTotal) {
				beep();
			}

			unreadTotal = total;
			applyTitle(total);
		}, function () {});
	}

	function appendMessage(message) {
		if (!message || typeof message.id !== 'number' || message.id <= lastId) {
			return;
		}

		lastId = message.id;

		var isAgent = 'visitor' !== message.sender;
		var row = document.createElement('div');
		row.className = 'wplc-msg ' + (isAgent ? 'wplc-msg--agent' : 'wplc-msg--visitor');

		var bubble = document.createElement('div');
		bubble.className = 'wplc-bubble';
		bubble.textContent = message.body;

		var meta = document.createElement('span');
		meta.className = 'wplc-time';
		meta.textContent =
			(isAgent ? (message.author || i18n.you || 'You') : (i18n.visitor || 'Visitor')) +
			' · ' +
			formatTime(message.time);

		row.appendChild(bubble);
		row.appendChild(meta);
		messagesEl.appendChild(row);
		messagesEl.scrollTop = messagesEl.scrollHeight;
	}

	function renderHead(conversation) {
		currentStatus = conversation.status;
		nameEl.textContent = conversation.name;

		var bits = [];
		if (conversation.phone) {
			bits.push(conversation.phone);
		}
		if (conversation.email) {
			bits.push(conversation.email);
		}
		if (conversation.page) {
			bits.push(shortUrl(conversation.page));
		}
		metaEl.textContent = bits.join(' · ');

		if (typingEl) {
			typingEl.hidden = !conversation.typing;
			typingEl.textContent = conversation.typing
				? (i18n.visitorTyping || '%s is typing…').replace('%s', conversation.name)
				: '';
		}

		if (ratingEl) {
			var rating = parseInt(conversation.rating, 10) || 0;
			ratingEl.textContent = rating > 0 ? stars(rating) : '';
			ratingEl.title = rating > 0 ? rating + '/5' : (i18n.noRating || '');
		}

		if (leadSelect) {
			leadSelect.disabled = false;
			leadSelect.value = conversation.lead || 'new';
		}

		statusBtn.disabled = false;
		statusBtn.textContent = 'open' === conversation.status
			? (i18n.close || 'Close conversation')
			: (i18n.reopen || 'Reopen conversation');
		statusBtn.classList.toggle('button-primary', 'open' !== conversation.status);
	}

	function loadThread() {
		if (!currentId || loading) {
			return;
		}

		loading = true;

		request('wplc_admin_thread', { id: currentId, after: lastId }, function (data) {
			loading = false;

			if (!data.conversation || Number(data.conversation.id) !== Number(currentId)) {
				return;
			}

			renderHead(data.conversation);
			(data.messages || []).forEach(appendMessage);
		}, function () {
			loading = false;
		});
	}

	function openThread(id) {
		currentId = id;
		lastId = 0;
		currentStatus = '';
		messagesEl.textContent = '';

		if (chatEmpty) {
			chatEmpty.hidden = true;
		}
		if (chatBody) {
			chatBody.hidden = false;
		}
		if (typingEl) {
			typingEl.hidden = true;
		}
		if (ratingEl) {
			ratingEl.textContent = '';
		}
		if (leadSelect) {
			leadSelect.disabled = true;
		}

		statusBtn.disabled = true;

		Array.prototype.forEach.call(listEl.children, function (row) {
			row.classList.toggle('is-active', Number(row.dataset.id) === Number(id));
		});

		loadThread();
		refreshThreads();

		if (input) {
			input.focus();
		}
	}

	function sendReply() {
		if (!currentId || busy) {
			return;
		}

		var text = input.value.trim();

		if (!text) {
			return;
		}

		busy = true;
		sendBtn.disabled = true;

		request('wplc_admin_reply', { id: currentId, message: text }, function () {
			busy = false;
			sendBtn.disabled = false;
			input.value = '';
			input.focus();

			loadThread();
			refreshThreads();
		}, function (error) {
			busy = false;
			sendBtn.disabled = false;
			window.alert((error && error.message) || i18n.error || 'Error');
		});
	}

	function notifyTyping() {
		if (!currentId) {
			return;
		}

		var now = Date.now();

		if (now - typingSent < 3500) {
			return;
		}

		typingSent = now;
		request('wplc_admin_typing', { id: currentId }, function () {}, function () {});
	}

	function buildQuickReplies() {
		if (!quickEl) {
			return;
		}

		var list = config.quickReplies || [];

		list.forEach(function (text) {
			var chip = document.createElement('button');
			chip.type = 'button';
			chip.className = 'wplc-quick-btn';
			chip.textContent = text.length > 46 ? text.slice(0, 44) + '…' : text;
			chip.title = text;

			chip.addEventListener('click', function () {
				if (!input) {
					return;
				}

				input.value = input.value ? input.value + ' ' + text : text;
				input.focus();
				notifyTyping();
			});

			quickEl.appendChild(chip);
		});

		quickEl.hidden = list.length === 0;
	}

	function paintSound() {
		if (!soundBtn) {
			return;
		}

		soundBtn.classList.toggle('is-on', soundOn);
		soundBtn.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
		soundBtn.title = soundOn ? (i18n.soundOn || 'Mute') : (i18n.soundOff || 'Unmute');
	}

	if (soundBtn) {
		soundBtn.addEventListener('click', function () {
			soundOn = !soundOn;

			try {
				window.sessionStorage.setItem('wplc_sound', soundOn ? '1' : '0');
			} catch (e) {}

			paintSound();
		});

		paintSound();
	}

	Array.prototype.forEach.call(filters, function (button) {
		button.addEventListener('click', function () {
			Array.prototype.forEach.call(filters, function (other) {
				other.classList.remove('is-active');
			});
			button.classList.add('is-active');
			filter = button.dataset.status || 'all';
			refreshThreads();
		});
	});

	if (searchEl) {
		searchEl.addEventListener('input', function () {
			window.clearTimeout(searchTimer);
			searchTimer = window.setTimeout(function () {
				search = searchEl.value.trim();
				refreshThreads();
			}, 300);
		});
	}

	if (form) {
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			sendReply();
		});
	}

	if (input) {
		input.addEventListener('input', function () {
			if (input.value.trim()) {
				notifyTyping();
			}
		});

		input.addEventListener('keydown', function (event) {
			if ('Enter' === event.key && !event.shiftKey && !event.isComposing) {
				event.preventDefault();
				sendReply();
			}
		});
	}

	if (leadSelect) {
		leadSelect.addEventListener('change', function () {
			if (!currentId) {
				return;
			}

			leadSelect.disabled = true;

			request('wplc_admin_lead', { id: currentId, status: leadSelect.value }, function () {
				leadSelect.disabled = false;
				refreshThreads();
			}, function (error) {
				leadSelect.disabled = false;
				window.alert((error && error.message) || i18n.error || 'Error');
			});
		});
	}

	statusBtn.addEventListener('click', function () {
		if (!currentId) {
			return;
		}

		var next = 'open' === currentStatus ? 'closed' : 'open';
		statusBtn.disabled = true;

		request('wplc_admin_status', { id: currentId, status: next }, function () {
			statusBtn.disabled = false;
			loadThread();
			refreshThreads();
		}, function (error) {
			statusBtn.disabled = false;
			window.alert((error && error.message) || i18n.error || 'Error');
		});
	});

	function setAgentStatus(online, agents, hoursOpen) {
		if (statusEl) {
			statusEl.classList.toggle('is-online', online);
			statusEl.classList.toggle('is-offline', !online);
		}

		if (!statusText) {
			return;
		}

		if (!online) {
			statusText.textContent = i18n.presenceOffline || 'Offline';
			return;
		}

		if (hoursOpen === false) {
			statusText.textContent = i18n.presenceHours || i18n.presenceOn || 'Online';
			return;
		}

		statusText.textContent = agents > 1
			? (i18n.presenceAgents || '%s agents online').replace('%s', String(agents))
			: (i18n.presenceOn || 'Online');
	}

	function heartbeat() {
		request('wplc_heartbeat', {}, function (data) {
			setAgentStatus(true, parseInt(data.agents, 10) || 1, data.hours_open !== false);
		}, function () {
			setAgentStatus(false, 0, true);
		});
	}

	buildQuickReplies();
	heartbeat();

	window.setInterval(function () {
		if (!document.hidden) {
			heartbeat();
		}
	}, 30000);

	document.addEventListener('visibilitychange', function () {
		if (!document.hidden) {
			heartbeat();
		}
	});

	refreshThreads();

	listTimer = window.setInterval(function () {
		if (!document.hidden) {
			refreshThreads();
		}
	}, Math.max(3000, parseInt(config.pollEvery, 10) || 5000));

	window.setInterval(function () {
		if (!document.hidden && currentId) {
			loadThread();
		}
	}, 3000);

	// "View chat" on the Leads screen links straight to a conversation.
	try {
		var deepThread = parseInt(new URLSearchParams(window.location.search).get('thread'), 10) || 0;

		if (deepThread) {
			openThread(deepThread);
		}
	} catch (e) {}
})();
