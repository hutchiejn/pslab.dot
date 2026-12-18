<?php

namespace Tests\Isolation;

use PDOException;
use Tests\TestCase;

final class MariaBoundaryProbeTest extends TestCase
{
    public function test_private_mariadb_profile_supports_required_database_semantics(): void
    {
        $database = $this->app['db']->connection();
        $connection = $database->getPdo();
        $this->assertSame(['mysql'], array_keys(config('database.connections')));
        $this->assertSame('pslab-test-'.substr(getenv('PSLAB_ISOLATED_RUN'), 0, 12), $connection->query('SELECT DATABASE()')->fetchColumn());
        $this->assertStringStartsWith('11.8.2-MariaDB', $connection->query('SELECT VERSION()')->fetchColumn());

        $connection->exec('CREATE TABLE boundary_parent (id INT PRIMARY KEY) ENGINE=InnoDB');
        $connection->exec('CREATE TABLE boundary_child (id INT PRIMARY KEY, parent_id INT, amount DECIMAL(20,8), details JSON, FOREIGN KEY (parent_id) REFERENCES boundary_parent(id)) ENGINE=InnoDB');
        $connection->exec('INSERT INTO boundary_parent VALUES (1)');
        $connection->exec(<<<'SQL'
            INSERT INTO boundary_child VALUES (1, 1, 123456789.12345678, '{"marker":"synthetic"}')
            SQL);
        $this->assertSame('123456789.12345678', $connection->query('SELECT amount FROM boundary_child')->fetchColumn());
        $this->assertSame('synthetic', $connection->query("SELECT JSON_UNQUOTE(JSON_EXTRACT(details, '$.marker')) FROM boundary_child")->fetchColumn());

        try {
            $connection->exec('INSERT INTO boundary_child (id, parent_id) VALUES (2, 999)');
            $this->fail('The fixture foreign key accepted a missing parent.');
        } catch (PDOException $exception) {
            $this->assertSame(1452, $exception->errorInfo[1]);
        }

        $second = $this->app['db']->connectUsing('boundary_second', config('database.connections.mysql'))->getPdo();
        $second->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $connection->beginTransaction();
        try {
            $connection->query('SELECT id FROM boundary_child WHERE id = 1 FOR UPDATE')->fetchColumn();
            try {
                $second->exec('UPDATE boundary_child SET amount = 1 WHERE id = 1');
                $this->fail('A concurrent connection acquired a row already locked by the fixture.');
            } catch (PDOException $exception) {
                $this->assertSame(1205, $exception->errorInfo[1]);
            }
            $connection->exec('UPDATE boundary_child SET amount = 2 WHERE id = 1');
        } finally {
            $connection->rollBack();
        }
        $this->assertSame('123456789.12345678', $connection->query('SELECT amount FROM boundary_child')->fetchColumn());

        try {
            $connection->query('SELECT id FROM pslab_other_fixture.anchor');
            $this->fail('The synthetic app account read outside its own disposable schema.');
        } catch (PDOException $exception) {
            $this->assertContains($exception->errorInfo[1], [1044, 1142]);
        }
    }
}
