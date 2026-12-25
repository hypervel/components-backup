<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Attributes;

use Attribute;
use Hypervel\Database\Eloquent\Factories\Factory;

/**
 * Declare the factory class for a model using an attribute.
 *
 * The model's factory() method builds the named factory. The attribute is read
 * from the model's own class, so a subclass names its factory itself.
 *
 * @example
 * ```php
 * #[UseFactory(PostFactory::class)]
 * class Post extends Model
 * {
 * }
 *
 * // Now Post::factory() will use PostFactory
 * ```
 */
#[Attribute(Attribute::TARGET_CLASS)]
class UseFactory
{
    /**
     * Create a new attribute instance.
     *
     * @param class-string<Factory<*>> $factoryClass
     */
    public function __construct(
        public string $factoryClass,
    ) {
    }
}
