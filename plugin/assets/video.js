// Loads YouTube and Vimeo only after a click. Without this script the link opens the video there.
document.addEventListener( 'click', ( event ) => {
	const link = event.target.closest?.( 'a.gwb-video' );
	if ( ! link || event.ctrlKey || event.metaKey || event.shiftKey ) return;
	const youtube = /(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/))([\w-]{11})/.exec( link.href );
	const vimeo = /vimeo\.com\/(?:video\/)?(\d+)(?:\/(\w+)|.*[?&]h=(\w+))?/.exec( link.href );
	if ( ! youtube && ! vimeo ) return;
	event.preventDefault();
	const frame = document.createElement( 'iframe' );
	const start = parseInt( /[?&](?:t|start)=(\d+)/.exec( link.href )?.[ 1 ] ?? 0, 10 );
	const hash = vimeo && ( vimeo[ 2 ] || vimeo[ 3 ] );
	frame.src = youtube
		? `https://www.youtube-nocookie.com/embed/${ youtube[ 1 ] }?autoplay=1&rel=0${ start ? `&start=${ start }` : '' }`
		: `https://player.vimeo.com/video/${ vimeo[ 1 ] }?autoplay=1&dnt=1${ hash ? `&h=${ hash }` : '' }`;
	frame.className = link.className;
	frame.id = link.id;
	frame.title = link.getAttribute( 'aria-label' ) || 'Video';
	frame.allow = 'autoplay; fullscreen; encrypted-media; picture-in-picture';
	frame.allowFullscreen = true;
	// YouTube refuses to play without knowing the site.
	frame.referrerPolicy = 'strict-origin-when-cross-origin';
	link.replaceWith( frame );
	frame.focus();
} );
