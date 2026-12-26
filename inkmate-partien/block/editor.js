/**
 * The block in the editor: with the club's key it offers teams, matches and games to choose from, without one it takes a link or
 * the code from Inkmate. Written without a build step, so this file is the source.
 */
( function ( wp ) {
	const el = wp.element.createElement;
	const { useEffect, useState } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { Button, Disabled, Notice, PanelBody, Placeholder, SelectControl, TextControl, ToggleControl } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const { hasKey, clickToLoad, settingsUrl, texts } = window.inkmatePartien;

	/** The entries of one of the plugin's lists; null while it loads, and an empty path loads nothing. */
	function useList( path ) {
		const [ state, setState ] = useState( { entries: null, error: '' } );
		useEffect( () => {
			let isCurrent = true;
			setState( { entries: null, error: '' } );
			if ( path ) {
				wp.apiFetch( { path: '/inkmate/v1/' + path } ).then(
					( entries ) => isCurrent && setState( { entries, error: '' } ),
					( error ) => isCurrent && setState( { entries: [], error: error.message } )
				);
			}
			return () => {
				isCurrent = false;
			};
		}, [ path ] );
		return state;
	}

	function select( label, value, first, entries, onChange, help ) {
		return el( SelectControl, {
			label,
			help,
			value: String( value ),
			options: [ first, ...( entries || [] ).map( ( { id, name } ) => ( { value: String( id ), label: name } ) ) ],
			onChange,
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
		} );
	}

	function Choice( { attributes, setAttributes, setWantsLink } ) {
		const { view, team, season, match, game } = attributes;
		const teams = useList( 'teams' );
		const chosenTeam = ( teams.entries || [] ).find( ( { id } ) => id === team );
		const seasons = chosenTeam ? chosenTeam.seasons : [];
		const listedSeason = season || ( seasons[ 0 ] && seasons[ 0 ].id );
		const needsMatches = view !== 'season' && chosenTeam && listedSeason;
		const matches = useList( needsMatches ? `teams/${ team }/seasons/${ listedSeason }` : '' );
		const games = useList( view === 'game' && match ? `matches/${ match }` : '' );
		const error = teams.error || matches.error || games.error;

		useEffect( () => {
			if ( ! team && teams.entries && teams.entries.length === 1 ) {
				setAttributes( { team: teams.entries[ 0 ].id } );
			}
		}, [ teams.entries ] );

		return el(
			PanelBody,
			{ title: 'Inkmate Partien' },
			el( 'p', { className: 'inkmate-editor-help' }, texts.newGames ),
			error && el( Notice, { status: 'warning', isDismissible: false }, error ),
			el( 'p', { className: 'inkmate-editor-label' }, texts.what ),
			el(
				'div',
				{ className: 'inkmate-editor-views', role: 'group', 'aria-label': texts.what },
				[ 'season', 'match', 'game' ].map( ( each ) =>
					el( Button, { key: each, variant: view === each ? 'primary' : 'secondary', 'aria-pressed': view === each, onClick: () => setAttributes( { view: each } ) }, texts[ each ] )
				)
			),
			select( texts.team, team, { value: '0', label: texts.chooseTeam }, teams.entries, ( value ) => setAttributes( { team: Number( value ), season: 0, match: 0, game: '' } ) ),
			view !== 'match' || match || season
				? select( texts.season, season, { value: '0', label: texts.newest }, seasons, ( value ) => setAttributes( { season: Number( value ), match: 0, game: '' } ), view === 'season' ? texts.newestHelp : undefined )
				: null,
			view !== 'season' &&
				select( texts.match, match, { value: '0', label: view === 'match' ? texts.latestMatch : texts.chooseMatch }, matches.entries, ( value ) => setAttributes( { match: Number( value ), game: '' } ) ),
			view === 'game' && select( texts.game, game, { value: '', label: texts.chooseGame }, games.entries, ( value ) => setAttributes( { game: value } ) ),
			view !== 'game' && el( 'p', { className: 'inkmate-editor-hint' }, texts.opensHere ),
			el( Button, { variant: 'link', onClick: () => setWantsLink( true ) }, texts.useLink )
		);
	}

	function LinkOptions( { attributes, setAttributes, setWantsLink } ) {
		const forgetLink = ( wantsLink ) => {
			setWantsLink( wantsLink );
			setAttributes( { url: '', title: '' } );
		};
		return el(
			PanelBody,
			{ title: 'Inkmate Partien' },
			el( 'p', { className: 'inkmate-editor-help' }, texts.embedHelp ),
			el( ToggleControl, {
				label: texts.clickToLoad,
				help: texts.clickHelp,
				checked: attributes.clickToLoad === undefined ? clickToLoad : attributes.clickToLoad,
				onChange: ( value ) => setAttributes( { clickToLoad: value } ),
				__nextHasNoMarginBottom: true,
			} ),
			attributes.url && el( Button, { variant: 'link', onClick: () => forgetLink( true ) }, texts.otherLink ),
			hasKey && el( 'p', null, el( Button, { variant: 'link', onClick: () => forgetLink( false ) }, texts.useSelection ) )
		);
	}

	/** The address and title in a pasted link or code; the server checks it again (class-embed.php). */
	function readPasted( pasted ) {
		if ( ! /<iframe/i.test( pasted ) ) {
			return { url: pasted.trim(), title: '' };
		}
		const frame = new DOMParser().parseFromString( pasted, 'text/html' ).querySelector( 'iframe' );
		return { url: frame.getAttribute( 'src' ) || '', title: frame.getAttribute( 'title' ) || '' };
	}

	function LinkForm( { setAttributes } ) {
		const [ pasted, setPasted ] = useState( '' );
		const [ isWrong, setIsWrong ] = useState( false );
		const insert = ( event ) => {
			event.preventDefault();
			const { url, title } = readPasted( pasted );
			if ( /^https?:\/\/[^/]+\/((de|en)\/)?embed\//.test( url ) ) {
				setAttributes( { url, title } );
			} else {
				setIsWrong( true );
			}
		};
		return el(
			Placeholder,
			{ icon: 'games', label: 'Inkmate Partien', instructions: texts.paste },
			el(
				'form',
				{ onSubmit: insert, className: 'inkmate-editor-link' },
				el( TextControl, { label: texts.pasteLabel, value: pasted, onChange: setPasted, help: isWrong ? texts.notInkmate : undefined, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true } ),
				el( Button, { variant: 'primary', type: 'submit', disabled: ! pasted.trim(), __next40pxDefaultSize: true }, texts.insert )
			),
			! hasKey && el( 'p', { className: 'inkmate-editor-help' }, texts.withPro, ' ', settingsUrl && el( 'a', { href: settingsUrl }, texts.enterKey ) )
		);
	}

	function Edit( props ) {
		const { attributes } = props;
		const [ wantsLink, setWantsLink ] = useState( false );
		const isLink = ! hasKey || wantsLink || attributes.url !== '';
		return el(
			'div',
			useBlockProps(),
			el( InspectorControls, null, el( isLink ? LinkOptions : Choice, { ...props, setWantsLink } ) ),
			! isLink || attributes.url ? el( Disabled, null, el( ServerSideRender, { block: 'inkmate/partien', attributes } ) ) : el( LinkForm, props )
		);
	}

	wp.blocks.registerBlockType( 'inkmate/partien', { edit: Edit } );
} )( window.wp );
