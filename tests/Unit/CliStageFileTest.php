<?php

/**
 * WP-CLI archive staging safety tests.
 *
 * This file is part of MUDRAVA Migration & Backup.
 * Copyright (C) 2026 MUDRAVA.
 * Licensed under GPL-2.0-or-later. See LICENSE in the plugin root.
 */

declare(strict_types=1);

namespace Mudrava\Migration\Tests\Unit;

use Mudrava\Migration\Cli\Commands;
use Mudrava\Migration\Support\Paths;
use PHPUnit\Framework\TestCase;

final class CliStageFileTest extends TestCase
{
    public function testStageFileCopiesWithoutMovingSourceSet(): void
    {
        $sourceDir = $GLOBALS['MUDRAVA_TEST_TMP'] . '/cli-source-' . uniqid();
        mkdir($sourceDir, 0700, true);
        $source = $sourceDir . '/site.mudrava';
        file_put_contents($source, 'base');
        file_put_contents($source . '.part0002', 'second');
        $commands = new Commands();
        $method = new \ReflectionMethod(Commands::class, 'stageFile');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $destination = (new Paths())->storageDir() . '/site.mudrava';
        try {
            $id = $method->invoke($commands, $source);
            self::assertSame('site', $id);
            self::assertSame('base', file_get_contents($source));
            self::assertSame('second', file_get_contents($source . '.part0002'));
            self::assertSame('base', file_get_contents($destination));
            self::assertSame('second', file_get_contents($destination . '.part0002'));
        } finally {
            @unlink($source);
            @unlink($source . '.part0002');
            @unlink($destination);
            @unlink($destination . '.part0002');
            @rmdir($sourceDir);
        }
    }

    public function testStageFileRejectsGapBeforeCopying(): void
    {
        $sourceDir = $GLOBALS['MUDRAVA_TEST_TMP'] . '/cli-gap-' . uniqid();
        mkdir($sourceDir, 0700, true);
        $source = $sourceDir . '/gap.mudrava';
        file_put_contents($source, 'base');
        file_put_contents($source . '.part0004', 'fourth');
        $commands = new Commands();
        $method = new \ReflectionMethod(Commands::class, 'stageFile');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $destination = (new Paths())->storageDir() . '/gap.mudrava';
        $error = null;
        try {
            $method->invoke($commands, $source);
        } catch (\RuntimeException $caught) {
            $error = $caught;
        } finally {
            self::assertInstanceOf(\RuntimeException::class, $error);
            self::assertStringContainsString('MUDRAVA_SET_INCOMPLETE', $error->getMessage());
            self::assertFileExists($source);
            self::assertFileExists($source . '.part0004');
            self::assertFileDoesNotExist($destination);
            @unlink($source);
            @unlink($source . '.part0004');
            @unlink($destination);
            @rmdir($sourceDir);
        }
    }

    public function testStageFileCleansPartialCopyOnLaterPartFailure(): void
    {
        $sourceDir = $GLOBALS['MUDRAVA_TEST_TMP'] . '/cli-partial-' . uniqid();
        mkdir($sourceDir, 0700, true);
        $source = $sourceDir . '/partial.mudrava';
        file_put_contents($source, 'base');
        file_put_contents($source . '.part0002', 'second');
        file_put_contents($source . '.part0003', 'third');
        $commands = new Commands();
        $method = new \ReflectionMethod(Commands::class, 'stageFile');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $base = (new Paths())->storageDir() . '/partial.mudrava';
        $blocked = $base . '.part0003';
        mkdir($blocked);
        $error = null;
        try {
            $method->invoke($commands, $source);
        } catch (\RuntimeException $caught) {
            $error = $caught;
        } finally {
            self::assertInstanceOf(\RuntimeException::class, $error);
            self::assertFileExists($source);
            self::assertFileExists($source . '.part0002');
            self::assertFileExists($source . '.part0003');
            self::assertFileDoesNotExist($base);
            self::assertFileDoesNotExist($base . '.part0002');
            @unlink($source);
            @unlink($source . '.part0002');
            @unlink($source . '.part0003');
            @unlink($base);
            @unlink($base . '.part0002');
            @rmdir($blocked);
            @rmdir($sourceDir);
        }
    }

    public function testStageFileRejectsSymlinkSource(): void
    {
        $sourceDir = $GLOBALS['MUDRAVA_TEST_TMP'] . '/cli-link-' . uniqid();
        mkdir($sourceDir, 0700, true);
        $outside = $sourceDir . '/outside.txt';
        $source = $sourceDir . '/link.mudrava';
        file_put_contents($outside, 'keep');
        symlink($outside, $source);
        $commands = new Commands();
        $method = new \ReflectionMethod(Commands::class, 'stageFile');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $destination = (new Paths())->storageDir() . '/link.mudrava';
        $error = null;
        try {
            $method->invoke($commands, $source);
        } catch (\RuntimeException $caught) {
            $error = $caught;
        } finally {
            self::assertInstanceOf(\RuntimeException::class, $error);
            self::assertStringContainsString('MUDRAVA_PATH_UNSAFE', $error->getMessage());
            self::assertSame('keep', file_get_contents($outside));
            self::assertFileDoesNotExist($destination);
            @unlink($source);
            @unlink($outside);
            @unlink($destination);
            @rmdir($sourceDir);
        }
    }
}
