/** Loads an Inkmate embed after the visitor's click and gives every Inkmate frame on the page the height of its content. */
( function () {
	const HEIGHT = 'inkmate-embed-height';
	const frames = () => Array.from( document.querySelectorAll( 'iframe.inkmate-frame' ) );

	window.addEventListener( 'message', ( event ) => {
		if ( ! event.data || event.data.type !== HEIGHT ) {
			return;
		}
		const frame = frames().find( ( each ) => each.contentWindow === event.source && new URL( each.src ).origin === event.origin );
		const height = Math.ceil( Number( event.data.height ) );
		if ( frame && height > 0 ) {
			frame.style.height = height + 'px';
		}
	} );

	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '.inkmate-load' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		const box = button.closest( '.inkmate-consent' );
		const frame = document.createElement( 'iframe' );
		frame.className = 'inkmate-frame';
		frame.src = box.dataset.src;
		frame.title = box.dataset.title;
		box.replaceWith( frame );
		frame.focus();
	} );

	// A frame that loaded before this script told its height to nobody: ask again.
	frames().forEach( ( frame ) => frame.contentWindow.postMessage( { type: HEIGHT + '-request' }, new URL( frame.src ).origin ) );
} )();
