<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database;

use Carbon\CarbonImmutable;
use Hypervel\Database\Capsule\Manager as DB;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

class DatabaseEloquentHasOneOrManyWithAttributesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $db = new DB;

        $db->addConnection([
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]);
        $db->bootEloquent();
        $db->setAsGlobal();
    }

    public function testHasManyAddsAttributes(): void
    {
        $parentId = 123;
        $key = 'a key';
        $value = 'the value';

        $parent = new RelatedWithAttributesModel;
        $parent->id = $parentId;

        $relationship = $parent
            ->hasMany(RelatedWithAttributesModel::class, 'parent_id')
            ->withAttributes([$key => $value]);

        $relatedModel = $relationship->make();

        $this->assertSame($parentId, $relatedModel->parent_id);
        $this->assertSame($value, $relatedModel->{$key});
    }

    public function testHasOneAddsAttributes(): void
    {
        $parentId = 123;
        $key = 'a key';
        $value = 'the value';

        $parent = new RelatedWithAttributesModel;
        $parent->id = $parentId;

        $relationship = $parent
            ->hasOne(RelatedWithAttributesModel::class, 'parent_id')
            ->withAttributes([$key => $value]);

        $relatedModel = $relationship->make();

        $this->assertSame($parentId, $relatedModel->parent_id);
        $this->assertSame($value, $relatedModel->{$key});
    }

    public function testMorphManyAddsAttributes(): void
    {
        $parentId = 123;
        $key = 'a key';
        $value = 'the value';

        $parent = new RelatedWithAttributesModel;
        $parent->id = $parentId;

        $relationship = $parent
            ->morphMany(RelatedWithAttributesModel::class, 'relatable_type', 'relatable_id')
            ->withAttributes([$key => $value]);

        $relatedModel = $relationship->make();

        $this->assertSame($parentId, $relatedModel->relatable_id);
        $this->assertSame($parent::class, $relatedModel->relatable_type);
        $this->assertSame($value, $relatedModel->{$key});
    }

    public function testMorphOneAddsAttributes(): void
    {
        $parentId = 123;
        $key = 'a key';
        $value = 'the value';

        $parent = new RelatedWithAttributesModel;
        $parent->id = $parentId;

        $relationship = $parent
            ->morphOne(RelatedWithAttributesModel::class, 'relatable_type', 'relatable_id')
            ->withAttributes([$key => $value]);

        $relatedModel = $relationship->make();

        $this->assertSame($parentId, $relatedModel->relatable_id);
        $this->assertSame($parent::class, $relatedModel->relatable_type);
        $this->assertSame($value, $relatedModel->{$key});
    }

    public function testWithAttributesCanBeOverridden(): void
    {
        $key = 'a key';
        $defaultValue = 'a value';
        $value = 'the value';

        $parent = new RelatedWithAttributesModel;
        $parent->id = 123;

        $relationship = $parent
            ->hasMany(RelatedWithAttributesModel::class, 'relatable')
            ->withAttributes([$key => $defaultValue]);

        $relatedModel = $relationship->make([$key => $value]);

        $this->assertSame($value, $relatedModel->{$key});
    }

    public function testQueryingDoesNotBreakWither(): void
    {
        $parentId = 123;
        $key = 'a key';
        $value = 'the value';

        $parent = new RelatedWithAttributesModel;
        $parent->id = $parentId;

        $relationship = $parent
            ->hasMany(RelatedWithAttributesModel::class, 'parent_id')
            ->where($key, $value)
            ->withAttributes([$key => $value]);

        $relatedModel = $relationship->make();

        $this->assertSame($parentId, $relatedModel->parent_id);
        $this->assertSame($value, $relatedModel->{$key});
    }

    public function testAttributesCanBeAppended(): void
    {
        $parent = new RelatedWithAttributesModel;
        $parent->id = 123;

        $relationship = $parent
            ->hasMany(RelatedWithAttributesModel::class, 'parent_id')
            ->withAttributes(['a' => 'A'])
            ->withAttributes(['b' => 'B'])
            ->withAttributes(['a' => 'AA']);

        $relatedModel = $relationship->make([
            'b' => 'BB',
            'c' => 'C',
        ]);

        $this->assertSame('AA', $relatedModel->a);
        $this->assertSame('BB', $relatedModel->b);
        $this->assertSame('C', $relatedModel->c);
    }

    // REMOVED: testSingleAttributeApi - withAttributes() takes one array in Hypervel, not a name and a value.

    public function testWheresAreSet(): void
    {
        $parentId = 123;
        $key = 'a key';
        $value = 'the value';

        $parent = new RelatedWithAttributesModel;
        $parent->id = $parentId;

        $relationship = $parent
            ->hasMany(RelatedWithAttributesModel::class, 'parent_id')
            ->withAttributes([$key => $value]);

        $wheres = $relationship->toBase()->wheres;

        $this->assertContains([
            'type' => 'Basic',
            'column' => 'related_with_attributes_models.' . $key,
            'operator' => '=',
            'value' => $value,
            'boolean' => 'and',
        ], $wheres);

        // Ensure this doesn't break the default where either.
        $this->assertContains([
            'type' => 'Basic',
            'column' => $parent->qualifyColumn('parent_id'),
            'operator' => '=',
            'value' => $parentId,
            'boolean' => 'and',
        ], $wheres);
    }

    public function testNullValueIsAccepted(): void
    {
        $parentId = 123;
        $key = 'a key';

        $parent = new RelatedWithAttributesModel;
        $parent->id = $parentId;

        $relationship = $parent
            ->hasMany(RelatedWithAttributesModel::class, 'parent_id')
            ->withAttributes([$key => null]);

        $wheres = $relationship->toBase()->wheres;
        $relatedModel = $relationship->make();

        $this->assertNull($relatedModel->{$key});

        $this->assertContains([
            'type' => 'Null',
            'column' => 'related_with_attributes_models.' . $key,
            'boolean' => 'and',
        ], $wheres);
    }

    public function testOneKeepsAttributesFromHasMany(): void
    {
        $parentId = 123;
        $key = 'a key';
        $value = 'the value';

        $parent = new RelatedWithAttributesModel;
        $parent->id = $parentId;

        $relationship = $parent
            ->hasMany(RelatedWithAttributesModel::class, 'parent_id')
            ->withAttributes([$key => $value])
            ->one();

        $relatedModel = $relationship->make();

        $this->assertSame($parentId, $relatedModel->parent_id);
        $this->assertSame($value, $relatedModel->{$key});
    }

    public function testOneKeepsAttributesFromMorphMany(): void
    {
        $parentId = 123;
        $key = 'a key';
        $value = 'the value';

        $parent = new RelatedWithAttributesModel;
        $parent->id = $parentId;

        $relationship = $parent
            ->morphMany(RelatedWithAttributesModel::class, 'relatable_type', 'relatable_id')
            ->withAttributes([$key => $value])
            ->one();

        $relatedModel = $relationship->make();

        $this->assertSame($parentId, $relatedModel->relatable_id);
        $this->assertSame($parent::class, $relatedModel->relatable_type);
        $this->assertSame($value, $relatedModel->{$key});
    }

    public function testHasManyAddsCastedAttributes(): void
    {
        $parentId = 123;

        $parent = new RelatedWithAttributesModel;
        $parent->id = $parentId;

        $relationship = $parent
            ->hasMany(RelatedWithAttributesModel::class, 'parent_id')
            ->withAttributes(['is_admin' => 1]);

        $relatedModel = $relationship->make();

        $this->assertSame($parentId, $relatedModel->parent_id);
        $this->assertTrue($relatedModel->is_admin);
    }

    public function testHasManyForceCreateAddsAttributes(): void
    {
        $this->createTable();

        $parent = new RelatedWithAttributesModel;
        $parent->id = 123;

        $relatedModel = $parent
            ->hasMany(RelatedWithAttributesModel::class, 'parent_id')
            ->withAttributes(['is_admin' => true])
            ->forceCreate();

        $this->assertSame(123, $relatedModel->parent_id);
        $this->assertTrue($relatedModel->fresh()->is_admin);
    }

    public function testMorphManyForceCreateAddsAttributes(): void
    {
        $this->createTable();

        $parent = new RelatedWithAttributesModel;
        $parent->id = 123;

        $relatedModel = $parent
            ->morphMany(RelatedWithAttributesModel::class, 'relatable_type', 'relatable_id')
            ->withAttributes(['is_admin' => true])
            ->forceCreate();

        $this->assertSame(123, $relatedModel->relatable_id);
        $this->assertSame($parent::class, $relatedModel->relatable_type);
        $this->assertTrue($relatedModel->fresh()->is_admin);
    }

    #[TestWith(['make', false])]
    #[TestWith(['create', false])]
    #[TestWith(['forceCreate', false])]
    #[TestWith(['firstOrNew', false])]
    #[TestWith(['make', true])]
    #[TestWith(['create', true])]
    #[TestWith(['forceCreate', true])]
    #[TestWith(['firstOrNew', true])]
    public function testAPendingAttributeReplacesAColumnDefaultAndGivesWayToTheCaller(string $method, bool $polymorphic): void
    {
        $this->createTable();
        $parent = new RelatedWithAttributesModel;
        $parent->id = 123;
        $relation = $polymorphic
            ? $parent->morphMany(RelatedWithDefaultModel::class, 'relatable_type', 'relatable_id')
            : $parent->hasMany(RelatedWithDefaultModel::class, 'parent_id');
        $relation->withAttributes(['is_admin' => true]);

        // The model holds its column default from the moment it is built, which is not a value the caller passed.
        $this->assertTrue((clone $relation)->{$method}()->is_admin);
        $this->assertFalse((clone $relation)->{$method}(['is_admin' => false])->is_admin);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testForceCreateSetsRelationKeysBeforePendingAttributeMutators(bool $polymorphic): void
    {
        $this->createTable();
        $parent = new RelatedWithAttributesModel;
        $parent->id = 123;
        $relation = $polymorphic
            ? $parent->morphMany(RelatedWithParentAttributesModel::class, 'relatable_type', 'relatable_id')
            : $parent->hasMany(RelatedWithParentAttributesModel::class, 'parent_id');
        $foreignKey = $polymorphic ? 'relatable_id' : 'parent_id';

        $model = $relation->withAttributes([
            'parent_reference' => true,
            $foreignKey => 456,
            ...($polymorphic ? ['relatable_type' => 'wrong-type'] : []),
        ])->forceCreate([$foreignKey => 789]);

        $this->assertSame(
            ($polymorphic ? $parent::class : 'parent') . ':123',
            $model->fresh()->parent_reference
        );
    }

    /**
     * Create the table used to verify persisted relationship attributes.
     */
    protected function createTable(): void
    {
        DB::schema()->create((new RelatedWithAttributesModel)->getTable(), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->nullableMorphs('relatable');
            $table->boolean('is_admin')->default(false);
            $table->string('parent_reference')->nullable();
            $table->timestamps();
        });
    }
}

class RelatedWithAttributesModel extends Model
{
    protected array $guarded = [];

    protected array $casts = [
        'is_admin' => 'boolean',
    ];
}

#[UseColumns(RelatedWithDefaultColumns::class)]
class RelatedWithDefaultModel extends Model
{
    protected ?string $table = 'related_with_attributes_models';
}

class RelatedWithDefaultColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public ?int $parent_id;

    public ?string $relatable_type;

    public ?int $relatable_id;

    #[Fillable]
    public bool $is_admin = false;

    public ?string $parent_reference;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}

class RelatedWithParentAttributesModel extends RelatedWithAttributesModel
{
    protected ?string $table = 'related_with_attributes_models';

    /**
     * Derive the reference from the relationship keys.
     */
    public function setParentReferenceAttribute(bool $value): void
    {
        $type = $this->attributes['relatable_type'] ?? 'parent';
        $key = $this->attributes['relatable_id'] ?? $this->attributes['parent_id'] ?? 'missing';
        $this->attributes['parent_reference'] = "{$type}:{$key}";
    }
}
