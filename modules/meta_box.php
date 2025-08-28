<?php

// Exit if accessed directly
if (!defined('ABSPATH'))
    exit;

if (defined('CCPUZ_DEBUG'))
    ccpuz_log(">metabox.php");

function ccpuz_applet()
{
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log(">ccpuz_applet");

    $upload_dir = wp_upload_dir();
    $path = $upload_dir['basedir'] . '/ccpuz';
    $file = $path . '/' . CCPUZ_local;

    $uploadVersion = true; //!defined('CCPUZ_DEBUG'); // Original: file_exists($file) was commented out

    if ($uploadVersion) {
        if (defined('CCPUZ_DEBUG'))
            ccpuz_log("ccpuz_applet: Starting download process...");

        //upload with overwrite to latest if user has already uploaded the applet file to server
        $response = wp_safe_remote_get(CCPUZ_remote . '?' . CCPUZ_VERSION);

        if (defined('CCPUZ_DEBUG')) {
            if (is_wp_error($response)) {
                ccpuz_log("ccpuz_applet ERROR: wp_remote_get failed: " . $response->get_error_message());
            } else {
                $response_code = wp_remote_retrieve_response_code($response);
                ccpuz_log("ccpuz_applet: HTTP response code: $response_code");
            }
        }

        $js = wp_remote_retrieve_body($response);

        if (defined('CCPUZ_DEBUG')) {
            ccpuz_log("ccpuz_applet: Downloaded content length: " . strlen($js) . " bytes");
            ccpuz_log("ccpuz_applet: Content preview: " . substr($js, 0, 100) . "...");
        }

        if (!empty($js) && wp_mkdir_p($path)) {
            $result = ccpuz_put_contents($file, $js);
            if (defined('CCPUZ_DEBUG')) {
                if ($result === false) {
                    ccpuz_log("ccpuz_applet ERROR: file_put_contents failed for $file");
                } else {
                    ccpuz_log("ccpuz_applet SUCCESS: Wrote $result bytes to $file");
                }
            }
        } else {
            if (defined('CCPUZ_DEBUG')) {
                ccpuz_log("ccpuz_applet ERROR: js empty=" . (empty($js) ? 'YES' : 'NO') . ", mkdir_p success=" . (wp_mkdir_p($path) ? 'YES' : 'NO'));
                ccpuz_log("<ccpuz_applet ERROR file = $file");
            }
            wp_die('Could not upload applet file', '<strong>Error</strong>: Could not upload applet file');
        }
    } else {
        if (defined('CCPUZ_DEBUG'))
            ccpuz_log("ccpuz_applet: Download SKIPPED because uploadVersion=FALSE (debug mode is enabled)");
    }

    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("<ccpuz_applet file = $file");
    return  $upload_dir['baseurl'] . '/ccpuz/' .  CCPUZ_local;
}

add_action('save_post', 'ccpuz_save_postdata');

function ccpuz_save_postdata($post_id)
{

    if (defined('CCPUZ_DEBUG'))
        ccpuz_log(">ccpuz_save_postdata post_id = $post_id");


    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        return;

    if (isset($wp_query->query['post_type'])) {
        $post_type = $wp_query->query['post_type'];

        if ($post_type == 'page') {
            if (!current_user_can('edit_page', $post_id->ID))
                return;
        } else {
            if (!current_user_can('edit_post', $post_id->ID))
                return;
        }
    }

    if (get_post_type($post_id) == 'post' || get_post_type($post_id) == 'page') {

        $should_be = 0;
        if (substr_count(get_post($post_id)->post_content, '[crossword]') > 0) {
            $should_be = 1;
        }
        if (defined('CCPUZ_DEBUG'))
            ccpuz_log("1.ccpuz_save_postdata post_id = $post_id, should_be = $should_be");

        if (isset($_POST['crossword_method'])) {
            // Sanitize the crossword_method value - only 'url' or 'local' are valid
            $method = sanitize_text_field($_POST['crossword_method']);
            if (!in_array($method, array('url', 'local'))) {
                $method = 'url'; // Default to 'url' if invalid value
            }
            update_post_meta($post_id, 'crossword_method', $method);
        }
        if (isset($method) && $method == 'url') {
            if (defined('CCPUZ_DEBUG'))
                ccpuz_log("2.ccpuz_save_postdata post_id = $post_id, should_be = $should_be");
            if (!empty($_POST['ccpuz_url_upload_field']) && $_POST['ccpuz_url_upload_field']) {
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("3.ccpuz_save_postdata post_id = $post_id, should_be = $should_be");
                if (preg_match('#(crossword|crossword\-puzzle|crosswordpuzzle|crucigrama|cruciverb|karebulmaca|kruiswoordraadsel|motscroise|palavrascruzadas|pussel).info#', $_POST['ccpuz_url_upload_field'])) {
                    //var_dump(file_get_contents( $_POST['ccpuz_file_upload_field'] ));
                    $response = wp_safe_remote_get($_POST['ccpuz_url_upload_field']);
                    $file_source = wp_remote_retrieve_body($response);
                    if (defined('CCPUZ_DEBUG'))
                        ccpuz_log("4.ccpuz_save_postdata post_id = $post_id, size = " . strlen($file_source), "\nurl = " . $_POST['ccpuz_url_upload_field']);
                    // Find all script src attributes (capture the URL only)
                    preg_match_all('/<script[^>]+src="([^"]+)"/i', $file_source, $arr);
                    if (defined('CCPUZ_DEBUG'))
                        ccpuz_log("5.ccpuz_save_postdata post_id = $post_id, arr:\n" . print_r($arr[1], true));

                    ccpuz_save_crossword_config($post_id, $file_source);

                    $script_srcs = isset($arr[1]) ? $arr[1] : array();
                    foreach ($script_srcs as $single) {
                        $single_trim = trim($single);
                        $parsed = wp_parse_url($single_trim);
                        if (isset($parsed['scheme'])) {
                            $js_url = $single_trim;
                        } else {
                            $path_part = (strpos($single_trim, '/') === 0) ? $single_trim : '/' . $single_trim;
                            $js_url = 'https://crossword.info' . $path_part;
                        }

                        $path_only = wp_parse_url($js_url, PHP_URL_PATH);
                        if (substr($path_only, -7) === '_xml.js') {
                            $upload_dir = wp_upload_dir();
                            $filename = sanitize_file_name(basename($path_only));

                            if (wp_mkdir_p($upload_dir['path'])) {
                                $file = $upload_dir['path'] . '/' . $filename;
                                $url = $upload_dir['url'] . '/' . $filename;
                            } else {
                                $file = $upload_dir['basedir'] . '/' . $filename;
                                $url = $upload_dir['baseurl'] . '/' . $filename;
                            }

                            $response = wp_safe_remote_get($js_url);
                            $image_data = wp_remote_retrieve_body($response);
                            if (defined('CCPUZ_DEBUG'))
                                ccpuz_log("6.ccpuz_save_postdata post_id = $post_id, size = " . strlen($image_data), "\nurl:\n" . $js_url . "\nfile:\n" . $file);
                            ccpuz_put_contents($file, $image_data);
                        }
                    }
                }

                if (!isset($url) && !get_post_meta($post_id, 'ccpuz_url_upload_field', true) && $should_be == 1) {
                    if (defined('CCPUZ_DEBUG')) {
                        ccpuz_log("<ccpuz_save_postdata ERROR #1 post_id = $post_id");
                    }
                    status_header(400);
                    echo 'Error: Please provide a valid crossword.info puzzle URL.';
                    exit;
                }
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("7.ccpuz_save_postdata post_id = $post_id");

                ### adding custom fields
                ccpuz_applet();
                update_post_meta($post_id, 'ccpuz_js_url', $url);
                update_post_meta($post_id, 'ccpuz_url_upload_field', $_POST['ccpuz_url_upload_field']);
            }
        }

        if (isset($method) && $method == 'local') {
            if (defined('CCPUZ_DEBUG'))
                ccpuz_log("10.ccpuz_save_postdata post_id = $post_id\n" . print_r($_FILES, true));
            if ($_FILES["ccpuz_html_file"]["tmp_name"]) {
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("11.ccpuz_save_postdata post_id = $post_id");

                $file_source = file_get_contents($_FILES["ccpuz_html_file"]["tmp_name"]);

                ccpuz_save_crossword_config($post_id, $file_source);
            } else {

                if (!$_FILES["ccpuz_html_file"]["tmp_name"] && get_post_meta($post_id, 'ccpuz_js_run', true) == '' && $should_be == 1) {
                    if (defined('CCPUZ_DEBUG')) {
                        ccpuz_log("<ccpuz_save_postdata ERROR #2 post_id = $post_id");
                    }
                    status_header(400);
                    echo 'Error: Please add an HTML file exported by Crossword Compiler.';
                    exit;
                }
            }
            if ($_FILES["ccpuz_js_file"]["name"]) {
                $upload_dir = wp_upload_dir();
                $filename = sanitize_file_name($_FILES["ccpuz_js_file"]["name"]);
                if (substr($filename, -3) !== '.js') {
                    wp_die('File must have a .js extension.', '<strong>Error</strong>: Invalid file type.');
                }
                if (wp_mkdir_p($upload_dir['path'])) {
                    $file = $upload_dir['path'] . '/' . $filename;
                    $url = $upload_dir['url'] . '/' . $filename;
                } else {
                    $file = $upload_dir['basedir'] . '/' . $filename;
                    $url = $upload_dir['baseurl'] . '/' . $filename;
                }
                $image_data = @file_get_contents($_FILES["ccpuz_js_file"]["tmp_name"]);
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("12.ccpuz_save_postdata post_id = $post_id file = $file size = " . strlen($image_data) . "\nurl = $url");
                ccpuz_put_contents($file, $image_data);
                ccpuz_applet();
                update_post_meta($post_id, 'ccpuz_js_url', $url);
            } else {
                if (get_post_meta($post_id, 'ccpuz_js_url', true) == '' && $should_be == 1) {
                    if (defined('CCPUZ_DEBUG'))
                        ccpuz_log("<ccpuz_save_postdata ERROR #3 post_id = $post_id");
                    wp_die('Oops, Add puzzle .js file exported by Crossword Compiler.', '<strong>Error</strong>: Something went wrong.');
                }
            }
        }
    }
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("<ccpuz_save_postdata OK post_id = $post_id");
}
