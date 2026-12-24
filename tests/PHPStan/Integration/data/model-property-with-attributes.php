<?php

use App\User;

User::query()->withAttributes(['foo' => 'bar']);
// REMOVED: the withAttributes('foo', 'bar') cases in this file - the name and value form is not supported.

User::query()->withAttributes(['email' => 'taylor@example.com', 'name' => 'Taylor']);
User::query()->where('name', 'Taylor')->withAttributes(['email' => 'taylor@example.com'])->create();

User::withAttributes(['foo' => 'bar']);
User::withAttributes(['email' => 'taylor@example.com']);

/** @var User $user */
$user->accounts()->withAttributes(['foo' => 'bar']);
$user->accounts()->withAttributes(['name' => 'foo']);

/** @param array<string, string> $attributes */
function withAttributesFromStringKeys(array $attributes): void
{
    User::query()->withAttributes($attributes);
}
