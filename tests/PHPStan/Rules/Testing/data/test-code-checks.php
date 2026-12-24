<?php

declare(strict_types=1);

namespace TestCodeChecks;

use Hypervel\Config\Repository;
use JMac\Testing\Double;

function waitsThenDoubles(): void
{
    sleep(1);

    Double::for(Repository::class)->allows('get');
}
