<?php

namespace Tests\Unit\Core;

use EA_DB_postgre_driver;
use Tests\TestCase;

class EaDbPostgreDriverTest extends TestCase
{
    private function driver(): EA_DB_postgre_driver
    {
        require_once BASEPATH . 'database/DB_driver.php';
        require_once BASEPATH . 'database/DB_query_builder.php';

        if (!class_exists('CI_DB', false)) {
            class_alias('CI_DB_query_builder', 'CI_DB');
        }

        require_once BASEPATH . 'database/drivers/postgre/postgre_driver.php';
        require_once APPPATH . 'core/EA_DB_postgre_driver.php';

        // No connection: skip the constructor and escape strings without pg_escape_string().
        $driver = new class extends EA_DB_postgre_driver {
            public function __construct() {}

            protected function _escape_str($str)
            {
                return str_replace("'", "''", $str);
            }
        };

        $driver->dbprefix = 'ea_';

        return $driver;
    }

    public function testBooleansAreEscapedAsIntegers()
    {
        $driver = $this->driver();

        $this->assertSame(1, $driver->escape(true));
        $this->assertSame(0, $driver->escape(false));
    }

    public function testLikeIgnoresCaseAndAccentsAndCastsTheColumnToText()
    {
        $sql = $this->driver()->from('appointments')->like('notes', 'Barba')->get_compiled_select();

        $this->assertSame(
            "SELECT *\nFROM \"ea_appointments\"\nWHERE  unaccent(CAST(\"notes\" AS TEXT))  ILIKE unaccent('%Barba%') ESCAPE '!' ",
            $sql,
        );
    }

    public function testLikeKeepsTheWildcardSideAndEscapesTheValue()
    {
        $sql = $this->driver()->from('users')->like('users.email', "o'brien_%", 'after')->get_compiled_select();

        $this->assertStringContainsString(
            "unaccent(CAST(\"ea_users\".\"email\" AS TEXT))  ILIKE unaccent('o''brien!_!%%') ESCAPE '!'",
            $sql,
        );
    }

    public function testOrLikeAndNotLikeAreCombinedLikeTheQueryBuilder()
    {
        $sql = $this->driver()
            ->from('users')
            ->where('id_roles', 3)
            ->group_start()
            ->like('first_name', 'jose')
            ->or_like("CONCAT_WS(' ', first_name, last_name)", 'jose')
            ->group_end()
            ->not_like('email', 'example')
            ->get_compiled_select();

        $this->assertStringContainsString(
            "WHERE \"id_roles\" = 3\nAND   (\n unaccent(CAST(\"first_name\" AS TEXT))",
            $sql,
        );
        $this->assertStringContainsString(
            "OR  unaccent(CAST(CONCAT_WS(' ', first_name, last_name) AS TEXT))  ILIKE unaccent('%jose%')",
            $sql,
        );
        $this->assertStringContainsString(
            "AND  unaccent(CAST(\"email\" AS TEXT)) NOT ILIKE unaccent('%example%')",
            $sql,
        );
    }

    public function testBooleanWhereValuesMatchTheSmallintFlagColumns()
    {
        $sql = $this->driver()->from('users')->where('is_private', false)->get_compiled_select();

        $this->assertStringContainsString('WHERE "is_private" = 0', $sql);
    }
}
