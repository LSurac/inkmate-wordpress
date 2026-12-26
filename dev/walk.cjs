/** Walks through the plugin as an admin and a visitor: node dev/walk.cjs <folder of playwright> <target folder> [base url] [fake Inkmate] */
const [ , , playwright, target, base = 'http://localhost:8097', inkmate = 'http://localhost:8098' ] = process.argv;
const { chromium } = require( playwright );
const results = [];
const check = ( name, ok, detail = '' ) => results.push( `${ ok ? 'ok   ' : 'FAIL ' } ${ name }${ ok ? '' : ' ' + detail }` );
const control = ( state ) => fetch( `${ inkmate }/control?state=${ state }` );

( async () => {
	const browser = await chromium.launch();
	const context = await browser.newContext( { viewport: { width: 1280, height: 900 }, locale: 'de-DE' } );
	context.setDefaultTimeout( 10000 );
	const admin = await context.newPage();
	const errors = [];
	admin.on( 'pageerror', ( error ) => errors.push( String( error ) ) );
	admin.on( 'console', ( message ) => /inkmate/i.test( message.text() + message.location().url ) && [ 'error', 'warning' ].includes( message.type() ) && errors.push( message.text() ) );
	await control( 'ok' );

	await admin.goto( base + '/wp-login.php' );
	await admin.fill( '#user_login', 'admin' );
	await admin.fill( '#user_pass', 'local-only' );
	await Promise.all( [ admin.waitForURL( /wp-admin/ ), admin.click( '#wp-submit' ) ] );

	const settings = base + '/wp-admin/admin.php?page=inkmate-partien';
	const notice = () => admin.locator( '.notice' ).filter( { hasText: /Inkmate|Schlüssel|Gespeichert/ } ).first().innerText();
	await admin.goto( settings );
	if ( await admin.getByRole( 'button', { name: 'Schlüssel entfernen' } ).count() ) {
		await admin.getByRole( 'button', { name: 'Schlüssel entfernen' } ).click();
	}
	await admin.fill( '#inkmate-save_key', 'imk_wrong' );
	await admin.getByRole( 'button', { name: 'Verbinden' } ).click();
	check( 'a refused key is not kept', ( await notice() ).includes( 'lehnt' ) && ( await admin.getByText( 'Verbunden:' ).count() ) === 0 );
	await admin.screenshot( { path: `${ target }/settings-no-key.png`, fullPage: true } );
	await admin.fill( '#inkmate-save_key', 'imk_local-test-key' );
	await admin.getByRole( 'button', { name: 'Verbinden' } ).click();
	check( 'a key connects', ( await admin.getByText( 'Verbunden: 3 Mannschaften gefunden' ).count() ) === 1 );
	check( 'the page does not hold the key', ! ( await admin.content() ).includes( 'imk_local-test-key' ) );
	await admin.screenshot( { path: `${ target }/settings.png`, fullPage: true } );

	await admin.goto( base + '/wp-admin/post-new.php' );
	await admin.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' ) && window.wp.blocks.getBlockType( 'inkmate/partien' ) );
	await admin.evaluate( () => {
		window.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
		window.wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar?.( 'edit-post/block' );
		const block = window.wp.blocks.createBlock( 'inkmate/partien' );
		window.wp.data.dispatch( 'core/block-editor' ).insertBlock( block );
	} );
	const attributes = () => admin.evaluate( () => window.wp.data.select( 'core/block-editor' ).getBlocks().find( ( block ) => block.name === 'inkmate/partien' ).attributes );
	const canvas = admin.frameLocator( 'iframe[name="editor-canvas"]' );
	await admin.getByLabel( 'Mannschaft', { exact: true } ).selectOption( '3' );
	await canvas.getByText( 'Landesliga · Saison 2026/27' ).waitFor();
	check( 'the editor previews the chosen season', true );
	await admin.waitForTimeout( 500 );
	await admin.screenshot( { path: `${ target }/editor-season.png` } );
	await admin.getByRole( 'button', { name: 'Partie', exact: true } ).click();
	await admin.locator( 'select' ).filter( { hasText: '11.10.2026' } ).selectOption( '4711' );
	await admin.locator( 'select' ).filter( { hasText: 'Jonas Muster' } ).selectOption( 'Game2AAAAAAAAAAAAAAAAA' );
	await canvas.getByText( 'Philidor-Verteidigung (C41)' ).waitFor();
	check( 'the editor previews the chosen game', ( await attributes() ).game === 'Game2AAAAAAAAAAAAAAAAA' );
	await admin.screenshot( { path: `${ target }/editor-game.png` } );
	await admin.getByRole( 'button', { name: 'Stattdessen einen Link' } ).click();
	await canvas.getByLabel( 'Link oder Code aus Inkmate' ).fill( '<iframe src="http://inkmate:8098/de/embed/game/abc?credit=outside" title="Eine Partie"></iframe><script></script>' );
	await admin.screenshot( { path: `${ target }/editor-link.png` } );
	await canvas.getByRole( 'button', { name: 'Partien einfügen' } ).click();
	await canvas.getByText( 'Partien laden' ).waitFor();
	check( 'the editor takes a pasted code', ( await attributes() ).title === 'Eine Partie' );
	check( 'no errors in the editor', errors.length === 0, errors.join( ' | ' ) );

	const visitor = await ( await browser.newContext( { viewport: { width: 1280, height: 900 } } ) ).newPage();
	const foreign = [];
	visitor.on( 'request', ( request ) => ! request.url().startsWith( base ) && ! /^(data|blob):/.test( request.url() ) && foreign.push( request.url() ) );
	await visitor.goto( base + '/saison/' );
	await visitor.getByText( '6 von 7 Partien, 1 kampflos' ).click();
	await visitor.getByRole( 'link', { name: 'Partie an Brett 2 nachspielen' } ).click();
	check( 'a game opens on the same page', visitor.url().includes( '/saison/?inkmate-kampf=4711&inkmate-partie=Game2' ), visitor.url() );
	await visitor.locator( '.inkmate-chessboard' ).focus();
	for ( let ply = 0; ply < 3; ply++ ) {
		await visitor.keyboard.press( 'ArrowRight' );
	}
	check( 'the arrow keys replay the game', ( await visitor.locator( '.inkmate-note.is-current' ).innerText() ).includes( '2. Sf3' ) );
	await visitor.keyboard.press( 'End' );
	check( 'the last move is mate', ( await visitor.locator( '.inkmate-move.is-current' ).innerText() ) === 'Td8#' );
	await visitor.getByRole( 'button', { name: 'Brett drehen' } ).click();
	check( 'the board turns', ( await visitor.locator( '.inkmate-square' ).first().getAttribute( 'data-rank' ) ) === '1' );
	check( 'a visitor has no contact with others', foreign.length === 0, foreign.join( ' ' ) );

	await visitor.route( 'http://inkmate:8098/**', async ( route ) => route.fulfill( { contentType: 'text/html', body: await ( await fetch( route.request().url().replace( 'http://inkmate:8098', inkmate ) ) ).text() } ) );
	await visitor.goto( base + '/per-link/' );
	check( 'an embed waits for the click', foreign.length === 0 && ( await visitor.locator( 'iframe' ).count() ) === 0 );
	await visitor.screenshot( { path: `${ target }/embed-before.png` } );
	await visitor.getByText( 'Partien laden' ).click();
	await visitor.waitForFunction( () => document.querySelector( 'iframe.inkmate-frame' )?.style.height === '420px' );
	check( 'after the click the frame has the height of its content', true );

	const refresh = async ( state ) => {
		await control( state );
		await admin.goto( settings );
		await admin.getByRole( 'button', { name: 'Jetzt alles neu holen' } ).click();
	};
	await refresh( 'withdrawn' );
	await visitor.goto( base + '/saison/?inkmate-kampf=4711&inkmate-partie=Game2AAAAAAAAAAAAAAAAA' );
	check( 'a withdrawn game is gone', ( await visitor.getByText( 'Partie nicht öffentlich' ).count() ) === 2 && ( await visitor.getByText( 'Philidor' ).count() ) === 0 );
	await refresh( 'down' );
	await visitor.goto( base + '/saison/' );
	check( 'visitors read that the games are away', ( await visitor.getByText( 'gerade nicht erreichbar' ).count() ) === 1 );
	await refresh( 'refused' );
	await visitor.goto( base + '/saison/' );
	check( 'without a valid key visitors read nothing', ( await visitor.locator( '.inkmate' ).count() ) === 0 );
	await admin.goto( base + '/saison/' );
	check( 'without a valid key editors read why', ( await admin.getByText( 'Der Schlüssel gilt nicht mehr' ).count() ) === 1 );
	await admin.screenshot( { path: `${ target }/refused.png` } );
	await refresh( 'ok' );
	console.log( results.join( '\n' ) );
	await browser.close();
	process.exitCode = results.some( ( line ) => line.startsWith( 'FAIL' ) ) ? 1 : 0;
} )().catch( ( error ) => {
	console.log( results.join( '\n' ) + '\n' + error );
	process.exit( 1 );
} );
