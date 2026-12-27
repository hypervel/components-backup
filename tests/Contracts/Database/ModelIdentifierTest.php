<?php

declare(strict_types=1);

namespace Hypervel\Tests\Contracts\Database;

use Hypervel\Contracts\Database\ModelIdentifier;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\Relation;
use Hypervel\Tests\TestCase;

class ModelIdentifierTest extends TestCase
{
    public function testAMorphAliasDoesNotChangeTheStoredClass(): void
    {
        Relation::morphMap(['model-identifier-user' => ModelIdentifierTestUser::class]);

        $identifier = new ModelIdentifier(ModelIdentifierTestUser::class, 1, []);

        $this->assertSame(ModelIdentifierTestUser::class, $identifier->class);
        $this->assertSame(ModelIdentifierTestUser::class, $identifier->getClass());
    }

    public function testNullClassIsPreserved(): void
    {
        $identifier = new ModelIdentifier(null, [], []);

        $this->assertNull($identifier->getClass());
    }
}

class ModelIdentifierTestUser extends Model
{
}
