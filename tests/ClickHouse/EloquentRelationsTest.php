<?php

declare(strict_types=1);

namespace Hypervel\Tests\ClickHouse;

use BadMethodCallException;
use Hypervel\ClickHouse\Connection;
use Hypervel\ClickHouse\Eloquent\Model;
use Hypervel\ClickHouse\Query\Builder;
use Hypervel\ClickHouse\Query\Grammar;
use Hypervel\ClickHouse\Query\Result;
use Hypervel\Database\ConnectionResolverInterface;
use Hypervel\Database\Eloquent\Model as BaseModel;
use Hypervel\Database\Query\Processors\Processor;
use Hypervel\Support\Collection;
use Hypervel\Tests\TestCase;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;
use JMac\Testing\Matching\Argument;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use UnitEnum;

class EloquentRelationsTest extends TestCase
{
    use VerifiesDoubles;

    #[DataProvider('unsupportedRelationHelpers')]
    public function testRelatedModelRejectsUniquenessHelpersEvenWithARelationalParent(string $relation, string $method): void
    {
        $connection = $this->connection();
        $connection->expects('selectResult')->never();
        $connection->expects('insertBatch')->never();
        $connection->expects('statementResult')->never();
        $parent = new RelationalClickHouseParent(['id' => 'parent']);
        $related = RelatedClickHouseEvent::class;
        $query = match ($relation) {
            'hasOne' => $parent->hasOne($related, 'parent_id'),
            'hasMany' => $parent->hasMany($related, 'parent_id'),
            'morphOne' => $parent->morphOne($related, 'parent_type', 'parent_id'),
            'morphMany' => $parent->morphMany($related, 'parent_type', 'parent_id'),
            'belongsToMany' => $parent->belongsToMany($related, 'parent_events', 'parent_id', 'event_id', relation: 'events'),
            'morphToMany' => $parent->morphToMany($related, 'parent_type', 'parent_events', 'parent_id', 'event_id', relation: 'events'),
        };
        $values = $method === 'updateOrCreate' ? [] : function (): never {
            $this->fail('Unsupported persistence must not evaluate application values.');
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ClickHouse does not enforce uniqueness');
        $query->{$method}(['id' => 'event'], $values);
    }

    public static function unsupportedRelationHelpers(): iterable
    {
        // REMOVED: the hasOneThrough and hasManyThrough cases - a through relation has no create form.
        foreach (['hasOne', 'hasMany', 'morphOne', 'morphMany', 'belongsToMany', 'morphToMany'] as $relation) {
            foreach (['firstOrCreate', 'createOrFirst', 'updateOrCreate'] as $method) {
                yield $relation . ' ' . $method => [$relation, $method];
            }
        }
    }

    public function testFirstOrNewStillAssignsTheRelatedForeignKeyWithoutInserting(): void
    {
        $connection = $this->connection();
        $connection->expects('selectResult')->returns(new Result(new Collection, [], 'missing'));
        $connection->expects('insertBatch')->never();
        $parent = new RelationalClickHouseParent(['id' => 'parent']);

        $event = $parent->hasMany(RelatedClickHouseEvent::class, 'parent_id')->firstOrNew(['id' => 'event'], ['tags' => ['api']]);

        $this->assertFalse($event->exists);
        $this->assertSame('analytics', $event->getConnectionName());
        $this->assertSame('parent', $event->parent_id);
        $this->assertSame(['api'], $event->tags);
    }

    public function testOrdinaryRelatedCreationRetainsCompositeAttributesAndTheForeignKey(): void
    {
        $connection = $this->connection();
        $connection->expects('insertBatch')->with(
            'insert into `events` (`id`, `parent_id`, `tags`) format JSONEachRow',
            ['id', 'parent_id', 'tags'],
            [['id' => 'event', 'parent_id' => 'parent', 'tags' => ['api']]],
            Argument::any(),
        )->returns(true);
        $parent = new RelationalClickHouseParent(['id' => 'parent']);

        $event = $parent->hasMany(RelatedClickHouseEvent::class, 'parent_id')->create(['tags' => ['api'], 'id' => 'event']);

        $this->assertTrue($event->exists);
        $this->assertSame('analytics', $event->getConnectionName());
        $this->assertSame('parent', $event->parent_id);
        $this->assertSame(['api'], $event->tags);
    }

    #[TestWith(['insertRows'])]
    #[TestWith(['insertRowsWithoutWaiting'])]
    #[TestWith(['insertFormat'])]
    public function testARelationDoesNotForwardAnInsertThatWouldNotLinkItsRows(string $method): void
    {
        $this->connection();
        $parent = new RelationalClickHouseParent(['id' => 'parent']);

        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage("::{$method}() does not exist: it would build or write a row that is not linked to the parent model.");

        $parent->hasMany(RelatedClickHouseEvent::class, 'parent_id')->{$method}([]);
    }

    protected function connection(): Connection
    {
        $connection = Double::for(Connection::class)->strict();
        $connection->allows('getTablePrefix')->returns('');
        $connection->allows('getDatabaseName')->returns('analytics');
        $connection->allows('getName')->returns('analytics');
        $connection->allows('getWritableName')->returns('analytics');
        $grammar = new Grammar($connection);
        $connection->allows('getQueryGrammar')->returns($grammar);
        $connection->allows('query')->resolves(fn () => new Builder($connection, $grammar, new Processor));
        $resolver = Double::for(ConnectionResolverInterface::class)->strict();
        $resolver->allows('connection')->with('analytics')->returns($connection);
        BaseModel::setConnectionResolver($resolver);

        return $connection;
    }
}

class RelationalClickHouseParent extends BaseModel
{
    public bool $timestamps = false;

    public bool $incrementing = false;

    protected string $keyType = 'string';

    protected UnitEnum|string|null $connection = 'relational';

    protected array $guarded = [];
}

class RelatedClickHouseEvent extends Model
{
    public bool $timestamps = false;

    protected UnitEnum|string|null $connection = 'analytics';

    protected ?string $table = 'events';

    protected array $guarded = [];
}
