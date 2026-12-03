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
        $perm = defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : 0644;
        if (ccpuz_fs_init()) {
            global $wp_filesystem;
            $result = $wp_filesystem->put_contents($file, $contents, $perm);
            if ($result !== false) {
                return $result;
            }
        } else {
            error_log('CCPUZ: WP_Filesystem not available for write: ' . $file);
        }

        $result = file_put_contents($file, $contents, LOCK_EX);
        if ($result !== false) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Apply the requested permissions to the local fallback write when WP_Filesystem cannot write the file.
            @chmod($file, $perm);
        }
        return $result;
    }
}

if (!function_exists('ccpuz_get_contents')) {
    function ccpuz_get_contents($file)
    {
        if (!file_exists($file)) {
            return false;
        }
        if (ccpuz_fs_init()) {
            global $wp_filesystem;
            $result = $wp_filesystem->get_contents($file);
            if ($result !== false) {
                return $result;
            }
        }
        return @file_get_contents($file);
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

if (!function_exists('ccpuz_resolve_url')) {
    function ccpuz_resolve_url($url, $base_url)
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        $parsed_url = wp_parse_url($url);
        if (isset($parsed_url['scheme'])) {
            return $url;
        }

        $base_parts = wp_parse_url($base_url);
        if (empty($base_parts['scheme']) || empty($base_parts['host'])) {
            return $url;
        }

        if (strpos($url, '//') === 0) {
            return $base_parts['scheme'] . ':' . $url;
        }

        $base = $base_parts['scheme'] . '://' . $base_parts['host'];
        if (!empty($base_parts['port'])) {
            $base .= ':' . $base_parts['port'];
        }

        if (strpos($url, '/') === 0) {
            return $base . $url;
        }

        $base_path = isset($base_parts['path']) ? $base_parts['path'] : '/';
        if (substr($base_path, -1) === '/' || pathinfo($base_path, PATHINFO_EXTENSION) === '') {
            $base_dir = trailingslashit($base_path);
        } else {
            $base_dir = preg_replace('#/[^/]*$#', '/', $base_path);
        }

        return $base . $base_dir . $url;
    }
}

if (!function_exists('ccpuz_is_supported_crossword_url')) {
    function ccpuz_is_supported_crossword_url($url)
    {
        $host = wp_parse_url($url, PHP_URL_HOST);

        if (empty($host)) {
            return false;
        }

        return (bool) preg_match(
            '#(^|\.)(crossword|crossword\-puzzle|crosswordpuzzle|crucigrama|cruciverb|karebulmaca|kruiswoordraadsel|motscroise|palavrascruzadas|pussel)\.info$#',
            strtolower($host)
        );
    }
}

if (!function_exists('ccpuz_fetch_remote_body')) {
    function ccpuz_fetch_remote_body($url)
    {
        $response = wp_safe_remote_get($url);

        if (is_wp_error($response)) {
            if (defined('CCPUZ_DEBUG')) {
                ccpuz_log('ccpuz_fetch_remote_body ERROR: ' . $response->get_error_message() . "\n" . $url);
            }
            return '';
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code < 200 || $response_code >= 300) {
            if (defined('CCPUZ_DEBUG')) {
                ccpuz_log('ccpuz_fetch_remote_body ERROR: HTTP ' . $response_code . "\n" . $url);
            }
            return '';
        }

        return wp_remote_retrieve_body($response);
    }
}
