<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database;

use Hypervel\Database\Eloquent\Columns\BinaryUuid;
use Hypervel\Database\Eloquent\Columns\Decimal;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Query\Expression;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Filesystem\Filesystem;
use Hypervel\Support\Facades\Schema;
use Hypervel\Testing\ParallelTesting;

use function file_put_contents;
use function strtr;

class ColumnsMakeCommandTest extends DatabaseTestCase
{
    protected const string MODEL_NAMESPACE = 'Hypervel\Tests\Integration\Database\ColumnsMakeCommandTest\Models';

    protected string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = ParallelTesting::tempDir('ColumnsMakeCommandTest');
        (new Filesystem)->deleteDirectory($this->tempDir);
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->tempDir);

        parent::tearDown();
    }

    protected function afterRefreshingDatabase(): void
    {
        Schema::create('flights', function (Blueprint $table) {
            $table->id();
            $table->string('number');
            $table->string('status')->default("it's new");
            // A default the database works out, which only it can supply.
            $table->string('code')->default(new Expression("(lower('ABC'))"));
            $table->text('notes')->nullable();
            $table->integer('seats')->default(0);
            $table->boolean('is_charter')->default(false);
            $table->double('distance')->default(1.2345678901234567);
            $table->decimal('price', 10, 2)->default('9.5');
            $table->jsonb('crew')->nullable();
            $table->date('inspected_on')->nullable();
            $table->dateTime('departed_at')->nullable();
            $table->dateTime('booked_at')->useCurrent();
            // The PostgreSQL grammar writes a generated column as not null unless it is marked nullable.
            $table->integer('doubled_seats')->storedAs('seats * 2')->nullable();
            $table->binary('tracking_id', length: 16, fixed: true);
            $table->rawColumn('position', 'point')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('legs', function (Blueprint $table) {
            $table->unsignedBigInteger('flight_id');
            $table->unsignedBigInteger('airport_id');
            $table->primary(['flight_id', 'airport_id']);
        });

        Schema::create('codes', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
        });
    }

    public function testItWritesAColumnsClassThatMatchesTheTable(): void
    {
        $model = $this->makeModel('Flight', <<<'PHP'
        #[UseColumns(FlightColumns::class)]
        class Flight extends Model
        {
            use SoftDeletes;

            protected ?string $table = 'flights';
        }
        PHP);

        // SQLite reports no scale for a decimal, and stores JSON as text.
        $decimalImport = $this->driver === 'sqlite' ? '' : "use Hypervel\\Database\\Eloquent\\Columns\\Decimal;\n";
        // A constant default is the property's default, written the way the column stores it. Where the
        // type is not decided, the default stays with the database.
        $price = $this->driver === 'sqlite'
            ? "    // numeric: mark it #[Decimal(n)] with its number of decimal places, and type it string.\n    #[DatabaseDefault]\n    public \$price;"
            : "    #[Decimal(2)]\n    public string \$price = '9.50';";
        $distance = match ($this->driver) {
            'mysql', 'mariadb' => '    public float $distance = 1.2345678901234567;',
            default => "    #[DatabaseDefault]\n    public float \$distance;",
        };
        $json = $this->driver === 'sqlite' ? 'string' : 'array';
        $binary = match ($this->driver) {
            'pgsql' => 'bytea',
            'sqlite' => 'blob',
            default => 'binary(16)',
        };
        $trackingId = "    // {$binary}: mark it #[BinaryUuid] or #[BinaryUlid] if it holds one, or #[Binary] for other bytes, and type it string.\n    public \$tracking_id;";
        $position = "    // point, nullable: type it as what the application reads, with a #[Cast] class if the value needs converting.\n    public \$position;";
        $namespace = self::MODEL_NAMESPACE;

        $this->artisan('make:columns', ['model' => $model])
            ->expectsOutputToContain('created successfully')
            ->expectsOutputToContain('tracking_id')
            ->expectsOutputToContain('position')
            ->assertSuccessful();

        $path = $this->tempDir . '/FlightColumns.php';

        $this->assertSame(<<<PHP
        <?php

        declare(strict_types=1);

        namespace {$namespace};

        use Carbon\\CarbonImmutable;
        use Hypervel\\Database\\Eloquent\\Columns;
        use Hypervel\\Database\\Eloquent\\Columns\\CreatedAt;
        use Hypervel\\Database\\Eloquent\\Columns\\DatabaseDefault;
        use Hypervel\\Database\\Eloquent\\Columns\\DatabaseGenerated;
        use Hypervel\\Database\\Eloquent\\Columns\\DateOnly;
        {$decimalImport}use Hypervel\\Database\\Eloquent\\Columns\\DeletedAt;
        use Hypervel\\Database\\Eloquent\\Columns\\PrimaryKey;
        use Hypervel\\Database\\Eloquent\\Columns\\UpdatedAt;

        class FlightColumns extends Columns
        {
            #[PrimaryKey]
            public int \$id;

            public string \$number;

            public string \$status = 'it\\'s new';

            #[DatabaseDefault]
            public string \$code;

            public ?string \$notes;

            public int \$seats = 0;

            public bool \$is_charter = false;

        {$distance}

        {$price}

            public ?{$json} \$crew;

            #[DateOnly]
            public ?CarbonImmutable \$inspected_on;

            public ?CarbonImmutable \$departed_at;

            #[DatabaseDefault]
            public CarbonImmutable \$booked_at;

            #[DatabaseGenerated]
            public ?int \$doubled_seats;

        {$trackingId}

        {$position}

            #[CreatedAt]
            public ?CarbonImmutable \$created_at;

            #[UpdatedAt]
            public ?CarbonImmutable \$updated_at;

            #[DeletedAt]
            public ?CarbonImmutable \$deleted_at;
        }

        PHP, file_get_contents($path));

        // Once each undecided column has a type, the class is one model:verify-schema accepts.
        file_put_contents($path, strtr(file_get_contents($path), [
            $trackingId => '    #[\\' . BinaryUuid::class . "]\n    public string \$tracking_id;",
            $position => '    public ?string $position;',
            $price => '    #[\\' . Decimal::class . "(2)]\n    public string \$price = '9.50';",
        ]));

        require $path;

        $this->artisan('model:verify-schema', ['model' => [$model]])
            ->doesntExpectOutputToContain('FAIL')
            ->assertSuccessful();
    }

    public function testATableKeyIsMarkedOnlyWhenItIsOneColumn(): void
    {
        $leg = $this->makeModel('Leg', <<<'PHP'
        #[UseColumns(LegColumns::class)]
        class Leg extends Model
        {
            protected ?string $table = 'legs';
        }
        PHP);

        $code = $this->makeModel('Code', <<<'PHP'
        #[UseColumns(CodeColumns::class)]
        class Code extends Model
        {
            protected ?string $table = 'codes';
        }
        PHP);

        $this->artisan('make:columns', ['model' => $leg])->assertSuccessful();
        $this->artisan('make:columns', ['model' => $code])->assertSuccessful();

        $this->assertStringNotContainsString('PrimaryKey', file_get_contents($this->tempDir . '/LegColumns.php'));

        // SQLite numbers an integer primary key itself.
        $this->assertStringContainsString(
            '    #[PrimaryKey' . ($this->driver === 'sqlite' ? '' : '(incrementing: false)') . "]\n    public int \$id;",
            file_get_contents($this->tempDir . '/CodeColumns.php'),
        );
    }

    public function testItRefusesAModelWithoutUseColumns(): void
    {
        $model = $this->makeModel('Unmarked', <<<'PHP'
        class Unmarked extends Model
        {
            protected ?string $table = 'flights';
        }
        PHP);

        $this->artisan('make:columns', ['model' => $model])
            ->expectsOutputToContain('has no #[UseColumns] of its own. Add #[UseColumns(UnmarkedColumns::class)]')
            ->assertFailed();
    }

    public function testItNeverChangesAColumnsClassThatExists(): void
    {
        $model = $this->makeModel('Booking', <<<'PHP'
        #[UseColumns(BookingColumns::class)]
        class Booking extends Model
        {
            protected ?string $table = 'flights';
        }

        class BookingColumns extends Columns
        {
        }
        PHP);

        $this->artisan('make:columns', ['model' => $model])
            ->expectsOutputToContain('already exists')
            ->assertFailed();

        $this->assertFileDoesNotExist($this->tempDir . '/BookingColumns.php');
    }

    public function testItRefusesAModelWhoseTableDoesNotExist(): void
    {
        $model = $this->makeModel('Airport', <<<'PHP'
        #[UseColumns(AirportColumns::class)]
        class Airport extends Model
        {
            protected ?string $table = 'airports';
        }
        PHP);

        $this->artisan('make:columns', ['model' => $model])
            ->expectsOutputToContain('The table [airports] does not exist')
            ->assertFailed();

        $this->assertFileDoesNotExist($this->tempDir . '/AirportColumns.php');
    }

    public function testItRefusesAColumnThatCannotBeAProperty(): void
    {
        Schema::create('gates', function (Blueprint $table) {
            $table->string('gate-number');
        });

        $model = $this->makeModel('Gate', <<<'PHP'
        #[UseColumns(GateColumns::class)]
        class Gate extends Model
        {
            protected ?string $table = 'gates';
        }
        PHP);

        $this->artisan('make:columns', ['model' => $model])
            ->expectsOutputToContain('The table column [gate-number] cannot be the name of a property')
            ->assertFailed();

        $this->assertFileDoesNotExist($this->tempDir . '/GateColumns.php');
    }

    /**
     * Write a model to its own file in the temporary directory and load it.
     *
     * @return class-string<Model>
     */
    protected function makeModel(string $class, string $declaration): string
    {
        $path = "{$this->tempDir}/{$class}.php";
        $namespace = self::MODEL_NAMESPACE;

        file_put_contents($path, <<<PHP
        <?php

        declare(strict_types=1);

        namespace {$namespace};

        use Hypervel\\Database\\Eloquent\\Attributes\\UseColumns;
        use Hypervel\\Database\\Eloquent\\Columns;
        use Hypervel\\Database\\Eloquent\\Model;
        use Hypervel\\Database\\Eloquent\\SoftDeletes;

        {$declaration}

        PHP);

        require $path;

        return "{$namespace}\\{$class}";
    }
}
