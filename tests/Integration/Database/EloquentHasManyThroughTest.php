<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\EloquentHasManyThroughTest;

use BadMethodCallException;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\HasManyThrough;
use Hypervel\Database\Eloquent\Relations\HasOneThrough;
use Hypervel\Database\Eloquent\SoftDeletes;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\DB;
use Hypervel\Support\Facades\Schema;
use Hypervel\Support\Str;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestWith;

class EloquentHasManyThroughTest extends DatabaseTestCase
{
    protected function afterRefreshingDatabase(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('slug')->nullable();
            $table->integer('team_id')->nullable();
            $table->string('name');
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('owner_id')->nullable();
            $table->string('owner_slug')->nullable();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('parent_id')->nullable();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('category_id');
            $table->softDeletes();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->string('title')->unique();
            $table->string('slug')->nullable();
            $table->integer('views')->default(0);
            $table->timestamps();
        });
    }

    public function testEagerLoadingSpecificColumns(): void
    {
        $user = User::create(['name' => Str::random()]);
        $team = Team::create(['owner_id' => $user->id]);
        $mate = User::create(['name' => 'John', 'team_id' => $team->id]);

        $user = User::with('teamMates:id,name')->find($user->id);

        $this->assertCount(1, $user->teamMates);
        $this->assertSame($mate->id, $user->teamMates[0]->id);
        $this->assertSame('John', $user->teamMates[0]->name);
    }

    public function testBasicCreateAndRetrieve(): void
    {
        $user = User::create(['name' => Str::random()]);

        $team1 = Team::create(['owner_id' => $user->id]);
        $team2 = Team::create(['owner_id' => $user->id]);

        $mate1 = User::create(['name' => 'John', 'team_id' => $team1->id]);
        $mate2 = User::create(['name' => 'Jack', 'team_id' => $team2->id, 'slug' => null]);

        User::create(['name' => Str::random()]);

        $this->assertEquals([$mate1->id, $mate2->id], $user->teamMates()->getResults()->pluck('id')->toArray());
        $this->assertEquals([$mate1->id, $mate2->id], $user->teamMatesWithPendingRelation()->getResults()->pluck('id')->toArray());
        $this->assertEquals([$user->id], User::whereHas('teamMates')->pluck('id')->toArray());
        $this->assertEquals([$user->id], User::whereHas('teamMatesWithPendingRelation')->pluck('id')->toArray());

        $result = $user->teamMates()->first();
        $this->assertEquals(
            $mate1->refresh()->getAttributes() + ['hypervel_through_key' => '1'],
            $result->getAttributes()
        );

        $result = $user->teamMatesWithPendingRelation()->first();
        $this->assertEquals(
            $mate1->refresh()->getAttributes() + ['hypervel_through_key' => '1'],
            $result->getAttributes()
        );

        $result = $user->teamMates()->where('name', 'Jack')->first();
        $this->assertEquals(
            $mate2->refresh()->getAttributes() + ['hypervel_through_key' => '1'],
            $result->getAttributes()
        );

        $result = $user->teamMatesWithPendingRelation()->where('name', 'Jack')->first();
        $this->assertEquals(
            $mate2->refresh()->getAttributes() + ['hypervel_through_key' => '1'],
            $result->getAttributes()
        );
    }

    public function testPaginateWithTotal(): void
    {
        $user = User::create(['name' => Str::random()]);

        $team = Team::create(['owner_id' => $user->id]);

        User::create(['name' => 'John', 'team_id' => $team->id]);
        User::create(['name' => 'Jack', 'team_id' => $team->id]);

        DB::enableQueryLog();

        $paginator = $user->teamMates()->paginate(1, total: 10);

        $this->assertSame(10, $paginator->total());
        $this->assertCount(1, $paginator->items());
        $this->assertCount(1, DB::getQueryLog());

        $this->assertSame(5, $user->teamMates()->paginate(1, total: fn () => 5)->total());
    }

    public function testGlobalScopeColumns(): void
    {
        $user = User::create(['name' => Str::random()]);

        $team1 = Team::create(['owner_id' => $user->id]);

        User::create(['name' => Str::random(), 'team_id' => $team1->id]);

        $teamMates = $user->teamMatesWithGlobalScope()->getResults();
        $this->assertEquals(['id' => 2, 'hypervel_through_key' => 1], $teamMates[0]->getAttributes());

        $teamMates = $user->teamMatesWithGlobalScopeWithPendingRelation()->getResults();
        $this->assertEquals(['id' => 2, 'hypervel_through_key' => 1], $teamMates[0]->getAttributes());
    }

    public function testHasSelf(): void
    {
        $user = User::create(['name' => Str::random()]);

        $team = Team::create(['owner_id' => $user->id]);

        User::create(['name' => Str::random(), 'team_id' => $team->id]);

        $users = User::whereHas('teamMates')->get();
        $this->assertCount(1, $users);

        $users = User::whereHas('teamMatesWithPendingRelation')->get();
        $this->assertCount(1, $users);

        $this->assertSame([$user->id], User::from('users', 'owners')->whereHas('teamMates')->pluck('id')->all());
        $this->assertSame([$user->id], User::fromRaw('users')->whereHas('teamMates')->pluck('id')->all());
    }

    public function testHasSelfCustomOwnerKey(): void
    {
        $user = User::create(['slug' => Str::random(), 'name' => Str::random()]);

        $team = Team::create(['owner_slug' => $user->slug]);

        User::create(['name' => Str::random(), 'team_id' => $team->id]);

        $users = User::whereHas('teamMatesBySlug')->get();
        $this->assertCount(1, $users);

        $users = User::whereHas('teamMatesBySlugWithPendingRelationship')->get();
        $this->assertCount(1, $users);
    }

    public function testCloneKeepsTheRelationQuery(): void
    {
        $team = Team::create();
        User::create(['name' => Str::random()]);
        $user = User::create(['name' => Str::random(), 'team_id' => $team->id]);
        $article = Article::create(['user_id' => $user->id, 'title' => Str::random()]);

        $this->assertEquals([$article->id], $team->articles()->clone()->get()->modelKeys());
    }

    public function testHasSameParentAndThroughParentTable(): void
    {
        Category::create();
        Category::create();
        Category::create(['parent_id' => 1]);
        Category::create(['parent_id' => 2])->delete();

        Product::create(['category_id' => 3]);
        Product::create(['category_id' => 4]);

        $categories = Category::whereHas('subProducts')->get();

        $this->assertEquals([1], $categories->pluck('id')->all());
    }

    public function testHasOneOfManySameParentAndThroughParentTable(): void
    {
        Category::create();
        Category::create();
        Category::create(['parent_id' => 1]);
        Category::create(['parent_id' => 2]);

        $oldest = Product::create(['category_id' => 3]);
        $latest = Product::create(['category_id' => 3]);

        $this->assertEquals([1], Category::whereHas('latestSubProduct')->pluck('id')->all());
        $this->assertEquals([1], Category::whereHas('latestSubProduct', fn ($query) => $query->whereKey($latest->id))->pluck('id')->all());
        $this->assertEquals([], Category::whereHas('latestSubProduct', fn ($query) => $query->whereKey($oldest->id))->pluck('id')->all());
        $this->assertEquals([1 => 1, 2 => 0, 3 => 0, 4 => 0], Category::withCount('latestSubProduct')->pluck('latest_sub_product_count', 'id')->all());

        $this->assertSame([1], Category::fromSub(Category::query(), 'categories')->whereHas('latestSubProduct')->pluck('id')->all());
    }

    public function testGrandchildrenCanUseTheSameTableForAllThreeModels(): void
    {
        $root = Category::create();
        $child = Category::create(['parent_id' => $root->id]);
        $first = Category::create(['parent_id' => $child->id]);
        $last = Category::create(['parent_id' => $child->id]);

        $this->assertEqualsCanonicalizing([$first->id, $last->id], $root->grandchildren()->get()->modelKeys());
        $this->assertSame([$root->id], Category::whereHas('latestGrandchild')->pluck('id')->all());

        $loaded = Category::with('latestGrandchild')->withCount('grandchildren')->findOrFail($root->id);
        $this->assertSame($last->id, $loaded->latestGrandchild->id);
        $this->assertEquals(2, $loaded->grandchildren_count);
    }

    public function testExistenceFiltersUseTheIntermediateTableWithoutChangingTheRelation(): void
    {
        $root = Category::create();
        $child = Category::create(['parent_id' => $root->id]);
        $product = Product::create(['category_id' => $child->id]);
        $relation = $root->subProducts()->where(fn ($query) => $query->where('categories.id', $child->id));

        $this->assertSame([$root->id], Category::whereHas($relation)->pluck('id')->all());
        $this->assertSame($product->id, $relation->sole()->id);

        $child->delete();
        $this->assertSame([$root->id], Category::whereHas($root->subProducts()->withTrashedParents())->pluck('id')->all());
    }

    public function testOneKeepsCallerJoinsAndRemovedThroughScopes(): void
    {
        $root = Category::create();
        $child = Category::create(['parent_id' => $root->id]);
        $product = Product::create(['category_id' => $child->id]);
        $child->delete();

        $relation = $root->subProducts()->withTrashedParents()
            ->join('categories as roots', fn ($join) => $join->on('roots.id', '=', 'categories.parent_id')->where('roots.id', $root->id))
            ->one();

        $this->assertSame($product->id, $relation->where('roots.id', $root->id)->firstOrFail()->id);
    }

    public function testALaterJoinDoesNotHideTheOneOfManyJoin(): void
    {
        $root = Category::create();
        $child = Category::create(['parent_id' => $root->id]);
        Product::create(['category_id' => $child->id]);

        $latest = $root->latestSubProduct()->beforeQuery(fn ($query) => $query->leftJoin('teams', 'teams.id', '=', 'products.id'));

        $this->assertSame([$root->id], Category::whereHas($latest)->pluck('id')->all());
    }

    // REMOVED: testFirstOrNewOnMissingRecord, testFirstOrNewAcceptsClosureValuesOnMissingRecord, testFirstOrNewWhenRecordExists,
    // testFirstOrNewDoesNotInvokeClosureValuesWhenRecordExists, testFirstOrCreateWhenModelDoesntExist, testFirstOrCreateWhenModelExists,
    // testFirstOrCreateWithColumnThatAlsoExistsOnIntermediateTable, testFirstOrCreateRegressionIssue, testCreateOrFirstWhenRecordDoesntExist,
    // testCreateOrFirstWhenRecordExists, testCreateOrFirstWhenRecordExistsInTransaction, testCreateOrFirstRegressionIssue,
    // testUpdateOrCreateAffectingWrongModelsRegression and testIncrementOrCreateIncrementsTheRelatedModel - a through relation
    // cannot link the row it makes, so it has no firstOrNew() and no create form.

    #[TestWith(['firstOrNew'])]
    #[TestWith(['firstOrCreate'])]
    #[TestWith(['createOrFirst'])]
    #[TestWith(['updateOrCreate'])]
    #[TestWith(['forceFirstOrCreate'])]
    #[TestWith(['restoreOrCreate'])]
    public function testAThroughRelationHasNoCreateForms(string $method): void
    {
        $team = Team::create();

        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage("HasManyThrough::{$method}() does not exist: it would build or write a row that is not linked to the parent model.");

        $team->articles()->{$method}(['title' => 'foo']);
    }

    public function testCanReplicateModelLoadedThroughHasManyThrough(): void
    {
        $team = Team::create();
        $user = User::create(['team_id' => $team->id, 'name' => 'John']);
        Article::create(['user_id' => $user->id, 'title' => 'John\'s new has-many-through-article']);

        $article = $team->articles()->first();

        $this->assertInstanceOf(Article::class, $article);

        $newArticle = $article->replicate();
        $newArticle->title .= ' v2';
        $newArticle->save();
    }

    public function testRestoreWithSoftDeletingThroughParent(): void
    {
        $category = Category::create();
        $subCategory = Category::create(['parent_id' => $category->id]);
        $product = Product::create(['category_id' => $subCategory->id]);

        $category->subProducts()->delete();

        $this->assertTrue($product->fresh()->trashed());

        $category->subProducts()->onlyTrashed()->restore();

        $this->assertFalse($product->fresh()->trashed());
    }

    public function testOne(): void
    {
        $team = Team::create();

        $user = User::create(['team_id' => $team->id, 'name' => Str::random()]);

        Article::create(['user_id' => $user->id, 'title' => Str::random(), 'created_at' => now()->subDay()]);
        $latestArticle = Article::create(['user_id' => $user->id, 'title' => Str::random(), 'created_at' => now()]);

        $this->assertEquals($latestArticle->id, $team->latestArticle()->getResults()->id);
    }
}

class User extends Model
{
    protected ?string $table = 'users';

    public bool $timestamps = false;

    protected array $guarded = [];

    /**
     * Get the members of the user's teams.
     */
    public function teamMates(): HasManyThrough
    {
        return $this->hasManyThrough(self::class, Team::class, 'owner_id', 'team_id');
    }

    /**
     * Get team members using the fluent through relationship.
     */
    public function teamMatesWithPendingRelation(): HasManyThrough
    {
        return $this->through($this->ownedTeams())
            ->has(fn (Team $team) => $team->members());
    }

    /**
     * Get team members using the owner's slug.
     */
    public function teamMatesBySlug(): HasManyThrough
    {
        return $this->hasManyThrough(self::class, Team::class, 'owner_slug', 'team_id', 'slug');
    }

    /**
     * Get team members through the owner's slug using a fluent relationship.
     */
    public function teamMatesBySlugWithPendingRelationship(): HasManyThrough
    {
        return $this->through($this->hasMany(Team::class, 'owner_slug', 'slug'))
            ->has(fn ($team) => $team->hasMany(User::class, 'team_id'));
    }

    /**
     * Get team members with the global column scope.
     */
    public function teamMatesWithGlobalScope(): HasManyThrough
    {
        return $this->hasManyThrough(UserWithGlobalScope::class, Team::class, 'owner_id', 'team_id');
    }

    /**
     * Get scoped team members using the fluent through relationship.
     */
    public function teamMatesWithGlobalScopeWithPendingRelation(): HasManyThrough
    {
        return $this->through($this->ownedTeams())
            ->has(fn (Team $team) => $team->membersWithGlobalScope());
    }

    /**
     * Get the teams owned by the user.
     */
    public function ownedTeams(): HasMany
    {
        return $this->hasMany(Team::class, 'owner_id');
    }

    /**
     * Get the user's team.
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Get the user's articles.
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }
}

class UserWithGlobalScope extends Model
{
    protected ?string $table = 'users';

    public bool $timestamps = false;

    protected array $guarded = [];

    /**
     * Boot the model's global column scope.
     */
    public static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('select_id', function ($query) {
            $query->select('users.id');
        });
    }
}

class Team extends Model
{
    protected ?string $table = 'teams';

    public bool $timestamps = false;

    protected array $guarded = [];

    /**
     * Get the team's members.
     */
    public function members(): HasMany
    {
        return $this->hasMany(User::class, 'team_id');
    }

    /**
     * Get team members with the global column scope.
     */
    public function membersWithGlobalScope(): HasMany
    {
        return $this->hasMany(UserWithGlobalScope::class, 'team_id');
    }

    /**
     * Get articles written by the team's members.
     */
    public function articles(): HasManyThrough
    {
        return $this->hasManyThrough(Article::class, User::class);
    }

    /**
     * Get the team's latest article.
     */
    public function latestArticle(): HasOneThrough
    {
        return $this->articles()->one()->latest();
    }
}

class Category extends Model
{
    use SoftDeletes;

    public bool $timestamps = false;

    protected array $guarded = [];

    /**
     * Get products in the category's child categories.
     */
    public function subProducts(): HasManyThrough
    {
        return $this->hasManyThrough(Product::class, self::class, 'parent_id');
    }

    /**
     * Get this category's grandchildren.
     */
    public function grandchildren(): HasManyThrough
    {
        return $this->hasManyThrough(self::class, self::class, 'parent_id', 'parent_id');
    }

    /**
     * Get this category's latest grandchild.
     */
    public function latestGrandchild(): HasOneThrough
    {
        return $this->grandchildren()->one()->latestOfMany('id');
    }

    /**
     * Get the latest product in the category's child categories.
     */
    public function latestSubProduct(): HasOneThrough
    {
        return $this->hasOneThrough(Product::class, self::class, 'parent_id')->latestOfMany('id');
    }
}

class Product extends Model
{
    use SoftDeletes;

    public bool $timestamps = false;

    protected array $guarded = [];
}

class Article extends Model
{
    protected array $guarded = [];

    /**
     * Get the article's author.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
