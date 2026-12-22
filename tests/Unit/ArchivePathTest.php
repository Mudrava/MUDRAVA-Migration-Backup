<?php

/**
 * ArchivePath primitive contracts.
 *
 * This file is part of MUDRAVA Migration & Backup.
 * Copyright (C) 2026 MUDRAVA.
 * Licensed under GPL-2.0-or-later. See LICENSE in the plugin root.
 */

declare(strict_types=1);

namespace Mudrava\Migration\Tests\Unit;

use Mudrava\Migration\Filesystem\ArchivePath;
use PHPUnit\Framework\TestCase;

final class ArchivePathTest extends TestCase
{
    public function testReadWriteAppendAndExclusiveRoundTrip(): void
    {
        $dir = $this->directory();
        $path = $dir . '/archive.mudrava';
        $exclusive = $dir . '/exclusive.mudrava';
        try {
            $handle = ArchivePath::openForWrite($path, true);
            fwrite($handle, 'abc');
            fclose($handle);
            $handle = ArchivePath::openReadable($path);
            self::assertSame('abc', stream_get_contents($handle));
            fclose($handle);

            $handle = ArchivePath::openForWrite($path, false, true);
            fwrite($handle, '!');
            fclose($handle);
            self::assertSame('abc!', file_get_contents($path));

            $handle = ArchivePath::openForWrite($exclusive, true, false, true);
            fclose($handle);
            self::assertFileExists($exclusive);
            $error = $this->capture(static function () use ($exclusive): void {
                ArchivePath::openForWrite($exclusive, true, false, true);
            });
            self::assertInstanceOf(\RuntimeException::class, $error);
            self::assertStringContainsString('MUDRAVA_ARCHIVE_CHANGED', $error->getMessage());
        } finally {
            @unlink($path);
            @unlink($exclusive);
            @rmdir($dir);
        }
    }

    public function testWriteRejectsSymlinkAndHardlink(): void
    {
        $dir = $this->directory();
        $outside = $dir . '/outside.txt';
        $symlink = $dir . '/symlink.mudrava';
        $hardlink = $dir . '/hardlink.mudrava';
        file_put_contents($outside, 'keep');
        self::assertTrue(symlink($outside, $symlink));
        self::assertTrue(link($outside, $hardlink));
        try {
            $error = $this->capture(static function () use ($symlink): void {
                ArchivePath::openForWrite($symlink, true);
            });
            self::assertInstanceOf(\RuntimeException::class, $error);
            self::assertStringContainsString('MUDRAVA_PATH_UNSAFE', $error->getMessage());
            $error = $this->capture(static function () use ($hardlink): void {
                ArchivePath::openForWrite($hardlink, true);
            });
            self::assertInstanceOf(\RuntimeException::class, $error);
            self::assertStringContainsString('MUDRAVA_PATH_UNSAFE', $error->getMessage());
            self::assertSame('keep', file_get_contents($outside));
        } finally {
            @unlink($symlink);
            @unlink($hardlink);
            @unlink($outside);
            @rmdir($dir);
        }
    }

    public function testReadRejectsDirectoryAndMissingPath(): void
    {
        $dir = $this->directory();
        try {
            $error = $this->capture(static function () use ($dir): void {
                ArchivePath::openReadable($dir);
            });
            self::assertInstanceOf(\RuntimeException::class, $error);
            self::assertStringContainsString('MUDRAVA_PATH_UNSAFE', $error->getMessage());
            $error = $this->capture(static function () use ($dir): void {
                ArchivePath::openReadable($dir . '/missing.mudrava');
            });
            self::assertInstanceOf(\RuntimeException::class, $error);
            self::assertStringContainsString('MUDRAVA_PATH_UNSAFE', $error->getMessage());
        } finally {
            @rmdir($dir);
        }
    }

    public function testMissingParentHasPermissionError(): void
    {
        $dir = $this->directory();
        $error = $this->capture(static function () use ($dir): void {
            ArchivePath::openForWrite($dir . '/missing/archive.mudrava', true);
        });
        self::assertInstanceOf(\RuntimeException::class, $error);
        self::assertStringContainsString('MUDRAVA_PERMISSION_DENIED', $error->getMessage());
        @rmdir($dir);
    }

    private function directory(): string
    {
        $dir = $GLOBALS['MUDRAVA_TEST_TMP'] . '/archive-path-unit-' . uniqid();
        mkdir($dir, 0700, true);
        return $dir;
    }

    private function capture(callable $callback): ?\RuntimeException
    {
        try {
            $callback();
        } catch (\RuntimeException $error) {
            return $error;
        }
        return null;
    }
}
