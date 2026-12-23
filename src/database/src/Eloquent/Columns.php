<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent;

/**
 * The base of a class that declares a model's columns as typed public properties.
 *
 * A columns class is only ever read for its declarations. The model keeps its values, so an
 * instance would hold nothing, and none can be created.
 */
abstract class Columns
{
    final private function __construct()
    {
    }
}
