<?php

declare(strict_types=1);

namespace ObjectOffsetAccess;

use App\User;
use ArrayObject;
use stdClass;

/**
 * @param array<string, mixed> $attributes
 * @param ArrayObject<string, mixed> $arrayObject
 * @param array<string, mixed>|User $either
 */
function test(User $user, stdClass $object, array $attributes, ArrayObject $arrayObject, array|User $either, mixed $unknown): void
{
    isset($user['name']);
    empty($user['name']);
    $user['name'] ?? 'Guest';
    isset($user['options']['theme']);
    $object['name'] ?? null;

    // A missing offset is allowed here, and these values can be read as arrays.
    isset($attributes['name']);
    $attributes['options']['theme'] ?? null;
    isset($arrayObject['name']);
    $either['name'] ?? null;
    $unknown['name'] ?? null;
    isset($object->user['name']);
    isset($object->name);
}

function testInstanceProperty(Holder $holder): void
{
    isset($holder->user['name']);
}

class Holder
{
    public User $user;
}

function testOtherForms(User $read, User $written, User $defaulted, User $removed, Sealed $sealed, Readable $readable, object $anything): void
{
    echo $read['name'];
    $written['name'] = 'Taylor';
    $defaulted['name'] ??= 'Taylor';
    unset($removed['name']);

    // PHPStan reports a final class itself.
    echo $sealed['name'];

    // An interface or any object may be an ArrayAccess class.
    echo $readable['name'];
    echo $anything['name'];
}

final class Sealed
{
}

interface Readable
{
}

/**
 * @param ArrayObject<string, mixed>|User $accessible
 * @param null|array<string, mixed> $nullableArray
 */
function testUnionsAndNull(?User $nullable, User|Sealed $neither, ArrayObject|User $accessible, ?Sealed $nullableSealed, ?array $nullableArray): void
{
    $nullable['name'] ?? 'Guest';
    echo $neither['name'];

    // The value may be the member that can be used as an array.
    echo $accessible['name'];

    // PHPStan reports a final class itself, and a nullable array is not an object.
    echo $nullableSealed['name'];
    $nullableArray['name'] ?? null;
}
