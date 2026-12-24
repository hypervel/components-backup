<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database;

use Hypervel\Contracts\Encryption\Encrypter;
use Hypervel\Contracts\Support\Arrayable;
use Hypervel\Database\Eloquent\Casts\ArrayObject;
use Hypervel\Database\Eloquent\Casts\AsArrayObject;
use Hypervel\Database\Eloquent\Casts\AsCollection;
use Hypervel\Database\Eloquent\Casts\AsEncryptedArrayObject;
use Hypervel\Database\Eloquent\Casts\AsEncryptedCollection;
use Hypervel\Database\Eloquent\Casts\AsEnumArrayObject;
use Hypervel\Database\Eloquent\Casts\AsEnumCollection;
use Hypervel\Database\Eloquent\Casts\AsFluent;
use Hypervel\Database\Eloquent\Casts\Json;
use Hypervel\Database\Eloquent\JsonEncodingException;
use Hypervel\Database\Eloquent\Model;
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

    // REMOVED: testCustomDecoderReceivesTheStoredValueUnchanged - Json::decodeUsing() is not supported.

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

    public function testJsonClassCastReadersRejectSuccessfullyDecodedWrongShapes(): void
    {
        $model = new JsonCastModel;
        $encryptedNull = Crypt::encryptString('null');

        $this->assertNull(AsEncryptedArrayObject::castUsing([])->get($model, 'value', null, ['value' => $encryptedNull]));
        $this->assertNull(AsEncryptedCollection::castUsing([])->get($model, 'value', null, ['value' => $encryptedNull]));
        $this->assertNull(AsFluent::castUsing([])->get($model, 'value', 'null', ['value' => 'null']));
    }

    // REMOVED: testFluentCastAcceptsAnObjectFromACustomDecoder - Json::decodeUsing() is not supported.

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
