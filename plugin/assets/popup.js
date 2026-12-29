// Opens popups from links to their anchor, or by themselves.
( () => {
	const popups = [ ...document.querySelectorAll( 'dialog.gwb-popup' ) ];
	const find = ( hash ) => hash.length > 1 && popups.find( ( popup ) => popup.id && '#' + popup.id === hash );
	const open = ( popup ) => popup.open || popup.showModal();

	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest?.( 'a[href*="#"]' );
		if ( ! link || link.origin + link.pathname + link.search !== location.origin + location.pathname + location.search ) return;
		const popup = find( link.hash );
		// A link to a place on the page must not lead behind the popup.
		link.closest( 'dialog.gwb-popup' )?.close();
		if ( popup ) {
			event.preventDefault();
			open( popup );
		}
	} );
	for ( const popup of popups ) {
		popup.querySelector( '.gp-close button' ).setAttribute( 'aria-label', gwbText.close );
		if ( ! ( 'closedBy' in popup ) ) {
			popup.addEventListener( 'click', ( event ) => {
				const box = popup.getBoundingClientRect();
				if ( event.target === popup && ( event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom ) ) popup.close();
			} );
		}
		const { open: when, after, again } = popup.dataset;
		if ( ! when ) continue;
		const name = `gwb-${ popup.id || location.pathname }`;
		const seen = () => { try { return Number( localStorage.getItem( name ) ) > Date.now() - again * 864e5; } catch { return false; } };
		if ( seen() ) continue;
		const stop = new AbortController();
		const show = () => {
			// Never on top of something people are using.
			if ( stop.signal.aborted || document.querySelector( 'dialog[open],:popover-open' ) ) return;
			stop.abort();
			open( popup );
			try { localStorage.setItem( name, Date.now() ); } catch {}
		};
		if ( when === 'time' ) setTimeout( show, after * 1000 );
		if ( when === 'leave' ) document.documentElement.addEventListener( 'mouseleave', ( event ) => event.clientY <= 0 && show(), { signal: stop.signal } );
		if ( when === 'scroll' ) {
			addEventListener( 'scroll', () => scrollY >= ( document.documentElement.scrollHeight - innerHeight ) * after / 100 && show(), { passive: true, signal: stop.signal } );
		}
	}
	const wanted = find( location.hash );
	if ( wanted ) open( wanted );
} )();
