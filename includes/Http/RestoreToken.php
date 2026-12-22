<?php

/**
 * Restore-scoped bearer token.
 *
 * A browser-driven restore rewrites the database table by table. As soon as
 * wp_usermeta is restored, the operator's session tokens are replaced by the
 * source site's, so the cookie (and its nonce) stop validating mid-job and
 * every later tick would fail with rest_cookie_invalid_nonce.
 *
 * The fix is an authentication channel that does NOT live in the database:
 * a 256-bit random token issued at restore start, sent as a request header,
 * and verified against an HMAC stored in a 0600 file inside the protected
 * storage directory (which is excluded from every archive). Because it is a
 * header rather than a cookie, it is inherently CSRF-safe; because it is
 * random and short-lived, it is safe to hold in the browser for one job.
 *
 * This file is part of MUDRAVA Migration & Backup.
 * Copyright (C) 2026 MUDRAVA.
 * Licensed under GPL-2.0-or-later. See LICENSE in the plugin root.
 */

declare(strict_types=1);

namespace Mudrava\Migration\Http;

use Mudrava\Migration\Support\Paths;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Protected binary archives require seekable native streams and atomic file operations.

final class RestoreToken
{
    /** Header carrying the token. Sent only while an import job is running. */
    public const HEADER = 'X-Mudrava-Restore';

    /** Token lifetime, seconds. Comfortably covers a large restore, bounded
     *  so an abandoned job cannot leave a live credential forever. */
    private const TTL = 21600; // 6 hours

    /** Domain separator for the HMAC so this digest cannot be reused elsewhere. */
    private const HMAC_KEY = 'mudrava-restore-token-v1';

    public static function path(): string
    {
        return (new Paths())->storageDir() . '/restore-token.bin';
    }

    /**
     * Issue a fresh token bound to a user id and optionally to an import job.
     * Returns the hex secret handed to the browser; only its HMAC and scope
     * metadata are written to disk.
     */
    public static function issue(int $userId, string $archiveId = '', string $kind = ''): string
    {
        if (($archiveId === '') !== ($kind === '')) {
            throw new \InvalidArgumentException('archive id and job kind must be provided together');
        }
        if ($kind !== '' && !in_array($kind, ['import', 'export'], true)) {
            throw new \InvalidArgumentException('invalid job kind');
        }
        if ($archiveId !== '' && preg_match('/^[a-z0-9_-]+$/D', $archiveId) !== 1) {
            throw new \InvalidArgumentException('invalid archive id');
        }
        // Guarantee the protected storage exists before writing the token.
        (new Paths())->ensureStorage();
        $raw = random_bytes(32);
        $body = $userId . "\n" . time() . "\n" . hash_hmac('sha256', $raw, self::hmacKey());
        if ($archiveId !== '') {
            $body .= "\n" . $kind . "\n" . $archiveId;
        }
        $path = self::path();
        $temporary = @tempnam(dirname($path), '.restore-token-');
        if ($temporary === false) {
            throw new \RuntimeException('MUDRAVA_PERMISSION_DENIED: cannot write restore token');
        }
        try {
            if (
                @file_put_contents($temporary, $body, LOCK_EX) !== strlen($body)
                || !@chmod($temporary, 0600)
                || !@rename($temporary, $path)
            ) {
                throw new \RuntimeException('MUDRAVA_PERMISSION_DENIED: cannot write restore token');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
        return bin2hex($raw);
    }

    /**
     * Verify a presented token. Returns the bound user id, or null when the
     * token is absent, malformed, expired, or does not match.
     */
    public static function verify(?string $rawHex, string $archiveId = '', string $kind = ''): ?int
    {
        if ($rawHex === null || $rawHex === '' || strlen($rawHex) !== 64) {
            return null;
        }
        $raw = @hex2bin($rawHex);
        if ($raw === false || strlen($raw) !== 32) {
            return null;
        }
        $path = self::path();
        if (!is_file($path)) {
            return null;
        }
        $body = @file_get_contents($path);
        if (!is_string($body)) {
            return null;
        }
        $parts = explode("\n", $body);
        $storedKind = '';
        $storedArchive = '';
        if (count($parts) === 3) {
            [$userId, $createdAt, $stored] = $parts;
        } elseif (count($parts) === 5) {
            [$userId, $createdAt, $stored, $storedKind, $storedArchive] = $parts;
        } else {
            return null;
        }
        if (!ctype_digit($userId) || !ctype_digit($createdAt)) {
            return null;
        }
        if ($storedKind !== '' && !in_array($storedKind, ['import', 'export'], true)) {
            return null;
        }
        if ($storedArchive !== '' && preg_match('/^[a-z0-9_-]+$/D', $storedArchive) !== 1) {
            return null;
        }
        $now = time();
        if ((int) $createdAt > $now + 60 || $now - (int) $createdAt > self::TTL) {
            return null;
        }
        if ($archiveId !== '' || $kind !== '') {
            if ($storedKind === '' && $storedArchive === '') {
                if ($kind !== 'import' || $archiveId === '') {
                    return null;
                }
            } elseif (!hash_equals($storedKind, $kind) || !hash_equals($storedArchive, $archiveId)) {
                return null;
            }
        }
        $candidate = hash_hmac('sha256', $raw, self::hmacKey());
        $valid = hash_equals($stored, $candidate);
        if (!$valid && function_exists('wp_salt')) {
            $legacy = hash_hmac('sha256', $raw, self::HMAC_KEY);
            $valid = hash_equals($stored, $legacy);
        }
        if (!$valid) {
            return null;
        }
        return (int) $userId;
    }

    private static function hmacKey(): string
    {
        if (function_exists('wp_salt')) {
            $key = wp_salt('auth');
            if (is_string($key) && $key !== '') {
                return $key;
            }
        }
        return self::HMAC_KEY;
    }

    /** Read the token from the current request header, if present. */
    public static function fromRequest(): ?string
    {
        if (!isset($_SERVER['HTTP_X_MUDRAVA_RESTORE'])) {
            return null;
        }
        // sanitize_text_field is a no-op on a hex token; verify() still
        // enforces the exact 64-hex shape and the HMAC match.
        $value = sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_X_MUDRAVA_RESTORE']));
        return $value !== '' ? $value : null;
    }

    /**
     * determine_current_user filter (priority 25, after the cookie and
     * application-password handlers). When a valid restore token is present
     * and no cookie authenticated the request, resolve the bound user. This
     * keeps the operator logged in across the restore even after wp_usermeta
     * (and therefore their session tokens) has been replaced, which in turn
     * makes rest_cookie_check_errors skip its nonce check instead of failing
     * with rest_cookie_invalid_nonce. Requests without the header are
     * returned untouched, so normal traffic is unaffected.
     *
     * @param int|false $user already-determined user, or false
     * @return int|false
     */
    public static function authenticate($user)
    {
        if ($user) {
            return $user;
        }
        // determine_current_user runs for every WordPress request. A bearer
        // credential for one restore must never authenticate core REST routes
        // (or another MUDRAVA operation) as a site administrator.
        if (!self::isTickRequest()) {
            return $user;
        }
        $job = \Mudrava\Migration\Migration\JobRunner::load();
        if (is_array($job)) {
            $archiveId = (string) ($job['archive_id'] ?? '');
            if (
                ($job['kind'] ?? '') === 'import'
                && ($job['state'] ?? '') === 'rolling_back'
                && !empty($job['failed_archive_id'])
            ) {
                $archiveId = (string) $job['failed_archive_id'];
            }
            $uid = self::verify(
                self::fromRequest(),
                $archiveId,
                (string) ($job['kind'] ?? '')
            );
        } else {
            $uid = self::verify(self::fromRequest());
        }
        if ($uid === null || (function_exists('get_userdata') && !get_userdata($uid))) {
            return $user;
        }
        return $uid;
    }

    private static function isTickRequest(): bool
    {
        if (!defined('REST_REQUEST') || !REST_REQUEST) {
            return false;
        }
        $method = isset($_SERVER['REQUEST_METHOD'])
            ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_METHOD']))
            : '';
        if ($method !== 'POST') {
            return false;
        }
        $uri = isset($_SERVER['REQUEST_URI'])
            ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI']))
            : '';
        $query = wp_parse_url($uri, PHP_URL_QUERY);
        if (is_string($query)) {
            parse_str($query, $params);
            if (isset($params['rest_route']) && is_string($params['rest_route'])) {
                return rtrim($params['rest_route'], '/') === '/mudrava/v1/job/tick';
            }
        }
        $path = wp_parse_url($uri, PHP_URL_PATH);
        if (!is_string($path)) {
            return false;
        }
        $prefix = function_exists('rest_get_url_prefix') ? rest_get_url_prefix() : 'wp-json';
        return (bool) preg_match(
            '#/' . preg_quote(trim($prefix, '/'), '#') . '/mudrava/v1/job/tick/?$#',
            $path
        );
    }

    /** Invalidate any issued token (job finished, failed, or cancelled). */
    public static function clear(): void
    {
        $path = self::path();
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
