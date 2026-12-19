<?php

namespace Tests\Unit\Library;

use Mysql_import;
use Postgres_schema;
use ReflectionClass;
use Tests\TestCase;

class MysqlImportTest extends TestCase
{
    protected function setUp(): void
    {
        require_once APPPATH . 'libraries/Mysql_import.php';
        require_once APPPATH . 'libraries/Postgres_schema.php';
    }

    public function testAutoIncrementIsReadFromTheCreateTableStatement()
    {
        $this->assertSame(
            28,
            Mysql_import::auto_increment(
                "CREATE TABLE `ea_appointments` (\n  `id` int NOT NULL AUTO_INCREMENT\n) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4",
            ),
        );
    }

    public function testAutoIncrementIsNullWhenTheTableNeverUsedIt()
    {
        $this->assertNull(
            Mysql_import::auto_increment(
                "CREATE TABLE `ea_consents` (\n  `id` int NOT NULL AUTO_INCREMENT\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            ),
        );
    }

    public function testIdentityContinuesAfterDeletedRecords()
    {
        // Rows up to ID 20 remain, but MySQL already handed out IDs up to 27.
        $this->assertSame(27, Mysql_import::last_identity_value(20, 28));
    }

    public function testIdentityContinuesAfterTheHighestIdWhenItIsAhead()
    {
        $this->assertSame(30, Mysql_import::last_identity_value(30, 28));
    }

    public function testIdentityStartsFromScratchForUnusedTables()
    {
        $this->assertSame(0, Mysql_import::last_identity_value(0, null));
        $this->assertSame(0, Mysql_import::last_identity_value(0, 1));
    }

    public function testZeroDatesBecomeNull()
    {
        $this->assertSame(
            [
                'id' => '3',
                'start_datetime' => null,
                'start_date' => null,
                'end_datetime' => '2026-12-21 10:30:00',
                'notes' => '0000-00-00 was a zero date',
                'id_services' => null,
            ],
            Mysql_import::normalize_row([
                'id' => '3',
                'start_datetime' => '0000-00-00 00:00:00',
                'start_date' => '0000-00-00',
                'end_datetime' => '2026-12-21 10:30:00',
                'notes' => '0000-00-00 was a zero date',
                'id_services' => null,
            ]),
        );
    }

    public function testNulCharactersAreRemoved()
    {
        $this->assertSame(
            ['description' => 'cortebarba', 'notes' => 'sin cambios'],
            Mysql_import::normalize_row(['description' => "corte\0barba", 'notes' => 'sin cambios']),
        );
    }

    public function testCompositePrimaryKeys()
    {
        $this->assertSame(['id'], Mysql_import::primary_key('appointments'));
        $this->assertSame(['id_users', 'id_services'], Mysql_import::primary_key('services_providers'));
    }

    public function testEveryBaselineTableIsImported()
    {
        $imported = Mysql_import::TABLES;
        $baseline = Postgres_schema::TABLES;

        sort($imported);
        sort($baseline);

        $this->assertSame($baseline, $imported);
    }

    public function testTablesAreImportedAfterTheTablesTheyReference()
    {
        $schema = (new ReflectionClass(Postgres_schema::class))->newInstanceWithoutConstructor();

        foreach ($schema->statements('ea_') as $statement) {
            if (!preg_match('/^CREATE TABLE ea_(\w+) \(/', $statement, $table)) {
                continue;
            }

            preg_match_all('/REFERENCES ea_(\w+) /', $statement, $references);

            foreach ($references[1] as $referenced_table) {
                $this->assertLessThan(
                    array_search($table[1], Mysql_import::TABLES, true),
                    array_search($referenced_table, Mysql_import::TABLES, true),
                    "{$table[1]} is imported before {$referenced_table}",
                );
            }
        }
    }
}
