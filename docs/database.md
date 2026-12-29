# Database

`trunk package:install database` (also pulled in by `orm` and `queue`). Drivers: **SQLite, MySQL, PostgreSQL** through PDO. Settings come from `.env` (`DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`); the password uses `secret()` so it is never compiled into `build/`. Named connections live in `config/database.php`.

Inject `Connection` (the default connection), `Schema`, or `ConnectionManager` for named connections. Connections open lazily, reconnect once if the server went away outside a transaction, and cache prepared statements.

## Query builder

Every value is a bound parameter. Table and column names are validated (letters, digits, underscores; `table.column`; `name as alias`); anything else needs an explicit `Raw`.

```php
$users = $db->table('users')
    ->select('id', 'name')
    ->where('active', true)
    ->where('age', '>', 18)
    ->orWhere('role', 'admin')
    ->whereIn('country', ['NG', 'GH'])
    ->orderBy('name')
    ->limit(20)->offset(40)
    ->get();                                   // list of associative arrays

$row  = $db->table('users')->where('email', $email)->first();      // ?array
$id   = $db->table('users')->insertGetId(['name' => 'Ada', 'email' => $email]);
$n    = $db->table('users')->where('id', $id)->update(['name' => 'Ada L.']);
$db->table('sessions')->where('last_activity', '<', $cutoff)->delete();
$db->table('counters')->where('id', 1)->update(['hits' => new Raw('hits + 1')]);   // atomic increment
```

Also: `join`, `leftJoin`, `groupBy`, `having`, `whereNull`, `whereBetween`, `distinct`, `count`, `sum`, `avg`, `min`, `max`, `exists`, `value`, `pluck`, `find`, `insert` (one or many rows), `insertGetIds`, `forPage`. **`update()` and `delete()` without a `where()` throw** unless you call `unrestricted()`. `LIKE` values are escaped for you. Direct SQL: `select`, `selectOne`, `scalar`, `execute` with `?` bindings.

**Text containing a NUL byte:** PostgreSQL silently cuts the text at it (MySQL and SQLite keep it). The ORM refuses such values on PostgreSQL; with the query builder, reject them yourself.

## Transactions

```php
$db->transaction(function (Connection $db): void {
    $db->table('accounts')->where('id', 1)->update(['balance' => new Raw('balance - 10')]);
    $db->table('accounts')->where('id', 2)->update(['balance' => new Raw('balance + 10')]);
});     // any Throwable rolls back and is rethrown; nested calls use savepoints
```

A queue job or web request that leaves a transaction open is detected and rolled back; the request is then answered with a `500`, never the success its handler returned, since nothing it wrote was kept.

### Locking rows

When a decision depends on what you read (is there stock left?), lock the rows you read so no other transaction can change them before you write:

```php
$db->transaction(function (Connection $db) use ($sku): void {
    $row = $db->table('stock')->where('sku', $sku)->lockForUpdate()->first();   // SELECT ... FOR UPDATE

    if ($row === null || $row['on_hand'] < 1) {
        throw new UserError(409, 'Sold out.');
    }

    $db->table('stock')->where('sku', $sku)->update(['on_hand' => $row['on_hand'] - 1]);
});
```

A second transaction locking the same row waits until the first commits, then sees the new value. `lockForUpdate()` refuses to run outside a transaction, and on `count()`, `exists()`, aggregates and `DISTINCT`/grouped queries (they return no rows to lock); rows of joined tables are locked too. Keep the transaction short: everything waiting on the row waits for it. On SQLite, which has no row locks, nothing is added to the query: a second transaction that writes after reading fails with "database is locked" instead, so data is never wrong, but the attempt must be retried.

When the whole change is one counter, an atomic update with a guard needs no lock and no read: `$db->table('stock')->where('sku', $sku)->where('on_hand', '>=', 1)->update(['on_hand' => new Raw('on_hand - 1')])` returns `0` when there was nothing left.

## Schema and migrations

`trunk make:migration create_orders_table` creates `database/migrations/<timestamp>_create_orders_table.php` returning a `Migration(up:, down:)`.

```php
$schema->create('orders', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');
    $table->string('reference', 40)->unique();
    $table->decimal('total', 10, 2)->default(0);
    $table->boolean('paid')->default(false);
    $table->json('meta')->nullable();
    $table->timestamps();
    $table->index(['customer_id', 'paid']);
});
$schema->table('orders', function (Blueprint $table): void {                        // alter
    $table->renameColumn('reference', 'number');       // keeps data, indexes and foreign keys; runs first
    $table->string('note')->nullable();
});
```

Column types: `id string text integer bigInteger boolean decimal float date dateTime timestamp json uuid binary foreignId`. Modifiers: `nullable default unsigned unique index primary constrained onDelete`. Blueprint, on an existing table: `renameColumn dropColumn dropIndex`. Schema: `create table drop dropIfExists rename hasTable hasColumn hasIndex dropAllTables`.

### Changing data

Take the connection as a second argument, and the change is recorded, ordered and (on SQLite and PostgreSQL) rolled back together with the table change it belongs to:

```php
return new Migration(
    up: function (Schema $schema, Connection $db): void {
        $schema->table('requests', fn (Blueprint $t) => $t->string('type', 20)->default('incident'));
        $db->table('requests')->where('subject', 'like', 'How do I%')->update(['type' => 'question']);
    },
    down: function (Schema $schema): void {
        $schema->table('requests', fn (Blueprint $t) => $t->dropColumn('type'));
    },
);
```

### Foreign keys on an existing table

`$table->foreignId('department_id')->nullable()->constrained('departments')` works in `$schema->table()` on all three databases. When the table already has rows the column must be nullable, since they have nothing to refer to yet. To give a column that already exists a foreign key, add a new one beside it, copy, and rename:

```php
up: function (Schema $schema, Connection $db): void {
    $schema->table('rules', fn (Blueprint $t) => $t->foreignId('department_ref')->nullable()->constrained('departments'));
    $db->table('rules')->unrestricted()->update(['department_ref' => new Raw('department_id')]);
    $schema->table('rules', fn (Blueprint $t) => $t->dropColumn('department_id'));
    $schema->table('rules', fn (Blueprint $t) => $t->renameColumn('department_ref', 'department_id'));
},
```

The copy fails if a row refers to something that no longer exists; clear or repair those rows first. An index on the old column must be dropped before the column (`dropIndex`) and added again after the rename.

### When a migration fails

SQLite and PostgreSQL undo a failed migration completely. MySQL cannot roll back table changes, so there the error lists the statements that had already run and the one that failed. Undo them by hand, or make the migration skip what exists and run it again:

```php
if (!$schema->hasColumn('orders', 'note')) {
    $schema->table('orders', fn (Blueprint $t) => $t->string('note')->nullable());
}
```

Commands: `trunk migrate`, `migrate:status`, `migrate:rollback [--step=N]`, `migrate:fresh` (drops everything; **refused in production**).

## Exceptions

`ConnectionException`, `QueryException` (message never contains SQL values or the server's text; the SQLSTATE class is kept), `InvalidQueryException`, `SchemaException`, `MigrationException`. Debug SQL (placeholders only) is on the exception; `log_queries` (on in debug) feeds the ORM's N+1 detector.
