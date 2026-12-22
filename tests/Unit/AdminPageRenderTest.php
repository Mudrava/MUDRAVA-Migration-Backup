<?php

/**
 * Admin page render contracts.
 *
 * This file is part of MUDRAVA Migration & Backup.
 * Copyright (C) 2026 MUDRAVA.
 * Licensed under GPL-2.0-or-later. See LICENSE in the plugin root.
 */

declare(strict_types=1);

namespace Mudrava\Migration\Tests\Unit;

use Mudrava\Migration\Admin\AdminPage;
use PHPUnit\Framework\TestCase;

final class AdminPageRenderTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['MUDRAVA_STUB_CURRENT_USER_CAN'] = true;
        if (!defined('MUDRAVA_MB_PLUGIN_URL')) {
            define('MUDRAVA_MB_PLUGIN_URL', 'https://example.invalid/wp-content/plugins/mudrava-migration-backup/');
        }
        $_GET = [];
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $GLOBALS['MUDRAVA_STUB_CURRENT_USER_CAN'] = false;
    }

    /** @dataProvider tabProvider */
    public function testRenderProducesCompleteMarkupForEveryTab(string $tab, string $expectedPanel): void
    {
        $_GET['tab'] = $tab;
        $html = $this->render();
        self::assertStringContainsString('MUDRAVA <span>Migration &amp; Backup</span>', $html);
        self::assertStringContainsString('id="' . $expectedPanel . '"', $html);
        self::assertStringContainsString('id="mudrava-start-export"', $html);
        self::assertStringContainsString('id="mudrava-panel-environment"', $html);
        self::assertStringNotContainsString('Scheduled backups', $html);
        self::assertStringNotContainsString('Off-site storage', $html);
        self::assertStringNotContainsString('Backup notifications', $html);
    }

    /** @return array<string,array{string,string}> */
    public static function tabProvider(): array
    {
        return [
            'backup' => ['backup', 'mudrava-panel-backup'],
            'restore' => ['restore', 'mudrava-panel-restore'],
            'archives' => ['archives', 'mudrava-panel-archives'],
            'maintenance' => ['maintenance', 'mudrava-panel-maintenance'],
            'environment' => ['environment', 'mudrava-panel-environment'],
            'invalid' => ['not-a-tab', 'mudrava-panel-backup'],
        ];
    }

    public function testRenderDeniesUnauthorizedUser(): void
    {
        $GLOBALS['MUDRAVA_STUB_CURRENT_USER_CAN'] = false;
        $this->expectException(\RuntimeException::class);
        AdminPage::render();
    }

    private function render(): string
    {
        ob_start();
        try {
            AdminPage::render();
            return (string) ob_get_clean();
        } catch (\Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }
}
