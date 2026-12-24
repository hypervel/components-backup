<?php

namespace AbortTests;

use function PHPStan\Testing\assertType;
use function PHPStan\Testing\assertVariableCertainty;

function test(?int $foo): void
{
    if ($foo > 0) {
        $operator = '+';
    } elseif ($foo < 0) {
        $operator = '-';
    } else {
        abort(422);
    }

    // Should not complain about $operator possibly not being defined
    assertVariableCertainty(
        \PHPStan\TrinaryLogic::createYes(),
        $operator
    );
}
