<?php

/**
 * WP-CLI public command contracts.
 *
 * This file is part of MUDRAVA Migration & Backup.
 * Copyright (C) 2026 MUDRAVA.
 * Licensed under GPL-2.0-or-later. See LICENSE in the plugin root.
 */

declare(strict_types=1);

namespace Mudrava\Migration\Tests\Unit;

use Mudrava\Migration\Archive\FrameType;
use Mudrava\Migration\Archive\FrameWriter;
use Mudrava\Migration\Archive\Header;
use Mudrava\Migration\Cli\Commands;
use Mudrava\Migration\Compression\DeflateCodec;
use Mudrava\Migration\Http\RestoreToken;
use Mudrava\Migration\Migration\JobRunner;
use Mudrava\Migration\Support\Paths;
use PHPUnit\Framework\TestCase;

final class CliCommandsTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['MUDRAVA_STUB_CURRENT_USER_CAN'] = true;
        $GLOBALS['MUDRAVA_STUB_CLI_LOGS'] = [];
        JobRunner::clear();
        RestoreToken::clear();
    }

    protected function tearDown(): void
    {
        JobRunner::clear();
        RestoreToken::clear();
        $GLOBALS['MUDRAVA_STUB_CLI_LOGS'] = [];
        $GLOBALS['MUDRAVA_STUB_CURRENT_USER_CAN'] = false;
    }

    public function testReadOnlyCommandsEmitJsonDocuments(): void
    {
        $commands = new Commands();
        $commands->preflight([], []);
        $commands->inventory([], []);
        $commands->status([], []);
        $commands->maintenance([], []);
        $commands->report([], []);
        $output = implode("\n", $GLOBALS['MUDRAVA_STUB_CLI_LOGS']);
        self::assertStringContainsString('"can_run"', $output);
        self::assertStringContainsString('"tables"', $output);
        self::assertStringContainsString('"state": "idle"', $output);
        self::assertStringContainsString('"apply": false', $output);
        self::assertStringContainsString('"software"', $output);
        self::assertStringContainsString('"archives"', $output);
    }

    public function testExportRunsToCompletionWithEmptySite(): void
    {
        $commands = new Commands();
        $archiveId = '';
        try {
            $commands->export([], []);
            $job = JobRunner::load();
            $archiveId = (string) ($job['archive_id'] ?? '');
            self::assertSame('done', $job['state']);
            $output = implode("\n", $GLOBALS['MUDRAVA_STUB_CLI_LOGS']);
            self::assertStringContainsString('export done:', $output);
            self::assertStringContainsString($archiveId, $output);
        } finally {
            if ($archiveId !== '') {
                $base = (new Paths())->storageDir() . '/' . $archiveId . '.mudrava';
                @unlink($base);
                foreach ((array) glob($base . '.part*') as $part) {
                    @unlink($part);
                }
            }
            JobRunner::clear();
        }
    }

    public function testExportHonorsSplitAndEncryptionOptions(): void
    {
        $commands = new Commands();
        $archiveId = '';
        try {
            $commands->export([], [
                'split-mb' => '1',
                'password' => 'secret',
                'hint' => 'vault',
            ]);
            $job = JobRunner::load();
            $archiveId = (string) ($job['archive_id'] ?? '');
            self::assertSame('done', $job['state']);
            self::assertTrue($job['encrypted']);
            self::assertSame(1048576, $job['split_bytes']);
            $commands->archiveInfo([$archiveId], ['password' => 'secret']);
            $output = implode("\n", $GLOBALS['MUDRAVA_STUB_CLI_LOGS']);
            self::assertStringContainsString('"encrypted": true', $output);
            self::assertStringContainsString('"hint": "vault"', $output);
        } finally {
            if ($archiveId !== '') {
                $base = (new Paths())->storageDir() . '/' . $archiveId . '.mudrava';
                @unlink($base);
                foreach ((array) glob($base . '.part*') as $part) {
                    @unlink($part);
                }
            }
            JobRunner::clear();
        }
    }

    public function testImportRunsToCompletionWithEmptyArchive(): void
    {
        $id = 'cli-import-' . bin2hex(random_bytes(4));
        $path = $this->createArchive($id);
        try {
            $commands = new Commands();
            $commands->import([$id], ['proceed-unsafe' => true]);
            $job = JobRunner::load();
            self::assertSame('done', $job['state']);
            $output = implode("\n", $GLOBALS['MUDRAVA_STUB_CLI_LOGS']);
            self::assertStringContainsString('import done:', $output);
            self::assertStringContainsString($id, $output);
        } finally {
            JobRunner::clear();
            RestoreToken::clear();
            @unlink($path);
        }
    }

    public function testArchiveCommandsUseRealArchive(): void
    {
        $id = 'cli-archive-' . bin2hex(random_bytes(4));
        $path = $this->createArchive($id);
        try {
            $commands = new Commands();
            $commands->archives([], []);
            $commands->archiveInfo([$id], []);
            $output = implode("\n", $GLOBALS['MUDRAVA_STUB_CLI_LOGS']);
            self::assertStringContainsString($id, $output);
            self::assertStringContainsString('https://source.test', $output);
            self::assertStringContainsString('"parts": 1', $output);
        } finally {
            @unlink($path);
        }
    }

    public function testMaintenanceApplyReturnsFreshReport(): void
    {
        $commands = new Commands();
        $commands->maintenance([], ['apply' => true, 'items' => 'revisions']);
        $output = implode("\n", $GLOBALS['MUDRAVA_STUB_CLI_LOGS']);
        self::assertStringContainsString('"apply": true', $output);
        self::assertStringContainsString('"revisions": 0', $output);
        self::assertStringContainsString('"report"', $output);
    }

    public function testCommandsRequireCapability(): void
    {
        $GLOBALS['MUDRAVA_STUB_CURRENT_USER_CAN'] = false;
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('MUDRAVA_PERMISSION_DENIED');
        (new Commands())->preflight([], []);
    }

    public function testResumeWithoutJobFailsCleanly(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('MUDRAVA_JOB_NOT_FOUND');
        (new Commands())->resume([], []);
    }

    private function createArchive(string $id): string
    {
        $path = (new Paths())->ensureStorage() . '/' . $id . '.mudrava';
        $stream = fopen($path, 'wb');
        self::assertIsResource($stream);
        $header = new Header(
            Header::CONTAINER_FORMAT,
            0,
            random_bytes(16),
            'test',
            0,
            0,
            0,
            str_repeat("\0", 16),
            str_repeat("\0", 8)
        );
        $writer = new FrameWriter($stream, $header, new DeflateCodec(), null);
        $writer->writeJson(FrameType::SITE_METADATA, ['site_url' => 'https://source.test']);
        $writer->finalize(['file_count' => 0, 'row_count' => 0]);
        fclose($stream);
        return $path;
    }
}
