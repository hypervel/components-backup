<?php

/** @var \App\User $user */
$user->roles()->createMany([['foo' => 'bar']]);

$user->roles()->createMany([['name' => 'admin']]);
$user->roles()->forceCreate(['foo' => 'bar']);
