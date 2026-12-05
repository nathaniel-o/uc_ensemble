/*
*   Functions wrapped in DOM listener by functions.php :   
*		ucInsertTierOneBg / ucInsertDrinkPostsBg (as testing_backgrounds) , 
*		styleImagesByPageID , 
*		makeDrinksPostLinks (legacy drink post metadata → carousel filter links),
*		ucTitleFromAlt,
*
*
*/

	/** Native hover tooltip: set img title from alt. */
	function ucTitleFromAlt(root) {
		const scope = (root && root.querySelectorAll) ? root : document;
		scope.querySelectorAll('img[alt]').forEach((img) => {
			const alt = (img.getAttribute('alt') || '').trim();
			if (alt) {
				img.title = alt;
			}
		});
	}


	function styleImagesByPageID(variableID, targetContainer) {
		if (!targetContainer) {
			targetContainer = '.entry-content';
		}

		const pluginStyle = window.drinksPluginStyling
			&& typeof window.drinksPluginStyling.styleImagesByPageID === 'function'
			? window.drinksPluginStyling.styleImagesByPageID
			: null;

		if (pluginStyle) {
			pluginStyle(variableID, targetContainer);
		} else {
			const borderVar = `var(--${variableID}-border)`;
			const fontColorVar = `var(--${variableID}-font-color)`;
			const shadowVar = `var(--${variableID}-shadow)`;
			const imageContainer = typeof targetContainer === 'string'
				? document.querySelector(targetContainer)
				: targetContainer;
			if (!imageContainer) {
				return;
			}
			imageContainer.querySelectorAll('img').forEach((img) => {
				if (img.closest('#uc-drink-gallery, .uc-drink-gallery-grid')) {
					return;
				}
				img.style.border = borderVar;
				const figure = img.closest('figure');
				if (figure) {
					const caption = figure.querySelector('figcaption');
					if (caption) {
						caption.style.color = fontColorVar;
						caption.style.textShadow = shadowVar;
					}
				}
			});
		}

		const styledContainer = typeof targetContainer === 'string'
			? document.querySelector(targetContainer)
			: targetContainer;
		if (document.body.classList.contains('single') && styledContainer) {
			styleSinglePostDrinkMetadata(variableID, styledContainer);
		}
	}

	function getDrinkListFontColor(categoryVariable) {
		if (categoryVariable === 'special-occasion') {
			return `var(--${categoryVariable}-bg-color)`;
		}
		if (categoryVariable === 'everyday') {
			return `var(--${categoryVariable}-accent-color)`;
		}
		if (categoryVariable === 'fireplace') {
			return `var(--${categoryVariable}-bg-color)`;
		}
		return `var(--${categoryVariable}-font-color)`;
	}

	function getDrinkListTextShadow(categoryVariable) {
		const stdShadowCategories = ['summertime', 'romantic', 'winter'];
		return stdShadowCategories.includes(categoryVariable)
			? 'var(--std-text-shadow)'
			: `var(--${categoryVariable}-shadow)`;
	}

	function getDrinkListTextShadow(categoryVariable) {
		const stdShadowCategories = ['summertime', 'romantic', 'winter'];
		return stdShadowCategories.includes(categoryVariable)
			? 'var(--std-text-shadow)'
			: `var(--${categoryVariable}-shadow)`;
	}

	// =============================================================================
	// makeDrinksPostLinks — legacy single-drink posts: turn metadata <li> into
	// carousel filter links (same markup as pop-out: .drink-filter-link + data-filter).
	// Runs post-hoc on DOMContentLoaded; no-op when links already exist or not single-drink.
	// =============================================================================
	function makeDrinksPostLinks() {
		if (!document.body.classList.contains('single-drink')) {
			return;
		}

		const contentAreas = document.querySelectorAll(
			'main .pop-off .wp-block-media-text__content, main .wp-block-media-text__content'
		);

		contentAreas.forEach((contentArea) => {
			if (contentArea.closest('.drinks-content-popout, #drinks-carousel-overlay')) {
				return;
			}

			contentArea.querySelectorAll('ul').forEach((ul) => {
				ul.classList.add('drink-metadata-list');

				ul.querySelectorAll('li').forEach((li) => {
					if (li.querySelector('.drink-filter-link, [data-filter]')) {
						return;
					}

					const em = li.querySelector('em');
					let labelText = '';
					let filterTerm = '';

					if (em) {
						// Drop a colon already stored in the label ("Garnish 2:") before adding one.
						labelText = (em.textContent || '').replace(/:\s*$/, '').trim();
						filterTerm = extractDrinkListItemValue(li, em);
					} else {
						const text = (li.textContent || '').replace(/\s+/g, ' ').trim();
						const colon = text.indexOf(':');
						if (colon > 0) {
							labelText = text.slice(0, colon).replace(/:\s*$/, '').trim();
							filterTerm = text.slice(colon + 1).replace(/^\s*:\s*/, '').trim();
						}
					}

					// "<em>Garnish</em> 2: Herb" stores the index outside the emphasis.
					const indexedLabel = filterTerm.match(/^(\d+)\s*:\s*(.+)$/);
					if (indexedLabel && !/\d$/.test(labelText)) {
						labelText = `${labelText} ${indexedLabel[1]}`.trim();
						filterTerm = indexedLabel[2].trim();
					}

					if (!labelText || !filterTerm) {
						return;
					}

					const link = document.createElement('a');
					link.href = '#';
					link.className = 'drink-filter-link';
					link.setAttribute('data-filter', filterTerm);
					link.textContent = filterTerm;

					li.replaceChildren();
					const labelEm = document.createElement('em');
					labelEm.textContent = labelText;
					li.appendChild(labelEm);
					li.appendChild(document.createTextNode(': '));
					li.appendChild(link);
				});
			});
		});
	}

	function extractDrinkListItemValue(li, em) {
		let pastEm = false;
		const parts = [];

		li.childNodes.forEach((node) => {
			if (node === em) {
				pastEm = true;
				return;
			}
			if (!pastEm) {
				return;
			}
			if (node.nodeType === Node.TEXT_NODE) {
				const text = node.textContent.replace(/^\s*:\s*/, '').trim();
				if (text) {
					parts.push(text);
				}
			} else if (node.nodeType === Node.ELEMENT_NODE && !node.matches('a.drink-filter-link, [data-filter]')) {
				const text = (node.textContent || '').trim();
				if (text) {
					parts.push(text);
				}
			}
		});

		return parts.join(' ').trim();
	}

	window.makeDrinksPostLinks = makeDrinksPostLinks;

	function styleSinglePostDrinkMetadata(categoryVariable, container) {
		const contentArea = container.querySelector('.wp-block-media-text__content');
		if (!contentArea) {
			return;
		}

		contentArea.querySelectorAll('ul li').forEach((li) => {
			li.style.color = getDrinkListFontColor(categoryVariable);
			li.style.textShadow = getDrinkListTextShadow(categoryVariable);

			li.querySelectorAll('em').forEach((em) => {
				em.style.color = 'black';
				em.style.fontWeight = 'bold';
				em.style.fontStyle = 'normal';
				em.style.marginRight = '0.25em';
				em.style.textShadow = 'none';
			});
		});
	}

	/*
		Simple background function that works for all page types
		Now that pageID is set to drinks taxonomy for single posts, we can use one function
	*/
	var UC_SEASON_FEEL_IDS = [ 'springtime', 'summertime', 'autumnal', 'winter' ];
	var UC_SVG_PAGE_IDS = UC_SEASON_FEEL_IDS.concat( [ 'fireplace', 'special-occasion', 'romantic' ] );
	/** Pristine SVG nodes — prefer PHP <template.uc-svg-pristine>, else first-paint capture. */
	var ucSvgTemplates = {};

	function ucGetSeasonFeelId( pageType ) {
		var id = String( pageType || '' );
		for ( var i = 0; i < UC_SEASON_FEEL_IDS.length; i++ ) {
			if ( id.indexOf( UC_SEASON_FEEL_IDS[ i ] ) !== -1 ) {
				return UC_SEASON_FEEL_IDS[ i ];
			}
		}
		return '';
	}

	/** Map pageID / season slug → #…-svg-container id used by seasonal pages. */
	function ucResolveSvgContainerId( pageType ) {
		var id = String( pageType || '' );
		var season = ucGetSeasonFeelId( id );
		if ( season ) {
			return season + '-svg-container';
		}
		for ( var i = 0; i < UC_SVG_PAGE_IDS.length; i++ ) {
			if ( id.indexOf( UC_SVG_PAGE_IDS[ i ] ) !== -1 ) {
				return UC_SVG_PAGE_IDS[ i ] + '-svg-container';
			}
		}
		return id ? id + '-svg-container' : '';
	}

	function ucReadPristineSvgFromContainer( container ) {
		if ( ! container ) {
			return null;
		}
		var tpl = container.querySelector( 'template.uc-svg-pristine' );
		if ( tpl && tpl.content ) {
			var fromTpl = tpl.content.querySelector( 'svg' );
			if ( fromTpl ) {
				return fromTpl.cloneNode( true );
			}
		}
		// Fallback: first live svg (only safe before tiling).
		var live = container.querySelector( ':scope > svg' ) || container.querySelector( 'svg' );
		return live ? live.cloneNode( true ) : null;
	}

	function ucCaptureSvgTemplate( containerId ) {
		if ( ucSvgTemplates[ containerId ] ) {
			return ucSvgTemplates[ containerId ];
		}
		var container = document.getElementById( containerId );
		var svg = ucReadPristineSvgFromContainer( container );
		if ( ! svg ) {
			return null;
		}
		ucSvgTemplates[ containerId ] = svg;
		return ucSvgTemplates[ containerId ];
	}

	function ucCaptureSeasonSvgTemplates() {
		UC_SVG_PAGE_IDS.forEach( function ( id ) {
			ucCaptureSvgTemplate( id + '-svg-container' );
		} );
	}

	function ucResetSvgContainerFromTemplate( containerId ) {
		var container = document.getElementById( containerId );
		var template = ucCaptureSvgTemplate( containerId );
		if ( ! container || ! template ) {
			return null;
		}
		// Keep the PHP <template.uc-svg-pristine> node; only replace painted SVGs.
		container.querySelectorAll( ':scope > svg' ).forEach( function ( node ) {
			node.remove();
		} );
		var fresh = template.cloneNode( true );
		container.appendChild( fresh );
		return fresh;
	}

	/**
	 * Match seasonal-page container box (functions.php inline styles) so
	 * getBoundingClientRect() matches a real /autumnal-cocktails/ paint.
	 */
	function ucPrepareSeasonSvgContainerBox( container ) {
		if ( ! container ) {
			return;
		}
		container.style.position = 'fixed';
		container.style.inset = '0px';
		container.style.width = '100%';
		container.style.height = '100%';
		container.style.maxWidth = '100vw';
		container.style.maxHeight = '100vh';
		container.style.overflow = 'hidden';
		container.style.pointerEvents = 'none';
		container.style.zIndex = '-1';
		container.style.display = 'block';
		// Force layout so hidden→shown preloads get real viewport metrics.
		void container.offsetWidth;
	}

	function ucShowSeasonSvgContainer( seasonId ) {
		// Toggle visibility so ucCreateRepeatingPattern / ucCreateFullCoverageSvg
		// can measure the active container the same way seasonal pages do.
		UC_SEASON_FEEL_IDS.forEach( function ( id ) {
			var container = document.getElementById( id + '-svg-container' );
			if ( ! container ) {
				return;
			}
			var active = seasonId && id === seasonId;
			if ( active ) {
				ucPrepareSeasonSvgContainerBox( container );
			} else {
				container.style.display = 'none';
			}
			container.setAttribute( 'aria-hidden', active ? 'false' : 'true' );
			container.classList.toggle( 'uc-svg-background--active', !! active );
			container.classList.toggle( 'uc-svg-background--inactive', ! active );
		} );
	}

	function ucClearFeelColorOverrides() {
		var root = document.documentElement;
		var hadBgOverride = !! root.style.getPropertyValue( '--uc-feel-override-bg' );
		[
			'--uc-feel-override-bg',
			'--uc-feel-override-font',
			'--uc-feel-override-highlight',
		].forEach( function ( prop ) {
			root.style.removeProperty( prop );
		} );
		UC_SEASON_FEEL_IDS.forEach( function ( id ) {
			root.style.removeProperty( '--' + id + '-shadow-color' );
			root.style.removeProperty( '--' + id + '-accent-color' );
			root.style.removeProperty( '--' + id + '-text-shadow' );
			document.querySelectorAll( '#' + id + '-svg-container svg path' ).forEach( function ( path ) {
				path.style.removeProperty( 'fill' );
			} );
		} );
		// Only strip inline bg when it came from a feel override — never wipe season colors from ucStyleBackground.
		if ( hadBgOverride ) {
			document.body.style.removeProperty( 'background-color' );
		}
	}

	function ucApplyFeelColorOverrides( overrides ) {
		overrides = overrides || {};
		var root = document.documentElement;
		var hasOverride = !!( overrides.backgroundColor || overrides.fontColor || overrides.highlightColor );
		if ( ! hasOverride ) {
			return;
		}

		if ( overrides.backgroundColor ) {
			root.style.setProperty( '--uc-feel-override-bg', overrides.backgroundColor );
			document.body.style.backgroundColor = overrides.backgroundColor;
		}
		if ( overrides.fontColor ) {
			root.style.setProperty( '--uc-feel-override-font', overrides.fontColor );
			document.querySelectorAll( 'h1' ).forEach( function ( heading ) {
				if ( heading.closest( '.drinks-content-popout' ) ) {
					return;
				}
				heading.style.color = overrides.fontColor;
			} );
		}
		if ( overrides.highlightColor ) {
			root.style.setProperty( '--uc-feel-override-highlight', overrides.highlightColor );
			var seasonId = ucGetSeasonFeelId( window.pageID );
			if ( seasonId ) {
				root.style.setProperty( '--' + seasonId + '-shadow-color', overrides.highlightColor );
				root.style.setProperty( '--' + seasonId + '-accent-color', overrides.highlightColor );
				root.style.setProperty(
					'--' + seasonId + '-text-shadow',
					'4px 1px 4px ' + overrides.highlightColor
				);
				document.querySelectorAll( '#' + seasonId + '-svg-container svg path' ).forEach( function ( path ) {
					path.style.fill = overrides.highlightColor;
				} );
			}
			document.querySelectorAll( 'h1' ).forEach( function ( heading ) {
				if ( heading.closest( '.drinks-content-popout' ) ) {
					return;
				}
				heading.style.textShadow = '4px 1px 4px ' + overrides.highlightColor;
			} );
		}
	}

	/**
	 * Switch page feel by reusing the seasonal-page pipeline:
	 * set pageID → show matching SVG container → ucStyleBackground / ucColorH1 / styleImagesByPageID
	 * (same trio as wp_head DOMContentLoaded).
	 */
	function ucApplyPageFeel( seasonId, overrides ) {
		if ( typeof window.ucOriginalPageID === 'undefined' && typeof window.pageID !== 'undefined' ) {
			window.ucOriginalPageID = window.pageID;
		}

		var target = seasonId;
		if ( ! target || target === 'all' ) {
			target = window.ucOriginalPageID || window.pageID || 'home';
		}

		window.pageID = target;
		ucCaptureSeasonSvgTemplates();

		var activeSeason = ucGetSeasonFeelId( target );
		var hasSeasonContainers = UC_SEASON_FEEL_IDS.some( function ( id ) {
			return !! document.getElementById( id + '-svg-container' );
		} );
		if ( hasSeasonContainers ) {
			ucShowSeasonSvgContainer( activeSeason );
			if ( activeSeason ) {
				// Restore pristine SVG (same as first paint on /autumnal-cocktails/) before tiling.
				ucResetSvgContainerFromTemplate( activeSeason + '-svg-container' );
			}
		}

		function paintFeel() {
			// Exact seasonal-page paint path (see functions.php wp_head hook).
			ucStyleBackground();
			ucColorH1();
			if ( typeof styleImagesByPageID === 'function' ) {
				styleImagesByPageID( pageID );
			}
			ucApplyFeelColorOverrides( overrides );
		}

		// Wait until the shown container has real viewport metrics (hidden preloads measured 0×0).
		if ( typeof window.requestAnimationFrame === 'function' ) {
			window.requestAnimationFrame( function () {
				window.requestAnimationFrame( paintFeel );
			} );
		} else {
			paintFeel();
		}
	}
	window.ucApplyPageFeel = ucApplyPageFeel;

	function ucStyleBackground(){
		let anPage = document.querySelector("body");
		//console.log("pageID");
		//console.log(pageID); 
		// Set background color - home uses std vars, others use page-specific
		if(!pageID.includes('special-occasion')){
			let bgColorVar = (pageID === 'home' || pageID === 'contact-us') 
				? 'var(--std-bg-color, var(--default-bg-color))' 
				: 'var(--' + pageID + '-bg-color, var(--default-bg-color))';
			anPage.style.backgroundColor = bgColorVar;
		}
		// Apply background image for everyday only
		if(pageID.includes('everyday')){
			anPage.style.backgroundImage = 'var(--' + pageID + '-bg-img)';
		} 
		// For other category pages, do pattern based on SVG from functions.php
		else if(pageID.includes('springtime') || pageID.includes('summertime') || pageID.includes('winter') || pageID.includes('autumnal') || pageID.includes('fireplace') || pageID.includes('special-occasion')){
			// Create repeating pattern for springtime, summertime, winter, fireplace	
			ucCreateRepeatingPattern(pageID);
		}
		else if(pageID.includes('romantic')){
			// Because the SVG is tiled on own
			ucCreateFullCoverageSvg(pageID);
		}

		
				
	}
		
	

	function ucPatternTileSize( pageType ) {
		// Keep these values identical for seasonal pages and gallery feel switches.
		if ( pageType.includes( 'springtime' ) || pageType.includes( 'summertime' ) ) {
			return { width: 500, height: 1200 };
		}
		if ( pageType.includes( 'special-occasion' ) ) {
			return { width: 500, height: 900 };
		}
		if ( pageType.includes( 'winter' ) || pageType.includes( 'fireplace' ) ) {
			return { width: 600, height: 800 };
		}
		if ( pageType.includes( 'autumnal' ) ) {
			// Match /autumnal-cocktails/ tile cell (same as seasonal-page paint).
			return { width: 600, height: 800 };
		}
		if ( pageType.includes( 'romantic' ) ) {
			return { width: 325, height: 400 };
		}
		return { width: 600, height: 800 };
	}

	function ucClearPaintedSvgs( container ) {
		if ( ! container ) {
			return;
		}
		container.querySelectorAll( ':scope > svg' ).forEach( function ( node ) {
			node.remove();
		} );
	}

	function ucCreateRepeatingPattern(pageType) {
		const containerId = ucResolveSvgContainerId( pageType );
		const container = containerId ? document.getElementById(containerId) : null;
		
		if (!container) return;

		// Always tile from the pristine seasonal-page SVG, not from a prior tile clone.
		const originalSvg = ucCaptureSvgTemplate( containerId ) || ucReadPristineSvgFromContainer( container );
		if (!originalSvg) return;

		ucPrepareSeasonSvgContainerBox( container );
		ucClearPaintedSvgs( container );
		
		// Get container dimensions (same fixed inset:0 box as seasonal pages)
		const containerRect = container.getBoundingClientRect();
		const viewportW = window.innerWidth || document.documentElement.clientWidth || 0;
		const viewportH = window.innerHeight || document.documentElement.clientHeight || 0;
		const containerWidth = Math.max( containerRect.width || 0, viewportW );
		const containerHeight = Math.max( containerRect.height || 0, viewportH );
		
		const tile = ucPatternTileSize( pageType );
		const patternWidth = tile.width;
		const patternHeight = tile.height;
		
		// Calculate how many repetitions we need
		const cols = Math.ceil(containerWidth / patternWidth) + 1;
		const rows = Math.ceil(containerHeight / patternHeight) + 1;
		
		// Create repeating pattern
		for (let row = 0; row < rows; row++) {
			for (let col = 0; col < cols; col++) {
				const svgClone = originalSvg.cloneNode(true);
				// Ensure sizing is controlled by JS, not inline attributes from source
				svgClone.removeAttribute('width');
				svgClone.removeAttribute('height');
				svgClone.removeAttribute('style');
				// Favor consistent aspect behavior
				svgClone.setAttribute('preserveAspectRatio', 'xMidYMid meet');
				// Remove any embedded <style> tags inside the SVG that may override our CSS
				try {
					const embeddedStyles = svgClone.querySelectorAll('style');
					embeddedStyles.forEach(s => s.remove());
				} catch(e) { /* ignore */ }
				svgClone.style.position = 'absolute';
				svgClone.style.left = (col * patternWidth) + 'px';
				svgClone.style.top = (row * patternHeight) + 'px';
				svgClone.style.width = patternWidth + 'px';
				svgClone.style.height = patternHeight + 'px';
				svgClone.style.maxWidth = 'none';
				svgClone.style.maxHeight = 'none';
				svgClone.style.margin = '0';
				svgClone.style.transform = 'none';

				// Make Springtime, Summertime & Special Occasion glasses SVG fit better.
				if(pageID.includes("summertime") || pageID.includes("springtime") || pageID.includes("special-occasion")){
					svgClone.setAttribute('viewBox', '0 0 500 1200');  /*  MODIFY HERE TO CHANGE "FIT" of SHAPES?   */ 
					svgClone.setAttribute('preserveAspectRatio', 'xMidYMid meet');  /*  close to actual content size = better "fit"  */ 
				}
				container.appendChild(svgClone);
			}
		}
	}

	function ucCreateFullCoverageSvg(pageType) {
		const containerId = ucResolveSvgContainerId( pageType );
		const container = containerId ? document.getElementById(containerId) : null;
		
		if (!container) return;

		const originalSvg = ucCaptureSvgTemplate( containerId ) || ucReadPristineSvgFromContainer( container );
		if (!originalSvg) return;

		ucPrepareSeasonSvgContainerBox( container );
		ucClearPaintedSvgs( container );
		
		// Create single SVG - no repeats
		const svgClone = originalSvg.cloneNode(true);
		svgClone.removeAttribute('width');
		svgClone.removeAttribute('height');
		svgClone.removeAttribute('style');
		svgClone.style.position = 'absolute';
		svgClone.style.left = '0px';
		svgClone.style.top = '0px';
		svgClone.style.width = '100%';
		svgClone.style.height = '100%';
		svgClone.style.maxWidth = 'none';
		svgClone.style.maxHeight = 'none';
		svgClone.style.transform = 'none';
		svgClone.style.transformOrigin = 'center';
		
		// Set the correct viewBox to show all content
		// The clipPath shows content area is 718.37489 x 1277.1528
		svgClone.setAttribute('viewBox', '350 0 718.37489 1277.1528');  /*  MODIFY HERE TO CHANGE "FIT" of HEARTS  */ 
		svgClone.setAttribute('preserveAspectRatio', 'xMidYMid meet');
		
		container.appendChild(svgClone);
	}



	function ucColorH1(){

			var headings = document.querySelectorAll("h1");
					// Where more than one h1 exists...
					for (let i = 0; i < headings.length; i++){
						var heading = headings[i];

						if (heading.closest('.drinks-content-popout')) {
							continue;
						}
						
						// Reset any existing inline styles
						heading.style.cssText = '';
						
						// Apply page-specific styling based on pageID
							if(pageID.includes("everyday")){
								heading.style.color = "var(--everyday-font-color)";
								heading.style.textShadow = "var(--everyday-text-shadow)";
							heading.style.fontFamily = "var(--std-baskerville-font)";
							heading.style.accentColor = "var(--everyday-accent-color)";
						}
							else if(pageID.includes("romantic")){
								heading.style.color = "var(--romantic-font-color)";
								heading.style.textShadow = "var(--romantic-text-shadow)";
							heading.style.accentColor = "var(--romantic-accent-color)";
						}
							else if(pageID.includes("summertime")){
								heading.style.color = "var(--summertime-font-color)";
								heading.style.textShadow = "var(--summertime-text-shadow)";
						}
							else if(pageID.includes("springtime")){
								heading.style.color = "var(--summertime-font-color)";
								heading.style.textShadow = "var(--springtime-text-shadow)";
						}
							else if(pageID.includes("fireplace")){
								heading.style.color = "var(--fireplace-font-color)";
								heading.style.textShadow = "var(--fireplace-text-shadow)";
						}
							else if(pageID.includes("special-occasion")){
								heading.style.fontFamily = "var(--special-occasion-header-font)";
								heading.style.color = "var(--special-occasion-font-color)";
								heading.style.textShadow = "var(--special-occasion-text-shadow)";
						}
						else if(pageID.includes("gallery")){
							heading.style.color = "var(--gallery-font-color)";
							heading.style.textShadowColor = "var(--std-text-shadow)";
						}
						else if(pageID.includes("home")){
							heading.style.color = "var(--std-font-color)";
							heading.style.textShadowColor = "var(--std-text-shadow)";
							
						}
							else if(pageID.includes("winter")){
								heading.style.color = "var(--winter-font-color)";
								heading.style.textShadow = "var(--winter-text-shadow)";
						}
							else if(pageID.includes("autumnal")){
								heading.style.color = "var(--autumnal-font-color)";
								heading.style.textShadow = "var(--std-text-shadow)";
						}
						else {
							// Default styling for other pages
							heading.style.color = "var(--std-font-color)";
							heading.style.textShadowColor = "var(--std-text-shadow)";
							heading.style.fontFamily = "var(--std-baskerville-font)";
						}
						
						// Apply common styling to all headings
						heading.style.padding = "0.5rem 1rem";
						heading.style.margin = "1rem 0";
						heading.style.textAlign = "center";
						heading.style.borderRadius = "4px";
						heading.style.transition = "var(--std-transition)";
						
					}

					//console.log("H1 styling complete for", headings.length, " : ", pageID, "headings");


	}




			function updateImageLinks() {
				// Find all figures with images and captions
				const figures = document.querySelectorAll('figure.wp-block-image');
				
				figures.forEach(figure => {
					const link = figure.querySelector('a');
					const caption = figure.querySelector('figcaption');
					
					if (link && caption) {
						// Get the href from the existing link
						const href = link.getAttribute('href');
						
						// Create a new link that will wrap everything
						const newLink = document.createElement('a');
						newLink.href = href;
						
						// Move the image into the new link
						const img = link.querySelector('img');
						newLink.appendChild(img);
						
						// Move the figcaption into the new link
						newLink.appendChild(caption);
						
						// Remove the old link
						link.remove();
						
						// Add the new link to the figure
						figure.appendChild(newLink);
					}
				});
			}
			
			// Run when the DOM is fully loaded
			document.addEventListener('DOMContentLoaded', updateImageLinks);

			
			/*	Repurposed from NavBar to Generic for Carousel, etc.  */
			function showHide(lmnt) {
				const element = document.querySelector(lmnt);
				// console.log(element);
				if (element) {
					if (element.style.display === "none") {


						element.style.display = "block";
					} else {
						element.style.display = "none";
					}
				}
			}



			//    ucRemoveMenuItem filters current page off navbar...	
			function ucRemoveMenuItem(){
				
					var thisPage = document.getElementsByTagName("title")[0].innerText;
					////console.log(thisPage);
					var thesePages = document.getElementById("tierOne");
					thesePages = Array.from(thesePages.children);
					
					for (let i = 0; i < thesePages.length; i++){
						
						let currentPage =  thesePages[i].innerText;
						////console.log(currentPage);
				
						/* FIXED BELOW if(currentPage == thisPage){ */
						if(thisPage.includes(currentPage)){   
							
							thesePages[i].setAttribute("id", "hidden"); /*EFFECTIVE*/
							//console.log("IF Succeeded");
							/*// // console.log(thesePages[i]);*/
					
				
						}
					}
					////console.log(thisPage);
					////console.log(thesePages);
	
			}

// `uc-home-button` triage moved to parts/uc-home-btn.php


			/*  Accepts .querySelector type DOM item, 
			*   Returns height in px of tallest child item, Recursion style
			*   Called By welcome-carousel.php pattern <script insert 
			*/
			function findTallestChild(node) {
			
			 
				let maxHeight = 0;
			  
				function traverse(node) {
				  const childHeight = node.offsetHeight; // or node.clientHeight
				  if (childHeight > maxHeight) maxHeight = childHeight;
			  
				  if (node.children.length === 0) return maxHeight; // leaf node, return height
				  /* node.children.forEach was not a function (NOT due queryselector, not sure why  */
				  Array.from(node.children).forEach((child) => traverse(child));
				}
			  
			
					traverse(node);
					return maxHeight;
	
				
			}  /* END findTallestChild */

	
	
	
			////    ////    ////    //// 
		/*    MISC. HELPER FUNCTIONS    */




	function getRandomInt(max) {
		return Math.floor(Math.random() * max);
	  }
 


	/**
	 * Creates an orientation handler that executes different callbacks for portrait/landscape
	 * @param {Function} portraitCallback - Function to execute in portrait mode
	 * @param {Function} landscapeCallback - Function to execute in landscape mode
	 * @returns {Function} Cleanup function to remove event listener
	 */
	function createOrientationHandler(portraitCallback, landscapeCallback) {
		// Function to handle orientation changes
		function handleOrientation(mediaQuery) {
			if (mediaQuery.matches) { // Landscape mode
				landscapeCallback();
			} else { // Portrait mode
				portraitCallback();
			}
		}

		// Create media query for landscape orientation
		const landscapeQuery = window.matchMedia("(orientation: landscape)");
		
		// Initial check
		handleOrientation(landscapeQuery);
		
		// Add listener for orientation changes
		landscapeQuery.addEventListener('change', handleOrientation);

		// Return cleanup function
		return () => landscapeQuery.removeEventListener('change', handleOrientation);
	}
  

	//Remove 3 digits of anString ; modifies original string
	function ucRemovePrefix(anString){ 
			/*ACCEPTS tags[i] in .pop-off, column constructing for loop above*/

			let ucStr = Array.from(anString);
			////console.log(ucStr);
			////console.log("Arr");

			/*quick fix*/ 
			ucStr.shift();
			ucStr.shift(); ucStr.shift();

			
			/*	join() excludes commas from array, unlike .toString()	*/
			anString = ucStr.join("");
			////console.log(anString);
			////console.log("final");



			return anString;
	}


	////    ////    ////    ////    ////    ////    ////    ////
	/*    SEARCH & FILTER FUNCTIONS    */
	////    ////    ////    ////    ////    ////    ////    ////

	// Capture pristine seasonal SVGs before wp_head's ucStyleBackground tiles them.
	document.addEventListener( 'DOMContentLoaded', ucCaptureSeasonSvgTemplates );
	// Modal Search Functionality (welcome/home/about pages)
	document.addEventListener('DOMContentLoaded', searchListen );
	
	function searchListen(){
		
		// Find all search forms
		const searchForms = document.querySelectorAll('.wp-block-search__button-inside form, form[role="search"]');
		
		searchForms.forEach(form => {
			form.addEventListener('submit', ucSearch);
		});
	}
	
	//modify search behavior - default: open filtered drinks carousel
function ucSearch(e){
		e.preventDefault(); // Always prevent default
				
		const form = e.target; // Get the form from the event
		const searchQuery = form.querySelector('input[type="search"]').value.trim();
		
		// console.log('ucSearch() query:', searchQuery);
		
		if (!searchQuery) {
			return; // Empty search, do nothing
		}
		
	// Open filtered drinks carousel using drinks plugin
	if (!window.drinksPluginCarousel || !window.drinksPluginCarousel.summon) {
		// console.error('Drinks plugin carousel not available, redirecting to contact page');
		const contactUrl = window.location.origin + '/contact-us/';
		window.location.href = contactUrl;
		return;
	}
	
	window.drinksPluginCarousel.summon(
		window.drinksPluginCarousel.contexts.filteredCarousel(searchQuery, null, {
			preferPopOutIfSingle: true
		})
	);
	}


	/**
	 * Hide labels and use their text as placeholders for inputs/textarea.
	 * Use for Jetpack contact form (e.g. temp-form / contact-us).
	 * @param {string} [formSelector] - Form or container selector (default: .wp-block-jetpack-contact-form)
	 */
	function ucContactFormLabelsToPlaceholders(formSelector) {
		const container = document.querySelector(formSelector || '.wp-block-jetpack-contact-form');
		if (!container) return;

		const labels = container.querySelectorAll('label.grunion-field-label, label.wp-block-jetpack-label');
		labels.forEach(function (label) {
			label.style.display = 'none';

			const forId = label.getAttribute('for');
			const field = forId ? document.getElementById(forId) : label.nextElementSibling;
			if (!field) return;

			let text = (label.textContent || '').trim();
			text = text.replace(/\s*\(required\)\s*/i, '').trim();
			if (text) field.setAttribute('placeholder', text);
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		ucTitleFromAlt();
		ucContactFormLabelsToPlaceholders('.wp-block-jetpack-contact-form');
	});


