<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules\Testing;

use Hypervel\PHPStan\Rules\RemovedClassRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<RemovedClassRule> */
class RemovedClassRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new RemovedClassRule;
    }

    public function testNamesTheReplacementOnceAtTheImport(): void
    {
        $this->analyse([__DIR__ . '/data/removed-class-imports.php'], [
            ['Hypervel\Ai\Responses\AddedDocumentResponse was removed. Use Hypervel\Ai\Responses\Data\StoreDocument.', 7],
            ['Hypervel\Contracts\Events\ShouldNotBeDeferred was removed. Remove the marker. The dispatcher no longer buffers events.', 8],
            ['Hypervel\Doctor\Facades\Doctor was removed. Inject Hypervel\Doctor\Doctor.', 9],
            ['Hypervel\Foundation\Exceptions\ReportableHandler was removed. Pass skipDefaultLog: true when registering a reporter to suppress default logging.', 10],
            ['Hypervel\Foundation\Testing\WithCachedRoutes was removed. Remove the trait. Each test starts a fresh application.', 11],
            ['Hypervel\JmesPath\Factory was removed. Inject Hypervel\JmesPath\JmesPath.', 12],
            ['Hypervel\Passport\Bridge\PersistsTokens was removed. Call $token->save() directly.', 14],
        ]);
    }
}
