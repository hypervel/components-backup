<?php

/** @var \App\User $user */
// REMOVED: the findSole(), findOr() and firstOr() cases - Hypervel has none of these methods.
$user->roles()->createMany([['foo' => 'bar']]);

$user->roles()->createMany([['name' => 'admin']]);
$user->roles()->createQuietly(['foo' => 'bar']);
$user->roles()->createManyQuietly([['foo' => 'bar']]);
$user->roles()->forceCreate(['foo' => 'bar']);
$user->roles()->forceCreateQuietly(['foo' => 'bar']);
