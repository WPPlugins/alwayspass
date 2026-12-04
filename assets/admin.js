/**
 * AlwaysPass admin page behaviour.
 *
 * Progressive enhancement only. Without this file the domain stays selectable
 * text and the connection details panel is already open, so nothing on the page
 * depends on JavaScript running.
 */
(function () {
	'use strict';

	function initCopyButtons() {
		// navigator.clipboard is undefined on non-HTTPS admin URLs, which is a
		// normal local setup. Leave the button hidden there rather than showing
		// a control that silently does nothing.
		if (!navigator.clipboard) {
			return;
		}

		var buttons = document.querySelectorAll('[data-alwayspass-copy]');

		Array.prototype.forEach.call(buttons, function (button) {
			button.hidden = false;

			button.addEventListener('click', function () {
				navigator.clipboard
					.writeText(button.getAttribute('data-alwayspass-copy'))
					.then(function () {
						button.classList.add('is-copied');
						button.setAttribute(
							'aria-label',
							button.getAttribute('data-copied-label')
						);

						window.setTimeout(function () {
							button.classList.remove('is-copied');
						}, 1600);
					})
					.catch(function () {
						// Clipboard write can be refused by permissions policy.
						// The domain is still on screen to copy by hand.
					});
			});
		});
	}

	function initDetailsToggle() {
		var toggle = document.querySelector('[data-alwayspass-details-toggle]');

		if (!toggle) {
			return;
		}

		var panel = document.getElementById(
			toggle.getAttribute('aria-controls')
		);

		if (!panel) {
			return;
		}

		// Collapsed is the JS-enhanced default; the markup ships expanded so the
		// panel is reachable when this never runs.
		panel.hidden = true;
		toggle.setAttribute('aria-expanded', 'false');

		toggle.addEventListener('click', function () {
			var isOpen = toggle.getAttribute('aria-expanded') === 'true';

			toggle.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
			panel.hidden = isOpen;
		});
	}

	function init() {
		initCopyButtons();
		initDetailsToggle();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
