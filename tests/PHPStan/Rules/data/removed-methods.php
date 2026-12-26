<?php

declare(strict_types=1);

namespace RemovedMethods;

use App\Post;
use App\User;
use Hypervel\Contracts\Foundation\Application;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Casts\Json;
use Hypervel\Database\Eloquent\Collection;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Query\Builder as QueryBuilder;
use Hypervel\Foundation\Http\FormRequest;
use Hypervel\Http\RedirectResponse;
use Hypervel\Passport\HasApiTokens;
use Hypervel\Support\Facades\App;
use Hypervel\View\View;

/**
 * @param Builder<Post> $posts
 * @param Collection<int, User> $users
 * @param BelongsTo<User, Post> $author
 * @param HasMany<Post, User> $relation
 */
function testRemovedMethods(User $user, Builder $posts, Collection $users, BelongsTo $author, HasMany $relation, QueryBuilder $query, ApiUser $apiUser): void
{
    $user->makeHidden('email');
    $users->makeVisible('email');
    User::preventLazyLoading();
    User::shouldBeStrict();
    User::preventSilentlyDiscardingAttributes();
    User::preventAccessingMissingAttributes();
    User::destroy([1, 2]);
    $user->pushQuietly();
    $user->setPerPage(10);
    $posts->findOr(1, fn () => null);
    $relation->firstOr(fn () => null);
    Post::findOrNew(1);
    $posts->findSole(1);
    $posts->scopes(['active']);
    $posts->except($users);
    $query->findOr(1, fn () => null);
    $author->withDefault();
    $author->disassociate();
    User::factory()->times(3);
    User::factory()->createOne();
    Json::encodeUsing(fn () => '');
    $apiUser->token();
}

/**
 * @param Builder<Post> $posts
 */
function testRemovedDynamicMethods(User $user, Builder $posts, QueryBuilder $query, View $view, RedirectResponse $redirect): void
{
    $posts->whereTitle('First');
    Post::whereTitleAndBody('First', 'Text');
    $query->whereEmail('taylor@example.com');
    User::factory()->hasPosts(3);
    User::factory()->forAccount();
    $user->throughPosts();
    $user->through($user->mechanic())->hasComments();
    $view->withTitle('First');
    $redirect->withStatus('Saved');
}

/**
 * @param Builder<Post> $posts
 * @param Collection<int, User> $users
 */
function testEverythingElse(User $user, Builder $posts, Collection $users, QueryBuilder $query, View $view): void
{
    $posts->whereKeyNot($users);
    $posts->where('title', 'First');
    $query->whereIn('id', [1, 2]);
    $users->push($user);
    $users->toBase()->except([1]);
    User::factory()->has(Post::factory(), 'posts');
    $view->with('title', 'First');

    // PHPStan reports these as undefined methods, and nothing replaces them.
    $user->whereabouts();
    $posts->published();
    $user->token();
}

class ApiUser extends Model
{
    use HasApiTokens;
}

class Tagged extends Model
{
    /**
     * @param list<string> $names
     */
    public function scopes(array $names): static
    {
        return $this;
    }
}

function testUnions(Post|Tagged $either): void
{
    // Tagged declares scopes() itself, so only the model that would forward it to a query is reported.
    $either->scopes(['active']);
}

/**
 * @param Builder<Post> $posts
 * @param HasMany<Post, User> $relation
 */
function testRelationShortcuts(Builder $posts, HasMany $relation): void
{
    $posts->whereRelation('comments', 'approved', true);
    User::withWhereRelation('posts', 'published', true);
    $relation->orWhereDoesntHaveRelation('comments', 'approved', true);
    $posts->whereMorphRelation('commentable', [Post::class], 'published', true);
    User::orWhereMorphDoesntHaveRelation('commentable', [Post::class], 'published', true);
}

/**
 * @param HasMany<Post, User> $relation
 */
function testInverseNames(HasMany $relation): void
{
    $relation->chaperone('user');
    $relation->withoutChaperone();
}

function testFormRequestModels(FormRequest $request): void
{
    $request->model('user_id', User::class);
    $request->modelOrFail('user_id', User::class);
    $request->models('user_ids', User::class);
}

function testFactoryAttributes(): void
{
    User::factory()->set('name', 'Taylor');
}

function testAbortForms(Application $app, ?User $user): void
{
    abort_if($user === null, 404);
    \abort_unless($user !== null, 404);
    $app->abort(404);
    App::abort(404);
}

/**
 * @param Builder<Post> $posts
 * @param HasMany<Post, User> $relation
 */
function testSecondSpellings(User $user, Builder $posts, HasMany $relation): void
{
    $user->saveQuietly();
    $relation->createQuietly();
    User::factory()->createManyQuietly();
    $posts->has('comments');
    User::orDoesntHave('posts');
    $relation->hasMorph('commentable', [Post::class]);
    $posts->firstWhere('title', 'First');
    $user->roles()->syncWithoutDetaching([1]);
    $relation->rawUpdate(['title' => 'First']);
    $user->toPrettyJson();
    User::factory()->lazy();
    $user->saveOrFail();
    $user->updateOrFail(['name' => 'Taylor']);
    $user->deleteOrFail();
    \Hypervel\Database\Eloquent\Casts\AsCollection::nullable();
    \Hypervel\Database\Eloquent\Casts\AsBinary::of('hex');
    \Hypervel\Support\BinaryCodec::register('hex', bin2hex(...), hex2bin(...));
    $posts->incrementOrCreate(['title' => 'First'], 'votes');
    $relation->incrementOrCreate(['title' => 'First'], 'votes');
    User::addGlobalScopes(['active' => fn (Builder $query) => $query->where('active', true)]);
}
