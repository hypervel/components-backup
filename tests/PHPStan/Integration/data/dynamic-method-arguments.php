<?php

namespace DynamicMethodArguments;

use Hypervel\Mail\Mailable;

function test(Mailable $mailable): void
{
    $mailable->withFoo('bar');
    $mailable->withFoo();
    $mailable->withFoo(value: 'bar');
}
