// Buttons for carousels. Swiping and the arrow keys work without this script.
for ( const carousel of document.querySelectorAll( '.gwb-carousel' ) ) {
	const track = carousel.querySelector( ':scope > .gp-track' );
	const nav = carousel.querySelector( ':scope > .gp-nav' );
	const [ back, pause, next ] = [ '-1', '0', '1' ].map( ( step ) => nav.querySelector( `[data-step="${ step }"]` ) );
	const rtl = getComputedStyle( track ).direction === 'rtl' ? -1 : 1;
	const seconds = Number( carousel.dataset.auto );
	const still = matchMedia( '(prefers-reduced-motion: reduce)' );
	let running = seconds > 0 && ! still.matches;
	let waiting = false;

	const at = () => Math.abs( track.scrollLeft );
	const end = () => track.scrollWidth - track.clientWidth;
	const move = ( step ) => {
		const [ first, second ] = track.children;
		const width = second ? Math.abs( second.offsetLeft - first.offsetLeft ) : track.clientWidth;
		track.scrollBy( { left: step * width * rtl } );
	};
	const update = () => {
		nav.hidden = end() < 2;
		back.disabled = at() < 2;
		next.disabled = at() > end() - 2;
		if ( pause ) {
			pause.hidden = still.matches;
			pause.setAttribute( 'aria-pressed', String( ! running ) );
		}
	};
	back.setAttribute( 'aria-label', gwbText.back );
	next.setAttribute( 'aria-label', gwbText.next );
	pause?.setAttribute( 'aria-label', gwbText.pause );
	back.addEventListener( 'click', () => { running = false; move( -1 ); update(); } );
	next.addEventListener( 'click', () => { running = false; move( 1 ); update(); } );
	pause?.addEventListener( 'click', () => { running = ! running; update(); } );
	track.addEventListener( 'scroll', update, { passive: true } );
	new ResizeObserver( update ).observe( track );
	if ( seconds > 0 ) {
		for ( const name of [ 'pointerenter', 'focusin' ] ) carousel.addEventListener( name, () => { waiting = true; } );
		for ( const name of [ 'pointerleave', 'focusout' ] ) carousel.addEventListener( name, () => { waiting = false; } );
		setInterval( () => {
			if ( ! running || waiting || document.hidden ) return;
			if ( at() > end() - 2 ) track.scrollTo( { left: 0 } ); else move( 1 );
		}, Math.max( 2, seconds ) * 1000 );
	}
}
