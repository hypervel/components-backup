<?php

declare(strict_types=1);

namespace EloquentWhere;

use App\Post;
use App\User;
use Hypervel\Database\Eloquent\Builder;

use function PHPStan\Testing\assertType;

function callbacks(User $user, string|null $operator, mixed $unknown): void
{
    assertType('Hypervel\Database\Eloquent\Builder<App\User>', User::query()->where(function ($query) {
        assertType('Hypervel\Database\Eloquent\Builder<App\User>', $query);
    }));

    User::query()->where(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, null, 2);

    assertType('Hypervel\Database\Eloquent\Builder<App\User>', User::query()->where(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, '=', 2));

    User::where(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, 2);

    $user->where(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, '=', null);

    assertType('App\User|null', User::query()->firstWhere(function ($query) {
        assertType('Hypervel\Database\Eloquent\Builder<App\User>', $query);
    }));

    assertType('App\User|null', User::firstWhere(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, '=', 2));

    User::query()->whereNot(function ($query) {
        assertType('Hypervel\Database\Eloquent\Builder<App\User>', $query);
    });

    User::query()->whereNot(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, null);

    User::query()->whereNot(function ($query) {
        assertType('Hypervel\Database\Eloquent\Builder<App\User>', $query);
    }, null, null, 'or');

    User::query()->whereNot(function ($query) {
        assertType('Hypervel\Database\Eloquent\Builder<App\User>|Hypervel\Database\Query\Builder', $query);
    }, $operator, null);

    User::query()->whereNot(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, '=', 2);

    User::query()->orWhereNot(function ($query) {
        assertType('Hypervel\Database\Eloquent\Builder<App\User>', $query);
    });

    User::query()->orWhereNot(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, null);

    User::query()->orWhereNot(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, '=', 2);

    Post::where(function ($query) {
        assertType('App\PostBuilder<App\Post>', $query);
    });

    Post::query()->where(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, '=', 2);

    $user->posts()->where(function ($query) {
        assertType('App\PostBuilder<App\Post>', $query);
    });

    $user->posts()->where(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, '=', 2);

    User::query()->where(value: 2, column: function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    });

    User::query()->where(operator: '=', value: 2, column: function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    });

    User::query()->where(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, $operator, 2);

    User::query()->where(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, $unknown, 2);

    User::query()->where(function ($query) {
        assertType('Hypervel\Database\Eloquent\Builder<App\User>|Hypervel\Database\Query\Builder', $query);
    }, $operator);

    User::query()->where(function ($query) {
        assertType('Hypervel\Database\Eloquent\Builder<App\User>|Hypervel\Database\Query\Builder', $query);
    }, $unknown);

    User::query()->orWhere(function ($query) {
        assertType('Hypervel\Database\Eloquent\Builder<App\User>', $query);
    });

    User::query()->orWhere(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, null);

    User::query()->orWhere(function ($query) {
        assertType('Hypervel\Database\Eloquent\Builder<App\User>', $query);
    }, null, null);

    Post::orWhere(function ($query) {
        assertType('Hypervel\Database\Query\Builder', $query);
    }, '=', 2);
}

function dynamicWheres(User $user): void
{
    // Hypervel: dynamic where methods are not supported, whether or not they name a real column.
    assertType('*ERROR*', User::query()->whereNameAndEmail('Taylor', 'taylor@example.com'));
    assertType('*ERROR*', $user->accounts()->whereName('Taylor'));
}
