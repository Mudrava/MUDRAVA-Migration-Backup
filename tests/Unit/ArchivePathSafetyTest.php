<?php

/**
 * Archive path safety regression tests.
 *
 * This file is part of MUDRAVA Migration & Backup.
 * Copyright (C) 2026 MUDRAVA.
 * Licensed under GPL-2.0-or-later. See LICENSE in the plugin root.
 */

declare(strict_types=1);

namespace Mudrava\Migration\Tests\Unit;

use Mudrava\Migration\Archive\FrameWriter;
use Mudrava\Migration\Archive\Header;
use Mudrava\Migration\Compression\DeflateCodec;
use Mudrava\Migration\Http\ChunkUpload;
use Mudrava\Migration\Migration\ExportTick;
use Mudrava\Migration\Support\Paths;
use Mudrava\Migration\Tests\Support\ArrayDatabaseSource;
use Mudrava\Migration\Tests\Support\ArrayFileInventory;
use PHPUnit\Framework\TestCase;

final class ArchivePathSafetyTest extends TestCase
{
    public function testFreshExportRejectsSymlinkWithoutTruncatingTarget(): void
    {
        $dir = $this->makeDirectory();
        $outside = $dir . '/outside.txt';
        $base = $dir . '/archive.mudrava';
        file_put_contents($outside, 'keep');
        symlink($outside, $base);
        $header = $this->header();
        $error = null;
        $after = null;
        try {
            ExportTick::run(
                $base,
                null,
                static function (array $tables = []) {
                    return new ArrayDatabaseSource([]);
                },
                static function (array $dirs = []) {
                    return new ArrayFileInventory([]);
                },
                ['site' => 'path-safety'],
                $header,
                static function (Header $header) {
                    return null;
                },
                null,
                microtime(true) + 1
            );
        } catch (\RuntimeException $caught) {
            $error = $caught;
        } finally {
            $after = file_get_contents($outside);
            @unlink($base);
            @unlink($outside);
            $this->removeDirectory($dir);
        }
        $this->assertInstanceOf(\RuntimeException::class, $error, 'fresh export accepted a symlink archive path');
        $this->assertStringContainsString('MUDRAVA_', $error->getMessage());
        $this->assertSame('keep', $after);
    }

    public function testSplitRotationRejectsSymlinkWithoutTruncatingTarget(): void
    {
        $dir = $this->makeDirectory();
        $outside = $dir . '/outside.txt';
        $base = $dir . '/archive.mudrava';
        $part = $base . '.part0002';
        file_put_contents($outside, 'keep');
        file_put_contents($base, '');
        symlink($outside, $part);
        $stream = fopen($base, 'wb');
        $writer = new FrameWriter($stream, $this->header(), new DeflateCodec(), null, 1, $base);
        $error = null;
        $after = null;
        try {
            $writer->writeHeader();
        } catch (\RuntimeException $caught) {
            $error = $caught;
        } finally {
            $after = file_get_contents($outside);
            $writer->closeOwnedStreams();
            if (is_resource($stream)) {
                fclose($stream);
            }
            @unlink($base);
            @unlink($part);
            @unlink($outside);
            $this->removeDirectory($dir);
        }
        $this->assertInstanceOf(\RuntimeException::class, $error, 'split rotation accepted a symlink part path');
        $this->assertStringContainsString('MUDRAVA_', $error->getMessage());
        $this->assertSame('keep', $after);
    }

    public function testCompletedUploadRejectsSymlinkPublishedTarget(): void
    {
        $id = 'path-safety-' . bin2hex(random_bytes(6));
        $paths = new Paths();
        $dir = $paths->uploadsDir() . '/' . $id;
        mkdir($dir, 0700, true);
        $outside = $GLOBALS['MUDRAVA_TEST_TMP'] . '/upload-outside-' . uniqid();
        $target = $paths->storageDir() . '/' . $id . '.mudrava';
        file_put_contents($outside, 'keep');
        file_put_contents($dir . '/' . $id . '.lock', '');
        file_put_contents($dir . '/' . $id . '.p0001.final', 'assembled');
        file_put_contents($dir . '/' . $id . '.meta.json', (string) json_encode([
            'parts' => 1,
            'expected' => [1 => 1],
            'received' => [1 => 1],
            'assembling' => true,
            'total_chunks' => 1,
            'current_part' => 1,
            'assembled' => [1 => 1],
            'bytes' => [1 => 9],
            'assembled_total' => 1,
        ]));
        symlink($outside, $target);
        try {
            $result = ChunkUpload::finalize($id);
            $this->assertInstanceOf(\WP_Error::class, $result);
            $this->assertContains($result->get_error_code(), ['MUDRAVA_PATH_UNSAFE', 'MUDRAVA_UPLOAD_STATE_INVALID']);
            $this->assertTrue(is_link($target));
            $this->assertSame('keep', file_get_contents($outside));
        } finally {
            @unlink($target);
            @unlink($outside);
            $this->removeUpload($dir, $id);
        }
    }

    private function header(): Header
    {
        return new Header(
            Header::CONTAINER_FORMAT,
            Header::FLAG_SPLIT_SET,
            random_bytes(16),
            '1.0.0',
            0,
            0,
            0,
            str_repeat("\0", 16),
            str_repeat("\0", 8)
        );
    }

    private function makeDirectory(): string
    {
        $dir = $GLOBALS['MUDRAVA_TEST_TMP'] . '/archive-path-' . uniqid();
        mkdir($dir, 0700, true);
        return $dir;
    }

    private function removeDirectory(string $dir): void
    {
        foreach ((array) glob($dir . '/*') as $path) {
            if (is_file($path) || is_link($path)) {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function removeUpload(string $dir, string $id): void
    {
        foreach ((array) glob($dir . '/*') as $path) {
            if (is_file($path) || is_link($path)) {
                @unlink($path);
            }
        }
        @rmdir($dir);
        @unlink($dir . '.lock');
    }
}
