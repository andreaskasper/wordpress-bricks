// Elements below the fold wait with their animation until they are scrolled into view.
// Without this script all of them play while the page loads, so nothing stays hidden.
const waiting = new Map();
const observer = new IntersectionObserver( ( entries ) => {
	for ( const { target, isIntersecting } of entries ) {
		if ( ! isIntersecting ) continue;
		observer.unobserve( target );
		waiting.get( target ).play();
	}
} );
for ( const animation of document.getAnimations() ) {
	const target = animation.effect?.target;
	if ( ! animation.animationName?.startsWith( 'gwb-' ) || target.getBoundingClientRect().top < innerHeight ) continue;
	animation.pause();
	animation.currentTime = 0;
	waiting.set( target, animation );
	observer.observe( target );
}
