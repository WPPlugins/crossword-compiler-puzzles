<?php

/*
  Plugin Name: Crossword Compiler Puzzles
  Plugin URI: https://www.crossword-compiler.com/wordpress.html
  Description: Add interactive puzzles to your pages, taking content from existing crossword.info web page or uploading from files produced by Crossword Compiler.
  Version: 5.4
  License: GPLv2 or later
  Author: WordWeb Software
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Added for debug issues
// To enable debug mode, uncomment the line below:
// define("CCPUZ_DEBUG", 1);
// When debug mode is enabled, you'll see an admin notice with debug links


define('CCPUZ_VERSION', '14.4'); // version 5.4 on Wordpress plugin site
define('CCPUZ_URL', plugin_dir_url(__FILE__));
define('CCPUZ_remote', 'https://uk.wordwebsoftware.com/applet/crosswordCompilerResp.js');
define('CCPUZ_local', 'crosswordCompiler.js');

function ccpuz_log($msg)
{
    if (!defined("CCPUZ_DEBUG") || (isset($_REQUEST["action"]) && ($_REQUEST["action"] == "heartbeat")))
        return; // ignore heartbeat & cron ajax calls

    $log = str_replace('/', DIRECTORY_SEPARATOR, plugin_dir_path(__FILE__)) . "debug.log";
    $cur_retry = 1;

    // Initialize WP_Filesystem
    global $wp_filesystem;
    if (empty($wp_filesystem)) {
        require_once(ABSPATH . '/wp-admin/includes/file.php');
        WP_Filesystem();
    }

    // If WP_Filesystem failed to initialize, try direct file operations as fallback
    if (empty($wp_filesystem)) {
        error_log("CCPUZ: WP_Filesystem failed to initialize, using direct file operations");
        $timestamp = gmdate('Y-m-d H:i:s');
        $log_entry = "[$timestamp] $msg (via direct file ops)\n";
        file_put_contents($log, $log_entry, FILE_APPEND | LOCK_EX);
        // best-effort permissions via WP_Filesystem helper
        ccpuz_chmod($log, defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : 0644);
        return;
    }

    while ($cur_retry <= 10) {
        // Check file size and rotate if too large (10MB limit)
        if ($wp_filesystem->exists($log) && $wp_filesystem->size($log) > 10 * 1024 * 1024) {
            $backup_log = $log . '.old';
            if ($wp_filesystem->exists($backup_log)) {
                $wp_filesystem->delete($backup_log);
            }
            $wp_filesystem->move($log, $backup_log);
        }

        // Create a clean, readable log entry
        $timestamp = gmdate('Y-m-d H:i:s');
        $user_ip = isset($_SERVER["REMOTE_ADDR"]) ? $_SERVER["REMOTE_ADDR"] : 'unknown';
        $request_uri = isset($_SERVER["REQUEST_URI"]) ? $_SERVER["REQUEST_URI"] : 'unknown';

        $log_entry = "[$timestamp] $msg\n";
        $log_entry .= "  IP: $user_ip | URI: $request_uri\n";

        // Only log POST data for specific actions to avoid clutter
        if (!empty($_POST) && !array_key_exists("ccpuz_log_post_done", $GLOBALS)) {
            $relevant_post = array();
            $relevant_keys = array('crossword_method', 'ccpuz_url_upload_field', 'action', 'post_id');
            foreach ($relevant_keys as $key) {
                if (isset($_POST[$key])) {
                    $relevant_post[$key] = $_POST[$key];
                }
            }
            if (!empty($relevant_post)) {
                $log_entry .= "  POST: " . json_encode($relevant_post) . "\n";
            }
            $GLOBALS["ccpuz_log_post_done"] = 1;
        }

        $log_entry .= "\n";

        // Get existing content first, then append
        $existing_content = $wp_filesystem->exists($log) ? $wp_filesystem->get_contents($log) : '';
        $new_content = $existing_content . $log_entry;

        // Write the combined content
        $write_result = $wp_filesystem->put_contents($log, $new_content);
        if ($write_result) {
            // Set proper file permissions using WordPress constants
            $file_perms = defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : 0644;
            $wp_filesystem->chmod($log, $file_perms);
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

// Add endpoint to view debug log
add_action('wp_ajax_ccpuz_view_log', 'ccpuz_view_log_handler');



function ccpuz_view_log_handler()
{
    // Check if user has admin capabilities
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized access');
    }

    // Initialize WP_Filesystem
    global $wp_filesystem;
    if (empty($wp_filesystem)) {
        require_once(ABSPATH . '/wp-admin/includes/file.php');
        WP_Filesystem();
    }

    $log_file = str_replace('/', DIRECTORY_SEPARATOR, plugin_dir_path(__FILE__)) . "debug.log";

    header('Content-Type: text/plain; charset=utf-8');

    echo esc_html("=== CROSSWORD COMPILER DEBUG LOG ===\n\n");

    if ($wp_filesystem->exists($log_file)) {
        $content = $wp_filesystem->get_contents($log_file);
        if (!empty($content)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- content is a plain text log file served as text/plain for admin viewing
            echo $content;
        } else {
            echo esc_html("Debug log file exists but is empty.\n");
        }
    } else {
        echo esc_html("No debug.log file found.\n");
        echo esc_html("Make sure CCPUZ_DEBUG is enabled and try uploading a puzzle.\n");
    }

    wp_die();
}



// Add admin notice if debug mode is enabled
add_action('admin_notices', 'ccpuz_debug_admin_notice');

function ccpuz_debug_admin_notice()
{
    if (defined('CCPUZ_DEBUG')) {
        // Test log entry to verify logging is working
        ccpuz_log("Debug mode admin notice displayed");

        echo '<div class="notice notice-warning is-dismissible">';
        echo '<p><strong>Crossword Compiler Debug Mode:</strong> Debug logging is enabled. ';
        echo '<a href="' . esc_url(admin_url('admin-ajax.php?action=ccpuz_view_log')) . '" target="_blank">View Debug Log</a>';
        echo '</p>';
        echo '</div>';
    }
}
