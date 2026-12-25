<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database;

use Hypervel\Contracts\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Attributes\Scope;
use Hypervel\Database\Eloquent\Model;
use LogicException;

class EloquentModelScopeTest extends DatabaseTestCase
{
    public function testModelHasScope(): void
    {
        $model = new TestScopeModel1;

        $this->assertTrue($model->hasNamedScope('exists'));
    }

    public function testModelDoesNotHaveScope(): void
    {
        $model = new TestScopeModel1;

        $this->assertFalse($model->hasNamedScope('doesNotExist'));
    }

    public function testModelHasAttributedScope(): void
    {
        $model = new TestScopeModel1;

        $this->assertTrue($model->hasNamedScope('existsAsWell'));
    }

    public function testModelDoesNotHaveScopeWhenPrivateVisibility(): void
    {
        // Unlike Laravel, which skips a private #[Scope] method without a word, the model is rejected.
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The #[Scope] method [' . TestScopeModel2::class . '::existsAsPrivate()] must be a public or protected instance method that takes the query as its first parameter.');

        new TestScopeModel2;
    }
}

class TestScopeModel1 extends Model
{
    public function scopeExists(Builder $builder): Builder
    {
        return $builder;
    }

    #[Scope]
    protected function existsAsWell(Builder $builder): Builder
    {
        return $builder;
    }
}

class TestScopeModel2 extends Model
{
    #[Scope]
    private function existsAsPrivate(Builder $builder): Builder
    {
        return $builder;
    }
}
