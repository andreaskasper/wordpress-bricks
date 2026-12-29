// The pages for the import from other builders: imports one page after the other and shows its new state.
(() => {
	const text = window.gwbImport, root = document.getElementById('gwb-import'), status = root.querySelector('[role=status]');
	const post = (path) => window.wp.apiFetch({ path: `/gwb/v1/import/${text.path}/${path}`, method: 'POST' });
	const run = async (row, action) => {
		row.querySelectorAll('button').forEach((button) => { button.disabled = true; });
		try {
			const { row: html } = await post(`${row.dataset.id}/${action}`);
			row.insertAdjacentHTML('afterend', html);
			row.remove();
			return true;
		} catch (error) {
			row.querySelectorAll('button').forEach((button) => { button.disabled = false; });
			status.textContent = `${text.failed} ${error.message}`;
			return false;
		}
	};
	root.addEventListener('click', async ({ target }) => {
		const action = target.dataset.do;
		if (action) {
			status.textContent = '';
			const row = target.closest('tr');
			if (action !== 'import' || !('copy' in row.dataset) || window.confirm(text.again)) await run(row, action);
		} else if ('design' in target.dataset && window.confirm(text.design)) {
			target.disabled = true;
			await post('design').catch((error) => { status.textContent = `${text.failed} ${error.message}`; });
			target.disabled = false;
		} else if ('all' in target.dataset) {
			const rows = [...root.querySelectorAll('tbody tr')].filter((row) => row.querySelector('input:checked:not(:disabled)'));
			if (!rows.length || (rows.some((row) => 'copy' in row.dataset) && !window.confirm(text.again))) return;
			target.disabled = true;
			let done = 0;
			for (const row of rows) {
				if (!(await run(row, 'import'))) break;
				status.textContent = text.state.replace('%1$s', ++done).replace('%2$s', rows.length);
			}
			target.disabled = false;
		}
	});
})();
