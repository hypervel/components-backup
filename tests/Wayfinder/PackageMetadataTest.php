<?php

declare(strict_types=1);

namespace Hypervel\Tests\Wayfinder;

use Hypervel\Support\Str;
use Hypervel\Tests\TestCase;
use Hypervel\Wayfinder\WayfinderServiceProvider;
use JsonException;

use function json_decode;

class PackageMetadataTest extends TestCase
{
    /**
     * Ensure Wayfinder runtime dependencies and discovery metadata are complete.
     *
     * @throws JsonException
     */
    public function testRuntimeDependenciesAndProviderAreDeclared(): void
    {
        $composer = json_decode(
            file_get_contents(__DIR__ . '/../../src/wayfinder/composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $rootComposer = json_decode(
            file_get_contents(__DIR__ . '/../../composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertArrayHasKey('ext-tokenizer', $composer['require']);
        $this->assertArrayHasKey('ext-tokenizer', $rootComposer['require']);
        $this->assertSame($rootComposer['require']['ext-tokenizer'], $composer['require']['ext-tokenizer']);

        $internalConstraint = '^' . Str::before(
            $composer['extra']['branch-alias']['dev-main'],
            '-dev',
        );

        $this->assertSame($internalConstraint, $composer['require']['hypervel/reflection'] ?? null);
        $this->assertSame(
            [WayfinderServiceProvider::class],
            $composer['extra']['hypervel']['providers'],
        );
        $this->assertContains(
            WayfinderServiceProvider::class,
            $rootComposer['extra']['hypervel']['providers'],
        );
    }
}
