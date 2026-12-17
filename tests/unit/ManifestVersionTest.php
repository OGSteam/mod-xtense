<?php

use PHPUnit\Framework\TestCase;

final class ManifestVersionTest extends TestCase
{
    public function testPluginVersionMatchesComposerPackage(): void
    {
        $composer = json_decode(file_get_contents(__DIR__ . '/../../composer.json'), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame($composer['version'], PLUGIN_VERSION);
    }
}
