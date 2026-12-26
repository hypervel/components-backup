<?php

declare(strict_types=1);

namespace Hypervel\Ai\Support;

use Hypervel\Ai\AiManager;
use Hypervel\Container\Container;
use Hypervel\Database\Eloquent\Model;
use LogicException;

use function is_int;
use function is_string;

readonly class ConversationPartition
{
    /**
     * Create a resolved conversation partition.
     */
    public function __construct(
        public string $column,
        public int|string $value,
    ) {
    }

    /**
     * Resolve the configured column and the current operation's partition together.
     */
    public static function current(?string $writeTarget = null): ?self
    {
        $manager = Container::getInstance()->make(AiManager::class);
        $column = $manager->conversationPartitionColumn();

        if ($column === null) {
            return null;
        }

        $value = $manager->conversationPartition();

        if ($writeTarget !== null) {
            $manager->ensureConversationWriteAllowed($writeTarget);
        }

        // @phpstan-ignore argument.type (a partition column is set together with its resolver)
        return new self($column, $value);
    }

    /**
     * Reject a model that declares its columns without the partition column.
     *
     * Such a model could not hold the partition it is filtered and stamped by. The stock models
     * are that way on purpose: a partitioned application names models that declare the column.
     *
     * @param class-string<Model> $modelClass
     *
     * @throws LogicException
     */
    public static function ensureColumnIsDeclared(string $column, string $modelClass): void
    {
        $columns = $modelClass::columnMap();

        if ($columns !== null && ! isset($columns->kinds[$column])) {
            throw new LogicException(
                "Conversations are partitioned by [{$column}], which [{$modelClass}] does not declare. Use the classes Ai::conversationModel() and Ai::conversationMessageModel() name: the tenant models under tenancy, or the models you set in [ai.conversations.models], whose columns classes declare [{$column}].",
            );
        }
    }

    /**
     * Determine whether a value represents this partition.
     */
    public function matches(mixed $value): bool
    {
        return (is_int($value) || is_string($value))
            && (string) $value === (string) $this->value;
    }
}
