<?php

/**
 * Finalization boundary tests for split archives.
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

final class FrameWriterFinalizationTest extends TestCase
{
    public function testFinalizationDoesNotRotateAfterFooterOrTail(): void
    {
        $base = $GLOBALS['MUDRAVA_TEST_TMP'] . '/final-rotation-' . uniqid();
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
        $writer = new FrameWriter($stream, $header, new DeflateCodec(), null, 1, $base);
        try {
            $writer->writeJson(FrameType::SITE_METADATA, ['site' => 'boundary']);
            $writer->finalize();
            $writer->closeOwnedStreams();
            fclose($stream);

            $inspect = SplitSetSource::inspect($base);
            self::assertGreaterThan(1, $inspect['found']);
            $last = (string) end($inspect['parts']);
            self::assertStringEndsWith(Header::MAGIC_TAIL, (string) file_get_contents($last));

            $source = new SplitSetSource($base);
            $reader = new FrameReader(
                $source->stream(),
                new DeflateCodec(),
                null,
                $source->nextPartProvider()
            );
            $footer = null;
            while (($frame = $reader->next()) !== null) {
                if ($frame->type === FrameType::FOOTER) {
                    $footer = $frame->json();
                }
            }
            $source->close();
            self::assertIsArray($footer);
            self::assertSame($inspect['found'], $footer['parts_expected']);
            SplitSetSource::assertSetReadable($base, $inspect['found']);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            $writer->closeOwnedStreams();
            foreach ((array) glob($base . '.part*') as $part) {
                @unlink($part);
            }
            @unlink($base);
        }
    }
}
