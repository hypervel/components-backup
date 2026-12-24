<?php

/** @var \App\User $user */
$user->accounts()->forceCreate(['foo' => 'bar']);

$user->accounts()->forceCreate(['name' => 'foo']);
