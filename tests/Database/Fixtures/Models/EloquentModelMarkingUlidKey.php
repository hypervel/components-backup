<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\Fixtures\Models;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Model;

#[UseColumns(EloquentModelMarkingUlidKeyColumns::class)]
class EloquentModelMarkingUlidKey extends Model
{
    protected ?string $table = 'model';

    /**
     * Get the default foreign key name for the model.
     */
    public function getForeignKey(): string
    {
        return 'model_marking_ulid_key_id';
    }
}
