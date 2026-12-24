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
        $builder = 'Hypervel\Database\Eloquent\Builder';
        $relations = 'Hypervel\Database\Eloquent\Relations';

        $this->analyse([__DIR__ . '/data/removed-methods.php'], [
            $error('App\User::makeHidden', $hidden, 29),
            $error('Hypervel\Database\Eloquent\Collection::makeVisible', $hidden, 30),
            $error('App\User::preventLazyLoading', 'Reading a relationship that is not loaded always throws. Load it with with(), load() or loadMissing().', 31),
            $error('App\User::shouldBeStrict', "Eloquent's strictness checks are always on. Remove the call.", 32),
            $error('App\User::preventSilentlyDiscardingAttributes', 'Filling an attribute that is not fillable always throws a MassAssignmentException. Remove the call.', 33),
            $error('App\User::preventAccessingMissingAttributes', 'Reading a missing attribute on a retrieved model always throws a MissingAttributeException. Remove the call, and report the exception from the exception handler.', 34),
            $error('App\User::destroy', 'Delete with a query, or fetch the models and call delete() or forceDelete() on each.', 35),
            $error('App\User::pushQuietly', 'Call save() on each model inside DB::transaction().', 36),
            $error('App\User::setPerPage', 'Pass the page size to paginate(), or set $perPage on the class.', 37),
            $error("{$builder}::findOr", 'find() returns null for a miss. Use find($id) ?? ...', 38),
            $error("{$relations}\\HasMany::firstOr", 'first() returns null for a miss. Use first() ?? ...', 39),
            $error('App\Post::findOrNew', 'Use find($id) ?? new Flight, with the model class.', 40),
            $error("{$builder}::findSole", 'Use whereKey($id)->sole().', 41),
            $error("{$builder}::scopes", 'Call each scope method on the query.', 42),
            $error("{$builder}::except", 'Use whereKeyNot(), which takes the same models.', 43),
            $error('Hypervel\Database\Query\Builder::findOr', 'find() returns null for a miss. Use find($id) ?? ...', 44),
            $error("{$relations}\\BelongsTo::withDefault", 'A relationship with no related model is null. Use the null-safe operator, as in $post->author?->name.', 45),
            $error("{$relations}\\BelongsTo::disassociate", 'Use dissociate().', 46),
            $error('Database\Factories\UserFactory::times', 'Use count().', 47),
            $error('Database\Factories\UserFactory::createOne', 'create(), createQuietly() and make() build one model.', 48),
            $error('Hypervel\Database\Eloquent\Casts\Json::encodeUsing', 'Use a custom cast on the column that needs its own encoding.', 49),
            $error('RemovedMethods\ApiUser::token', 'Use currentAccessToken().', 50),
            $error("{$builder}::whereTitle", $where, 58),
            $error('App\Post::whereTitleAndBody', $where, 59),
            $error('Hypervel\Database\Query\Builder::whereEmail', $where, 60),
            $error('Database\Factories\UserFactory::hasPosts', $factory, 61),
            $error('Database\Factories\UserFactory::forAccount', $factory, 62),
            $error('App\User::throughPosts', $through, 63),
            $error('Hypervel\Database\Eloquent\PendingHasThroughRelationship::hasComments', $through, 64),
            $error('Hypervel\View\View::withTitle', $with, 65),
            $error('Hypervel\Http\RedirectResponse::withStatus', $with, 66),
            $error('App\Post::scopes', 'Call each scope method on the query.', 108),
            $error("{$builder}::whereRelation", "Pass a closure to whereHas() or orWhereHas(), as in whereHas('comments', fn (\$query) => \$query->where('approved', true)).", 117),
            $error('App\User::withWhereRelation', "Pass a closure to withWhereHas(), as in withWhereHas('comments', fn (\$query) => \$query->where('approved', true)).", 118),
            $error("{$relations}\\HasMany::orWhereDoesntHaveRelation", "Pass a closure to whereDoesntHave() or orWhereDoesntHave(), as in whereDoesntHave('comments', fn (\$query) => \$query->where('approved', true)).", 119),
            $error("{$builder}::whereMorphRelation", "Pass a closure to whereHasMorph() or orWhereHasMorph(), as in whereHasMorph('commentable', [Post::class], fn (\$query) => \$query->where('published', true)).", 120),
            $error('App\User::orWhereMorphDoesntHaveRelation', "Pass a closure to whereDoesntHaveMorph() or orWhereDoesntHaveMorph(), as in whereDoesntHaveMorph('commentable', [Post::class], fn (\$query) => \$query->where('published', true)).", 121),
            $error("{$relations}\\HasMany::chaperone", "Use inverse() with the name of the inverse relationship, as in inverse('post').", 129),
            $error("{$relations}\\HasMany::withoutChaperone", 'Use withoutInverse().', 130),
            $error('Hypervel\Foundation\Http\FormRequest::model', $formRequest, 135),
            $error('Hypervel\Foundation\Http\FormRequest::modelOrFail', $formRequest, 136),
            $error('Hypervel\Foundation\Http\FormRequest::models', $formRequest, 137),
            $error('Database\Factories\UserFactory::set', "Use state() with an array, as in state(['name' => \$value]).", 142),
        ]);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-tests.neon'];
    }
}
