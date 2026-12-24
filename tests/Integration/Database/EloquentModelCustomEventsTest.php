<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\EloquentModelCustomEventsTest;

use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\Event;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;

class EloquentModelCustomEventsTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Event::listen(CustomEvent::class, function () {
            $_SERVER['fired_event'] = true;
        });
    }

    protected function afterRefreshingDatabase(): void
    {
        Schema::create('test_model1', function (Blueprint $table) {
            $table->increments('id');
        });
    }

    public function testFlushListenersClearsCustomEvents(): void
    {
        $_SERVER['fired_event'] = false;

        TestModel1::flushEventListeners();

        TestModel1::create();

        $this->assertFalse($_SERVER['fired_event']);
    }

    public function testCustomEventListenersAreFired(): void
    {
        $_SERVER['fired_event'] = false;

        TestModel1::create();

        $this->assertTrue($_SERVER['fired_event']);
    }

    // REMOVED: testAddObservableEventFromTrait - a model cannot add observable event names.
}

class TestModel1 extends Model
{
    public array $dispatchesEvents = ['created' => CustomEvent::class];

    public ?string $table = 'test_model1';

    public bool $timestamps = false;

    protected array $guarded = [];
}

class CustomEvent
{
}
