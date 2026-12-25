<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Attributes;

use Attribute;

/**
 * Mark an accessor whose value is added to the model's array and JSON forms.
 *
 * The method returns an Attribute with a getter, and its name is not a column:
 *
 *     #[Appended]
 *     protected function fullName(): Attribute
 *     {
 *         return Attribute::get(fn () => "{$this->first_name} {$this->last_name}");
 *     }
 */
#[Attribute(Attribute::TARGET_METHOD)]
class Appended
{
}
