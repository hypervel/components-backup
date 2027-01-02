<?php

declare(strict_types=1);

namespace RemovedClassConsumer;

use Hypervel\Ai\Responses\AddedDocumentResponse;
use Hypervel\Contracts\Events\ShouldNotBeDeferred;
use Hypervel\Doctor\Facades\Doctor;
use Hypervel\Foundation\Exceptions\ReportableHandler;
use Hypervel\Foundation\Testing\WithCachedRoutes as CachedRoutes;
use Hypervel\JmesPath\Factory;
use Hypervel\JmesPath\JmesPath;
use Hypervel\Passport\Bridge\PersistsTokens;

use function count;

final class RouteTest
{
    use CachedRoutes;
}

final readonly class Report
{
    public function __construct(
        private Factory $factory,
        private JmesPath $jmespath,
    ) {
    }

    public function run(?Factory $override = null): int
    {
        Doctor::run();

        return count([$this->factory, $this->jmespath, $override]);
    }
}
