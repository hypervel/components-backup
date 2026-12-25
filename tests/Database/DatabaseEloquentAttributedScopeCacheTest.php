<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database;

use Hypervel\Contracts\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Attributes\Scope;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Tests\TestCase;

use function count;

class DatabaseEloquentAttributedScopeCacheTest extends TestCase
{
    public function testAnAttributedScopeIsFoundInAnyLetterCaseAndInASubclass(): void
    {
        $model = new AttributedScopeCacheModel;

        $this->assertTrue($model->hasNamedScope('active'));
        $this->assertTrue($model->hasNamedScope('ACTIVE'));
        $this->assertFalse($model->hasNamedScope('ordinary'));
        $this->assertFalse($model->hasNamedScope('missingScope'));
        $this->assertTrue((new SecondAttributedScopeCacheModel)->hasNamedScope('active'));
    }

    // REMOVED: the tests of the attributed scope cache (testCachedScopeMetadataIsConsulted,
    // testExistingNonScopeAndPrivateMethodResultsAreCached, testCacheKeysAreIsolatedByModelClass and
    // testMissingMethodNamesAreNotCached) - a class's attributed scopes are read once with its other methods.

    public function testLegacyScopesRespectVisibilityAndShareCaseInsensitiveCacheEntries(): void
    {
        $model = new AttributedScopeCacheModel;

        $this->assertTrue($model->hasNamedScope('visible'));
        $this->assertTrue($model->hasNamedScope('VISIBLE'));
        $this->assertFalse($model->hasNamedScope('hidden'));
        $this->assertSame(2, AttributedScopeCacheModel::cachedLegacyScopeMethodCount());
    }

    public function testInheritedLegacyScopesRespectVisibility(): void
    {
        $model = new SecondAttributedScopeCacheModel;

        $this->assertTrue($model->hasNamedScope('visible'));
        $this->assertFalse($model->hasNamedScope('hidden'));
    }

    public function testScopePrefixedMethodsAreNotTreatedAsLegacyScopes(): void
    {
        $model = new AttributedScopeCacheModel;

        $this->assertFalse($model->hasNamedScope('d'));
        $this->assertSame(1, AttributedScopeCacheModel::cachedLegacyScopeMethodCount());

        $this->assertFalse($model->hasNamedScope('d'));
        $this->assertSame(1, AttributedScopeCacheModel::cachedLegacyScopeMethodCount());
    }

    public function testModelStaticStateResetsClearTheCache(): void
    {
        $model = new AttributedScopeCacheModel;
        $this->assertTrue($model->hasNamedScope('visible'));
        $this->assertSame(1, AttributedScopeCacheModel::cachedLegacyScopeMethodCount());

        Model::clearBootedModels();
        $this->assertSame(0, AttributedScopeCacheModel::cachedLegacyScopeMethodCount());

        $this->assertTrue($model->hasNamedScope('visible'));
        $this->assertSame(1, AttributedScopeCacheModel::cachedLegacyScopeMethodCount());

        Model::flushState();
        $this->assertSame(0, AttributedScopeCacheModel::cachedLegacyScopeMethodCount());
    }
}

class AttributedScopeCacheModel extends Model
{
    #[Scope]
    protected function active(Builder $builder): void
    {
    }

    protected function ordinary(): void
    {
    }

    public static function scoped(array $attributes): string
    {
        return 'scoped';
    }

    protected function scopeVisible(): void
    {
    }

    private function scopeHidden(): void
    {
    }

    public static function cachedLegacyScopeMethodCount(): int
    {
        return count(static::$legacyScopeMethods);
    }
}

class SecondAttributedScopeCacheModel extends AttributedScopeCacheModel
{
}
