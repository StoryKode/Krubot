<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\Provisioners;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use LogicException;
use Error;

use KrubiK\Filters\Skills\Provisioners\DBridge\{
    DBSeeFilter,
    DbExistsFilter,
    DbNotExistsFilter,
    DbCountFilter,
    DbValueEqualsFilter,
    SynthesisCore,
};
use KrubiK\Filters\Base\Filter;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Invocation\Result;

/**
 * ═══════════════════════════════════════════════════════════════════════
 *  DBSeek Aggressive Suite — SQLite + MySQL, fully env-injectable
 * ═══════════════════════════════════════════════════════════════════════
 *
 *  Env knobs (all optional, sensible defaults):
 *
 *    DBSEEK_TEST_DRIVER            sqlite | mysql           (default: sqlite)
 *    DBSEEK_TEST_CONNECTION        connection name          (default: dbseek_test)
 *    DBSEEK_TEST_TABLE             table name               (default: dbseek_test_users)
 *    DBSEEK_TEST_SQLITE_PATH       file path                (default: __DIR__/dbseek_aggressive_test.sqlite)
 *
 *    DBSEEK_TEST_MYSQL_HOST        127.0.0.1
 *    DBSEEK_TEST_MYSQL_PORT        3306
 *    DBSEEK_TEST_MYSQL_DATABASE    testing
 *    DBSEEK_TEST_MYSQL_USERNAME    root
 *    DBSEEK_TEST_MYSQL_PASSWORD    '' (empty string)
 *
 *  If the connection name already exists in config/database.php, that
 *  config wins — env fallbacks only kick in for unknown connections.
 *
 *  Run:
 *    # SQLite (default) — file created at setUpBeforeClass, deleted at tearDownAfterClass
 *    vendor/bin/phpunit --filter DBridgeAggressiveTest
 *
 *    # MySQL — table created at setUp, dropped at tearDownAfterClass
 *    DBSEEK_TEST_DRIVER=mysql \
 *    DBSEEK_TEST_MYSQL_DATABASE=testing \
 *    DBSEEK_TEST_MYSQL_USERNAME=root \
 *    DBSEEK_TEST_MYSQL_PASSWORD=secret \
 *    vendor/bin/phpunit --filter DBridgeAggressiveTest
 *
 *  Lifecycle:
 *    setUpBeforeClass   → (sqlite) create file
 *    setUp              → drop table + create + seed  (idempotent)
 *    tearDownAfterClass → (sqlite) delete file | (mysql) drop table
 */
final class DBridgeAggressiveTest extends TestCase
{
    private const DEFAULT_SQLITE_PATH = __DIR__ . '/dbseek_aggressive_test.sqlite';
    private const DEFAULT_CONNECTION  = 'dbseek_test';
    private const DEFAULT_TABLE       = 'dbseek_test_users';

    private string $table;
    private string $connection;

    // ══════════════════════════════════════════════════════════════════
    //  ENV KNOBS — single source of truth
    // ══════════════════════════════════════════════════════════════════

    private static function driver(): string
    {
        return strtolower((string) (getenv('DBSEEK_TEST_DRIVER') ?: 'sqlite'));
    }

    private static function isSqlite(): bool
    {
        return self::driver() === 'sqlite';
    }

    private static function isMysql(): bool
    {
        return self::driver() === 'mysql';
    }

    private static function sqlitePath(): string
    {
        return (string) (getenv('DBSEEK_TEST_SQLITE_PATH') ?: self::DEFAULT_SQLITE_PATH);
    }

    private static function connection(): string
    {
        return (string) (getenv('DBSEEK_TEST_CONNECTION') ?: self::DEFAULT_CONNECTION);
    }

    private static function table(): string
    {
        return (string) (getenv('DBSEEK_TEST_TABLE') ?: self::DEFAULT_TABLE);
    }

    // ══════════════════════════════════════════════════════════════════
    //  CONNECTION REGISTRATION — respect existing config first
    // ══════════════════════════════════════════════════════════════════

    private static function ensureConnectionRegistered(): void
    {
        $name = self::connection();

        // Already configured in config/database.php → respect it verbatim.
        if (config("database.connections.$name") !== null) {
            return;
        }

        if (self::isSqlite()) {
            config(["database.connections.$name" => [
                'driver'                  => 'sqlite',
                'database'                => self::sqlitePath(),
                'prefix'                  => '',
                'foreign_key_constraints' => false,
            ]]);
            return;
        }

        if (self::isMysql()) {
            config(["database.connections.$name" => [
                'driver'    => 'mysql',
                'host'      => (string) (getenv('DBSEEK_TEST_MYSQL_HOST')     ?: '127.0.0.1'),
                'port'      => (int)    (getenv('DBSEEK_TEST_MYSQL_PORT')     ?: 3306),
                'database'  => (string) (getenv('DBSEEK_TEST_MYSQL_DATABASE') ?: 'testing'),
                'username'  => (string) (getenv('DBSEEK_TEST_MYSQL_USERNAME') ?: 'root'),
                'password'  => (string) (getenv('DBSEEK_TEST_MYSQL_PASSWORD') ?: ''),
                'charset'   => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix'    => '',
                'strict'    => true,
            ]]);
            return;
        }

        throw new \RuntimeException(
            "Unsupported DBSEEK_TEST_DRIVER='{self::driver()}'. " .
            "Supported: 'sqlite', 'mysql'."
        );
    }

    // ══════════════════════════════════════════════════════════════════
    //  LIFECYCLE — file before class, table per test, cleanup at end
    // ══════════════════════════════════════════════════════════════════

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (! self::isSqlite()) {
            return;
        }

        $path = self::sqlitePath();
        $dir  = dirname($path);

        if (! is_dir($dir)) {
            throw new \RuntimeException(
                "SQLite directory does not exist: $dir. " .
                "Set DBSEEK_TEST_SQLITE_PATH to a writable location."
            );
        }

        if (file_exists($path)) {
            @unlink($path);
        }
        touch($path);

        if (! file_exists($path)) {
            throw new \RuntimeException(
                "Failed to create SQLite file at: $path"
            );
        }
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();

        $conn = self::connection();

        try {
            DB::purge($conn);
        } catch (\Throwable) {
            // best-effort
        }

        if (self::isSqlite()) {
            $path = self::sqlitePath();
            if (file_exists($path)) {
                @unlink($path);
            }
            return;
        }

        // MySQL — drop the table after the last test in the suite
        if (self::isMysql()) {
            try {
                DB::connection($conn)->getSchemaBuilder()
                    ->dropIfExists(self::table());
            } catch (\Throwable) {
                // best-effort
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureConnectionRegistered();

        config(['database.default' => self::connection()]);
        DB::purge(self::connection());

        $this->connection = self::connection();
        $this->table      = self::table();

        // Rebuild schema (idempotent — safe for mysql after aborted runs)
        $schema = DB::connection($this->connection)->getSchemaBuilder();
        $schema->dropIfExists($this->table);

        $schema->create($this->table, function ($t) {
            $t->integer('id')->primary();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->integer('age')->nullable();
            $t->boolean('active')->default(false);
            $t->string('status')->nullable();
        });

        DB::connection($this->connection)->table($this->table)->insert([
            ['id' => 1, 'name' => 'Alice', 'email' => 'alice@example.com', 'age' => 30,   'active' => 1, 'status' => 'active'],
            ['id' => 2, 'name' => 'Bob',   'email' => 'bob@example.com',   'age' => 25,   'active' => 1, 'status' => 'active'],
            ['id' => 3, 'name' => 'Carol', 'email' => 'carol@example.com', 'age' => 17,   'active' => 0, 'status' => 'inactive'],
            ['id' => 4, 'name' => 'Dave',  'email' => null,                'age' => null, 'active' => 0, 'status' => null],
        ]);
    }

    // ══════════════════════════════════════════════════════════════════
    //  0. Lifecycle — file exists during sqlite run
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function sqlite_file_exists_during_test(): void
    {
        if (! self::isSqlite()) {
            $this->markTestSkipped('SQLite-only — file lifecycle.');
        }
        $this->assertFileExists(self::sqlitePath());
    }

    #[Test]
    public function table_is_populated_with_four_rows(): void
    {
        $this->assertSame(4, DB::connection($this->connection)->table($this->table)->count());
    }

    // ══════════════════════════════════════════════════════════════════
    //  1. Contracts / static factory / isPure
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function all_filters_extend_dbsee_and_filter(): void
    {
        $cases = [
            DbExistsFilter::make($this->table,    fn() => []),
            DbNotExistsFilter::make($this->table, fn() => []),
            DbCountFilter::make($this->table,     fn() => []),
            DbValueEqualsFilter::make($this->table, 'name', fn() => [], 'x'),
        ];

        foreach ($cases as $case) {
            self::assertInstanceOf(DBSeeFilter::class, $case);
            self::assertInstanceOf(Filter::class, $case);
            self::assertInstanceOf(FilterAdaptor::class, $case);
        }
    }

    #[Test]
    public function all_filters_are_impure(): void
    {
        self::assertFalse(DbExistsFilter::make($this->table,    fn() => [])->isPure());
        self::assertFalse(DbNotExistsFilter::make($this->table, fn() => [])->isPure());
        self::assertFalse(DbCountFilter::make($this->table,     fn() => [])->isPure());
        self::assertFalse(DbValueEqualsFilter::make($this->table, 'id', fn() => [], 1)->isPure());
    }

    #[Test]
    public function make_returns_same_concrete_type(): void
    {
        self::assertInstanceOf(DbExistsFilter::class,      DbExistsFilter::make($this->table, fn() => []));
        self::assertInstanceOf(DbNotExistsFilter::class,   DbNotExistsFilter::make($this->table, fn() => []));
        self::assertInstanceOf(DbCountFilter::class,       DbCountFilter::make($this->table, fn() => []));
        self::assertInstanceOf(DbValueEqualsFilter::class, DbValueEqualsFilter::make($this->table, 'id', fn() => [], 1));
    }

    #[Test]
    public function invoke_contract_returns_bool_for_all_happy_paths(): void
    {
        $exists    = DbExistsFilter::make($this->table,    fn() => ['id' => 1]);
        $notExists = DbNotExistsFilter::make($this->table, fn() => ['id' => 999]);
        $count     = DbCountFilter::make($this->table,     fn() => ['active' => 1], 1);
        $value     = DbValueEqualsFilter::make($this->table, 'name', fn() => ['id' => 1], 'Alice');

        self::assertIsBool($exists([], []));
        self::assertIsBool($notExists([], []));
        self::assertIsBool($count([], []));
        self::assertIsBool($value([], []));
    }

    #[Test]
    public function synthesis_core_deploy_skill_returns_true(): void
    {
        self::assertTrue(SynthesisCore::deploySkill());
    }

    // ══════════════════════════════════════════════════════════════════
    //  2. DbExistsFilter — happy path
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function dbExists_returns_true_when_row_exists(): void
    {
        $f = DbExistsFilter::make($this->table, fn() => ['id' => 1]);
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbExists_returns_false_when_row_missing(): void
    {
        $f = DbExistsFilter::make($this->table, fn() => ['id' => 9999]);
        self::assertFalse($f([], []));
    }

    #[Test]
    public function dbExists_combines_multiple_conditions_with_and(): void
    {
        $bothMatch   = DbExistsFilter::make($this->table, fn() => ['active' => 1, 'age' => 30]);
        $oneMismatch = DbExistsFilter::make($this->table, fn() => ['active' => 0, 'age' => 30]);

        self::assertTrue($bothMatch([], []));
        self::assertFalse($oneMismatch([], []));
    }

    #[Test]
    public function dbExists_null_value_matches_is_null_semantics(): void
    {
        $daveEmailNull  = DbExistsFilter::make($this->table, fn() => ['name' => 'Dave',  'email' => null]);
        $aliceEmailNull = DbExistsFilter::make($this->table, fn() => ['name' => 'Alice', 'email' => null]);

        self::assertTrue($daveEmailNull([], []));
        self::assertFalse($aliceEmailNull([], []));
    }

    #[Test]
    public function dbExists_with_explicit_connection_argument(): void
    {
        $f = DbExistsFilter::make($this->table, fn() => ['id' => 1], $this->connection);
        self::assertTrue($f([], []));
    }

    // ══════════════════════════════════════════════════════════════════
    //  3. DbExistsFilter — aggressive / pessimistic
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function dbExists_empty_where_returns_false_short_circuit(): void
    {
        $f = DbExistsFilter::make($this->table, fn() => []);
        self::assertFalse($f([], []), 'empty where must NOT match all rows');
    }

    #[Test]
    public function dbExists_non_array_where_returns_false(): void
    {
        $cases = [
            'string'  => fn() => 'id=1',
            'null'    => fn() => null,
            'int'     => fn() => 1,
            'bool'    => fn() => true,
            'object'  => fn() => (object) ['id' => 1],
            'closure' => fn() => fn() => ['id' => 1],
        ];

        foreach ($cases as $label => $builder) {
            $f = DbExistsFilter::make($this->table, $builder);
            self::assertFalse($f([], []), "non-array where ($label) must return false");
        }
    }

    #[Test]
    public function dbExists_injection_payload_is_parameterised(): void
    {
        $injectionStrings = [
            "' OR '1'='1",
            "1'; DROP TABLE {$this->table}; --",
            "Alice' --",
            '" OR ""="',
            "1 OR 1=1",
            "\\'; UNION SELECT * FROM {$this->table} --",
        ];

        foreach ($injectionStrings as $payload) {
            $f = DbExistsFilter::make($this->table, fn() => ['name' => $payload]);
            self::assertFalse(
                $f([], []),
                "injection payload must be bound as literal, not executed: $payload"
            );
        }

        // Table must still be intact
        $this->assertSame(4, DB::connection($this->connection)->table($this->table)->count());
    }

    #[Test]
    public function dbExists_whereBuilder_exception_propagates(): void
    {
        $f = DbExistsFilter::make($this->table, function () {
            throw new \RuntimeException('boom in whereBuilder');
        });

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('boom in whereBuilder');
        $f([], []);
    }

    #[Test]
    public function dbExists_non_callable_whereBuilder_throws(): void
    {
        $f = DbExistsFilter::make($this->table, 'definitely-not-a-callable');

        $this->expectException(Error::class);
        $f([], []);
    }

    #[Test]
    public function dbExists_unknown_column_behavior(): void
    {
        $f = DbExistsFilter::make($this->table, fn() => ['nonexistent_column' => 'x']);

        if (self::isSqlite()) {
            // ⚠️ SQLITE DQS fallback — silently returns false, NO exception.
            //    Laravel wraps "nonexistent_column" in double quotes:
            //      WHERE "nonexistent_column" = ?
            //    SQLite (DQS=ON, default) treats the unknown "identifier"
            //    as a string literal:
            //      WHERE 'nonexistent_column' = ?
            //    Comparison is false → 0 rows → EXISTS = false.
            //    Deadly silent failure. Pin it.
            self::assertFalse($f([], []));
            return;
        }

        // MySQL: unknown column DOES throw (backtick-quoted identifier)
        $this->expectException(QueryException::class);
        $f([], []);
    }

    #[Test]
    public function dbExists_unknown_table_throws(): void
    {
        $f = DbExistsFilter::make('no_such_table_xyz', fn() => ['id' => 1]);

        $this->expectException(QueryException::class);
        $f([], []);
    }

    #[Test]
    public function dbExists_special_chars_in_value_are_bound_safely(): void
    {
        $payloads = [
            "O'Brien",
            "Line\nBreak",
            "Tab\tChar",
            "Null\x00Byte",
            "émoji 🎯",
        ];

        foreach ($payloads as $payload) {
            $f = DbExistsFilter::make($this->table, fn() => ['name' => $payload]);
            self::assertFalse($f([], []), "special char payload should not match: $payload");
        }
    }

    // ══════════════════════════════════════════════════════════════════
    //  4. DbNotExistsFilter — asymmetry vs DbExists
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function dbNotExists_returns_true_when_row_missing(): void
    {
        $f = DbNotExistsFilter::make($this->table, fn() => ['id' => 9999]);
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbNotExists_returns_false_when_row_exists(): void
    {
        $f = DbNotExistsFilter::make($this->table, fn() => ['id' => 1]);
        self::assertFalse($f([], []));
    }

    #[Test]
    public function dbNotExists_empty_where_returns_true_short_circuit(): void
    {
        $f = DbNotExistsFilter::make($this->table, fn() => []);
        self::assertTrue($f([], []), 'empty where must NOT hit DB and returns true');
    }

    #[Test]
    public function dbNotExists_non_array_where_returns_true(): void
    {
        foreach ([fn() => 'x', fn() => null, fn() => 42, fn() => (object) []] as $builder) {
            $f = DbNotExistsFilter::make($this->table, $builder);
            self::assertTrue($f([], []));
        }
    }

    #[Test]
    public function dbNotExists_with_explicit_connection(): void
    {
        $f = DbNotExistsFilter::make($this->table, fn() => ['id' => 9999], $this->connection);
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbNotExists_injection_does_not_drop_table(): void
    {
        $f = DbNotExistsFilter::make($this->table, fn() => [
            'name' => "x'; DROP TABLE {$this->table}; --",
        ]);
        self::assertTrue($f([], []));
        $this->assertSame(4, DB::connection($this->connection)->table($this->table)->count());
    }

    // ══════════════════════════════════════════════════════════════════
    //  5. DbCountFilter — boundaries & defaults
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function dbCount_default_min_is_one(): void
    {
        $f = DbCountFilter::make($this->table, fn() => ['active' => 1]);
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbCount_boundary_equal_to_min(): void
    {
        $f = DbCountFilter::make($this->table, fn() => ['active' => 1], 2);
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbCount_boundary_below_min(): void
    {
        $f = DbCountFilter::make($this->table, fn() => ['active' => 1], 3);
        self::assertFalse($f([], []));
    }

    #[Test]
    public function dbCount_zero_rows_fails_default_min_one(): void
    {
        $f = DbCountFilter::make($this->table, fn() => ['id' => 9999]);
        self::assertFalse($f([], []));
    }

    #[Test]
    public function dbCount_zero_rows_passes_with_min_zero(): void
    {
        $f = DbCountFilter::make($this->table, fn() => ['id' => 9999], 0);
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbCount_empty_where_counts_ALL_rows(): void
    {
        $f = DbCountFilter::make($this->table, fn() => [], 4);
        self::assertTrue($f([], []));

        $f2 = DbCountFilter::make($this->table, fn() => [], 5);
        self::assertFalse($f2([], []));
    }

    #[Test]
    public function dbCount_non_array_where_counts_ALL_rows(): void
    {
        $f = DbCountFilter::make($this->table, fn() => 'broken', 4);
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbCount_exception_propagates(): void
    {
        $f = DbCountFilter::make($this->table, function () {
            throw new LogicException('inner boom');
        });

        $this->expectException(LogicException::class);
        $f([], []);
    }

    // ══════════════════════════════════════════════════════════════════
    //  6. DbValueEqualsFilter — loose comparison hell
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function dbValueEquals_returns_true_on_exact_match(): void
    {
        $f = DbValueEqualsFilter::make($this->table, 'name', fn() => ['id' => 1], 'Alice');
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbValueEquals_returns_false_on_mismatch(): void
    {
        $f = DbValueEqualsFilter::make($this->table, 'name', fn() => ['id' => 1], 'Bob');
        self::assertFalse($f([], []));
    }

    #[Test]
    public function dbValueEquals_loose_comparison_string_vs_int(): void
    {
        $f = DbValueEqualsFilter::make($this->table, 'age', fn() => ['id' => 1], '30');
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbValueEquals_loose_comparison_int_vs_string(): void
    {
        $f = DbValueEqualsFilter::make($this->table, 'name', fn() => ['id' => 1], 0);
        self::assertFalse($f([], []));
    }

    #[Test]
    public function dbValueEquals_null_expected_on_row_with_null_value(): void
    {
        $f = DbValueEqualsFilter::make($this->table, 'email', fn() => ['id' => 4], null);
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbValueEquals_empty_where_returns_first_row(): void
    {
        $f = DbValueEqualsFilter::make($this->table, 'email', fn() => [], 'alice@example.com');
        self::assertTrue($f([], []));

        $f2 = DbValueEqualsFilter::make($this->table, 'email', fn() => [], 'bob@example.com');
        self::assertFalse($f2([], []));
    }

    #[Test]
    public function dbValueEquals_multiple_conditions_select_correct_row(): void
    {
        $f = DbValueEqualsFilter::make(
            $this->table, 'email',
            fn() => ['id' => 2, 'name' => 'Bob'],
            'bob@example.com'
        );
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbValueEquals_with_explicit_connection(): void
    {
        $f = DbValueEqualsFilter::make(
            $this->table, 'name',
            fn() => ['id' => 3],
            'Carol',
            $this->connection
        );
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbValueEquals_unknown_column_behavior(): void
    {
        $f = DbValueEqualsFilter::make($this->table, 'nope_col', fn() => ['id' => 1], 'x');

        if (self::isSqlite()) {
            // Same DQS fallback: 0 rows → value() = null → null == 'x' = false
            self::assertFalse($f([], []));
            return;
        }

        $this->expectException(QueryException::class);
        $f([], []);
    }

    #[Test]
    public function dbValueEquals_unknown_column_with_null_expected_compound_gotcha(): void
    {
        if (! self::isSqlite()) {
            $this->markTestSkipped(
                'SQLite DQS gotcha only — MySQL throws on unknown column.'
            );
        }

        // ── COMPOUND GOTCHA ────────────────────────────────────────────
        //   id=9999 → NO row matches  ⇒  WHERE succeeds silently (DQS)
        //   ->value()               ⇒  null  (empty result set)
        //   null == null            ⇒  TRUE
        //
        //   Filter "approves" a query against a column that DOES NOT EXIST,
        //   for a row that DOES NOT EXIST. Two silent hazards stacked.
        $f = DbValueEqualsFilter::make(
            $this->table,
            'nope_col',
            fn() => ['id' => 9999],   // ← تغییر: id=1 → id=9999
            null
        );

        self::assertTrue($f([], []));
    }

///    #[Test]
    public function dbValueEquals_unknown_column_with_null_expected_compound_gotcha_000(): void
    {
        if (! self::isSqlite()) {
            $this->markTestSkipped(
                'SQLite DQS gotcha only — MySQL throws on unknown column.'
            );
        }

        // ── COMPOUND GOTCHA ────────────────────────────────────────────
        //   1. DQS fallback    → 0 rows, no exception
        //   2. ->value()       → null on empty result
        //   3. null == null    → TRUE
        // Filter "approves" a query against a column that DOES NOT EXIST.
        $f = DbValueEqualsFilter::make($this->table, 'nope_col', fn() => ['id' => 1], null);
        self::assertTrue($f([], []));
    }

    #[Test]
    public function dbValueEquals_null_expected_on_empty_result_null_equals_null(): void
    {
        // Works on BOTH drivers — uses a real column, empty result set.
        // This is the driver-agnostic version of the null==null hazard.
        $f = DbValueEqualsFilter::make(
            $this->table,
            'email',
            fn() => ['id' => 9999], // no such user
            null
        );

        self::assertTrue(
            $f([], []),
            'null expected + no matching row = null==null → true'
        );
    }

    #[Test]
    public function dbValueEquals_injection_in_expected_value_is_bound(): void
    {
        $f = DbValueEqualsFilter::make(
            $this->table, 'name',
            fn() => ['id' => 1],
            "' OR '1'='1"
        );
        self::assertFalse($f([], []));
    }

    // ══════════════════════════════════════════════════════════════════
    //  7. Integration — $update / $context flow
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function update_and_context_are_forwarded_to_whereBuilder(): void
    {
        $captured = [];

        $f = DbExistsFilter::make($this->table, function ($update, $context) use (&$captured) {
            $captured['update']  = $update;
            $captured['context'] = $context;
            return ['id' => 1];
        });

        $update  = ['msg' => 'hello', 'from' => ['id' => 42]];
        $context = ['fc' => 'fake-invocation-context', 'userStorage.state' => 'x'];

        $f($update, $context);

        self::assertSame($update,  $captured['update']);
        self::assertSame($context, $captured['context']);
    }

    #[Test]
    public function whereBuilder_can_derive_where_from_context(): void
    {
        $f = DbExistsFilter::make($this->table, function (mixed $update, array $context): array {
            return [
                'id'   => $context['user_id'] ?? 0,
                'name' => $context['name'] ?? '__none__',
            ];
        });

        self::assertTrue($f([],  ['user_id' => 1, 'name' => 'Alice']));
        self::assertFalse($f([], ['user_id' => 1, 'name' => 'Bob']));
        self::assertFalse($f([], []));
    }

    #[Test]
    public function update_parameter_is_ignored_by_all_four_filters(): void
    {
        $weird = [
            null,
            false,
            0,
            '',
            'string',
            [],
            new \stdClass(),
            new \ArrayObject(),
        ];

        foreach ($weird as $u) {
            $exists = DbExistsFilter::make($this->table,    fn() => ['id' => 1]);
            $noex   = DbNotExistsFilter::make($this->table, fn() => ['id' => 9999]);
            $count  = DbCountFilter::make($this->table,     fn() => ['active' => 1], 1);
            $value  = DbValueEqualsFilter::make($this->table, 'name', fn() => ['id' => 1], 'Alice');

            self::assertTrue($exists($u, []),  'exists crashed on: ' . get_debug_type($u));
            self::assertTrue($noex($u, []),    'notExists crashed on: ' . get_debug_type($u));
            self::assertTrue($count($u, []),   'count crashed on: ' . get_debug_type($u));
            self::assertTrue($value($u, []),   'valueEquals crashed on: ' . get_debug_type($u));
        }
    }

    #[Test]
    public function nonexistent_connection_is_rejected(): void
    {
        $f = DbExistsFilter::make($this->table, fn() => ['id' => 1], 'no_such_conn_xyz');

        $this->expectException(\InvalidArgumentException::class);
        $f([], []);
    }

    // ══════════════════════════════════════════════════════════════════
    //  8. Cross-cutting — return type matches contract
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function all_four_return_bool_not_result_or_adaptor(): void
    {
        $cases = [
            DbExistsFilter::make($this->table,    fn() => ['id' => 1]),
            DbNotExistsFilter::make($this->table, fn() => ['id' => 1]),
            DbCountFilter::make($this->table,     fn() => ['id' => 1], 1),
            DbValueEqualsFilter::make($this->table, 'id', fn() => ['id' => 1], 1),
        ];

        foreach ($cases as $i => $c) {
            $r = $c([], []);
            self::assertIsBool($r, "case #$i must return bool");
            self::assertNotInstanceOf(Result::class, $r);
            self::assertNotInstanceOf(FilterAdaptor::class, $r);
        }
    }

    // DbCount DX-fresh
    #[Test]
    public function dbCount_both_null_throws_at_construction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('at least one bound');
        DbCountFilter::make($this->table, fn() => [], minCount: null, maxCount: null);
    }

    #[Test]
    public function dbCount_inverted_range_throws_at_construction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('range is empty');
        DbCountFilter::make($this->table, fn() => [], minCount: 7, maxCount: 3);
    }

    #[Test]
    public function dbCount_upper_bounded_only(): void
    {
        // 4 seed rows total
        self::assertTrue (DbCountFilter::make($this->table, fn() => [], minCount: null, maxCount: 4)([], []));
        self::assertTrue (DbCountFilter::make($this->table, fn() => [], minCount: null, maxCount: 10)([], []));
        self::assertFalse(DbCountFilter::make($this->table, fn() => [], minCount: null, maxCount: 3)([], []));
    }

    #[Test]
    public function dbCount_inclusive_range(): void
    {
        // active=1 → 2 rows
        self::assertTrue (DbCountFilter::make($this->table, fn() => ['active' => 1], minCount: 1, maxCount: 2)([], []));
        self::assertTrue (DbCountFilter::make($this->table, fn() => ['active' => 1], minCount: 2, maxCount: 2)([], [])); // boundary
        self::assertFalse(DbCountFilter::make($this->table, fn() => ['active' => 1], minCount: 3, maxCount: 5)([], []));
        self::assertFalse(DbCountFilter::make($this->table, fn() => ['active' => 1], minCount: 0, maxCount: 1)([], []));
    }

    #[Test]
    public function dbCount_exact_match_via_equal_bounds(): void
    {
        // 4 rows total
        self::assertTrue (DbCountFilter::make($this->table, fn() => [], minCount: 4, maxCount: 4)([], []));
        self::assertFalse(DbCountFilter::make($this->table, fn() => [], minCount: 3, maxCount: 3)([], []));
    }

    #[Test]
    public function dbCount_zero_exact_matches_no_matching_rows(): void // dbCount_zero_range_is_the_empty_result_set_predicate()
    {
        // 4 seed rows → never 0
        self::assertFalse(DbCountFilter::make($this->table, fn() => [], minCount: 0, maxCount: 0)([], []));
        // 9999 → 0 rows → matches
        self::assertTrue (DbCountFilter::make($this->table, fn() => ['id' => 9999], minCount: 0, maxCount: 0)([], []));
    }

    #[Test]
    public function dbCount_introspection_helpers(): void
    {
        $range = DbCountFilter::make($this->table, fn() => [], 3, 7);
        self::assertTrue($range->isRange());
        self::assertTrue($range->isLowerBounded());
        self::assertTrue($range->isUpperBounded());
        self::assertSame(3, $range->getMinCount());
        self::assertSame(7, $range->getMaxCount());

        $upper = DbCountFilter::make($this->table, fn() => [], minCount: null, maxCount: 5);
        self::assertFalse($upper->isRange());
        self::assertFalse($upper->isLowerBounded());
        self::assertTrue($upper->isUpperBounded());
        self::assertNull($upper->getMinCount());
    }
}
