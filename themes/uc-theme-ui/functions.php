<?php

// ===== AFTER_SETUP_THEME HOOKS =====
add_action( 'after_setup_theme', 'theme_support_setup' );
function theme_support_setup() {   
    add_theme_support( 'wp-block-styles' );
    add_theme_support( 'editor-styles' );
}

/**
 * Site editor: full border controls on every block, plus the Additional CSS
 * field (any property, no selector). Extra CSS border styles are added in
 * scripts/editor-border-styles.js.
 */
add_filter( 'block_type_metadata', 'uc_enable_editor_border_controls' );
function uc_enable_editor_border_controls( $metadata ) {
	if ( ! isset( $metadata['supports'] ) || ! is_array( $metadata['supports'] ) ) {
		$metadata['supports'] = array();
	}

	$metadata['supports']['customCSS'] = true;

	$border = $metadata['supports']['__experimentalBorder'] ?? array();
	if ( ! is_array( $border ) ) {
		$border = array();
	}

	$features = array( 'color', 'radius', 'style', 'width' );
	foreach ( $features as $feature ) {
		$border[ $feature ] = true;
	}

	$defaults = array();
	if ( isset( $border['__experimentalDefaultControls'] ) && is_array( $border['__experimentalDefaultControls'] ) ) {
		$defaults = $border['__experimentalDefaultControls'];
	}
	foreach ( $features as $feature ) {
		$defaults[ $feature ] = true;
	}
	$border['__experimentalDefaultControls'] = $defaults;

	$metadata['supports']['__experimentalBorder'] = $border;
	return $metadata;
}

add_action( 'enqueue_block_editor_assets', 'uc_enqueue_editor_border_styles' );
function uc_enqueue_editor_border_styles() {
	// Run before block scripts register, so client-side block.json cannot turn these back off.
	wp_add_inline_script(
		'wp-blocks',
		"(function (wp) {\n"
		. "\tif (!wp.hooks) { return; }\n"
		. "\twp.hooks.addFilter('blocks.registerBlockType', 'uc/border-supports', function (settings) {\n"
		. "\t\tvar supports = Object.assign({}, settings.supports);\n"
		. "\t\tsupports.customCSS = true;\n"
		. "\t\tvar border = supports.__experimentalBorder;\n"
		. "\t\tborder = (border && typeof border === 'object') ? Object.assign({}, border) : {};\n"
		. "\t\t['color', 'radius', 'style', 'width'].forEach(function (feature) { border[feature] = true; });\n"
		. "\t\tvar defaults = Object.assign({}, border.__experimentalDefaultControls);\n"
		. "\t\t['color', 'radius', 'style', 'width'].forEach(function (feature) { defaults[feature] = true; });\n"
		. "\t\tborder.__experimentalDefaultControls = defaults;\n"
		. "\t\tsupports.__experimentalBorder = border;\n"
		. "\t\treturn Object.assign({}, settings, { supports: supports });\n"
		. "\t});\n"
		. "})(window.wp);\n",
		'after'
	);

	$path = get_theme_file_path( 'scripts/editor-border-styles.js' );
	if ( ! file_exists( $path ) ) {
		return;
	}

	wp_enqueue_script(
		'uc-editor-border-styles',
		get_theme_file_uri( 'scripts/editor-border-styles.js' ),
		array( 'wp-hooks', 'wp-compose', 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n' ),
		(string) filemtime( $path ),
		true
	);
}

/**
 * Footer layout CSS shared by the frontend and the Site Editor canvas.
 * Do not set font-size here: the footer paragraph block owns typography
 * so Global Styles / block inspector changes actually render.
 */
function uc_get_footer_layout_css() {
	return <<<'CSS'
footer {
	display: flow-root;
}
.wp-block-group.footer {
	display: flex;
	flex-direction: row;
	justify-content: flex-end;
	align-items: center;
	background-color: #000000;
	white-space: nowrap;
	height: fit-content;
	width: 100%;
	max-width: 68%;
	margin-left: auto;
	margin-right: auto;
	margin-bottom: 10px;
	border: 4px ridge rgb(1, 1, 1, 1);
	box-sizing: border-box;
}
.wp-block-group.footer > p {
	margin: 0;
	flex: 1 1 auto;
	min-width: 0;
}
.wp-block-group.footer .footer-logo {
	flex: 0 0 auto;
	width: auto;
	height: auto;
	margin: 0.2em;
}
.wp-block-group.footer .footer-logo > a,
.wp-block-group.footer .footer-logo > a > img {
	display: inline-block;
	height: auto;
	width: auto;
	max-height: 64px;
}
.wp-block-group.footer .footer-logo img {
	height: auto !important;
	width: auto !important;
	max-height: 64px !important;
}
.is-layout-flow > .footer-logo.alignright {
	margin-inline-start: 0;
}
.footer-questions {
	max-width: 68%;
	width: 100%;
	margin: 0 auto 0.35rem;
	text-align: left;
	box-sizing: border-box;
}
.footer-questions a,
.footer-questions a:visited {
	color: #0000ee;
	text-decoration: underline;
}
@media (orientation: landscape) {
	.footer-questions {
		margin-top: 40px;
	}
	.wp-block-group.footer {
		margin-top: 0;
		margin-bottom: 10px;
	}
	:where(.wp-site-blocks) {
		padding-bottom: 40px;
	}
}
@media (max-width: 768px) {
	:where(.wp-site-blocks) > :last-child {
		margin-block-end: 40px;
	}
	.footer-questions {
		max-width: 95%;
		margin-top: 40px;
	}
	.wp-block-group.footer {
		margin: 0 auto 10px;
		max-width: 95%;
	}
	.wp-block-group.footer .footer-logo {
		height: auto;
	}
	.wp-block-group.footer .footer-logo img,
	.wp-block-group.footer .footer-logo > a > img {
		display: inline;
		height: 48px !important;
		max-height: 48px !important;
	}
	.wp-block-group.footer > p {
		margin: auto 0 auto auto;
		text-align: right;
	}
}
CSS;
}

add_action( 'enqueue_block_assets', 'uc_enqueue_footer_layout_styles' );
function uc_enqueue_footer_layout_styles() {
	wp_register_style( 'uc-footer-layout', false, array(), wp_get_theme()->get( 'Version' ) );
	wp_enqueue_style( 'uc-footer-layout' );
	wp_add_inline_style( 'uc-footer-layout', uc_get_footer_layout_css() );
}

add_filter( 'block_editor_settings_all', 'uc_add_footer_layout_to_editor' );
function uc_add_footer_layout_to_editor( $settings ) {
	if ( ! isset( $settings['styles'] ) || ! is_array( $settings['styles'] ) ) {
		$settings['styles'] = array();
	}
	$settings['styles'][] = array(
		'css'            => uc_get_footer_layout_css(),
		'__unstableType' => 'theme',
	);
	return $settings;
}

/**
 * Footer "Questions?" link targets the contact form.
 * home_url() keeps the path correct when the site is in a subdirectory.
 */
add_filter( 'render_block_core/paragraph', 'uc_footer_questions_link_url' );
function uc_footer_questions_link_url( $block_content ) {
	$marker = 'href="/contact/#contact-form-19"';
	if ( strpos( $block_content, $marker ) === false ) {
		return $block_content;
	}

	$url = esc_url( home_url( '/contact/#contact-form-19' ) );
	return str_replace( $marker, 'href="' . $url . '"', $block_content );
}

/**
 * Footer logo uses the same image and home URL as the header home button.
 */
add_filter( 'render_block_core/image', 'uc_footer_logo_match_home_button', 10, 2 );
function uc_footer_logo_match_home_button( $block_content, $block ) {
	$class = isset( $block['attrs']['className'] ) ? $block['attrs']['className'] : '';
	if ( strpos( $class, 'footer-logo' ) === false ) {
		return $block_content;
	}

	$home = esc_url( home_url( '/' ) );
	$block_content = preg_replace( '/(<a\b[^>]*\shref=")[^"]*(")/', '$1' . $home . '$2', $block_content, 1 );

	$logo_id  = (int) get_theme_mod( 'custom_logo' );
	$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'thumbnail' ) : '';
	if ( $logo_url ) {
		$block_content = preg_replace( '/(<img\b[^>]*\ssrc=")[^"]*(")/', '$1' . esc_url( $logo_url ) . '$2', $block_content, 1 );
	}

	return $block_content;
}

add_action('after_setup_theme', function() {
    add_theme_support('post-thumbnails');  //forget what this does
    add_theme_support('wp-block-styles');  //forget what this does
	add_theme_support('custom-logo');
    //add_theme_support( 'disable-layout-styles' );   // Wanted to widen Group Blocks, instead ruins Header.
});

// ===== INIT HOOKS =====
add_action( 'init', 'uc_register_taxonomy_drinks' );
function uc_register_taxonomy_drinks() {
    $labels = array(
        'name'              => _x( 'Drinks', 'taxonomy general name' ),
        'singular_name'     => _x( 'Drink', 'taxonomy singular name' ),
        // ...
    );
    $args = array(
        'hierarchical'      => true, // hierarchical taxonomy
        'labels'            => $labels,
        'show_ui'           => true,
        'show_admin_column' => true,
        'query_var'         => true,
        'rewrite'           => array( 'slug' => 'drink' ),
    );
    register_taxonomy( 'drinks', array( 'post' ), $args );
}

require_once get_theme_file_path( 'blocks/drink-gallery/gallery.php' );

/**
 * Home Query Loop: exclude posts by specific author logins.
 *
 * Core Query Loop has no author__not_in. query_loop_block_query_vars runs on
 * child blocks (post-template), which do not receive the parent `namespace`,
 * so we flag via query.ucExcludeAuthors in the pattern markup instead.
 */
add_filter( 'query_loop_block_query_vars', 'uc_home_recent_posts_exclude_authors', 10, 2 );
function uc_home_recent_posts_exclude_authors( $query, $block ) {
	$raw_query = $block->context['query'] ?? array();
	$excluded_logins = $raw_query['ucExcludeAuthors'] ?? null;
	if ( ! is_array( $excluded_logins ) || ! $excluded_logins ) {
		return $query;
	}

	$excluded_ids = array();
	foreach ( $excluded_logins as $login ) {
		$user = get_user_by( 'login', (string) $login );
		if ( $user ) {
			$excluded_ids[] = (int) $user->ID;
		}
	}

	if ( $excluded_ids ) {
		$query['author__not_in'] = $excluded_ids;
	}

	return $query;
}

add_action( 'init', 'uc_register_drink_gallery_block' );
function uc_register_drink_gallery_block() {
	$block_dir = get_theme_file_path( 'blocks/drink-gallery' );
	$block_uri = get_theme_file_uri( 'blocks/drink-gallery' );
	$editor_js = $block_dir . '/editor.js';

	wp_register_script(
		'uc-drink-gallery-editor',
		$block_uri . '/editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
		file_exists( $editor_js ) ? (string) filemtime( $editor_js ) : wp_get_theme()->get( 'Version' ),
		true
	);

	register_block_type(
		$block_dir,
		array(
			'render_callback' => 'uc_render_drink_gallery_block',
			'editor_script'   => 'uc-drink-gallery-editor',
		)
	);
}

/**
 * Server render for uc/drink-gallery.
 */
function uc_render_drink_gallery_block( $attributes, $content, $block ) {
	ob_start();
	include get_theme_file_path( 'blocks/drink-gallery/render.php' );
	return ob_get_clean();
}

add_action( 'init', 'uc_register_article_source_block' );
function uc_register_article_source_block() {
	$block_dir = get_theme_file_path( 'blocks/article-source' );
	$editor_js = $block_dir . '/editor.js';

	wp_register_script(
		'uc-article-source-editor',
		get_theme_file_uri( 'blocks/article-source/editor.js' ),
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
		file_exists( $editor_js ) ? (string) filemtime( $editor_js ) : wp_get_theme()->get( 'Version' ),
		true
	);

	register_block_type(
		$block_dir,
		array(
			'editor_script' => 'uc-article-source-editor',
		)
	);
}

/**
 * Preview data for a URL that cannot be embedded.
 *
 * @param string $url Absolute URL.
 * @return array{title:string,description:string,image:string}
 */
function uc_article_source_preview( $url ) {
	$empty = array(
		'title'       => '',
		'description' => '',
		'image'       => '',
	);

	$cache_key = 'uc_article_source_' . md5( $url );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return array_merge( $empty, $cached );
	}

	$response = wp_remote_get(
		$url,
		array(
			'timeout'             => 8,
			'redirection'         => 3,
			'limit_response_size' => 300000,
			'user-agent'          => 'UntouchedCocktails source preview',
		)
	);

	if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) !== 200 ) {
		set_transient( $cache_key, $empty, 15 * MINUTE_IN_SECONDS );
		return $empty;
	}

	$html = (string) wp_remote_retrieve_body( $response );
	$preview = array(
		'title'       => uc_article_source_meta( $html, array( 'og:title', 'twitter:title' ) ),
		'description' => uc_article_source_meta( $html, array( 'og:description', 'twitter:description', 'description' ) ),
		'image'       => uc_article_source_meta( $html, array( 'og:image', 'twitter:image' ) ),
	);

	if ( $preview['title'] === '' && preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $match ) ) {
		$preview['title'] = wp_strip_all_tags( html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' ) );
	}

	if ( $preview['image'] !== '' ) {
		$preview['image'] = esc_url_raw( $preview['image'] );
	}

	set_transient( $cache_key, $preview, 12 * HOUR_IN_SECONDS );
	return $preview;
}

/**
 * Read the first matching meta tag content.
 *
 * @param string   $html Page HTML.
 * @param string[] $keys Meta property or name values.
 * @return string
 */
function uc_article_source_meta( $html, $keys ) {
	foreach ( $keys as $key ) {
		$pattern = '/<meta[^>]+(?:property|name)=["\']' . preg_quote( $key, '/' ) . '["\'][^>]+content=["\']([^"\']+)["\'][^>]*>/i';
		$reverse = '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']' . preg_quote( $key, '/' ) . '["\'][^>]*>/i';
		if ( preg_match( $pattern, $html, $match ) || preg_match( $reverse, $html, $match ) ) {
			return trim( wp_strip_all_tags( html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' ) ) );
		}
	}

	return '';
}

add_action( 'init', 'uc_register_gallery_patterns' );
function uc_register_gallery_patterns() {
	if ( ! function_exists( 'register_block_pattern' ) ) {
		return;
	}

	register_block_pattern_category(
		'gallery',
		array(
			'label' => __( 'Gallery', 'untouchedcocktails-theme' ),
		)
	);
}

// ===== WP_ENQUEUE_SCRIPTS HOOKS =====
add_action( 'wp_enqueue_scripts', 'uc_enqueue_styles'  );
function uc_enqueue_styles(){
	$style_css = get_theme_file_path( 'style.css' );
	wp_enqueue_style( 
		'uc-theme-slug',
		get_theme_file_uri( 'style.css' ),
		array(),
		file_exists( $style_css ) ? (string) filemtime( $style_css ) : wp_get_theme()->get( 'Version' ),
		'all', 
	);

	wp_enqueue_style( 
		'iconoir',
		'https://cdn.jsdelivr.net/gh/iconoir-icons/iconoir@main/css/iconoir.css',
		array()
	);
	
	// Add custom CSS for rotated images
	wp_add_inline_style('uc-theme-slug', '
		img.rotate-90 { transform: rotate(90deg); }
		img.rotate-180 { transform: rotate(180deg); }
		img.rotate-270 { transform: rotate(270deg); }
		img.rotate-custom { transform: rotate(var(--rotation-angle)); }
	');
}

add_action( 'wp_enqueue_scripts', 'uc_enqueue_script' );
function uc_enqueue_script(){
	wp_enqueue_script(
	'uc-script',
	get_theme_file_uri('/scripts/functions.js'),
	array( ),  /*  params: load strategy async/defer, in_footer t/f  */ 
  	time() );

	$island = get_theme_file_path( '/scripts/biography-island.js' );
	if ( file_exists( $island ) ) {
		wp_enqueue_script(
			'uc-biography-island',
			get_theme_file_uri( '/scripts/biography-island.js' ),
			array(),
			(string) filemtime( $island ),
			true
		);
	}
}

/**
 * Google tag snippet. Printed immediately after the opening <head> tag.
 */
function uc_google_tag_snippet() {
	return <<<'HTML'
<script async src="https://www.googletagmanager.com/gtm.js?id=GTM-NLHBPN4C"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
</script>
HTML;
}

function uc_google_tag_start_buffer() {
	if ( is_admin() ) {
		return;
	}
	ob_start( 'uc_google_tag_inject' );
}
add_action( 'template_redirect', 'uc_google_tag_start_buffer', 0 );
add_action( 'login_init', 'uc_google_tag_start_buffer' );

function uc_google_tag_inject( $html ) {
	if ( ! is_string( $html ) || $html === '' ) {
		return $html;
	}
	if ( strpos( $html, 'GTM-NLHBPN4C' ) !== false ) {
		return $html;
	}
	if ( ! preg_match( '/<head\b[^>]*>/i', $html ) ) {
		return $html;
	}

	return preg_replace( '/<head\b[^>]*>/i', '$0' . "\n" . uc_google_tag_snippet(), $html, 1 );
}

// ===== INIT HOOKS - AJAX HANDLER =====
// NOTE: AJAX handler has been relocated to drinks-search module
// The module automatically registers the 'modal_search' AJAX action
// See: plugins/drinks-plugin/modules/drinks-search/includes/class-drinks-search.php
// MODE 1: General Site-Wide Search

//    custom page id stuff.
// uc_page_id() must run on `wp` (before block templates render), not only wp_head.
// Gallery pages with an initial season filterTerm adopt that season as pageID so
// wp_head's ucStyleBackground() / ucColorH1() match /springtime/ etc.
add_action( 'wp', function () {
	global $page_id;
	$page_id = uc_page_id();
	if ( function_exists( 'uc_gallery_initial_season_feel' ) ) {
		$gallery_season = uc_gallery_initial_season_feel();
		if ( $gallery_season ) {
			$page_id = $gallery_season;
		}
	}
}, 1 );

add_action('wp_head', function() {
    # FOR DEBUG //error_log('Registered patterns: ' . print_r(WP_Block_Patterns_Registry::get_instance()->get_all_registered(), true));
    
    global $page_id;
    if ( empty( $page_id ) ) {
        $page_id = uc_page_id();
    }
    echo '<script>// console.log("PHP $page_id: ' . esc_js($page_id) . '");</script>';
    // Echo pageID for JavaScript use
    if (!empty($page_id) && $page_id != 'wp-json') {
        echo '<script> var pageID = "' . esc_js($page_id) . '"</script>';
        echo '<script> console.log(pageID);</script>';
    }
    
    // Single seasonal-page paint entry — gallery season buttons fire the same hook.
    echo '<script>document.addEventListener("DOMContentLoaded", function() { if (typeof ucApplySeasonalPage === "function") { ucApplySeasonalPage(); } });</script>';
    #echo dom_content_loaded('ucSetupOneDrinkAllImages();', 0, 0);    //    Initialize caption normalization from cocktail-images module

});

add_action( 'wp_body_open', function () {
	global $page_id;
	if ( empty( $page_id ) ) {
		$page_id = uc_page_id();
	}
	uc_insert_background( $page_id );
}, 1 );

/**
 * Hide core/comments unless uc_page_id() set $uc_comments_enabled.
 */
function uc_render_comments() {
	add_filter(
		'render_block',
		function ( $block_content, $block ) {
			global $uc_comments_enabled;
			$name = $block['blockName'] ?? '';
			$slug = $block['attrs']['slug'] ?? '';

			if ( $name === 'core/template-part' && $slug === 'uc-comments' ) {
				return empty( $uc_comments_enabled ) ? '' : $block_content;
			}

			if ( $name === 'core/comments' ) {
				return empty( $uc_comments_enabled ) ? '' : $block_content;
			}

			return $block_content;
		},
		10,
		2
	);
}
add_action( 'init', 'uc_render_comments' );

/**
 * Drink post comment form: drop browser cookie consent checkbox.
 */
add_filter( 'comment_form_default_fields', 'uc_comment_form_remove_cookies_field' );
function uc_comment_form_remove_cookies_field( $fields ) {
	unset( $fields['cookies'] );
	return $fields;
}

/**
 * Latest Comments excerpts strip markup, so turn bare URLs into links.
 */
add_filter( 'render_block_core/latest-comments', 'uc_latest_comments_linkify_excerpts' );
function uc_latest_comments_linkify_excerpts( $content ) {
	if ( ! is_string( $content ) || $content === '' || ! function_exists( 'make_clickable' ) ) {
		return $content;
	}

	return preg_replace_callback(
		'/(<div class="wp-block-latest-comments__comment-excerpt">)(.*?)(<\/div>)/s',
		static function ( $matches ) {
			return $matches[1] . make_clickable( $matches[2] ) . $matches[3];
		},
		$content
	);
}

add_filter( 'body_class', 'uc_single_drink_body_class' );
function uc_single_drink_body_class( $classes ) {
	if ( uc_is_single_drink_post() ) {
		$classes[] = 'single-drink';
	}

	return $classes;
}

function uc_is_single_drink_post( $post_id = null ) {
	$post_id = $post_id ?: get_queried_object_id();
	if ( ! is_singular( 'post' ) || ! $post_id ) {
		return false;
	}
	if ( has_term( '', 'drinks', $post_id ) ) {
		return true;
	}

	return function_exists( 'drinks_post_uses_drink_post_content' )
		&& drinks_post_uses_drink_post_content( $post_id );
}

// Return Drink Category if page is Single Post, else trim "-cocktails" from Page Slug
function uc_page_id() {
	global $uc_comments_enabled;
	$uc_comments_enabled = false;

    // Only run on frontend, not in admin
    if (is_admin()) {
        return '';
    }

    // Check if this is a 404 page - use home styling
    if (is_404()) {
        return 'home';
    }

    // Welcome is the static front page; WordPress redirects /welcome/ to the site root,
    // so REQUEST_URI is the install directory (e.g. uc.co) rather than "welcome".
    if (is_page('welcome')) {
        return 'welcome';
    }

    // Check if this is a single post page
    if (is_single()) {
        $post_id = get_the_ID();
        
        // Get the drinks taxonomy terms for this post
        $terms = wp_get_post_terms($post_id, 'drinks');
        $uc_comments_enabled = ! empty( $terms ) && ! is_wp_error( $terms );
        
        if ($uc_comments_enabled) {
            // Prefer a child of "seasonal" when both parent and child are assigned
            $seasonal_term_id = null;
            foreach ($terms as $t) {
                if (isset($t->slug) && strtolower($t->slug) === 'seasonal') {
                    $seasonal_term_id = (int) $t->term_id;
                    break;
                }
            }
            $selected_term = $terms[0];
            if ($seasonal_term_id) {
                foreach ($terms as $t) {
                    if ((int) $t->parent === $seasonal_term_id) {
                        $selected_term = $t;
                        break;
                    }
                }
            }
            $slug = $selected_term->slug;
            
            // Remove the trailing -cocktails if exists (due simplified CSS vars)
            $slug = preg_replace('/-cocktails$/', '', $slug);
            
            // Remove -2 suffix if it exists (for CSS variable compatibility)
            $slug = preg_replace('/-2$/', '', $slug);
            
            // Map specific category codes to their CSS variable names
            $category_mapping = array(
                'fp-fireplace' => 'fireplace',
                'ev-everyday' => 'everyday',
                'ro-romantic' => 'romantic',
                'su-summertime' => 'summertime',
                'sp-springtime' => 'springtime', // springtime uses summertime CSS vars
                'so-special-occasion' => 'special-occasion',
                'wi-winter' => 'winter',
                'au-autumnal' => 'autumnal'
            );
            
            // Apply mapping if exists, otherwise use original slug
            if (isset($category_mapping[$slug])) {
                $slug = $category_mapping[$slug];
            }
            
            return $slug;
        }
    }
    
    // Default behavior for non-single posts or posts without drinks taxonomy
    // Get current URL path and remove leading/trailing slashes
    $slug = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    
    // Check if this is the home page (empty path or just the WordPress folder)
    if (empty($slug) || $slug === 'wordpress-fresh1' || $slug === 'wordpress-fresh2' || $slug ==='wordpress-new' || $slug ==='wordpress-new1') {
        return 'home';
    }

    // Remove any backslash and all preceding characters 
    $slug = preg_replace('/^.*\//', '', $slug);

    //  Finally, remove the trailing -cocktails if exists (due simplified CSS vars)
    $slug = preg_replace('/-cocktails$/', '', $slug);

    return $slug;
}


function uc_sanitize_background_svg( $svg_content ) {
	// XML prolog breaks HTML parsing when SVG is inlined into the document.
	$svg_content = preg_replace( '/^\s*<\?xml[^?]*\?>\s*/i', '', $svg_content );
	$svg_content = preg_replace( '/<!DOCTYPE[^>]*>\s*/i', '', $svg_content );

	// Strip width/height on the root <svg> even when attributes wrap across lines.
	for ( $i = 0; $i < 4; $i++ ) {
		$next = preg_replace(
			'/(<svg\b[^>]*?)\s+(width|height)="[^"]*"/is',
			'$1',
			$svg_content,
			1
		);
		if ( $next === null || $next === $svg_content ) {
			break;
		}
		$svg_content = $next;
	}
	return $svg_content;
}

/**
 * Echo a fixed full-viewport SVG background container.
 * Includes a <template class="uc-svg-pristine"> so JS can always re-tile
 * from the same source markup a seasonal page has on first paint.
 */
function uc_echo_svg_background_container( $container_id, $svg_path ) {
	if ( ! file_exists( $svg_path ) ) {
		return;
	}

	$svg_content = uc_sanitize_background_svg( file_get_contents( $svg_path ) );
	printf(
		'<div id="%1$s" class="uc-svg-background uc-svg-background--active" aria-hidden="true" style="position:fixed;inset:0;width:100vw;height:100vh;height:100dvh;overflow:hidden;pointer-events:none;z-index:-1;"><template class="uc-svg-pristine">%2$s</template>%2$s</div>',
		esc_attr( $container_id ),
		$svg_content
	);
}

/**
 * Whether post content includes uc/drink-gallery with seasonal buttons (or a non-all filter term).
 */
function uc_blocks_need_seasonal_feel_preload( $blocks ) {
	if ( empty( $blocks ) || ! is_array( $blocks ) ) {
		return false;
	}

	foreach ( $blocks as $block ) {
		if ( ( $block['blockName'] ?? '' ) === 'uc/drink-gallery' ) {
			$attrs = $block['attrs'] ?? array();
			if ( ! empty( $attrs['showSeasonButtons'] ) ) {
				return true;
			}
			$term = isset( $attrs['filterTerm'] ) ? sanitize_key( $attrs['filterTerm'] ) : 'all';
			if ( $term && 'all' !== $term ) {
				return true;
			}
		}
		if ( ! empty( $block['innerBlocks'] ) && uc_blocks_need_seasonal_feel_preload( $block['innerBlocks'] ) ) {
			return true;
		}
	}

	return false;
}

function uc_blocks_reference_uc_gallery_body_pattern( $blocks ) {
	if ( empty( $blocks ) || ! is_array( $blocks ) ) {
		return false;
	}

	foreach ( $blocks as $block ) {
		$name = $block['blockName'] ?? '';
		$attrs = $block['attrs'] ?? array();
		if ( 'core/pattern' === $name && ( $attrs['slug'] ?? '' ) === 'uc-theme-ui/uc-gallery-body' ) {
			return true;
		}
		if ( ! empty( $block['innerBlocks'] ) && uc_blocks_reference_uc_gallery_body_pattern( $block['innerBlocks'] ) ) {
			return true;
		}
	}

	return false;
}

function uc_page_needs_seasonal_feel_preload() {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_post();
	if ( ! $post || empty( $post->post_content ) ) {
		return false;
	}
	if ( ! function_exists( 'parse_blocks' ) ) {
		return false;
	}

	$blocks = parse_blocks( $post->post_content );
	if ( uc_blocks_need_seasonal_feel_preload( $blocks ) ) {
		return true;
	}
	return uc_blocks_reference_uc_gallery_body_pattern( $blocks );
}

/**
 * Initial calendar-season filterTerm from uc/drink-gallery (or uc-gallery-body), if any.
 * Used so gallery pages can insert an ACTIVE SVG container like /springtime/.
 */
function uc_gallery_initial_season_feel() {
	if ( ! is_singular() ) {
		return '';
	}
	$post = get_post();
	if ( ! $post || empty( $post->post_content ) || ! function_exists( 'parse_blocks' ) ) {
		return '';
	}

	$allowed = array( 'springtime', 'summertime', 'autumnal', 'winter' );

	$find = function ( $blocks ) use ( &$find, $allowed ) {
		if ( empty( $blocks ) || ! is_array( $blocks ) ) {
			return '';
		}
		foreach ( $blocks as $block ) {
			$name  = $block['blockName'] ?? '';
			$attrs = $block['attrs'] ?? array();
			if ( 'uc/drink-gallery' === $name ) {
				$term = isset( $attrs['filterTerm'] ) ? sanitize_key( $attrs['filterTerm'] ) : 'all';
				if ( in_array( $term, $allowed, true ) ) {
					return $term;
				}
			}
			if ( 'core/pattern' === $name && ( $attrs['slug'] ?? '' ) === 'uc-theme-ui/uc-gallery-body' ) {
				// Pattern default is filterTerm=all; no active season until a button click.
				return '';
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = $find( $block['innerBlocks'] );
				if ( $found ) {
					return $found;
				}
			}
		}
		return '';
	};

	return $find( parse_blocks( $post->post_content ) );
}

function uc_get_seasonal_feel_svg_map() {
	$theme_images = get_template_directory() . '/images/';
	return array(
		'springtime' => $theme_images . 'New Springtime background transparent.svg',
		'summertime' => $theme_images . 'New Springtime background transparent.svg',
		'autumnal'   => $theme_images . 'autumnal-bg.svg',
		'winter'     => $theme_images . 'New Winter background transparent.svg',
	);
}

function uc_echo_svg_background_container_ex( $container_id, $svg_path, $extra = array() ) {
	if ( ! file_exists( $svg_path ) ) {
		return;
	}

	$hidden      = ! empty( $extra['hidden'] );
	$preload     = ! empty( $extra['preload'] );
	$season      = isset( $extra['season'] ) ? sanitize_html_class( $extra['season'] ) : '';
	$svg_content = uc_sanitize_background_svg( file_get_contents( $svg_path ) );

	// Viewport units (not %) so contain/size and late layout cannot collapse the box to 0.
	$style = 'position:fixed;inset:0;width:100vw;height:100vh;height:100dvh;overflow:hidden;pointer-events:none;z-index:-1;';
	if ( $hidden ) {
		$style .= 'display:none;';
	}

	$class = 'uc-svg-background';
	if ( $hidden ) {
		$class .= ' uc-svg-background--inactive';
	} else {
		$class .= ' uc-svg-background--active';
	}

	// Hidden gallery preloads keep the pristine SVG only in <template> — no live
	// sibling that can paint as a single strip before ucStyleBackground tiles.
	$inner = $hidden
		? '<template class="uc-svg-pristine">' . $svg_content . '</template>'
		: '<template class="uc-svg-pristine">' . $svg_content . '</template>' . $svg_content;

	printf(
		'<div id="%1$s" class="%2$s" aria-hidden="%3$s"%4$s%5$s style="%6$s">%7$s</div>',
		esc_attr( $container_id ),
		esc_attr( $class ),
		$hidden ? 'true' : 'false',
		$preload ? ' data-uc-season-preload="1"' : '',
		$season ? ' data-uc-season="' . esc_attr( $season ) . '"' : '',
		esc_attr( $style ),
		$inner
	);
}

// Insert background based on page ID (SVG overlays only - colors handled by JS)
function uc_insert_background( $page_slug ) {
	$theme_images = get_template_directory() . '/images/';
	$inserted     = '';
	$svg_map      = uc_get_seasonal_feel_svg_map();

	if ( strpos( $page_slug, 'autumnal' ) !== false ) {
		uc_echo_svg_background_container_ex( 'autumnal-svg-container', $svg_map['autumnal'], array( 'season' => 'autumnal' ) );
		$inserted = 'autumnal';
	} elseif ( strpos( $page_slug, 'springtime' ) !== false ) {
		uc_echo_svg_background_container_ex( 'springtime-svg-container', $svg_map['springtime'], array( 'season' => 'springtime' ) );
		$inserted = 'springtime';
	} elseif ( strpos( $page_slug, 'summertime' ) !== false ) {
		uc_echo_svg_background_container_ex( 'summertime-svg-container', $svg_map['summertime'], array( 'season' => 'summertime' ) );
		$inserted = 'summertime';
	} elseif ( strpos( $page_slug, 'winter' ) !== false ) {
		uc_echo_svg_background_container_ex( 'winter-svg-container', $svg_map['winter'], array( 'season' => 'winter' ) );
		$inserted = 'winter';
	} elseif ( strpos( $page_slug, 'fireplace' ) !== false ) {
		uc_echo_svg_background_container( 'fireplace-svg-container', $theme_images . 'New Fireplace background transparent.svg' );
	} elseif ( strpos( $page_slug, 'special-occasion' ) !== false ) {
		uc_echo_svg_background_container( 'special-occasion-svg-container', $theme_images . 'New Special Occasion background transparent.svg' );
	} elseif ( strpos( $page_slug, 'romantic' ) !== false ) {
		uc_echo_svg_background_container( 'romantic-svg-container', $theme_images . 'New Romantic background transparent.svg' );
	} elseif ( uc_page_needs_seasonal_feel_preload() ) {
		// Gallery body pages: if the block's filterTerm is a season, insert that
		// container ACTIVE so wp_head's ucStyleBackground() tiles it like /springtime/.
		$gallery_season = uc_gallery_initial_season_feel();
		if ( $gallery_season && isset( $svg_map[ $gallery_season ] ) ) {
			uc_echo_svg_background_container_ex(
				$gallery_season . '-svg-container',
				$svg_map[ $gallery_season ],
				array( 'season' => $gallery_season )
			);
			$inserted = $gallery_season;
		}
	}

	if ( uc_page_needs_seasonal_feel_preload() ) {
		uc_preload_seasonal_feel_backgrounds( $inserted );
	}
	// Note: Background colors are handled by ucStyleBackground() JavaScript function
}

/**
 * Preload the four calendar-season SVG containers so gallery buttons can switch feel client-side.
 *
 * @param string $already_inserted Season id already echoed for the URL page, if any.
 */
function uc_preload_seasonal_feel_backgrounds( $already_inserted = '' ) {
	foreach ( uc_get_seasonal_feel_svg_map() as $season => $svg_path ) {
		if ( $already_inserted && $season === $already_inserted ) {
			continue;
		}
		uc_echo_svg_background_container_ex(
			$season . '-svg-container',
			$svg_path,
			array(
				'hidden'  => true,
				'preload' => true,
				'season'  => $season,
			)
		);
	}
}

/*
* Wrapper function that applies DOMContentLoaded event listener to testing_backgrounds output
*/
function dom_content_loaded($your_function, $another, $more) {
    $background_script = $your_function;

    if ($another != 0) {
        $background_script .= $another;
    }

    if ($more != 0) {
        $background_script .= $more;
    }
    
    // If there's no script output, return empty
    if (empty($background_script)) {
        return '';
    }
    
    // Wrap in DOMContentLoaded event listener
    return '<script>document.addEventListener("DOMContentLoaded", function() { ' . $background_script . ' });</script>';
}

// Params : Hook then Callback w/o ()
add_action('wp_dashboard_setup', 'uc_add_custom_dashboard_widget');

/// Ask jetpack to support MD for custom Post types . 
/* add_action('init', 'my_custom_init');
 function my_custom_init() {
 add_post_type_support( 'custom-post-type', 'wpcom-markdown' );
 } */


function uc_add_custom_dashboard_widget() {
    wp_add_dashboard_widget(
        'uc-custom-dashboard-widget',           // Widget ID (html)
        'Goings On',                    // Widget title
        'uc_issues_dashboard_widget'    //from https://github.com/nathaniel-o/uc_ensemble/issues
        /* 'uc_todo_md_widget'            // Display callback */
    );
}


function uc_issues_dashboard_widget() {
    // Add refresh button
    echo '<button id="uc-refresh-todos" class="button button-small" style="margin-bottom: 10px;">
            <span class="dashicons dashicons-update" style="vertical-align: middle;"></span> Refresh
          </button>';
    
    echo '<div id="github-issues-container" style="margin-top: 15px;"></div>';
    
    echo '<script>
        document.addEventListener("DOMContentLoaded", function() {
            loadGitHubIssues();
            
            const refreshBtn = document.getElementById("uc-refresh-todos");
            if (refreshBtn) {
                refreshBtn.addEventListener("click", function(e) {
                    e.preventDefault();
                    this.disabled = true;
                    this.innerHTML = \'<span class="dashicons dashicons-update" style="animation: rotation 1s infinite linear;"></span> Loading...\';
                    loadGitHubIssues();
                });
            }
        });
        
        function loadGitHubIssues() {
            const container = document.getElementById("github-issues-container");
            container.innerHTML = "<p>Loading issues...</p>";
            
            fetch("https://api.github.com/repos/nathaniel-o/uc_ensemble/issues")
                .then(response => response.json())
                .then(issues => {
                    if (issues.length === 0) {
                        container.innerHTML = "<p>No open issues found.</p>";
                        return;
                    }
                    
                    let html = "<ul style=\"list-style: none; padding: 0;\">";
                    issues.forEach(issue => {
                        html += `
                            <li style="border-bottom: 1px solid #ddd; padding: 10px 0;">
                                <a href="${issue.html_url}" target="_blank" style="text-decoration: none;">
                                    <strong>#${issue.number}</strong>: ${issue.title}
                                </a>
                                <div style="font-size: 12px; color: #666; margin-top: 5px;">
                                    Opened by ${issue.user.login} • ${new Date(issue.created_at).toLocaleDateString()}
                                </div>
                            </li>
                        `;
                    });
                    html += "</ul>";
                    container.innerHTML = html;
                    
                    // Re-enable refresh button
                    const refreshBtn = document.getElementById("uc-refresh-todos");
                    if (refreshBtn) {
                        refreshBtn.disabled = false;
                        refreshBtn.innerHTML = \'<span class="dashicons dashicons-update" style="vertical-align: middle;"></span> Refresh\';
                    }
                })
                .catch(error => {
                    container.innerHTML = "<p style=\"color: red;\">Error loading issues: " + error.message + "</p>";
                });
        }
        
        // Add rotation animation for loading spinner
        const style = document.createElement("style");
        style.textContent = "@keyframes rotation { from { transform: rotate(0deg); } to { transform: rotate(359deg); } }";
        document.head.appendChild(style);
    </script>';
}

function uc_todo_md_widget() {
    // Prevent direct access
    if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
    //$path_2 = ABSPATH . 'wp-content/nso/anTODOS.md'; 
    
    // Use WP_CONTENT_DIR instead of ABSPATH . 'wp-content/'
    $path_2 = WP_CONTENT_DIR . '/nso/anTODOS.md';
    
    // Read file using WP_Filesystem
    if (file_exists($path_2)) {
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        WP_Filesystem();
        global $wp_filesystem;
        $to_do_list = $wp_filesystem->get_contents($path_2);
    }

    //$to_do_list = uc_space_md_for_html_echo($to_do_list);
    //echo '<article>' . $to_do_list . '</article>';

    // Add refresh button
    echo '<button id="uc-refresh-todos" class="button button-small" style="margin-bottom: 10px;">
            <span class="dashicons dashicons-update" style="vertical-align: middle;"></span> Refresh
          </button>';
    
    echo '<script>
        document.addEventListener("DOMContentLoaded", function() {
            const refreshBtn = document.getElementById("uc-refresh-todos");
            if (refreshBtn) {
                refreshBtn.addEventListener("click", function(e) {
                    e.preventDefault();
                    // Add loading state
                    this.disabled = true;
                    this.innerHTML = \'<span class="dashicons dashicons-update" style="animation: rotation 1s infinite linear;"></span> Loading...\';
                    
                    // Reload the page to refresh widget
                    location.reload();
                });
            }
        });
        
        // Add rotation animation for loading spinner
        const style = document.createElement("style");
        style.textContent = "@keyframes rotation { from { transform: rotate(0deg); } to { transform: rotate(359deg); } }";
        document.head.appendChild(style);
    </script>';

    echo '<pre class="uc_td" style="max-height: 400px; overflow-y: scroll; ">' . esc_html($to_do_list) . ' </pre>'; // this keeps whitespace but shows overflow x  
    // Works

    // Then , limit number of lines based on current date +-


    //  Also, move from #postbox-container-1.postboxcontainer 
    // to parent id dashboard-widgets class=metabox holder
    if (true){
        //global $wp;
        //$page = home_url($wp->request);
        $actual_link = "https://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
   
        if(str_contains($actual_link, 'wp-admin')){

            echo '<script>
                // console.log("Dashboard: ' . $actual_link . '");

                let moveThis = document.querySelector("#uc-custom-dashboard-widget");
                let goalCtnr = document.querySelector(".metabox-holder")
                // Prepend actually deletes the inital instance as well. 
                goalCtnr.prepend(moveThis);


            </script>';

        }

        

    }
    
}


// ===== SEASONAL NAVIGATION LINK FILTER =====

/**
 * Get the current season based on date
 * Returns: 'Springtime', 'Summertime', 'Autumnal', or 'Winter'
 * NOTE: Return values must match keys in $seasonal_urls array in uc_filter_seasonal_nav_block()
 */
function uc_get_current_season() {
    $month = (int) date('n'); // 1-12
    $day = (int) date('j');   // 1-31
    
    // Using approximate seasonal dates (Northern Hemisphere)
    // Spring: March 20 - June 20
    // Summer: June 21 - September 21
    // Autumn: September 22 - December 20
    // Winter: December 21 - March 19
    
    if (($month == 3 && $day >= 20) || $month == 4 || $month == 5 || ($month == 6 && $day <= 20)) {
        return 'Springtime';
    } elseif (($month == 6 && $day >= 21) || $month == 7 || $month == 8 || ($month == 9 && $day <= 21)) {
        return 'Summertime';
    } elseif (($month == 9 && $day >= 22) || $month == 10 || $month == 11 || ($month == 12 && $day <= 20)) {
        return 'Autumnal';
    } else {
        return 'Winter';
    }
}

function uc_get_seasonal_urls() {
    return [
        'Springtime' => 'springtime-cocktails',
        'Summertime' => 'summertime-cocktails',
        'Autumnal'   => 'autumnal-cocktails',
        'Winter'     => 'winter-cocktails',
    ];
}

function uc_get_current_seasonal_url() {
    $current_season = uc_get_current_season();
    $seasonal_urls  = uc_get_seasonal_urls();

    if (!isset($seasonal_urls[$current_season])) {
        // error_log("UC Seasonal Link: Season key '$current_season' not found in seasonal URL list");
        return '';
    }

    return home_url('/' . $seasonal_urls[$current_season] . '/');
}

function uc_replace_seasonal_hrefs($block_content, $new_url) {
    if (empty($new_url)) {
        return $block_content;
    }

    foreach (uc_get_seasonal_urls() as $slug) {
        $block_content = preg_replace_callback(
            '/href=(["\'])([^"\']*' . preg_quote($slug, '/') . '[^"\']*)\1/i',
            function ($matches) use ($new_url) {
                return 'href=' . $matches[1] . esc_url($new_url) . $matches[1];
            },
            $block_content
        );
    }

    return $block_content;
}

/**
 * True when a navigation URL is a single site-root path like /welcome/ (for home_url()).
 * Skips protocol-relative (//), scheme URLs, mailto:, etc.
 */
function uc_nav_link_is_root_path_for_home( $url ) {
    if ( ! is_string( $url ) || $url === '' ) {
        return false;
    }
    if ( strpos( $url, '/' ) !== 0 ) {
        return false;
    }
    if ( strpos( $url, '//' ) === 0 ) {
        return false;
    }
    return true;
}

/**
 * Turn root-relative nav hrefs into home_url() so the ribbon works in a subdirectory
 * (e.g. http://localhost/uc.co/...) and at the domain root. Block attrs stay unchanged
 * so uc_filter_seasonal_nav_block can still match seasonal paths in $block['attrs']['url'].
 */
function uc_filter_navigation_link_home_url( $block_content, $block ) {
    if ( $block['blockName'] !== 'core/navigation-link' || empty( $block['attrs']['url'] ) ) {
        return $block_content;
    }
    $raw = $block['attrs']['url'];
    if ( ! uc_nav_link_is_root_path_for_home( $raw ) ) {
        return $block_content;
    }
    $resolved = esc_url( home_url( $raw ) );
    foreach ( array( '"', "'" ) as $q ) {
        $needle = 'href=' . $q . $raw . $q;
        $pos    = strpos( $block_content, $needle );
        if ( $pos !== false ) {
            return substr_replace( $block_content, 'href=' . $q . $resolved . $q, $pos, strlen( $needle ) );
        }
    }
    return $block_content;
}
add_filter( 'render_block', 'uc_filter_navigation_link_home_url', 9, 2 );

/**
 * Filter Block Editor Navigation to show current season
 * Works with core/navigation-link blocks
 */
function uc_filter_seasonal_nav_block($block_content, $block) {
    // Only process navigation-link blocks
    if ($block['blockName'] !== 'core/navigation-link') {
        return $block_content;
    }
    
    // Seasonal link texts to match (what's in the menu currently)
    $seasonal_names = [
        'Summertime Cocktails',
        'Autumnal Cocktails', 
        'Springtime Cocktails',
        'Winter Cocktails'
    ];
    
    // Seasonal URL slugs
    $seasonal_urls = uc_get_seasonal_urls();
    
    // Check if this block's label matches any seasonal name
    $label = isset($block['attrs']['label']) ? $block['attrs']['label'] : '';
    
    // Also check for URL-based matching (in case label isn't set)
    $block_url = isset($block['attrs']['url']) ? $block['attrs']['url'] : '';
    $is_seasonal_url = false;
    foreach ($seasonal_urls as $season => $slug) {
        if (strpos($block_url, $slug) !== false || strpos($block_content, $slug) !== false) {
            $is_seasonal_url = true;
            break;
        }
    }
    
    if (in_array($label, $seasonal_names) || $is_seasonal_url) {
        $new_url = uc_get_current_seasonal_url();

        if (empty($new_url)) {
            return $block_content;
        }
        
        $current_season = uc_get_current_season();
        $new_label = $current_season . ' Cocktails';
        
        // Replace the label text in the rendered HTML (match any seasonal name)
        foreach ($seasonal_names as $old_name) {
            $block_content = str_replace('>' . $old_name . '<', '>' . esc_html($new_label) . '<', $block_content);
        }
        
        $block_content = uc_replace_seasonal_hrefs($block_content, $new_url);
    }
    
    return $block_content;
}
add_filter('render_block', 'uc_filter_seasonal_nav_block', 10, 2);

/**
 * Keep the Welcome page's visible "Seasonal Cocktails" card generic, but point it
 * at the current season's page using the same date logic as the navigation.
 */
function uc_filter_welcome_seasonal_image_link($block_content, $block) {
    if (($block['blockName'] ?? '') !== 'core/image') {
        return $block_content;
    }

    if (!is_front_page() && !is_page('welcome')) {
        return $block_content;
    }

    if (strpos($block_content, 'Seasonal Cocktails') === false) {
        return $block_content;
    }

    return uc_replace_seasonal_hrefs($block_content, uc_get_current_seasonal_url());
}
add_filter('render_block', 'uc_filter_welcome_seasonal_image_link', 10, 2);

/**
 * Brand wp-login.php, including ?action=register.
 * The logo is the Custom Logo (Site Icon as fallback). Black in that
 * artwork is knocked out so it can sit on the light login splash.
 */
add_action( 'login_head', 'uc_login_logo_knockout_filter' );
function uc_login_logo_knockout_filter() {
	echo '<svg xmlns="http://www.w3.org/2000/svg" width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">'
		. '<filter id="uc-login-knockout-black" color-interpolation-filters="sRGB">'
		. '<feColorMatrix in="SourceGraphic" type="matrix" result="rgb" values="1 0 0 0 0  0 1 0 0 0  0 0 1 0 0  0 0 0 1 0"/>'
		. '<feColorMatrix in="SourceGraphic" type="matrix" result="lum" values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0.2126 0.7152 0.0722 0 0"/>'
		. '<feComponentTransfer in="lum" result="alpha"><feFuncA type="linear" slope="40" intercept="-0.35"/></feComponentTransfer>'
		. '<feComposite in="rgb" in2="alpha" operator="in"/>'
		. '</filter></svg>';
}
add_action( 'login_enqueue_scripts', 'uc_enqueue_login_styles' );
function uc_enqueue_login_styles() {
	$path = get_theme_file_path( 'styles/login.css' );
	if ( ! file_exists( $path ) ) {
		return;
	}

	wp_enqueue_style(
		'uc-login',
		get_theme_file_uri( 'styles/login.css' ),
		array( 'login' ),
		(string) filemtime( $path )
	);

	$logo_id = (int) get_theme_mod( 'custom_logo' );
	if ( ! $logo_id ) {
		$logo_id = (int) get_option( 'site_icon' );
	}

	$logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';
	$vars     = '';
	if ( $logo_url ) {
		$vars .= '--uc-login-logo:url(' . wp_json_encode( $logo_url ) . ');--uc-login-logo-display:block;';
	}

	if ( $vars ) {
		wp_add_inline_style( 'uc-login', ':root{' . $vars . '}' );
	}
}

add_filter( 'login_headerurl', 'uc_login_header_url' );
function uc_login_header_url() {
	return home_url( '/' );
}

add_filter( 'login_headertext', 'uc_login_header_text' );
function uc_login_header_text() {
	return get_bloginfo( 'name', 'display' );
}


?>