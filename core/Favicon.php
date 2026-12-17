<?php

/**
 * Chooses the favicon printed on public pages and in the admin area.
 * Mode "none" prints no icon link. That is the default for new and upgraded installs.
 */
class Favicon
{
    const MAX_LENGTH = 2000;

    public static function modes()
    {
        return ['none', 'logo', 'custom'];
    }

    public static function rejectionMessage($mode, $url)
    {
        $mode = trim((string)$mode);
        if (!in_array($mode, self::modes(), true)) {
            return 'Choose a favicon option.';
        }

        $url = trim((string)$url);
        if ($url === '') {
            if ($mode === 'custom') {
                return 'Enter a favicon URL, or choose None or Use the site logo.';
            }
            return '';
        }

        return self::urlRejection($url);
    }

    public static function invalidField($mode, $url)
    {
        $mode = trim((string)$mode);
        if (!in_array($mode, self::modes(), true)) {
            return 'favicon_mode';
        }
        return 'favicon_url';
    }

    /**
     * Href to print, or an empty string when no favicon should be emitted.
     * The site logo is stored HTML-escaped, so it is decoded before it is checked.
     */
    public static function href($mode, $url, $logo)
    {
        $mode = trim((string)$mode);
        if ($mode === 'logo') {
            $candidate = html_entity_decode(trim((string)$logo), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } elseif ($mode === 'custom') {
            $candidate = trim((string)$url);
        } else {
            return '';
        }

        if ($candidate === '' || self::urlRejection($candidate) !== '') {
            return '';
        }

        return $candidate;
    }

    public static function linkTag($mode, $url, $logo)
    {
        $href = self::href($mode, $url, $logo);
        if ($href === '') {
            return '';
        }

        $tag = '<link rel="icon" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"';
        $type = self::mimeType($href);
        if ($type !== '') {
            $tag .= ' type="' . $type . '"';
        }
        return $tag . '>';
    }

    public static function length($url)
    {
        $url = (string)$url;
        if (function_exists('mb_strlen')) {
            return mb_strlen($url, 'UTF-8');
        }
        return strlen($url);
    }

    private static function urlRejection($url)
    {
        if (self::length($url) > self::MAX_LENGTH) {
            return 'Favicon URL must be 2,000 characters or fewer.';
        }
        if (!self::isAllowed($url)) {
            return 'Favicon URL must be an http or https address, or a path that starts with /, with no spaces or quotes.';
        }
        return '';
    }

    private static function isAllowed($url)
    {
        if (preg_match('/[\s\'"<>\\\\]/', $url) === 1 || strpos($url, "\0") !== false) {
            return false;
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }
        if (preg_match('/\A[A-Za-z0-9:\/?&=+;,@._%|~!$*()-]+\z/', $url) !== 1) {
            return false;
        }
        if (preg_match('/%(?:00|0[ad]|09|5c|2e%2e)/i', $url) === 1) {
            return false;
        }

        if (isset($url[0]) && $url[0] === '/') {
            return self::isAllowedPath($url);
        }

        return self::isAllowedAbsolute($url);
    }

    private static function isAllowedPath($url)
    {
        if (strpos($url, '//') === 0) {
            return false;
        }

        $path = $url;
        $queryPos = strpos($url, '?');
        if ($queryPos !== false) {
            $path = substr($url, 0, $queryPos);
            $query = substr($url, $queryPos + 1);
            if ($query === '') {
                return false;
            }
        }

        if ($path === '' || $path === '/') {
            return false;
        }
        if (strpos($path, '..') !== false || strpos($path, ':') !== false) {
            return false;
        }

        return true;
    }

    private static function isAllowedAbsolute($url)
    {
        if (preg_match('/\Ahttps?:\/\//i', $url) !== 1) {
            return false;
        }

        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        $scheme = strtolower((string)$parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return false;
        }

        $host = strtolower((string)$parts['host']);
        if ($host === '' || strpos($host, '..') !== false) {
            return false;
        }
        if (preg_match('/\A[a-z0-9.-]+\z/', $host) !== 1 && filter_var($host, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if (isset($parts['port'])) {
            $port = (int)$parts['port'];
            if ($port < 1 || $port > 65535) {
                return false;
            }
        }

        $path = (string)($parts['path'] ?? '');
        if (strpos($path, '..') !== false) {
            return false;
        }

        return true;
    }

    private static function mimeType($url)
    {
        $path = $url;
        $queryPos = strpos($url, '?');
        if ($queryPos !== false) {
            $path = substr($url, 0, $queryPos);
        }
        $parts = parse_url($path);
        if (is_array($parts) && isset($parts['path'])) {
            $path = (string)$parts['path'];
        }

        $ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
        $types = [
            'ico' => 'image/x-icon',
            'png' => 'image/png',
            'svg' => 'image/svg+xml',
            'gif' => 'image/gif',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp'
        ];

        return $types[$ext] ?? '';
    }
}
