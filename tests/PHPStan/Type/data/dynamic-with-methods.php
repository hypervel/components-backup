<?php

namespace DynamicWithMethods;

use Hypervel\Contracts\View\View as ViewContract;
use Hypervel\Http\RedirectResponse;
use Hypervel\Mail\Mailable;
use Hypervel\Tests\PHPStan\Fixtures\Type\CustomRedirectResponse;
use Hypervel\View\View;

use function PHPStan\Testing\assertType;

class WelcomeMail extends Mailable
{
}

/**
 * @method string withCustom(string $value)
 */
class CustomMail extends Mailable
{
}

/**
 * @template TValue
 */
class GenericMail extends Mailable
{
}

/**
 * @param GenericMail<int> $genericMail
 */
function test(Mailable $mailable, WelcomeMail $welcomeMail, CustomMail $customMail, GenericMail $genericMail, View $view, ViewContract $viewContract, CustomRedirectResponse $customResponse): void
{
    // Hypervel: dynamic with*() methods are not supported, so only real methods, method tags and macros exist.
    assertType('*ERROR*', redirect()->back()->withSuccess(true));
    assertType(RedirectResponse::class, redirect()->back()->withCookie('foo'));
    assertType('*ERROR*', $customResponse->withSuccess(true));
    assertType('string', $customResponse->withFlag());

    assertType('*ERROR*', $view->withFoo('bar'));
    assertType('*ERROR*', view('foo')->withFoo('bar'));
    assertType('*ERROR*', $viewContract->withFoo('bar'));

    assertType('*ERROR*', $mailable->withFoo('bar'));
    assertType('*ERROR*', $welcomeMail->withFoo('bar'));
    assertType('string', $customMail->withCustom('bar'));
    assertType('*ERROR*', $genericMail->withFoo('bar'));

    assertType('Hypervel\Mail\Mailable', $mailable->mailableMacro());
    assertType('DynamicWithMethods\WelcomeMail', $welcomeMail->mailableMacro());
    assertType('Hypervel\View\View', $view->viewMacro());
    assertType('Hypervel\Http\RedirectResponse', redirect()->back()->redirectResponseMacro());

    assertType('*ERROR*', $mailable->doesNotExist());
    assertType('*ERROR*', $view->WithFoo('bar'));
}
