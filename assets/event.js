(function () {
	var root = document.querySelector('.nl');
	if (!root) return;

	var nav = root.querySelector('.nl-nav');
	var onScroll = function () { nav.classList.toggle('is-scrolled', window.scrollY > 8); };
	window.addEventListener('scroll', onScroll, { passive: true });
	onScroll();

	var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	// Cards in the same group enter one after another.
	root.querySelectorAll('.nl-reveal').forEach(function (el) {
		var group = Array.prototype.filter.call(el.parentNode.children, function (c) { return c.classList.contains('nl-reveal'); });
		el.style.setProperty('--i', group.indexOf(el));
	});

	var counter = root.querySelector('[data-count]');
	if (counter && !calm) {
		var total = Number(counter.dataset.count);
		var began = null;
		var step = function (now) {
			began = began || now;
			var t = Math.min(1, (now - began) / 1100);
			counter.textContent = Math.round(total * (1 - Math.pow(1 - t, 3)));
			if (t < 1) requestAnimationFrame(step);
		};
		requestAnimationFrame(step);
	}

	// One highlight that slides to the section being read, or to the hovered link.
	var menu = root.querySelector('.nl-links');
	if (menu && menu.children.length) {
		var glide = menu.appendChild(document.createElement('span'));
		glide.className = 'nl-glide';
		glide.setAttribute('aria-hidden', 'true');
		var current = null;
		var moveTo = function (link) {
			glide.style.opacity = link ? 1 : 0;
			if (!link) return;
			glide.style.width = link.offsetWidth + 'px';
			glide.style.transform = 'translateX(' + link.offsetLeft + 'px)';
		};
		var links = Array.prototype.slice.call(menu.querySelectorAll('a'));
		var spy = function () {
			var found = null;
			links.forEach(function (link) {
				var section = root.querySelector(link.getAttribute('href'));
				var box = section && section.getBoundingClientRect();
				if (box && box.top < window.innerHeight / 2 && box.bottom > window.innerHeight / 2) found = link;
			});
			current = found;
			links.forEach(function (link) { link.classList.toggle('is-current', link === found); });
			moveTo(found);
		};
		links.forEach(function (link) {
			link.addEventListener('mouseenter', function () { moveTo(link); });
		});
		menu.addEventListener('mouseleave', function () { moveTo(current); });
		window.addEventListener('scroll', spy, { passive: true });
		window.addEventListener('resize', spy);
		spy();
	}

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
