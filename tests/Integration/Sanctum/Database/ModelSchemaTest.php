<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Sanctum\Database;

use Hypervel\Sanctum\PersonalAccessToken;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;

class ModelSchemaTest extends DatabaseTestCase
{
    public function testTheTokenModelDeclaresTheColumnsOfItsTable(): void
    {
        $this->artisan('model:verify-schema', ['model' => [PersonalAccessToken::class]])
            ->assertSuccessful();
    }

    /**
     * Get the migration options for the package schema.
     *
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing(): array
    {
        return [
            '--seed' => false,
            '--realpath' => true,
            '--path' => [__DIR__ . '/../../../../src/sanctum/database/migrations'],
        ];
    }
}
