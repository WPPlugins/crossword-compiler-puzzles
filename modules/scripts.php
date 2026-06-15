<?php

// Exit if accessed directly
if (!defined('ABSPATH'))
    exit;

add_action('wp_enqueue_scripts', 'ccpuz_add_script_fn');
add_action('admin_enqueue_scripts', 'ccpuz_add_admin_script_fn');

function ccpuz_applet_js() {
    // Resolve-only: returns the cached local applet URL if present, else the
    // remote URL. Never downloads -- the applet is refreshed only on a puzzle
    // upload (ccpuz_applet(true) in the save handlers), so public page views
    // don't make a blocking request to the applet host.
    return ccpuz_applet();
}


function ccpuz_add_admin_script_fn() {
        wp_enqueue_style('bootstrap_css', plugins_url('/css/boot-cont.css', __FILE__));
        wp_enqueue_style('vex', plugins_url('/css/vex.css', __FILE__));
        wp_enqueue_style('vex-theme', plugins_url('/css/vex-theme-os.css', __FILE__));
        wp_enqueue_media();

        wp_enqueue_script('vex', plugins_url('/js/vex.combined.min.js', __FILE__));
        wp_enqueue_script('tiny_mce');
        wp_enqueue_script('ccpuz_admin_js', plugins_url('/js/admin.js', __FILE__), array(
            'jquery',
            'jquery-ui-core',
            'jquery-ui-widget',
            'jquery-ui-position',
            'jquery-ui-button',
            'jquery-ui-draggable',
            'jquery-ui-resizable',
            'jquery-ui-dialog',
            'jquery-effects-core'
        ));

        // Add nonce for AJAX security
        wp_localize_script('ccpuz_admin_js', 'ccpuz_ajax_object', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ccpuz_crossword_nonce')
        ));
}


function ccpuz_add_script_fn() {
    global $post;
        if (is_single() || is_page()) {
            if (substr_count($post->post_content, '[crossword]') > 0) {
                wp_enqueue_script('raphael', plugins_url('/inc/CrosswordCompilerApp/raphael.js', __FILE__), array(
                    'jquery'
                        ), '2.3.0');

                $js_url = ccpuz_applet_js();

                wp_enqueue_script('ccpuz_CrosswordCompilerApp', $js_url, array(
                    'jquery',
                    'raphael'
                        ), CCPUZ_VERSION);
            }
        }
}
