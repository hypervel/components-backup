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
        $hidden = 'A model always hides the same attributes. List them in $hidden, or return the model through an API resource.';
        $where = 'Dynamic where methods are not supported. Pass the column to where().';
        $factory = 'Dynamic relationship methods are not supported. Use has() and for().';
        $through = "Dynamic through and has methods are not supported. Name the relationships, as in through('cars')->has('owner').";
        $with = "Dynamic with methods are not supported. Use with('name', \$value).";
        $builder = 'Hypervel\Database\Eloquent\Builder';
        $relations = 'Hypervel\Database\Eloquent\Relations';

        $this->analyse([__DIR__ . '/data/removed-methods.php'], [
            $error('App\User::makeHidden', $hidden, 28),
            $error('Hypervel\Database\Eloquent\Collection::makeVisible', $hidden, 29),
            $error('App\User::preventLazyLoading', 'Reading a relationship that is not loaded always throws. Load it with with(), load() or loadMissing().', 30),
            $error('App\User::shouldBeStrict', "Eloquent's strictness checks are always on. Remove the call.", 31),
            $error('App\User::preventSilentlyDiscardingAttributes', 'Filling an attribute that is not fillable always throws a MassAssignmentException. Remove the call.', 32),
            $error('App\User::preventAccessingMissingAttributes', 'Reading a missing attribute on a retrieved model always throws a MissingAttributeException. Remove the call, and report the exception from the exception handler.', 33),
            $error('App\User::destroy', 'Delete with a query, or fetch the models and call delete() or forceDelete() on each.', 34),
            $error('App\User::pushQuietly', 'Call save() on each model inside DB::transaction().', 35),
            $error('App\User::setPerPage', 'Pass the page size to paginate(), or set $perPage on the class.', 36),
            $error("{$builder}::findOr", 'find() returns null for a miss. Use find($id) ?? ...', 37),
            $error("{$relations}\\HasMany::firstOr", 'first() returns null for a miss. Use first() ?? ...', 38),
            $error('App\Post::findOrNew', 'Use find($id) ?? new Flight, with the model class.', 39),
            $error("{$builder}::findSole", 'Use whereKey($id)->sole().', 40),
            $error("{$builder}::scopes", 'Call each scope method on the query.', 41),
            $error("{$builder}::except", 'Use whereKeyNot(), which takes the same models.', 42),
            $error('Hypervel\Database\Query\Builder::findOr', 'find() returns null for a miss. Use find($id) ?? ...', 43),
            $error("{$relations}\\BelongsTo::withDefault", 'A relationship with no related model is null. Use the null-safe operator, as in $post->author?->name.', 44),
            $error("{$relations}\\BelongsTo::disassociate", 'Use dissociate().', 45),
            $error('Database\Factories\UserFactory::times', 'Use count().', 46),
            $error('Database\Factories\UserFactory::createOne', 'create(), createQuietly() and make() build one model.', 47),
            $error('Hypervel\Database\Eloquent\Casts\Json::encodeUsing', 'Use a custom cast on the column that needs its own encoding.', 48),
            $error('RemovedMethods\ApiUser::token', 'Use currentAccessToken().', 49),
            $error("{$builder}::whereTitle", $where, 57),
            $error('App\Post::whereTitleAndBody', $where, 58),
            $error('Hypervel\Database\Query\Builder::whereEmail', $where, 59),
            $error('Database\Factories\UserFactory::hasPosts', $factory, 60),
            $error('Database\Factories\UserFactory::forAccount', $factory, 61),
            $error('App\User::throughPosts', $through, 62),
            $error('Hypervel\Database\Eloquent\PendingHasThroughRelationship::hasComments', $through, 63),
            $error('Hypervel\View\View::withTitle', $with, 64),
            $error('Hypervel\Http\RedirectResponse::withStatus', $with, 65),
            $error('App\Post::scopes', 'Call each scope method on the query.', 107),
        ]);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-tests.neon'];
    }
}
