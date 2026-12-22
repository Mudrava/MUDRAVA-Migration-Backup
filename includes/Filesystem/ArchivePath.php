<?php

/**
 * Safe archive file opening. Archive paths must never follow a symlink or
 * truncate a replaced inode. All paths are local to protected storage.
 *
 * This file is part of MUDRAVA Migration & Backup.
 * Copyright (C) 2026 MUDRAVA.
 * Licensed under GPL-2.0-or-later. See LICENSE in the plugin root.
 */

declare(strict_types=1);

namespace Mudrava\Migration\Filesystem;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Binary archives require native stream identity checks.

final class ArchivePath
{
    /**
     * Reject a path that is not a regular file. Hardlinks remain readable for
     * compatibility, but symlinks are never followed.
     */
    public static function assertReadable(string $path): void
    {
        $stat = @lstat($path);
        if (
            $stat === false || is_link($path) || !is_readable($path)
            || ((int) $stat['mode'] & 0170000) !== 0100000
        ) {
            throw new \RuntimeException('MUDRAVA_PATH_UNSAFE: archive path is not a regular file');
        }
    }

    /** Reject an existing unsafe destination before rename or publication. */
    public static function assertWritable(string $path): void
    {
        $stat = @lstat($path);
        if ($stat === false) {
            if (is_link($path)) {
                throw new \RuntimeException('MUDRAVA_PATH_UNSAFE: archive destination is a symlink');
            }
            return;
        }
        if (is_link($path)) {
            throw new \RuntimeException('MUDRAVA_PATH_UNSAFE: archive destination is a symlink');
        }
        $kind = (int) $stat['mode'] & 0170000;
        if ($kind === 0040000) {
            throw new \RuntimeException('MUDRAVA_PERMISSION_DENIED: cannot open archive destination');
        }
        if ($kind !== 0100000 || (int) $stat['nlink'] !== 1) {
            throw new \RuntimeException('MUDRAVA_PATH_UNSAFE: archive destination is unsafe');
        }
    }

    /** @return resource */
    public static function openReadable(string $path)
    {
        self::assertReadable($path);
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('MUDRAVA_PERMISSION_DENIED: cannot open archive for reading');
        }
        $opened = fstat($handle);
        $named = @lstat($path);
        if (!self::sameIdentity($opened, $named, false)) {
            fclose($handle);
            throw new \RuntimeException('MUDRAVA_PATH_UNSAFE: archive path changed while opening');
        }
        return $handle;
    }

    /**
     * Open a local archive for writing without following a final symlink.
     * The optional truncate happens only after the opened and named inodes
     * have been proven to be the same regular single-link file.
     *
     * @return resource
     */
    public static function openForWrite(string $path, bool $truncate = false, bool $append = false, bool $exclusive = false)
    {
        $parent = dirname($path);
        if (!is_dir($parent)) {
            throw new \RuntimeException('MUDRAVA_PERMISSION_DENIED: cannot open archive: parent is not a directory');
        }
        if (is_link($parent)) {
            throw new \RuntimeException('MUDRAVA_PATH_UNSAFE: archive parent is a symlink');
        }
        if ($exclusive && (file_exists($path) || is_link($path))) {
            throw new \RuntimeException('MUDRAVA_ARCHIVE_CHANGED: archive destination already exists');
        }
        self::assertWritable($path);
        $created = $exclusive && !file_exists($path) && !is_link($path);
        $handle = @fopen($path, $exclusive ? 'x+b' : 'c+b');
        if ($handle === false) {
            throw new \RuntimeException('MUDRAVA_PERMISSION_DENIED: cannot open archive for writing');
        }
        $opened = fstat($handle);
        $named = @lstat($path);
        if (!self::sameIdentity($opened, $named, true)) {
            fclose($handle);
            if ($created) {
                @unlink($path);
            }
            throw new \RuntimeException('MUDRAVA_PATH_UNSAFE: archive destination changed while opening');
        }
        if ($truncate && !ftruncate($handle, 0)) {
            fclose($handle);
            if ($created) {
                @unlink($path);
            }
            throw new \RuntimeException('MUDRAVA_PERMISSION_DENIED: cannot truncate archive');
        }
        if ($append && fseek($handle, 0, SEEK_END) !== 0) {
            fclose($handle);
            if ($created) {
                @unlink($path);
            }
            throw new \RuntimeException('MUDRAVA_PERMISSION_DENIED: cannot seek archive');
        }
        @chmod($path, 0600);
        return $handle;
    }

    /**
     * @param array<array-key,mixed>|false $opened
     * @param array<array-key,mixed>|false $named
     */
    private static function sameIdentity($opened, $named, bool $singleLink): bool
    {
        if (
            $opened === false || $named === false
            || ((int) $opened['mode'] & 0170000) !== 0100000
            || ((int) $named['mode'] & 0170000) !== 0100000
            || (int) $opened['dev'] !== (int) $named['dev']
            || (int) $opened['ino'] !== (int) $named['ino']
            || ($singleLink && (int) $named['nlink'] !== 1)
        ) {
            return false;
        }
        return true;
    }
}
