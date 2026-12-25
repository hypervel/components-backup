<?php

declare(strict_types=1);

namespace ModelPropertyDependency\Models;

use Hypervel\Database\Eloquent\Attributes\UseEloquentBuilder;

#[UseEloquentBuilder(UserBuilder::class)]
class User extends BaseModel
{
    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'name' => 'string',
        ];
    }
}
