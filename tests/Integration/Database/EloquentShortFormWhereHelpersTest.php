<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\EloquentShortFormWhereHelpersTest;

use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\HasManyThrough;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class EloquentShortFormWhereHelpersTest extends DatabaseTestCase
{
    /**
     * Define the test schema and seed rows.
     */
    protected function afterRefreshingDatabase(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('email');
        });

        Schema::create('countries', function (Blueprint $table): void {
            $table->increments('id');
        });

        Schema::create('teams', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });

        Schema::create('team_user', function (Blueprint $table): void {
            $table->unsignedInteger('team_id');
            $table->unsignedInteger('user_id');
            $table->string('invite_code');
        });

        Schema::create('posts', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('country_id');
            $table->string('title');
        });

        $country = Country::create();

        $admin = User::create(['email' => 'admin@example.com']);
        $admin->teams()->attach(Team::create(['name' => 'private'])->id, ['invite_code' => 'secret-invite']);
        $admin->posts()->create(['country_id' => $country->id, 'title' => 'secret-post']);

        User::create(['email' => 'user@example.com']);
    }

    // REMOVED: the whereRelation() and whereMorphRelation() assertions in the tests below - those methods and
    // their siblings are not supported in Hypervel. A closure passed to whereHas() calls where() itself.

    #[DataProvider('operatorLikeValuesProvider')]
    public function testShortFormWhereHelpersTreatSecondArgumentAsValue(string $value): void
    {
        $admin = User::where('email', 'admin@example.com')->first();

        $this->assertSame(0, $admin->teams()->wherePivot('invite_code', $value)->count());
        $this->assertSame(0, $admin->teams()->where('teams.id', 0)->orWherePivot('invite_code', $value)->count());
        $this->assertNull($admin->teams()->where('name', $value)->first());

        // The pivot conditions are also applied to pivot table queries...
        $this->assertSame(0, $admin->teams()->wherePivot('invite_code', $value)->detachAll());
        $this->assertSame(1, $admin->teams()->count());

        $country = Country::first();

        $this->assertNull($country->users()->where('email', $value)->first());

        $this->assertSame(2, User::whereNot('email', $value)->count());
        $this->assertSame(2, User::where('id', 0)->orWhereNot('email', $value)->count());
    }

    /**
     * Provide operator-like string values for short-form where helpers.
     */
    public static function operatorLikeValuesProvider(): array
    {
        return [
            '<>' => ['<>'],
            '!=' => ['!='],
            '=' => ['='],
            '<=>' => ['<=>'],
            '>' => ['>'],
            'like' => ['like'],
        ];
    }

    public function testShortFormHelpersStillMatchTheGivenValue(): void
    {
        $admin = User::where('email', 'admin@example.com')->first();

        $this->assertSame('private', $admin->teams()->wherePivot('invite_code', 'secret-invite')->value('name'));
        $this->assertSame('private', $admin->teams()->where('name', 'private')->first()->name);
        $this->assertSame('admin@example.com', Country::first()->users()->where('email', 'admin@example.com')->first()->email);
        $this->assertSame(1, User::whereNot('email', 'admin@example.com')->count());
    }

    public function testExplicitOperatorFormIsUnchanged(): void
    {
        $admin = User::where('email', 'admin@example.com')->first();

        $this->assertSame(1, $admin->teams()->wherePivot('invite_code', '!=', 'other')->count());
        $this->assertSame(1, User::whereNot('email', 'like', 'admin%')->count());
    }
}

class User extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];

    /**
     * Get the user's teams.
     */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)->withPivot('invite_code');
    }

    /**
     * Get the user's posts.
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }
}

class Team extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];
}

class Post extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];
}

class Country extends Model
{
    public bool $timestamps = false;

    protected array $guarded = [];

    /**
     * Get the country's users through posts.
     */
    public function users(): HasManyThrough
    {
        return $this->hasManyThrough(User::class, Post::class, 'country_id', 'id', 'id', 'user_id');
    }
}
