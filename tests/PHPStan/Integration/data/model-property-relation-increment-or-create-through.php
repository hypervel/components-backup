<?php

use App\User;

(new User())->transactions()->incrementOrCreate(['foo' => 'bar'], 'id');
(new User())->transactions()->incrementOrCreate([], 'id');
(new User())->car()->incrementOrCreate([], 'foo');
(new User())->car()->incrementOrCreate([], 'foo', 1, 1, ['foo' => 'bar']);
