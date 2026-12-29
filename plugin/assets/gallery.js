// Pictures of a product: small ones lead to the large ones, which open on top of the page.
for ( const gallery of document.querySelectorAll( '.gwb-gallery' ) ) {
	const stage = gallery.querySelector( '.gp-stage' );
	if ( ! stage ) continue;
	const thumbs = [ ...gallery.querySelectorAll( '.gp-thumb' ) ];
	const show = ( index ) => stage.scrollTo( { left: stage.children[ index ].offsetLeft - stage.children[ 0 ].offsetLeft, behavior: matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
	thumbs.forEach( ( thumb, index ) => thumb.addEventListener( 'click', () => show( index ) ) );
	stage.addEventListener( 'scroll', () => {
		const index = Math.round( Math.abs( stage.scrollLeft ) / stage.clientWidth );
		thumbs.forEach( ( thumb, i ) => i === index ? thumb.setAttribute( 'aria-current', 'true' ) : thumb.removeAttribute( 'aria-current' ) );
	}, { passive: true } );
	// WooCommerce puts the picture of the chosen variation in the first place.
	const first = stage.querySelector( 'img' );
	if ( first ) new MutationObserver( () => show( 0 ) ).observe( first, { attributeFilter: [ 'src' ] } );
	stage.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( 'a' );
		if ( ! link || event.ctrlKey || event.metaKey || event.shiftKey ) return;
		event.preventDefault();
		const dialog = document.createElement( 'dialog' ), image = new Image();
		image.src = link.href;
		image.alt = link.querySelector( 'img' ).alt;
		dialog.setAttribute( 'aria-label', image.alt );
		dialog.append( image );
		dialog.addEventListener( 'click', () => dialog.close() );
		dialog.addEventListener( 'close', () => dialog.remove() );
		gallery.append( dialog );
		dialog.showModal();
	} );
}
