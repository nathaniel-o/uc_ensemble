<?php
/**
* Plugin Name: Drinks Plugin
* Plugin URI: notyet
* Description: Jetpack-based Lightbox & Image Carousel fn, with custom Drink [Post] Selection & Styles. Drink Posts taxonomy defined ___ ? 
 * Version: 1.0.15
* Author: Nathaniel
* License: GPL v2 or later
* Text Domain: drinks-plugin
*/

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('DRINKS_PLUGIN_VERSION', '1.0.15');
define('DRINKS_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('DRINKS_PLUGIN_URL', plugin_dir_url(__FILE__));

// Include global wrapper functions and shared image matching
require_once DRINKS_PLUGIN_PATH . 'includes/drink-image-matching.php';
require_once DRINKS_PLUGIN_PATH . 'includes/functions.php';
require_once DRINKS_PLUGIN_PATH . 'includes/migrate-drink-post-content.php';

// Load cocktail-images module
require_once DRINKS_PLUGIN_PATH . 'modules/cocktail-images/cocktail-images.php';

// NOTE: drinks-search module has been consolidated into this file
// Documentation files remain in modules/drinks-search/ for the admin viewer

/**
* Main Drinks Plugin Class
*/
class DrinksPlugin {

    /**
     * True while drink-post-content / pop-out is rendering its own core/post-title.
     *
     * @var bool
     */
    private $rendering_drink_title = false;
    
    /**
    * Constructor
    */
    public function __construct() {
        add_action('init', array($this, 'init'));
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_block_editor_assets'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_scripts'));
        add_action('wp_head', array($this, 'add_lightbox_styles'));
        add_action('wp_footer', array($this, 'add_carousel_overlay_html'), 1); // Add inside wp-site-blocks via footer
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_styles'));
        
        // AJAX handlers for carousel functionality
        add_action('wp_ajax_drinks_filter_carousel', array($this, 'handle_filter_carousel'));
        add_action('wp_ajax_nopriv_drinks_filter_carousel', array($this, 'handle_filter_carousel'));
        // //error_log('Drinks Plugin: AJAX handlers registered for drinks_filter_carousel');
        
        // Add AJAX action for pop out lightbox (drinks content)
        add_action('wp_ajax_get_drink_content', array($this, 'handle_get_drink_content'));
        add_action('wp_ajax_nopriv_get_drink_content', array($this, 'handle_get_drink_content'));
        add_action('wp_ajax_get_random_drink_comment', array($this, 'handle_random_drink_comment'));
        add_action('wp_ajax_nopriv_get_random_drink_comment', array($this, 'handle_random_drink_comment'));
        
        // Carousel lightbox functionality moved to frontend.js
        // add_action('wp_footer', array($this, 'add_carousel_lightbox_script'));
        
        // Admin: meta box and saving for drink metadata
        add_action('add_meta_boxes', array($this, 'add_drink_meta_box'));
        add_action('save_post', array($this, 'save_drink_meta'));
        add_filter('wp_insert_post_data', array($this, 'apply_drink_description_excerpt'), 20, 2);
        add_action('save_post', array($this, 'sync_drink_description_to_aioseo'), 20, 2);
        add_action('rest_after_insert_post', array($this, 'sync_drink_description_to_aioseo_after_rest'), 20, 3);
        add_filter('excerpt_allowed_wrapper_blocks', array($this, 'allow_drink_post_content_in_excerpts'));
        add_filter('get_the_excerpt', array($this, 'override_drink_excerpt_with_description'), 11, 2);
        
        // Admin: sync metadata functionality
        add_action('wp_ajax_sync_drinks_metadata', array($this, 'handle_sync_drinks_metadata'));
        add_action('wp_ajax_migrate_drink_post_content', array($this, 'handle_migrate_drink_post_content'));
        
        // Force root-level search URLs (prevents /page-slug/?s= pattern)
        // add_action('template_redirect', array($this, 'force_root_search_url'), 1);

        add_filter('render_block_core/image', array($this, 'filter_core_image_cocktail_behavior'), 20, 2);
        add_filter('render_block_core/post-title', array($this, 'filter_standalone_post_title_on_drink_singles'), 10, 2);
    }

    /**
     * Drink singles: title lives in drinks/drink-post-content, not the FSE template's post-title.
     */
    public function filter_standalone_post_title_on_drink_singles($block_content, $block) {
        if ($this->rendering_drink_title) {
            return $block_content;
        }

        if (!is_singular('post')) {
            return $block_content;
        }

        $post_id = get_queried_object_id();
        if ($post_id && (drinks_post_has_drink_taxonomy($post_id) || drinks_post_uses_drink_post_content($post_id))) {
            return '';
        }

        return $block_content;
    }

    /**
     * Pop-out / carousel markup only for images that resolve to a drink post.
     * Welcome (/welcome/) keeps category-card links; captions show the drink category.
     */
    public function filter_core_image_cocktail_behavior($block_content, $block) {
        if (!is_string($block_content) || $block_content === '') {
            return $block_content;
        }

        if (preg_match('/data-cocktail-carousel=["\']true["\']/', $block_content)) {
            return $block_content;
        }

        $attachment_id = drinks_get_attachment_id_from_image_block($block_content, $block);
        $drink_post_id = drinks_get_drink_post_id_from_attachment($attachment_id);

        global $page_id;
        if ($page_id === 'welcome' || is_page('welcome')) {
            $block_content = drinks_strip_cocktail_behavior_from_image_html($block_content);
            if ($drink_post_id) {
                $category = drinks_get_category_cocktails_label(
                    drinks_get_primary_category_name($drink_post_id)
                );
                if ($category !== '') {
                    $block_content = drinks_set_figcaption_text($block_content, $category);
                }
            }
            return $block_content;
        }

        if (!$drink_post_id) {
            return drinks_strip_cocktail_behavior_from_image_html($block_content);
        }

        $block_content = drinks_apply_cocktail_pop_out_to_image_html($block_content);
        return drinks_shorten_image_figcaption($block_content);
    }
    
    /**
    * Initialize the plugin
    */
    public function init() {
        // Plugin initialization
        load_plugin_textdomain('drinks-plugin', false, dirname(plugin_basename(__FILE__)) . '/languages');
        $this->register_blocks();
    }

    /**
     * Register plugin blocks.
     */
    public function register_blocks() {
        $block_dir = DRINKS_PLUGIN_PATH . 'blocks/drink-post-content';
        if (!is_dir($block_dir)) {
            return;
        }

        wp_register_script(
            'drinks-drink-post-content-editor',
            DRINKS_PLUGIN_URL . 'blocks/drink-post-content/editor.js',
            array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-data', 'wp-i18n'),
            file_exists($block_dir . '/editor.js') ? (string) filemtime($block_dir . '/editor.js') : DRINKS_PLUGIN_VERSION,
            true
        );

        register_block_type($block_dir);
    }
    
    
    
    /**
    * Enqueue block editor assets
    */
    public function enqueue_block_editor_assets() {
        // Check if built assets exist, otherwise fall back to source files
        $build_path = DRINKS_PLUGIN_PATH . 'build/';
        $build_url = DRINKS_PLUGIN_URL . 'build/';
        
        if (file_exists($build_path . 'index.js')) {
            // Use built assets
            wp_enqueue_script(
                'drinks-plugin-editor',
                $build_url . 'index.js',
                array('wp-blocks', 'wp-element', 'wp-editor', 'wp-components', 'wp-i18n', 'wp-hooks', 'wp-compose'),
                DRINKS_PLUGIN_VERSION,
                true
            );
            
            if (file_exists($build_path . 'style-index.css')) {
                wp_enqueue_style(
                    'drinks-plugin-editor-style',
                    $build_url . 'style-index.css',
                    array(),
                    DRINKS_PLUGIN_VERSION
                );
            }
        } else {
            // Fallback to source files (for development)
            wp_enqueue_script(
                'drinks-plugin-editor',
                DRINKS_PLUGIN_URL . 'js/editor.js',
                array('wp-blocks', 'wp-element', 'wp-editor', 'wp-components', 'wp-i18n', 'wp-hooks', 'wp-compose'),
                DRINKS_PLUGIN_VERSION,
                true
            );
            
            wp_enqueue_style(
                'drinks-plugin-editor-style',
                DRINKS_PLUGIN_URL . 'css/editor.css',
                array(),
                DRINKS_PLUGIN_VERSION
            );
        }
    }
    
    /**
    * Enqueue frontend scripts
    */
    public function enqueue_frontend_scripts() {
        // Directly enqueue Jetpack's slideshow assets if Jetpack is active
        if (file_exists(WP_PLUGIN_DIR . '/jetpack/_inc/blocks/slideshow/view.js')) {
            // Enqueue required WordPress dependencies
            wp_enqueue_script('wp-i18n');
            wp_enqueue_script('wp-escape-html');
            wp_enqueue_script('wp-dom-ready');
            
            // Enqueue Jetpack's slideshow view script with all dependencies
            wp_enqueue_script(
                'jetpack-slideshow-view',
                plugins_url('jetpack/_inc/blocks/slideshow/view.js'),
                array('wp-dom-ready', 'wp-i18n', 'wp-escape-html'),
                '1.0',
                true
            );
            
            // Set the base URL that Jetpack needs
            wp_add_inline_script(
                'jetpack-slideshow-view',
                'window.Jetpack_Block_Assets_Base_Url = "' . plugins_url('jetpack/_inc/blocks/') . '";',
                'before'
            );
            
            //error_log('Drinks Plugin: Jetpack slideshow assets enqueued');
        } else {
            //error_log('Drinks Plugin: Jetpack slideshow view.js not found');
        }
        
        // Prefer built assets; fall back to src when build is missing or older than source.
        $build_path = DRINKS_PLUGIN_PATH . 'build/';
        $build_url = DRINKS_PLUGIN_URL . 'build/';
        $src_path = DRINKS_PLUGIN_PATH . 'src/frontend.js';
        $build_file = $build_path . 'frontend.js';
        $use_build = file_exists($build_file)
            && filesize($build_file) > 1000
            && (!file_exists($src_path) || filemtime($build_file) >= filemtime($src_path));

        if ($use_build) {
            $frontend_script = $build_url . 'frontend.js';
        } else {
            $frontend_script = DRINKS_PLUGIN_URL . 'src/frontend.js';
        }

        $frontend_file = $use_build ? $build_file : $src_path;
        wp_enqueue_script(
            'drinks-plugin-frontend',
            $frontend_script,
            array('cocktail-images-frontend'),
            file_exists($frontend_file) ? (string) filemtime($frontend_file) : DRINKS_PLUGIN_VERSION,
            true
        );
        
        // Localize script with WordPress variables
        wp_localize_script(
            'drinks-plugin-frontend',
            'drinksPluginAjax',
            array(
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('drinks_plugin_nonce')
                )
            );
            
            // Pass WordPress home URL to JavaScript (handles subdirectory installs)
            wp_localize_script(
                'drinks-plugin-frontend',
                'drinksPluginConfig',
                array(
                    'homeUrl' => home_url('/'),
                    'notFoundHtml' => $this->get_404_content_html()
                )
            );
        }
            
            /**
            * Enqueue admin styles and scripts
            */
            public function enqueue_admin_styles() {
                wp_enqueue_style(
                    'drinks-plugin-admin',
                    DRINKS_PLUGIN_URL . 'css/admin.css',
                    array(),
                    DRINKS_PLUGIN_VERSION
                );
                
                // Inline script for "Get From Post" button in the Drink Details meta box
                wp_add_inline_script(
                    'drinks-plugin-editor',
                    '(function(wp, $) {
                        function getPostContent() {
                            if (wp && wp.data && wp.data.select) {
                                try {
                                    var editor = wp.data.select("core/editor");
                                    if (editor && editor.getEditedPostContent) {
                                        return editor.getEditedPostContent() || "";
                                    }
                                } catch (e) {}
                            }
                            var textarea = document.getElementById("content");
                            return textarea ? textarea.value || "" : "";
                        }
                        
                        function parseMediaTextList(html) {
                            var container = document.createElement("div");
                            container.innerHTML = html;
                            var ul = container.querySelector("ul");
                            if (!ul) {
                                return [];
                            }
                            var items = [];
                            ul.querySelectorAll("li").forEach(function(li) {
                                var text = li.textContent || "";
                                text = text.replace(/\\s+/g, " ").trim();
                                if (!text) {
                                    return;
                                }
                                var parts = text.split(":");
                                if (parts.length < 2) {
                                    return;
                                }
                                var label = parts[0].trim();
                                var value = parts.slice(1).join(":").trim();
                                if (!label || !value) {
                                    return;
                                }
                                items.push({
                                    label: label,
                                    value: value
                                });
                            });
                            return items;
                        }
                        
                        function fillDrinkMeta(items) {
                            var fields = [
                                { id: "drink_color", label: "Color" },
                                { id: "drink_glass", label: "Glass" },
                                { id: "drink_garnish1", label: "Garnish" },
                                { id: "drink_garnish2", label: "Garnish 2" },
                                { id: "drink_garnish3", label: "Garnish 3" },
                                { id: "drink_base", label: "Base" },
                                { id: "drink_ice", label: "Ice" }
                            ];
                            
                            fields.forEach(function(field) {
                                var input = document.getElementById(field.id);
                                if (!input) {
                                    return;
                                }
                                var match = items.find(function(item) {
                                    return item.label.toLowerCase() === field.label.toLowerCase();
                                });
                                if (!match) {
                                    return;
                                }
                                input.value = match.value;
                            });
                        }
                        
                        function handleClick() {
                            var content = getPostContent();
                            if (!content) {
                                return;
                            }
                            var items = parseMediaTextList(content);
                            if (!items.length) {
                                return;
                            }
                            fillDrinkMeta(items);
                        }
                        
                        function init() {
                            $(document).on("click", ".drinks-get-from-post-button", function(e) {
                                e.preventDefault();
                                handleClick();
                            });
                        }
                        
                        if (document.readyState === "complete" || document.readyState === "interactive") {
                            init();
                        } else {
                            document.addEventListener("DOMContentLoaded", init);
                        }
                    })(window.wp || {}, jQuery);'
                );
            }
            
            /**
            * Add lightbox styles
            */
            public function add_lightbox_styles() {
                // Enqueue frontend styles from external CSS file
                wp_enqueue_style(
                    'drinks-plugin-frontend-styles',
                    DRINKS_PLUGIN_URL . 'src/style.css',
                    array(),
                    DRINKS_PLUGIN_VERSION
                );
            }
            
            /**
            * AJAX handler for filter_carousel
            */
            public function handle_filter_carousel() {
                
                //error_log('Drinks Plugin: POST data: ' . print_r($_POST, true));
                
                // Get parameters from POST data
                $search_term = isset($_POST['search_term']) ? sanitize_text_field($_POST['search_term']) : '';
                $figcaption_text = isset($_POST['figcaption_text']) ? sanitize_text_field($_POST['figcaption_text']) : '';
                $show_content = isset($_POST['show_content']) ? intval($_POST['show_content']) : 0;
                $random = isset($_POST['random']) ? ($_POST['random'] === 'true' || $_POST['random'] === '1') : false;
                
                $num_slides = isset($_POST['num_slides']) ? intval($_POST['num_slides']) : 10;
                //error_log("handle_filter_carouselnumS_slides : " . $num_slides);
                
                // Get drink posts
                $drink_posts = $this->uc_get_drink_posts();
                
                // Use unified uc_image_carousel
                
                $options = array(
                    'drink_posts' => $drink_posts,
                    'num_slides' => $num_slides,
                    'show_titles' => 0,
                    'show_content' => $show_content
                );
                
                //  Parameters : $match_term (first slide) , $filter_term (R slides), $options (includes num_slides)
                //  * For Random, $match_term AND $filter_term must be false (empty string)
                if ($random) {
                    $filtered_carousel = $this->uc_image_carousel('', '', $options);
                } else if (!empty($search_term)) {
                    $filtered_carousel = $this->uc_image_carousel('', $search_term, $options);
                } else {
                    $filtered_carousel = $this->uc_image_carousel($figcaption_text, '', $options);
                }
                
                // Debug: Log what we're generating
                // //error_log('Drinks Plugin: AJAX filter_carousel - Generated carousel with length: ' . strlen($filtered_carousel));
                
                echo $filtered_carousel;
                // //error_log('Drinks Plugin: Sending response: ' . substr($filtered_carousel, 0, 100) . '...');
                
                wp_die(); // Required for proper AJAX response
            }
            
            /**
             * AJAX: permalink of a random published drink post, at the comment form.
             */
            public function handle_random_drink_comment() {
                $exclude_id = isset($_POST['exclude_id']) ? intval($_POST['exclude_id']) : 0;
                $post_id = $this->get_random_drink_post_id($exclude_id);

                if (!$post_id) {
                    wp_send_json_error('No drink posts found');
                    return;
                }

                $permalink = get_permalink($post_id);
                if (!$permalink) {
                    wp_send_json_error('Could not get permalink');
                    return;
                }

                wp_send_json_success(array(
                    'url' => $permalink . '#reply-title',
                ));
            }

            /**
             * Random published post that has a Drinks taxonomy term.
             * Prefers posts with comments open. Optionally skips the current post.
             *
             * @param int $exclude_id
             * @return int
             */
            private function get_random_drink_post_id($exclude_id = 0) {
                if (!taxonomy_exists('drinks')) {
                    return 0;
                }

                $args = array(
                    'post_type' => 'post',
                    'post_status' => 'publish',
                    'posts_per_page' => 1,
                    'orderby' => 'rand',
                    'comment_status' => 'open',
                    'fields' => 'ids',
                    'no_found_rows' => true,
                    'tax_query' => array(
                        array(
                            'taxonomy' => 'drinks',
                            'operator' => 'EXISTS',
                        ),
                    ),
                );

                if ($exclude_id > 0) {
                    $args['post__not_in'] = array($exclude_id);
                }

                $query = new WP_Query($args);
                $post_id = !empty($query->posts) ? (int) $query->posts[0] : 0;

                if (!$post_id) {
                    unset($args['comment_status']);
                    $query = new WP_Query($args);
                    $post_id = !empty($query->posts) ? (int) $query->posts[0] : 0;
                }

                if (!$post_id && $exclude_id > 0) {
                    unset($args['post__not_in'], $args['comment_status']);
                    $query = new WP_Query($args);
                    $post_id = !empty($query->posts) ? (int) $query->posts[0] : 0;
                }

                return $post_id;
            }

            /**
            * Handle AJAX request for pop out lightbox (drinks content)
            */
            public function handle_get_drink_content() {
                // //error_log('Drinks Plugin: handle_get_drink_content called');
                // //error_log('Drinks Plugin: POST data: ' . print_r($_POST, true));
                
                // Get image ID from POST data
                $image_id = isset($_POST['image_id']) ? intval($_POST['image_id']) : 0;
                // //error_log('Drinks Plugin: Image ID from POST: ' . $image_id);
                
                if ($image_id <= 0) {
                    //error_log('Drinks Plugin: Invalid image ID, sending error response');
                    wp_send_json_error('Invalid image ID');
                    return;
                }
                
                // Get the post ID associated with this image
                $post_id = $this->get_post_id_from_image($image_id);
                // //error_log('Drinks Plugin: Post ID found: ' . ($post_id ? $post_id : 'false'));
                
                if (!$post_id) {
                    // //error_log('Drinks Plugin: No post found for this image, sending error response');
                    wp_send_json_error('No post found for this image');
                    return;
                }
                
                $attachment_id = drinks_resolve_lightbox_attachment_id($image_id, $post_id);
                $image_data = drinks_randomize_attachment_for_render($attachment_id);

                // Generate drink content HTML
                $drink_content = $this->uc_generate_drink_content_html(
                    $post_id,
                    $image_data ? $image_data['src'] : '',
                    $image_data ? $image_data['alt'] : '',
                    $image_data ? (int) $image_data['attachment_id'] : $attachment_id
                );
                // //error_log('Drinks Plugin: Generated drink content length: ' . strlen($drink_content));
                
                if ($drink_content) {
                    // //error_log('Drinks Plugin: Sending success response with drink content');
                    wp_send_json_success($drink_content);
                } else {
                    // //error_log('Drinks Plugin: Could not generate drink content, sending error response');
                    wp_send_json_error('Could not generate drink content');
                }
            }
            
            /**
            * Get drink post ID from image attachment ID.
            * Featured image, attached parent, then title match — drinks taxonomy required.
            */
            private function get_post_id_from_image($image_id) {
                $post_id = drinks_get_drink_post_id_from_attachment($image_id);
                return $post_id > 0 ? $post_id : false;
            }
            
            /**
             * Shared drink display context for pop-out and drink-post-content block.
             *
             * @return array<string, mixed>|false
             */
            public function get_drink_display_context($post_id) {
                $post = get_post($post_id);
                if (!$post) {
                    return false;
                }

                $drinks = get_the_terms($post_id, 'drinks');
                $category_name = drinks_get_primary_category_name($post_id);
                if ($category_name === '') {
                    $category_name = 'Uncategorized';
                }

                $attachment_id = (int) get_post_thumbnail_id($post_id);
                $image_url = get_the_post_thumbnail_url($post_id, 'large');
                $image_alt = get_the_title($post_id);
                $render_attachment_id = $attachment_id;

                if ($attachment_id) {
                    $render_data = drinks_randomize_attachment_for_render($attachment_id);
                    if ($render_data) {
                        $image_url = $render_data['src'];
                        $render_attachment_id = (int) $render_data['attachment_id'];
                        if (!empty($render_data['alt'])) {
                            $image_alt = $render_data['alt'];
                        }
                    }
                }

                return array(
                    'post_id' => $post_id,
                    'title' => get_the_title($post_id),
                    'category_name' => $category_name,
                    'post_url' => wp_make_link_relative(get_permalink($post_id)),
                    'drinks' => $drinks,
                    'color' => get_post_meta($post_id, 'drink_color', true),
                    'glass' => get_post_meta($post_id, 'drink_glass', true),
                    'garnish' => get_post_meta($post_id, 'drink_garnish1', true),
                    'base' => get_post_meta($post_id, 'drink_base', true),
                    'ice' => get_post_meta($post_id, 'drink_ice', true),
                    'image_url' => $image_url,
                    'image_alt' => $image_alt,
                    'attachment_id' => $render_attachment_id,
                );
            }

            /**
             * Render post title for drink post content / pop-out lightbox via core/post-title block.
             */
            public function render_drink_post_title($post_id, $category_name = '', $post_url = '', $extra_class = '') {
                return $this->uc_render_popout_post_title($post_id, $category_name, $post_url, $extra_class);
            }

            /**
             * Render metadata list with carousel filter links (pop-out markup).
             */
            public function render_drink_metadata_list($post_id) {
                $context = $this->get_drink_display_context($post_id);
                if (!$context) {
                    return '';
                }

                $html = '<ul class="drink-metadata-list">';

                if (!empty($context['category_name']) && $context['category_name'] !== 'Uncategorized') {
                    $html .= '<li><em>Category</em>: <a href="#" class="drink-filter-link" data-filter="' . esc_attr($context['category_name']) . '">' . esc_html($context['category_name']) . '</a></li>';
                }

                $fields = array(
                    'color' => 'Color',
                    'glass' => 'Glass',
                    'garnish' => 'Garnish',
                    'base' => 'Base',
                    'ice' => 'Ice',
                );

                foreach ($fields as $key => $label) {
                    $value = $context[$key] ?? '';
                    if ($value === '') {
                        continue;
                    }

                    $display = $value;
                    if ($key === 'color' || $key === 'glass') {
                        if (substr_count($value, '/') > 1) {
                            $first_pos = strpos($value, '/');
                            $second_pos = strpos($value, '/', $first_pos + 1);
                            if ($second_pos !== false) {
                                $display = substr_replace($value, "/\n", $second_pos, 1);
                            }
                        }
                    }

                    $html .= '<li><em>' . esc_html($label) . '</em>: <a href="#" class="drink-filter-link" data-filter="' . esc_attr($value) . '">' . esc_html($display) . '</a></li>';
                }

                $html .= '</ul>';

                return $html;
            }

            /**
             * Add carousel filter links to editor-authored metadata lists.
             */
            public function enhance_drink_metadata_list_html($html) {
                if ($html === '' || stripos($html, '<li') === false) {
                    return $html;
                }

                $html = preg_replace_callback(
                    '/<li(\s[^>]*)?>(.*?)<\/li>/is',
                    function ($matches) {
                        $li_attrs = $matches[1] ?? '';
                        $inner = $matches[2];

                        if (stripos($inner, 'drink-filter-link') !== false || stripos($inner, 'data-filter=') !== false) {
                            return $matches[0];
                        }

                        $label = '';
                        $value_html = '';

                        if (preg_match('/<em[^>]*>(.*?)<\/em>\s*(.*)$/is', $inner, $parts)) {
                            $label = wp_strip_all_tags($parts[1]);
                            $value_html = $parts[2];
                        } else {
                            $text = trim(wp_strip_all_tags($inner));
                            $colon = strpos($text, ':');
                            if ($colon === false) {
                                return $matches[0];
                            }
                            $label = substr($text, 0, $colon);
                            $value_html = substr($text, $colon + 1);
                        }

                        // "Garnish 2:" already includes the separator; do not add a second colon.
                        $label = trim(preg_replace('/:\s*$/', '', trim($label)));
                        $value_text = trim(preg_replace('/^:\s*/', '', trim(wp_strip_all_tags($value_html))));
                        // "<em>Garnish</em> 2: Herb" stores the index outside the emphasis.
                        if (!preg_match('/\d$/', $label) && preg_match('/^(\d+)\s*:\s*(.+)$/s', $value_text, $indexed)) {
                            $label = trim($label . ' ' . $indexed[1]);
                            $value_text = trim($indexed[2]);
                        }

                        if ($label === '' || $value_text === '') {
                            return $matches[0];
                        }

                        $link = '<a href="#" class="drink-filter-link" data-filter="' . esc_attr($value_text) . '">' . esc_html($value_text) . '</a>';

                        return '<li' . $li_attrs . '><em>' . esc_html($label) . '</em>: ' . $link . '</li>';
                    },
                    $html
                );

                if (stripos($html, 'drink-metadata-list') === false && stripos($html, '<ul') !== false) {
                    $html = preg_replace('/<ul(\s[^>]*)?>/i', '<ul class="drink-metadata-list"$1>', $html, 1);
                    $html = preg_replace('/<ul>/i', '<ul class="drink-metadata-list">', $html, 1);
                }

                return $html;
            }

            /**
             * True when list HTML is empty or placeholder-only (labels without values).
             */
            public function drink_metadata_list_is_placeholder($html) {
                if ($html === '' || !preg_match('/<li\b/i', $html)) {
                    return true;
                }

                return !preg_match('/<li[^>]*>.*?<\/em>\s*:\s*\S/is', $html);
            }

            /**
             * Resolve drink image for drink-post-content block render.
             *
             * @return array{image_url:string,image_alt:string,attachment_id:int}
             */
            public function resolve_drink_post_content_image($post_id, $attributes = array(), $inner_content = '') {
                $context = $this->get_drink_display_context($post_id);
                $fallback = array(
                    'image_url' => $context ? $context['image_url'] : '',
                    'image_alt' => $context ? $context['image_alt'] : get_the_title($post_id),
                    'attachment_id' => $context ? (int) $context['attachment_id'] : (int) get_post_thumbnail_id($post_id),
                );

                $image_id = !empty($attributes['imageId']) ? (int) $attributes['imageId'] : 0;

                if ($image_id <= 0 && !empty($inner_content) && preg_match('/wp-image-(\d+)/', $inner_content, $matches)) {
                    $image_id = (int) $matches[1];
                }

                if ($image_id <= 0) {
                    return $fallback;
                }

                $render_data = drinks_randomize_attachment_for_render($image_id);
                if ($render_data) {
                    return array(
                        'image_url' => $render_data['src'],
                        'image_alt' => !empty($attributes['imageAlt']) ? $attributes['imageAlt'] : ($render_data['alt'] ?: $fallback['image_alt']),
                        'attachment_id' => (int) $render_data['attachment_id'],
                    );
                }

                $image_url = !empty($attributes['imageUrl']) ? $attributes['imageUrl'] : wp_get_attachment_image_url($image_id, 'large');
                if (!$image_url) {
                    return $fallback;
                }

                return array(
                    'image_url' => $image_url,
                    'image_alt' => !empty($attributes['imageAlt']) ? $attributes['imageAlt'] : get_post_meta($image_id, '_wp_attachment_image_alt', true),
                    'attachment_id' => $image_id,
                );
            }

            /**
             * Description saved on the drink-post-content block, or null when that field was never set.
             *
             * @param string $content Post content.
             * @return string|null
             */
            public function drink_post_content_saved_description($content) {
                if (!is_string($content) || strpos($content, 'wp:drinks/drink-post-content') === false) {
                    return null;
                }

                $block = drinks_migrate_find_block(parse_blocks($content), 'drinks/drink-post-content');
                if (!$block || empty($block['attrs']) || !is_array($block['attrs']) || !array_key_exists('description', $block['attrs'])) {
                    return null;
                }

                $description = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $block['attrs']['description'])));
                return sanitize_text_field($description);
            }

            /**
             * Post content with the drink description attribute removed, for search and carousel matching.
             *
             * @param string $content Raw post content.
             * @return string
             */
            public function drink_content_without_description($content) {
                if (!is_string($content) || $content === '' || strpos($content, '"description"') === false) {
                    return is_string($content) ? $content : '';
                }
                if (strpos($content, 'wp:drinks/drink-post-content') === false) {
                    return $content;
                }

                $blocks = parse_blocks($content);
                $changed = false;
                $strip = function (&$nodes) use (&$strip, &$changed) {
                    foreach ($nodes as &$block) {
                        if (!is_array($block)) {
                            continue;
                        }
                        if (($block['blockName'] ?? '') === 'drinks/drink-post-content' && isset($block['attrs']['description'])) {
                            unset($block['attrs']['description']);
                            $changed = true;
                        }
                        if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
                            $strip($block['innerBlocks']);
                        }
                    }
                };
                $strip($blocks);

                return $changed ? serialize_blocks($blocks) : $content;
            }

            /**
             * Excerpt text for search. The drink description is stored as the excerpt for SEO
             * and is not part of carousel or search matching.
             *
             * @param array $drink Drink row.
             * @return string
             */
            private function drink_search_excerpt($drink) {
                $excerpt = isset($drink['excerpt']) ? (string) $drink['excerpt'] : '';
                $description = $this->drink_post_content_saved_description(isset($drink['content']) ? $drink['content'] : '');
                if ($description !== null && $description !== '' && $excerpt === $description) {
                    return '';
                }

                return $excerpt;
            }

            /**
             * Let WordPress build a drink excerpt from the metadata list inside the drink block.
             *
             * @param string[] $allowed_wrapper_blocks Wrapper blocks whose inner blocks can form an excerpt.
             * @return string[]
             */
            public function allow_drink_post_content_in_excerpts($allowed_wrapper_blocks) {
                if (!is_array($allowed_wrapper_blocks)) {
                    $allowed_wrapper_blocks = array();
                }
                if (!in_array('drinks/drink-post-content', $allowed_wrapper_blocks, true)) {
                    $allowed_wrapper_blocks[] = 'drinks/drink-post-content';
                }
                return $allowed_wrapper_blocks;
            }

            /**
             * A saved drink description replaces the generated excerpt.
             *
             * @param string       $excerpt Excerpt text.
             * @param WP_Post|null $post    Post object.
             * @return string
             */
            public function override_drink_excerpt_with_description($excerpt, $post = null) {
                $post = get_post($post);
                if (!$post || $post->post_type !== 'post') {
                    return $excerpt;
                }

                $description = $this->drink_post_content_saved_description($post->post_content);
                if ($description === null || $description === '') {
                    return $excerpt;
                }

                return $description;
            }

            /**
             * Save the drink description as the excerpt. An empty description leaves the excerpt
             * blank so WordPress can use the first 55 words of the drink content.
             *
             * @param array $data    Slashed post data.
             * @param array $postarr Post array.
             * @return array
             */
            public function apply_drink_description_excerpt($data, $postarr) {
                if (!is_array($data) || ($data['post_type'] ?? '') !== 'post') {
                    return $data;
                }
                if (in_array($data['post_status'] ?? '', array('auto-draft', 'inherit'), true)) {
                    return $data;
                }

                $description = $this->drink_post_content_saved_description(wp_unslash($data['post_content'] ?? ''));
                if ($description !== null && $description !== '') {
                    $data['post_excerpt'] = $description;
                    return $data;
                }

                $post_id = isset($postarr['ID']) ? (int) $postarr['ID'] : 0;
                if ($post_id <= 0) {
                    return $data;
                }

                $previous = get_post($post_id);
                if (!$previous) {
                    return $data;
                }

                $previous_description = $this->drink_post_content_saved_description($previous->post_content);
                $incoming_excerpt = isset($data['post_excerpt']) ? trim(wp_unslash((string) $data['post_excerpt'])) : '';
                if ($previous_description !== null && $previous_description !== '' && $incoming_excerpt === $previous_description) {
                    $data['post_excerpt'] = '';
                }

                return $data;
            }

            /**
             * True when the post is a drink post.
             *
             * @param int $post_id Post ID.
             * @return bool
             */
            private function is_drink_post($post_id) {
                $post_id = (int) $post_id;
                return $post_id > 0 && (
                    drinks_post_has_drink_taxonomy($post_id)
                    || drinks_post_uses_drink_post_content($post_id)
                );
            }

            /**
             * Drink posts, any status except auto-draft and trash.
             *
             * @return WP_Post[]
             */
            private function get_drink_posts_for_excerpts() {
                $posts = get_posts(array(
                    'post_type' => 'post',
                    'post_status' => array('publish', 'draft', 'pending', 'future', 'private'),
                    'numberposts' => -1,
                    'orderby' => 'ID',
                    'order' => 'ASC',
                ));

                $drinks = array();
                foreach ($posts as $post) {
                    if ($post instanceof WP_Post && $this->is_drink_post($post->ID)) {
                        $drinks[] = $post;
                    }
                }

                return $drinks;
            }

            /**
             * Count drink posts whose stored excerpt is empty.
             *
             * @return int
             */
            public function count_empty_drink_excerpts() {
                $count = 0;
                foreach ($this->get_drink_posts_for_excerpts() as $post) {
                    if (trim((string) $post->post_excerpt) === '') {
                        ++$count;
                    }
                }
                return $count;
            }

            /**
             * Write the generated excerpt into drink posts whose excerpt is empty.
             * A saved description wins; otherwise WordPress uses the first 55 words.
             *
             * @return array{filled:int,skipped:int,failed:int}
             */
            public function fill_empty_drink_excerpts() {
                $filled = 0;
                $skipped = 0;
                $failed = 0;

                foreach ($this->get_drink_posts_for_excerpts() as $post) {
                    if (trim((string) $post->post_excerpt) !== '') {
                        ++$skipped;
                        continue;
                    }

                    $excerpt = trim(wp_strip_all_tags(get_the_excerpt($post)));
                    if ($excerpt === '') {
                        ++$failed;
                        continue;
                    }

                    $updated = wp_update_post(array(
                        'ID' => $post->ID,
                        'post_excerpt' => $excerpt,
                    ), true);

                    if (is_wp_error($updated) || !$updated) {
                        ++$failed;
                        continue;
                    }

                    ++$filled;
                }

                return array(
                    'filled' => $filled,
                    'skipped' => $skipped,
                    'failed' => $failed,
                );
            }

            /**
             * Write the drink description into All in One SEO so the meta description is not the list.
             *
             * @param int          $post_id Post ID.
             * @param WP_Post|null $post    Post object.
             */
            public function sync_drink_description_to_aioseo($post_id, $post = null) {
                static $syncing = false;
                if ($syncing) {
                    return;
                }

                $post_id = (int) $post_id;
                if ($post_id <= 0 || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
                    return;
                }

                if (!$post instanceof WP_Post) {
                    $post = get_post($post_id);
                }
                if (!$post || $post->post_type !== 'post') {
                    return;
                }

                $description = $this->drink_post_content_saved_description($post->post_content);
                if ($description === null || $description === '') {
                    return;
                }

                if (!function_exists('aioseo') || !class_exists('\AIOSEO\Plugin\Common\Models\Post')) {
                    return;
                }

                $aioseo_post = \AIOSEO\Plugin\Common\Models\Post::getPost($post_id);
                $current = ($aioseo_post && isset($aioseo_post->description)) ? sanitize_text_field((string) $aioseo_post->description) : '';
                if ($current === $description) {
                    return;
                }

                $syncing = true;
                try {
                    \AIOSEO\Plugin\Common\Models\Post::savePost($post_id, array(
                        'description' => $description,
                    ));
                } finally {
                    $syncing = false;
                }
            }

            /**
             * Block editor saves AIOSEO meta after save_post. Write the description again after that.
             *
             * @param WP_Post         $post     Inserted post.
             * @param WP_REST_Request $request  Request.
             * @param bool            $creating Whether this is a new post.
             */
            public function sync_drink_description_to_aioseo_after_rest($post, $request, $creating) {
                unset($request, $creating);
                if (!$post instanceof WP_Post) {
                    return;
                }
                $fresh = get_post($post->ID);
                $this->sync_drink_description_to_aioseo($post->ID, $fresh instanceof WP_Post ? $fresh : $post);
            }

            /**
             * Description paragraph for the drink page, under the photo and metadata list.
             *
             * @param array $attributes Block attributes.
             * @return string
             */
            public function render_drink_post_description($attributes = array()) {
                $description = isset($attributes['description']) ? (string) $attributes['description'] : '';
                $description = sanitize_text_field(trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($description))));
                if ($description === '') {
                    return '';
                }

                return '<p class="drinks-drink-post-content__description">' . esc_html($description) . '</p>';
            }

            /**
             * Render drink-post-content block on single drink posts.
             */
            public function render_drink_post_content($post_id, $inner_content = '', $attributes = array()) {
                $context = $this->get_drink_display_context($post_id);
                if (!$context) {
                    return '';
                }

                $image = $this->resolve_drink_post_content_image($post_id, $attributes, $inner_content);

                $list_html = trim($inner_content);
                if ($this->drink_metadata_list_is_placeholder($list_html)) {
                    $generated = $this->render_drink_metadata_list($post_id);
                    if (stripos($generated, '<li') !== false) {
                        $list_html = $generated;
                    }
                } else {
                    $list_html = $this->enhance_drink_metadata_list_html($list_html);
                }

                $html = '<div class="wp-block-group pop-off is-layout-flow wp-block-group-is-layout-flow">';
                $html .= '<div class="wp-block-media-text alignwide is-stacked-on-mobile">';
                $html .= '<figure class="wp-block-media-text__media">';
                $html .= '<img src="' . esc_url($image['image_url']) . '" alt="' . esc_attr($image['image_alt']) . '" class="wp-image-' . esc_attr($image['attachment_id'] ? $image['attachment_id'] : $post_id) . '" data-drink-category="' . esc_attr($context['category_name']) . '" data-drink-url="' . esc_url($context['post_url']) . '" />';
                $html .= '</figure>';
                $html .= '<div class="wp-block-media-text__content">';
                $html .= $this->render_drink_post_title($post_id, $context['category_name'], $context['post_url'], 'uc-drink-post-title');
                $html .= $list_html;
                $html .= '</div>';
                $html .= '</div>';
                if (is_singular('post') && (int) get_queried_object_id() === (int) $post_id) {
                    $html .= $this->render_drink_post_description($attributes);
                }
                $html .= '</div>';

                return $html;
            }

            /**
            * Render post title for pop-out lightbox via core/post-title block.
            */
            private function uc_render_popout_post_title( $post_id, $category_name, $post_url, $extra_class = '' ) {
                $post = get_post( $post_id );
                if ( ! $post ) {
                    return '';
                }

                $title_class = trim( 'drink-popout-title ' . $extra_class );

                $previous_post = $GLOBALS['post'] ?? null;
                $GLOBALS['post'] = $post;
                setup_postdata( $post );

                $title_html = '';
                $this->rendering_drink_title = true;
                try {
                    $title_html = render_block(
                        array(
                            'blockName' => 'core/post-title',
                            'attrs'     => array(
                                'level'     => 1,
                                'className' => $title_class,
                            ),
                        )
                    );
                } finally {
                    $this->rendering_drink_title = false;
                }

                wp_reset_postdata();
                if ( $previous_post instanceof WP_Post ) {
                    $GLOBALS['post'] = $previous_post;
                    setup_postdata( $previous_post );
                } else {
                    unset( $GLOBALS['post'] );
                }

                if ( empty( $title_html ) ) {
                    return sprintf(
                        '<h1 class="wp-block-post-title %1$s" data-drink-category="%2$s" data-drink-url="%3$s">%4$s</h1>',
                        esc_attr( $title_class ),
                        esc_attr( $category_name ),
                        esc_url( $post_url ),
                        esc_html( get_the_title( $post_id ) )
                    );
                }

                return preg_replace(
                    '/^<h1\b/',
                    sprintf(
                        '<h1 data-drink-category="%s" data-drink-url="%s"',
                        esc_attr( $category_name ),
                        esc_url( $post_url )
                    ),
                    $title_html,
                    1
                );
            }

            /**
            * Generate drink content HTML for pop out lightbox
            */
            public function uc_generate_drink_content_html($post_id, $image_url = '', $image_alt = '', $attachment_id = 0) {
                $context = $this->get_drink_display_context($post_id);
                if (!$context) {
                    return false;
                }

                if (!empty($image_url)) {
                    $context['image_url'] = $image_url;
                }
                if (!empty($image_alt)) {
                    $context['image_alt'] = $image_alt;
                }
                if ($attachment_id) {
                    $context['attachment_id'] = (int) $attachment_id;
                }

                $html = '<div class="wp-block-media-text alignwide is-stacked-on-mobile">';
                $html .= '<figure class="wp-block-media-text__media">';
                $html .= '<img src="' . esc_url($context['image_url']) . '" alt="' . esc_attr($context['image_alt']) . '" class="wp-image-' . esc_attr($context['attachment_id'] ? $context['attachment_id'] : $post_id) . '" data-drink-category="' . esc_attr($context['category_name']) . '" data-drink-url="' . esc_url($context['post_url']) . '" />';
                $html .= '</figure>';
                $html .= '<div class="wp-block-media-text__content">';
                $html .= $this->render_drink_post_title($post_id, $context['category_name'], $context['post_url']);
                $html .= $this->render_drink_metadata_list($post_id);
                $html .= '</div>';
                $html .= '</div>';

                return $html;
            }
            
            /**
            * Retrieve Published Drink Posts from DB (Frontend Use)
            * 
            * U2: get_published_drink_posts() - Returns ONLY published posts
            * Used by: handle_filter_carousel(), handle_get_drink_content()
            * 
            * @return array Array of drink post data
            */
            public function uc_get_drink_posts() {
                // Get published drink posts directly (consolidated from drinks-search module)
                $posts = $this->get_published_drink_posts_raw();
                
                // Transform WP_Post objects into custom array format with expanded search fields
                $drink_posts = array();
                foreach ($posts as $post) {
                    // Get featured image ID and data
                    $thumbnail_id = get_post_thumbnail_id($post->ID);
                    $thumbnail_alt = '';
                    $thumbnail_title = '';
                    $thumbnail_caption = '';
                    $thumbnail_description = '';
                    
                    if ($thumbnail_id) {
                        $thumbnail_alt = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true);
                        $thumbnail_post = get_post($thumbnail_id);
                        if ($thumbnail_post) {
                            $thumbnail_title = $thumbnail_post->post_title;
                            $thumbnail_caption = $thumbnail_post->post_excerpt;
                            $thumbnail_description = $thumbnail_post->post_content;
                        }
                    }
                    
                    $drink_posts[] = array(
                        'id' => $post->ID,
                        'title' => $post->post_title,
                        'permalink' => get_permalink($post->ID),
                        'thumbnail' => get_the_post_thumbnail_url($post->ID, 'large'),
                        'thumbnail_id' => $thumbnail_id,
                        'excerpt' => $post->post_excerpt,
                        // Expanded searchable fields
                        'content' => $post->post_content,
                        'thumbnail_alt' => $thumbnail_alt,
                        'thumbnail_title' => $thumbnail_title,
                        'thumbnail_caption' => $thumbnail_caption,
                        'thumbnail_description' => $thumbnail_description,
                    );
                }
                
                return $drink_posts;
            }
            
            /**
             * Get Published Drink Posts (Raw WP_Post objects)
             * 
             * Consolidated from: modules/drinks-search/includes/class-drinks-search.php
             * Retrieves only published posts with 'drinks' taxonomy.
             * 
             * @return array Array of WP_Post objects
             */
            public function get_published_drink_posts_raw() {
                $args = array(
                    'post_type' => 'post',
                    'post_status' => 'publish',
                    'posts_per_page' => -1,
                    'tax_query' => array(
                        array(
                            'taxonomy' => 'drinks',
                            'operator' => 'EXISTS'
                        )
                    )
                );
                
                $query = new WP_Query($args);
                $posts = [];
                
                if ($query->have_posts()) {
                    while ($query->have_posts()) {
                        $query->the_post();
                        $posts[] = get_post(get_the_ID());
                    }
                    wp_reset_postdata();
                }
                
                return $posts;
            }
            
            /**
             * Get All Drink Posts Query (includes drafts, pending, etc.)  |  ADMIN ONLY 
             * 
             * Consolidated from: modules/drinks-search/includes/class-drinks-search.php
             * Use Case: Admin operations, total counts
             * 
             * @return WP_Query Query object with all drink posts
             */
            public function get_all_drink_posts_query() {
                $args = array(
                    'post_type' => 'post',
                    'tax_query' => array(
                        array(
                            'taxonomy' => 'drinks',
                            'operator' => 'EXISTS'
                        )
                    ),
                    'posts_per_page' => -1
                );
                
                return new WP_Query($args);
            }
            
            /**
             * Get All Media Attachments  |  ADMIN ONLY 
             * 
             * Consolidated from: modules/drinks-search/includes/class-drinks-search.php
             * Retrieves ALL media files from WordPress Media Library.
             * 
             * @return array Array of attachment data with full metadata
             */
            public function get_all_media_attachments() {
                $args = array(
                    'post_type' => 'attachment',
                    'post_status' => 'inherit',
                    'posts_per_page' => -1,
                    'meta_query' => array(
                        array(
                            'key' => '_wp_attached_file',
                            'compare' => 'EXISTS'
                        )
                    )
                );
                
                $query = new WP_Query($args);
                $attachments = [];
                
                if ($query->have_posts()) {
                    while ($query->have_posts()) {
                        $query->the_post();
                        $attachment_id = get_the_ID();
                        
                        // Get attachment metadata
                        $metadata = wp_get_attachment_metadata($attachment_id);
                        $file = get_attached_file($attachment_id);
                        
                        $attachments[] = [
                            'id' => $attachment_id,
                            'title' => get_the_title($attachment_id),
                            'alt' => get_post_meta($attachment_id, '_wp_attachment_image_alt', true),
                            'caption' => get_the_excerpt($attachment_id),
                            'description' => get_the_content($attachment_id),
                            'file' => $file,
                            'url' => wp_get_attachment_url($attachment_id),
                            'metadata' => $metadata
                        ];
                    }
                    wp_reset_postdata();
                }
                
                return $attachments;
            }
            
            /**
             * Normalize text for drink search matching.
             * WordPress has no public normalize API for search; core uses remove_accents()
             * and internal WP_Query::parse_search() tokenization only.
             */
            public function normalize_search_text($text) {
                if ($text === null || $text === '') {
                    return '';
                }
                
                $text = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $text = remove_accents($text);
                $text = strtolower($text);
                $text = preg_replace("/[''`´]|[\x{2018}\x{2019}\x{2032}]|[\x{02BC}]/u", '', $text);
                $text = preg_replace('/[^a-z0-9\s]/u', ' ', $text);
                $text = preg_replace('/\s+/', ' ', $text);
                
                return trim($text);
            }
            
            /**
             * Stopwords excluded from search term matching (mirrors WP_Query::get_search_stopwords()).
             *
             * @return string[]
             */
            private function get_search_stopwords() {
                static $stopwords = null;
                
                if ($stopwords !== null) {
                    return $stopwords;
                }
                
                $words = explode(
                    ',',
                    _x(
                        'about,an,are,as,at,be,by,com,for,from,how,in,is,it,of,on,or,that,the,this,to,was,what,when,where,who,will,with,www',
                        'Comma-separated list of search stopwords in your language'
                    )
                );
                
                $stopwords = array();
                foreach ($words as $word) {
                    $word = trim($word, "\r\n\t ");
                    if ($word !== '') {
                        $stopwords[] = $word;
                    }
                }
                
                $stopwords = apply_filters('wp_search_stopwords', $stopwords);
                
                return $stopwords;
            }
            
            /**
             * Filter raw query terms (mirrors WP_Query::parse_search_terms()).
             *
             * @param string[] $terms
             * @return string[]
             */
            private function filter_search_terms($terms) {
                $strtolower = function_exists('mb_strtolower') ? 'mb_strtolower' : 'strtolower';
                $checked = array();
                $stopwords = $this->get_search_stopwords();
                
                foreach ($terms as $term) {
                    if (preg_match('/^".+"$/', $term)) {
                        $term = trim($term, "\"'");
                    } else {
                        $term = trim($term, "\"' ");
                    }
                    
                    if ($term === '' || (strlen($term) === 1 && preg_match('/^[a-z\-]$/i', $term))) {
                        continue;
                    }
                    
                    if (in_array(call_user_func($strtolower, $term), $stopwords, true)) {
                        continue;
                    }
                    
                    $checked[] = $term;
                }
                
                return $checked;
            }
            
            /**
             * Split a search query into normalized tokens (AND logic across tokens).
             * Tokenization mirrors WP_Query::parse_search(); each token must match a whole
             * corpus word (or a quoted phrase as a contiguous substring).
             */
            public function parse_search_tokens($query) {
                $query = stripslashes((string) $query);
                $query = str_replace(array("\r", "\n"), '', $query);
                
                if ($query === '') {
                    return array();
                }
                
                $raw_terms = array();
                
                if (preg_match_all('/".*?("|$)|((?<=[\t ",+])|^)[^\t ",+]+/', $query, $matches)) {
                    $raw_terms = $this->filter_search_terms($matches[0]);
                    
                    if ($raw_terms === array() || count($raw_terms) > 9) {
                        $raw_terms = array($query);
                    }
                } else {
                    $raw_terms = array($query);
                }
                
                $tokens = array();
                foreach ($raw_terms as $term) {
                    $normalized = $this->normalize_search_text($term);
                    if ($normalized !== '') {
                        $tokens[] = $normalized;
                    }
                }
                
                return $tokens;
            }
            
            /**
             * Normalized corpus split into whole-word tokens for matching.
             *
             * @return string[]
             */
            private function corpus_to_word_tokens($corpus) {
                if ($corpus === '') {
                    return array();
                }
                
                return explode(' ', $corpus);
            }
            
            /**
             * Public: normalized search corpus for a drink post ID.
             * Same fields/tokenization as carousel filtered search.
             *
             * @param int $post_id Drink post ID.
             * @return string Normalized searchable corpus (may be empty).
             */
            public function get_drink_search_corpus_by_id($post_id) {
                $post_id = (int) $post_id;
                $post = get_post($post_id);
                if (!$post) {
                    return '';
                }

                $thumbnail_id = get_post_thumbnail_id($post_id);
                $thumbnail_alt = '';
                $thumbnail_title = '';
                $thumbnail_caption = '';
                $thumbnail_description = '';

                if ($thumbnail_id) {
                    $thumbnail_alt = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true);
                    $thumbnail_post = get_post($thumbnail_id);
                    if ($thumbnail_post) {
                        $thumbnail_title = $thumbnail_post->post_title;
                        $thumbnail_caption = $thumbnail_post->post_excerpt;
                        $thumbnail_description = $thumbnail_post->post_content;
                    }
                }

                $drink = array(
                    'id' => $post_id,
                    'title' => $post->post_title,
                    'excerpt' => $post->post_excerpt,
                    'content' => $post->post_content,
                    'thumbnail_id' => $thumbnail_id,
                    'thumbnail_alt' => $thumbnail_alt,
                    'thumbnail_title' => $thumbnail_title,
                    'thumbnail_caption' => $thumbnail_caption,
                    'thumbnail_description' => $thumbnail_description,
                );

                return $this->build_drink_search_corpus($drink, $post_id);
            }

            /**
             * Public: search stopwords used by carousel/gallery filter matching.
             *
             * @return string[]
             */
            public function get_drink_search_stopwords() {
                return $this->get_search_stopwords();
            }

            /**
             * Build normalized searchable corpus from all drink fields.
             */
            private function build_drink_search_corpus($drink, $post_id) {
                $parts = array(
                    $drink['title'],
                    $this->drink_search_excerpt($drink),
                    $this->drink_content_without_description(isset($drink['content']) ? $drink['content'] : ''),
                    $drink['thumbnail_alt'],
                    $drink['thumbnail_title'],
                    $drink['thumbnail_caption'],
                    $drink['thumbnail_description'],
                );
                
                $metadata_fields = array(
                    'drink_color',
                    'drink_glass',
                    'drink_garnish1',
                    'drink_garnish2',
                    'drink_base',
                    'drink_ice',
                );
                
                foreach ($metadata_fields as $field) {
                    $meta_value = get_post_meta($post_id, $field, true);
                    if (!empty($meta_value)) {
                        $parts[] = $meta_value;
                    }
                }
                
                if (!empty($drink['thumbnail_id'])) {
                    $image_meta = wp_get_attachment_metadata($drink['thumbnail_id']);
                    if (!empty($image_meta['image_meta'])) {
                        foreach (array('title', 'caption', 'keywords') as $meta_key) {
                            if (!empty($image_meta['image_meta'][$meta_key])) {
                                $value = $image_meta['image_meta'][$meta_key];
                                if (is_array($value)) {
                                    $parts = array_merge($parts, $value);
                                } else {
                                    $parts[] = $value;
                                }
                            }
                        }
                    }
                }
                
                $drinks_terms = get_the_terms($post_id, 'drinks');
                if (!empty($drinks_terms) && !is_wp_error($drinks_terms)) {
                    foreach ($drinks_terms as $term) {
                        $parts[] = $term->name;
                    }
                }
                
                return $this->normalize_search_text(implode(' ', array_filter($parts, 'strlen')));
            }
            
            /**
             * Check if a drink matches all search tokens anywhere in its searchable fields.
             * Single-word tokens must match a whole corpus word; multi-word tokens (quoted
             * phrases or sentence fallback) must appear as a contiguous substring.
             */
            private function drink_matches_search_filter($drink, $tokens) {
                if (empty($tokens)) {
                    return false;
                }
                
                $corpus = $this->build_drink_search_corpus($drink, $drink['id']);
                
                if ($corpus === '') {
                    return false;
                }
                
                $corpus_words = $this->corpus_to_word_tokens($corpus);
                
                foreach ($tokens as $token) {
                    if (strpos($token, ' ') !== false) {
                        if (strpos($corpus, $token) === false) {
                            return false;
                        }
                        continue;
                    }
                    
                    if (!in_array($token, $corpus_words, true)) {
                        return false;
                    }
                }
                
                return true;
            }
            
            /**
            * Unified image carousel generator
            * Supports: random mode, clicked-image-first mode, and filter mode
            * @param string $match_term Text from clicked image caption to prioritize that image first
            * @param string $filter_term Search term to filter drink posts by title
            * @param array $options Settings array with keys: drink_posts (required), num_slides (default 5), show_titles (default 0), show_content (default 0)
            * For Random, $match_term AND $filter_term must be false (empty string)
            * 
            */
            public function uc_image_carousel($match_term = '', $filter_term = '', $options = array()) {
                
                
                // Extract options with defaults
                $drink_posts = isset($options['drink_posts']) ? $options['drink_posts'] : array();
                $num_slides = isset($options['num_slides']) ? intval($options['num_slides']) : 10;
                $show_titles = isset($options['show_titles']) ? intval($options['show_titles']) : 0;
                $show_content = isset($options['show_content']) ? intval($options['show_content']) : 0;
                
                $slideshow_images = array();
                $used_ids = array();
                $filtered_count = 0; // Track count of filtered drinks
                $total_drinks = count($drink_posts); // Track total available drinks for "of Y" display
                
                /**
                * Helper function to add random slides to fill remaining slots
                */
                $add_random_slides = function(&$slideshow_images, &$used_ids, &$drink_posts, $target_count) {
                    $attempts = 0;
                    $max_attempts = count($drink_posts) + $target_count;

                    while (count($slideshow_images) < $target_count && !empty($drink_posts)) {
                        if (++$attempts > $max_attempts) {
                            break;
                        }

                        $random_index = array_rand($drink_posts);
                        $random_drink = $drink_posts[$random_index];

                        // Always consume from pool so duplicate post titles cannot spin forever
                        unset($drink_posts[$random_index]);
                        $drink_posts = array_values($drink_posts);

                        if (in_array($random_drink['id'], $used_ids, true)) {
                            continue;
                        }

                        $slide = drinks_randomize_drink_for_carousel_slide($random_drink);
                        if (drinks_carousel_slide_has_image($slide)) {
                            $slideshow_images[] = $slide;
                            $used_ids[] = $random_drink['id'];
                        }
                    }
                };
                
                // MODE 1: Filter mode - filter by search term
                if (!empty($filter_term)) {
                    //error_log('Drinks Plugin: MODE 1 - Filter mode with term: ' . $filter_term);
                    //error_log('Drinks Plugin: MODE 1 - num_slides parameter = ' . $num_slides);
                    $search_tokens = $this->parse_search_tokens($filter_term);
                    $filtered_drinks = array_filter($drink_posts, function($drink) use ($search_tokens) {
                        return $this->drink_matches_search_filter($drink, $search_tokens);
                    });
                    $filtered_drinks = array_values($filtered_drinks);
                    $filtered_count = count($filtered_drinks); // Store the count
                    
                    // For filter mode: use num_slides option (or fewer if fewer matches)
                    $dynamic_slide_count = min($filtered_count, $num_slides);
                    
                    //error_log('Drinks Plugin: MODE 1 - filtered_count = ' . $filtered_count . ', dynamic_slide_count = ' . $dynamic_slide_count);
                    
                    // Add matching drinks only (no random supplement)
                    $filter_attempts = 0;
                    $max_filter_attempts = count($filtered_drinks) + $dynamic_slide_count;

                    while (count($slideshow_images) < $dynamic_slide_count && !empty($filtered_drinks)) {
                        if (++$filter_attempts > $max_filter_attempts) {
                            break;
                        }

                        $random_index = array_rand($filtered_drinks);
                        $random_drink = $filtered_drinks[$random_index];

                        // Always consume from pool — duplicate titles (different post IDs) must not block the loop
                        unset($filtered_drinks[$random_index]);
                        $filtered_drinks = array_values($filtered_drinks);

                        if (in_array($random_drink['id'], $used_ids, true)) {
                            continue;
                        }

                        $slide = drinks_randomize_drink_for_carousel_slide($random_drink);
                        if (drinks_carousel_slide_has_image($slide)) {
                            $slideshow_images[] = $slide;
                            $used_ids[] = $random_drink['id'];
                        }
                    }
                    
                    //error_log('Drinks Plugin: MODE 1 - Actually added ' . count($slideshow_images) . ' slides to carousel');
                }
                // MODE 2: Clicked image first mode
                else if (!empty($match_term)) {
                    //error_log('Drinks Plugin: MODE 2 - Match mode with term: ' . $match_term);
                    //error_log('Drinks Plugin: MODE 2 - Looking for post matching figcaption: ' . $match_term);
                    
                    // Find the post that matches the figcaption text
                    $clicked_post = null;
                    foreach ($drink_posts as $index => $post) {
                        $normalized_post_title = drinks_normalize_title_for_matching($post['title']);
                        $normalized_figcaption = drinks_normalize_title_for_matching($match_term);
                        
                        if (strcasecmp($normalized_post_title, $normalized_figcaption) === 0) {
                            $clicked_post = $post;
                            //error_log('Drinks Plugin: Found matching post: ' . $post['title']);
                            unset($drink_posts[$index]); // Remove it from the pool
                            break;
                        }
                    }
                    
                    // Add the clicked image as first slide
                    if ($clicked_post) {
                        //error_log('Drinks Plugin: Adding first slide - ID: ' . $clicked_post['id'] . ', Title: ' . $clicked_post['title']);
                        $slide = drinks_randomize_drink_for_carousel_slide($clicked_post);
                        if (drinks_carousel_slide_has_image($slide)) {
                            $slideshow_images[] = $slide;
                            $used_ids[] = $clicked_post['id'];
                        }
                        $drink_posts = array_values($drink_posts); // Re-index
                        
                        //error_log('Drinks Plugin: Generating carousel with clicked image first, then ' . ($num_slides - 1) . ' random slides');
                    }
                    
                    // Add random slides to fill remaining slots
                    $add_random_slides($slideshow_images, $used_ids, $drink_posts, $num_slides);
                }
                // MODE 3: Random mode (both figcaption and filter are empty)
                else {
                    //error_log('Drinks Plugin: MODE 3 - Random mode');
                    //error_log('Drinks Plugin: MODE 3 - Generating random carousel with ' . $num_slides . ' slides');
                    
                    // Add random slides
                    $add_random_slides($slideshow_images, $used_ids, $drink_posts, $num_slides);
                }
                
                // Generate the slideshow HTML
                $slides_html = $this->generate_slideshow_slides($slideshow_images, $show_titles, $show_content);
                
                // Debug: Log selected drinks to error log
                $drink_titles = array_map(function($img) { return $img['alt']; }, $slideshow_images);
                //error_log('Drinks Plugin: Selected drinks BEFORE generate_slideshow_slides: ' . json_encode($drink_titles));
                //error_log('Drinks Plugin: Number of drinks selected: ' . count($slideshow_images));
                //error_log('Drinks Plugin: Filter term: "' . $filter_term . '", Filtered count: ' . $filtered_count);
                
                // Meta for frontend console logging (header hidden in UI)
                $num_slides = count($slideshow_images);
                $carousel_mode = !empty($filter_term) ? 'filter' : (!empty($match_term) ? 'match' : 'random');
                $carousel_total = !empty($filter_term) ? $filtered_count : $total_drinks;
                $carousel_meta = array(
                    'slides' => $num_slides,
                    'total'  => $carousel_total,
                    'mode'   => $carousel_mode,
                    'matchTerm'  => $match_term,
                    'filterTerm' => $filter_term,
                );
                $meta_comment = '<!-- drinks-carousel-results: ' . esc_html(wp_json_encode($carousel_meta)) . ' -->';

                return $meta_comment . $slides_html;
            }
            
            /**
            * Function to generate slideshow HTML, optional param for more data 
            */
            public function generate_slideshow_slides($images, $show_titles = 0, $show_content = 0) {
                $slides_html = '';
                $total_slides = count($images);
                
                // Ensure we only have the requested number of slides
                if ($total_slides === 0) {
                    return '';
                }
                
                /* // OLD LOOP LOGIC - COMMENTED OUT (no longer using continuous carousel)
                // For lightbox carousel, we want exactly 5 slides total (including clones for infinite loop)
                if ($total_slides === 5) {
                // Add second-to-last slide as first clone (to avoid duplicating the clicked image)
                $second_to_last_image = $images[3]; // Index 3 (4th slide)
                $slides_html .= $this->generate_single_slide($second_to_last_image, 3, true, $show_titles, $show_content);
                
                // Generate regular slides (5 slides)
                foreach ($images as $index => $image) {
                $slides_html .= $this->generate_single_slide($image, $index, false, $show_titles, $show_content);
                }
                
                // Add second slide as last clone (to avoid duplicating the clicked image)
                $second_image = $images[1]; // Index 1 (2nd slide)
                $slides_html .= $this->generate_single_slide($second_image, 1, true, $show_titles, $show_content);
                
                // Total: 1 (second-to-last clone) + 5 (regular) + 1 (second clone) = 7 slides for infinite loop
                } elseif ($total_slides === 4) {
                // Add last slide as first for infinite loop
                $last_image = end($images);
                $slides_html .= $this->generate_single_slide($last_image, 3, true, $show_titles, $show_content);
                
                // Generate regular slides (4 slides)
                foreach ($images as $index => $image) {
                $slides_html .= $this->generate_single_slide($image, $index, false, $show_titles, $show_content);
                }
                
                // Add first slide as last for infinite loop
                $first_image = reset($images);
                $slides_html .= $this->generate_single_slide($first_image, 0, true, $show_titles, $show_content);
                
                // Total: 1 (last clone) + 4 (regular) + 1 (first clone) = 6 slides for infinite loop
                } else {
                // Fallback for other cases - use original logic
                // Add last slide as first for infinite loop
                $last_image = end($images);
                $slides_html .= $this->generate_single_slide($last_image, $total_slides - 1, true, $show_titles, $show_content);
                
                // Generate regular slides
                foreach ($images as $index => $image) {
                $slides_html .= $this->generate_single_slide($image, $index, false, $show_titles, $show_content);
                }
                
                // Add first slide as last for infinite loop
                $first_image = reset($images);
                $slides_html .= $this->generate_single_slide($first_image, 0, true, $show_titles, $show_content);
                }
                */
                
                // NO LOOP MODE: Generate slides without duplicates
                foreach ($images as $index => $image) {
                    $slides_html .= $this->generate_single_slide($image, $index, false, $show_titles, $show_content);
                }
                
                return $slides_html;
            }
            
            /**
            * Generate single slide HTML
            */
            public function generate_single_slide($image, $index, $is_duplicate, $show_titles, $show_content) {
                // Get post meta data
                $post = get_post($image['id']);
                $drinks = get_the_terms($image['id'], 'drinks');  // Changed from 'category' to 'drinks'
                $color = get_post_meta($image['id'], 'drink_color', true);
                $glass = get_post_meta($image['id'], 'drink_glass', true);
                $garnish = get_post_meta($image['id'], 'drink_garnish1', true);
                $base = get_post_meta($image['id'], 'drink_base', true);
                $ice = get_post_meta($image['id'], 'drink_ice', true);
                
                $slide_classes = array(
                    'wp-block-jetpack-slideshow_slide',
                    'swiper-slide',
                    $is_duplicate ? 'swiper-slide-duplicate' : ''
                );
                
                $html = '<li class="' . implode(' ', array_filter($slide_classes)) . '" ';
                $html .= 'data-swiper-slide-index="' . $index . '" aria-hidden="true">';
                $image_src = !empty($image['src']) && is_string($image['src']) ? $image['src'] : '';
                $image_alt = $image['alt'];
                $img_width = '';
                $img_height = '';
                $thumbnail_id = !empty($image['attachment_id'])
                    ? (int) $image['attachment_id']
                    : drinks_resolve_drink_attachment_id((int) $image['id'], $image_alt);
                $render_data = null;

                if ($thumbnail_id > 0) {
                    $render_data = drinks_randomize_attachment_for_render($thumbnail_id);

                    if ($render_data && !empty($render_data['src'])) {
                        $image_src = $render_data['src'];
                        $thumbnail_id = (int) $render_data['attachment_id'];
                        if (!empty($render_data['alt'])) {
                            $image_alt = $render_data['alt'];
                        }
                        if (!empty($render_data['width']) && !empty($render_data['height'])) {
                            $img_width = (int) $render_data['width'];
                            $img_height = (int) $render_data['height'];
                        }
                    } elseif ($image_src === '') {
                        $image_src = wp_get_attachment_image_url($thumbnail_id, 'large') ?: '';
                    }
                }

                if ($image_src === '') {
                    return '';
                }

                $html .= '<figure data-carousel-enabled="true">';
                $html .= '<img alt="' . esc_attr($image_alt) . '" ';
                if ($thumbnail_id > 0) {
                    $html .= 'class="wp-block-jetpack-slideshow_image wp-image-' . esc_attr($thumbnail_id) . '" ';
                } else {
                    $html .= 'class="wp-block-jetpack-slideshow_image" ';
                }
                $html .= 'data-id="' . esc_attr($image['id']) . '" ';
                if ($thumbnail_id > 0) {
                    $html .= 'data-attachment-id="' . esc_attr($thumbnail_id) . '" ';
                }
                if ($render_data) {
                    if (!empty($render_data['srcset'])) {
                        $html .= 'srcset="' . esc_attr($render_data['srcset']) . '" ';
                    }
                    if (!empty($render_data['sizes'])) {
                        $html .= 'sizes="' . esc_attr($render_data['sizes']) . '" ';
                    }
                    if (!empty($render_data['data_orig_file'])) {
                        $html .= 'data-orig-file="' . esc_attr($render_data['data_orig_file']) . '" ';
                    }
                    if (!empty($render_data['data_image_title'])) {
                        $html .= 'data-image-title="' . esc_attr($render_data['data_image_title']) . '" ';
                    }
                    if (!empty($render_data['data_image_caption'])) {
                        $html .= 'data-image-caption="' . esc_attr($render_data['data_image_caption']) . '" ';
                    }
                }
                if ($img_width && $img_height) {
                    $html .= 'width="' . esc_attr($img_width) . '" ';
                    $html .= 'height="' . esc_attr($img_height) . '" ';
                }
                // Add data-drink-category for layer-2 carousel filtering
                $category_name = $drinks ? $drinks[0]->name : '';
                if (!empty($category_name)) {
                    $html .= 'data-drink-category="' . esc_attr($category_name) . '" ';
                }
                $post_url = !empty($image['id']) ? wp_make_link_relative(get_permalink($image['id'])) : '';
                if ($post_url) {
                    $html .= 'data-drink-url="' . esc_url($post_url) . '" ';
                }
                $html .= 'src="' . esc_url($image_src) . '">';
                
                $display_caption = ($post && !empty($post->post_title))
                    ? $post->post_title
                    : drinks_normalize_title_for_display($image_alt, true);
                $html .= '<figcaption>' . esc_html($display_caption) . '</figcaption>';
                
                if ($show_content) {
                    $html .= '<div class="slideshow-content">';
                    $html .= '<h3><a href="' . get_permalink($image['id']) . '">' . esc_html($image['alt']) . '</a></h3>';
                    $html .= '<ul class="wp-block-list">';
                    $html .= '<li><em>Category</em>: ' . esc_html($drinks ? $drinks[0]->name : 'Uncategorized') . '</li>';
                    $html .= '<li><em>Color</em>: ' . esc_html($color) . '</li>';
                    $html .= '<li><em>Glass</em>: ' . esc_html($glass) . '</li>';
                    $html .= '<li><em>Garnish</em>: ' . esc_html($garnish) . '</li>';
                    $html .= '<li><em>Base</em>: ' . esc_html($base) . '</li>';
                    $html .= '<li><em>Ice</em>: ' . esc_html($ice) . '</li>';
                    $html .= '</ul>';
                    $html .= '</div>';
                }
                
                $html .= '</figure>';
                $html .= '</li>';
                
                return $html;
            }
            
            /**
            * Generate metadata list for a post
            */
            public function uc_generate_metadata_list($post_id) {
                return $this->render_drink_metadata_list($post_id);
            }
            
            /**
            * Add admin menu
            */
            public function add_admin_menu() {
                add_menu_page(
                    'Drinks Plugin',
                    'Drinks Plugin',
                    'manage_options',
                    'drinks-plugin',
                    array($this, 'admin_page'),
                    'dashicons-admin-generic',
                    31
                );
                
                // Add Drinks Search submenu (documentation viewer)
                add_submenu_page(
                    'drinks-plugin',           // Parent slug
                    'Drinks Search',           // Page title
                    'Drinks Search',           // Menu title
                    'manage_options',          // Capability
                    'drinks-search',           // Menu slug
                    array($this, 'drinks_search_admin_page')
                );
            }
            
            /**
            * Admin page callback
            */
            public function admin_page() {
                if (!current_user_can('manage_options')) {
                    return;
                }

                $migrate_notice = '';
                $migrate_notice_class = 'success';
                $excerpt_notice = '';
                $excerpt_notice_class = 'success';
                if (
                    isset($_POST['drinks_fill_empty_excerpts'])
                    && check_admin_referer('drinks_fill_empty_excerpts')
                ) {
                    if (function_exists('set_time_limit')) {
                        set_time_limit(120);
                    }
                    $result = $this->fill_empty_drink_excerpts();
                    $excerpt_notice = sprintf(
                        'Filled %d excerpt(s). Already filled: %d. Failed: %d.',
                        (int) $result['filled'],
                        (int) $result['skipped'],
                        (int) $result['failed']
                    );
                    $excerpt_notice_class = ((int) $result['failed'] > 0) ? 'error' : 'success';
                }
                if (
                    isset($_POST['drinks_migrate_post_content'])
                    && check_admin_referer('drinks_migrate_post_content')
                    && function_exists('drinks_migrate_legacy_drink_post_content')
                ) {
                    if (function_exists('set_time_limit')) {
                        set_time_limit(120);
                    }
                    $result = drinks_migrate_legacy_drink_post_content(false);
                    $converted = (int) ($result['converted'] ?? 0);
                    $skipped = (int) ($result['skipped'] ?? 0);
                    $failed = (int) ($result['failed'] ?? 0);
                    $migrate_notice = sprintf(
                        'Converted %d post(s). Already current: %d. Failed: %d.',
                        $converted,
                        $skipped,
                        $failed
                    );
                    $migrate_notice_class = $failed > 0 ? 'error' : 'success';
                }

                // CLEAR any stuck WordPress admin notices for this page
                if (isset($_GET['page']) && $_GET['page'] === 'drinks-plugin') {
                    // Remove any transient notices
                    delete_transient('drinks_sync_notice');
                    delete_transient('drinks_sync_error');
                    
                    // Clear any session-based notices
                    if (isset($_SESSION['drinks_notices'])) {
                        unset($_SESSION['drinks_notices']);
                    }
                }
                
                // Read the README file
                $readme_path = DRINKS_PLUGIN_PATH . 'README.md';
                $readme_content = '';
                
                if (file_exists($readme_path)) {
                    $readme_content = file_get_contents($readme_path);
                    // Convert markdown to HTML (basic conversion)
                    $readme_content = $this->markdown_to_html($readme_content);
                } else {
                    $readme_content = '<p>README.md file not found.</p>';
                }
                
                
                ?>
                <div class="wrap drinks-plugin-admin-page">
                <h1>Drinks Plugin</h1>
                
                <div class="drinks-admin-columns">
                <!-- Left Column: Drinks Plugin Content -->
                <div class="drinks-admin-column">
                <div class="card">
                <h2>Excerpts</h2>
                <p>Drink posts keep an empty excerpt until one is written. Fill Empty Excerpts stores the saved description, or the first 55 words of the drink content, on posts whose excerpt is empty. Posts that already have an excerpt are left unchanged.</p>
                <p><?php echo esc_html(sprintf('%d drink post(s) currently have an empty excerpt.', $this->count_empty_drink_excerpts())); ?></p>
                <?php if ($excerpt_notice !== '') : ?>
                <p><strong><?php echo $excerpt_notice_class === 'error' ? 'Fill failed: ' : 'Done. '; ?><?php echo esc_html($excerpt_notice); ?></strong></p>
                <?php endif; ?>
                <form method="post">
                    <?php wp_nonce_field('drinks_fill_empty_excerpts'); ?>
                    <p>
                        <button type="submit" name="drinks_fill_empty_excerpts" value="1" class="button button-primary">
                            Fill Empty Excerpts
                        </button>
                    </p>
                </form>
                </div>
                
                <div class="card">
                <h2>Drink Post Content</h2>
                <p>Convert older drink posts (group + media-text) to the Drink Post Content block: black pane, border, and title. Uses this site&rsquo;s URLs. Safe to run again; already-converted posts are skipped.</p>
                <?php if ($migrate_notice !== '') : ?>
                <p><strong><?php echo $migrate_notice_class === 'error' ? 'Conversion failed: ' : 'Done. '; ?><?php echo esc_html($migrate_notice); ?></strong></p>
                <?php endif; ?>
                <form method="post">
                    <?php wp_nonce_field('drinks_migrate_post_content'); ?>
                    <p>
                        <button type="submit" name="drinks_migrate_post_content" value="1" class="button button-primary">
                            Convert legacy drink posts
                        </button>
                    </p>
                </form>
                </div>
                
                <div class="card">
                <h2>Sync Drinks Metadata</h2>
                <p>Sync drink metadata from post content to custom fields. This will read <code>&lt;ul&gt;</code> content from all drink posts and update their metadata with proper capitalization and prefix removal.</p>
                
                <div class="sync-metadata-section">
                <button type="button" id="sync-drinks-metadata" class="button button-primary">
                Sync All Drinks Metadata
                </button>
                
                <div id="sync-status" style="display: none; margin-top: 15px;">
                <div class="notice notice-info is-dismissible">
                <p><strong>Sync in progress...</strong> This may take a few moments depending on the number of drink posts.</p>
                </div>
                </div>
                
                <div id="sync-results" style="display: none; margin-top: 15px;">
                <div class="notice notice-success is-dismissible">
                <p><strong>Sync complete!</strong> <span id="sync-summary"></span></p>
                <button type="button" class="notice-dismiss" onclick="jQuery('#sync-results').hide();"><span class="screen-reader-text">Dismiss this notice.</span></button>
                </div>
                </div>
                
                <div id="sync-error" style="display: none; margin-top: 15px;">
                <div class="notice notice-error is-dismissible">
                <p><strong>Sync failed!</strong> <span id="sync-error-message"></span></p>
                <button type="button" class="notice-dismiss" onclick="jQuery('#sync-error').hide();"><span class="screen-reader-text">Dismiss this notice.</span></button>
                </div>
                </div>
                </div>
                </div>

                <div class="card">
                <h2>Documentation</h2>
                <div class="drinks-plugin-readme">
                <?php echo $readme_content; ?>
                </div>
                </div>
                
                <script>
                jQuery(document).ready(function($) {
                    // Clear stuck WordPress admin notices containing sync-related text
                    function clearSyncNotices() {
                        $('#sync-status, #sync-results, #sync-error').hide();
                        
                        $('.notice').each(function() {
                            var text = $(this).text();
                            if (text.includes('Sync') || text.includes('sync') || 
                            text.includes('metadata') || text.includes('Metadata')) {
                                $(this).remove();
                            }
                        });
                    }
                    
                    clearSyncNotices();
                    
                    // Watch for WordPress trying to re-add notices
                    var observer = new MutationObserver(function(mutations) {
                        mutations.forEach(function(mutation) {
                            mutation.addedNodes.forEach(function(node) {
                                if (node.nodeType === 1 && $(node).hasClass('notice')) {
                                    var text = $(node).text();
                                    if (text.includes('Sync') || text.includes('metadata')) {
                                        $(node).remove();
                                    }
                                }
                            });
                        });
                    });
                    observer.observe(document.body, { childList: true, subtree: true });
                    
                    $('#sync-drinks-metadata').on('click', function() {
                        // Show confirmation dialog
                        if (!confirm('Are you sure? This will update ALL drinks\' metadata.')) {
                            return;
                        }
                        
                        var button = $(this);
                        var originalText = button.html();
                        
                        // Clear previous messages and show loading
                        clearSyncNotices();
                        button.prop('disabled', true).text('Syncing...');
                        $('#sync-status').show();
                        
                        // Make AJAX request to sync metadata
                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'sync_drinks_metadata',
                                nonce: '<?php echo wp_create_nonce("sync_drinks_metadata_nonce"); ?>'
                            },
                            success: function(response) {
                                if (response.success) {
                                    var summary = response.data.summary || 'Metadata sync completed successfully.';
                                    $('#sync-summary').text(summary);
                                    $('#sync-results').show();
                                    setTimeout(function() { $('#sync-results').fadeOut(); }, 10000);
                                } else {
                                    $('#sync-error-message').text(response.data.message || 'Unknown error occurred');
                                    $('#sync-error').show();
                                }
                            },
                            error: function(xhr, status, error) {
                                $('#sync-error-message').text('Failed to sync metadata. Error: ' + error);
                                $('#sync-error').show();
                            },
                            complete: function() {
                                button.prop('disabled', false).html(originalText);
                                $('#sync-status').hide();
                            }
                        });
                    });
                });
                </script>
                </div>
                <!-- End Left Column -->
                
                <!-- Right Column: Cocktail Images Module Content -->
                <div class="drinks-admin-column">
                <h2>Cocktail Images Module</h2>
                <?php
                // Get cocktail-images module content
                $cocktail_module = get_cocktail_images_module();
                if ($cocktail_module) {
                    echo $cocktail_module->get_admin_content();
                } else {
                    echo '<div class="card"><p>Cocktail Images module not loaded.</p></div>';
                }
                ?>
                </div>
                <!-- End Right Column -->
                </div>
                <!-- End Columns -->
                </div>

<?php
            }
            
            /**
            * Drinks Search admin page callback - displays documentation
            * Consolidated from: modules/drinks-search/drinks-search.php
            */
            public function drinks_search_admin_page() {
                // Load documentation files from the docs folder
                $docs_path = DRINKS_PLUGIN_PATH . 'modules/drinks-search/';
                $readme_file = $docs_path . 'README.md';
                $modes_file = $docs_path . 'MODES-DOCUMENTATION.md';
                $flows_file = $docs_path . 'PROGRAM-FLOWS.md';
                
                $readme_content = file_exists($readme_file) ? file_get_contents($readme_file) : '# README not found';
                $modes_content = file_exists($modes_file) ? file_get_contents($modes_file) : '# MODES-DOCUMENTATION not found';
                $flows_content = file_exists($flows_file) ? file_get_contents($flows_file) : '# PROGRAM-FLOWS not found';
                
                // Convert Markdown to HTML
                $readme_html = $this->markdown_to_html_enhanced($readme_content);
                $modes_html = $this->markdown_to_html_enhanced($modes_content);
                $flows_html = $this->markdown_to_html_enhanced($flows_content);
                
                ?>
                <div class="wrap drinks-search-admin">
                    <style>
                        .drinks-search-admin {
                            max-width: 100%;
                            margin: 20px 20px;
                            padding: 0;
                        }
                        .drinks-search-header {
                            background: #fff;
                            padding: 20px;
                            margin-bottom: 20px;
                            border-bottom: 1px solid #ddd;
                        }
                        .drinks-search-header h1 {
                            margin: 0;
                            color: #2271b1;
                        }
                        .drinks-search-tabs {
                            display: flex;
                            gap: 10px;
                            margin-top: 15px;
                            border-bottom: 2px solid #e0e0e0;
                            flex-wrap: wrap;
                        }
                        .drinks-search-tab {
                            padding: 10px 20px;
                            background: #f5f5f5;
                            border: 1px solid #ddd;
                            border-bottom: none;
                            cursor: pointer;
                            font-weight: 600;
                            color: #135e96;
                            border-radius: 4px 4px 0 0;
                            transition: background 0.2s;
                        }
                        .drinks-search-tab:hover {
                            background: #e8e8e8;
                        }
                        .drinks-search-tab.active {
                            background: #2271b1;
                            color: #fff;
                        }
                        .drinks-search-content-wrapper {
                            display: flex;
                            gap: 15px;
                            min-height: 600px;
                        }
                        .drinks-search-column {
                            flex: 1;
                            background: #fff;
                            padding: 25px;
                            border: 1px solid #ddd;
                            border-radius: 4px;
                            overflow-y: auto;
                            max-height: calc(100vh - 200px);
                            min-width: 0;
                        }
                        .drinks-search-column h1 { color: #2271b1; margin-top: 0; font-size: 28px; }
                        .drinks-search-column h2 { 
                            color: #2271b1; 
                            margin-top: 30px; 
                            padding-bottom: 10px;
                            border-bottom: 2px solid #e0e0e0;
                        }
                        .drinks-search-column h3 { color: #135e96; margin-top: 25px; }
                        .drinks-search-column code {
                            background: #f5f5f5;
                            padding: 2px 6px;
                            border-radius: 3px;
                            font-family: 'Courier New', monospace;
                            font-size: 13px;
                        }
                        .drinks-search-column pre {
                            background: #f5f5f5;
                            padding: 15px;
                            border-left: 3px solid #2271b1;
                            overflow-x: auto;
                            border-radius: 4px;
                            margin: 15px 0;
                        }
                        .drinks-search-column pre code {
                            background: transparent;
                            padding: 0;
                        }
                        .drinks-search-column ul, .drinks-search-column ol {
                            margin-left: 20px;
                            line-height: 1.8;
                        }
                        .drinks-search-column li {
                            margin-bottom: 8px;
                        }
                        .drinks-search-column strong {
                            color: #135e96;
                        }
                        .drinks-search-column hr {
                            border: none;
                            border-top: 1px solid #e0e0e0;
                            margin: 30px 0;
                        }
                        .drinks-search-column .status-badge {
                            display: inline-block;
                            background: #00a32a;
                            color: white;
                            padding: 4px 12px;
                            border-radius: 3px;
                            font-size: 12px;
                            font-weight: bold;
                            margin-left: 10px;
                        }
                        .drinks-search-column blockquote {
                            border-left: 4px solid #2271b1;
                            margin: 20px 0;
                            padding-left: 20px;
                            color: #666;
                            font-style: italic;
                        }
                        .drinks-search-column table {
                            border-collapse: collapse;
                            width: 100%;
                            margin: 20px 0;
                        }
                        .drinks-search-column table th,
                        .drinks-search-column table td {
                            border: 1px solid #ddd;
                            padding: 10px;
                            text-align: left;
                        }
                        .drinks-search-column table th {
                            background: #f5f5f5;
                            font-weight: bold;
                            color: #135e96;
                        }
                        .drinks-search-column table tr:hover {
                            background: #f9f9f9;
                        }
                        .drinks-search-content-wrapper.tab-view {
                            display: block;
                        }
                        .drinks-search-content-wrapper.tab-view .drinks-search-column {
                            display: none;
                        }
                        .drinks-search-content-wrapper.tab-view .drinks-search-column.active {
                            display: block;
                            max-width: 1400px;
                            margin: 0 auto;
                        }
                    </style>
                    
                    <div class="drinks-search-header">
                        <h1>🔍 Drinks Search - Documentation</h1>
                        <div class="drinks-search-tabs">
                            <div class="drinks-search-tab active" onclick="switchView('all')">All Columns</div>
                            <div class="drinks-search-tab" onclick="switchView('flows')">Program Flows</div>
                            <div class="drinks-search-tab" onclick="switchView('readme')">README</div>
                            <div class="drinks-search-tab" onclick="switchView('modes')">MODES</div>
                        </div>
                    </div>
                    
                    <div class="drinks-search-content-wrapper" id="content-wrapper">
                        <div class="drinks-search-column flows-column active" id="flows-column">
                            <?php echo $flows_html; ?>
                        </div>
                        <div class="drinks-search-column readme-column active" id="readme-column">
                            <?php echo $readme_html; ?>
                        </div>
                        <div class="drinks-search-column modes-column active" id="modes-column">
                            <?php echo $modes_html; ?>
                        </div>
                    </div>
                    
                    <script>
                        function switchView(view) {
                            const wrapper = document.getElementById('content-wrapper');
                            const flowsCol = document.getElementById('flows-column');
                            const readmeCol = document.getElementById('readme-column');
                            const modesCol = document.getElementById('modes-column');
                            const tabs = document.querySelectorAll('.drinks-search-tab');
                            
                            tabs.forEach(tab => tab.classList.remove('active'));
                            
                            if (view === 'all') {
                                wrapper.classList.remove('tab-view');
                                flowsCol.classList.add('active');
                                readmeCol.classList.add('active');
                                modesCol.classList.add('active');
                                tabs[0].classList.add('active');
                            } else if (view === 'flows') {
                                wrapper.classList.add('tab-view');
                                flowsCol.classList.add('active');
                                readmeCol.classList.remove('active');
                                modesCol.classList.remove('active');
                                tabs[1].classList.add('active');
                            } else if (view === 'readme') {
                                wrapper.classList.add('tab-view');
                                flowsCol.classList.remove('active');
                                readmeCol.classList.add('active');
                                modesCol.classList.remove('active');
                                tabs[2].classList.add('active');
                            } else if (view === 'modes') {
                                wrapper.classList.add('tab-view');
                                flowsCol.classList.remove('active');
                                readmeCol.classList.remove('active');
                                modesCol.classList.add('active');
                                tabs[3].classList.add('active');
                            }
                        }
                    </script>
                </div>
                <?php
            }
            
            /**
             * Remove emoji and pictographs from admin documentation.
             *
             * @param string $text Source text.
             * @return string
             */
            private function strip_admin_emoticons($text) {
                if (!is_string($text) || $text === '') {
                    return '';
                }

                $stripped = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $text);
                return is_string($stripped) ? $stripped : $text;
            }

            /**
            * Convert markdown to HTML (basic conversion for main admin page)
            */
            private function markdown_to_html($markdown) {
                $markdown = $this->strip_admin_emoticons($markdown);
                // Convert headers
                $markdown = preg_replace('/^### (.*$)/m', '<h3>$1</h3>', $markdown);
                $markdown = preg_replace('/^## (.*$)/m', '<h2>$1</h2>', $markdown);
                $markdown = preg_replace('/^# (.*$)/m', '<h1>$1</h1>', $markdown);
                
                // Convert bold and italic
                $markdown = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $markdown);
                $markdown = preg_replace('/\*(.*?)\*/', '<em>$1</em>', $markdown);
                
                // Convert code blocks
                $markdown = preg_replace('/```(.*?)```/s', '<pre><code>$1</code></pre>', $markdown);
                $markdown = preg_replace('/`(.*?)`/', '<code>$1</code>', $markdown);
                
                // Convert lists
                $markdown = preg_replace('/^\* (.*$)/m', '<li>$1</li>', $markdown);
                $markdown = preg_replace('/^- (.*$)/m', '<li>$1</li>', $markdown);
                
                // Convert links
                $markdown = preg_replace('/\[([^\]]+)\]\(([^)]+)\)/', '<a href="$2">$1</a>', $markdown);
                
                // Convert paragraphs
                $markdown = preg_replace('/^(?!<[h|li|ul|ol|pre|blockquote])(.+)$/m', '<p>$1</p>', $markdown);
                
                // Clean up empty paragraphs
                $markdown = preg_replace('/<p><\/p>/', '', $markdown);
                
                return $markdown;
            }
            
            /**
            * Enhanced markdown to HTML converter (with tables support)
            * Used for Drinks Search documentation pages
            */
            private function markdown_to_html_enhanced($markdown) {
                $markdown = $this->strip_admin_emoticons($markdown);
                // Escape HTML
                $html = htmlspecialchars($markdown, ENT_NOQUOTES, 'UTF-8');
                
                // Code blocks (triple backticks)
                $html = preg_replace_callback('/```(\w+)?\n(.*?)\n```/s', function($matches) {
                    $lang = $matches[1] ? ' class="language-' . $matches[1] . '"' : '';
                    $code = $matches[2];
                    return '<pre><code' . $lang . '>' . $code . '</code></pre>';
                }, $html);
                
                // Inline code
                $html = preg_replace('/`([^`]+)`/', '<code>$1</code>', $html);
                
                // Tables - process before headers to avoid conflicts
                $html = preg_replace_callback('/\n(\|.+\|)\n(\|[-:\s|]+\|)\n((?:\|.+\|\n?)+)/m', function($matches) {
                    $header_row = $matches[1];
                    $body_rows = $matches[3];
                    
                    $headers = array_map('trim', explode('|', trim($header_row, '|')));
                    $table = '<table><thead><tr>';
                    foreach ($headers as $header) {
                        $table .= '<th>' . trim($header) . '</th>';
                    }
                    $table .= '</tr></thead><tbody>';
                    
                    $rows = explode("\n", trim($body_rows));
                    foreach ($rows as $row) {
                        if (empty(trim($row))) continue;
                        $cells = array_map('trim', explode('|', trim($row, '|')));
                        $table .= '<tr>';
                        foreach ($cells as $cell) {
                            $table .= '<td>' . trim($cell) . '</td>';
                        }
                        $table .= '</tr>';
                    }
                    
                    $table .= '</tbody></table>';
                    return "\n" . $table . "\n";
                }, $html);
                
                // Headers
                $html = preg_replace('/^### (.+)$/m', '<h3>$1</h3>', $html);
                $html = preg_replace('/^## (.+)$/m', '<h2>$1</h2>', $html);
                $html = preg_replace('/^# (.+)$/m', '<h1>$1</h1>', $html);
                
                // Bold
                $html = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $html);
                
                // Horizontal rules
                $html = preg_replace('/^---+$/m', '<hr>', $html);
                
                // Lists
                $html = preg_replace('/^- (.+)$/m', '<li>$1</li>', $html);
                $html = preg_replace('/^(\d+)\. (.+)$/m', '<li>$2</li>', $html);
                
                // Wrap lists
                $html = preg_replace('/(<li>.*<\/li>)/s', '<ul>$1</ul>', $html);
                $html = preg_replace('/<\/ul>\s*<ul>/s', '', $html);
                
                // Links
                $html = preg_replace('/\[([^\]]+)\]\(([^\)]+)\)/', '<a href="$2">$1</a>', $html);
                
                // Paragraphs
                $html = preg_replace('/\n\n/', '</p><p>', $html);
                $html = '<p>' . $html . '</p>';
                
                // Clean up
                $html = preg_replace('/<p>\s*<\/p>/', '', $html);
                $html = preg_replace('/<p>\s*(<h[123]|<hr|<pre|<ul|<table)/', '$1', $html);
                $html = preg_replace('/(<\/h[123]>|<\/hr>|<\/pre>|<\/ul>|<\/table>)\s*<\/p>/', '$1', $html);
                
                // Status badges
                $html = preg_replace('/✅/', '<span class="status-badge">✅</span>', $html);
                
                return $html;
            }
            
            /**
            * Register the Drinks meta box on post edit screens
            */
            public function add_drink_meta_box() {
                add_meta_box(
                    'drinks_meta_box',
                    __('Drink Details', 'drinks-plugin'),
                    array($this, 'render_drink_meta_box'),
                    'post',
                    'side',
                    'default'
                );
            }
            
            /**
            * Render the Drinks meta box fields
            */
            public function render_drink_meta_box($post) {
                // Add nonce for security
                wp_nonce_field('drinks_meta_box_nonce_action', 'drinks_meta_box_nonce');
                
                echo '<p><button type="button" class="button button-small drinks-get-from-post-button">' . esc_html__('Get From Post', 'drinks-plugin') . '</button></p>';
                
                $color = get_post_meta($post->ID, 'drink_color', true);
                $glass = get_post_meta($post->ID, 'drink_glass', true);
                $garnish = get_post_meta($post->ID, 'drink_garnish1', true);
                $garnish2 = get_post_meta($post->ID, 'drink_garnish2', true);
                $garnish3 = get_post_meta($post->ID, 'drink_garnish3', true);
                $base = get_post_meta($post->ID, 'drink_base', true);
                $ice = get_post_meta($post->ID, 'drink_ice', true);
                
                echo '<p><label for="drink_color"><strong>' . esc_html__('Color', 'drinks-plugin') . '</strong></label>';
                echo '<input type="text" id="drink_color" name="drink_color" value="' . esc_attr($color) . '" class="widefat" /></p>';
                
                echo '<p><label for="drink_glass"><strong>' . esc_html__('Glass', 'drinks-plugin') . '</strong></label>';
                echo '<input type="text" id="drink_glass" name="drink_glass" value="' . esc_attr($glass) . '" class="widefat" /></p>';
                
                echo '<p><label for="drink_garnish1"><strong>' . esc_html__('Garnish', 'drinks-plugin') . '</strong></label>';
                echo '<input type="text" id="drink_garnish1" name="drink_garnish1" value="' . esc_attr($garnish) . '" class="widefat" /></p>';
                
                echo '<p><label for="drink_garnish2"><strong>' . esc_html__('Garnish 2', 'drinks-plugin') . '</strong></label>';
                echo '<input type="text" id="drink_garnish2" name="drink_garnish2" value="' . esc_attr($garnish2) . '" class="widefat" /></p>';
                
                echo '<p><label for="drink_garnish3"><strong>' . esc_html__('Garnish 3', 'drinks-plugin') . '</strong></label>';
                echo '<input type="text" id="drink_garnish3" name="drink_garnish3" value="' . esc_attr($garnish3) . '" class="widefat" /></p>';
                
                echo '<p><label for="drink_base"><strong>' . esc_html__('Base', 'drinks-plugin') . '</strong></label>';
                echo '<input type="text" id="drink_base" name="drink_base" value="' . esc_attr($base) . '" class="widefat" /></p>';
                
                echo '<p><label for="drink_ice"><strong>' . esc_html__('Ice', 'drinks-plugin') . '</strong></label>';
                echo '<input type="text" id="drink_ice" name="drink_ice" value="' . esc_attr($ice) . '" class="widefat" /></p>';
                
                // Helper note about taxonomy
                echo '<p style="margin-top:12px;">' . esc_html__('Tip: Set the Drink Category in the Drinks taxonomy panel.', 'drinks-plugin') . '</p>';
            }
            
            /**
            * Save handler for Drinks meta box
            */
            public function save_drink_meta($post_id) {
                // Verify nonce
                if (!isset($_POST['drinks_meta_box_nonce']) || !wp_verify_nonce($_POST['drinks_meta_box_nonce'], 'drinks_meta_box_nonce_action')) {
                    return;
                }
                
                // Bail on autosave
                if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
                    return;
                }
                
                // Permissions
                $post_type = isset($_POST['post_type']) ? $_POST['post_type'] : get_post_type($post_id);
                if ($post_type !== 'post') {
                    return;
                }
                if (!current_user_can('edit_post', $post_id)) {
                    return;
                }
                
                // Sanitize and save fields
                $fields = array(
                    'drink_color',
                    'drink_glass',
                    'drink_garnish1',
                    'drink_garnish2',
                    'drink_garnish3',
                    'drink_base',
                    'drink_ice',
                );
                
                foreach ($fields as $field_key) {
                    if (isset($_POST[$field_key])) {
                        $sanitized = sanitize_text_field(wp_unslash($_POST[$field_key]));
                        update_post_meta($post_id, $field_key, $sanitized);
                    }
                }
            }
            

            /**
            * Add hidden carousel overlay HTML to footer for Jetpack initialization
            */
            public function add_carousel_overlay_html() {
                // Only add on frontend, not admin
                if (is_admin()) {
                    return;
                }
                ?>
                <div class="jetpack-carousel-lightbox-overlay" id="drinks-carousel-overlay">
                <div class="jetpack-carousel-lightbox-content">
                <div class="drinks-lightbox-header drinks-popout-header jetpack-carousel-lightbox-header">
                <div class="drinks-popout-header-actions">
                <button type="button" class="drinks-lightbox-close jetpack-carousel-lightbox-close" aria-label="Close carousel">&times;</button>
                <a class="drinks-carousel-comments" hidden>Comments?</a>
                </div>
                </div>
                <div class="jetpack-carousel-lightbox-body">
                <!-- data-autoplay="false" is WRONG - causes autplay  -->
                <div class="wp-block-jetpack-slideshow aligncenter" data-autoplay="" data-delay="3" data-effect="slide">
                <div class="wp-block-jetpack-slideshow_container swiper-container">
                <ul class="wp-block-jetpack-slideshow_swiper-wrapper swiper-wrapper" id="jetpack-carousel-slides">
                <!-- Dummy slide for Jetpack initialization - will be replaced when carousel opens -->
                <li class="wp-block-jetpack-slideshow_slide swiper-slide" data-swiper-slide-index="0">
                <figure><img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='1' height='1'%3E%3C/svg%3E" alt="Loading..."></figure>
                </li>
                </ul>
                
                <!-- Slideshow controls -->
                <a class="wp-block-jetpack-slideshow_button-prev swiper-button-prev swiper-button-white" role="button" tabindex="0" aria-label="Previous slide"></a>
                <a class="wp-block-jetpack-slideshow_button-next swiper-button-next swiper-button-white" role="button" tabindex="0" aria-label="Next slide"></a>
                <!--                             <a aria-label="Pause Slideshow" class="wp-block-jetpack-slideshow_button-pause" role="button"></a>
                -->                            <div class="wp-block-jetpack-slideshow_pagination swiper-pagination swiper-pagination-white swiper-pagination-custom"></div>
                </div>
                </div>
                </div>
                <!-- See More button -->
                <button type="button" class="drinks-carousel-see-more" aria-label="See more results">See More</button>
                </div>
                </div>
                <?php
            }
            
            
            
            /**
             * AJAX: convert legacy drink cards to drinks/drink-post-content.
             */
            public function handle_migrate_drink_post_content() {
                if (!wp_verify_nonce($_POST['nonce'] ?? '', 'migrate_drink_post_content_nonce')) {
                    wp_send_json_error(array('message' => 'Security check failed'));
                    return;
                }

                if (!current_user_can('manage_options')) {
                    wp_send_json_error(array('message' => 'Access denied. Admin privileges required.'));
                    return;
                }

                if (!function_exists('drinks_migrate_legacy_drink_post_content')) {
                    wp_send_json_error(array('message' => 'Migration function not loaded.'));
                    return;
                }

                if (function_exists('set_time_limit')) {
                    set_time_limit(120);
                }

                $result = drinks_migrate_legacy_drink_post_content(false);
                $converted = (int) ($result['converted'] ?? 0);
                $skipped = (int) ($result['skipped'] ?? 0);
                $failed = (int) ($result['failed'] ?? 0);

                $summary = sprintf(
                    'Converted %d, already current %d, failed %d.',
                    $converted,
                    $skipped,
                    $failed
                );

                if ($failed > 0) {
                    $details = array();
                    foreach (($result['reasons'] ?? array()) as $id => $reason) {
                        $details[] = $id . ' (' . $reason . ')';
                    }
                    wp_send_json_error(array(
                        'message' => $summary . ' ' . implode('; ', array_slice($details, 0, 10)),
                    ));
                    return;
                }

                wp_send_json_success(array(
                    'summary' => $summary,
                    'converted' => $converted,
                    'skipped' => $skipped,
                    'failed' => $failed,
                ));
            }

            /**
            * AJAX handler for syncing drinks metadata
            */
            public function handle_sync_drinks_metadata() {
                // Verify nonce
                if (!wp_verify_nonce($_POST['nonce'], 'sync_drinks_metadata_nonce')) {
                    wp_send_json_error(array('message' => 'Security check failed'));
                    return;
                }
                
                // Check admin privileges
                if (!current_user_can('manage_options')) {
                    wp_send_json_error(array('message' => 'Access denied. Admin privileges required.'));
                    return;
                }
                
                try {
                    // Include the sync script class
                    $sync_script_path = DRINKS_PLUGIN_PATH . 'sync-drinks-metadata.php';
                    
                    if (!file_exists($sync_script_path)) {
                        wp_send_json_error(array('message' => 'Sync script not found at: ' . $sync_script_path));
                        return;
                    }
                    
                    // Create a custom output buffer to capture the sync results
                    ob_start();
                    
                    // Include the sync script (it will detect WordPress is already loaded)
                    require_once $sync_script_path;
                    
                    // Run the sync
                    $sync = new DrinksMetadataSync();
                    $sync->run();
                    
                    // Get the output
                    $output = ob_get_clean();
                    
                    // Parse the output to extract summary
                    $summary = 'Metadata sync completed.';
                    if (preg_match('/Posts updated: (\d+)/', $output, $matches)) {
                        $updated_count = intval($matches[1]);
                        if ($updated_count > 0) {
                            $summary = "Successfully updated {$updated_count} posts with cleaned metadata.";
                        } else {
                            $summary = "No posts needed updates.";
                        }
                    }
                    
                    wp_send_json_success(array(
                        'message' => 'Sync completed successfully',
                        'summary' => $summary,
                        'output' => $output
                    ));
                    
                } catch (Exception $e) {
                    //error_log('Drinks Plugin Sync Error: ' . $e->getMessage());
                    //error_log('Drinks Plugin Sync Error Trace: ' . $e->getTraceAsString());
                    wp_send_json_error(array(
                        'message' => 'Error running sync: ' . $e->getMessage()
                    ));
                }
            }
            
            /**
             * Get rendered 404 content from theme template part
             */
            private function get_404_content_html() {
                ob_start();
                // Try theme template part first, fallback to default
                $template = locate_template('parts/404-missing.html');
                if ($template) {
                    // Parse block template
                    $content = file_get_contents($template);
                    echo do_blocks($content);
                } else {
                    // Fallback
                    echo '<h1 class="wp-block-heading has-text-align-center">404</h1>';
                    echo '<p class="has-text-align-center">Content Missing</p>';
                    echo '<p class="has-text-align-center"><a href="' . home_url('/welcome/') . '">Return Home ? </a></p>';
                }
                return ob_get_clean();
            }
            
        }
        
        // Initialize the plugin and expose global accessor
        global $drinks_plugin;
        $drinks_plugin = new DrinksPlugin();