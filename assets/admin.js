(function () {
	/*
	 * Catalog filter selects submit on change; the visible Search button stays
	 * as the no-JS fallback and still works with scripting enabled.
	 */
	document.querySelectorAll('.npcink-abilities-toolkit-filter select').forEach(function (select) {
		select.addEventListener('change', function () {
			if (select.form) {
				select.form.submit();
			}
		});
	});

	const current = new URL(location.href);
	if (current.searchParams.has('atk_saved')) {
		current.searchParams.delete('atk_saved');
		history.replaceState(history.state, '', current);
	}

	const dialogTriggers = document.querySelectorAll('.npcink-abilities-toolkit-detail-trigger');
	dialogTriggers.forEach((trigger) => {
		const dialog = document.getElementById(trigger.dataset.npcinkAbilitiesToolkitDialog);
		if (!dialog || typeof dialog.showModal !== 'function') {
			return;
		}
		trigger.addEventListener('click', () => {
			dialog.__npcinkReturnFocus = trigger;
			dialog.showModal();
		});
		dialog.addEventListener('close', () => {
			dialog.__npcinkReturnFocus?.focus();
		});
		dialog.querySelectorAll('[data-npcink-abilities-toolkit-dialog-close]').forEach((close) => {
			close.addEventListener('click', () => dialog.close());
		});
	});

	const panel = document.querySelector('.npcink-abilities-toolkit-developer');
	if (!panel) {
		return;
	}

	const diagnose = panel.querySelector('#npcink-abilities-toolkit-diagnose');
	const output = panel.querySelector('textarea');
	const status = diagnose.nextElementSibling;
	const check = panel.querySelector('#npcink-abilities-toolkit-rest-check');
	const endpoint = panel.querySelector('#npcink-abilities-toolkit-abilities-endpoint');
	check.addEventListener('click', async () => {
		const feedback = check.nextElementSibling;
		check.disabled = true;
		check.setAttribute('aria-busy', 'true');
		feedback.textContent = panel.dataset.running;
		try {
			const url = new URL(endpoint.defaultValue, location.href);
			const namespace = 'npcink-abilities-toolkit';
			url.searchParams.set('namespace', namespace);
			url.searchParams.set('per_page', '1');
			url.searchParams.set('_fields', 'name');
			const response = await fetch(url, {
				mode: 'same-origin', redirect: 'error', cache: 'no-store',
				headers: { 'X-WP-Nonce': check.dataset.nonce, Accept: 'application/json' }
			});
			const prefix = 'HTTP ' + response.status + ' — ';
			if (!response.ok) {
				const denied = response.status === 401 || response.status === 403;
				feedback.textContent = prefix + (denied ? check.dataset.denied : panel.dataset.failed);
				return;
			}
			const list = await response.json().catch(() => null);
			const total = response.headers.get('X-WP-Total');
			const name = Array.isArray(list) && list.length === 1 && list[0]?.name;
			const empty = Array.isArray(list) && !list.length && (total === null || total === '0');
			const valid = typeof name === 'string' && name.startsWith(namespace + '/') &&
				name.length > namespace.length + 1 && (total === null || /^[1-9]\d*$/.test(total));
			feedback.textContent = prefix + (empty ? check.dataset.empty : !valid ? check.dataset.invalid :
				(total === null ? check.dataset.ok : check.dataset.count + ' ' + total));
		} catch (error) {
			feedback.textContent = check.dataset.unreachable;
		} finally {
			check.disabled = false;
			check.removeAttribute('aria-busy');
		}
	});

	diagnose.addEventListener('click', async () => {
		diagnose.disabled = true;
		diagnose.setAttribute('aria-busy', 'true');
		status.textContent = panel.dataset.running;
		output.parentElement.hidden = true;
		output.value = '';
		try {
			const response = await fetch(diagnose.dataset.url, {
				method: 'POST',
				body: new URLSearchParams({
					action: 'npcink_abilities_toolkit_readonly_check',
					check: 'diagnostics-summary',
					nonce: diagnose.dataset.nonce
				})
			});
			const result = await response.json();
			if (!response.ok || !result || result.status !== 200 || !result.body) {
				const error = result && (result.data || result.body);
				status.textContent = panel.dataset.failed + ' (HTTP ' + response.status + ')' +
					(error && error.message ? ': ' + error.message : '');
				return;
			}
			status.textContent = 'HTTP ' + result.status;
			output.value = JSON.stringify(result.body, null, 2);
			output.parentElement.hidden = false;
		} catch (error) {
			status.textContent = panel.dataset.failed;
		} finally {
			diagnose.disabled = false;
			diagnose.removeAttribute('aria-busy');
		}
	});

	document.querySelectorAll('.npcink-abilities-toolkit-admin [data-npcink-abilities-toolkit-copy]').forEach((button) => {
		const target = document.getElementById(button.dataset.npcinkAbilitiesToolkitCopy);
		const label = button.textContent;
		const selectTarget = () => {
			if (target.select) {
				target.focus();
				target.select();
			} else {
				window.getSelection().selectAllChildren(target);
			}
		};
		let timer;
		button.addEventListener('click', async () => {
			try {
				if (navigator.clipboard && navigator.clipboard.writeText) {
					await navigator.clipboard.writeText(target.value ?? target.textContent);
				} else {
					selectTarget();
					if (!document.execCommand('copy')) {
						throw new Error();
					}
				}
				button.textContent = panel.dataset.copiedLabel;
			} catch (error) {
				selectTarget();
				button.textContent = panel.dataset.copyFailedLabel;
			}
			clearTimeout(timer);
			timer = setTimeout(() => { button.textContent = label; }, 2000);
		});
	});
})();
