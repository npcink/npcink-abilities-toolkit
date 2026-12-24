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

	const panel = document.querySelector('.npcink-abilities-toolkit-developer');
	if (!panel) {
		return;
	}

	const diagnose = panel.querySelector('#npcink-abilities-toolkit-diagnose');
	const output = panel.querySelector('textarea');
	const status = panel.querySelector('[role="status"]');
	diagnose.addEventListener('click', async () => {
		diagnose.disabled = true;
		diagnose.setAttribute('aria-busy', 'true');
		status.textContent = diagnose.dataset.running;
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
				status.textContent = diagnose.dataset.failed + ' (HTTP ' + response.status + ')' +
					(error && error.message ? ': ' + error.message : '');
				return;
			}
			status.textContent = 'HTTP ' + result.status;
			output.value = JSON.stringify(result.body, null, 2);
			output.parentElement.hidden = false;
		} catch (error) {
			status.textContent = diagnose.dataset.failed;
		} finally {
			diagnose.disabled = false;
			diagnose.removeAttribute('aria-busy');
		}
	});

	panel.querySelectorAll('[data-npcink-abilities-toolkit-copy]').forEach((button) => {
		const target = document.getElementById(button.dataset.npcinkAbilitiesToolkitCopy);
		const label = button.textContent;
		let timer;
		button.addEventListener('click', async () => {
			try {
				if (navigator.clipboard && navigator.clipboard.writeText) {
					await navigator.clipboard.writeText(target.value);
				} else {
					target.select();
					if (!document.execCommand('copy')) {
						throw new Error();
					}
				}
				button.textContent = panel.dataset.copiedLabel;
			} catch (error) {
				target.focus();
				target.select();
				button.textContent = panel.dataset.copyFailedLabel;
			}
			clearTimeout(timer);
			timer = setTimeout(() => { button.textContent = label; }, 2000);
		});
	});
})();
