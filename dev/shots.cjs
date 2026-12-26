/** Pictures of every view on a wide and a narrow screen: node dev/shots.cjs <folder of playwright> <target folder> [base url] */
const [ , , playwright, target, base = 'http://localhost:8097' ] = process.argv;
const { chromium } = require( playwright );
const VIEWS = { saison: '/saison/', zweite: '/zweite/', kampf: '/saison/?inkmate-kampf=4711', partie: '/saison/?inkmate-kampf=4711&inkmate-partie=Game2AAAAAAAAAAAAAAAAA', einzeln: '/partie/', embed: '/per-link/' };

( async () => {
	const browser = await chromium.launch();
	const problems = [];
	await Promise.all( Object.entries( VIEWS ).flatMap( ( [ name, path ] ) => [ 1280, 390 ].map( async ( width ) => {
		const page = await browser.newPage( { viewport: { width, height: 900 } } );
		page.on( 'pageerror', ( error ) => problems.push( `${ name }: ${ error }` ) );
		page.on( 'response', ( answer ) => answer.status() >= 400 && problems.push( `${ name }: ${ answer.status() } ${ answer.url() }` ) );
		await page.goto( base + path );
		if ( name === 'partie' ) {
			await page.locator( '.inkmate-move[data-ply="31"]' ).click();
			await page.mouse.move( 0, 0 );
			const backgrounds = await page.locator( '.inkmate-move' ).evaluateAll( ( moves ) => moves.map( ( move ) => getComputedStyle( move ).backgroundColor ) );
			if ( backgrounds.filter( ( each ) => each !== backgrounds[ 0 ] ).length !== 1 ) {
				problems.push( `${ name } ${ width }: the chosen move does not stand out` );
			}
		}
		if ( await page.evaluate( () => document.documentElement.scrollWidth > window.innerWidth ) ) {
			problems.push( `${ name } ${ width }: scrolls sideways` );
		}
		await page.screenshot( { path: `${ target }/${ name }-${ width }.png`, fullPage: true } );
	} ) ) );
	console.log( problems.length ? problems.join( '\n' ) : 'no problems' );
	await browser.close();
} )();
