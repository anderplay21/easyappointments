<?php defined('BASEPATH') or exit('No direct script access allowed');

/* ----------------------------------------------------------------------------
 * Easy!Appointments - Online Appointment Scheduler
 *
 * @package     EasyAppointments
 * @author      A.Tselegidis <alextselegidis@gmail.com>
 * @copyright   Copyright (c) Alex Tselegidis
 * @license     https://opensource.org/licenses/GPL-3.0 - GPLv3
 * @link        https://easyappointments.org
 * @since       v1.4.0
 * ---------------------------------------------------------------------------- */

/**
 * Instance library.
 *
 * Handles all Easy!Appointments instance related functionality.
 *
 * @package Libraries
 */
class Instance
{
    /**
     * @var EA_Controller|CI_Controller
     */
    protected EA_Controller|CI_Controller $CI;

    /**
     * Installation constructor.
     */
    public function __construct()
    {
        $this->CI = &get_instance();

        $this->CI->load->model('admins_model');
        $this->CI->load->model('services_model');
        $this->CI->load->model('providers_model');
        $this->CI->load->model('customers_model');

        $this->CI->load->library('timezones');
        $this->CI->load->library('migration');
    }

    /**
     * Migrate the database to the latest state.
     *
     * @param string $type Provide "fresh" to revert previous migrations and start from the beginning or "up"/"down" to step.
     */
    public function migrate(string $type = ''): void
    {
        if ($this->CI->db->dbdriver === 'postgre') {
            $this->migrate_postgres($type);

            return;
        }

        $current_version = $this->CI->migration->current_version();

        if ($type === 'up') {
            if (!$this->CI->migration->version($current_version + 1)) {
                show_error($this->CI->migration->error_string());
            }

            return;
        }

        if ($type === 'down') {
            if (!$this->CI->migration->version($current_version - 1)) {
                show_error($this->CI->migration->error_string());
            }

            return;
        }

        if ($type === 'fresh' && !$this->CI->migration->version(0)) {
            show_error($this->CI->migration->error_string());
        }

        if ($this->CI->migration->latest() === false) {
            show_error($this->CI->migration->error_string());
        }
    }

    /**
     * Migrate a PostgreSQL database.
     *
     * The MySQL migrations up to the baseline version are replaced by the Postgres_schema library, the ones after it
     * run as usual.
     *
     * @param string $type Provide "fresh" to drop the tables and start from the beginning or "up"/"down" to step.
     */
    protected function migrate_postgres(string $type = ''): void
    {
        $this->CI->load->library('postgres_schema');

        $baseline_version = Postgres_schema::BASELINE_VERSION;

        $current_version = $this->CI->migration->current_version();

        if ($type === 'fresh') {
            if ($current_version > $baseline_version && !$this->CI->migration->version($baseline_version)) {
                show_error($this->CI->migration->error_string());
            }

            $this->CI->postgres_schema->drop();

            $this->CI->migration->set_version(0);

            $current_version = 0;
        }

        if ($current_version > 0 && $current_version < $baseline_version) {
            show_error(
                'The PostgreSQL database is at migration ' .
                    $current_version .
                    ', but only versions from ' .
                    $baseline_version .
                    ' on are supported. Run "php index.php console migrate fresh" on an empty database.',
            );
        }

        if ($type === 'down') {
            if ($current_version - 1 < $baseline_version) {
                show_error('PostgreSQL databases cannot be migrated below version ' . $baseline_version . '.');
            }

            if (!$this->CI->migration->version($current_version - 1)) {
                show_error($this->CI->migration->error_string());
            }

            return;
        }

        if ($current_version === 0) {
            $this->CI->postgres_schema->create();

            $this->CI->migration->set_version($baseline_version);

            if ($type === 'up') {
                return;
            }

            $current_version = $baseline_version;
        }

        if ($type === 'up') {
            if (!$this->CI->migration->version($current_version + 1)) {
                show_error($this->CI->migration->error_string());
            }

            return;
        }

        if ($this->CI->migration->latest() === false) {
            show_error($this->CI->migration->error_string());
        }
    }

    /**
     * Seed the database with test data.
     *
     * @return string Return's the administrator user password.
     *
     * @throws Exception
     */
    public function seed(): string
    {
        // Settings

        setting([
            'company_name' => 'Company Name',
            'company_email' => 'info@example.org',
            'company_link' => 'https://example.org',
        ]);

        // Admin

        $password = 'administrator';

        $this->CI->admins_model->save([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.org',
            'phone_number' => '+10000000000',
            'settings' => [
                'username' => 'administrator',
                'password' => $password,
                'notifications' => true,
                'calendar_view' => CALENDAR_VIEW_DEFAULT,
            ],
        ]);

        // Service

        $service_id = $this->CI->services_model->save([
            'name' => 'Service',
            'duration' => '30',
            'price' => '0',
            'currency' => '',
            'slot_interval' => 15,
            'attendants_number' => '1',
        ]);

        // Provider

        $this->CI->providers_model->save([
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane@example.org',
            'phone_number' => '+10000000000',
            'services' => [$service_id],
            'settings' => [
                'username' => 'janedoe',
                'password' => random_string(),
                'working_plan' => setting('company_working_plan'),
                'working_plan_exceptions' => '{}',
                'notifications' => true,
                'google_sync' => false,
                'sync_past_days' => 30,
                'sync_future_days' => 90,
                'calendar_view' => CALENDAR_VIEW_DEFAULT,
            ],
        ]);

        // Customer

        $this->CI->customers_model->save([
            'first_name' => 'James',
            'last_name' => 'Doe',
            'email' => 'james@example.org',
            'phone_number' => '+10000000000',
        ]);

        return $password;
    }

    /**
     * Create a database backup file.
     *
     * @param string|null $path Override the default backup path (storage/backups/*).
     *
     * @throws Exception
     */
    public function backup(?string $path = null): void
    {
        $path = $path ?? APPPATH . '/../storage/backups';

        if (!file_exists($path)) {
            throw new InvalidArgumentException('The backup path does not exist: ' . $path);
        }

        if (!is_writable($path)) {
            throw new RuntimeException('The backup path is not writable: ' . $path);
        }

        // CodeIgniter can only back up MySQL databases, PostgreSQL ones are dumped with pg_dump.
        $contents =
            $this->CI->db->dbdriver === 'postgre' ? gzencode($this->dump_postgres()) : $this->CI->dbutil->backup();

        $filename = 'easyappointments-backup-' . date('Y-m-d-His') . '.gz';

        write_file(rtrim($path, '/') . '/' . $filename, $contents);
    }

    /**
     * Dump the PostgreSQL database as plain SQL with pg_dump (from the PostgreSQL client tools).
     *
     * @return string Returns the SQL dump.
     *
     * @throws RuntimeException
     */
    protected function dump_postgres(): string
    {
        $db = $this->CI->db;

        $command = [
            'pg_dump',
            '--no-owner',
            '--no-privileges',
            '--username=' . $db->username,
            '--dbname=' . $db->database,
        ];

        if (!empty($db->hostname)) {
            $command[] = '--host=' . $db->hostname;
        }

        if (!empty($db->port)) {
            $command[] = '--port=' . $db->port;
        }

        // Pass the password in the environment, so that it does not show up in the process list.
        $environment = array_merge(getenv(), ['PGPASSWORD' => (string) $db->password]);

        $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);

        if (!is_resource($process)) {
            throw new RuntimeException(
                'Could not run pg_dump, make sure that the PostgreSQL client tools are installed.',
            );
        }

        $dump = stream_get_contents($pipes[1]);

        $errors = stream_get_contents($pipes[2]);

        fclose($pipes[1]);

        fclose($pipes[2]);

        if (proc_close($process) !== 0 || $dump === false || $dump === '') {
            throw new RuntimeException('The pg_dump backup failed: ' . trim((string) $errors));
        }

        return $dump;
    }
}
