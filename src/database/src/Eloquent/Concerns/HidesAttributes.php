<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Concerns;

trait HidesAttributes
{
    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected array $hidden = [];

    // PHP inherits $hidden without Laravel's initializeHidesAttributes().
    // Unlike Laravel, there is no $visible list and a model cannot change what it hides: which attributes
    // a class leaves out is one fact about the class. Output that differs per response belongs in a resource.

    /**
     * Get the hidden attributes for the model.
     *
     * @return array<int, string>
     */
    public function getHidden(): array
    {
        return $this->hidden;
    }
}
