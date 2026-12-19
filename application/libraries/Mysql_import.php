<?php defined('BASEPATH') or exit('No direct script access allowed');

/* ----------------------------------------------------------------------------
 * Easy!Appointments - Online Appointment Scheduler
 *
 * @package     EasyAppointments
 * @author      A.Tselegidis <alextselegidis@gmail.com>
 * @copyright   Copyright (c) Alex Tselegidis
 * @license     https://opensource.org/licenses/GPL-3.0 - GPLv3
 * @link        https://easyappointments.org
 * @since       v1.6.1
 * ---------------------------------------------------------------------------- */

/**
 * Mysql_import library.
 *
 * Copies all the data of a MySQL installation into the configured PostgreSQL database, which must be freshly migrated
 * (php index.php console migrate) and at the same migration version.
 *
 * The copy keeps every record ID and runs in a single transaction that is only committed after every table has been
 * compared row by row with the source. The identity sequences continue from the MySQL AUTO_INCREMENT values, so that
 * the IDs of deleted records are not handed out again (external applications may still reference them).
 *
 * @package Libraries
 */
class Mysql_import
{
    /**
     * Tables in foreign key order (referenced tables first).
     */
    public const TABLES = [
        'roles',
        'users',
        'user_settings',
        'service_categories',
        'services',
        'services_providers',
        'secretaries_providers',
        'appointments',
        'blocked_periods',
        'consents',
        'settings',
        'webhooks',
        'working_plan_exceptions',
    ];

    /**
     * Primary keys of the tables that do not use an "id" identity column.
     */
    public const COMPOSITE_KEYS = [
        'user_settings' => ['id_users'],
        'services_providers' => ['id_users', 'id_services'],
        'secretaries_providers' => ['id_users_secretary', 'id_users_provider'],
    ];

    /**
     * Rows read and written per query.
     */
    private const BATCH_SIZE = 500;

    /**
     * @var EA_Controller|CI_Controller
     */
    protected EA_Controller|CI_Controller $CI;

    /**
     * Mysql_import constructor.
     */
    public function __construct()
    {
        $this->CI = &get_instance();
    }

    /**
     * Import all the data of the source MySQL database into the target PostgreSQL database.
     *
     * @param object $source MySQL connection (CI database object).
     * @param object $target PostgreSQL connection (CI database object).
     *
     * @return array Returns the number of copied rows per table.
     *
     * @throws RuntimeException When a check fails, in which case nothing is written.
     */
    public function import(object $source, object $target): array
    {
        $this->check($source, $target);

        $target->trans_begin();

        try {
            $tables = array_map(
                fn(string $table) => $target->escape_identifiers($target->dbprefix($table)),
                self::TABLES,
            );

            $target->query('TRUNCATE ' . implode(', ', $tables) . ' RESTART IDENTITY CASCADE');

            $counts = [];

            foreach (self::TABLES as $table) {
                $counts[$table] = $this->copy_table($source, $target, $table);
            }

            foreach (self::TABLES as $table) {
                if (!isset(self::COMPOSITE_KEYS[$table])) {
                    $this->continue_identity($source, $target, $table);
                }
            }

            foreach (self::TABLES as $table) {
                $this->verify_table($source, $target, $table);
            }

            if ($target->trans_status() === false) {
                throw new RuntimeException('The PostgreSQL transaction failed.');
            }

            $target->trans_commit();

            return $counts;
        } catch (Throwable $e) {
            $target->trans_rollback();

            throw $e;
        }
    }

    /**
     * Get the primary key columns of a table.
     *
     * @param string $table Table name (without prefix).
     *
     * @return string[]
     */
    public static function primary_key(string $table): array
    {
        return self::COMPOSITE_KEYS[$table] ?? ['id'];
    }

    /**
     * Read the AUTO_INCREMENT value from the output of SHOW CREATE TABLE.
     *
     * information_schema.TABLES is not used because MySQL 8 caches its AUTO_INCREMENT values.
     *
     * @param string $create_table CREATE TABLE statement.
     *
     * @return int|null Returns NULL when the table has not used its AUTO_INCREMENT yet.
     */
    public static function auto_increment(string $create_table): ?int
    {
        return preg_match('/\bAUTO_INCREMENT=(\d+)/', $create_table, $matches) ? (int) $matches[1] : null;
    }

    /**
     * Get the last identity value to set, so that the next record gets the ID that MySQL would have given it.
     *
     * @param int $max_id Highest ID in the table (0 when empty).
     * @param int|null $auto_increment Next MySQL AUTO_INCREMENT value, if any.
     *
     * @return int Returns 0 when no ID has been used yet.
     */
    public static function last_identity_value(int $max_id, ?int $auto_increment): int
    {
        return max($max_id, ($auto_increment ?? 1) - 1);
    }

    /**
     * Normalize a source row for PostgreSQL, which cannot store some MySQL values:
     *
     * - "Zero" dates (0000-00-00) are not valid dates and become NULL.
     * - NUL characters are not allowed in PostgreSQL text and are removed.
     *
     * @param array $row Source row.
     *
     * @return array
     */
    public static function normalize_row(array $row): array
    {
        foreach ($row as $field => $value) {
            if (!is_string($value)) {
                continue;
            }

            if (preg_match('/^0000-00-00( 00:00:00)?$/', $value)) {
                $row[$field] = null;
            } elseif (str_contains($value, "\0")) {
                $row[$field] = str_replace("\0", '', $value);
            }
        }

        return $row;
    }

    /**
     * Make sure that the import can run.
     *
     * @param object $source MySQL connection.
     * @param object $target PostgreSQL connection.
     *
     * @throws RuntimeException
     */
    private function check(object $source, object $target): void
    {
        if ($source->dbdriver !== 'mysqli') {
            throw new RuntimeException('The source database must be a MySQL database (mysqli driver).');
        }

        if ($target->dbdriver !== 'postgre') {
            throw new RuntimeException('The configured database must be PostgreSQL (DB_DRIVER = \'postgre\').');
        }

        $source_version =
            (int) ($source->query('SELECT version FROM ' . $this->mysql_table($source, 'migrations'))->row_array()[
                'version'
            ] ?? 0);

        $target_version = (int) ($target->get('migrations')->row_array()['version'] ?? 0);

        if ($source_version !== $target_version) {
            throw new RuntimeException(
                "The MySQL database is at migration {$source_version} and the PostgreSQL database at {$target_version}, migrate them to the same version first.",
            );
        }

        foreach (self::TABLES as $table) {
            $source_fields = $source
                ->query('SELECT * FROM ' . $this->mysql_table($source, $table) . ' LIMIT 0')
                ->list_fields();

            $target_fields = $target->list_fields($target->dbprefix($table));

            sort($source_fields);

            sort($target_fields);

            if ($source_fields !== $target_fields) {
                throw new RuntimeException(
                    "The columns of the {$table} table differ between the two databases (only in MySQL: " .
                        implode(', ', array_diff($source_fields, $target_fields)) .
                        '; only in PostgreSQL: ' .
                        implode(', ', array_diff($target_fields, $source_fields)) .
                        ').',
                );
            }
        }

        if ($target->count_all('users') > 0 || $target->count_all('appointments') > 0) {
            throw new RuntimeException(
                'The PostgreSQL database already has users or appointments. Import only into a freshly migrated database.',
            );
        }
    }

    /**
     * Copy every row of a table.
     *
     * @param object $source MySQL connection.
     * @param object $target PostgreSQL connection.
     * @param string $table Table name (without prefix).
     *
     * @return int Returns the number of copied rows.
     */
    private function copy_table(object $source, object $target, string $table): int
    {
        $count = 0;

        $offset = 0;

        do {
            $rows = $this->read_source_batch($source, $table, $offset);

            if (!empty($rows)) {
                $target->insert_batch($table, array_map([self::class, 'normalize_row'], $rows));
            }

            $count += count($rows);

            $offset += self::BATCH_SIZE;
        } while (count($rows) === self::BATCH_SIZE);

        return $count;
    }

    /**
     * Read a batch of target rows ordered by primary key.
     *
     * @param object $target PostgreSQL connection.
     * @param string $table Table name (without prefix).
     * @param int $offset Row offset.
     *
     * @return array
     */
    private function read_target_batch(object $target, string $table, int $offset): array
    {
        foreach (self::primary_key($table) as $column) {
            $target->order_by($column, 'ASC');
        }

        return $target->get($table, self::BATCH_SIZE, $offset)->result_array();
    }

    /**
     * Read a batch of source rows ordered by primary key.
     *
     * @param object $source MySQL connection.
     * @param string $table Table name (without prefix).
     * @param int $offset Row offset.
     *
     * @return array
     */
    private function read_source_batch(object $source, string $table, int $offset): array
    {
        $order_by = implode(', ', array_map(fn(string $column) => '`' . $column . '`', self::primary_key($table)));

        return $source
            ->query(
                'SELECT * FROM ' .
                    $this->mysql_table($source, $table) .
                    ' ORDER BY ' .
                    $order_by .
                    ' LIMIT ' .
                    self::BATCH_SIZE .
                    ' OFFSET ' .
                    $offset,
            )
            ->result_array();
    }

    /**
     * Quote a table name for MySQL.
     *
     * The source queries are written by hand instead of going through the query builder: CodeIgniter caches the
     * identifier quote character of the first connection that escapes an identifier in a static variable shared by all
     * the connections, so with the PostgreSQL connection in use, MySQL would get "double quoted" identifiers.
     *
     * @param object $source MySQL connection.
     * @param string $table Table name (without prefix).
     *
     * @return string
     */
    private function mysql_table(object $source, string $table): string
    {
        return '`' . $source->dbprefix . $table . '`';
    }

    /**
     * Continue the identity sequence of a table from the MySQL AUTO_INCREMENT value.
     *
     * @param object $source MySQL connection.
     * @param object $target PostgreSQL connection.
     * @param string $table Table name (without prefix).
     */
    private function continue_identity(object $source, object $target, string $table): void
    {
        $create_table = $source->query('SHOW CREATE TABLE ' . $this->mysql_table($source, $table))->row_array();

        $auto_increment = self::auto_increment((string) end($create_table));

        $max_id = (int) ($target->select_max('id')->get($table)->row_array()['id'] ?? 0);

        $last_value = self::last_identity_value($max_id, $auto_increment);

        // setval(sequence, 1, false) makes the next ID 1, setval(sequence, n, true) makes it n + 1. The flag is a SQL
        // literal, because EA_DB_postgre_driver escapes PHP booleans as integers.
        $target->query('SELECT setval(pg_get_serial_sequence(?, ?), ?, ' . ($last_value > 0 ? 'true' : 'false') . ')', [
            $target->dbprefix($table),
            'id',
            max($last_value, 1),
        ]);
    }

    /**
     * Compare every row of a table between the source and the target.
     *
     * @param object $source MySQL connection.
     * @param object $target PostgreSQL connection.
     * @param string $table Table name (without prefix).
     *
     * @throws RuntimeException
     */
    private function verify_table(object $source, object $target, string $table): void
    {
        $offset = 0;

        do {
            $source_rows = array_map(
                [self::class, 'normalize_row'],
                $this->read_source_batch($source, $table, $offset),
            );

            $target_rows = $this->read_target_batch($target, $table, $offset);

            if ($this->comparable($source_rows) !== $this->comparable($target_rows)) {
                throw new RuntimeException(
                    "The copied {$table} rows (from row {$offset}) differ from the MySQL ones, nothing was imported.",
                );
            }

            $offset += self::BATCH_SIZE;
        } while (count($source_rows) === self::BATCH_SIZE);
    }

    /**
     * Turn rows into comparable values (same column order, every value as a string or NULL).
     *
     * @param array $rows Rows.
     *
     * @return array
     */
    private function comparable(array $rows): array
    {
        return array_map(function (array $row) {
            ksort($row);

            return array_map(fn($value) => $value === null ? null : (string) $value, $row);
        }, $rows);
    }
}
