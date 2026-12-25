<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Passkeys\Database;

use Hypervel\Passkeys\Passkey;
use Hypervel\Passkeys\Passkeys;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;

class ModelSchemaTest extends DatabaseTestCase
{
    public function testThePasskeyModelDeclaresTheColumnsOfItsTable(): void
    {
        $this->artisan('model:verify-schema', ['model' => [Passkey::class]])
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
            '--path' => [Passkeys::migrationPath()],
        ];
    }
}
