<?php

declare(strict_types=1);

\App\User::query()->whereHas('foo');
\App\User::query()->withWhereHas('foo');
\App\User::query()->orWhereHas('foo');
\App\User::query()->whereDoesntHave('foo');
\App\User::query()->orWhereDoesntHave('foo');

\App\User::first()->group()->whereHas('foo');
\App\User::first()->group()->withWhereHas('foo');
\App\User::first()->group()->orWhereHas('foo');
\App\User::first()->group()->whereDoesntHave('foo');
\App\User::first()->group()->orWhereDoesntHave('foo');

\App\User::query()->whereHas('accounts.foo');
\App\User::query()->withWhereHas('accounts.foo');
\App\User::query()->orWhereHas('accounts.foo');
\App\User::query()->whereDoesntHave('accounts.foo');
\App\User::query()->orWhereDoesntHave('accounts.foo');

\App\Post::query()->whereHas('users.transactions.foo');
\App\Post::query()->withWhereHas('users.transactions.foo');
\App\Post::query()->orWhereHas('users.transactions.foo');
\App\Post::query()->whereDoesntHave('users.transactions.foo');
\App\Post::query()->orWhereDoesntHave('users.transactions.foo');

\App\User::with('foo');
\App\User::query()->with('foo');
\App\User::with(['foo', 'accounts']);
\App\User::query()->with(['foo', 'accounts']);
\App\User::query()->with(['foo', 'accounts.foo']);
\App\User::query()->with(['foo' => static function () {
}, 'accounts']);

\App\User::with('foo:id,name');
\App\User::query()->with('foo:id,name');
\App\User::with(['foo:id', 'accounts']);
\App\User::query()->with(['foo:id', 'accounts']);

/** @var array{foo:string}|array{0: 'bar'} $a */
\App\User::with($a);
