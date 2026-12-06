/**
 * Drinks Plugin - Frontend Lightbox Functionality
 */

// Lightbox state
let currentLightbox = null;
let isAnimating = false;
let currentDrinksContentLightbox = null;
let currentCarousel = null;
let currentCarouselFilterTerm = ''; // Track current filter term for "See More" button

/**
 * Carousel Context Definitions
 * Centralized configuration for all carousel invocation scenarios
 */
const CarouselContexts = {
    /**
     * CONTEXT 1: Clicked image (including Carousel level 1)
     * Triggered by: data-cocktail-carousel clicks
     * Shows clicked drink first, then filters by category if available
     */
    clickedImage: (container, filterTerm = '') => ({
        matchTerm: '',
        filterTerm: filterTerm,
        container: container,
        isOverlay: true,
        closePopOut: true,
        numSlides: null
    }),

    /**
     * CONTEXT 2: Filter link click (from pop-out or anywhere)
     * From Pop-Out, also Search Bar 
     * Triggered by: data-filter attribute clicks
     * @param {boolean|Object} [numSlidesOrOptions] - slide count, or options when using preferPopOutIfSingle
     * @param {Object} [options] - { preferPopOutIfSingle } when numSlides is set separately
     */
    filteredCarousel: (filterTerm, numSlides = null, options = {}) => {
        if (numSlides && typeof numSlides === 'object' && !Array.isArray(numSlides)) {
            options = numSlides;
            numSlides = null;
        }
        return {
            matchTerm: '',
            filterTerm: filterTerm,
            container: null,
            isOverlay: true,
            closePopOut: true,
            numSlides: numSlides,
            preferPopOutIfSingle: !!options.preferPopOutIfSingle
        };
    },

    /**
     * CONTEXT 3: Random carousel (optional)
     * Available for future use cases requiring random drinks overlay
     * Pop-out now uses clickedImage (image) and filteredCarousel (h1) instead
     */
    random: () => ({
        matchTerm: '',
        filterTerm: '',
        container: null,
        isOverlay: true,
        closePopOut: true,
        numSlides: null
    }),

    /**
     * CONTEXT 4: Search page results
     * Triggered by: search.html page load
     */
    searchResults: (searchTerm, mainElement) => ({
        matchTerm: '',
        filterTerm: searchTerm,
        container: null,
        isOverlay: false,
        closePopOut: false,
        moveToElement: mainElement,
        numSlides: 100  // Show all matching results
    })
}

/**
 * Theme sets window.pageID from PHP $page_id (e.g. "welcome" for /welcome/).
 */
function isWelcomePage() {
    if (typeof pageID !== 'undefined' && pageID === 'welcome') {
        return true;
    }
    return typeof document !== 'undefined' && document.body && document.body.classList.contains('page-welcome');
}

/**
 * Welcome category cards must keep their page links; strip leftover pop-out markup.
 * Leave carousel-enabled images alone (welcome-carousel pattern).
 */
function stripDrinkPopOutsOnWelcome() {
    if (!isWelcomePage()) {
        return;
    }

    document.querySelectorAll('[data-cocktail-pop-out="true"]').forEach((el) => {
        if (el.getAttribute('data-cocktail-carousel') === 'true') {
            return;
        }
        el.removeAttribute('data-cocktail-pop-out');
        el.classList.remove('cocktail-pop-out');
        if (el.getAttribute('data-wp-lightbox-group') === 'drinks-plugin') {
            el.removeAttribute('data-wp-lightbox');
            el.removeAttribute('data-wp-lightbox-group');
        }
    });
}

/**
 * Initialize lightbox functionality
 */
function initLightbox() {
    ////console.log('Drinks Plugin: initLightbox');

    stripDrinkPopOutsOnWelcome();
    
    // Universal click handler with context-based routing
    document.addEventListener('click', (event) => {
        const joinTheConvo = event.target.closest('.join-the-convo');
        if (joinTheConvo) {
            event.preventDefault();
            event.stopPropagation();
            goToRandomDrinkComment();
            return;
        }

        const moreDrinksButton = event.target.closest('[data-summon-carousel="random"]');
        if (moreDrinksButton) {
            event.preventDefault();
            event.stopPropagation();
            ucSummonCarousel(CarouselContexts.random());
            return;
        }

        // "Comments?" → drink post comment form (carousel and pop-out)
        const eventEl = event.target instanceof Element ? event.target : event.target && event.target.parentElement;
        const commentsLink = eventEl && eventEl.closest('.drinks-popout-header-actions a.drinks-carousel-comments');
        const commentsHref = commentsLink && commentsLink.getAttribute('href');
        if (commentsHref) {
            event.preventDefault();
            event.stopPropagation();
            window.location.assign(commentsHref);
            return;
        }

        // PRIORITY 1: Carousel clicks (data-cocktail-carousel)
        const carouselContainer = event.target.closest('[data-cocktail-carousel="true"], .cocktail-carousel, [data-carousel-enabled]');
        if (carouselContainer && carouselContainer.getAttribute('data-cocktail-pop-out') !== 'true') {
            event.preventDefault();
            event.stopPropagation();

            // Check if we're clicking inside an already-open carousel overlay
            const isInsideCarouselOverlay = event.target.closest('#drinks-carousel-overlay');

            // Extract the image
            const img = carouselContainer.querySelector('img');

            // NEW: Inside carousel → Pop-out first → then Level 2 carousel
            if (isInsideCarouselOverlay && img) {
                closeCarousel();
                setTimeout(() => {
                    openCocktailPopOutLightbox(img, carouselContainer, { showSeeMoreOnCarousel: true });
                }, 350); // Wait for carousel close animation

                return;
            }

            // Original behavior: direct carousel for page-level clicks
            const drinkCategory = img ? (img.getAttribute('data-drink-category') || '') : '';
            ucSummonCarousel(CarouselContexts.clickedImage(carouselContainer, drinkCategory));
            return;
        }

        // PRIORITY 2: Filter link clicks (data-filter) — including pop-out metadata ul links
        const filterLink = event.target.closest('[data-filter]');
        if (filterLink) {
            const filterTerm = filterLink.getAttribute('data-filter');
            if (filterTerm) {
                event.preventDefault();
                event.stopPropagation();
                if (currentDrinksContentLightbox && currentDrinksContentLightbox.contains(filterLink)) {
                    summonCarouselFromPopOut(
                        currentDrinksContentLightbox,
                        CarouselContexts.filteredCarousel(filterTerm)
                    );
                    return;
                }
                ucSummonCarousel(CarouselContexts.filteredCarousel(filterTerm));
                return;
            }
        }
        
        // PRIORITY 3: Pop-out clicks (data-cocktail-pop-out)
        const popOutContainer = event.target.closest('[data-cocktail-pop-out="true"]');
        if (popOutContainer && !isWelcomePage()) {
            const img = popOutContainer.querySelector('img');
            if (img) {
                event.preventDefault();
                event.stopPropagation();
                openCocktailPopOutLightbox(img, popOutContainer);
                return;
            }
        }
        
        // PRIORITY 4: Basic lightbox (data-wp-lightbox)
        const lightboxContainer = event.target.closest('[data-wp-lightbox]');
        if (lightboxContainer && !lightboxContainer.hasAttribute('data-cocktail-pop-out') && !lightboxContainer.hasAttribute('data-cocktail-carousel')) {
            const img = lightboxContainer.querySelector('img');
            if (img) {
                event.preventDefault();
                event.stopPropagation();
                openLightbox(img, lightboxContainer);
                return;
            }
        }
    });
    
    // Add keyboard support
    document.addEventListener('keydown', handleLightboxKeydown);
    
    // Add touch support for mobile
    document.addEventListener('touchstart', handleLightboxTouch, { passive: true });
    
    // Setup lightbox for existing images
    setupLightboxForImages();
    
    // Setup cocktail features for existing images
    setupCocktailFeaturesForImages();
    
    // Setup observer for dynamically added content
    setupLightboxObserver();
    
    // Setup pre-existing carousel overlay
    setupCarouselOverlay();
}

/**
 * Unified carousel summoning function
 * Handles all carousel opening scenarios with configurable context
 * 
 * @param {Object} context - Configuration object
 * @param {string} context.matchTerm - Drink name to match/start with (empty string for none)
 * @param {string} context.filterTerm - Category/tag to filter by (empty string for none)
 * @param {HTMLElement} context.container - Container element for clicked drink (null if none)
 * @param {boolean} context.isOverlay - True for overlay mode (hides body scroll), false for inline
 * @param {boolean} context.closePopOut - Whether to close any existing pop-out lightbox first
 * @param {HTMLElement} context.moveToElement - Optional: element to move overlay into (for inline mode on search page)
 * @param {number} context.numSlides - Optional: number of slides to show (defaults to backend default if not provided)
 * @param {boolean} context.showSeeMore - Show "See More" (carousel after pop-out opened from carousel)
 */
function showCarouselOverlay(overlay, context) {
    requestAnimationFrame(() => {
        overlay.style.opacity = '1';
        overlay.style.pointerEvents = 'auto';
        overlay.classList.add('active');
        currentCarousel = overlay;

        if (context.isOverlay) {
            document.body.style.overflow = 'hidden';
        }
    });
}

function ucSummonCarousel(context) {
    // console.log('Drinks Plugin: ucSummonCarousel called with context:', context);
    // Close any existing pop-out lightbox if requested
    if (context.closePopOut && currentDrinksContentLightbox) {
        closeDrinksContentLightbox();
    }
    
    // Get the carousel overlay
    const overlay = document.getElementById('drinks-carousel-overlay');
    if (!overlay) {
        // console.error('Drinks Plugin: Carousel overlay not found in DOM');
        return;
    }
    
    // Move overlay into specified element for inline display (search page)
    if (context.moveToElement) {
        context.moveToElement.appendChild(overlay);
    }

    const preferPopOutIfSingle = !!context.preferPopOutIfSingle;

    // Load carousel images with specified parameters
    loadCarouselImages(
        overlay, 
        context.matchTerm || '', 
        context.filterTerm || '', 
        context.container || null,
        context.numSlides || null,
        {
            preferPopOutIfSingle,
            onShowCarousel: () => showCarouselOverlay(overlay, context)
        }
    );
    
    updateCarouselSeeMoreButton(overlay, !!context.showSeeMore);

    // Defer showing until results arrive when a single hit may become a pop-out
    if (!preferPopOutIfSingle) {
        showCarouselOverlay(overlay, context);
    }
}

/**
 * Show or hide the carousel "See More" button
 */
function updateCarouselSeeMoreButton(overlay, show) {
    const seeMoreButton = overlay.querySelector('.drinks-carousel-see-more');
    if (seeMoreButton) {
        seeMoreButton.style.display = show ? '' : 'none';
    }
}


/**
 * Handle keyboard events
 */
function handleLightboxKeydown(event) {
    if (!currentLightbox) return;

    if (event.key === 'Escape') {
        closeLightbox();
    }
}

/**
 * Handle touch events for mobile
 */
function handleLightboxTouch(event) {
    if (!currentLightbox) return;

    // Close on tap outside image
    if (event.target === currentLightbox) {
        closeLightbox();
    }
}

/**
 * Open lightbox
 */
    function openLightbox(img, container) {
        if (isAnimating) return;

        // ////console.log('Drinks Plugin: Opening lightbox for image:', img.src);

    // Get image data
    const src = img.src;
    const alt = img.alt || '';
    let caption = '';

    // Get caption if it exists
    const figcaption = container.querySelector('figcaption');
    if (figcaption) {
        caption = figcaption.textContent;
    }

    // Create overlay
    const overlay = createLightboxOverlay(src, alt, caption);
    document.body.appendChild(overlay);

    const lightboxImg = overlay.querySelector('.drinks-lightbox-image');
    if (lightboxImg) {
        applyLightboxPhotoBorder(lightboxImg, img);
    }
    
    // Show lightbox
    requestAnimationFrame(() => {
        overlay.classList.add('active');
        currentLightbox = overlay;
        document.body.style.overflow = 'hidden';
    });
}

/**
 * Open cocktail pop-out drinks content lightbox
 * Modified for two-level pop-out system: pop-out -> carousel
 */
function openCocktailPopOutLightbox(img, container, options = {}) {
    //console.log('Drinks Plugin: openCocktailPopOutLightbox');
    // Extract image ID from class name (wp-image-123) or data attributes
    let imageId = img.dataset.id || img.getAttribute('data-id') || '';
    if (!imageId) {
        // Try to extract from class name like "wp-image-123"
        const classMatch = img.className.match(/wp-image-(\d+)/);
        if (classMatch) {
            imageId = classMatch[1];
        }
    }
    
    const imageSrc = img.src;
    const imageAlt = img.alt || 'Drink Image';
    
    // Create drinks content pop-out overlay
    const overlay = createDrinksContentLightboxOverlay(imageSrc, imageAlt);
    if (options.showSeeMoreOnCarousel) {
        overlay.dataset.showSeeMoreOnCarousel = 'true';
    }
    document.body.appendChild(overlay);
    
    // Load drink content for lightbox
    // Pass container so click handlers can be set up after content loads
    loadDrinksForContentLightbox(overlay, imageId, img, container);
    
    // Show pop-out
    requestAnimationFrame(() => {
        overlay.classList.add('active');
        currentDrinksContentLightbox = overlay;
        document.body.style.overflow = 'hidden';
    });
}

/**
 * True when this pop-out was opened from a carousel slide (level-2 flow).
 */
function popOutShouldShowSeeMoreOnCarousel(overlay) {
    return overlay?.dataset?.showSeeMoreOnCarousel === 'true';
}

/**
 * Close pop-out and open carousel; See More if pop-out came from carousel.
 */
function summonCarouselFromPopOut(overlay, context) {
    const showSeeMore = popOutShouldShowSeeMoreOnCarousel(overlay);
    closeDrinksContentLightbox();
    setTimeout(() => {
        ucSummonCarousel({ ...context, showSeeMore });
    }, 100);
}

/**
 * Resolve a drink post URL from a pop-out element (image or title).
 * Prefers root-relative data-drink-url from PHP; falls back to homeUrl + path.
 */
function getDrinkPostUrl(element) {
    const url = element?.getAttribute('data-drink-url');
    if (!url) {
        return null;
    }
    if (/^https?:\/\//i.test(url) || url.startsWith('/')) {
        return url.split('#')[0];
    }
    const homeUrl = window.drinksPluginConfig?.homeUrl || '/';
    return homeUrl.replace(/\/$/, '') + '/' + url.replace(/^\//, '').split('#')[0];
}

function drinkCommentsUrl(postUrl) {
    if (!postUrl) {
        return '';
    }
    return postUrl.split('#')[0] + '#reply-title';
}

/**
 * Navigate to the drink post page for a pop-out image or title click.
 * Ul filter links still open filtered carousels via document PRIORITY 2.
 */
function navigateToDrinkPost(element) {
    const url = getDrinkPostUrl(element);
    if (url) {
        window.location.href = url;
    }
}

function setupPopOutToCarouselClick(overlay) {
    const popoutImage = overlay.querySelector('.drinks-content-popout img');
    const popoutH1 = overlay.querySelector('.drinks-content-popout h1');
    
    if (popoutImage) {
        popoutImage.style.cursor = 'pointer';
        popoutImage.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            navigateToDrinkPost(popoutImage);
        });
    }
    
    if (popoutH1) {
        popoutH1.style.cursor = 'pointer';
        popoutH1.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            navigateToDrinkPost(popoutH1);
        });
    }
}

/**
 * Close lightbox
 */
    function closeLightbox() {
        if (!currentLightbox || isAnimating) return;

        // ////console.log('Drinks Plugin: Closing lightbox');

    isAnimating = true;
    currentLightbox.classList.remove('active');
    document.body.style.overflow = '';

    setTimeout(() => {
        if (currentLightbox && currentLightbox.parentNode) {
            currentLightbox.parentNode.removeChild(currentLightbox);
        }
        currentLightbox = null;
        isAnimating = false;
    }, 300);
}

/**
 * Close drinks content lightbox
 */
function closeDrinksContentLightbox() {
    // ////console.log('Drinks Plugin (closeDrinksContentLightbox): closeDrinksContentPopOut called');
    // ////console.log('Drinks Plugin (closeDrinksContentLightbox): Current pop-out lightbox:', currentDrinksContentLightbox);
    
    if (!currentDrinksContentLightbox) {
        // ////console.log('Drinks Plugin (closeDrinksContentLightbox): No current lightbox to close');
        return;
    }

    stopPopoutImageCycle(currentDrinksContentLightbox);
    unbindPopoutPortraitViewportFit(currentDrinksContentLightbox);

    // ////console.log('Drinks Plugin (closeDrinksContentLightbox): Removing active class and closing pop-out');
    currentDrinksContentLightbox.classList.remove('active');
    document.body.style.overflow = '';
    
    setTimeout(() => {
        if (currentDrinksContentLightbox && currentDrinksContentLightbox.parentNode) {
            // ////console.log('Drinks Plugin (closeDrinksContentLightbox): Removing pop-out from DOM');
            currentDrinksContentLightbox.parentNode.removeChild(currentDrinksContentLightbox);
        }
        currentDrinksContentLightbox = null;
        // ////console.log('Drinks Plugin (closeDrinksContentLightbox): Pop-out closed successfully');
    }, 300);
}

/**
 * Create lightbox overlay
 */
function createLightboxOverlay(src, alt, caption) {
    const overlay = document.createElement('div');
    // console.log("createLightboxOverlay initializes HTML    ");
    overlay.className = 'drinks-lightbox-overlay';
    overlay.innerHTML = `
        <div class="drinks-lightbox-content">
            <button class="drinks-lightbox-close" aria-label="Close lightbox">&times;</button>
            <img class="drinks-lightbox-image" src="${src}" alt="${alt}" />
            ${caption ? `<div class="drinks-lightbox-caption">${caption}</div>` : ''}
        </div>
    `;

    // Add close button handler
    const closeButton = overlay.querySelector('.drinks-lightbox-close');
    closeButton.addEventListener('click', closeLightbox);

    // Add click outside to close
    overlay.addEventListener('click', (e) => {
        if (e.target === overlay) {
            closeLightbox();
        }
    });

    return overlay;
}

/**
 * Create drinks content lightbox overlay
 */
function createDrinksContentLightboxOverlay(initialImageSrc, initialImageAlt) {
    const overlay = document.createElement('div');
    // Keep existing class for styling, add specific pop-out class for clarity
    // Prefer pop-out/lightbox class, keep jetpack class only for legacy styles if present elsewhere
    overlay.className = 'drinks-lightbox-overlay drinks-popout-overlay';
    overlay.innerHTML = `
        <div class="drinks-lightbox-content drinks-popout-content">
            <div class="drinks-lightbox-header drinks-popout-header">
                <div class="drinks-popout-header-actions">
                    <button type="button" class="drinks-lightbox-close" aria-label="Close pop-out">&times;</button>
                    <a class="drinks-carousel-comments" hidden>Comments?</a>
                </div>
            </div>
            <div class="drinks-lightbox-body drinks-popout-body">
                <div class="drinks-content-popout" id="drinks-content-popout">
                    <div class="drink-content-slide active" id="initial-drink-content">
                        <!-- Initial drink content will be loaded here -->
                        <div class="drink-content-loading">
                            <div class="drink-content-loading-spinner"></div>
                            Loading drink content...
                        </div>
                        
                        <!-- Navigation controls -->
                        <div class="drinks-content-navigation">
                            <button class="drinks-content-prev" aria-label="Previous drink">&larr;</button>
                            <button class="drinks-content-next" aria-label="Next drink">&rarr;</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Add event listeners
    const closeButton = overlay.querySelector('.drinks-lightbox-close');
    if (closeButton) {
        // ////console.log('Drinks Plugin (setupLightboxForImages): Close button found, adding click listener');
        closeButton.addEventListener('click', (e) => {
            // ////console.log('Drinks Plugin (setupLightboxForImages): Close button clicked');
            e.preventDefault();
            e.stopPropagation();
            closeDrinksContentLightbox();
        });
    } else {
        // console.error('Drinks Plugin (setupLightboxForImages): Close button not found in overlay');
    }

    overlay.addEventListener('click', (e) => {
        const eventEl = e.target instanceof Element ? e.target : e.target && e.target.parentElement;
        const commentsLink = eventEl && eventEl.closest('a.drinks-carousel-comments');
        const commentsHref = commentsLink && commentsLink.getAttribute('href');
        if (commentsHref) {
            e.preventDefault();
            e.stopPropagation();
            window.location.assign(commentsHref);
            return;
        }
        if (e.target === overlay) {
            closeDrinksContentLightbox();
        }
    }, true);
    
    return overlay;
}

/**
 * Setup lightbox for existing images
 */
    function setupLightboxForImages() {
        const images = document.querySelectorAll('[data-wp-lightbox] img');
        // ////console.log('Drinks Plugin: Found', images.length, 'lightbox images');
    
    images.forEach(img => {
        // Images are already wrapped in containers with data-wp-lightbox
        // Just ensure they have proper styling
        const container = img.closest('[data-wp-lightbox]');
        if (container) {
            container.style.cursor = 'pointer';
        }
    });
}

/**
 * Setup cocktail features for existing images
 */
function setupCocktailFeaturesForImages() {
    const cocktailPopOutContainers = document.querySelectorAll('[data-cocktail-pop-out="true"]');
    cocktailPopOutContainers.forEach(container => {
        container.style.cursor = 'pointer';
        // ////console.log('Drinks Plugin (initLightbox): Set cursor pointer on cocktail pop-out container');
    });

    const cocktailCarouselContainers = document.querySelectorAll('[data-cocktail-carousel="true"]');
    cocktailCarouselContainers.forEach(container => {
        container.style.cursor = 'pointer';
        // ////console.log('Drinks Plugin (initLightbox): Set cursor pointer on cocktail carousel container');
    });
}

/**
 * Setup lightbox observer for dynamically added content
 */
function setupLightboxObserver() {
    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            if (mutation.addedNodes.length > 0) {
                mutation.addedNodes.forEach((node) => {
                    if (node.nodeType === 1 && node.querySelector) {
                        const lightboxImages = node.querySelectorAll('[data-wp-lightbox] img');
                        lightboxImages.forEach(img => {
                            const container = img.closest('[data-wp-lightbox]');
                            if (container) {
                                container.style.cursor = 'pointer';
                            }
                        });
                    }
                });
            }
        });
    });

    observer.observe(document.body, {
        childList: true,
        subtree: true
    });
}

/**
 * Load drinks for content lightbox
 */
function popoutImageMatchOptions(overlay, extra = {}) {
    if (overlay && !overlay._imageMatchQueueKey) {
        overlay._imageMatchQueueKey = 'popout-' + String(Date.now());
    }
    return {
        queueKey: overlay?._imageMatchQueueKey,
        ...extra
    };
}

function setupPopoutImageCycle(overlay) {
    const matching = window.cocktailImagesMatching;
    if (!matching?.startMatchedImageCycle) {
        return;
    }

    stopPopoutImageCycle(overlay);

    const popoutImg = overlay.querySelector('.drinks-content-popout img');
    if (!popoutImg) {
        return;
    }

    overlay._popoutCycleGuard = { busy: false };

    overlay._popoutImageCycleStop = matching.startMatchedImageCycle(popoutImg, popoutImageMatchOptions(overlay, {
        intervalMs: matching.POPOUT_CYCLE_MS,
        getImg: () => overlay.querySelector('.drinks-content-popout img'),
        guard: overlay._popoutCycleGuard
    }));
}

function triggerPopoutImageShuffle(overlay) {
    const matching = window.cocktailImagesMatching;
    const guard = overlay?._popoutCycleGuard;
    const popoutImg = overlay?.querySelector('.drinks-content-popout img');

    if (!matching?.cycleMatchedImage || !popoutImg || guard?.busy) {
        return;
    }

    if (overlay && !overlay._popoutCycleGuard) {
        overlay._popoutCycleGuard = { busy: false };
    }

    overlay._popoutCycleGuard.busy = true;

    matching.cycleMatchedImage(popoutImg, popoutImageMatchOptions(overlay, {
        figure: popoutImg.closest('figure'),
        fadeMs: matching.SHUFFLE_FADE_MS,
        holdMs: matching.SHUFFLE_HOLD_MS
    })).finally(() => {
        if (overlay._popoutCycleGuard) {
            overlay._popoutCycleGuard.busy = false;
        }
        applyPopoutPortraitLandscape(overlay);
        fitPopoutPortraitLayout(overlay);
    });
}

function updateLightboxCommentsLink(overlay) {
    const commentsLink = overlay?.querySelector('a.drinks-carousel-comments');
    if (!commentsLink) {
        return;
    }

    let url = null;
    if (overlay.id === 'drinks-carousel-overlay' || overlay.classList.contains('jetpack-carousel-lightbox-overlay')) {
        url = getDrinkPostUrl(getActiveCarouselSlideImage(overlay));
    } else {
        url = getDrinkPostUrl(overlay.querySelector('.drinks-content-popout img'))
            || getDrinkPostUrl(overlay.querySelector('.drinks-content-popout h1'));
    }
    url = drinkCommentsUrl(url);

    if (url) {
        commentsLink.setAttribute('href', url);
        commentsLink.hidden = false;
        commentsLink.setAttribute('aria-hidden', 'false');
    } else {
        commentsLink.removeAttribute('href');
        commentsLink.hidden = true;
        commentsLink.setAttribute('aria-hidden', 'true');
    }
}

function updateCarouselCommentsLink(overlay) {
    updateLightboxCommentsLink(overlay);
}

function getActiveCarouselSlideImage(overlay) {
    const slideshowContainer = overlay?.querySelector('.wp-block-jetpack-slideshow_container');
    const swiper = slideshowContainer?.swiper;

    if (swiper?.slides?.length) {
        const activeSlide = swiper.slides[swiper.activeIndex];
        const activeImg = activeSlide?.querySelector('img');
        if (activeImg) {
            return activeImg;
        }
    }

    return overlay?.querySelector('.wp-block-jetpack-slideshow_slide.swiper-slide-active img')
        || overlay?.querySelector('.wp-block-jetpack-slideshow_slide img')
        || null;
}

function triggerCarouselImageShuffle(overlay) {
    const matching = window.cocktailImagesMatching;
    if (!overlay._carouselShuffleGuard) {
        overlay._carouselShuffleGuard = { busy: false };
    }
    const guard = overlay._carouselShuffleGuard;
    const slideImg = getActiveCarouselSlideImage(overlay);

    if (!matching?.cycleMatchedImage || !slideImg || guard.busy) {
        return;
    }

    guard.busy = true;
    const figure = slideImg.closest('figure');

    matching.cycleMatchedImage(slideImg, {
        figure,
        fadeMs: matching.SHUFFLE_FADE_MS,
        holdMs: matching.SHUFFLE_HOLD_MS
    }).finally(() => {
        guard.busy = false;
        if (slideImg && figure && typeof window.drinksPluginStyling?.ucPortraitLandscape === 'function') {
            window.drinksPluginStyling.ucPortraitLandscape(slideImg, figure);
        }
    });
}

function stopPopoutImageCycle(overlay) {
    if (overlay?._popoutImageCycleStop) {
        overlay._popoutImageCycleStop();
        overlay._popoutImageCycleStop = null;
    }
}

function shouldSkipOrientationDetection(imageElement) {
    if (!imageElement || imageElement.tagName !== 'IMG') {
        return true;
    }

    const skipSelectors = [
        '.pop-off',
        '.wp-block-gallery',
        // Gallery has its own sizing; global .portrait/.landscape + aspect-ratio
        // letterboxes category-bordered tiles (side gaps inside the border).
        '.gallery-drink-item',
        '.uc-drink-gallery-grid',
        '.drinks-content-popout',
        '.drinks-popout-overlay',
        '.jetpack-carousel-lightbox-overlay',
        '.wp-block-media-text__media',
        '.biographies',
    ];

    return skipSelectors.some((selector) => imageElement.closest(selector));
}

function cleanupSkippedOrientationClasses(imageElement) {
    const container = imageElement?.closest('figure') || imageElement?.closest('.wp-block-image');
    if (!container) {
        return;
    }

    container.classList.remove('portrait', 'landscape');
    imageElement.removeAttribute('width');
    imageElement.removeAttribute('height');
    // Keep primary-frame aspect from applyDrinkImageBorderFrame (data-orig-size).
    // Clearing it lets a portrait srcset candidate resize the bordered box.
    if (imageElement.getAttribute('data-uc-primary-frame') !== '1') {
        imageElement.style.aspectRatio = '';
    }
}

function syncImageAspectBox(imageElement) {
    if (!imageElement || imageElement.tagName !== 'IMG') {
        return;
    }

    // Primary drink frame is locked to data-orig-size (category border box).
    // Do not replace it with the loaded srcset candidate's natural ratio —
    // that reshapes the bordered box and reintroduces side letterboxing.
    if (imageElement.getAttribute('data-uc-primary-frame') === '1') {
        const border = imageElement.style.border;
        if (border) {
            applyDrinkImageBorderFrame(imageElement, border);
        }
        return;
    }

    const nw = imageElement.naturalWidth;
    const nh = imageElement.naturalHeight;
    if (!nw || !nh) {
        return;
    }

    imageElement.removeAttribute('width');
    imageElement.removeAttribute('height');
    imageElement.style.aspectRatio = `${nw} / ${nh}`;
}

function runWhenImageReady(imageElement, callback) {
    if (imageElement.complete && imageElement.naturalWidth && imageElement.naturalHeight) {
        callback();
        return;
    }

    imageElement.addEventListener('load', callback, { once: true });
}

function applyPopoutPortraitLandscape(overlay) {
    const popoutImg = overlay.querySelector('.drinks-content-popout img');
    if (!popoutImg) {
        return;
    }

    runWhenImageReady(popoutImg, () => syncImageAspectBox(popoutImg));
}

function finalizePopoutContent(overlay, sourceImg, container) {
    addDrinksContentNavigation(overlay);
    setupPopOutToCarouselClick(overlay);
    updateLightboxCommentsLink(overlay);
    fitPopoutPortraitLayout(overlay);
    bindPopoutPortraitViewportFit(overlay);
}

function loadDrinksForContentLightbox(overlay, excludeImageId, img, container) {
    const contentContainer = overlay.querySelector('#drinks-content-popout');
    if (!contentContainer) {
        // console.error('Drinks Plugin: No drinks content container found');
        return;
    }
    
    // ////console.log('Drinks Plugin (loadDrinksContent): Starting to load drinks content for pop-out...');
    // ////console.log('Drinks Plugin (loadDrinksContent): Exclude ID:', excludeImageId);
    
    // Show loading state
    const loadingElement = contentContainer.querySelector('.drink-content-loading');
    if (loadingElement) {
        loadingElement.innerHTML = '<div class="drink-content-loading-spinner"></div>Loading drink content...';
    }
    
    // Make AJAX call to get drink content
    const formData = new FormData();
    formData.append('action', 'get_drink_content');
    formData.append('image_id', excludeImageId);
    
    // Use localized WordPress AJAX URL
    const ajaxUrl = window.drinksPluginAjax ? window.drinksPluginAjax.ajaxurl : '/wp-admin/admin-ajax.php';
    // ////console.log('Drinks Plugin (loadDrinksContent): Using AJAX URL for pop-out:', ajaxUrl);
    
    fetch(ajaxUrl, {
        method: 'POST',
        body: formData
    })
    .then(response => {
        // ////console.log('Drinks Plugin (loadDrinksContent): AJAX response status:', response.status);
        return response.json();
    })
    .then(data => {
        // ////console.log('Drinks Plugin (loadDrinksContent): AJAX response data (pop-out):', data);
        
        // Remove loading state
        const loadingElement = contentContainer.querySelector('.drink-content-loading');
        if (loadingElement) {
            loadingElement.remove();
        }
        
        if (data.success && data.data) {
            contentContainer.innerHTML = data.data;
            ucStyleLightBoxesByPageID(img);
            applyPopoutPortraitLandscape(overlay);
            finalizePopoutContent(overlay, img, container);
            setupPopoutImageCycle(overlay);
        } else {
            // ////console.log('Drinks Plugin (loadDrinksContent): No drink content found in pop-out response');
            contentContainer.innerHTML = '<div class="drink-content-error">No drink content available</div>';
        }
        
        // ////console.log('Drinks Plugin (loadDrinksContent): Drink content loaded successfully (pop-out)');
    })
    .catch(error => {
        // console.error('Drinks Plugin: Error loading drinks content:', error);
        const loadingElement = contentContainer.querySelector('.drink-content-loading');
        if (loadingElement) {
            loadingElement.innerHTML = '<div class="drink-content-error">Error loading drink content</div>';
        }
    });
}

/**
 * Add navigation event listeners for drinks content
 */
function addDrinksContentNavigation(overlay) {
    const prevButton = overlay.querySelector('.drinks-content-prev');
    const nextButton = overlay.querySelector('.drinks-content-next');
    
    if (prevButton) {
        prevButton.addEventListener('click', () => {
            // ////console.log('Drinks Plugin (addDrinksContentNavigation): Previous button clicked');
            // TODO: Implement previous drink navigation
        });
    }
    
    if (nextButton) {
        nextButton.addEventListener('click', () => {
            // ////console.log('Drinks Plugin (addDrinksContentNavigation): Next button clicked');
            // TODO: Implement next drink navigation
        });
    }
}

/**
 * Test function for drinks content lightbox
 */
function testDrinksContent() {
    // ////console.log('Drinks Plugin (testDrinksContent): Testing drinks content lightbox system...');
    // ////console.log('Drinks Plugin (testDrinksContent): Global object available:', !!window.drinksPluginDrinksContent);
    // ////console.log('Drinks Plugin (testDrinksContent): Current drinks content lightbox:', currentDrinksContentLightbox);
    
    const containers = document.querySelectorAll('[data-cocktail-pop-out="true"]');
    // ////console.log('Drinks Plugin (testDrinksContent): Found', containers.length, 'cocktail-pop-out containers');
    
    if (containers.length > 0) {
        // ////console.log('Drinks Plugin (testDrinksContent): First container:', containers[0]);
        // ////console.log('Drinks Plugin (testDrinksContent): First container classes:', containers[0].className);
    }
    
    return {
        containers: containers.length,
        lightbox: !!currentDrinksContentLightbox,
        global: !!window.drinksPluginPopOut
    };
}

/**
 * Setup event listeners for pre-existing carousel overlay
 */
function setupCarouselOverlay() {
    const overlay = document.getElementById('drinks-carousel-overlay');
    if (!overlay) {
        // console.error('Drinks Plugin: Carousel overlay not found in DOM');
        return;
    }

    // Ensure overlay is a direct child of body and paints above page content (.pop-off is z-index: 5)
    if (overlay.parentElement !== document.body) {
        document.body.appendChild(overlay);
    }
    
    // Add event listeners
    const closeButton = overlay.querySelector('.jetpack-carousel-lightbox-close');
    if (closeButton) {
        closeButton.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            closeCarousel();
        });
    }

    // Add "See More" button handler
    const seeMoreButton = overlay.querySelector('.drinks-carousel-see-more');
    if (seeMoreButton) {
        seeMoreButton.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            handleSeeMoreClick();
        });
    }
    
    // "Comments?" must navigate to the drink post (capture beats slide/pop-out handlers)
    overlay.addEventListener('click', (e) => {
        const eventEl = e.target instanceof Element ? e.target : e.target && e.target.parentElement;
        const commentsLink = eventEl && eventEl.closest('a.drinks-carousel-comments');
        const commentsHref = commentsLink && commentsLink.getAttribute('href');
        if (commentsHref) {
            e.preventDefault();
            e.stopPropagation();
            window.location.assign(commentsHref);
            return;
        }
        if (e.target === overlay) {
            closeCarousel();
        }
    }, true);
}

/**
 * Close carousel
 */
function closeCarousel() {
    // ////console.log('Drinks Plugin (closeCarousel): closeCarousel called');
    // ////console.log('Drinks Plugin (closeCarousel): Current carousel:', currentCarousel);
    
    // If currentCarousel not tracked, find active overlay in DOM
    let carouselToClose = currentCarousel;
    if (!carouselToClose) {
        carouselToClose = document.querySelector('.jetpack-carousel-lightbox-overlay.active');
        // ////console.log('Drinks Plugin (closeCarousel): Found active overlay in DOM:', !!carouselToClose);
    }
    
    if (!carouselToClose) {
        // ////console.log('Drinks Plugin (closeCarousel): No current carousel to close');
        return;
    }
    
    // ////console.log('Drinks Plugin (closeCarousel): Removing active class and closing carousel');
    carouselToClose.classList.remove('active');
    document.body.style.overflow = '';
    
    setTimeout(() => {
        // Hide the overlay instead of removing it
        if (carouselToClose) {
            carouselToClose.style.opacity = '0';
            carouselToClose.style.pointerEvents = 'none';
            // Clear slides for next use
            const slidesContainer = carouselToClose.querySelector('#jetpack-carousel-slides');
            if (slidesContainer) {
                slidesContainer.innerHTML = '';
            }
        }
        currentCarousel = null;
        // ////console.log('Drinks Plugin (closeCarousel): Carousel closed successfully');
    }, 300);
}

/**
 * Handle "See More" button click
 * Redirects to search page with current filter term
 */
function handleSeeMoreClick() {
    
    // Close the carousel
    closeCarousel();
    
    // Build search URL using WordPress home URL (handles subdirectory installs)
    const homeUrl = window.drinksPluginConfig?.homeUrl || '/';
    const searchUrl = homeUrl + '?s=' + encodeURIComponent(currentCarouselFilterTerm || '');
    
    // console.log('Drinks Plugin: Redirecting to search page:', searchUrl);
    
    // Redirect to search page
    window.location.href = searchUrl;
}

/**
 * Load carousel images (Jetpack slideshow)
 * Mirrors PHP uc_image_carousel($match_term, $filter_term, $options)
 * @param {HTMLElement} overlay - The carousel overlay element
 * @param {string} matchTerm - Text to match for first slide (empty = no priority)
 * @param {string} filterTerm - Search term to filter drinks (empty = no filter)
 * @param {HTMLElement} container - Optional container for auto-extracting figcaption
 * 
 * Behaviors:
 * - Both empty → Random carousel
 * - matchTerm only → Matched drink first, then random
 * - filterTerm only → Filtered drinks, no priority
 * - Both → Matched drink first, then filtered drinks
 */
function loadCarouselImages(overlay, matchTerm = '', filterTerm = '', container = null, numSlides = null, options = {}) {
    const preferPopOutIfSingle = !!options.preferPopOutIfSingle;
    const onShowCarousel = typeof options.onShowCarousel === 'function' ? options.onShowCarousel : null;

    const slidesContainer = overlay.querySelector('#jetpack-carousel-slides');
    if (!slidesContainer) {
        // console.error('Drinks Plugin: No slides container found');
        return;
    }
    
    // Auto-extract figcaption if container provided and no explicit matchTerm
    // Only extract if filterTerm is also empty (to avoid setting both parameters)
    // AND not clicking from within an existing carousel (2nd level carousel)
   /*  const isInsideCarousel = container ? container.closest('#drinks-carousel-overlay') : false;
    if (!matchTerm && !filterTerm && container && !isInsideCarousel) {
        const figcaption = container.querySelector('figcaption');
        matchTerm = figcaption ? figcaption.textContent.trim() : '';
    } */
    
    // Store filter term for "See More" button
    currentCarouselFilterTerm = filterTerm;
    
    // Debug statement matching PHP format
    const matchDisplay = matchTerm || 'empty';
    const filterDisplay = filterTerm || 'empty';
    
    // Determine and log which MODE will be triggered
    if (filterTerm) {
        // console.log(`Carousel MODE 1: Filter, Parameters: matchTerm="${matchDisplay}", filterTerm="${filterDisplay}"`);
    } else if (matchTerm) {
        // console.log(`Carousel MODE 2: Match, Parameters: matchTerm="${matchDisplay}", filterTerm="${filterDisplay}"`);
    } else {
        // console.log(`Carousel MODE 3: Random, Parameters: matchTerm="${matchDisplay}", filterTerm="${filterDisplay}"`);
    }
    
    
    // Show loading state
    slidesContainer.innerHTML = '<li class="wp-block-jetpack-slideshow_slide swiper-slide"><div class="jetpack-carousel-loading"><div class="jetpack-carousel-loading-spinner"></div>Loading carousel images...</div></li>';
    
    
    // Make AJAX call to get drinks for carousel
    const formData = new FormData();
    formData.append('action', 'drinks_filter_carousel');
    formData.append('search_term', filterTerm);
    formData.append('figcaption_text', matchTerm);
    if (numSlides !== null) {
        formData.append('num_slides', numSlides);
    }
    
    // console.log('Frontend JS: AJAX params - search_term:', filterTerm, 'figcaption_text:', matchTerm, 'num_slides:', numSlides);
        
    // Use localized WordPress AJAX URL
    const ajaxUrl = window.drinksPluginAjax ? window.drinksPluginAjax.ajaxurl : '/wp-admin/admin-ajax.php';
    
    
    fetch(ajaxUrl, {
        method: 'POST',
        body: formData
    })
    .then(response => {
        return response.text();
    })
    .then(html => {

        // Replace the loading slide with the new slides
        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = html;
        
        // Log carousel result counts (header hidden from UI)
        const carouselHeader = overlay.querySelector('.jetpack-carousel-lightbox-header');
        if (carouselHeader) {
            carouselHeader.querySelectorAll('.drinks-search-results-header').forEach((el) => el.remove());
        }
        const metaMatch = html.match(/<!-- drinks-carousel-results: (\{.*?\}) -->/);
        if (metaMatch) {
            try {
                const meta = JSON.parse(metaMatch[1]);
                console.log(`Drinks Plugin carousel: ${meta.slides} of ${meta.total} (${meta.mode})`, meta);
            } catch (e) {
                console.log('Drinks Plugin carousel results meta:', metaMatch[1]);
            }
        }
        
        const newSlides = tempDiv.querySelectorAll('li'); //count the li from html response
        
        // console.log('Frontend JS: Received ' + newSlides.length + ' slides from PHP backend');

        // Search bar: one match → drink details pop-out instead of a 1-slide carousel
        if (preferPopOutIfSingle && newSlides.length === 1) {
            const slide = newSlides[0];
            const img = slide.querySelector('img');
            if (img) {
                slidesContainer.innerHTML = '';
                openCocktailPopOutLightbox(img, slide);
                return;
            }
        }
        
        // Error handling: No results found - show 404 content inside carousel
        if (newSlides.length === 0) {
            const notFoundHtml = window.drinksPluginConfig?.notFoundHtml || 
                '<h1>404</h1><p>Content Missing</p>';
            slidesContainer.innerHTML = `
                <li class="wp-block-jetpack-slideshow_slide swiper-slide drinks-404-slide">
                    <div class="drinks-404-content">
                        ${notFoundHtml}
                        ${filterTerm ? '<p class="has-text-align-center">No results found for: <strong>' + filterTerm + '</strong></p>' : ''}
                    </div>
                </li>
            `;
            
            console.log('Drinks Plugin carousel: 0 results', { filterTerm, matchTerm });

            if (onShowCarousel) {
                onShowCarousel();
            }
            
            return;
        }

        if (onShowCarousel) {
            onShowCarousel();
        }
        
        // Get Swiper instance before clearing
        const slideshowContainer = overlay.querySelector('.wp-block-jetpack-slideshow_container');
        const swiper = slideshowContainer?.swiper;
        
        // Always clear the container directly first to remove loading spinner
        // This ensures any DOM elements (like loading spinner) that aren't tracked by Swiper are removed
        slidesContainer.innerHTML = '';
        
        // If Swiper exists, also clear its internal slide tracking
        if (swiper) {
            swiper.removeAllSlides();
        }
        
        // Add all new slides to the DOM
        newSlides.forEach((slide, index) => {
            slidesContainer.appendChild(slide.cloneNode(true));
        });
        
        // Apply dynamic styling to carousel slides based on drink categories
        ucStyleLightBoxesByPageID(container?.querySelector('img') || document.querySelector('img'));

        // Set portrait/landscape classes and sync width/height from loaded images
        applyCarouselSlideOrientation(overlay);

        if (typeof window.ucNormalizeDrinkCaptions === 'function') {
            window.ucNormalizeDrinkCaptions(overlay);
        }
        
        // Initialize Jetpack slideshow functionality
        initializeJetpackSlideshow(overlay);
        updateCarouselCommentsLink(overlay);
        
        // ////console.log('Drinks Plugin (loadCarouselImages): Jetpack carousel loaded with', slidesContainer.children.length, 'slides');
    })
    .catch(error => {
        // console.error('Drinks Plugin: Error loading carousel images:', error);

        if (onShowCarousel) {
            onShowCarousel();
        }
        
        // If filterTerm was used (search mode), redirect to default search page
        if (filterTerm) {
            const loadingSlide = slidesContainer.querySelector('.jetpack-carousel-loading');
            if (loadingSlide) {
                loadingSlide.innerHTML = '<div class="jetpack-carousel-loading">Error loading drinks. Redirecting to search page...</div>';
            }
            setTimeout(() => {
                closeCarousel();
                window.location.href = '/?s=' + encodeURIComponent(filterTerm);
            }, 1500);
        } else {
            // No filterTerm - show error message only
            const loadingSlide = slidesContainer.querySelector('.jetpack-carousel-loading');
            if (loadingSlide) {
                loadingSlide.innerHTML = '<div class="jetpack-carousel-loading">Error loading carousel images</div>';
            }
        }
    });
}

/**
 * Apply orientation classes and dimension attributes to carousel slide images
 */
function applyCarouselSlideOrientation(overlay) {
    const slideImages = overlay.querySelectorAll('.wp-block-jetpack-slideshow_slide img');
    slideImages.forEach((img) => {
        ucPortraitLandscape(img);
    });
}

/**
 * Re-bind Swiper navigation after slides/loop change so prev works on first slide
 */
function refreshCarouselNavigation(swiper, overlay) {
    if (!swiper || !overlay) {
        return;
    }

    const slideshowContainer = overlay.querySelector('.wp-block-jetpack-slideshow_container');
    const prevEl = slideshowContainer?.querySelector('.swiper-button-prev, .wp-block-jetpack-slideshow_button-prev');
    const nextEl = slideshowContainer?.querySelector('.swiper-button-next, .wp-block-jetpack-slideshow_button-next');

    if (!prevEl || !nextEl) {
        return;
    }

    swiper.params.navigation = {
        nextEl,
        prevEl,
        disabledClass: 'swiper-button-disabled',
    };

    if (swiper.navigation) {
        swiper.navigation.destroy();
        swiper.navigation.init();
        swiper.navigation.update();
    }
}

/**
 * Initialize/Update Jetpack slideshow after loading new slides
 * Jetpack initializes the carousel automatically at page load
 * This function just updates Swiper when new slides are loaded
 */
function initializeJetpackSlideshow(overlay) {    
    const slideshowContainer = overlay.querySelector('.wp-block-jetpack-slideshow_container');
    
    // Jetpack initializes Swiper at page load
    // Just update it with the new slides
    if (slideshowContainer && slideshowContainer.swiper) {
        const swiper = slideshowContainer.swiper;
        
        // Disable the auto-swipe on re-initialization (see any new Swiper)
        swiper.params.autoplay = {
            delay: 3000,
            disableOnInteraction: true,
            enabled: false,
            // ... other properties
        }
        
        // Important: Destroy loop before updating to prevent DOM manipulation issues
        if (swiper.params.loop) {
            swiper.loopDestroy();
        }
        
        // Update Swiper to recognize new slides
        swiper.update();
        
        const slidesWrapper = slideshowContainer.querySelector('.swiper-wrapper');
        const slidesCount = slidesWrapper
            ? slidesWrapper.querySelectorAll('.swiper-slide:not(.swiper-slide-duplicate)').length
            : 0;

        if (slidesCount > 1) {
            swiper.params.loop = true;
            swiper.params.loopedSlides = slidesCount;
            swiper.params.loopAdditionalSlides = 1;
            swiper.loopCreate();
        } else {
            swiper.params.loop = false;
        }

        // Force Swiper to recalculate dimensions and rendering
        swiper.updateSize();
        swiper.updateSlides();
        swiper.updateProgress();
        swiper.updateSlidesClasses();

        refreshCarouselNavigation(swiper, overlay);
        
        // Configure custom pagination to show correct slide numbers
        if (swiper.params.pagination && swiper.params.pagination.el) {
            // Helper function to update pagination display
            const updatePaginationDisplay = () => {
                const paginationEl = overlay.querySelector('.swiper-pagination-custom');
                if (!paginationEl) return;
                
                const totalSlides = slidesCount;
                const currentSlide = (swiper.params.loop ? swiper.realIndex : swiper.activeIndex) + 1;
                
                paginationEl.textContent = currentSlide + '/' + totalSlides;
            };
            
            // Set up custom pagination formatter (for Swiper's built-in pagination)
            swiper.params.pagination.renderCustom = function(swiperInstance, current, total) {
                const realCurrent = swiperInstance.params.loop ? swiperInstance.realIndex + 1 : current;
                return realCurrent + '/' + slidesCount;
            };
            
            // Force pagination update on initialization
            swiper.params.pagination.type = 'custom';
            
            // Listen for slide changes to update pagination
            swiper.on('slideChange', updatePaginationDisplay);
            swiper.on('slideChange', () => updateCarouselCommentsLink(overlay));
            
            // Initialize pagination immediately
            if (swiper.pagination) {
                swiper.pagination.render();
                swiper.pagination.update();
            }
        }
        
        if (swiper.params.loop) {
            swiper.slideToLoop(0, 0);
        } else {
            swiper.slideTo(0, 0);
        }
        
        // Final update to ensure everything is rendered
        requestAnimationFrame(() => {
            swiper.update();
            refreshCarouselNavigation(swiper, overlay);
            applyCarouselSlideOrientation(overlay);
            
            // Update pagination using the custom formatter
            if (swiper.pagination) {
                swiper.pagination.render();
                swiper.pagination.update();
            }
        });
    } else {
        // Swiper not initialized yet (e.g., search page) - manually initialize it
        // console.log('Drinks Plugin: Swiper not found, initializing manually');
        
        if (!slideshowContainer) {
            // console.error('Drinks Plugin: Slideshow container not found');
            return;
        }
        
        // Check if Swiper library is available
        if (typeof Swiper === 'undefined') {
            // console.error('Drinks Plugin: Swiper library not loaded');
            return;
        }
        
        const slidesWrapper = slideshowContainer.querySelector('.swiper-wrapper');
        const slidesCount = slidesWrapper ? slidesWrapper.children.length : 0;

        const loopConfig = slidesCount > 1
            ? { loop: true, loopedSlides: slidesCount, loopAdditionalSlides: 1 }
            : { loop: false };
        
        // Initialize Swiper with Jetpack-like configuration
        const swiper = new Swiper(slideshowContainer, {
            effect: 'slide',
            autoplay: false,  // Add this to the config object
            grabCursor: true,
            ...loopConfig,
            navigation: {
                nextEl: slideshowContainer.querySelector('.swiper-button-next'),
                prevEl: slideshowContainer.querySelector('.swiper-button-prev'),
            },
            pagination: {
                el: slideshowContainer.querySelector('.swiper-pagination'),
                type: 'custom',
                clickable: true,
                renderCustom: function(swiperInstance, current, total) {
                    const realCurrent = swiperInstance.params.loop ? swiperInstance.realIndex + 1 : current;
                    return realCurrent + '/' + slidesCount;
                }
            },
            keyboard: {
                enabled: true,
            },
            a11y: {
                enabled: true,
            },
        });
        
        // Update pagination on slide change
        swiper.on('slideChange', () => {
            if (swiper.pagination) {
                swiper.pagination.render();
                swiper.pagination.update();
            }
            updateCarouselCommentsLink(overlay);
        });

        refreshCarouselNavigation(swiper, overlay);
        applyCarouselSlideOrientation(overlay);
        updateCarouselCommentsLink(overlay);
    }
}

/**
 * Add basic slideshow functionality if Jetpack is not available
 */
/* function addBasicSlideshowFunctionality(overlay) {
    //console.log('Drinks Plugin: Setting up fallback slideshow functionality...A FallBack');
    
    const slidesContainer = overlay.querySelector('.wp-block-jetpack-slideshow_swiper-wrapper');
    const slides = slidesContainer.querySelectorAll('.wp-block-jetpack-slideshow_slide');
    const prevButton = overlay.querySelector('.wp-block-jetpack-slideshow_button-prev');
    const nextButton = overlay.querySelector('.wp-block-jetpack-slideshow_button-next');
    const pagination = overlay.querySelector('.wp-block-jetpack-slideshow_pagination');
    
    // ////console.log('Drinks Plugin: Fallback - Found', slides.length, 'slides');
    
    // Start at slide 1 (index 1) because index 0 is the clone of the last slide
    // This ensures the clicked image (which should be the first real slide) is shown
    let currentSlide = 1;
    
    // Show first slide
    showSlide(currentSlide);
    
    // Previous button
    if (prevButton) {
        prevButton.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            currentSlide = (currentSlide - 1 + slides.length) % slides.length;
            showSlide(currentSlide);
        });
    }
    
    // Next button
    if (nextButton) {
        nextButton.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            currentSlide = (currentSlide + 1) % slides.length;
            showSlide(currentSlide);
        });
    }
    
    // Pagination
    if (pagination && slides.length > 1) {
        // Only create bullets for the real slides (not the clones)
        // For 5 real slides + 2 clones = 7 total, we want 5 bullets
        const realSlidesCount = slides.length - 2; // Subtract 2 clones
        for (let i = 0; i < realSlidesCount; i++) {
            const bullet = document.createElement('button');
            bullet.className = 'swiper-pagination-bullet';
            bullet.setAttribute('aria-label', `Go to slide ${i + 1}`);
            bullet.addEventListener('click', () => {
                // Map bullet index to actual slide index (accounting for clone at start)
                currentSlide = i + 1; // +1 because slide 0 is a clone
                showSlide(currentSlide);
            });
            pagination.appendChild(bullet);
        }
    }
    
    function showSlide(index) {
        // ////console.log('Drinks Plugin: Fallback - Showing slide:', index);
        slides.forEach((slide, i) => {
            if (i === index) {
                slide.style.display = 'flex';
                slide.classList.add('active');
                // ////console.log('Drinks Plugin: Added active class to slide', i);
            } else {
                slide.style.display = 'none';
                slide.classList.remove('active');
            }
        });
        
        // Update pagination if it exists
        if (pagination) {
            const bullets = pagination.querySelectorAll('.swiper-pagination-bullet');
            bullets.forEach((bullet, i) => {
                // Map slide index to bullet index (slide index - 1 because slide 0 is a clone)
                bullet.classList.toggle('swiper-pagination-bullet-active', i === (index - 1));
            });
        }
    }
    
    // ////console.log('Drinks Plugin: Fallback slideshow functionality set up successfully');
} */

/**
 * This function styles an image on any page, 
 * Based on the Category Code in the image title/alt/filename ?
 *   ** Could use an option or sister fn to style image based on current page ? 
 */

// Drink-image borders/captions: category code on the file wins, else pageID.
// Exported as drinksPluginStyling.styleImagesByPageID (not a colliding global).
function drinksStyleImagesByPageID(variableID, targetContainer) {
	
	if(!targetContainer){
		targetContainer = '.entry-content';
	}

	// Get all images within target container
	// Handle both string selectors AND HTML elements
	let imageContainer;
	if (typeof targetContainer === 'string') {
		imageContainer = document.querySelector(targetContainer);
	} else if (targetContainer instanceof HTMLElement) {
		imageContainer = targetContainer; // Already an element
	} else {
		return; // Invalid input
	}
	
	if (!imageContainer) {    //  If no target, no action. 
		return;
	}

	const images = imageContainer.querySelectorAll('img');

	images.forEach(img => {
		if (img.closest('#uc-drink-gallery, .uc-drink-gallery-grid')) {
			return;
		}

		// Extract category code from image title/alt
		const categoryCode = extractCategoryFromImage(img);
		let currentVariableID = variableID;
		
		// Override variableID with category-based styling if category detected
		if (categoryCode) {
			currentVariableID = mapCategoryCodeToVariable(categoryCode);
		}

		/* if(currentVariableID.includes("springtime")){
			currentVariableID = "summertime";
		}  */ //  (Else currentVariableID = currentVariableID as passed)

		// Compose variable names
		// Springtime drinks (SP / data-drink-category): SVG shadow purple @ 0.3 opacity
		const borderVar = isSpringtimeDrinkCategory(categoryCode, img)
			? 'medium solid var(--springtime-shadow-true-color)'
			: `var(--${currentVariableID}-border)`;
       
        
        const fontColorVar = `var(--${currentVariableID}-font-color)`;

        
        
        const shadowVar = `var(--${currentVariableID}-shadow)`;

		applyDrinkImageBorderFrame(img, borderVar);

		// 2 & 3. If image is in a figure with figcaption, style the caption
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

/**
 * Apply category border on a frame locked to the primary attachment's aspect
 * (data-orig-size), not whatever srcset candidate the browser picked.
 * Matching portrait/rotated siblings stay in srcset for fallback; object-fit:cover
 * fills the primary frame so the bordered box does not reshape or letterbox.
 */
function applyDrinkImageBorderFrame(img, borderVar) {
	if (!img || !borderVar) {
		return;
	}

	img.style.border = borderVar;
	img.style.boxSizing = 'border-box';

	const orig = (img.getAttribute('data-orig-size') || '').split(',');
	const ow = parseInt(orig[0], 10);
	const oh = parseInt(orig[1], 10);

	if (ow > 0 && oh > 0) {
		img.setAttribute('data-uc-primary-frame', '1');
		img.style.aspectRatio = `${ow} / ${oh}`;
		img.style.width = 'auto';
		img.style.height = 'auto';
		img.style.maxWidth = '100%';
		img.style.maxHeight = 'var(--drink-image-max-height, 70vh)';
		img.style.objectFit = 'cover';
		img.style.objectPosition = 'center center';
		return;
	}

	img.removeAttribute('data-uc-primary-frame');
	// No primary dimensions: keep natural box, border outside content.
	img.style.boxSizing = 'content-box';
	img.style.width = 'auto';
	img.style.height = 'auto';
	img.style.maxWidth = '100%';
	img.style.maxHeight = 'var(--drink-image-max-height, 70vh)';
	img.style.objectFit = 'initial';
}

// Function to extract category code from image title/alt/filename
function extractCategoryFromImage(img) {
	////console.log('Drinks Plugin (extractCategoryFromImage): Analyzing image:', img);
	////console.log('Drinks Plugin (extractCategoryFromImage): Image src:', img.src);
	////console.log('Drinks Plugin (extractCategoryFromImage): Image title:', img.title);
	////console.log('Drinks Plugin (extractCategoryFromImage): Image alt:', img.alt);

	// _AU-2.jpg and AU_Ginger-....jpg (prefix after a path slash)
	const categoryRe = /(?:^|[/\\]|_)(AU|RO|EV|SU|SP|FP|SO|WI)(?=[_\-./]|$)/i;
	const sources = [
		img.title || '',
		img.alt || '',
		img.src || '',
		img.currentSrc || '',
		img.getAttribute?.('srcset') || img.srcset || '',
	];

	for (const text of sources) {
		const categoryMatch = text.match(categoryRe);
		if (categoryMatch) {
			return categoryMatch[1].toUpperCase();
		}
	}

	////console.log('Drinks Plugin (extractCategoryFromImage): No category found');
	return null;
}

// Function to map category codes to variable names
function mapCategoryCodeToVariable(categoryCode) {
	const categoryMap = {
		'AU': 'autumnal',
		'RO': 'romantic',
		'EV': 'everyday',
		'SU': 'summertime',
		'SP': 'summertime', // springtime maps to summertime
		'FP': 'fireplace',
		'SO': 'special-occasion',
		'WI': 'winter'
	};

	return categoryMap[categoryCode] || 'std';
}

/** Springtime drink: filename _SP or data-drink-category. */
function isSpringtimeDrinkCategory(categoryCode, img) {
	if (categoryCode === 'SP') {
		return true;
	}
	const attr = img?.getAttribute?.('data-drink-category') || '';
	return /springtime/i.test(attr);
}

/**
 * Lightbox photo border. Springtime uses SVG shadow purple at container opacity 0.3.
 */
function applyLightboxPhotoBorder(targetImg, sourceImg) {
	if (!targetImg) {
		return;
	}
	const categoryCode = extractCategoryFromImage(sourceImg || targetImg);
	let borderVar = '';
	if (isSpringtimeDrinkCategory(categoryCode, sourceImg || targetImg)) {
		borderVar = 'medium solid var(--springtime-shadow-true-color)';
	} else if (categoryCode) {
		const variableID = mapCategoryCodeToVariable(categoryCode);
		borderVar = `var(--${variableID}-border)`;
	}
	if (!borderVar) {
		return;
	}
	// Prefer primary dims from the source attachment when the lightbox clones a different currentSrc.
	if (sourceImg && sourceImg !== targetImg) {
		const orig = sourceImg.getAttribute('data-orig-size');
		if (orig && !targetImg.getAttribute('data-orig-size')) {
			targetImg.setAttribute('data-orig-size', orig);
		}
	}
	applyDrinkImageBorderFrame(targetImg, borderVar);
}

const POPOUT_STD_SHADOW_CATEGORIES = ['summertime', 'romantic', 'winter'];

/* Align with WP core .is-stacked-on-mobile (max-width: 600px). */
const POPOUT_STACKED_MAX_WIDTH = 600;

function isPopoutStackedViewport() {
    return (
        window.matchMedia('(orientation: portrait)').matches
        || window.matchMedia(`(max-width: ${POPOUT_STACKED_MAX_WIDTH}px)`).matches
    );
}

function clearPopoutPortraitFitVars(overlay) {
    if (!overlay?.style) {
        return;
    }
    overlay.style.removeProperty('--drinks-popout-fit-image-max');
    overlay.style.removeProperty('--drinks-popout-fit-font-scale');
    overlay.style.removeProperty('--drinks-popout-safari-image-max');
    overlay.style.removeProperty('--drinks-popout-safari-font-scale');
}

/**
 * Stacked pop-out only (portrait OR ≤600px): content-first fit.
 * Metadata keeps readable type; image uses leftover budget (not a forced 50/50).
 */
function fitPopoutPortraitLayout(overlay) {
    if (!overlay) {
        return;
    }

    if (!isPopoutStackedViewport()) {
        clearPopoutPortraitFitVars(overlay);
        return;
    }

    const popout = overlay.querySelector('.drinks-content-popout');
    const mediaBlock = popout?.querySelector('.wp-block-media-text');
    const mediaEl = popout?.querySelector('.wp-block-media-text__media');
    const contentEl = popout?.querySelector('.wp-block-media-text__content');
    const img = mediaEl?.querySelector('img');
    if (!popout || !mediaBlock || !mediaEl || !contentEl || !img) {
        return;
    }

    clearPopoutPortraitFitVars(overlay);

    const setFitVars = (imgMaxPx, fontScale) => {
        const imgValue = `${Math.round(imgMaxPx)}px`;
        overlay.style.setProperty('--drinks-popout-fit-image-max', imgValue);
        overlay.style.setProperty('--drinks-popout-safari-image-max', imgValue);
        if (fontScale != null) {
            const scaleValue = Number(fontScale).toFixed(3);
            overlay.style.setProperty('--drinks-popout-fit-font-scale', scaleValue);
            overlay.style.setProperty('--drinks-popout-safari-font-scale', scaleValue);
        }
    };

    const measure = () => {
        const viewportH = window.visualViewport?.height ?? window.innerHeight;
        const overlayH = overlay.getBoundingClientRect().height;
        const panelH = overlayH > 80 ? overlayH : viewportH * 0.95;
        const headerEl = overlay.querySelector('.drinks-popout-header');
        const headerH = headerEl ? headerEl.getBoundingClientRect().height : 44;
        const budget = Math.max(240, panelH - headerH - 12);
        const stackGap = 12;
        const isWidePortrait = window.matchMedia('(min-width: 601px)').matches;
        const contentCap = budget * (isWidePortrait ? 0.42 : 0.48);
        const minFontScale = isWidePortrait ? 0.95 : 0.85;
        const minImg = isWidePortrait
            ? Math.max(220, Math.min(budget * 0.45, 420))
            : Math.max(160, Math.min(budget * 0.42, 300));

        let fontScale = 1;
        // Generous image while measuring metadata at full type size.
        setFitVars(budget * 0.55, fontScale);

        for (let attempt = 0; attempt < 10; attempt++) {
            const contentH = contentEl.getBoundingClientRect().height;
            if (contentH <= contentCap + 4) {
                break;
            }
            fontScale = Math.max(minFontScale, fontScale * (contentCap / contentH));
            setFitVars(budget * 0.55, fontScale);
        }

        const contentH = Math.min(contentEl.getBoundingClientRect().height, contentCap);
        let imgMax = Math.max(minImg, budget - stackGap - contentH);
        setFitVars(imgMax, fontScale);

        // Prefer shrinking the image before type if the stack still overflows.
        if (mediaBlock.getBoundingClientRect().height > budget + 4) {
            const blockH = mediaBlock.getBoundingClientRect().height;
            const scale = budget / blockH;
            imgMax = Math.max(minImg * 0.85, imgMax * scale);
            setFitVars(imgMax, fontScale);
            if (mediaBlock.getBoundingClientRect().height > budget + 8) {
                fontScale = Math.max(minFontScale, fontScale * scale);
                setFitVars(imgMax, fontScale);
            }
        }
    };

    if (img.complete && img.naturalWidth) {
        requestAnimationFrame(measure);
    } else {
        img.addEventListener('load', () => requestAnimationFrame(measure), { once: true });
    }
}

function bindPopoutPortraitViewportFit(overlay) {
    if (!overlay) {
        return;
    }

    unbindPopoutPortraitViewportFit(overlay);

    const handler = () => fitPopoutPortraitLayout(overlay);
    overlay._popoutPortraitViewportHandler = handler;

    window.addEventListener('resize', handler);
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', handler);
        window.visualViewport.addEventListener('scroll', handler);
    }

    const portraitMq = window.matchMedia('(orientation: portrait)');
    const widthMq = window.matchMedia(`(max-width: ${POPOUT_STACKED_MAX_WIDTH}px)`);
    overlay._popoutPortraitMq = portraitMq;
    overlay._popoutWidthMq = widthMq;
    overlay._popoutPortraitMqHandler = handler;

    [portraitMq, widthMq].forEach((mq) => {
        if (typeof mq.addEventListener === 'function') {
            mq.addEventListener('change', handler);
        } else if (typeof mq.addListener === 'function') {
            mq.addListener(handler);
        }
    });
}

function unbindPopoutPortraitViewportFit(overlay) {
    const handler = overlay?._popoutPortraitViewportHandler;
    if (!handler) {
        return;
    }

    window.removeEventListener('resize', handler);
    if (window.visualViewport) {
        window.visualViewport.removeEventListener('resize', handler);
        window.visualViewport.removeEventListener('scroll', handler);
    }

    [overlay._popoutPortraitMq, overlay._popoutWidthMq].forEach((mq) => {
        if (!mq) {
            return;
        }
        if (typeof mq.removeEventListener === 'function') {
            mq.removeEventListener('change', handler);
        } else if (typeof mq.removeListener === 'function') {
            mq.removeListener(handler);
        }
    });

    delete overlay._popoutPortraitViewportHandler;
    delete overlay._popoutPortraitMq;
    delete overlay._popoutWidthMq;
    delete overlay._popoutPortraitMqHandler;
}

/** @deprecated Use fitPopoutPortraitLayout — kept for any external callers */
function fitSafariPopoutLayout(overlay) {
    fitPopoutPortraitLayout(overlay);
}

function getPopoutListFontColor(categoryVariable) {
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

function getPopoutTextShadow(categoryVariable) {
	return POPOUT_STD_SHADOW_CATEGORIES.includes(categoryVariable)
		? 'var(--std-text-shadow)'
		: `var(--${categoryVariable}-shadow)`;
}

function applyPopoutCategoryStyling(sourceImage) {
	const popoutContainer = document.querySelector('.drinks-content-popout');
	if (!popoutContainer) {
		return;
	}

	const categorySource = popoutContainer.querySelector('img') || sourceImage;
	if (!categorySource) {
		return;
	}

	const categoryCode = extractCategoryFromImage(categorySource);
	if (!categoryCode) {
		return;
	}

	const categoryVariable = mapCategoryCodeToVariable(categoryCode);
	drinksStyleImagesByPageID(categoryVariable, '.drinks-content-popout');

	const h1Element = popoutContainer.querySelector('h1.drink-popout-title, h1.wp-block-post-title, h1');
	if (h1Element) {
		h1Element.style.color = '#241547';
		h1Element.style.textShadow = 'none';
	}

	const metadataList = popoutContainer.querySelector('ul');
	if (POPOUT_STD_SHADOW_CATEGORIES.includes(categoryVariable) && metadataList) {
		metadataList.style.textShadow = 'var(--std-text-shadow)';
	}

		popoutContainer.querySelectorAll('li').forEach((li) => {
		li.style.color = getPopoutListFontColor(categoryVariable);
		li.style.textShadow = getPopoutTextShadow(categoryVariable);

		li.querySelectorAll('em').forEach((em) => {
			em.style.color = 'black';
			em.style.fontWeight = 'bold';
			em.style.fontStyle = 'normal';
			em.style.marginRight = '0.25em';
			em.style.textShadow = 'none';
		});
	});

	if (currentDrinksContentLightbox) {
		fitPopoutPortraitLayout(currentDrinksContentLightbox);
	}
}

// Function to style lightboxes based on clicked image
function ucStyleLightBoxesByPageID(clickedImage) {
	////console.log('Drinks Plugin (ucStyleLightBoxesByPageID): Starting lightbox styling for image:', clickedImage.src);
	
	// Style any open pop-out (page click or carousel click)
	if (document.querySelector('.drinks-content-popout')) {
		setTimeout(() => applyPopoutCategoryStyling(clickedImage), 100);
	} 
	
	// Check if carousel overlay exists in DOM (regardless of how it was opened)
	const carouselOverlay = document.querySelector('.jetpack-carousel-lightbox-overlay.active');
	if (carouselOverlay) {
		////console.log('Drinks Plugin (ucStyleLightBoxesByPageID): Detected active carousel lightbox');
		
		// For each slide in the carousel
		const carouselSlides = carouselOverlay.querySelectorAll('.wp-block-jetpack-slideshow_slide');
		////console.log('Drinks Plugin (ucStyleLightBoxesByPageID): Found', carouselSlides.length, 'carousel slides');
		
		carouselSlides.forEach((slide, slideIndex) => {
			const slideImage = slide.querySelector('img');
			if (slideImage) {
				////console.log('Drinks Plugin (ucStyleLightBoxesByPageID): Processing slide', slideIndex + 1, ':', slideImage.src);
				const categoryCode = extractCategoryFromImage(slideImage);
				////console.log('Drinks Plugin (ucStyleLightBoxesByPageID): Extracted category code for slide', slideIndex + 1, ':', categoryCode);
				
				if (categoryCode) {
					const categoryVariable = mapCategoryCodeToVariable(categoryCode);
					//console.log('Drinks Plugin (ucStyleLightBoxesByPageID): Mapped to variable for slide', slideIndex + 1, ':', categoryVariable);
					drinksStyleImagesByPageID(categoryVariable, slide);
				}
			}
		});
	}
	
	////console.log('Drinks Plugin (ucStyleLightBoxesByPageID): Lightbox styling complete');
}

// Make functions globally available
window.drinksPluginLightbox = {
    init: initLightbox,
    open: openLightbox,
    close: closeLightbox,
    setup: setupLightboxForImages
};

window.drinksPluginPopOut = {
    init: initLightbox,
    open: openCocktailPopOutLightbox,
    close: closeDrinksContentLightbox,
    test: testDrinksContent
};

/*
*   Share Carousel fns for global access (so theme can Custom search)
*/
window.drinksPluginCarousel = {
    summon: ucSummonCarousel,
    contexts: CarouselContexts,
    loadImages: loadCarouselImages,
    close: closeCarousel
};

// Add global test function for debugging
window.testDrinksContent = testDrinksContent;

window.drinksPluginStyling = {
    styleImagesByPageID: drinksStyleImagesByPageID,
    extractCategoryFromImage: extractCategoryFromImage,
    mapCategoryCodeToVariable: mapCategoryCodeToVariable,
    ucStyleLightBoxesByPageID: ucStyleLightBoxesByPageID,
    syncImageAspectBox: syncImageAspectBox,
    ucPortraitLandscape: ucPortraitLandscape
};

/**
 * Image Orientation Detection and Classification
 * Automatically assigns .portrait or .landscape classes to Image blocks
 * based on their natural dimensions
 */
function ucPortraitLandscape(imageElement) {
    if (!imageElement || imageElement.tagName !== 'IMG') {
        return;
    }

    if (shouldSkipOrientationDetection(imageElement)) {
        cleanupSkippedOrientationClasses(imageElement);
        return;
    }

    const container = imageElement.closest('figure') || imageElement.closest('.wp-block-image') || imageElement.parentElement;
    if (!container) {
        return;
    }

    function processImageDimensions() {
        if (!imageElement.naturalWidth || !imageElement.naturalHeight) {
            return;
        }

        container.classList.remove('portrait', 'landscape');

        if (imageElement.naturalHeight > imageElement.naturalWidth) {
            container.classList.add('portrait');
        } else if (imageElement.naturalHeight < imageElement.naturalWidth) {
            container.classList.add('landscape');
        }

        syncImageAspectBox(imageElement);
    }

    runWhenImageReady(imageElement, processImageDimensions);
}

/**
 * Initialize ucPortraitLandscape dimension analysis for all Image blocks
 */
function initImageOrientationDetection() {
   // ////console.log('🚀 Drinks Plugin: Initializing ucPortraitLandscape dimension analysis');

    // Process existing images
    const images = document.querySelectorAll('.wp-block-image img, figure img');
   // ////console.log('  initImageOrientationDetection: Found', images.length, 'existing images to analyze');
    
    images.forEach((img, index) => {
   //     // ////console.log(`  initImageOrientationDetection: Analyzing image ${index + 1}/${images.length}:`, img.src);
        ucPortraitLandscape(img);
    });

    // Set up observer for dynamically added images
    const observer = new MutationObserver((mutations) => {
        let newImagesFound = 0;
        
        mutations.forEach((mutation) => {
            if (mutation.addedNodes.length > 0) {
                mutation.addedNodes.forEach((node) => {
                    if (node.nodeType === 1) { // Element node
                        // Check if the added node is an image
                        if (node.tagName === 'IMG') {
                            // ////console.log('🆕 initImageOrientationDetection: New image node detected:', node.src);
                            ucPortraitLandscape(node);
                            newImagesFound++;
                        }
                        // Check for images within the added node
                        const images = node.querySelectorAll ? node.querySelectorAll('img') : [];
                        if (images.length > 0) {
                            // ////console.log('🆕 initImageOrientationDetection: Found', images.length, 'images in new node');
                            images.forEach((img, index) => {
                                // ////console.log(`🆕 initImageOrientationDetection: Analyzing new image ${index + 1}/${images.length}:`, img.src);
                                ucPortraitLandscape(img);
                                newImagesFound++;
                            });
                        }
                    }
                });
            }
        });
        
        if (newImagesFound > 0) {
            // ////console.log(`🆕 initImageOrientationDetection: Analyzed ${newImagesFound} new images via observer`);
        }
    });

    // Observe the entire document for added nodes
    observer.observe(document.body, {
        childList: true,
        subtree: true
    });
    
  //  ////console.log('👁️ initImageOrientationDetection: MutationObserver set up to watch for new images');
}

/**
 * Search Results Page - Show inline carousel with search results
 */
function initSearchPageCarousel() {
	// Check if we're on the search results page
	const isSearchPage = document.body.classList.contains('search') || 
	                     document.body.classList.contains('search-results');
	
	if (!isSearchPage) return;
	
	// Get search term from URL
	const urlParams = new URLSearchParams(window.location.search);
	const searchTerm = urlParams.get('s');
	
	if (!searchTerm) return;
	
	// Get main element to move carousel into for inline display
	const mainElement = document.querySelector('body.search main');
	
	// Summon carousel in inline mode
	ucSummonCarousel(CarouselContexts.searchResults(searchTerm, mainElement));
}

/**
 * Redirect to a random drink post's comment form (#reply-title).
 */
function goToRandomDrinkComment() {
    if (goToRandomDrinkComment.pending) {
        return;
    }
    goToRandomDrinkComment.pending = true;

    const formData = new FormData();
    formData.append('action', 'get_random_drink_comment');

    const currentMatch = document.body.className.match(/postid-(\d+)/);
    if (currentMatch) {
        formData.append('exclude_id', currentMatch[1]);
    }

    const ajaxUrl = window.drinksPluginAjax ? window.drinksPluginAjax.ajaxurl : '/wp-admin/admin-ajax.php';

    fetch(ajaxUrl, {
        method: 'POST',
        body: formData
    })
        .then((response) => response.json())
        .then((data) => {
            if (data.success && data.data && data.data.url) {
                window.location.href = data.data.url;
                return;
            }
            goToRandomDrinkComment.pending = false;
        })
        .catch(() => {
            goToRandomDrinkComment.pending = false;
        });
}

goToRandomDrinkComment.pending = false;

// Initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLightbox);
} else {
    initLightbox();
}

// ESC key closes lightbox/carousel
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closeLightbox();
        closeDrinksContentLightbox();
        closeCarousel();
    }
});

// Initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initImageOrientationDetection);
} else {
    initImageOrientationDetection();
}

// Initialize search page carousel when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSearchPageCarousel);
} else {
    initSearchPageCarousel();
}

//TODO : could this be source of extra-large images on search.html ? 
// Also initialize on window load to catch any late-loading images
window.addEventListener('load', () => {
     //////console.log('🌅 Drinks Plugin: Window load event fired, re-analyzing all images');
    // Re-analyze all images in case some loaded after DOMContentLoaded
    const images = document.querySelectorAll('.wp-block-image img, figure img');
    // ////console.log('  Window load: Found', images.length, 'images to re-analyze');
    images.forEach((img, index) => {
        // ////console.log(`  Window load: Re-analyzing image ${index + 1}/${images.length}:`, img.src);
        ucPortraitLandscape(img);
    });
});
