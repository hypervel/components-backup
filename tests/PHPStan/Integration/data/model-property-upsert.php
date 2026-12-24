<?php

use App\User;
use Hypervel\Support\Facades\DB;

User::query()->upsert(['foo' => 'bar'], 'email');
User::query()->upsert([['email' => 'taylor@example.com', 'foo' => 'bar']], 'email');
User::query()->upsert(['email' => 'taylor@example.com'], 'foo');
User::query()->upsert(['email' => 'taylor@example.com'], ['email', 'foo']);
User::query()->upsert(['email' => 'taylor@example.com'], 'email', ['foo' => DB::raw('1')]);

User::query()->upsert(['email' => 'taylor@example.com', 'name' => 'Taylor'], 'email');
User::query()->upsert([['email' => 'taylor@example.com', 'name' => 'Taylor'], ['email' => 'abigail@example.com', 'name' => 'Abigail']], ['email'], ['name']);
User::query()->upsert(['email' => 'taylor@example.com', 'name' => 'Taylor'], 'email', ['name' => DB::raw('upper(name)')]);
User::query()->upsert(['email' => 'taylor@example.com', 'email_verified_at' => now()], 'email', null);
User::query()->upsert([], 'email');

User::upsert(['foo' => 'bar'], 'email');
User::upsert(['email' => 'taylor@example.com', 'name' => 'Taylor'], 'email', ['name']);

/** @var User $user */
$user->accounts()->upsert(['foo' => 'bar'], 'name');
$user->accounts()->upsert([['name' => 'foo', 'foo' => 'bar']], 'name');
$user->accounts()->upsert(['name' => 'foo'], 'foo');
$user->accounts()->upsert([['name' => 'foo', 'active' => '1']], ['name'], ['active']);

/** @param array<int, array{email: string, name: string}> $rows */
function upsertRowsWithIntKeys(array $rows): void
{
    User::query()->upsert($rows, 'email');
}

/** @param array<int, array{email: string, foo: string}> $rows */
function upsertInvalidRowsWithIntKeys(array $rows): void
{
    User::query()->upsert($rows, 'email');
}

// Hypervel: PDO binds resource values as large objects.
/** @param resource $name */
function upsertResourceValue($name): void
{
    User::query()->upsert(['email' => 'taylor@example.com', 'name' => $name], 'email');
}

User::query()->upsert(['2024' => 1], 'email');
User::query()->upsert([['2024' => 1]], 'email');
User::query()->upsert(['first' => ['email' => 'taylor@example.com']], 'email');

// Hypervel: a list's keys are an integer range, which must not send the key type into endless recursion.
/** @param list<array{email: string, name: string}> $rows */
function upsertRowsFromList(array $rows): void
{
    User::query()->upsert($rows, 'email');
}

/** @param list<array{email: string, foo: string}> $rows */
function upsertInvalidRowsFromList(array $rows): void
{
    User::query()->upsert($rows, 'email');
}

// Hypervel: a key that is not valid UTF-8 names no property, and must not stop the analysis.
User::query()->upsert(["\xff" => 1], 'email');
