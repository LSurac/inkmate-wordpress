/**
 * The pictures of the plugin's page on wordpress.org, into .wordpress-org (the "assets" folder of its SVN):
 * node dev/listing.cjs <folder of playwright> <folder of Inkmate.Web, for its fonts and logo> [base url]
 * The screenshots' captions stand in readme.txt in the same order.
 */
const [ , , playwright, app, base = 'http://localhost:8097' ] = process.argv;
const { mkdirSync, readFileSync, copyFileSync } = require( 'node:fs' );
const { join, resolve } = require( 'node:path' );
const { pathToFileURL } = require( 'node:url' );
const { chromium } = require( playwright );

const target = join( __dirname, '../.wordpress-org' );
const logo = join( app, 'public/icons/inkmate.svg' );
const PIECES = pathToFileURL( join( __dirname, '../inkmate-partien/assets/pieces' ) ).href;
const GAME = '/saison/?inkmate-kampf=4711&inkmate-partie=Game2AAAAAAAAAAAAAAAAA';
const BANNERS = {
	'': { line: 'Your chess club’s games on your own website', sheet: [ [ 'e4', 'e5' ], [ 'Nf3', 'd6' ], [ 'd4', 'Bg4' ], [ 'dxe5', 'Bxf3' ], [ 'Qxf3', 'dxe5' ], [ 'Bc4', 'Nf6' ], [ 'Qb3', 'Qe7' ] ], moves: [ '14. Rd1', '14… Qe6', '15. Bxd7+', '15… Nxd7', '16. Qb8+!!', '16… Nxb8', '17. Rd8#' ] },
	'-de': { line: 'Die Partien eures Vereins auf eurer eigenen Webseite', sheet: [ [ 'e4', 'e5' ], [ 'Sf3', 'd6' ], [ 'd4', 'Lg4' ], [ 'dxe5', 'Lxf3' ], [ 'Dxf3', 'dxe5' ], [ 'Lc4', 'Sf6' ], [ 'Db3', 'De7' ] ], moves: [ '14. Td1', '14… De6', '15. Lxd7+', '15… Sxd7', '16. Db8+!!', '16… Sxb8', '17. Td8#' ] },
};
/** What only the test site has: its example page, the theme's footer, and the days in 2099 that never come. */
const TIDY = 'footer, .wp-block-search, a[href*="sample-page"], li:has(> a[href*="sample-page"]) { display: none !important; }';

async function pictureOfBanners( browser ) {
	const font = ( name, file, weight ) => `@font-face { font-family: '${ name }'; font-weight: ${ weight }; src: url(data:font/woff2;base64,${ readFileSync( join( app, 'src/styles/fonts', file ) ).toString( 'base64' ) }); }`;
	for ( const [ language, texts ] of Object.entries( BANNERS ) ) {
		for ( const [ scale, size ] of [ [ 1, '772x250' ], [ 2, '1544x500' ] ] ) {
			const page = await browser.newPage( { viewport: { width: 772, height: 250 }, deviceScaleFactor: scale } );
			await page.goto( pathToFileURL( join( __dirname, 'banner.html' ) ).href );
			await page.addStyleTag( { content: font( 'Plus Jakarta Sans', 'plus-jakarta-sans.woff2', '400 800' ) + font( 'Caveat', 'caveat.woff2', '500 700' ) } );
			await page.evaluate( ( [ given, svg ] ) => {
				fill( given );
				document.querySelector( '.brand' ).insertAdjacentHTML( 'afterbegin', svg );
				return document.fonts.ready;
			}, [ { ...texts, pieces: PIECES }, readFileSync( logo, 'utf8' ) ] );
			await page.waitForLoadState( 'networkidle' );
			await page.screenshot( { path: `${ target }/banner-${ size }${ language }.png` } );
			await page.close();
		}
	}
}

async function pictureOfIcons( browser ) {
	copyFileSync( logo, `${ target }/icon.svg` );
	for ( const size of [ 128, 256 ] ) {
		const page = await browser.newPage( { viewport: { width: size, height: size } } );
		await page.setContent( `<style>body{margin:0}svg{display:block;width:${ size }px;height:${ size }px}</style>${ readFileSync( logo, 'utf8' ) }` );
		await page.screenshot( { path: `${ target }/icon-${ size }x${ size }.png` } );
		await page.close();
	}
}

async function tidy( page ) {
	await page.addStyleTag( { content: TIDY } );
	await page.locator( 'body' ).evaluate( ( body ) => {
		const texts = document.createTreeWalker( body, NodeFilter.SHOW_TEXT );
		while ( texts.nextNode() ) {
			texts.currentNode.data = texts.currentNode.data.replace( '.2099', '.2027' );
		}
	} );
	await page.mouse.move( 0, 0 );
}

async function visit( context, path ) {
	const page = await context.newPage();
	await page.goto( base + path );
	await tidy( page );
	if ( path === GAME ) {
		await page.locator( '.inkmate-move[data-ply="31"]' ).click();
		await page.mouse.move( 0, 0 );
		await page.evaluate( () => window.scrollTo( 0, 0 ) );
	}
	return page;
}

/** The page from its top to a little below the block. */
async function shoot( page, number ) {
	const block = await page.locator( '.inkmate' ).first().boundingBox();
	await page.screenshot( { path: `${ target }/screenshot-${ number }.png`, fullPage: true, clip: { x: 0, y: 0, width: page.viewportSize().width, height: Math.ceil( block.y + block.height + 40 ) } } );
}

/** Season, match and game on three phones side by side. */
async function shootPhones( browser, number ) {
	const phone = await browser.newContext( { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'de-DE' } );
	const pictures = [];
	for ( const path of [ '/saison/', '/saison/?inkmate-kampf=4711', GAME ] ) {
		const page = await visit( phone, path );
		await page.evaluate( () => window.scrollTo( { top: document.querySelector( '.inkmate' ).getBoundingClientRect().top + window.scrollY - 28, behavior: 'instant' } ) );
		pictures.push( ( await page.screenshot() ).toString( 'base64' ) );
	}
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 1.5 } );
	await page.setContent( `<style>body{margin:0;height:900px;background:#eef3fe;display:flex;justify-content:center;align-items:center;gap:36px}img{width:370px;border-radius:26px;border:7px solid #1d2433;box-sizing:border-box}</style>${ pictures.map( ( picture ) => `<img src="data:image/png;base64,${ picture }">` ).join( '' ) }` );
	await page.screenshot( { path: `${ target }/screenshot-${ number }.png` } );
}

async function shootEditor( admin, number ) {
	const [ { id } ] = await ( await fetch( base + '/wp-json/wp/v2/pages?slug=saison' ) ).json();
	await admin.goto( `${ base }/wp-admin/post.php?post=${ id }&action=edit` );
	await admin.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' )?.getBlocks().some( ( { name } ) => name === 'inkmate/partien' ) );
	await admin.evaluate( () => {
		window.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
		window.wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar?.( 'edit-post/block' );
		const block = window.wp.data.select( 'core/block-editor' ).getBlocks().find( ( { name } ) => name === 'inkmate/partien' );
		window.wp.data.dispatch( 'core/block-editor' ).selectBlock( block.clientId );
	} );
	const canvas = admin.frameLocator( 'iframe[name="editor-canvas"]' );
	await canvas.getByText( 'Landesliga · Saison 2026/27' ).waitFor();
	await canvas.locator( 'body' ).evaluate( ( body ) => {
		body.querySelectorAll( '.inkmate-date' ).forEach( ( cell ) => {
			cell.textContent = cell.textContent.replace( '.2099', '.2027' );
		} );
	} );
	await admin.waitForTimeout( 800 );
	if ( await admin.getByRole( 'dialog' ).count() ) {
		throw new Error( 'A window of WordPress covers the editor.' );
	}
	await admin.screenshot( { path: `${ target }/screenshot-${ number }.png` } );
}

/** Down to the connection: below it the test site, which has no https, shows a warning. */
async function shootSettings( admin, number ) {
	await admin.goto( base + '/wp-admin/admin.php?page=inkmate-partien' );
	if ( ! ( await admin.getByText( 'Verbunden:' ).count() ) ) {
		throw new Error( 'The test site is not connected to the stand-in.' );
	}
	const connection = await admin.locator( '.inkmate-settings section' ).first().boundingBox();
	await admin.screenshot( { path: `${ target }/screenshot-${ number }.png`, clip: { x: 0, y: 0, width: 1280, height: Math.ceil( connection.y + connection.height + 10 ) } } );
}

( async () => {
	mkdirSync( resolve( target ), { recursive: true } );
	const browser = await chromium.launch();
	await pictureOfIcons( browser );
	await pictureOfBanners( browser );

	const visitor = await browser.newContext( { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 1.5, locale: 'de-DE' } );
	await shoot( await visit( visitor, GAME ), 1 );
	await shoot( await visit( visitor, '/saison/' ), 2 );
	await shoot( await visit( visitor, '/saison/?inkmate-kampf=4711' ), 3 );
	await shootPhones( browser, 4 );

	const admin = await ( await browser.newContext( { viewport: { width: 1280, height: 860 }, deviceScaleFactor: 1.5, locale: 'de-DE' } ) ).newPage();
	await admin.goto( base + '/wp-login.php' );
	await admin.fill( '#user_login', 'admin' );
	await admin.fill( '#user_pass', 'local-only' );
	await Promise.all( [ admin.waitForURL( /wp-admin/ ), admin.click( '#wp-submit' ) ] );
	await shootEditor( admin, 5 );
	await shootSettings( admin, 6 );
	await browser.close();
} )().catch( ( error ) => {
	console.log( error );
	process.exit( 1 );
} );
