<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\RemovedMethodRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/** @extends RuleTestCase<RemovedMethodRule> */
class RemovedMethodRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(RemovedMethodRule::class);
    }

    public function testRule(): void
    {
        $error = static fn (string $call, string $replacement, int $line): array => [
            "{$call}() is a Laravel method that Hypervel does not have.\n{$replacement}",
            $line,
        ];
        $formRequest = 'Query for the model with the validated input.';
        $hidden = 'A model always hides the same attributes. List them in $hidden, or return the model through an API resource.';
        $where = 'Dynamic where methods are not supported. Pass the column to where().';
        $factory = 'Dynamic relationship methods are not supported. Use has() and for().';
        $through = 'Dynamic through and has methods are not supported. Pass the relationships, as in through($this->cars())->has(fn (Car $car) => $car->owner()).';
        $with = "Dynamic with methods are not supported. Use with('name', \$value).";
        $quietly = 'Wrap the write in Model::withoutEvents(), as in Model::withoutEvents(fn () => $model->save()).';
        $orFail = 'Call save(), update() or delete(): each throws when the write fails. Wrap several writes in DB::transaction().';
        $has = "Every relationship filter starts with where: use whereHas(), whereDoesntHave(), whereHasMorph(), whereDoesntHaveMorph() and their orWhere forms, as in whereHas('comments', count: 3).";
        $builder = 'Hypervel\Database\Eloquent\Builder';
        $relations = 'Hypervel\Database\Eloquent\Relations';

        $this->analyse([__DIR__ . '/data/removed-methods.php'], [
            $error('App\User::makeHidden', $hidden, 31),
            $error('Hypervel\Database\Eloquent\Collection::makeVisible', $hidden, 32),
            $error('App\User::preventLazyLoading', 'Reading a relationship that is not loaded always throws. Load it with with(), load() or loadMissing().', 33),
            $error('App\User::shouldBeStrict', "Eloquent's strictness checks are always on. Remove the call.", 34),
            $error('App\User::preventSilentlyDiscardingAttributes', 'Filling an attribute that is not fillable always throws a MassAssignmentException. Remove the call.', 35),
            $error('App\User::preventAccessingMissingAttributes', 'Reading a missing attribute on a retrieved model always throws a MissingAttributeException. Remove the call, and report the exception from the exception handler.', 36),
            $error('App\User::destroy', 'Delete with a query, or fetch the models and call delete() or forceDelete() on each.', 37),
            $error('App\User::pushQuietly', 'Call save() on each model inside DB::transaction().', 38),
            $error('App\User::setPerPage', 'Pass the page size to paginate(), or set $perPage on the class.', 39),
            $error("{$builder}::findOr", 'find() returns null for a miss. Use find($id) ?? ...', 40),
            $error("{$relations}\\HasMany::firstOr", 'first() returns null for a miss. Use first() ?? ...', 41),
            $error('App\Post::findOrNew', 'Use find($id) ?? new Flight, with the model class.', 42),
            $error("{$builder}::findSole", 'Use whereKey($id)->sole().', 43),
            $error("{$builder}::scopes", 'Call each scope method on the query.', 44),
            $error("{$builder}::except", 'Use whereKeyNot(), which takes the same models.', 45),
            $error('Hypervel\Database\Query\Builder::findOr', 'find() returns null for a miss. Use find($id) ?? ...', 46),
            $error("{$relations}\\BelongsTo::withDefault", 'A relationship with no related model is null. Use the null-safe operator, as in $post->author?->name.', 47),
            $error("{$relations}\\BelongsTo::disassociate", 'Use dissociate().', 48),
            $error('Database\Factories\UserFactory::times', 'Use count().', 49),
            $error('Database\Factories\UserFactory::createOne', 'create() and make() build one model.', 50),
            $error('Hypervel\Database\Eloquent\Casts\Json::encodeUsing', 'Use a custom cast on the column that needs its own encoding.', 51),
            $error('RemovedMethods\ApiUser::token', 'Use currentAccessToken().', 52),
            $error("{$builder}::whereTitle", $where, 60),
            $error('App\Post::whereTitleAndBody', $where, 61),
            $error('Hypervel\Database\Query\Builder::whereEmail', $where, 62),
            $error('Database\Factories\UserFactory::hasPosts', $factory, 63),
            $error('Database\Factories\UserFactory::forAccount', $factory, 64),
            $error('App\User::throughPosts', $through, 65),
            $error('Hypervel\Database\Eloquent\PendingHasThroughRelationship::hasComments', $through, 66),
            $error('Hypervel\View\View::withTitle', $with, 67),
            $error('Hypervel\Http\RedirectResponse::withStatus', $with, 68),
            $error('App\Post::scopes', 'Call each scope method on the query.', 110),
            $error("{$builder}::whereRelation", "Pass a closure to whereHas() or orWhereHas(), as in whereHas('comments', fn (\$query) => \$query->where('approved', true)).", 119),
            $error('App\User::withWhereRelation', "Pass a closure to withWhereHas(), as in withWhereHas('comments', fn (\$query) => \$query->where('approved', true)).", 120),
            $error("{$relations}\\HasMany::orWhereDoesntHaveRelation", "Pass a closure to whereDoesntHave() or orWhereDoesntHave(), as in whereDoesntHave('comments', fn (\$query) => \$query->where('approved', true)).", 121),
            $error("{$builder}::whereMorphRelation", "Pass a closure to whereHasMorph() or orWhereHasMorph(), as in whereHasMorph('commentable', [Post::class], fn (\$query) => \$query->where('published', true)).", 122),
            $error('App\User::orWhereMorphDoesntHaveRelation', "Pass a closure to whereDoesntHaveMorph() or orWhereDoesntHaveMorph(), as in whereDoesntHaveMorph('commentable', [Post::class], fn (\$query) => \$query->where('published', true)).", 123),
            $error("{$relations}\\HasMany::chaperone", "Use inverse() with the name of the inverse relationship, as in inverse('post').", 131),
            $error("{$relations}\\HasMany::withoutChaperone", 'Use withoutInverse().', 132),
            $error('Hypervel\Foundation\Http\FormRequest::model', $formRequest, 137),
            $error('Hypervel\Foundation\Http\FormRequest::modelOrFail', $formRequest, 138),
            $error('Hypervel\Foundation\Http\FormRequest::models', $formRequest, 139),
            $error('Database\Factories\UserFactory::set', "Use state() with an array, as in state(['name' => \$value]).", 144),
            [
                "abort_if() is a Laravel function that Hypervel does not have.\nWrite the condition as an if statement that calls abort().",
                149,
            ],
            [
                "abort_unless() is a Laravel function that Hypervel does not have.\nWrite the condition as an if statement that calls abort().",
                150,
            ],
            $error('Hypervel\Contracts\Foundation\Application::abort', 'Call the abort() helper.', 151),
            $error('Hypervel\Support\Facades\App::abort', 'Call the abort() helper.', 152),
            $error('App\User::saveQuietly', $quietly, 161),
            $error("{$relations}\\HasMany::createQuietly", $quietly, 162),
            $error('Database\Factories\UserFactory::createManyQuietly', $quietly, 163),
            $error("{$builder}::has", $has, 164),
            $error('App\User::orDoesntHave', $has, 165),
            $error("{$relations}\\HasMany::hasMorph", $has, 166),
            $error("{$builder}::firstWhere", 'Use where(...)->first().', 167),
            $error("{$relations}\\BelongsToMany::syncWithoutDetaching", 'Pass detaching: false to sync() or syncOrFail(), as in sync($ids, detaching: false).', 168),
            $error("{$relations}\\HasMany::rawUpdate", 'Use withoutGlobalScopes()->update().', 169),
            $error('App\User::toPrettyJson', 'Use toJson(JSON_PRETTY_PRINT).', 170),
            $error('Database\Factories\UserFactory::lazy', 'Write the closure, as in fn () => $factory->create().', 171),
            $error('App\User::saveOrFail', $orFail, 172),
            $error('App\User::updateOrFail', $orFail, 173),
            $error('App\User::deleteOrFail', $orFail, 174),
            $error('Hypervel\Database\Eloquent\Casts\AsCollection::nullable', 'Null is always stored as SQL NULL. Name the cast without nullable().', 175),
            $error('Hypervel\Database\Eloquent\Casts\AsBinary::of', 'Name the format with uuid(), ulid() or bytes().', 176),
            $error('Hypervel\Support\BinaryCodec::register', 'Mark the column #[Binary] and convert its bytes in an Attribute accessor with a name of its own.', 177),
            $error("{$builder}::incrementOrCreate", 'Use firstOrCreate() and increment(), or upsert() for a counter in one query.', 178),
            $error("{$relations}\\HasMany::incrementOrCreate", 'Use firstOrCreate() and increment(), or upsert() for a counter in one query.', 179),
            $error('App\User::addGlobalScopes', 'List scope classes in #[ScopedBy] or register each named scope with addGlobalScope().', 180),
        ]);
    }

    public function testRouteModelBindingMethods(): void
    {
        $error = static fn (string $call, string $replacement, int $line): array => [
            "{$call}() is a Laravel method that Hypervel does not have.\n{$replacement}",
            $line,
        ];
        $query = 'There is no route model binding. Take the route value in the controller and query for the model, as in Post::query()->find($id) ?? abort(404).';
        $key = 'There is no route model binding. Query by the column in the controller, and pass the value to route(), as in route(\'posts.show\', $post->id).';

        $this->analyse([__DIR__ . '/data/removed-route-binding-methods.php'], [
            $error('RemovedRouteBindingMethods\PostController::authorizeResource', 'Authorize a fetched model in the controller action or in the form request.', 22),
            $error('Hypervel\Support\Facades\Route::bind', $query, 28),
            $error('Hypervel\Support\Facades\Route::model', $query, 29),
            $error('Hypervel\Routing\Router::substituteBindings', $query, 30),
            $error('Hypervel\Support\Facades\Route::scopeBindings', $query, 31),
            $error('Hypervel\Routing\Route::withTrashed', $query, 32),
            $error('Hypervel\Routing\Route::missing', $query, 33),
            $error('Hypervel\Routing\PendingResourceRegistration::scoped', $query, 34),
            $error('App\User::getRouteKey', $key, 35),
            $error('App\User::getRouteKeyName', $key, 36),
            $error('Hypervel\Http\Resources\Json\JsonResource::resolveRouteBinding', $key, 37),
            $error('Hypervel\Contracts\Routing\Registrar::softDeletableResources', $query, 38),
        ]);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-tests.neon'];
    }
}
