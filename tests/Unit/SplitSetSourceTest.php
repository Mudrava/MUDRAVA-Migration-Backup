<?php

/**
 * Split set stream lifecycle and inspection tests.
 *
 * This file is part of MUDRAVA Migration & Backup.
 * Copyright (C) 2026 MUDRAVA.
 * Licensed under GPL-2.0-or-later. See LICENSE in the plugin root.
 */

declare(strict_types=1);

namespace Mudrava\Migration\Tests\Unit;

use Mudrava\Migration\Archive\FrameReader;
use Mudrava\Migration\Archive\FrameType;
use Mudrava\Migration\Archive\FrameWriter;
use Mudrava\Migration\Archive\Header;
use Mudrava\Migration\Compression\DeflateCodec;
use Mudrava\Migration\Storage\SplitSetSource;
use PHPUnit\Framework\TestCase;

final class SplitSetSourceTest extends TestCase
{
    public function testReaderClosesReplacedPartStreams(): void
    {
        $base = $this->makeSplitArchive();
        $source = new SplitSetSource($base);
        $first = $source->stream();
        $reader = new FrameReader(
            $first,
            new DeflateCodec(),
            null,
            $source->nextPartProvider()
        );
        try {
            while ($reader->next() !== null) {
                // Drain through every physical part.
            }
            self::assertGreaterThan(1, $reader->position()['part']);
            self::assertFalse(is_resource($first), 'the previous part stream must be closed');
        } finally {
            $source->close();
            $this->removeArchive($base);
        }
    }

    public function testPrefixScanClosesReplacedPartStreams(): void
    {
        $base = $this->makeSplitArchive();
        $first = fopen($base, 'rb');
        self::assertIsResource($first);
        $part = 1;
        $opened = [];
        $provider = static function () use (&$part, $base, &$opened) {
            $part++;
            $path = sprintf('%s.part%04d', $base, $part);
            $handle = is_file($path) ? fopen($path, 'rb') : null;
            if (is_resource($handle)) {
                $opened[] = $handle;
            }
            return $handle;
        };
        try {
            $scan = FrameReader::scanPrefix($first, $provider);
            self::assertGreaterThan(1, $scan['part']);
            self::assertTrue(is_resource($first), 'the caller owned initial stream must remain open');
            foreach ($opened as $handle) {
                self::assertFalse(is_resource($handle), 'every provider stream must be closed');
            }
        } finally {
            if (is_resource($first)) {
                fclose($first);
            }
            $this->removeArchive($base);
        }
    }

    public function testInspectFindsHolesBeyondOldScanWindow(): void
    {
        $base = $GLOBALS['MUDRAVA_TEST_TMP'] . '/inspect-gap-' . uniqid();
        file_put_contents($base, 'base');
        file_put_contents($base . '.part0100', 'last');
        try {
            $inspect = SplitSetSource::inspect($base);
            self::assertSame(1, $inspect['found']);
            self::assertContains(65, $inspect['missing']);
            self::assertContains(99, $inspect['missing']);
        } finally {
            $this->removeArchive($base);
        }
    }

    public function testInspectRejectsSymlinkPartAndReportsHole(): void
    {
        $base = $GLOBALS['MUDRAVA_TEST_TMP'] . '/inspect-link-' . uniqid();
        $outside = $base . '.outside';
        file_put_contents($base, 'base');
        file_put_contents($outside, 'outside');
        file_put_contents($base . '.part0003', 'third');
        symlink($outside, $base . '.part0002');
        try {
            $inspect = SplitSetSource::inspect($base);
            self::assertSame(1, $inspect['found']);
            self::assertSame([2], $inspect['missing']);
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('MUDRAVA_PART_MISSING');
            SplitSetSource::assertSetReadable($base);
        } finally {
            @unlink($outside);
            $this->removeArchive($base);
        }
    }

    public function testInspectRejectsDuplicateSlotNames(): void
    {
        $base = $GLOBALS['MUDRAVA_TEST_TMP'] . '/inspect-duplicate-' . uniqid();
        file_put_contents($base, 'base');
        file_put_contents($base . '.part0002', 'two');
        file_put_contents($base . '.part00002', 'duplicate');
        file_put_contents($base . '.part0003', 'three');
        try {
            $inspect = SplitSetSource::inspect($base);
            self::assertSame(1, $inspect['found']);
            self::assertContains(2, $inspect['missing']);
        } finally {
            $this->removeArchive($base);
        }
    }

    public function testInspectRejectsSymlinkBase(): void
    {
        $base = $GLOBALS['MUDRAVA_TEST_TMP'] . '/inspect-base-' . uniqid();
        $outside = $base . '.outside';
        file_put_contents($outside, 'outside');
        symlink($outside, $base);
        try {
            self::assertSame(
                ['parts' => [], 'missing' => [], 'found' => 0],
                SplitSetSource::inspect($base)
            );
        } finally {
            @unlink($base);
            @unlink($outside);
        }
    }

    public function testPrefixScanClosesProviderStreamOnInvalidContinuation(): void
    {
        $header = new Header(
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
        $first = fopen('php://memory', 'w+b');
        fwrite($first, $header->encode());
        rewind($first);
        $providerStream = fopen('php://memory', 'w+b');
        fwrite($providerStream, 'bad continuation');
        rewind($providerStream);
        $provider = static function () use ($providerStream) {
            return $providerStream;
        };
        try {
            $scan = FrameReader::scanPrefix($first, $provider);
            self::assertSame(1, $scan['part']);
            self::assertFalse(is_resource($providerStream));
            self::assertTrue(is_resource($first));
        } finally {
            if (is_resource($providerStream)) {
                fclose($providerStream);
            }
            if (is_resource($first)) {
                fclose($first);
            }
        }
    }

    private function makeSplitArchive(): string
    {
        $base = $GLOBALS['MUDRAVA_TEST_TMP'] . '/stream-lifecycle-' . uniqid();
        $header = new Header(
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
        $stream = fopen($base, 'wb');
        self::assertIsResource($stream);
        $writer = new FrameWriter($stream, $header, new DeflateCodec(), null, 128, $base);
        $writer->writeJson(FrameType::SITE_METADATA, ['site' => 'streams']);
        for ($i = 0; $i < 5; $i++) {
            $writer->writeFrame(FrameType::FILE_DATA, random_bytes(300));
        }
        $writer->finalize();
        $writer->closeOwnedStreams();
        fclose($stream);
        return $base;
    }

    private function removeArchive(string $base): void
    {
        foreach ((array) glob($base . '.part*') as $part) {
            @unlink($part);
        }
        @unlink($base);
    }
}
