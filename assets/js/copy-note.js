( () => {
	const button = document.getElementById( 'perfconflict-copy' );
	const note =
		button &&
		document.getElementById( button.getAttribute( 'data-target' ) );
	if ( ! button || ! note || ! navigator.clipboard ) {
		return;
	}
	const status = document.getElementById( 'perfconflict-copied' );
	button.hidden = false;
	button.addEventListener( 'click', () => {
		navigator.clipboard.writeText( note.value ).then( () => {
			status.textContent = 'Copied';
		} );
	} );
} )();
