<?php

/** @var \App\User $user */
// REMOVED: the findSole(), findOr() and firstOr() cases - Hypervel has none of these methods.
$user->roles()->createMany([['foo' => 'bar']]);

$user->roles()->createMany([['name' => 'admin']]);
$user->roles()->forceCreate(['foo' => 'bar']);
