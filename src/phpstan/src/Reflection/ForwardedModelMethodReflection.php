<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Reflection;

/**
 * Describe a method an Eloquent model's __call() or __callStatic() handles, which is callable both ways.
 */
class ForwardedModelMethodReflection extends ForwardedMethodReflection
{
    /**
     * Determine whether the method is static.
     */
    public function isStatic(): bool
    {
        return true;
    }

    /**
     * Determine whether the method is private.
     */
    public function isPrivate(): bool
    {
        return false;
    }

    /**
     * Determine whether the method is public.
     */
    public function isPublic(): bool
    {
        return true;
    }
}
