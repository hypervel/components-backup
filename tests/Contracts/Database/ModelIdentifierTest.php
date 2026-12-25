<?php

declare(strict_types=1);

namespace Hypervel\Tests\Contracts\Database;

use Hypervel\Contracts\Database\ModelIdentifier;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\Relation;
use Hypervel\Tests\TestCase;

class ModelIdentifierTest extends TestCase
{
    // REMOVED: testFlushStateRestoresRawClassSerialization - Hypervel has no ModelIdentifier::useMorphMap().
    // A queued model always stores its class name.

    public function testAMorphAliasDoesNotChangeTheStoredClass(): void
    {
        Relation::morphMap(['model-identifier-user' => ModelIdentifierTestUser::class]);

        $identifier = new ModelIdentifier(ModelIdentifierTestUser::class, 1, []);

        $this->assertSame(ModelIdentifierTestUser::class, $identifier->class);
        $this->assertSame(ModelIdentifierTestUser::class, $identifier->getClass());
    }

    // REMOVED: testIntegerMorphAliasesKeepTheirSerializedType - a morph alias is a non-empty string in Hypervel.

    public function testNullClassIsPreserved(): void
    {
        $identifier = new ModelIdentifier(null, [], []);

        $this->assertNull($identifier->getClass());
    }
}

class ModelIdentifierTestUser extends Model
{
}
