<?php

if (!defined('ABSPATH')) {
    exit;
}

add_shortcode('crossword', 'ccpuz_shortcode_handler');

//[crossword id="123"] or [crossword]
function ccpuz_shortcode_handler($atts, $content = null)
{
    global $post;

    $post_id = (isset($atts["id"])) ? (int) $atts["id"] : (int) @$post->ID;
    if (defined('CCPUZ_DEBUG')) {
        $atts_str = is_array($atts) ? json_encode($atts) : '';
        ccpuz_log(">ccpuz_shortcode_handler post_id = $post_id\n" . $atts_str);
    }
    if ($post_id <= 0) {
        return "";
    }
    $js_url = get_post_meta($post_id, 'ccpuz_js_url', true);
    $js_run = get_post_meta($post_id, 'ccpuz_js_run', true);
    if (empty($js_url)) {
        #old version
        $js_url = get_post_meta($post_id, 'js_url', true);
        $js_run = get_post_meta($post_id, 'js_run', true);
    }
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("1.ccpuz_shortcode_handler post_id = $post_id\n$js_url\n" . $js_run);

    if (is_ssl())
        $js_url = set_url_scheme($js_url, 'https');

    wp_enqueue_script('ccpuz-puzzle-data-' . $post_id, $js_url, array('jquery'));
    # remove any old stuff we don't want
    $js_run = preg_replace('/jQuery\(\s*".entry-content"\s*\)\.attr\(\s*"class",\s*"entry-content puzzle"\s*\);/', '', $js_run);
    $clean_js_run = preg_replace('/<script[^>]*>(.*?)<\/script>/is', '$1', $js_run);
    wp_add_inline_script('ccpuz-puzzle-data-' . $post_id, $clean_js_run);

    # add scripts here, in case more than one usage.
    $out = '<div class="ccpuz_container" style="width:100%"><div id="CrosswordCompilerPuz"></div></div>';

    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("<ccpuz_shortcode_handler post_id = $post_id\n" . $clean_js_run);
    return $out;
}
