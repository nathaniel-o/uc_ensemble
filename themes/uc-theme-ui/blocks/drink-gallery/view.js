/**
 * UC Drink Gallery — live-filter from the site search bar (keyup only)
 * and optional seasonal buttons (category filter + page feel switch).
 *
 * Inclusive matching (gallery-owned, not drinks-plugin tokenizer):
 *   a. letter substring — "sum" matches "summertime"
 *   b. space = OR — "bourbon cherry" matches items with either term
 *
 * Season buttons use exact data-gallery-category / data-terms match.
 * Does not alter form submit / Enter / Search button (carousel summon).
 */
( function () {
	'use strict';

	var SEASON_IDS = [ 'springtime', 'summertime', 'autumnal', 'winter' ];

	function normalize( text ) {
		if ( text == null || text === '' ) {
			return '';
		}
		var value = String( text );
		try {
			value = value.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
		} catch ( e ) {
			/* older browsers */
		}
		value = value.toLowerCase();
		value = value.replace( /[''`´\u2018\u2019\u2032\u02BC]/g, '' );
		value = value.replace( /[^a-z0-9\s]+/g, ' ' );
		value = value.replace( /\s+/g, ' ' );
		return value.trim();
	}

	/**
	 * Split query on spaces. Empty query → show all.
	 * Multiple terms → OR (any term substring-matches haystack).
	 */
	function parseInclusiveTerms( query ) {
		var normalized = normalize( query );
		if ( ! normalized ) {
			return [];
		}
		return normalized.split( ' ' ).filter( Boolean );
	}

	function itemMatchesSearch( haystack, terms ) {
		if ( ! terms.length ) {
			return true;
		}
		if ( ! haystack ) {
			return false;
		}
		for ( var i = 0; i < terms.length; i++ ) {
			if ( haystack.indexOf( terms[ i ] ) !== -1 ) {
				return true;
			}
		}
		return false;
	}

	function itemMatchesSeason( item, seasonId ) {
		if ( ! seasonId || seasonId === 'all' ) {
			return true;
		}
		var category = ( item.getAttribute( 'data-gallery-category' ) || '' ).toLowerCase();
		if ( category === seasonId ) {
			return true;
		}
		var terms = ( item.getAttribute( 'data-terms' ) || '' ).toLowerCase().split( /\s+/ );
		for ( var i = 0; i < terms.length; i++ ) {
			var slug = terms[ i ].replace( /-2$/, '' );
			if ( slug === seasonId || slug.indexOf( seasonId ) !== -1 ) {
				return true;
			}
		}
		return false;
	}

	function applyFilter( root, options ) {
		options = options || {};
		var seasonId = options.seasonId != null ? options.seasonId : root.dataset.ucActiveSeason || 'all';
		var query = options.query != null ? options.query : '';
		var terms = parseInclusiveTerms( query );
		var items = root.querySelectorAll( '.gallery-drink-item' );
		var visible = 0;

		root.dataset.ucActiveSeason = seasonId || 'all';

		items.forEach( function ( item ) {
			var haystack = item.getAttribute( 'data-search-text' ) || '';
			var match = itemMatchesSeason( item, seasonId ) && itemMatchesSearch( haystack, terms );
			item.classList.toggle( 'is-filtered-out', ! match );
			item.hidden = ! match;
			if ( match ) {
				visible += 1;
			}
		} );

		var empty = root.querySelector( '.drink-gallery-filter-empty' );
		if ( empty ) {
			var hasConstraint = ( seasonId && seasonId !== 'all' ) || terms.length > 0;
			empty.hidden = visible > 0 || ! hasConstraint;
		}
	}

	function setActiveSeasonButton( root, seasonId ) {
		var buttons = root.querySelectorAll( '.uc-drink-gallery-season-btn' );
		buttons.forEach( function ( btn ) {
			var isActive = btn.getAttribute( 'data-uc-season' ) === seasonId;
			btn.classList.toggle( 'is-active', isActive );
			btn.setAttribute( 'aria-pressed', isActive ? 'true' : 'false' );
		} );
	}

	function readFeelOverrides( root ) {
		return {
			backgroundColor: root.getAttribute( 'data-uc-bg-color' ) || '',
			fontColor: root.getAttribute( 'data-uc-font-color' ) || '',
			highlightColor: root.getAttribute( 'data-uc-highlight-color' ) || '',
		};
	}

	function applySeasonFeel( seasonId, root ) {
		var overrides = root ? readFeelOverrides( root ) : {};
		if ( typeof window.ucApplyPageFeel === 'function' ) {
			window.ucApplyPageFeel( seasonId, overrides );
			return;
		}
		if ( typeof window.pageID !== 'undefined' ) {
			window.pageID = seasonId === 'all'
				? ( window.ucOriginalPageID || window.pageID )
				: seasonId;
		}
	}

	function findSearchInputs() {
		return document.querySelectorAll(
			'.wp-block-search__input, form[role="search"] input[type="search"]'
		);
	}

	function clearSearchInputs() {
		findSearchInputs().forEach( function ( input ) {
			if ( input.value ) {
				input.value = '';
			}
		} );
	}

	function bindSeasonButtons( root ) {
		if ( root.dataset.ucSeasonBound === '1' ) {
			return;
		}
		if ( root.getAttribute( 'data-uc-season-buttons' ) !== '1' ) {
			return;
		}
		root.dataset.ucSeasonBound = '1';

		root.addEventListener( 'click', function ( event ) {
			var btn = event.target.closest( '.uc-drink-gallery-season-btn' );
			if ( ! btn || ! root.contains( btn ) ) {
				return;
			}
			var seasonId = btn.getAttribute( 'data-uc-season' ) || 'all';
			clearSearchInputs();
			setActiveSeasonButton( root, seasonId );
			applyFilter( root, { seasonId: seasonId, query: '' } );
			applySeasonFeel( seasonId, root );
		} );
	}

	function applyInitialState( root ) {
		var initial = root.getAttribute( 'data-uc-filter-term' ) || 'all';
		if ( SEASON_IDS.indexOf( initial ) === -1 && initial !== 'all' ) {
			initial = 'all';
		}
		setActiveSeasonButton( root, initial );
		applyFilter( root, { seasonId: initial, query: '' } );
		if ( root.getAttribute( 'data-uc-season-buttons' ) === '1' || initial !== 'all' ) {
			applySeasonFeel( initial, root );
		} else if ( readFeelOverrides( root ).backgroundColor || readFeelOverrides( root ).fontColor || readFeelOverrides( root ).highlightColor ) {
			applySeasonFeel( initial, root );
		}
	}

	function bindGalleries() {
		var galleries = document.querySelectorAll( '.uc-drink-gallery-page[data-uc-gallery-filter="1"]' );
		if ( ! galleries.length ) {
			return;
		}

		if ( typeof window.ucOriginalPageID === 'undefined' && typeof window.pageID !== 'undefined' ) {
			window.ucOriginalPageID = window.pageID;
		}

		var roots = [];
		galleries.forEach( function ( root ) {
			bindSeasonButtons( root );
			if ( root.dataset.ucFilterBound === '1' ) {
				roots.push( root );
				return;
			}
			root.dataset.ucFilterBound = '1';
			roots.push( root );
			applyInitialState( root );
		} );

		if ( ! roots.length ) {
			return;
		}

		function onKeyup( event ) {
			var input = event.target;
			if ( ! input || input.type !== 'search' ) {
				return;
			}
			if ( ! input.classList.contains( 'wp-block-search__input' ) && ! input.closest( 'form[role="search"]' ) ) {
				return;
			}
			var query = input.value;
			roots.forEach( function ( root ) {
				// Free-text search spans all seasons; remember the button season to restore on clear.
				if ( query ) {
					if ( ! root.dataset.ucSeasonBeforeSearch ) {
						root.dataset.ucSeasonBeforeSearch = root.dataset.ucActiveSeason || 'all';
					}
					setActiveSeasonButton( root, '' );
					applyFilter( root, { seasonId: 'all', query: query } );
				} else {
					var restore = root.dataset.ucSeasonBeforeSearch
						|| root.getAttribute( 'data-uc-filter-term' )
						|| 'all';
					delete root.dataset.ucSeasonBeforeSearch;
					setActiveSeasonButton( root, restore );
					applyFilter( root, { seasonId: restore, query: '' } );
					if ( root.getAttribute( 'data-uc-season-buttons' ) === '1' ) {
						applySeasonFeel( restore, root );
					}
				}
			} );
		}

		findSearchInputs().forEach( function ( input ) {
			if ( input.dataset.ucGalleryFilterBound === '1' ) {
				return;
			}
			input.dataset.ucGalleryFilterBound = '1';
			// keyup only — leave submit / Enter / Search button to theme carousel handler
			input.addEventListener( 'keyup', onKeyup );
			input.addEventListener( 'search', onKeyup ); // clear (x) control
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', bindGalleries );
	} else {
		bindGalleries();
	}
} )();
