<?php

/**
 * Upload scale and bounded assembly contracts.
 *
 * This file is part of MUDRAVA Migration & Backup.
 * Copyright (C) 2026 MUDRAVA.
 * Licensed under GPL-2.0-or-later. See LICENSE in the plugin root.
 */

declare(strict_types=1);

namespace Mudrava\Migration\Tests\Unit;

use Mudrava\Migration\Http\ChunkUpload;
use Mudrava\Migration\Support\Paths;
use PHPUnit\Framework\TestCase;

final class ChunkUploadScaleTest extends TestCase
{
    public function testLargeDeclaredChunkCountDoesNotRequireLargeAllocation(): void
    {
        $id = 'scale-large-' . bin2hex(random_bytes(5));
        try {
            $result = $this->put($id, 1, 1, 0, 65537, 'A');
            self::assertIsArray($result);
            self::assertSame(1, $result['received']);
            self::assertSame(65537, $result['total']);
            $status = ChunkUpload::status($id);
            self::assertIsArray($status);
            self::assertSame(65537, $status['expected'][1]);
        } finally {
            $this->removeUpload($id);
        }
    }

    public function testFinalizeCanAssembleBoundedBatch(): void
    {
        $id = 'scale-batch-' . bin2hex(random_bytes(5));
        try {
            self::assertIsArray($this->put($id, 1, 2, 0, 2, 'A'));
            self::assertIsArray($this->put($id, 1, 2, 1, 2, 'B'));
            self::assertIsArray($this->put($id, 2, 2, 0, 1, 'C'));

            $first = ChunkUpload::finalize($id, 2);
            self::assertIsArray($first);
            self::assertSame(2, $first['assembled']);
            self::assertFalse($first['done']);

            $second = ChunkUpload::finalize($id, 2);
            self::assertIsArray($second);
            self::assertSame(3, $second['assembled']);
            self::assertFalse($second['done']);

            $third = ChunkUpload::finalize($id, 2);
            self::assertIsArray($third);
            self::assertTrue($third['done']);
            $base = (new Paths())->storageDir() . '/' . $id . '.mudrava';
            self::assertSame('AB', file_get_contents($base));
            self::assertSame('C', file_get_contents($base . '.part0002'));
        } finally {
            $this->removeUpload($id);
        }
    }

    public function testCompletedUploadRejectsSymlinkAfterPublication(): void
    {
        $id = 'scale-published-link-' . bin2hex(random_bytes(5));
        $outside = $GLOBALS['MUDRAVA_TEST_TMP'] . '/published-outside-' . uniqid();
        file_put_contents($outside, 'keep');
        try {
            self::assertIsArray($this->put($id, 1, 1, 0, 1, 'A'));
            self::assertIsArray(ChunkUpload::finalize($id));
            self::assertIsArray(ChunkUpload::finalize($id));
            $base = (new Paths())->storageDir() . '/' . $id . '.mudrava';
            unlink($base);
            symlink($outside, $base);

            $retry = $this->put($id, 1, 1, 0, 1, 'B');
            self::assertInstanceOf(\WP_Error::class, $retry);
            self::assertSame('MUDRAVA_UPLOAD_CHUNK_MISSING', $retry->get_error_code());
            $final = ChunkUpload::finalize($id);
            self::assertInstanceOf(\WP_Error::class, $final);
            self::assertSame('MUDRAVA_UPLOAD_CHUNK_MISSING', $final->get_error_code());
            $status = ChunkUpload::status($id);
            self::assertInstanceOf(\WP_Error::class, $status);
            self::assertSame('MUDRAVA_UPLOAD_CHUNK_MISSING', $status->get_error_code());
            self::assertSame('keep', file_get_contents($outside));
        } finally {
            @unlink($outside);
            $this->removeUpload($id);
        }
    }

    public function testChunkCountAboveSupportedRangeIsRejected(): void
    {
        $id = 'scale-range-' . bin2hex(random_bytes(5));
        try {
            $result = $this->put($id, 1, 1, 0, 2147483648, 'A');
            self::assertInstanceOf(\WP_Error::class, $result);
            self::assertSame('MUDRAVA_UPLOAD_CHUNK_RANGE', $result->get_error_code());
        } finally {
            $this->removeUpload($id);
        }
    }

    private function put(string $id, int $part, int $parts, int $index, int $total, string $body)
    {
        $source = tempnam(sys_get_temp_dir(), 'mudrava-scale-');
        self::assertIsString($source);
        file_put_contents($source, $body);
        try {
            return ChunkUpload::put($id, $part, $parts, $index, $total, $source);
        } finally {
            @unlink($source);
        }
    }

    private function removeUpload(string $id): void
    {
        $paths = new Paths();
        $dir = $paths->uploadsDir() . '/' . $id;
        foreach ((array) glob($dir . '/*') as $path) {
            if (is_file($path) || is_link($path)) {
                @unlink($path);
            }
        }
        @rmdir($dir);
        $base = $paths->storageDir() . '/' . $id . '.mudrava';
        @unlink($base);
        @unlink($base . '.part0002');
    }
}
