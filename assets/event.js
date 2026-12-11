(function () {
	var root = document.querySelector('.nl');
	if (!root) return;

	var nav = root.querySelector('.nl-nav');
	var onScroll = function () { nav.classList.toggle('is-scrolled', window.scrollY > 8); };
	window.addEventListener('scroll', onScroll, { passive: true });
	onScroll();

	// Without this class the content stays visible, so the page works with no JavaScript.
	if ('IntersectionObserver' in window) {
		var seen = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.isIntersecting) {
					entry.target.classList.add('is-in');
					seen.unobserve(entry.target);
				}
			});
		}, { rootMargin: '0px 0px -8% 0px' });
		root.querySelectorAll('.nl-reveal').forEach(function (el) { seen.observe(el); });
		root.classList.add('nl-js');
	}

	var clock = root.querySelector('.nl-countdown');
	if (clock) {
		var target = new Date(clock.dataset.start).getTime();
		var tick = function () {
			var s = Math.max(0, Math.floor((target - Date.now()) / 1000));
			var parts = { days: Math.floor(s / 86400), hours: Math.floor(s / 3600) % 24, min: Math.floor(s / 60) % 60, sec: s % 60 };
			Object.keys(parts).forEach(function (unit) {
				clock.querySelector('[data-unit="' + unit + '"]').textContent = parts[unit];
			});
		};
		tick();
		clock.hidden = false;
		setInterval(tick, 1000);
	}

	var chat = root.querySelector('.nl-wa button');
	if (chat) {
		var note = root.querySelector('#nl-wa-note');
		chat.addEventListener('click', function () {
			note.hidden = !note.hidden;
			chat.setAttribute('aria-expanded', String(!note.hidden));
		});
	}
})();
