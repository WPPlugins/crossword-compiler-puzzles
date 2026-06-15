<?php

// Exit if accessed directly
if (!defined('ABSPATH'))
    exit;

if (defined('CCPUZ_DEBUG'))
    ccpuz_log(">metabox.php");

// Resolves the URL of the Crossword Compiler applet engine, and (only when
// asked) refreshes the cached local copy from the applet host.
//
// $force_refresh = false (display: front-end enqueue, editor preview) is
// resolve-only and never makes a network request: it returns the cached local
// applet if present, otherwise the remote URL for the browser to load directly.
//
// $force_refresh = true (a puzzle upload/save) may download. The applet only
// changes when the plugin version changes, so the `<file>.version` sidecar
// records which CCPUZ_VERSION the cache was fetched for; we re-download only
// when the cache is missing or that recorded version differs from the current
// one. So a normal save with an up-to-date cache does no network I/O either.
function ccpuz_applet($force_refresh = false)
{
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log(">ccpuz_applet force_refresh=" . ($force_refresh ? 'YES' : 'NO'));

    $upload_dir = wp_upload_dir();
    $path = $upload_dir['basedir'] . '/ccpuz';
    $file = $path . '/' . CCPUZ_local;
    $local_url = $upload_dir['baseurl'] . '/ccpuz/' . CCPUZ_local;
    $version_file = $file . '.version';
    $remote_url = CCPUZ_remote . '?' . CCPUZ_VERSION;

    $have_local = file_exists($file);

    // Display callers must never trigger a blocking remote fetch on a page view.
    if (!$force_refresh) {
        if (defined('CCPUZ_DEBUG'))
            ccpuz_log("<ccpuz_applet resolve-only -> " . ($have_local ? $local_url : $remote_url));
        return $have_local ? $local_url : $remote_url;
    }

    // Refresh path (upload/save only): skip the download when the cache already
    // matches the current plugin version.
    $cached_version = $have_local ? trim((string) ccpuz_get_contents($version_file)) : '';
    if ($have_local && $cached_version === CCPUZ_VERSION) {
        if (defined('CCPUZ_DEBUG'))
            ccpuz_log("<ccpuz_applet cache current ($cached_version) -> $local_url");
        return $local_url;
    }

    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("ccpuz_applet: refreshing (cached='$cached_version' current=" . CCPUZ_VERSION . ") from $remote_url");

    $response = wp_safe_remote_get($remote_url);
    $response_code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
    $js = ($response_code >= 200 && $response_code < 300) ? wp_remote_retrieve_body($response) : '';

    if (defined('CCPUZ_DEBUG')) {
        if (is_wp_error($response)) {
            ccpuz_log("ccpuz_applet ERROR: wp_remote_get failed: " . $response->get_error_message());
        } else {
            ccpuz_log("ccpuz_applet: HTTP $response_code, body " . strlen($js) . " bytes");
        }
    }

    $created_path = !empty($js) ? wp_mkdir_p($path) : false;
    if (!empty($js) && $created_path) {
        $result = ccpuz_put_contents($file, $js);
        $version_result = $result !== false ? ccpuz_put_contents($version_file, CCPUZ_VERSION) : false;
        if ($result !== false && $version_result !== false) {
            if (defined('CCPUZ_DEBUG'))
                ccpuz_log("<ccpuz_applet refreshed -> $file");
            return $local_url;
        }
        if (defined('CCPUZ_DEBUG'))
            ccpuz_log("ccpuz_applet ERROR: local write/version failed for $file");
    } else if (defined('CCPUZ_DEBUG')) {
        ccpuz_log("ccpuz_applet ERROR: js empty=" . (empty($js) ? 'YES' : 'NO') . ", mkdir_p=" . ($created_path ? 'YES' : 'NO'));
    }

    // Download or write failed: reuse a stale local copy if we have one, else
    // let the browser load the remote applet directly.
    if ($have_local) {
        if (defined('CCPUZ_DEBUG'))
            ccpuz_log("<ccpuz_applet reuse existing local -> $local_url");
        return $local_url;
    }
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("<ccpuz_applet remote fallback -> $remote_url");
    return $remote_url;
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
                $puzzle_page_url = esc_url_raw($_POST['ccpuz_url_upload_field']);
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("3.ccpuz_save_postdata post_id = $post_id, should_be = $should_be");
                if (filter_var($puzzle_page_url, FILTER_VALIDATE_URL) !== false && ccpuz_is_supported_crossword_url($puzzle_page_url)) {
                    //var_dump(file_get_contents( $_POST['ccpuz_file_upload_field'] ));
                    $file_source = ccpuz_fetch_remote_body($puzzle_page_url);
                    if (defined('CCPUZ_DEBUG'))
                        ccpuz_log("4.ccpuz_save_postdata post_id = $post_id, size = " . strlen($file_source) . "\nurl = " . $puzzle_page_url);
                    if ($file_source !== '') {
                        // Find all script src attributes (capture the URL only)
                        preg_match_all('/<script[^>]+src="([^"]+)"/i', $file_source, $arr);
                        if (defined('CCPUZ_DEBUG'))
                            ccpuz_log("5.ccpuz_save_postdata post_id = $post_id, arr:\n" . print_r($arr[1], true));

                        $script = ccpuz_build_crossword_script($file_source);

                        $script_srcs = isset($arr[1]) ? $arr[1] : array();
                        foreach ($script_srcs as $single) {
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
                                    ccpuz_log("6.ccpuz_save_postdata post_id = $post_id, size = " . strlen($image_data) . "\nurl:\n" . $js_url . "\nfile:\n" . $file);
                                if ($image_data === '') {
                                    continue;
                                }
                                if (ccpuz_put_contents($file, $image_data) !== false && file_exists($file)) {
                                    $url = $file_url;
                                }
                            }
                        }
                    }
                } else {
                    status_header(400);
                    echo 'Error: Please provide a valid crossword.info puzzle URL.';
                    exit;
                }

                if (!isset($url)) {
                    if (defined('CCPUZ_DEBUG')) {
                        ccpuz_log("<ccpuz_save_postdata ERROR #1 post_id = $post_id");
                    }
                    status_header(400);
                    echo 'Error: Unable to download and save the crossword puzzle data file. Check that the WordPress uploads directory is writable.';
                    exit;
                }
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("7.ccpuz_save_postdata post_id = $post_id");

                ### adding custom fields
                ccpuz_applet(true);
                update_post_meta($post_id, 'ccpuz_js_run', $script);
                update_post_meta($post_id, 'ccpuz_js_url', $url);
                update_post_meta($post_id, 'ccpuz_url_upload_field', $puzzle_page_url);
            }
        }

        if (isset($method) && $method == 'local') {
            if (defined('CCPUZ_DEBUG'))
                ccpuz_log("10.ccpuz_save_postdata post_id = $post_id\n" . print_r($_FILES, true));
            $html_file = isset($_FILES['ccpuz_html_file']) ? $_FILES['ccpuz_html_file'] : array();
            $js_file = isset($_FILES['ccpuz_js_file']) ? $_FILES['ccpuz_js_file'] : array();

            $script = null;
            if (!empty($html_file['tmp_name'])) {
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("11.ccpuz_save_postdata post_id = $post_id");

                $file_source = file_get_contents($html_file['tmp_name']);
                if ($file_source === false || $file_source === '') {
                    status_header(400);
                    echo 'Error: Unable to read the uploaded HTML file.';
                    exit;
                }

                $script = ccpuz_build_crossword_script($file_source);
            } else {

                if (get_post_meta($post_id, 'ccpuz_js_run', true) == '' && $should_be == 1) {
                    if (defined('CCPUZ_DEBUG')) {
                        ccpuz_log("<ccpuz_save_postdata ERROR #2 post_id = $post_id");
                    }
                    status_header(400);
                    echo 'Error: Please add an HTML file exported by Crossword Compiler.';
                    exit;
                }
            }
            if (!empty($js_file['name'])) {
                $upload_dir = wp_upload_dir();
                $filename = sanitize_file_name($js_file['name']);
                if (substr($filename, -3) !== '.js') {
                    wp_die('File must have a .js extension.', '<strong>Error</strong>: Invalid file type.');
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
                if (defined('CCPUZ_DEBUG'))
                    ccpuz_log("12.ccpuz_save_postdata post_id = $post_id file = $file size = " . strlen($image_data) . "\nurl = $file_url");
                if (ccpuz_put_contents($file, $image_data) === false || !file_exists($file)) {
                    status_header(400);
                    echo 'Error: Unable to save the uploaded puzzle .js file. Check that the WordPress uploads directory is writable.';
                    exit;
                }
                $url = $file_url;
                ccpuz_applet(true);
                if ($script !== null) {
                    update_post_meta($post_id, 'ccpuz_js_run', $script);
                }
                update_post_meta($post_id, 'ccpuz_js_url', $url);
            } else {
                if (get_post_meta($post_id, 'ccpuz_js_url', true) == '' && $should_be == 1) {
                    if (defined('CCPUZ_DEBUG'))
                        ccpuz_log("<ccpuz_save_postdata ERROR #3 post_id = $post_id");
                    wp_die('Oops, Add puzzle .js file exported by Crossword Compiler.', '<strong>Error</strong>: Something went wrong.');
                }
                if ($script !== null) {
                    update_post_meta($post_id, 'ccpuz_js_run', $script);
                }
            }
        }
    }
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("<ccpuz_save_postdata OK post_id = $post_id");
}
