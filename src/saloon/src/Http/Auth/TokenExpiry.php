<?php

declare(strict_types=1);

namespace Hypervel\Saloon\Http\Auth;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Hypervel\Support\Facades\Date;

use function intdiv;
use function max;
use function min;

class TokenExpiry
{
    /**
     * Calculate a fixed renewal deadline when installing credentials.
     */
    public static function refreshAt(?DateTimeImmutable $expiresAt): ?CarbonImmutable
    {
        if ($expiresAt === null) {
            return null;
        }

        $expiry = $expiresAt->getTimestamp();
        $remaining = max(0, $expiry - Date::now()->getTimestamp());

        return Date::createFromTimestamp($expiry - min(30, intdiv($remaining, 2)));
    }
}
