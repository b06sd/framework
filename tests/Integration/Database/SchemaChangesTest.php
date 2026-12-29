<?php

declare(strict_types=1);

namespace Trunk\Tests\Integration\Database;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trunk\Database\Connection\Connection;
use Trunk\Database\Connection\ConnectionFactory;
use Trunk\Database\Exception\MigrationException;
use Trunk\Database\Exception\QueryException;
use Trunk\Database\Migration\MigrationRepository;
use Trunk\Database\Migration\Migrator;
use Trunk\Database\Schema\Blueprint;
use Trunk\Database\Schema\Schema;
use Trunk\Support\Directory;

/**
 * Changing tables that already hold data, on SQLite always and on MySQL and PostgreSQL when the
 * TRUNK_TEST_* variables are set.
 */
final class SchemaChangesTest extends TestCase
{
    private string $directory;

    private ?Connection $connection = null;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/trunk-changes-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        if ($this->connection !== null) {
            $this->drop($this->connection);
        }

        new Directory()->remove($this->directory);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function drivers(): iterable
    {
        yield 'sqlite' => ['sqlite'];
        yield 'mysql' => ['mysql'];
        yield 'pgsql' => ['pgsql'];
    }

    #[DataProvider('drivers')]
    public function test_a_column_is_renamed_with_its_data_index_and_foreign_key(string $driver): void
    {
        // Arrange
        $connection = $this->connect($driver);
        $schema = new Schema($connection);
        $schema->create('trunk_sc_rules', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tax_station_id')->nullable()->index()->constrained('trunk_sc_places');
        });
        $connection->table('trunk_sc_rules')->insert(['tax_station_id' => 1]);

        // Act
        $schema->table('trunk_sc_rules', function (Blueprint $t): void {
            $t->renameColumn('tax_station_id', 'location_id');
        });

        // Assert
        self::assertFalse($schema->hasColumn('trunk_sc_rules', 'tax_station_id'));
        self::assertSame(1, $connection->table('trunk_sc_rules')->value('location_id'));
        self::assertTrue($schema->hasIndex('trunk_sc_rules', 'trunk_sc_rules_tax_station_id_index'));
        self::assertFalse($schema->hasIndex('trunk_sc_rules', 'nope'));
        self::assertFalse($schema->hasIndex('trunk_sc_places', 'trunk_sc_rules_tax_station_id_index'));
        $this->assertRefused($connection, ['location_id' => 42]);
    }

    #[DataProvider('drivers')]
    public function test_a_new_column_on_a_table_with_rows_gets_an_enforced_foreign_key(string $driver): void
    {
        // Arrange
        $connection = $this->connect($driver);
        $schema = new Schema($connection);
        $schema->create('trunk_sc_rules', function (Blueprint $t): void {
            $t->id();
            $t->string('name')->default('x');
        });
        $connection->table('trunk_sc_rules')->insert(['name' => 'old']);

        // Act
        $schema->table('trunk_sc_rules', function (Blueprint $t): void {
            $t->foreignId('place_id')->nullable()->constrained('trunk_sc_places')->onDelete('set null');
        });

        // Assert
        $connection->table('trunk_sc_rules')->insert(['name' => 'new', 'place_id' => 1]);
        $this->assertRefused($connection, ['place_id' => 42]);
        $connection->table('trunk_sc_places')->where('id', 1)->delete();
        self::assertSame(2, $connection->table('trunk_sc_rules')->whereNull('place_id')->count());
    }

    #[DataProvider('drivers')]
    public function test_the_guide_s_recipe_gives_an_existing_column_a_foreign_key_and_keeps_its_data(string $driver): void
    {
        // Arrange: exactly the migration in docs/database.md
        $connection = $this->connect($driver);
        $schema = new Schema($connection);
        $schema->create('trunk_sc_rules', function (Blueprint $t): void {
            $t->id();
            $t->bigInteger('place_id')->nullable();
        });
        $connection->table('trunk_sc_rules')->insert([['place_id' => 1], ['place_id' => null]]);
        $this->write('2026_01_01_000001_constrain_place', <<<'PHP'
            $schema->table('trunk_sc_rules', fn(Blueprint $t) => $t->foreignId('place_ref')->nullable()->constrained('trunk_sc_places'));
            $db->table('trunk_sc_rules')->unrestricted()->update(['place_ref' => new Raw('place_id')]);
            $schema->table('trunk_sc_rules', fn(Blueprint $t) => $t->dropColumn('place_id'));
            $schema->table('trunk_sc_rules', fn(Blueprint $t) => $t->renameColumn('place_ref', 'place_id'));
            PHP);

        // Act
        $this->migrator($connection)->migrate();

        // Assert
        self::assertSame([1, null], $connection->table('trunk_sc_rules')->orderBy('id')->pluck('place_id'));
        $this->assertRefused($connection, ['place_id' => 42]);
    }

    #[DataProvider('drivers')]
    public function test_a_failed_migration_is_undone_or_says_exactly_what_it_left_behind(string $driver): void
    {
        // Arrange
        $connection = $this->connect($driver);
        $schema = new Schema($connection);
        $schema->create('trunk_sc_rules', function (Blueprint $t): void {
            $t->id();
        });
        $guarded = <<<'PHP'
            if (!$schema->hasColumn('trunk_sc_rules', 'a')) {
                $schema->table('trunk_sc_rules', fn(Blueprint $t) => $t->string('a')->nullable());
            }
            $db->table('trunk_sc_places')->insert(['name' => 'secret-value']);
            PHP;
        $this->write('2026_01_01_000001_two_steps', $guarded . "\$schema->table('trunk_sc_missing', fn(Blueprint \$t) => \$t->string('b')->nullable());");
        $migrator = $this->migrator($connection);

        // Act
        try {
            $migrator->migrate();
            self::fail('Expected a MigrationException.');
        } catch (MigrationException $e) {
            $message = $e->getMessage();
        }

        // Assert
        self::assertStringContainsString('2026_01_01_000001_two_steps', $message);
        self::assertStringNotContainsString('secret-value', $message);

        if ($driver === 'mysql') {
            self::assertTrue($schema->hasColumn('trunk_sc_rules', 'a'));
            self::assertStringContainsString("\n  1. ALTER TABLE `trunk_sc_rules` ADD COLUMN `a` VARCHAR(255) NULL\n  2. INSERT INTO `trunk_sc_places`", $message);
            self::assertStringNotContainsString('  3. ', $message);
            self::assertStringContainsString('The statement that failed: ALTER TABLE `trunk_sc_missing`', $message);
            self::assertStringContainsString('hasColumn()', $message);
        } else {
            self::assertFalse($schema->hasColumn('trunk_sc_rules', 'a'));
            self::assertSame(1, $connection->table('trunk_sc_places')->count());
            self::assertStringNotContainsString('had already run', $message);
        }

        // Act: fixed and guarded, it runs again from the state it was left in.
        $this->write('2026_01_01_000001_two_steps', $guarded);

        // Assert
        self::assertSame(['2026_01_01_000001_two_steps'], $migrator->migrate());
    }

    /**
     * @param array<string, mixed> $row
     */
    private function assertRefused(Connection $connection, array $row): void
    {
        try {
            $connection->table('trunk_sc_rules')->insert($row);
            self::fail('The foreign key is not enforced.');
        } catch (QueryException $e) {
            self::assertStringStartsWith('23', $e->sqlState);
        }
    }

    private function migrator(Connection $connection): Migrator
    {
        $schema = new Schema($connection);

        return new Migrator($connection, $schema, new MigrationRepository($connection, $schema), $this->directory);
    }

    private function write(string $name, string $up): void
    {
        file_put_contents($this->directory . '/' . $name . '.php', "<?php\nuse Trunk\\Database\\Connection\\Connection;\nuse Trunk\\Database\\Migration\\Migration;\nuse Trunk\\Database\\Query\\Raw;\nuse Trunk\\Database\\Schema\\Blueprint;\nuse Trunk\\Database\\Schema\\Schema;\nreturn new Migration(up: function (Schema \$schema, Connection \$db): void { {$up} }, down: function (Schema \$schema): void {});\n");
    }

    private function connect(string $driver): Connection
    {
        $config = ['driver' => 'sqlite', 'database' => ':memory:'];

        if ($driver !== 'sqlite') {
            $prefix = 'TRUNK_TEST_' . ($driver === 'mysql' ? 'MYSQL' : 'PGSQL') . '_';
            $host = getenv($prefix . 'HOST');
            $database = getenv($prefix . 'DATABASE');

            if ($host === false || $database === false) {
                self::markTestSkipped('Set ' . $prefix . 'HOST and _DATABASE to run this on a real server.');
            }

            $config = ['driver' => $driver, 'host' => $host, 'database' => $database, 'username' => getenv($prefix . 'USER') ?: '', 'password' => getenv($prefix . 'PASSWORD') ?: '', 'port' => (int) (getenv($prefix . 'PORT') ?: ($driver === 'mysql' ? 3306 : 5432))];
        }

        $connection = $this->connection = new ConnectionFactory()->make('changes', $config);
        $this->drop($connection);
        new Schema($connection)->create('trunk_sc_places', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
        });
        $connection->table('trunk_sc_places')->insert(['name' => 'Lagos']);

        return $connection;
    }

    private function drop(Connection $connection): void
    {
        $schema = new Schema($connection);

        foreach (['trunk_sc_rules', 'trunk_sc_places', MigrationRepository::TABLE] as $table) {
            $schema->dropIfExists($table);
        }
    }
}
