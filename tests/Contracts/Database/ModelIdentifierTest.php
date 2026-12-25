<?php

declare(strict_types=1);

namespace Hypervel\Tests\Contracts\Database;

use Hypervel\Contracts\Database\ModelIdentifier;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\Relation;
use Hypervel\Tests\TestCase;

class ModelIdentifierTest extends TestCase
{
    public function testFlushStateRestoresRawClassSerialization(): void
    {
        Relation::morphMap([
            'model-identifier-user' => ModelIdentifierTestUser::class,
        ]);
        ModelIdentifier::useMorphMap();

        $this->assertSame(
            'model-identifier-user',
            (new ModelIdentifier(ModelIdentifierTestUser::class, 1, []))->class
        );

        ModelIdentifier::flushState();

        $this->assertSame(
            ModelIdentifierTestUser::class,
            (new ModelIdentifier(ModelIdentifierTestUser::class, 1, []))->class
        );
    }

    public function testClassNamesAreNotRemappedUnlessMorphMapsAreEnabled(): void
    {
        Relation::morphMap([ModelIdentifierTestUser::class => ModelIdentifierTestMappedUser::class]);

        $identifier = new ModelIdentifier(ModelIdentifierTestUser::class, 1, []);

        $this->assertSame(ModelIdentifierTestUser::class, $identifier->getClass());

        ModelIdentifier::useMorphMap();

        $this->assertSame(ModelIdentifierTestMappedUser::class, $identifier->getClass());
    }

    // REMOVED: testIntegerMorphAliasesKeepTheirSerializedType - a morph alias is a non-empty string in Hypervel.

    public function testNullClassIsPreserved(): void
    {
        $identifier = new ModelIdentifier(null, [], []);

        $this->assertNull($identifier->getClass());

        ModelIdentifier::useMorphMap();

        $this->assertNull($identifier->getClass());
    }
}

class ModelIdentifierTestUser extends Model
{
}

class ModelIdentifierTestMappedUser extends Model
{
}
