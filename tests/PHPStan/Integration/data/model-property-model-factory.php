<?php

namespace ModelPropertyModelFactory;

function foo(): void
{
    \App\User::factory()->create(['foo' => 'bar']);
    \App\User::factory()->createMany([['foo' => 'bar']]);
}
