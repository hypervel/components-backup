<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Attributes;

use Attribute;

/**
 * Mark a relation whose models have their update timestamp set when this model is saved or deleted.
 *
 *     #[Touches]
 *     public function post(): BelongsTo
 *     {
 *         return $this->belongsTo(Post::class, 'post_id');
 *     }
 */
#[Attribute(Attribute::TARGET_METHOD)]
class Touches
{
}
