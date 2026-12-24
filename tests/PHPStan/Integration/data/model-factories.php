<?php

namespace ModelFactories;

use App\Post;
use App\User;
use DateTimeImmutable;
use Hypervel\Database\Eloquent\Factories\Sequence;

function test(): void {
    User::factory()->create(new Sequence());
    User::factory()->createQuietly(new Sequence());
    User::factory()->make(new Sequence());

    User::factory()->trashed(new DateTimeImmutable('2026-01-01 00:00:00'));
    User::factory()->trashed('2026-01-01 00:00:00');
    User::factory()->hasPosts(3);
    User::factory()->createOne();
    User::factory()->count(3)->createMany(3);

    $state = fn (array $attributes, User $user) => [];
    Post::factory()->create($state, new User);
    Post::factory()->create($state, new Post);
    Post::factory()->create($state);
}
