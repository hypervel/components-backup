<?php

declare(strict_types=1);

namespace Hypervel\Http\Resources;

use Hypervel\Database\Eloquent\Model;
use Hypervel\Support\Traits\ForwardsCalls;
use Hypervel\Support\Traits\Macroable;

trait DelegatesToResource
{
    use ForwardsCalls, Macroable {
        __call as macroCall;
    }

    // Unlike Laravel, a resource is not UrlRoutable: there is no route model binding.

    /**
     * Determine if the given attribute exists.
     */
    public function offsetExists(mixed $offset): bool
    {
        // A model is not ArrayAccess, so an offset on a resource that wraps one names the model's attribute.
        return $this->resource instanceof Model
            ? isset($this->resource->{$offset})
            : isset($this->resource[$offset]);
    }

    /**
     * Get the value for a given offset.
     */
    public function offsetGet(mixed $offset): mixed
    {
        return $this->resource instanceof Model
            ? $this->resource->{$offset}
            : $this->resource[$offset];
    }

    /**
     * Set the value for a given offset.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($this->resource instanceof Model) {
            $this->resource->{$offset} = $value;
        } else {
            $this->resource[$offset] = $value;
        }
    }

    /**
     * Unset the value for a given offset.
     */
    public function offsetUnset(mixed $offset): void
    {
        if ($this->resource instanceof Model) {
            unset($this->resource->{$offset});
        } else {
            unset($this->resource[$offset]);
        }
    }

    /**
     * Determine if an attribute exists on the resource.
     */
    public function __isset(string $key): bool
    {
        return isset($this->resource->{$key});
    }

    /**
     * Unset an attribute on the resource.
     */
    public function __unset(string $key): void
    {
        unset($this->resource->{$key});
    }

    /**
     * Dynamically get properties from the underlying resource.
     */
    public function __get(string $key): mixed
    {
        return $this->resource->{$key};
    }

    /**
     * Dynamically pass method calls to the underlying resource.
     *
     * @param array<array-key, mixed> $parameters
     */
    public function __call(string $method, array $parameters): mixed
    {
        if (static::hasMacro($method)) {
            return $this->macroCall($method, $parameters);
        }

        return $this->forwardCallTo($this->resource, $method, $parameters);
    }
}
