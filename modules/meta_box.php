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
    $uploadVersion = !defined('CCPUZ_DEBUG'); //file_exists($file);

    if ($uploadVersion) {
        //upload with overwrite to latest if user has already uploaded the applet file to server
        $response = wp_remote_get(CCPUZ_remote . '?' . CCPUZ_VERSION);
        $js = wp_remote_retrieve_body($response);

        if (!empty($js) && wp_mkdir_p($path)) {
            @file_put_contents($file, $js);
        } else {
            if (defined('CCPUZ_DEBUG'))
                ccpuz_log("<ccpuz_applet ERROR file = $file");
            wp_die('Could not upload applet file', '<strong>Error</strong>: Could not upload applet file');
        }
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
                    $response = wp_remote_get($_POST['ccpuz_url_upload_field']);
                    $file_source = wp_remote_retrieve_body($response);
                    if (defined('CCPUZ_DEBUG'))
                        ccpuz_log("4.ccpuz_save_postdata post_id = $post_id, size = " . strlen($file_source), "\nurl = " . $_POST['ccpuz_url_upload_field']);
                    preg_match('/src="[^"]+"/i', $file_source, $arr);
                    if (defined('CCPUZ_DEBUG'))
                        ccpuz_log("5.ccpuz_save_postdata post_id = $post_id, arr:\n" . print_r($arr, true));

                    ccpuz_save_crossword_config($post_id, $file_source);

                    foreach ($arr as $single) {
                        $js_url = 'https://crossword.info' . str_replace('src=', '', str_replace('"', '', $single));
                        if (substr($js_url, -7) === '_xml.js') {
                            $upload_dir = wp_upload_dir();
                            $filename = sanitize_file_name(basename($js_url));

                            if (wp_mkdir_p($upload_dir['path'])) {
                                $file = $upload_dir['path'] . '/' . $filename;
                                $url = $upload_dir['url'] . '/' . $filename;
                            } else {
                                $file = $upload_dir['basedir'] . '/' . $filename;
                                $url = $upload_dir['baseurl'] . '/' . $filename;
                            }

                            $response = wp_remote_get($js_url);
                            $image_data = wp_remote_retrieve_body($response);
                            if (defined('CCPUZ_DEBUG'))
                                ccpuz_log("6.ccpuz_save_postdata post_id = $post_id, size = " . strlen($image_data), "\nurl:\n" . $js_url . "\nfile:\n" . $file);
                            @file_put_contents($file, $image_data);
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
                @file_put_contents($file, $image_data);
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
