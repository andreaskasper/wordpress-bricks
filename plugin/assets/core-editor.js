// Puts "Edit with Bricks" at the top of the block editor.
(() => {
	const { url, label, title } = window.gwbCore, { select, dispatch } = window.wp.data;
	const link = Object.assign(document.createElement('a'), { href: url, textContent: label, className: 'components-button is-primary is-compact' });
	link.id = 'gwb-edit-button';
	link.style.cssText = 'margin-inline:8px;white-space:nowrap;flex:none';
	link.addEventListener('click', async (event) => {
		const editor = select('core/editor');
		// A new page exists only after it was saved once. A published one is never saved by this button.
		if (!editor.isEditedPostNew()) return;
		event.preventDefault();
		dispatch('core/editor').editPost({ title: editor.getEditedPostAttribute('title') || title, status: 'draft' });
		await dispatch('core/editor').savePost();
		if (!editor.didPostSaveRequestFail()) location.href = url;
	});
	// WordPress draws the bar late and sometimes anew.
	const place = () => {
		if (!link.isConnected) document.querySelector('.editor-header__toolbar, .edit-post-header__toolbar')?.append(link);
	};
	new MutationObserver(place).observe(document.body, { childList: true, subtree: true });
	place();
})();
