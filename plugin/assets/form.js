// Sends forms without leaving the page. Without this script the browser sends them itself.
document.addEventListener( 'submit', async ( event ) => {
	const form = event.target;
	if ( ! form.matches( 'form.gwb-form' ) || event.defaultPrevented ) return;
	event.preventDefault();
	const status = form.querySelector( '.gp-status' );
	const button = form.querySelector( '.gp-button' );
	if ( button.disabled ) return;
	button.disabled = true;
	status.textContent = '';
	form.querySelectorAll( '[aria-invalid]' ).forEach( ( field ) => field.removeAttribute( 'aria-invalid' ) );
	try {
		const response = await fetch( location.href.split( '#' )[ 0 ], { method: 'POST', body: new FormData( form ), headers: { Accept: 'application/json' } } );
		const result = await response.json();
		if ( result.next ) {
			location.href = result.next;
			return;
		}
		status.textContent = result.message;
		if ( result.ok ) {
			form.reset();
			form.dispatchEvent( new CustomEvent( 'gwb:sent', { bubbles: true } ) );
		}
		const wrong = ( result.fields ?? [] ).flatMap( ( key ) => [ ...form.querySelectorAll( `[name="${ key }"],[name="${ key }[]"]` ) ] );
		wrong.forEach( ( field ) => field.setAttribute( 'aria-invalid', 'true' ) );
		wrong[ 0 ]?.focus();
	} catch {
		status.textContent = gwbText.failed;
	}
	button.disabled = false;
} );
