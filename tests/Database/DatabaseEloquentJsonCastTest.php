<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database;

use Hypervel\Contracts\Encryption\Encrypter;
use Hypervel\Contracts\Support\Arrayable;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Casts\ArrayObject;
use Hypervel\Database\Eloquent\Casts\AsArrayObject;
use Hypervel\Database\Eloquent\Casts\AsCollection;
use Hypervel\Database\Eloquent\Casts\AsEncryptedArrayObject;
use Hypervel\Database\Eloquent\Casts\AsEncryptedCollection;
use Hypervel\Database\Eloquent\Casts\AsEnumArrayObject;
use Hypervel\Database\Eloquent\Casts\AsEnumCollection;
use Hypervel\Database\Eloquent\Casts\AsFluent;
use Hypervel\Database\Eloquent\Casts\Json;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Cast;
use Hypervel\Database\Eloquent\Columns\Encrypted;
use Hypervel\Database\Eloquent\JsonEncodingException;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Http\Resources\Json\JsonResource;
use Hypervel\Support\Collection;
use Hypervel\Support\Facades\Crypt;
use Hypervel\Support\Fluent;
use Hypervel\Testbench\TestCase;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;
use JsonException;

class DatabaseEloquentJsonCastTest extends TestCase
{
    use VerifiesDoubles;

    public function testPrimitiveJsonCastRoundTripsAtTheMaximumNestingDepth(): void
    {
        $value = $this->nestedValue(512);
        $model = new JsonCastModel;

        $model->payload = $value;

        $this->assertSame($value, $model->payload);
    }

    public function testPrimitiveJsonCastRejectsOneLevelOverWithModelContext(): void
    {
        $model = new JsonCastModel;

        $this->assertThrows(
            fn () => $model->payload = $this->nestedValue(513),
            JsonEncodingException::class,
            'Unable to encode attribute [payload] for model [' . JsonCastModel::class . ']',
        );
    }

    public function testDefaultDecoderDistinguishesNullEmptyAndMalformedJson(): void
    {
        $this->assertNull(Json::decode('null'));
        $this->assertNull(Json::decode(''));
        $this->assertThrows(fn () => Json::decode('{invalid'), JsonException::class);
    }

    public function testDefaultDecoderReturnsStoredNumbersUnchanged(): void
    {
        $this->assertSame(5, Json::decode(5));
        $this->assertSame(1.5, Json::decode(1.5, false));
        $this->assertSame(0.30000000000000004, Json::decode(0.1 + 0.2));
    }

    public function testEveryFirstPartyJsonClassCastRejectsAnEncodingFailureWithModelContext(): void
    {
        $model = new JsonCastModel;
        $tooDeep = $this->nestedValue(513);
        $casters = [
            'array_object' => [AsArrayObject::castUsing([]), $tooDeep],
            'collection' => [AsCollection::castUsing([]), $tooDeep],
            'encrypted_array_object' => [AsEncryptedArrayObject::castUsing([]), $tooDeep],
            'encrypted_collection' => [AsEncryptedCollection::castUsing([]), $tooDeep],
            'enum_array_object' => [AsEnumArrayObject::castUsing([JsonCastStatus::class]), [JsonCastStatus::Unencodable]],
            'enum_collection' => [AsEnumCollection::castUsing([JsonCastStatus::class]), [JsonCastStatus::Unencodable]],
            'fluent' => [AsFluent::castUsing([]), new Fluent($tooDeep)],
        ];

        foreach ($casters as $key => [$caster, $value]) {
            try {
                $caster->set($model, $key, $value, []);
                $this->fail("The [{$key}] caster stored a value that could not be encoded.");
            } catch (JsonEncodingException $exception) {
                $this->assertStringContainsString(
                    "Unable to encode attribute [{$key}] for model [" . JsonCastModel::class . ']',
                    $exception->getMessage(),
                );
            }
        }
    }

    public function testDeclaredArrayRejectsStoredScalarsOnReadAndExportButAllowsRepair(): void
    {
        $model = (new DeclaredJsonModel)->setRawAttributes(['payload' => 5], true);
        $message = 'JSON column [payload] on [' . DeclaredJsonModel::class . '] must decode to an array, got int.';

        $this->assertThrows(fn () => $model->payload, JsonException::class, $message);
        $this->assertThrows(fn () => $model->toJson(), JsonException::class, $message);
        $this->assertThrows(fn () => (new JsonResource($model))->toJson(), JsonException::class, $message);

        $model->payload = ['fixed' => true];
        $this->assertTrue($model->isDirty('payload'));
        $this->assertThrows(fn () => $model->getOriginal('payload'), JsonException::class, $message);
        $this->assertSame(['payload' => ['fixed' => true]], $model->toArray());
    }

    public function testDeclaredJsonCastsRespectNullabilityAndRejectOtherScalars(): void
    {
        $model = (new DeclaredJsonModel)->setRawAttributes([
            'payload' => 'null',
            'settings' => 'null',
            'properties' => 'false',
            'secrets' => Crypt::encryptString('"bad"'),
            'items' => Crypt::encryptString('1'),
            'statuses' => 'null',
        ]);

        $this->assertNull($model->settings);
        $this->assertThrows(fn () => $model->payload, JsonException::class, 'got null.');
        $this->assertThrows(fn () => $model->properties, JsonException::class, 'got bool.');
        $this->assertThrows(fn () => $model->secrets, JsonException::class, 'got string.');
        $this->assertThrows(fn () => $model->items, JsonException::class, 'got int.');
        $this->assertThrows(fn () => $model->statuses, JsonException::class, 'got null.');
    }

    public function testUndeclaredJsonClassCastsReadJsonNullAsNull(): void
    {
        $model = new JsonCastModel;
        $encryptedNull = Crypt::encryptString('null');

        $this->assertNull(AsEncryptedArrayObject::castUsing([])->get($model, 'value', null, ['value' => $encryptedNull]));
        $this->assertNull(AsEncryptedCollection::castUsing([])->get($model, 'value', null, ['value' => $encryptedNull]));
        $this->assertNull(AsFluent::castUsing([])->get($model, 'value', 'null', ['value' => 'null']));
    }

    public function testEnumArrayObjectCastPreservesArrayableEnumInstances(): void
    {
        $result = AsEnumArrayObject::castUsing([ArrayableJsonCastStatus::class])
            ->get(new JsonCastModel, 'statuses', '["ready"]', ['statuses' => '["ready"]']);

        $this->assertInstanceOf(ArrayObject::class, $result);
        $this->assertSame([ArrayableJsonCastStatus::Ready], $result->getArrayCopy());
    }

    public function testEncryptedJsonCastRejectsAnEncodingFailureBeforeEncryption(): void
    {
        $model = new JsonCastModel;
        $model->mergeCasts(['encrypted_payload' => 'encrypted:array']);
        $encrypter = Double::for(Encrypter::class)->strict();
        $encrypter->expects('encrypt')->never();
        Model::encryptUsing($encrypter);

        try {
            $this->assertThrows(
                fn () => $model->encrypted_payload = $this->nestedValue(513),
                JsonEncodingException::class,
                'Unable to encode attribute [encrypted_payload]',
            );
            $this->assertArrayNotHasKey('encrypted_payload', $model->getAttributes());
        } finally {
            Model::encryptUsing(null);
        }
    }

    private function nestedValue(int $depth): array
    {
        $value = 'leaf';

        for ($index = 0; $index < $depth; ++$index) {
            $value = ['value' => $value];
        }

        return $value;
    }
}

#[UseColumns(DeclaredJsonColumns::class)]
class DeclaredJsonModel extends Model
{
}

class DeclaredJsonColumns extends Columns
{
    public array $payload;

    public ?array $settings;

    public ?ArrayObject $properties;

    #[Encrypted]
    public array $secrets;

    #[Encrypted]
    public Collection $items;

    #[Cast(AsEnumCollection::class, JsonCastStatus::class)]
    public Collection $statuses;
}

class JsonCastModel extends Model
{
    protected array $casts = [
        'payload' => 'array',
    ];
}

enum JsonCastStatus: string
{
    case Ready = 'ready';
    case Unencodable = "\xB1\x31";
}

enum ArrayableJsonCastStatus: string implements Arrayable
{
    case Ready = 'ready';

    public function toArray(): array
    {
        return ['status' => $this->value];
    }
}
