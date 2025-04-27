<?php

/*
  Plugin Name: Crossword Compiler Puzzles
  Plugin URI: https://www.crossword-compiler.com/wordpress.html
  Description: Add interactive puzzles to your pages, taking content from existing crossword.info web page or uploading from files produced by Crossword Compiler.
  Version: 5.3
  License: GPLv2 or later
  Author: WordWeb Software
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Added for debug issues
//define("CCPUZ_DEBUG", 1);
define('CCPUZ_VERSION', '14.3'); // version 5.3 on Wordpress plugin site
define('CCPUZ_URL', plugin_dir_url(__FILE__));
define('CCPUZ_remote', 'https://uk.wordwebsoftware.com/applet/crosswordCompilerResp.js');
define('CCPUZ_local', 'crosswordCompiler.js');

function ccpuz_log($msg)
{
    if (!defined("CCPUZ_DEBUG") || (isset($_REQUEST["action"]) && ($_REQUEST["action"] == "heartbeat")))
        return; // ignore heartbeat & cron ajax calls

    $log = str_replace('/', DIRECTORY_SEPARATOR, plugin_dir_path(__FILE__)) . "log.txt";
    $cur_retry = 1;

    // Initialize WP_Filesystem
    global $wp_filesystem;
    if (empty($wp_filesystem)) {
        require_once(ABSPATH . '/wp-admin/includes/file.php');
        WP_Filesystem();
    }

    while ($cur_retry <= 10) {
        if ($wp_filesystem->exists($log) && $wp_filesystem->size($log) > 200 * 1024 * 1024)
            wp_delete_file($log);

        $s = "\n\n" . @microtime(true) . "\t" . $msg . "\r\n" . $_SERVER["REMOTE_ADDR"] . "\t" . $_SERVER["HTTP_HOST"] . $_SERVER["REQUEST_URI"];
        if ((count($_POST) > 0) && (!array_key_exists("psupsell_log_post", $GLOBALS))) {
            $s .= "\nPOST:\n" . print_r($_POST, true);
            $GLOBALS["psupsell_log_post"] = 1;
        }

        // Append to file using WP_Filesystem
        if ($wp_filesystem->put_contents($log, $s, FILE_APPEND)) {
            break;
        } else {
            $cur_retry++;
        }
    } // retry;
}

require_once('modules/meta_box.php');
require_once('modules/shortcodes.php');
require_once('modules/functions.php');
require_once('modules/hooks.php');
require_once('modules/scripts.php');
