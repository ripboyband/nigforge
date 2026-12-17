(function () {
	'use strict';
	var root = document.querySelector('.nigforge-profile');
	if (!root) return;
	document.body.classList.add('nigforge-custom-profile-enabled');

	var csrf = root.querySelector('.nigforge-profile-csrf');
	var userId = root.dataset.userId;
	var avatarForm = root.querySelector('.nigforge-profile-media-form[data-type="avatar"]');
	var coverForm = root.querySelector('.nigforge-profile-media-form[data-type="cover"]');

	function requestJson(url, options) {
		return fetch(url, options).then(function (response) {
			return response.text().then(function (text) {
				var data;
				try { data = JSON.parse(text); } catch (error) { throw new Error('Upload failed: HTTP ' + response.status); }
				if (!response.ok || data.error) throw new Error(data.error || 'Upload failed.');
				return data;
			});
		});
	}

	function createModal() {
		var modal = document.createElement('div');
		modal.className = 'nigforge-profile-modal';
		modal.hidden = true;
		modal.innerHTML = '<div class="nigforge-profile-modal-window" role="dialog" aria-modal="true">' +
			'<header><h2>Change cover</h2><button type="button" class="nigforge-profile-modal-close" aria-label="Close">×</button></header>' +
			'<div class="nigforge-profile-modal-preview"><img alt="" /><span></span></div>' +
			'<p class="nigforge-profile-modal-help">Choose a photo, then drag it to reposition.</p>' +
			'<div class="nigforge-profile-modal-actions"><button type="button" class="nigforge-profile-modal-choose">Choose photo</button><button type="button" class="nigforge-profile-modal-save">Save</button></div></div>';
		document.body.appendChild(modal);
		return modal;
	}

	var modal = createModal();
	var modalType = '';
	var pendingFile = null;
	var positionX = 50;
	var positionY = 50;
	var dragging = false;
	var startX = 0;
	var startY = 0;

	function openModal(type) {
		modalType = type;
		pendingFile = null;
		positionX = 50;
		positionY = 50;
		modal.querySelector('h2').textContent = type === 'avatar' ? 'Change avatar' : 'Change cover';
		var preview = modal.querySelector('.nigforge-profile-modal-preview');
		var image = preview.querySelector('img');
		var fallback = preview.querySelector('span');
		var source = type === 'avatar' ? root.querySelector('.nigforge-profile-avatar img') : root.querySelector('.nigforge-profile-cover img');
		preview.classList.toggle('nigforge-profile-modal-avatar', type === 'avatar');
		preview.classList.toggle('nigforge-profile-modal-cover', type === 'cover');
		preview.style.width = '';
		preview.style.height = '';
		if (source) {
			image.hidden = false;
			fallback.hidden = true;
			image.src = source.src;
			var match = (source.style.objectPosition || '').match(/([0-9.]+)%\s+([0-9.]+)%/);
			if (match) {
				positionX = parseFloat(match[1]);
				positionY = parseFloat(match[2]);
			}
			image.style.objectPosition = positionX + '% ' + positionY + '%';
		} else {
			image.hidden = true;
			fallback.hidden = false;
			fallback.textContent = type === 'avatar' ? 'U' : '';
		}
		modal.hidden = false;
		document.body.classList.add('nigforge-profile-modal-open');
	}

	function closeModal() {
		modal.hidden = true;
		document.body.classList.remove('nigforge-profile-modal-open');
		pendingFile = null;
	}

	modal.querySelector('.nigforge-profile-modal-close').addEventListener('click', closeModal);
	modal.addEventListener('click', function (event) { if (event.target === modal) closeModal(); });
	document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !modal.hidden) closeModal(); });

	modal.querySelector('.nigforge-profile-modal-choose').addEventListener('click', function () {
		var form = modalType === 'avatar' ? avatarForm : coverForm;
		if (!form) return;
		var input = form.querySelector('input[type="file"]');
		input.value = '';
		input.onchange = function () {
			if (!input.files.length) return;
			pendingFile = input.files[0];
			var preview = modal.querySelector('.nigforge-profile-modal-preview');
			var image = preview.querySelector('img');
			var fallback = preview.querySelector('span');
			image.src = URL.createObjectURL(pendingFile);
			image.hidden = false;
			fallback.hidden = true;
			positionX = 50;
			positionY = 50;
			image.style.objectPosition = '50% 50%';
		};
		input.click();
	});

	var preview = modal.querySelector('.nigforge-profile-modal-preview');
	preview.addEventListener('pointerdown', function (event) {
		dragging = true;
		startX = event.clientX;
		startY = event.clientY;
		preview.setPointerCapture(event.pointerId);
	});
	preview.addEventListener('pointermove', function (event) {
		if (!dragging) return;
		var rect = preview.getBoundingClientRect();
		positionX = Math.max(0, Math.min(100, positionX + (event.clientX - startX) / rect.width * 50));
		positionY = Math.max(0, Math.min(100, positionY + (event.clientY - startY) / rect.height * 50));
		startX = event.clientX;
		startY = event.clientY;
		var image = preview.querySelector('img');
		image.style.objectPosition = positionX + '% ' + positionY + '%';
		if (modalType === 'cover') {
			var actual = root.querySelector('.nigforge-profile-cover img');
			if (actual) actual.style.objectPosition = positionX + '% ' + positionY + '%';
		}
	});
	preview.addEventListener('pointerup', function () { dragging = false; });

	modal.querySelector('.nigforge-profile-modal-save').addEventListener('click', function () {
		var saveButton = modal.querySelector('.nigforge-profile-modal-save');
		saveButton.disabled = true;
		saveButton.textContent = 'Saving...';
		var upload = Promise.resolve();
		if (pendingFile) {
			var form = modalType === 'avatar' ? avatarForm : coverForm;
			if (!form) return;
			var uploadBody = csrf ? new FormData(csrf) : new FormData();
			uploadBody.append('user_id', userId);
			uploadBody.append('type', modalType);
			uploadBody.append(modalType, pendingFile);
			upload = requestJson(root.dataset.mediaUrl, {method:'POST', credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}, body:uploadBody});
		}
		upload.then(function () {
			var positionBody = csrf ? new FormData(csrf) : new FormData();
			positionBody.append('user_id', userId);
			positionBody.append('type', modalType);
			positionBody.append('reposition', '1');
			positionBody.append(modalType + '_x', Math.round(positionX));
			positionBody.append(modalType + '_y', Math.round(positionY));
			return requestJson(root.dataset.mediaUrl, {method:'POST', credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}, body:positionBody});
		}).then(function () { window.location.reload(); }).catch(function (error) {
			alert(error.message);
			saveButton.disabled = false;
			saveButton.textContent = 'Save';
		});
	});

	var avatarCamera = root.querySelector('.nigforge-profile-avatar-camera');
	var changeCover = root.querySelector('.nigforge-profile-change-cover');
	if (avatarCamera) avatarCamera.addEventListener('click', function () { openModal('avatar'); });
	if (changeCover) changeCover.addEventListener('click', function () { openModal('cover'); });

	var activity = root.querySelector('.nigforge-profile-activity');
	if (activity) {
		var profileTabs = root.querySelectorAll('.nigforge-profile-tabs [data-profile-tab]');
		var overviewPanels = root.querySelectorAll('[data-profile-panel="overview"]');
		var activityList = activity.querySelector('.nigforge-profile-activity-list');
		var activityTabs = activity.querySelectorAll('.nigforge-profile-activity-tabs button');
		var loadMore = activity.querySelector('.nigforge-profile-activity-more');
		var activityType = 'posts';
		var offset = 0;

		function fetchActivity(reset) {
			if (reset) {
				offset = 0;
				activityList.innerHTML = '<p class="nigforge-profile-activity-loading">Loading...</p>';
			}
			var separator = activity.dataset.url.indexOf('?') === -1 ? '?' : '&';
			fetch(activity.dataset.url + separator + 'type=' + activityType + '&offset=' + offset + '&limit=25', {credentials:'same-origin'})
				.then(function (response) { return response.json(); })
				.then(function (data) {
					if (reset) activityList.innerHTML = '';
					if (!data.items.length && reset) activityList.innerHTML = '<p class="nigforge-profile-activity-empty">No ' + activityType + ' found.</p>';
					data.items.forEach(function (item) {
						var article = document.createElement('article');
						article.className = 'nigforge-profile-activity-item';
						var title = document.createElement('a');
						title.href = item.url;
						title.textContent = item.title || item.subject || 'View post';
						var time = document.createElement('time');
						time.textContent = new Date(item.time * 1000).toLocaleString();
						var content = document.createElement('p');
						content.textContent = item.content;
						article.appendChild(title);
						article.appendChild(time);
						article.appendChild(content);
						activityList.appendChild(article);
					});
					offset += data.items.length;
					loadMore.hidden = !data.has_more;
				});
		}

		profileTabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				profileTabs.forEach(function (item) { item.classList.remove('active'); });
				tab.classList.add('active');
				var showActivity = tab.dataset.profileTab === 'activity';
				overviewPanels.forEach(function (panel) { panel.hidden = showActivity; });
				activity.hidden = !showActivity;
				if (showActivity) fetchActivity(true);
			});
		});
		activityTabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				activityTabs.forEach(function (item) { item.classList.remove('active'); });
				tab.classList.add('active');
				activityType = tab.dataset.type;
				fetchActivity(true);
			});
		});
		if (loadMore) loadMore.addEventListener('click', function () { fetchActivity(false); });
	}
})();
