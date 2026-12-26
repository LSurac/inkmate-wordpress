/** The button that copies the webhook's address. */
document.querySelectorAll( '[data-inkmate-copy]' ).forEach( ( button ) => {
	button.addEventListener( 'click', async () => {
		await navigator.clipboard.writeText( document.getElementById( button.dataset.inkmateCopy ).value );
		button.textContent = button.dataset.done;
	} );
} );
