<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database\EloquentBinaryColumnsTest;

use Hypervel\Database\BinaryParameter;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Collection;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Binary;
use Hypervel\Database\Eloquent\Columns\BinaryUlid;
use Hypervel\Database\Eloquent\Columns\BinaryUuid;
use Hypervel\Database\Eloquent\Columns\DatabaseDefault;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\Uuid;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\ModelNotFoundException;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\DB;
use Hypervel\Support\Facades\Schema;
use Hypervel\Support\Str;
use Hypervel\Tests\Integration\Database\DatabaseTestCase;

use function array_push;
use function hex2bin;
use function str_replace;
use function strtoupper;
use function substr;

class EloquentBinaryColumnsTest extends DatabaseTestCase
{
    private const array IDS = [
        '00000000-0000-0000-0000-000000000001',
        '00000000-0000-0000-0000-00000000000a',
        '00000000-0000-0000-0000-00000000000b',
    ];

    protected function afterRefreshingDatabase(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->binary('id', length: 16, fixed: true)->primary();
            $table->binary('public_id', length: 16, fixed: true)->nullable();
            $table->binary('digest')->nullable();
            $table->string('name');
            $table->integer('readings')->default(0);
        });
    }

    public function testBinaryColumnsAreStoredAsBytesAndFoundByText(): void
    {
        $device = Device::query()->create(['name' => 'sensor']);
        $device->public_id = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
        $device->digest = "\x00\xff\x80";
        $device->save();

        $this->assertTrue(Str::isUuid($device->id));
        $this->assertTrue(DB::table('devices')->where('id', new BinaryParameter(hex2bin(str_replace('-', '', $device->id))))->exists());

        $found = Device::query()->find(strtoupper($device->id));

        $this->assertSame($device->id, $found->id);
        $this->assertSame('01ARZ3NDEKTSV4RRFFQ69G5FAV', $found->public_id);
        $this->assertSame("\x00\xff\x80", $found->digest);
        $this->assertSame(0, $found->readings);

        // Writing back what was read changes nothing, on a database that returns the bytes as a stream too.
        $found->id = $device->id;
        $found->digest = "\x00\xff\x80";

        $this->assertFalse($found->isDirty());

        $found->digest = "\x01";
        $found->save();
        $found->increment('readings', 2, ['public_id' => '01BX5ZZKBKACTAV9WEVGEMMVRZ']);

        $fresh = $device->fresh();

        $this->assertSame("\x01", $fresh->digest);
        $this->assertSame('01BX5ZZKBKACTAV9WEVGEMMVRZ', $fresh->public_id);
        $this->assertSame(2, $fresh->readings);

        $this->assertNull(Device::query()->find('not-a-uuid'));
        $this->assertSame('sensor', Device::query()->whereKey(new BinaryParameter(hex2bin(str_replace('-', '', $device->id))))->sole()->name);
        $this->assertTrue((new Device)->newQueryForRestoration($device->getQueueableId())->exists());
        $this->assertFalse(Device::query()->whereKeyNot($device->id)->exists());

        $fresh->delete();

        $this->assertNull(Device::query()->find($device->id));
    }

    public function testManyBinaryKeysAreFoundByText(): void
    {
        [$first, $second] = $this->devices();

        $this->assertSame(
            [self::IDS[0], self::IDS[1]],
            Device::query()->findMany([self::IDS[0], strtoupper(self::IDS[1]), 'not-a-uuid'])->modelKeys(),
        );

        // One key written twice, and a model beside its own key, name one row.
        $this->assertCount(1, Device::query()->findManyOrFail([$first->id, strtoupper($first->id)]));
        $this->assertCount(1, Device::query()->findManyOrFail([$first, $first->id]));
        $this->assertCount(2, Device::query()->findManyOrFail([$first->id, $second->id], ['name']));

        $missing = 'ffffffff-ffff-ffff-ffff-ffffffffffff';

        try {
            Device::query()->findManyOrFail([$first->id, $missing]);
            $this->fail('The missing key was not reported.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame([1 => $missing], $exception->getIds());
        }

        $this->expectException(ModelNotFoundException::class);

        // The rows carry no key to compare, and a value that cannot be a key found none of them.
        Device::query()->findManyOrFail([$first->id, 'not-a-uuid'], ['name']);
    }

    public function testBinaryKeysCanBePluckedAndPaged(): void
    {
        $this->devices();

        $this->assertSame(self::IDS, Device::query()->orderBy('id')->pluck('id')->all());
        $this->assertSame(["\x01", "\x0a", "\x0b"], Device::query()->orderBy('id')->pluck('digest')->all());

        $chunked = [];

        Device::query()->chunkById(2, function (Collection $devices) use (&$chunked): void {
            array_push($chunked, ...$devices->modelKeys());
        });

        $this->assertSame(self::IDS, $chunked);

        $first = Device::query()->orderBy('id')->cursorPaginate(2);
        $next = Device::query()->orderBy('id')->cursorPaginate(2, cursor: $first->nextCursor()->encode());

        $this->assertSame([self::IDS[2]], $next->pluck('id')->all());
    }

    /**
     * Store one device for each of the test's ids.
     *
     * @return list<Device>
     */
    private function devices(): array
    {
        $devices = [];

        foreach (self::IDS as $id) {
            $devices[] = Device::query()->forceCreate(['id' => $id, 'name' => $id, 'digest' => hex2bin(substr($id, -2))]);
        }

        return $devices;
    }
}

class DeviceColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    #[BinaryUuid]
    public string $id;

    #[BinaryUlid]
    public ?string $public_id;

    #[Binary]
    public ?string $digest;

    #[Fillable]
    public string $name;

    #[DatabaseDefault]
    public int $readings;
}

#[UseColumns(DeviceColumns::class)]
class Device extends Model
{
    protected ?string $table = 'devices';
}
