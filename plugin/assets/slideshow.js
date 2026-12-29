// Fades from picture to picture. Without this script, and for people who want less motion,
// the first one stays.
if ( ! matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
	for ( const show of document.querySelectorAll( '.gwb-slideshow' ) ) {
		const slides = [ ...show.querySelectorAll( '.gp-slide' ) ];
		let now = 0;
		let visible = false;
		const turn = ( next ) => {
			slides[ now ].classList.remove( 'gp-on' );
			slides[ next ].classList.add( 'gp-on' );
			show.dataset.on = '';
			now = next;
		};
		if ( ! slides.length ) continue;
		turn( 0 );
		if ( slides.length < 2 ) continue;
		new IntersectionObserver( ( [ entry ] ) => { visible = entry.isIntersecting; } ).observe( show );
		setInterval( () => {
			const next = ( now + 1 ) % slides.length;
			// A picture that is still loading would leave a hole.
			if ( visible && ! document.hidden && slides[ next ].complete ) turn( next );
		}, Math.max( 2, Number( show.dataset.seconds ) || 5 ) * 1000 );
	}
}
