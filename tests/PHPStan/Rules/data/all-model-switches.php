<?php

declare(strict_types=1);

namespace AllModelSwitches;

use App\Post;
use App\User;
use Hypervel\Database\Eloquent\Model;

class Receipt extends Model
{
    public static function quietly(callable $callback): mixed
    {
        return static::withoutEvents($callback);
    }

    public function silence(callable $callback): mixed
    {
        return self::withoutBroadcasting($callback);
    }

    public function mute(callable $callback): mixed
    {
        return $this->withoutEvents($callback);
    }

    public static function forward(callable $callback): mixed
    {
        return parent::withoutEvents($callback);
    }
}

/**
 * @param class-string<Post> $postClass
 * @param class-string<Model> $modelClass
 */
function testAllModelSwitches(User $user, string $postClass, string $modelClass): void
{
    User::withoutEvents(fn () => $user->save());
    User::withoutBroadcasting(fn () => $user->save());
    $user::withoutEvents(fn () => $user->save());
    $postClass::withoutEvents(fn () => $user->save());
    $user->withoutEvents(fn () => $user->save());

    Model::withoutEvents(fn () => $user->save());
    Model::withoutBroadcasting(fn () => $user->save());
    $modelClass::withoutEvents(fn () => $user->save());
    User::withoutTimestamps(fn () => $user->save());
    User::withoutTouching(fn () => $user->save());
}
