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
 * Postgres_schema library.
 *
 * The numbered migrations up to BASELINE_VERSION are written for MySQL. On PostgreSQL they are not run: this library
 * creates the schema and the initial rows (roles and default settings) that they produce, and the migration version is
 * then set to BASELINE_VERSION. Migrations after it run on both databases, so they must only use the query builder and
 * dbforge, without MySQL specific SQL.
 *
 * Type mapping from MySQL: INT AUTO_INCREMENT => INTEGER IDENTITY, TINYINT => SMALLINT (kept numeric, see
 * EA_DB_postgre_driver), DATETIME/TIMESTAMP => TIMESTAMP(0), TIME => TIME(0), LONGTEXT => TEXT, DECIMAL => NUMERIC.
 * The user email and username are CITEXT, so that logins and the customer lookups by email stay case-insensitive as with
 * the MySQL utf8mb4_unicode_ci collation. The unaccent extension is used by the searches (see EA_DB_postgre_driver).
 *
 * @package Libraries
 */
class Postgres_schema
{
    /**
     * Last MySQL migration that the baseline schema replaces.
     */
    public const BASELINE_VERSION = 69;

    /**
     * Tables of the baseline schema (the migrations table is managed by CI_Migration).
     */
    public const TABLES = [
        'appointments',
        'blocked_periods',
        'consents',
        'roles',
        'secretaries_providers',
        'service_categories',
        'services',
        'services_providers',
        'settings',
        'user_settings',
        'users',
        'webhooks',
        'working_plan_exceptions',
    ];

    /**
     * Roles created by the migrations (permission values as in migration 001 and its updates).
     */
    private const ROLES = [
        [
            'name' => 'Administrator',
            'slug' => 'admin',
            'is_admin' => 1,
            'appointments' => 15,
            'customers' => 15,
            'services' => 15,
            'users' => 15,
            'system_settings' => 15,
            'user_settings' => 15,
            'webhooks' => 15,
            'blocked_periods' => 15,
        ],
        [
            'name' => 'Provider',
            'slug' => 'provider',
            'is_admin' => 0,
            'appointments' => 15,
            'customers' => 15,
            'services' => 0,
            'users' => 0,
            'system_settings' => 0,
            'user_settings' => 15,
            'webhooks' => 0,
            'blocked_periods' => 0,
        ],
        [
            'name' => 'Customer',
            'slug' => 'customer',
            'is_admin' => 0,
            'appointments' => 0,
            'customers' => 0,
            'services' => 0,
            'users' => 0,
            'system_settings' => 0,
            'user_settings' => 0,
            'webhooks' => 0,
            'blocked_periods' => 0,
        ],
        [
            'name' => 'Secretary',
            'slug' => 'secretary',
            'is_admin' => 0,
            'appointments' => 15,
            'customers' => 15,
            'services' => 0,
            'users' => 0,
            'system_settings' => 0,
            'user_settings' => 15,
            'webhooks' => 0,
            'blocked_periods' => 0,
        ],
    ];

    /**
     * Default settings created by the migrations, in the same order.
     */
    private const SETTINGS = [
        'company_working_plan' =>
            '{"monday":{"start":"09:00","end":"18:00","breaks":[{"start":"14:30","end":"15:00"}]},"tuesday":{"start":"09:00","end":"18:00","breaks":[{"start":"14:30","end":"15:00"}]},"wednesday":{"start":"09:00","end":"18:00","breaks":[{"start":"14:30","end":"15:00"}]},"thursday":{"start":"09:00","end":"18:00","breaks":[{"start":"14:30","end":"15:00"}]},"friday":{"start":"09:00","end":"18:00","breaks":[{"start":"14:30","end":"15:00"}]},"saturday":{"start":"09:00","end":"18:00","breaks":[{"start":"14:30","end":"15:00"}]},"sunday":{"start":"09:00","end":"18:00","breaks":[{"start":"14:30","end":"15:00"}]}}',
        'book_advance_timeout' => '30',
        'google_analytics_code' => '',
        'customer_notifications' => '1',
        'date_format' => 'DMY',
        'require_captcha' => '0',
        'time_format' => 'regular',
        'display_cookie_notice' => '0',
        'cookie_notice_content' => 'Cookie notice content.',
        'display_terms_and_conditions' => '0',
        'terms_and_conditions_content' => 'Terms and conditions content.',
        'display_privacy_policy' => '0',
        'privacy_policy_content' => 'Privacy policy content.',
        'first_weekday' => 'sunday',
        'api_token' => '',
        'display_any_provider' => '1',
        'display_first_name' => '1',
        'require_first_name' => '1',
        'display_last_name' => '1',
        'require_last_name' => '1',
        'display_email' => '1',
        'require_email' => '1',
        'display_phone_number' => '1',
        'require_phone_number' => '1',
        'display_address' => '1',
        'require_address' => '0',
        'display_city' => '1',
        'require_city' => '0',
        'display_zip_code' => '1',
        'require_zip_code' => '0',
        'display_notes' => '1',
        'require_notes' => '0',
        'matomo_analytics_url' => '',
        'display_delete_personal_information' => '0',
        'disable_booking' => '0',
        'disable_booking_message' =>
            '<p style="text-align: center;">Thanks for stopping by!</p><p style="text-align: center;">We are not accepting new appointments at the moment, please check back again later.</p>',
        'company_logo' => '',
        'company_color' => '#ffffff',
        'display_login_button' => '1',
        'theme' => 'default',
        'limit_customer_access' => '0',
        'future_booking_limit' => '90',
        'appointment_status_options' => '["Booked", "Confirmed", "Rescheduled", "Cancelled", "Draft"]',
        'display_custom_field_1' => '0',
        'require_custom_field_1' => '0',
        'label_custom_field_1' => '',
        'display_custom_field_2' => '0',
        'require_custom_field_2' => '0',
        'label_custom_field_2' => '',
        'display_custom_field_3' => '0',
        'require_custom_field_3' => '0',
        'label_custom_field_3' => '',
        'display_custom_field_4' => '0',
        'require_custom_field_4' => '0',
        'label_custom_field_4' => '',
        'display_custom_field_5' => '0',
        'require_custom_field_5' => '0',
        'label_custom_field_5' => '',
        'matomo_analytics_site_id' => '1',
        'default_language' => 'english',
        'default_timezone' => 'UTC',
        'ldap_is_active' => '0',
        'ldap_host' => '',
        'ldap_port' => '',
        'ldap_user_dn' => '',
        'ldap_password' => '',
        'ldap_base_dn' => '',
        'ldap_filter' =>
            '(&(objectClass=*)(|(cn={{KEYWORD}})(sn={{KEYWORD}})(mail={{KEYWORD}})(givenName={{KEYWORD}})(uid={{KEYWORD}})))',
        'ldap_field_mapping' =>
            "{\n    \"first_name\": \"givenname\",\n    \"last_name\": \"sn\",\n    \"email\": \"mail\",\n    \"phone_number\": \"telephonenumber\",\n    \"username\": \"cn\"\n}",
        'google_sync_feature' => '0',
        'google_client_id' => '',
        'google_client_secret' => '',
        'data_retention_days' => '0',
        'altcha_enabled' => '0',
        'altcha_hmac_key' => '',
        'altcha_max_number' => '100000',
        'altcha_expires' => '300',
    ];

    /**
     * @var EA_Controller|CI_Controller
     */
    protected EA_Controller|CI_Controller $CI;

    /**
     * Postgres_schema constructor.
     */
    public function __construct()
    {
        $this->CI = &get_instance();
    }

    /**
     * Create the baseline schema and its initial rows in a single transaction.
     *
     * @throws RuntimeException
     */
    public function create(): void
    {
        $db = $this->CI->db;

        $db->trans_start();

        foreach ($this->statements($db->dbprefix) as $statement) {
            $db->query($statement);
        }

        $db->insert_batch('roles', self::ROLES);

        $settings = [];

        foreach (self::SETTINGS as $name => $value) {
            $settings[] = ['name' => $name, 'value' => $value];
        }

        $db->insert_batch('settings', $settings);

        $db->trans_complete();

        if ($db->trans_status() === false) {
            throw new RuntimeException('Could not create the PostgreSQL database schema.');
        }
    }

    /**
     * Drop the baseline tables (and their data).
     */
    public function drop(): void
    {
        $db = $this->CI->db;

        $tables = array_map(fn(string $table) => $db->escape_identifiers($db->dbprefix($table)), self::TABLES);

        $db->query('DROP TABLE IF EXISTS ' . implode(', ', $tables) . ' CASCADE');
    }

    /**
     * Get the SQL statements that create the baseline schema, in dependency order.
     *
     * @param string $p Table prefix.
     *
     * @return string[]
     */
    public function statements(string $p): array
    {
        return [
            'CREATE EXTENSION IF NOT EXISTS citext',

            'CREATE EXTENSION IF NOT EXISTS unaccent',

            "CREATE TABLE {$p}roles (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                create_datetime TIMESTAMP(0) DEFAULT NULL,
                update_datetime TIMESTAMP(0) DEFAULT NULL,
                name VARCHAR(256) DEFAULT NULL,
                slug VARCHAR(256) DEFAULT NULL,
                is_admin SMALLINT DEFAULT NULL,
                appointments INTEGER DEFAULT NULL,
                customers INTEGER DEFAULT NULL,
                services INTEGER DEFAULT NULL,
                users INTEGER DEFAULT NULL,
                system_settings INTEGER DEFAULT NULL,
                user_settings INTEGER DEFAULT NULL,
                webhooks INTEGER DEFAULT NULL,
                blocked_periods INTEGER DEFAULT NULL
            )",

            "CREATE TABLE {$p}users (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                create_datetime TIMESTAMP(0) DEFAULT NULL,
                update_datetime TIMESTAMP(0) DEFAULT NULL,
                first_name VARCHAR(256) DEFAULT NULL,
                last_name VARCHAR(512) DEFAULT NULL,
                email CITEXT DEFAULT NULL,
                mobile_number VARCHAR(128) DEFAULT NULL,
                phone_number VARCHAR(128) DEFAULT NULL,
                address VARCHAR(256) DEFAULT NULL,
                city VARCHAR(256) DEFAULT NULL,
                state VARCHAR(128) DEFAULT NULL,
                zip_code VARCHAR(64) DEFAULT NULL,
                notes TEXT,
                timezone VARCHAR(256) DEFAULT 'UTC',
                language VARCHAR(256) DEFAULT 'english',
                custom_field_1 TEXT,
                custom_field_2 TEXT,
                custom_field_3 TEXT,
                custom_field_4 TEXT,
                custom_field_5 TEXT,
                is_private SMALLINT DEFAULT 0,
                ldap_dn TEXT,
                id_roles INTEGER DEFAULT NULL,
                CONSTRAINT users_roles FOREIGN KEY (id_roles) REFERENCES {$p}roles (id) ON DELETE CASCADE ON UPDATE CASCADE
            )",

            "CREATE INDEX {$p}users_id_roles ON {$p}users (id_roles)",

            "CREATE TABLE {$p}user_settings (
                id_users INTEGER NOT NULL PRIMARY KEY,
                username CITEXT DEFAULT NULL,
                password VARCHAR(512) DEFAULT NULL,
                password_reset_token VARCHAR(64) DEFAULT NULL,
                password_reset_expires TIMESTAMP(0) DEFAULT NULL,
                salt VARCHAR(512) DEFAULT NULL,
                working_plan TEXT,
                working_plan_exceptions TEXT,
                notifications SMALLINT DEFAULT NULL,
                google_sync SMALLINT DEFAULT NULL,
                google_token TEXT,
                google_calendar VARCHAR(128) DEFAULT NULL,
                caldav_sync SMALLINT DEFAULT 0,
                caldav_url VARCHAR(512) DEFAULT NULL,
                caldav_username VARCHAR(256) DEFAULT NULL,
                caldav_password VARCHAR(256) DEFAULT NULL,
                sync_past_days INTEGER DEFAULT 30,
                sync_future_days INTEGER DEFAULT 90,
                calendar_view VARCHAR(32) DEFAULT 'default',
                CONSTRAINT user_settings_users FOREIGN KEY (id_users) REFERENCES {$p}users (id) ON DELETE CASCADE ON UPDATE CASCADE
            )",

            "CREATE TABLE {$p}service_categories (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                create_datetime TIMESTAMP(0) DEFAULT NULL,
                update_datetime TIMESTAMP(0) DEFAULT NULL,
                name VARCHAR(256) DEFAULT NULL,
                description TEXT
            )",

            "CREATE TABLE {$p}services (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                create_datetime TIMESTAMP(0) DEFAULT NULL,
                update_datetime TIMESTAMP(0) DEFAULT NULL,
                name VARCHAR(256) DEFAULT NULL,
                duration INTEGER DEFAULT NULL,
                price NUMERIC(10, 2) DEFAULT NULL,
                currency VARCHAR(32) DEFAULT NULL,
                description TEXT,
                slot_interval INTEGER DEFAULT 15,
                color VARCHAR(256) DEFAULT '#7cbae8',
                location TEXT,
                attendants_number INTEGER DEFAULT 1,
                is_private SMALLINT DEFAULT 0,
                id_service_categories INTEGER DEFAULT NULL,
                CONSTRAINT services_service_categories FOREIGN KEY (id_service_categories) REFERENCES {$p}service_categories (id) ON DELETE SET NULL ON UPDATE CASCADE
            )",

            "CREATE INDEX {$p}services_id_service_categories ON {$p}services (id_service_categories)",

            "CREATE TABLE {$p}services_providers (
                id_users INTEGER NOT NULL,
                id_services INTEGER NOT NULL,
                PRIMARY KEY (id_users, id_services),
                CONSTRAINT services_providers_services FOREIGN KEY (id_services) REFERENCES {$p}services (id) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT services_providers_users_provider FOREIGN KEY (id_users) REFERENCES {$p}users (id) ON DELETE CASCADE ON UPDATE CASCADE
            )",

            "CREATE INDEX {$p}services_providers_id_services ON {$p}services_providers (id_services)",

            "CREATE TABLE {$p}secretaries_providers (
                id_users_secretary INTEGER NOT NULL,
                id_users_provider INTEGER NOT NULL,
                PRIMARY KEY (id_users_secretary, id_users_provider),
                CONSTRAINT secretaries_users_provider FOREIGN KEY (id_users_provider) REFERENCES {$p}users (id) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT secretaries_users_secretary FOREIGN KEY (id_users_secretary) REFERENCES {$p}users (id) ON DELETE CASCADE ON UPDATE CASCADE
            )",

            "CREATE INDEX {$p}secretaries_providers_id_users_provider ON {$p}secretaries_providers (id_users_provider)",

            "CREATE TABLE {$p}appointments (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                create_datetime TIMESTAMP(0) DEFAULT NULL,
                update_datetime TIMESTAMP(0) DEFAULT NULL,
                book_datetime TIMESTAMP(0) DEFAULT NULL,
                start_datetime TIMESTAMP(0) DEFAULT NULL,
                end_datetime TIMESTAMP(0) DEFAULT NULL,
                location TEXT,
                meeting_link TEXT,
                notes TEXT,
                hash TEXT,
                color VARCHAR(256) DEFAULT '#7cbae8',
                status VARCHAR(512) DEFAULT '',
                is_unavailability SMALLINT NOT NULL DEFAULT 0,
                id_users_provider INTEGER DEFAULT NULL,
                id_users_customer INTEGER DEFAULT NULL,
                id_services INTEGER DEFAULT NULL,
                id_google_calendar TEXT,
                id_caldav_calendar TEXT,
                CONSTRAINT appointments_services FOREIGN KEY (id_services) REFERENCES {$p}services (id) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT appointments_users_customer FOREIGN KEY (id_users_customer) REFERENCES {$p}users (id) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT appointments_users_provider FOREIGN KEY (id_users_provider) REFERENCES {$p}users (id) ON DELETE CASCADE ON UPDATE CASCADE
            )",

            "CREATE INDEX {$p}appointments_id_users_provider ON {$p}appointments (id_users_provider)",

            "CREATE INDEX {$p}appointments_id_users_customer ON {$p}appointments (id_users_customer)",

            "CREATE INDEX {$p}appointments_id_services ON {$p}appointments (id_services)",

            "CREATE TABLE {$p}blocked_periods (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                create_datetime TIMESTAMP(0) DEFAULT NULL,
                update_datetime TIMESTAMP(0) DEFAULT NULL,
                name VARCHAR(256) DEFAULT NULL,
                start_datetime TIMESTAMP(0) DEFAULT NULL,
                end_datetime TIMESTAMP(0) DEFAULT NULL,
                notes TEXT
            )",

            "CREATE TABLE {$p}consents (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                id_users INTEGER DEFAULT NULL,
                create_datetime TIMESTAMP(0) DEFAULT NULL,
                update_datetime TIMESTAMP(0) DEFAULT NULL,
                created TIMESTAMP(0) DEFAULT NULL,
                modified TIMESTAMP(0) DEFAULT NULL,
                first_name VARCHAR(256) DEFAULT NULL,
                last_name VARCHAR(256) DEFAULT NULL,
                email VARCHAR(512) DEFAULT NULL,
                ip VARCHAR(256) DEFAULT NULL,
                type VARCHAR(256) DEFAULT NULL,
                CONSTRAINT consents_users FOREIGN KEY (id_users) REFERENCES {$p}users (id) ON DELETE SET NULL
            )",

            "CREATE INDEX {$p}consents_id_users ON {$p}consents (id_users)",

            "CREATE TABLE {$p}settings (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                create_datetime TIMESTAMP(0) DEFAULT NULL,
                update_datetime TIMESTAMP(0) DEFAULT NULL,
                name VARCHAR(512) DEFAULT NULL,
                value TEXT
            )",

            "CREATE TABLE {$p}webhooks (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                create_datetime TIMESTAMP(0) DEFAULT NULL,
                update_datetime TIMESTAMP(0) DEFAULT NULL,
                name VARCHAR(256) DEFAULT NULL,
                url TEXT,
                actions TEXT,
                secret_header VARCHAR(256) DEFAULT 'X-Ea-Token',
                secret_token VARCHAR(512) DEFAULT NULL,
                is_ssl_verified SMALLINT NOT NULL DEFAULT 1,
                notes TEXT
            )",

            "CREATE TABLE {$p}working_plan_exceptions (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                start_time TIME(0) DEFAULT NULL,
                end_time TIME(0) DEFAULT NULL,
                breaks TEXT,
                id_users_provider INTEGER NOT NULL,
                create_datetime TIMESTAMP(0) DEFAULT NULL,
                update_datetime TIMESTAMP(0) DEFAULT NULL,
                CONSTRAINT working_plan_exceptions_users_provider FOREIGN KEY (id_users_provider) REFERENCES {$p}users (id) ON DELETE CASCADE ON UPDATE CASCADE
            )",

            "CREATE INDEX {$p}working_plan_exceptions_start_date ON {$p}working_plan_exceptions (start_date)",

            "CREATE INDEX {$p}working_plan_exceptions_end_date ON {$p}working_plan_exceptions (end_date)",

            "CREATE INDEX {$p}working_plan_exceptions_id_users_provider ON {$p}working_plan_exceptions (id_users_provider)",
        ];
    }
}
