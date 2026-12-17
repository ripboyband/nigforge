(function () {
	'use strict';

	var root = document.querySelector('.nigforge-chat');
	if (!root) return;

	var channels = JSON.parse(root.dataset.channels || '[]');
	var tabs = root.querySelector('.nigforge-chat-tabs');
	var list = root.querySelector('.nigforge-chat-messages');
	var active = channels.length ? channels[0].id : '';
	var atBottom = true;
	var activeRequest = null;
	var lastIds = {};
	var caches = {};

	function escapeHtml(value) {
		var element = document.createElement('div');
		element.textContent = value == null ? '' : String(value);
		return element.innerHTML;
	}

	function textWithLinks(value) {
		var parts = escapeHtml(value).split(/((?:https?:\/\/|www\.)[^\s]+)/g);
		return parts.map(function (part) {
			if (/^(https?:\/\/|www\.)/.test(part)) {
				var href = /^https?:\/\//.test(part) ? part : 'https://' + part;
				return '<a href="' + escapeHtml(href).replace(/"/g, '&quot;') + '" rel="nofollow noopener" target="_blank">' + part + '</a>';
			}
			return part.replace(/(@[^\s@]{2,80})/g, '<span class="nigforge-chat-mention">$1</span>');
		}).join('');
	}

	function scrollToBottom() {
		list.scrollTop = list.scrollHeight;
	}

	function messageElement(message) {
		var item = document.createElement('div');
		item.className = 'nigforge-chat-message';
		item.dataset.id = String(message.id);
		var initial = (message.username || '?').charAt(0).toUpperCase();
		var avatar = message.avatar_url
			? '<img src="' + escapeHtml(message.avatar_url) + '" alt="" />'
			: (message.avatar_html ? message.avatar_html : escapeHtml(initial));
		var colour = String(message.colour || '').replace(/[^a-zA-Z0-9#]/g, '');
		if (colour && colour.charAt(0) !== '#') colour = '#' + colour;
		item.innerHTML = '<div class="nigforge-chat-avatar">' + avatar + '</div><div class="nigforge-chat-line">' +
			(root.dataset.moderator === '1' ? '<button type="button" class="nigforge-chat-delete" title="Delete">×</button>' : '') +
			'<span class="nigforge-chat-user"' + (colour ? ' style="color:' + escapeHtml(colour) + '"' : '') + '>' + escapeHtml(message.username) + '</span>' +
			'<span class="nigforge-chat-time">' + escapeHtml(new Date(message.time * 1000).toLocaleTimeString([], {hour:'numeric', minute:'2-digit'})) + '</span>' +
			'<span class="nigforge-chat-text">' + textWithLinks(message.message) + '</span></div>';
		return item;
	}

	function appendMessage(message) {
		if (message.id !== undefined && message.id !== null) {
			var existing = Array.prototype.find.call(list.querySelectorAll('.nigforge-chat-message'), function (item) {
				return item.dataset.id === String(message.id);
			});
			if (existing) return existing;
		}
		var item = messageElement(message);
		list.appendChild(item);
		if (atBottom) scrollToBottom();
		return item;
	}

	function renderMessages(messages) {
		list.innerHTML = '';
		messages.forEach(function (message) {
			list.appendChild(messageElement(message));
		});
		scrollToBottom();
		atBottom = true;
	}

	function showError(message) {
		var old = root.querySelector('.nigforge-chat-error');
		if (old) old.remove();
		var element = document.createElement('div');
		element.className = 'nigforge-chat-error';
		element.textContent = message;
		root.appendChild(element);
		setTimeout(function () { element.remove(); }, 5000);
	}

	function fetchMessages(initial, channel) {
		channel = channel || active;
		if (activeRequest) activeRequest.abort();
		activeRequest = new AbortController();
		var separator = root.dataset.fetch.indexOf('?') === -1 ? '?' : '&';
		var since = initial ? 0 : (lastIds[channel] || 0);
		var url = root.dataset.fetch + separator + 'channel=' + encodeURIComponent(channel) + '&since_id=' + since;
		return fetch(url, {credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}, signal:activeRequest.signal})
			.then(function (response) { return response.json(); })
			.then(function (data) {
				if (channel !== active) return;
				if (data.error) throw new Error(data.error);
				if (initial) {
					caches[channel] = data.messages || [];
					renderMessages(caches[channel]);
				} else {
					(data.messages || []).forEach(function (message) {
						appendMessage(message);
						var cache = caches[channel] || [];
						if (!cache.some(function (cached) { return String(cached.id) === String(message.id); })) cache.push(message);
						caches[channel] = cache;
					});
				}
				var messages = data.messages || [];
				if (messages.length) lastIds[channel] = Math.max(lastIds[channel] || 0, messages[messages.length - 1].id);
				activeRequest = null;
			})
			.catch(function (error) {
				if (error.name !== 'AbortError') showError(error.message);
			});
	}

	function switchChannel(channel) {
		if (channel === active) return;
		if (activeRequest) activeRequest.abort();
		active = channel;
		tabs.querySelectorAll('button').forEach(function (tab) {
			tab.classList.toggle('active', tab.dataset.channel === channel);
		});
		if (caches[channel]) renderMessages(caches[channel]);
		else list.innerHTML = '';
		lastIds[channel] = 0;
		fetchMessages(true, channel);
	}

	channels.forEach(function (channel) {
		var button = document.createElement('button');
		button.type = 'button';
		button.className = 'nigforge-chat-tab';
		button.textContent = channel.name;
		button.dataset.channel = channel.id;
		button.addEventListener('click', function () { switchChannel(channel.id); });
		tabs.appendChild(button);
	});
	var first = tabs.querySelector('button');
	if (first) first.classList.add('active');

	list.addEventListener('scroll', function () {
		atBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 30;
	});

	setInterval(function () {
		if (!document.hidden) fetchMessages(false, active);
	}, (parseInt(root.dataset.refresh, 10) || 4) * 1000);
	document.addEventListener('visibilitychange', function () {
		if (!document.hidden) fetchMessages(false, active);
	});

	var form = root.querySelector('.nigforge-chat-input');
	if (form) {
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			var input = form.elements.message;
			var message = input.value.trim();
			if (!message) return;
			var optimistic = {
				id: 'pending-' + Date.now(),
				username: root.dataset.username || 'You',
				message: message,
				time: Math.floor(Date.now() / 1000),
				colour: root.dataset.usernameColour || '',
				avatar: '',
				avatar_url: ''
			};
			var optimisticElement = appendMessage(optimistic);
			input.value = '';
			var csrf = root.querySelector('.nigforge-chat-csrf');
			var body = new FormData(csrf);
			body.append('channel', active);
			body.append('message', message);
			fetch(root.dataset.post, {method:'POST', credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}, body:body})
				.then(function (response) { return response.text().then(function (text) { var data; try { data = JSON.parse(text); } catch (error) { throw new Error('Chat server returned HTTP ' + response.status + '.'); } if (!response.ok || data.error) throw new Error(data.error || 'Unable to send message.'); return data; }); })
				.then(function (data) {
					optimisticElement.dataset.id = String(data.id);
					optimisticElement.querySelector('.nigforge-chat-user').textContent = data.username;
					if (data.colour) optimisticElement.querySelector('.nigforge-chat-user').style.color = '#' + data.colour.replace(/^#/, '');
					if (data.avatar_url) {
						var avatarBox = optimisticElement.querySelector('.nigforge-chat-avatar');
						if (avatarBox) avatarBox.innerHTML = '<img src="' + escapeHtml(data.avatar_url) + '" alt="" />';
					}
					lastIds[active] = Math.max(lastIds[active] || 0, data.id);
				})
				.catch(function (error) {
					if (optimisticElement.parentNode) optimisticElement.remove();
					showError(error.message);
				});
		});
	}

	var emojiButton = root.querySelector('.nigforge-chat-emoji');
	if (emojiButton) {
		var emojiPanel = document.createElement('div');
		emojiPanel.className = 'nigforge-chat-emoji-panel';
		emojiPanel.hidden = true;
		['😀','😂','😍','😎','🙂','😭','😡','👍','👎','🎉','❤️','🔥','🤔','👏','🚀','✅'].forEach(function (emoji) {
			var button = document.createElement('button');
			button.type = 'button';
			button.textContent = emoji;
			button.addEventListener('click', function () {
				var input = form.elements.message;
				input.value += emoji;
				input.focus();
			});
			emojiPanel.appendChild(button);
		});
		emojiButton.parentNode.appendChild(emojiPanel);
		emojiButton.addEventListener('click', function () { emojiPanel.hidden = !emojiPanel.hidden; });
		document.addEventListener('click', function (event) {
			if (!emojiPanel.contains(event.target) && event.target !== emojiButton) emojiPanel.hidden = true;
		});
	}

	var clear = root.querySelector('.nigforge-chat-clear');
	if (clear) clear.addEventListener('click', function () {
		if (!confirm('Clear all messages in this channel?')) return;
		var csrf = root.querySelector('.nigforge-chat-csrf');
		var body = new FormData(csrf);
		body.append('channel', active);
		fetch(root.dataset.clear, {method:'POST', credentials:'same-origin', body:body}).then(function (response) { return response.json(); }).then(function () { caches[active] = []; lastIds[active] = 0; list.innerHTML = ''; }).catch(function (error) { showError(error.message); });
	});

	list.addEventListener('click', function (event) {
		if (!event.target.classList.contains('nigforge-chat-delete')) return;
		var item = event.target.closest('.nigforge-chat-message');
		var csrf = root.querySelector('.nigforge-chat-csrf');
		var body = new FormData(csrf);
		body.append('id', item.dataset.id);
		fetch(root.dataset.delete, {method:'POST', credentials:'same-origin', body:body}).then(function (response) { return response.json(); }).then(function () { item.remove(); }).catch(function (error) { showError(error.message); });
	});

	fetchMessages(true, active);
})();
