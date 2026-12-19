<?php defined('BASEPATH') or exit('No direct script access allowed');

/* ----------------------------------------------------------------------------
 * Easy!Appointments - Online Appointment Scheduler
 *
 * @package     EasyAppointments
 * @author      A.Tselegidis <alextselegidis@gmail.com>
 * @copyright   Copyright (c) Alex Tselegidis
 * @license     https://opensource.org/licenses/GPL-3.0 - GPLv3
 * @link        https://easyappointments.org
 * @since       v1.3.2
 * ---------------------------------------------------------------------------- */

use Jsvrcek\ICS\Exception\CalendarEventException;

require_once __DIR__ . '/Google.php';
require_once __DIR__ . '/Caldav.php';

/**
 * Console controller.
 *
 * Handles all the Console related operations.
 */
class Console extends EA_Controller
{
    /**
     * Console constructor.
     */
    public function __construct()
    {
        if (!is_cli()) {
            exit('No direct script access allowed');
        }

        parent::__construct();

        $this->load->dbutil();

        $this->load->library('instance');
        $this->load->library('cleanup');

        $this->load->model('admins_model');
        $this->load->model('customers_model');
        $this->load->model('providers_model');
        $this->load->model('services_model');
        $this->load->model('settings_model');
    }

    /**
     * Perform a console installation.
     *
     * Use this method to install Easy!Appointments directly from the terminal.
     *
     * Usage:
     *
     * php index.php console install
     *
     * @throws Exception
     */
    public function install(): void
    {
        $this->instance->migrate('fresh');

        $password = $this->instance->seed();

        response(
            PHP_EOL . '⇾ Installation completed, login with "administrator" / "' . $password . '".' . PHP_EOL . PHP_EOL,
        );
    }

    /**
     * Migrate the database to the latest state.
     *
     * Use this method to upgrade an Easy!Appointments instance to the latest database state.
     *
     * Notice:
     *
     * Do not use this method to install the app as it will not seed the database with the initial entries (admin,
     * provider, service, settings etc.).
     *
     * Usage:
     *
     * php index.php console migrate
     *
     * php index.php console migrate fresh
     *
     * @param string $type
     */
    public function migrate(string $type = ''): void
    {
        $this->instance->migrate($type);
    }

    /**
     * Seed the database with test data.
     *
     * Use this method to add test data to your database
     *
     * Usage:
     *
     * php index.php console seed
     * @throws Exception
     */
    public function seed(): void
    {
        $this->instance->seed();
    }

    /**
     * Create a database backup file.
     *
     * Use this method to back up your Easy!Appointments data.
     *
     * Usage:
     *
     * php index.php console backup
     *
     * php index.php console backup /path/to/backup/folder
     *
     * @throws Exception
     */
    public function backup(): void
    {
        $this->instance->backup($GLOBALS['argv'][3] ?? null);
    }

    /**
     * Trigger the synchronization of all provider calendars with Google Calendar.
     *
     * Use this method in a cronjob to automatically sync events between Easy!Appointments and Google Calendar.
     *
     * Notice:
     *
     * Google syncing must first be enabled for each individual provider from inside the backend calendar page.
     *
     * Usage:
     *
     * php index.php console sync
     *
     * @throws CalendarEventException
     * @throws Exception
     * @throws Throwable
     */
    public function sync(): void
    {
        $providers = $this->providers_model->get();

        foreach ($providers as $provider) {
            if (filter_var($provider['settings']['google_sync'], FILTER_VALIDATE_BOOLEAN)) {
                Google::sync((string) $provider['id']);
            }

            if (filter_var($provider['settings']['caldav_sync'], FILTER_VALIDATE_BOOLEAN)) {
                Caldav::sync((string) $provider['id']);
            }
        }
    }

    /**
     * Clean up old customer data based on data retention settings.
     *
     * Use this method in a cronjob to automatically delete customer data older than the configured retention period.
     *
     * Usage:
     *
     * php index.php console cleanup
     *
     * @throws Exception
     */
    public function cleanup(): void
    {
        $this->cleanup->run();
    }

    /**
     * Import all the data of a MySQL installation into the configured PostgreSQL database.
     *
     * The PostgreSQL database must be freshly migrated (php index.php console migrate) and at the same migration
     * version as the MySQL one. The MySQL password is read from the EA_IMPORT_MYSQL_PASSWORD environment variable, so
     * that it does not show up in the command line.
     *
     * Usage:
     *
     * EA_IMPORT_MYSQL_PASSWORD=secret php index.php console import_mysql [host] [database] [username]
     *
     * @param string $host MySQL host.
     * @param string $database MySQL database name.
     * @param string $username MySQL user.
     */
    public function import_mysql(string $host = '', string $database = '', string $username = ''): void
    {
        // Failures are printed right away (response() only sends its output at the end of the request) and exit with
        // a non-zero status, so that scripts can tell that the import did not happen.
        if ($host === '' || $database === '' || $username === '') {
            echo PHP_EOL .
                '⇾ Usage: EA_IMPORT_MYSQL_PASSWORD=secret php index.php console import_mysql [host] [database] [username]' .
                PHP_EOL .
                PHP_EOL;

            exit(1);
        }

        $this->load->library('mysql_import');

        try {
            // Connect without db_debug, so that a connection error can be reported here instead of on an error page.
            $source = $this->load->database(
                [
                    'hostname' => $host,
                    'username' => $username,
                    'password' => (string) getenv('EA_IMPORT_MYSQL_PASSWORD'),
                    'database' => $database,
                    'dbdriver' => 'mysqli',
                    'dbprefix' => $this->db->dbprefix,
                    'pconnect' => false,
                    'db_debug' => false,
                    'char_set' => 'utf8mb4',
                    'dbcollat' => 'utf8mb4_unicode_ci',
                ],
                true,
            );

            if (empty($source->conn_id)) {
                throw new RuntimeException('Could not connect to the MySQL database: ' . $source->error()['message']);
            }

            $source->db_debug = true;

            $counts = $this->mysql_import->import($source, $this->db);
        } catch (Throwable $e) {
            echo PHP_EOL . '⇾ Import failed: ' . $e->getMessage() . PHP_EOL . PHP_EOL;

            exit(1);
        }

        $report = PHP_EOL;

        foreach ($counts as $table => $count) {
            $report .= '⇾ ' . str_pad($table, 26) . $count . ' row(s)' . PHP_EOL;
        }

        response($report . PHP_EOL . '⇾ Import completed, every table matches the MySQL database.' . PHP_EOL . PHP_EOL);
    }

    /**
     * Show help information about the console capabilities.
     *
     * Use this method to see the available commands.
     *
     * Usage:
     *
     * php index.php console help
     */
    public function help(): void
    {
        $help = [
            '',
            'Easy!Appointments ' . config('version'),
            '',
            'Usage:',
            '',
            '⇾ php index.php console [command] [arguments]',
            '',
            'Commands:',
            '',
            '⇾ php index.php console migrate',
            '⇾ php index.php console migrate fresh',
            '⇾ php index.php console migrate up',
            '⇾ php index.php console migrate down',
            '⇾ php index.php console seed',
            '⇾ php index.php console install',
            '⇾ php index.php console backup',
            '⇾ php index.php console sync',
            '⇾ php index.php console cleanup    (cleans sessions, logs, cache, and customer data)',
            '⇾ php index.php console import_mysql [host] [database] [username]    (copies a MySQL installation into PostgreSQL, password in EA_IMPORT_MYSQL_PASSWORD)',
            '',
            '',
        ];

        response(implode(PHP_EOL, $help));
    }
}
