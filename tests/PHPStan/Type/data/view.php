<?php

namespace HypervelView;

use Hypervel\Tests\PHPStan\Fixtures\Type\CustomView;
use Hypervel\View\View;

use function PHPStan\Testing\assertType;

function test(View $view, CustomView $customView): void
{
    // Upstream narrows view() to the concrete view; Hypervel's helper returns the contract.
    // Its factory is the booted binding, as for app(Factory::class).
    assertType('Hypervel\View\Factory', view());
    assertType('Hypervel\Contracts\View\View', view('foo'));
    assertType('Hypervel\Contracts\View\View', view('foo')->with('bar', 'baz'));
    // Hypervel: dynamic with*() methods are not supported.
    assertType('*ERROR*', view('foo')->withFoo('bar'));
    assertType('*ERROR*', $view->withFoo('bar'));
    assertType('*ERROR*', $customView->withFoo('bar'));
}
