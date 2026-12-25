<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent;

use Hypervel\Contracts\Debug\ExceptionHandler;
use Hypervel\Contracts\Events\Dispatcher;
use Hypervel\Coroutine\Coroutine;
use Hypervel\Database\Events\ModelsPruned;
use Throwable;

trait Prunable
{
    /**
     * Prune all prunable models in the database.
     *
     * @throws Throwable
     */
    public function pruneAll(int $chunkSize = 1000): int
    {
        $total = 0;
        $events = null;

        $this->prunable()
            ->when(static::isSoftDeletable(), function ($query) {
                $query->withTrashed();
            })->chunkById($chunkSize, function ($models) use (&$events, &$total) {
                $models->each(function ($model) use (&$total) {
                    try {
                        $model->prune();

                        ++$total;
                    } catch (Throwable $e) {
                        if (Coroutine::causedByCancellation($e)) {
                            throw $e;
                        }

                        app(ExceptionHandler::class)->report($e);
                    }
                });

                $events ??= app(Dispatcher::class);

                if ($events->hasListeners(ModelsPruned::class)) {
                    $events->dispatch(new ModelsPruned(static::class, $total));
                }
            });

        return $total;
    }

    /**
     * Get the prunable model query.
     *
     * Unlike Laravel, the method is abstract, so a model that leaves it out fails when its class
     * is loaded and not when it is first pruned.
     *
     * @return Builder<static>
     */
    abstract public function prunable(): Builder;

    /**
     * Prune the model in the database.
     */
    public function prune(): void
    {
        $this->pruning();

        $this->forceDelete();
    }

    /**
     * Prepare the model for pruning.
     */
    protected function pruning(): void
    {
    }
}
