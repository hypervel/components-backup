<?php

declare(strict_types=1);

namespace Hypervel\Tests\ActivityLog\Models;

use Hypervel\ActivityLog\Models\Activity;
use Hypervel\Database\Eloquent\Attributes\UseColumns;

#[UseColumns(ActivityWithoutUpdatedAtColumns::class)]
class ActivityWithoutUpdatedAt extends Activity
{
}
