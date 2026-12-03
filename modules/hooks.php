<?php

// Exit if accessed directly
if (!defined('ABSPATH'))
    exit;

// init process for registering our button
add_action('init', 'ccpuz_wpse72394_shortcode_button_init');

function ccpuz_wpse72394_shortcode_button_init()
{
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log(">ccpuz_wpse72394_shortcode_button_init");
    if (!current_user_can('edit_posts') && !current_user_can('edit_pages') && get_user_option('rich_editing') == 'true')
        return;
    add_filter("mce_external_plugins", "ccpuz_wpse72394_register_tinymce_plugin", 99);

    add_action('admin_print_scripts', 'my_admin_header_scripts');

    add_filter('mce_buttons', 'ccpuz_wpse72394_add_tinymce_button');
}

if (defined('CCPUZ_DEBUG'))
    ccpuz_log("<ccpuz_wpse72394_shortcode_button_init");

//This callback registers our plug-in
function ccpuz_wpse72394_register_tinymce_plugin($plugin_array)
{
    global $post;
    if ($post == NULL)
        return $plugin_array;

    $plugin_array['ccpuz_wpse72394_button'] = add_query_arg('ver', CCPUZ_VERSION, plugins_url('/shortcode.js', __FILE__));
    return $plugin_array;
}

function my_admin_header_scripts()
{
    global $post;
    if ($post == NULL)
        return;

    echo '<script type="text/javascript">
        var ccpuz_wpse72394_button_ajax_url = "' . esc_js(admin_url('admin-ajax.php')) . '";
        var ccpuz_post_id = "' . esc_js($post->ID) . '";
        var ccpuz_nonce = "' . esc_attr(wp_create_nonce('ccpuz_crossword_nonce')) . '";
    </script>';
}

//This callback adds our button to the toolbar
function ccpuz_wpse72394_add_tinymce_button($buttons)
{
    //Add the button ID to the $button array
    $buttons[] = "ccpuz_wpse72394_button";
    return $buttons;
}

add_filter('wp_head', 'ccpuz_add_cf');

function ccpuz_add_cf($content)
{
    if (is_single() || is_page()) {
        //	echo '
        //
        //	';
    } else {
        return $content;
    }
}

// Get form
add_action('wp_ajax_ccpuz_get_crossword_mce_from', 'ccpuz_get_crossword_mce_from');

function ccpuz_get_crossword_mce_from()
{
    // Verify nonce for security
    if (!isset($_POST['ccpuz_nonce']) || !wp_verify_nonce($_POST['ccpuz_nonce'], 'ccpuz_crossword_nonce')) {
        wp_die('Security check failed');
    }

    $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
    if ($post_id > 0 && !current_user_can('edit_post', $post_id)) {
        wp_die('Unauthorized access');
    }

    load_template(__DIR__ . DIRECTORY_SEPARATOR . "templates" . DIRECTORY_SEPARATOR . "add_crossword.php");
    wp_die();
}

// save form
add_action('wp_ajax_ccpuz_save_crossword_mce_from', 'ccpuz_save_crossword_mce_from');

function ccpuz_save_crossword_mce_from()
{
    // Verify nonce for security
    if (!isset($_POST['ccpuz_nonce']) || !wp_verify_nonce($_POST['ccpuz_nonce'], 'ccpuz_crossword_nonce')) {
        wp_die('Security check failed');
    }

    $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;

    // Check permissions
    if (!current_user_can('edit_post', $post_id)) {
        wp_die('Unauthorized access');
    }

    $post_type = get_post_type($post_id);
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log(">ccpuz_save_crossword_mce_from id = $post_id, post_type = $post_type");

    $post = get_post($post_id);
    if (!$post) {
        status_header(400);
        echo 'Error: Invalid post.';
        exit;
    }

    $should_be = 0;
    if (substr_count($post->post_content, '[crossword]') > 0) {
        $should_be = 1;
    }

    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("1.ccpuz_save_crossword_mce_from id = $post_id, post_type = $post_type, should_be = $should_be");

    if (isset($_POST['crossword_method'])) {
        // Sanitize the crossword_method value - only 'url' or 'local' are valid
        $method = sanitize_text_field($_POST['crossword_method']);
        if (!in_array($method, array('url', 'local'))) {
            $method = 'url'; // Default to 'url' if invalid value
        }
        update_post_meta($post_id, 'crossword_method', $method);
    }

    if (isset($method) && $method == 'url') {
        $puzzle_page_url = isset($_POST['ccpuz_url_upload_field']) ? esc_url_raw($_POST['ccpuz_url_upload_field']) : '';
        $puzzle_data_url = '';
        if (filter_var($puzzle_page_url, FILTER_VALIDATE_URL) !== false && ccpuz_is_supported_crossword_url($puzzle_page_url)) {
            $file_source = ccpuz_fetch_remote_body($puzzle_page_url);
            if (defined('CCPUZ_DEBUG'))
                ccpuz_log("2.ccpuz_save_crossword_mce_from id = $post_id, size = " . strlen($file_source) . "\n" . $puzzle_page_url);

            if ($file_source !== '') {
                // Find all script src attributes (capture the URL)
                preg_match_all('/<script[^>]+src="([^"]+)"/i', $file_source, $arr);

                $script = ccpuz_build_crossword_script($file_source);

                $script_srcs = isset($arr[1]) ? $arr[1] : array();
                foreach ($script_srcs as $single) {
                    if (defined('CCPUZ_DEBUG'))
                        ccpuz_log("src file: " . $single);

                    $js_url = ccpuz_resolve_url($single, $puzzle_page_url);

                    $path_only = wp_parse_url($js_url, PHP_URL_PATH);
                    if (substr($path_only, -7) === '_xml.js') {
                        $upload_dir = wp_upload_dir();
                        $filename = sanitize_file_name(basename($path_only));

                        if (wp_mkdir_p($upload_dir['path'])) {
                            $file = $upload_dir['path'] . '/' . $filename;
                            $file_url = $upload_dir['url'] . '/' . $filename;
                        } else {
                            $file = $upload_dir['basedir'] . '/' . $filename;
                            $file_url = $upload_dir['baseurl'] . '/' . $filename;
                        }

                        $image_data = ccpuz_fetch_remote_body($js_url);
                        if (defined('CCPUZ_DEBUG'))
                            ccpuz_log("3.ccpuz_save_crossword_mce_from id = $post_id, size = " . strlen($image_data) . "\n" . $js_url . "\n" . $file);
                        if ($image_data === '') {
                            continue;
                        }
                        if (ccpuz_put_contents($file, $image_data) !== false && file_exists($file)) {
                            $puzzle_data_url = $file_url;
                        }
                    }
                }
            }

            if ($puzzle_data_url === '') {
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("<ccpuz_save_crossword_mce_from ERROR #2");
                status_header(400);
                echo 'Error: Unable to download and save the crossword puzzle data file. Check that the WordPress uploads directory is writable.';
                exit;
            }

            ### adding custom fields
            ccpuz_applet(true);
            update_post_meta($post_id, 'ccpuz_js_run', $script);
            update_post_meta($post_id, 'ccpuz_js_url', $puzzle_data_url);
            update_post_meta($post_id, 'ccpuz_url_upload_field', $puzzle_page_url);
        } else {
            if (defined('CCPUZ_DEBUG'))
                ccpuz_log("<ccpuz_save_crossword_mce_from ERROR #3");
            status_header(400);
            echo 'Error: Please provide a valid crossword.info puzzle URL.';
            exit;
        }
    }

    if (isset($method) && $method == 'local') {
        if (defined('CCPUZ_DEBUG'))
            ccpuz_log("4.ccpuz_save_crossword_mce_from post_id = $post_id\n" . print_r($_FILES, true));

        $html_file = isset($_FILES['ccpuz_html_file']) ? $_FILES['ccpuz_html_file'] : array();
        $js_file = isset($_FILES['ccpuz_js_file']) ? $_FILES['ccpuz_js_file'] : array();
        $script = null;

        if (!empty($html_file['tmp_name'])) {
            $file_source = file_get_contents($html_file['tmp_name']);
            if ($file_source === false || $file_source === '') {
                status_header(400);
                echo 'Error: Unable to read the uploaded HTML file.';
                exit;
            }
            $script = ccpuz_build_crossword_script($file_source);
        } else {

            if (get_post_meta($post_id, 'ccpuz_js_run', true) == '' && $should_be == 1) {
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("<ccpuz_save_crossword_mce_from ERROR #4");

                echo 'Oops, Add HTML file exported by Crossword Compiler.', 'Error: Something went wrong.';
                exit;
            }
        }
        if (!empty($js_file['name'])) {
            $upload_dir = wp_upload_dir();
            $filename = sanitize_file_name($js_file['name']);
            if (substr($filename, -3) !== '.js') {
                wp_die("File must have a .js extension.");
            }
            if (wp_mkdir_p($upload_dir['path'])) {
                $file = $upload_dir['path'] . '/' . $filename;
                $file_url = $upload_dir['url'] . '/' . $filename;
            } else {
                $file = $upload_dir['basedir'] . '/' . $filename;
                $file_url = $upload_dir['baseurl'] . '/' . $filename;
            }
            $image_data = !empty($js_file['tmp_name']) ? @file_get_contents($js_file['tmp_name']) : false;
            if ($image_data === false || $image_data === '') {
                status_header(400);
                echo 'Error: Unable to read the uploaded puzzle .js file.';
                exit;
            }
            if (ccpuz_put_contents($file, $image_data) === false || !file_exists($file)) {
                status_header(400);
                echo 'Error: Unable to save the uploaded puzzle .js file. Check that the WordPress uploads directory is writable.';
                exit;
            }
            $url = $file_url;
            if (defined('CCPUZ_DEBUG'))
                ccpuz_log("6.ccpuz_save_crossword_mce_from post_id = $post_id size = " . strlen($image_data) . "\n" . $url . "\n" . $file);
            ccpuz_applet(true);
            if ($script !== null) {
                update_post_meta($post_id, 'ccpuz_js_run', $script);
            }
            update_post_meta($post_id, 'ccpuz_js_url', $url);
        } else {
            if (get_post_meta($post_id, 'ccpuz_js_url', true) == '' && $should_be == 1) {
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("<ccpuz_save_crossword_mce_from ERROR #5");

                echo 'Oops, Add puzzle .js file exported by Crossword Compiler.', 'Error: Something went wrong.';
                exit;
            }
            if ($script !== null) {
                update_post_meta($post_id, 'ccpuz_js_run', $script);
            }
        }
    }
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("<ccpuz_save_crossword_mce_from post_id = $post_id OK");
    if (isset($_REQUEST["editor"]) && ($_REQUEST["editor"] == "gutenberg")) {
        echo do_shortcode('[crossword id="' . $post_id . '"]');
    } else {
        echo "1";
    }
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("<<ccpuz_save_crossword_mce_from post_id = $post_id OK");
    exit;
}

function column_block_crossword_editor_assets()
{
    global $post;
    $post_id = !!$post && property_exists($post, "ID") ? (int) $post->ID : 0;
    $has_saved_puzzle = false;
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log(">column_block_crossword_editor_assets post_id = $post_id");
    if (!is_admin() || wp_script_is('gutenberg-crossword-block-script', "enqueued")) {
        if (defined('CCPUZ_DEBUG'))
            ccpuz_log("<column_block_crossword_editor_assets post_id = $post_id is_admin=" . (int) is_admin());
        return;
    }
    // Scripts.
    wp_enqueue_script(
        'gutenberg-crossword-block-script', // Handle.
        plugins_url('modules/js/gutenberg-crossword.js', dirname(__FILE__)), // Block.js: We register the block here.
        array('wp-blocks', 'wp-element', 'wp-i18n', 'wp-components', 'wp-block-editor', 'wp-compose', 'wp-data'), // Dependencies, defined above.
        CCPUZ_VERSION
    );
    wp_localize_script('gutenberg-crossword-block-script', 'ajax_object', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'plugin_url' => CCPUZ_URL,
        'post_id' => $post_id,
        'nonce' => wp_create_nonce('ccpuz_crossword_nonce'),
        'has_saved_puzzle' => $post_id > 0 && (
            get_post_meta($post_id, 'ccpuz_js_url', true) !== ''
            || get_post_meta($post_id, 'ccpuz_js_run', true) !== ''
            || get_post_meta($post_id, 'js_url', true) !== ''
            || get_post_meta($post_id, 'js_run', true) !== ''
        )
    ));
}

function column_block_crossword_editor_styles()
{
    if (!is_admin() || wp_style_is('gutenberg-crossword-block-editor-style', 'enqueued')) {
        return;
    }

    wp_enqueue_style(
        'gutenberg-crossword-block-editor-style', // Handle.
        plugins_url('modules/css/gutenberg-crossword-editor.css', dirname(__FILE__)), // Block editor CSS.
        array('wp-edit-blocks'), // Dependency to include the CSS after it.
        CCPUZ_VERSION
    );
}


// Hook: Editor assets.
add_action('enqueue_block_editor_assets', 'column_block_crossword_editor_assets');
add_action('enqueue_block_assets', 'column_block_crossword_editor_styles');


function ccpuz_clean_crossword_config($full_file_source)
{

    $pattern = '/\$\(function\s*\(\)\s*\{(.*?\.CrosswordCompiler.*?)\}\);/s';
    if (!preg_match($pattern, $full_file_source, $matches)) {
        if (defined('CCPUZ_DEBUG'))
            ccpuz_log("No applet code found:\n", $full_file_source);

        wp_die("Page does not contain CrosswordCompiler applet embedding");
    }
    $file_source = trim($matches[1]);
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("ccpuz_clean_crossword_config\n" . $file_source);

    // Extract everything between the outer curly braces after CrosswordCompiler(CrosswordPuzzleData, null,
    $start = strpos($file_source, '.CrosswordCompiler(');
    if ($start === false) {
        wp_die('Invalid crossword format - missing CrosswordCompiler initialization');
    }

    $start = strpos($file_source, '{', $start);
    $end = strrpos($file_source, '}');
    if ($start === false || $end === false) {
        wp_die('Invalid crossword format - missing configuration object');
    }

    // Extract just the configuration object
    $config_str = substr($file_source, $start, $end - $start + 1);
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("config_str: " . $config_str);

    $config_str = preg_replace('/ROOTIMAGES: "[^"]+"/i', 'ROOTIMAGES: ""', $config_str);
    $config_str = preg_replace('/PROGRESS:[^,]+"/i', '', $config_str);
    $config_str = str_replace('ROOTIMAGES: "', 'ROOTIMAGES: "' .
        plugins_url('inc/CrosswordCompilerApp/CrosswordImages/', __FILE__), $config_str);
    $cleaned_config = str_replace('\\', '\\\\', $config_str);
    $cleaned_config = str_replace('</', '<\/', $cleaned_config);

    return $cleaned_config;
}

function ccpuz_generate_crossword_script($config)
{
    $template = '<script>jQuery(function($) {' . "\n" .
        '    $("#CrosswordCompilerPuz").CrosswordCompiler(CrosswordPuzzleData, null, %s);' . "\n" .
        '});</script>';

    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("ccpuz_generate_crossword_script\n" . $config);
    return sprintf($template, $config);
}

function ccpuz_build_crossword_script($file_source)
{
    $config = ccpuz_clean_crossword_config($file_source);
    $script = ccpuz_generate_crossword_script($config);

    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("ccpuz_build_crossword_script\n" . $script);

    return $script;
}

function ccpuz_preview_local()
{
    // Verify nonce for security
    if (!isset($_REQUEST['ccpuz_nonce']) || !wp_verify_nonce($_REQUEST['ccpuz_nonce'], 'ccpuz_crossword_nonce')) {
        wp_die('Security check failed');
    }

    $post_id = isset($_REQUEST["id"]) ? (int) $_REQUEST["id"] : 0;

    if (defined('CCPUZ_DEBUG'))
        ccpuz_log(">ccpuz_preview_local post_id = $post_id");

    if (ob_get_length()) {
        ob_clean();
    }

    if ($post_id > 0 && !current_user_can('edit_post', $post_id)) {
        wp_die('Unauthorized access');
    }

    $js_url = get_post_meta($post_id, 'ccpuz_js_url', true);
    $js_run = get_post_meta($post_id, 'ccpuz_js_run', true);
    if ($js_url === '') {
        $js_url = get_post_meta($post_id, 'js_url', true);
        $js_run = get_post_meta($post_id, 'js_run', true);
    }
    $js_run = preg_replace('/jQuery\(\s*".entry-content"\s*\)\.attr\(\s*"class",\s*"entry-content puzzle"\s*\);/', '', $js_run);
    $has_puzzle_data = $post_id > 0 && $js_url !== '' && $js_run !== '';

    $applet = ccpuz_applet_asset();
    $jquery_url = includes_url('js/jquery/jquery.min.js');
    $js_url_2 = plugins_url('/inc/CrosswordCompilerApp/raphael.js', __FILE__);
    // The 7.1 editor canvas is cross-origin isolated, so its nested preview
    // iframe cannot always be measured directly by the block script. Let the
    // preview report its height to its parent with postMessage instead. The
    // parent validates the message source against its own iframe before using
    // the value (see receivePreviewHeight() in gutenberg-crossword.js).
    $height_relay = <<<'HTML'
<script>
(function () {
    function sendHeight() {
        var body = document.body;
        // The document element's scroll height includes the iframe viewport.
        // Measure the body so the preview can shrink as the puzzle reflows.
        var height = Math.max(body.scrollHeight, body.getBoundingClientRect().height);
        window.parent.postMessage({ type: 'ccpuz-preview-height', height: height }, '*');
    }

    function start() {
        sendHeight();
        if (window.ResizeObserver) {
            new ResizeObserver(sendHeight).observe(document.body);
        }
        [150, 400, 800, 1500].forEach(function (delay) {
            window.setTimeout(sendHeight, delay);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}());
</script>
HTML;

    // For iframe content, we need to directly include scripts but with proper escaping
    // phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript
    $res = "<!DOCTYPE html>\n<html>\n<head>\n"
        . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
        . ($has_puzzle_data ? '<script src="' . esc_url($jquery_url) . '"></script>' . "\n" : '')
        . ($has_puzzle_data && $applet['needs_raphael'] ? '<script src="' . esc_url($js_url_2) . '"></script>' . "\n" : '')
        . ($has_puzzle_data ? '<script src="' . esc_url($applet['url']) . '"></script>' . "\n" : '')
        . ($has_puzzle_data ? '<script src="' . esc_url($js_url) . '"></script>' . "\n" : '')
        . '<style>#CurrentClueHint{visibility: hidden !important}</style>' . "\n"
        . ($has_puzzle_data ? $js_run . "\n" : '')
        . '</head>' . "\n"
        . '<body><div class="entry-content"><div style="display:flex;width:100%"><div id="CrosswordCompilerPuz"></div></div></div>' . ($has_puzzle_data ? $height_relay : '') . '</body>' . "\n"
        . '</html>';
    // phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript

    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("<ccpuz_preview_local \n\n\n" . $res . "\n\n\n");

    // Output the HTML - we use echo directly since this is iframe content
    // We don't use wp_kses_post here because it would strip script tags which we need
    // Instead, we've manually escaped all URLs above
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- We intentionally output full HTML (with scripts) for admin iframe preview; URLs are escaped above and content is generated by the plugin
    echo $res;
    exit;
}

add_action('wp_ajax_ccpuz_preview_local', 'ccpuz_preview_local');
