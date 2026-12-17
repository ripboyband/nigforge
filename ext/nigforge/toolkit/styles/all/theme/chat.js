(function () {
	'use strict';
	var root = document.querySelector('.nigforge-chat');
	if (!root) return;
	var channels = JSON.parse(root.dataset.channels);
	var tabs = root.querySelector('.nigforge-chat-tabs');
	var list = root.querySelector('.nigforge-chat-messages');
	var active = channels.length ? channels[0].id : '';
	var lastId = 0, polling = null, atBottom = true;

	function escapeHtml(value) {
		var el = document.createElement('div'); el.textContent = value; return el.innerHTML;
	}
	function textWithLinks(value) {
		var parts = escapeHtml(value).split(/((?:https?:\/\/|www\.)[^\s]+)/g);
		return parts.map(function(part) {
			if (/^(https?:\/\/|www\.)/.test(part)) {
				var href = /^https?:\/\//.test(part) ? part : 'https://' + part;
				return '<a href="' + escapeHtml(href).replace(/"/g,'&quot;') + '" rel="nofollow noopener" target="_blank">' + part + '</a>';
			}
			return part.replace(/(@[^\s@]{2,80})/g, '<span class="nigforge-chat-mention">$1</span>');
		}).join('');
	}
	function dateLabel(timestamp) {
		return new Date(timestamp * 1000).toLocaleTimeString([], {hour:'numeric', minute:'2-digit'});
	}
	function appendMessage(message) {
		var item = document.createElement('div');
		item.className = 'nigforge-chat-message';
		item.dataset.id = message.id;
		var initial = (message.username || '?').charAt(0).toUpper();
		var avatar = message.avatar ? '<img src="' + escapeHtml(message.avatar) + '" alt="" />' : escapeHtml(initial);
		item.innerHTML = '<div class="nigforge-chat-avatar">' + avatar + '</div><div class="nigforge-chat-line">' +
			(root.dataset.moderator === '1' ? '<button type="button" class="nigforge-chat-delete" title="Delete">×</button>' : '') +
			'<span class="nigforge-chat-user" style="color:#' + escapeHtml(message.colour || '333') + '">' + escapeHtml(message.username) + '</span>' +
			'<span class="nigforge-chat-time">' + escapeHtml(dateLabel(message.time)) + '</span><span class="nigforge-chat-text">' + textWithLinks(message.message) + '</span></div>';
		list.appendChild(item);
		lastId = Math.max(lastId, Number(message.id));
		if (atBottom) list.scrollTop = list.scrollHeight;
	}
	function fetchMessages(initial) {
		var url = root.dataset.fetch + (root.dataset.fetch.indexOf('?') === -1 ? '?' : '&') + 'channel=' + encodeURIComponent(active) + '&since_id=' + (initial ? 0 : lastId);
		fetch(url, {credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}}).then(function(r){ return r.json(); }).then(function(data) {
			if (data.error) throw new Error(data.error);
			if (initial) list.innerHTML = '';
			data.messages.forEach(appendMessage);
			if (initial) list.scrollTop = list.scrollHeight;
		}).catch(function(error){ showError(error.message); });
	}
	function showError(message) {
		var old = root.querySelector('.nigforge-chat-error');
		if (old) old.remove();
		var el = document.createElement('div'); el.className = 'nigforge-chat-error'; el.textContent = message; root.appendChild(el);
		setTimeout(function(){ el.remove(); }, 5000);
	}
	channels.forEach(function(channel) {
		var button = document.createElement('button');
		button.type = 'button'; button.className = 'nigforge-chat-tab'; button.textContent = channel.name; button.dataset.channel = channel.id;
		button.addEventListener('click', function(){ active = channel.id; document.querySelectorAll('.nigforge-chat-tab').forEach(function(t){t.classList.remove('active');}); button.classList.add('active'); lastId = 0; fetchMessages(true); });
		tabs.appendChild(button);
	});
	var first = tabs.querySelector('button');
	if (first) first.classList.add('active');
	list.addEventListener('scroll', function(){ atBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 30; });
	function poll() { if (!document.hidden) fetchMessages(false); }
	polling = setInterval(poll, (parseInt(root.dataset.refresh, 10) || 4) * 1000);
	document.addEventListener('visibilitychange', function(){ if (!document.hidden) poll(); });

	var form = root.querySelector('.nigforge-chat-input');
	if (form) form.addEventListener('submit', function(event) {
		event.preventDefault();
		var input = form.elements.message;
		var message = input.value.trim();
		if (!message) return;
		var csrf = root.querySelector('.nigforge-chat-csrf');
		var body = new FormData(csrf);
		body.append('channel', active); body.append('message', message);
		fetch(root.dataset.post, {method:'POST', credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}, body:body}).then(function(r){ return r.json(); }).then(function(data) {
			if (data.error) throw new Error(data.error);
			appendMessage({id:data.id, username:data.username, message:data.message, time:data.time, colour:'', avatar:'', avatar_type:''});
			input.value = '';
		}).catch(function(error){ showError(error.message); });
	});
	var clear = root.querySelector('.nigforge-chat-clear');
	if (clear) clear.addEventListener('click', function() {
		if (!confirm('Clear all messages in this channel?')) return;
		var csrf = root.querySelector('.nigforge-chat-csrf');
		var body = new FormData(csrf); body.append('channel', active);
		fetch(root.dataset.clear, {method:'POST', credentials:'same-origin', body:body}).then(function(r){return r.json();}).then(function(){ lastId=0; fetchMessages(true); }).catch(function(e){showError(e.message);});
	});
	list.addEventListener('click', function(event) {
		if (!event.target.classList.contains('nigforge-chat-delete')) return;
		var item = event.target.closest('.nigforge-chat-message');
		var csrf = root.querySelector('.nigforge-chat-csrf');
		var body = new FormData(csrf); body.append('id', item.dataset.id);
		fetch(root.dataset.delete, {method:'POST', credentials:'same-origin', body:body}).then(function(r){return r.json();}).then(function(){item.remove();});
	});
	fetchMessages(true);
})();
