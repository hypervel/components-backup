<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Rules;

use Hypervel\Database\Eloquent\Builder as EloquentBuilder;
use Hypervel\Database\Eloquent\Casts\Json;
use Hypervel\Database\Eloquent\Collection as EloquentCollection;
use Hypervel\Database\Eloquent\Factories\Factory;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\PendingHasThroughRelationship;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\Relation;
use Hypervel\Database\Query\Builder as QueryBuilder;
use Hypervel\Foundation\Http\FormRequest;
use Hypervel\Http\RedirectResponse;
use Hypervel\Mail\Mailable;
use Hypervel\Passport\HasApiTokens;
use Hypervel\View\View;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\RegisteredRule;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

use function array_any;
use function array_values;
use function ctype_upper;
use function in_array;
use function sprintf;
use function str_starts_with;
use function strlen;
use function strtolower;

/**
 * Report a call to a Laravel method that Hypervel removed, with what to use instead.
 *
 * PHPStan reports such a call as an undefined method, which does not say what replaces it. A method the
 * class does have, such as a macro or a scope of the same name, is never reported.
 *
 * @implements Rule<CallLike>
 */
#[RegisteredRule(level: 0)]
class RemovedMethodRule implements Rule
{
    /**
     * The removed methods: the classes or traits they were on, their names in lowercase, and the replacement.
     *
     * @var list<array{list<string>, list<string>, string}>
     */
    private const array METHODS = [
        [
            [Model::class, EloquentCollection::class],
            ['makehidden', 'makevisible', 'makehiddenif', 'makevisibleif', 'sethidden', 'setvisible', 'mergehidden', 'mergevisible', 'getvisible'],
            'A model always hides the same attributes. List them in $hidden, or return the model through an API resource.',
        ],
        [
            [Model::class, EloquentCollection::class],
            [
                'preventlazyloading', 'preventslazyloading', 'handlelazyloadingviolationusing', 'automaticallyeagerloadrelationships',
                'isautomaticallyeagerloadingrelationships', 'withoutautomaticallyeagerloadingrelationships', 'withrelationshipautoloading',
                'autoloadrelationsusing',
            ],
            'Reading a relationship that is not loaded always throws. Load it with with(), load() or loadMissing().',
        ],
        [[Model::class], ['shouldbestrict'], "Eloquent's strictness checks are always on. Remove the call."],
        [
            [Model::class],
            ['preventsilentlydiscardingattributes', 'preventssilentlydiscardingattributes', 'handlediscardedattributeviolationusing', 'totallyguarded'],
            'Filling an attribute that is not fillable always throws a MassAssignmentException. Remove the call.',
        ],
        [
            [Model::class],
            ['preventaccessingmissingattributes', 'preventsaccessingmissingattributes', 'handlemissingattributeviolationusing'],
            'Reading a missing attribute on a retrieved model always throws a MissingAttributeException. Remove the call, and report the exception from the exception handler.',
        ],
        [[Model::class], ['escapewhencastingtostring'], 'A model cannot be used as a string. Call toJson().'],
        [[Model::class], ['destroy', 'forcedestroy'], 'Delete with a query, or fetch the models and call delete() or forceDelete() on each.'],
        [[Model::class], ['push', 'pushquietly'], 'Call save() on each model inside DB::transaction().'],
        [[Model::class], ['setperpage'], 'Pass the page size to paginate(), or set $perPage on the class.'],
        [
            [Model::class],
            ['setobservableevents', 'addobservableevents', 'removeobservableevents'],
            'Dispatch an event class from a model hook or an observer.',
        ],
        [[Model::class], ['setallglobalscopes'], 'Register scopes with addGlobalScope().'],
        [
            [EloquentBuilder::class, Relation::class, Model::class, QueryBuilder::class],
            ['findor'],
            'find() returns null for a miss. Use find($id) ?? ...',
        ],
        [[EloquentBuilder::class, Relation::class, Model::class], ['firstor'], 'first() returns null for a miss. Use first() ?? ...'],
        [[EloquentBuilder::class, Relation::class, Model::class], ['findornew'], 'Use find($id) ?? new Flight, with the model class.'],
        [[EloquentBuilder::class, Relation::class, Model::class], ['findsole'], 'Use whereKey($id)->sole().'],
        [[EloquentBuilder::class, Relation::class, Model::class], ['scopes'], 'Call each scope method on the query.'],
        // A model has its own except(), for attributes.
        [[EloquentBuilder::class, Relation::class], ['except'], 'Use whereKeyNot(), which takes the same models.'],
        [
            [EloquentBuilder::class],
            ['ondelete', 'getmacro', 'hasmacro'],
            "Put a model's query methods on its builder class, or register a macro for every builder with the static Builder::macro().",
        ],
        [
            [EloquentBuilder::class, Relation::class, Model::class],
            ['whererelation', 'orwhererelation'],
            "Pass a closure to whereHas() or orWhereHas(), as in whereHas('comments', fn (\$query) => \$query->where('approved', true)).",
        ],
        [
            [EloquentBuilder::class, Relation::class, Model::class],
            ['withwhererelation'],
            "Pass a closure to withWhereHas(), as in withWhereHas('comments', fn (\$query) => \$query->where('approved', true)).",
        ],
        [
            [EloquentBuilder::class, Relation::class, Model::class],
            ['wheredoesnthaverelation', 'orwheredoesnthaverelation'],
            "Pass a closure to whereDoesntHave() or orWhereDoesntHave(), as in whereDoesntHave('comments', fn (\$query) => \$query->where('approved', true)).",
        ],
        [
            [EloquentBuilder::class, Relation::class, Model::class],
            ['wheremorphrelation', 'orwheremorphrelation'],
            "Pass a closure to whereHasMorph() or orWhereHasMorph(), as in whereHasMorph('commentable', [Post::class], fn (\$query) => \$query->where('published', true)).",
        ],
        [
            [EloquentBuilder::class, Relation::class, Model::class],
            ['wheremorphdoesnthaverelation', 'orwheremorphdoesnthaverelation'],
            "Pass a closure to whereDoesntHaveMorph() or orWhereDoesntHaveMorph(), as in whereDoesntHaveMorph('commentable', [Post::class], fn (\$query) => \$query->where('published', true)).",
        ],
        [
            [Relation::class],
            ['withdefault'],
            'A relationship with no related model is null. Use the null-safe operator, as in $post->author?->name.',
        ],
        [[BelongsTo::class], ['disassociate'], 'Use dissociate().'],
        [[Relation::class], ['chaperone'], "Use inverse() with the name of the inverse relationship, as in inverse('post')."],
        [[Relation::class], ['withoutchaperone'], 'Use withoutInverse().'],
        [[Factory::class], ['times'], 'Use count().'],
        [[Factory::class], ['set'], 'Use state() with an array, as in state([\'name\' => $value]).'],
        [
            [Factory::class],
            ['createone', 'createonequietly', 'makeone'],
            'create(), createQuietly() and make() build one model.',
        ],
        [
            [Factory::class],
            ['expandrelationshipsbydefault', 'dontexpandrelationshipsbydefault'],
            'Call withoutParents() on the factory.',
        ],
        [[Json::class], ['encodeusing', 'decodeusing'], 'Use a custom cast on the column that needs its own encoding.'],
        [[HasApiTokens::class], ['token'], 'Use currentAccessToken().'],
        [[FormRequest::class], ['model', 'modelorfail', 'models'], 'Query for the model with the validated input.'],
    ];

    private const string THROUGH_REPLACEMENT = 'Dynamic through and has methods are not supported. Pass the relationships, as in through($this->cars())->has(fn (Car $car) => $car->owner()).';

    /**
     * The removed families of dynamic methods: the classes they were on, their name prefixes, and the replacement.
     *
     * @var list<array{list<string>, list<string>, string}>
     */
    private const array DYNAMIC_METHODS = [
        [
            [EloquentBuilder::class, Relation::class, Model::class, QueryBuilder::class],
            ['where'],
            'Dynamic where methods are not supported. Pass the column to where().',
        ],
        [[Factory::class], ['has', 'for'], 'Dynamic relationship methods are not supported. Use has() and for().'],
        [[Model::class], ['through'], self::THROUGH_REPLACEMENT],
        [[PendingHasThroughRelationship::class], ['has'], self::THROUGH_REPLACEMENT],
        [
            [View::class, RedirectResponse::class, Mailable::class],
            ['with'],
            "Dynamic with methods are not supported. Use with('name', \$value).",
        ],
    ];

    /**
     * Create a new removed method rule instance.
     */
    public function __construct(
        private ModelRuleHelper $modelRuleHelper,
    ) {
    }

    /**
     * Get the node type the rule checks.
     */
    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * Report the call when its method is one Hypervel removed from every class it can run on.
     *
     * @param CallLike $node
     *
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! ($node instanceof MethodCall || $node instanceof StaticCall) || ! $node->name instanceof Identifier) {
            return [];
        }

        $method = $node->name->toString();
        $callerType = $this->modelRuleHelper->callerType($node, $scope);

        // PHPStan answers "maybe" for a class that can be extended, since a subclass could add the method.
        if ($callerType->hasMethod($method)->yes()) {
            return [];
        }

        $errors = [];

        foreach ($callerType->getObjectClassReflections() as $class) {
            // In a union, a class that declares the method itself is not calling the removed one.
            if ($class->hasMethod($method)) {
                continue;
            }

            $replacement = $this->replacementFor($class, $method);

            if ($replacement === null) {
                return [];
            }

            // The guidance goes in the message rather than a tip, because several output formats drop tips.
            $errors[$class->getName()] = RuleErrorBuilder::message(sprintf(
                "%s::%s() is a Laravel method that Hypervel does not have.\n%s",
                $class->getName(),
                $method,
                $replacement,
            ))->identifier('hypervel.removedMethod')->build();
        }

        return array_values($errors);
    }

    /**
     * Return what replaces the removed method on the class, or null when it is not a removed method.
     */
    private function replacementFor(ClassReflection $class, string $method): ?string
    {
        $name = strtolower($method);

        foreach (self::METHODS as [$receivers, $methods, $replacement]) {
            if (in_array($name, $methods, true) && $this->isReceiver($class, $receivers)) {
                return $replacement;
            }
        }

        foreach (self::DYNAMIC_METHODS as [$receivers, $prefixes, $replacement]) {
            // Laravel read the rest of the name as a column or relationship, so it starts with a capital.
            $matches = array_any($prefixes, static fn (string $prefix): bool => str_starts_with($method, $prefix)
                && ctype_upper($method[strlen($prefix)] ?? ''));

            if ($matches && $this->isReceiver($class, $receivers)) {
                return $replacement;
            }
        }

        return null;
    }

    /**
     * Determine whether the class is, extends or uses one of the given classes and traits.
     *
     * @param list<string> $receivers
     */
    private function isReceiver(ClassReflection $class, array $receivers): bool
    {
        // hasTraitUse() does not see a trait that a parent class uses through another trait.
        $traits = $class->getTraits(true);

        return array_any($receivers, static fn (string $receiver): bool => $class->is($receiver) || isset($traits[$receiver]));
    }
}
