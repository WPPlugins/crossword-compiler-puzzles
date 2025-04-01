<?php

add_shortcode('crossword', 'ccpuz_shortcode_handler');

//[crossword id="123"] or [crossword]
function ccpuz_shortcode_handler($atts, $content = null)
{
    global $post;

    $post_id = (isset($atts["id"])) ? (int) $atts["id"] : (int) @$post->ID;
    if (defined('CCPUZ_DEBUG'))
        ccpuz_log(">ccpuz_shortcode_handler post_id = $post_id\n" . print_r($atts, true));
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

    # remove any old stuff we don't want
    $js_run = preg_replace('/jQuery\(\s*".entry-content"\s*\)\.attr\(\s*"class",\s*"entry-content puzzle"\s*\);/', '', $js_run);

    $out = '<script src="' . $js_url . '"></script>' . $js_run . '<div class="ccpuz_container" style="width:100%"><div id="CrosswordCompilerPuz"></div></div>';

    if (defined('CCPUZ_DEBUG'))
        ccpuz_log("<ccpuz_shortcode_handler post_id = $post_id\n" . $out);
    return $out;
}
