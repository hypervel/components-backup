<?php

declare(strict_types=1);

namespace Hypervel\Contracts\Database;

use Hypervel\Database\Eloquent\Collection;
use Hypervel\Database\Eloquent\Model;

/**
 * Keep these properties in declaration order for stable serialized payloads.
 * PHP restores them by name, but writes them in declaration order.
 */
class ModelIdentifier
{
    // Hypervel has no useMorphMap(): a queued payload already names the job's class, so an alias for the
    // models inside it would protect nothing.

    /**
     * The class name of the model.
     *
     * @var null|class-string<Model>
     */
    public ?string $class;

    /**
     * The unique identifier of the model.
     *
     * This may be either a single ID or an array of IDs.
     */
    public mixed $id;

    /**
     * The relationships loaded on the model.
     *
     * @var array<int, string>
     */
    public array $relations;

    /**
     * The connection name of the model.
     */
    public ?string $connection;

    /**
     * The class name of the model collection.
     *
     * @var null|class-string<Collection<*, *>>
     */
    public ?string $collectionClass = null;

    /**
     * Create a new model identifier.
     *
     * @param null|class-string<Model> $class
     * @param mixed $id this may be either a single ID or an array of IDs
     * @param array<int, string> $relations the relationships loaded on the model
     * @param null|string $connection the connection name of the model
     */
    public function __construct(?string $class, mixed $id, array $relations, ?string $connection = null)
    {
        $this->class = $class;
        $this->id = $id;
        $this->relations = $relations;
        $this->connection = $connection;
    }

    /**
     * Specify the collection class that should be used when serializing / restoring collections.
     *
     * @param null|class-string<Collection<*, *>> $collectionClass
     * @return $this
     */
    public function useCollectionClass(?string $collectionClass): static
    {
        $this->collectionClass = $collectionClass;

        return $this;
    }

    /**
     * Get the fully-qualified class name of the Model.
     */
    public function getClass(): ?string
    {
        return $this->class;
    }
}
