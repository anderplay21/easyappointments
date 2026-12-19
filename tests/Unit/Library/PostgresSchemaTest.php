<?php

namespace Tests\Unit\Library;

use Postgres_schema;
use ReflectionClass;
use Tests\TestCase;

class PostgresSchemaTest extends TestCase
{
    private function statements(): array
    {
        require_once APPPATH . 'libraries/Postgres_schema.php';

        $schema = (new ReflectionClass(Postgres_schema::class))->newInstanceWithoutConstructor();

        return $schema->statements('ea_');
    }

    public function testEveryTableIsCreatedExactlyOnce()
    {
        $created = [];

        foreach ($this->statements() as $statement) {
            if (preg_match('/^CREATE TABLE ea_(\w+) \(/', $statement, $matches)) {
                $created[] = $matches[1];
            }
        }

        $expected = Postgres_schema::TABLES;

        sort($created);
        sort($expected);

        $this->assertSame($expected, $created);
    }

    public function testTablesAreCreatedBeforeTheForeignKeysThatReferenceThem()
    {
        $created = [];

        foreach ($this->statements() as $statement) {
            preg_match_all('/REFERENCES ea_(\w+) /', $statement, $references);

            foreach ($references[1] as $referenced_table) {
                $this->assertContains($referenced_table, $created, 'Referenced before creation: ' . $referenced_table);
            }

            if (preg_match('/^CREATE TABLE ea_(\w+) \(/', $statement, $matches)) {
                $created[] = $matches[1];
            }
        }
    }

    public function testIndexNamesAreUnique()
    {
        $names = [];

        foreach ($this->statements() as $statement) {
            if (preg_match('/^CREATE INDEX (\w+) ON /', $statement, $matches)) {
                $names[] = $matches[1];
            }
        }

        $this->assertNotEmpty($names);
        $this->assertSame(array_unique($names), $names);
    }

    public function testTheTablePrefixIsApplied()
    {
        require_once APPPATH . 'libraries/Postgres_schema.php';

        $schema = (new ReflectionClass(Postgres_schema::class))->newInstanceWithoutConstructor();

        $sql = implode("\n", $schema->statements('custom_'));

        $this->assertStringContainsString('CREATE TABLE custom_appointments (', $sql);
        $this->assertStringContainsString('REFERENCES custom_users (id)', $sql);
        $this->assertStringNotContainsString('ea_', $sql);
    }

    public function testTheBaselineVersionIsAnExistingMigration()
    {
        $files = glob(APPPATH . 'migrations/' . sprintf('%03d', Postgres_schema::BASELINE_VERSION) . '_*.php');

        $this->assertCount(1, $files);
    }
}
