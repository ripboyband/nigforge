(function () {
	'use strict';
	var widget = document.querySelector('.nigforge-top-widget');
	if (widget) {
		var tabs = widget.querySelectorAll('.nigforge-top-tabs button');
		var panels = widget.querySelectorAll('.nigforge-top-panel');
		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				tabs.forEach(function (item) { item.classList.remove('active'); });
				panels.forEach(function (panel) { panel.classList.toggle('active', panel.dataset.panel === tab.dataset.tab); });
				tab.classList.add('active');
			});
		});
	}

	var sidebar = document.querySelector('.nigforge-index-sidebar');
	if (!sidebar || document.querySelector('.nigforge-index-layout')) return;
	var parent = sidebar.parentNode;
	var siblings = Array.prototype.slice.call(parent.children);
	var sidebarIndex = siblings.indexOf(sidebar);
	var forumContainer = document.createElement('div');
	forumContainer.className = 'nigforge-index-forums';
	var layout = document.createElement('div');
	layout.className = 'nigforge-index-layout';

	siblings.slice(sidebarIndex + 1).forEach(function (node) {
		if (node.classList && (node.classList.contains('forabg') || node.classList.contains('forumbg'))) {
			forumContainer.appendChild(node);
		}
	});
	if (!forumContainer.children.length) return;
	parent.insertBefore(layout, sidebar);
	layout.appendChild(forumContainer);
	layout.appendChild(sidebar);
})();
