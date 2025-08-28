<?php

// Exit if accessed directly
if (!defined('ABSPATH'))
    exit;

if (!function_exists('get_string_between')) {

    function get_string_between($string, $start, $end)
    {
        $string = " " . $string;
        $ini = strpos($string, $start);
        if ($ini == 0)
            return "";
        $ini += strlen($start);
        $len = strpos($string, $end, $ini) - $ini;
        return substr($string, $ini, $len);
    }
}

// WP_Filesystem helpers
if (!function_exists('ccpuz_fs_init')) {
    function ccpuz_fs_init()
    {
        global $wp_filesystem;
        if (empty($wp_filesystem)) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }
        return !empty($wp_filesystem);
    }
}

if (!function_exists('ccpuz_put_contents')) {
    function ccpuz_put_contents($file, $contents)
    {
        if (!ccpuz_fs_init()) {
            error_log('CCPUZ: WP_Filesystem not available for write: ' . $file);
            return false;
        }
        global $wp_filesystem;
        $perm = defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : 0644;
        return $wp_filesystem->put_contents($file, $contents, $perm);
    }
}

if (!function_exists('ccpuz_chmod')) {
    function ccpuz_chmod($file, $mode)
    {
        if (!ccpuz_fs_init()) {
            error_log('CCPUZ: WP_Filesystem not available for chmod: ' . $file);
            return false;
        }
        global $wp_filesystem;
        return $wp_filesystem->chmod($file, $mode);
    }
}
