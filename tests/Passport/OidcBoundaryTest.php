<?php

declare(strict_types=1);

namespace Hypervel\Tests\Passport;

use Hypervel\Tests\TestCase;
use Symfony\Component\Finder\Finder;

use function array_keys;
use function iterator_to_array;

class OidcBoundaryTest extends TestCase
{
    public function testOnlyTheServiceProviderReferencesTheOidcNamespace(): void
    {
        $files = Finder::create()
            ->files()
            ->in(__DIR__ . '/../../src/passport/src')
            ->notPath('#^(Oidc/|PassportServiceProvider\.php$)#')
            ->name('*.php')
            ->contains('/\bOidc\\\/');

        $this->assertSame([], array_keys(iterator_to_array($files)));
    }
}
