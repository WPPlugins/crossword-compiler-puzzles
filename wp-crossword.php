<?php

/*
  Plugin Name: Crossword Compiler Puzzles
  Plugin URI: https://www.crossword-compiler.com/wordpress.html
  Description: Add interactive puzzles to your pages, taking content from existing crossword.info web page or uploading from files produced by Crossword Compiler.
  Version: 14.8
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


define('CCPUZ_VERSION', '14.8');
define('CCPUZ_URL', plugin_dir_url(__FILE__));
define('CCPUZ_remote', 'https://uk.wordwebsoftware.com/applet/crosswordCompilerResp.js');
define('CCPUZ_local', 'crosswordCompiler.js');

// The crosswordCompilerResp.js applet dropped its raphael.js dependency as of
// this plugin version. A site's cached local copy of the applet is only
// refreshed when it's re-downloaded (see ccpuz_applet() in meta_box.php), so
// we can't assume every install is already on the raphael-free build just
// because the plugin itself was updated -- see ccpuz_applet_asset().
define('CCPUZ_RAPHAEL_FREE_SINCE', '14.8');

function ccpuz_debug_log_file()
{
    $temp_dir = realpath(sys_get_temp_dir());
    if ($temp_dir === false) {
        return false;
    }

    $document_root = empty($_SERVER['DOCUMENT_ROOT']) ? false : realpath($_SERVER['DOCUMENT_ROOT']);
    $web_root = trailingslashit(wp_normalize_path($document_root ?: ABSPATH));
    $temp_dir = trailingslashit(wp_normalize_path($temp_dir));
    if (stripos($temp_dir, $web_root) === 0) {
        return false;
    }

    // CLI and web requests can run as different users with separate private logs.
    $user_id = function_exists('posix_geteuid') ? posix_geteuid() : '';
    $site = ABSPATH . '|' . get_current_blog_id() . '|' . $user_id;
    $directory_key = hash_hmac('sha256', $site, defined('AUTH_KEY') ? AUTH_KEY : '');
    return $temp_dir . 'wp-crossword-' . $directory_key . '/debug.log';
}

function ccpuz_debug_log_filesystem()
{
    // The PHP temporary directory is local even if WordPress updates use FTP.
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

    return new WP_Filesystem_Direct(null);
}

function ccpuz_debug_log_is_private($log, $filesystem)
{
    $directory = dirname($log);
    return $filesystem->is_dir($directory)
        && !is_link($directory)
        && !is_link($log)
        && (DIRECTORY_SEPARATOR === '\\' || $filesystem->getchmod($directory) === '700');
}

function ccpuz_log($msg)
{
    if (!defined('CCPUZ_DEBUG') || (isset($_REQUEST['action']) && $_REQUEST['action'] === 'heartbeat')) {
        return;
    }

    $log = ccpuz_debug_log_file();
    if ($log === false) {
        return;
    }
    $filesystem = ccpuz_debug_log_filesystem();
    $directory = dirname($log);
    if (!$filesystem->is_dir($directory) && !is_link($directory)) {
        $filesystem->mkdir($directory, 0700);
    }
    if (!ccpuz_debug_log_is_private($log, $filesystem) || is_link($log . '.lock')) {
        return;
    }

    $timestamp = gmdate('Y-m-d H:i:s');
    $user_ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
    $request_uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : 'unknown';
    $log_entry = "[$timestamp] $msg\n  IP: $user_ip | URI: $request_uri\n";

    if (!empty($_POST) && !isset($GLOBALS['ccpuz_log_post_done'])) {
        $relevant_post = array_intersect_key($_POST, array_flip(array('crossword_method', 'ccpuz_url_upload_field', 'action', 'post_id')));
        if (!empty($relevant_post)) {
            $log_entry .= '  POST: ' . wp_json_encode($relevant_post) . "\n";
        }
        $GLOBALS['ccpuz_log_post_done'] = 1;
    }
    $log_entry .= "\n";

    // Serialize rotation and appends. WP_Filesystem has no file-locking API.
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Open the lock file only; the debug log uses WP_Filesystem where supported.
    $lock = @fopen($log . '.lock', 'c');
    if ($lock === false) {
        return;
    }

    try {
        if (!flock($lock, LOCK_EX)) {
            return;
        }
        clearstatcache(true, $log);
        if ($filesystem->is_file($log) && $filesystem->size($log) >= 10 * MB_IN_BYTES) {
            $filesystem->move($log, $log . '.old', true);
        }

        $append = $filesystem->is_file($log);
        if ($append || !$filesystem->put_contents($log, $log_entry, 0600)) {
            // WP_Filesystem can replace a file. Use the local fallback to append.
            $flags = $append ? FILE_APPEND | LOCK_EX : LOCK_EX;
            if (file_put_contents($log, $log_entry, $flags) !== false && !$append) {
                $filesystem->chmod($log, 0600);
            }
        }
    } finally {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the native lock handle releases the lock.
        fclose($lock);
    }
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

    $log_file = ccpuz_debug_log_file();
    $filesystem = ccpuz_debug_log_filesystem();

    header('Content-Type: text/plain; charset=utf-8');

    echo esc_html("=== CROSSWORD COMPILER DEBUG LOG ===\n\n");

    if ($log_file !== false && ccpuz_debug_log_is_private($log_file, $filesystem) && $filesystem->is_file($log_file)) {
        $content = $filesystem->get_contents($log_file);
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
