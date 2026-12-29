<?php

declare(strict_types=1);

namespace Trunk\Database\Migration;

use Closure;
use Trunk\Database\Connection\Connection;
use Trunk\Database\Schema\Schema;

/**
 * What a migration file returns:
 *
 *   return new Migration(
 *       up: function (Schema $schema): void { $schema->create('users', ...); },
 *       down: function (Schema $schema): void { $schema->drop('users'); },
 *   );
 *
 * To change data as well, take the connection as a second argument:
 * `up: function (Schema $schema, Connection $db): void { ... }`.
 *
 * @api
 */
final readonly class Migration
{
    /**
     * @param Closure(Schema, Connection): void $up
     * @param Closure(Schema, Connection): void $down
     */
    public function __construct(public Closure $up, public Closure $down) {}
}
