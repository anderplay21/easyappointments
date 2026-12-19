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
 * Easy!Appointments loader.
 *
 * @property EA_Benchmark $benchmark
 * @property EA_Cache $cache
 * @property EA_Calendar $calendar
 * @property EA_Config $config
 * @property EA_DB_forge $dbforge
 * @property EA_DB_query_builder $db
 * @property EA_DB_utility $dbutil
 * @property EA_Email $email
 * @property EA_Encrypt $encrypt
 * @property EA_Encryption $encryption
 * @property EA_Exceptions $exceptions
 * @property EA_Hooks $hooks
 * @property EA_Input $input
 * @property EA_Lang $lang
 * @property EA_Loader $load
 * @property EA_Log $log
 * @property EA_Migration $migration
 * @property EA_Output $output
 * @property EA_Profiler $profiler
 * @property EA_Router $router
 * @property EA_Security $security
 * @property EA_Session $session
 * @property EA_Upload $upload
 * @property EA_URI $uri
 */
class EA_Loader extends CI_Loader
{
    /**
     * Override the original view loader method so that layouts are also supported.
     *
     * @param string $view View filename.
     * @param array $vars An associative array of data to be extracted for use in the view.
     * @param bool $return Whether to return the view output or leave it to the Output class.
     *
     * @return object|string
     */
    public function view($view, $vars = [], $return = false)
    {
        $layout = config('layout');

        $is_layout_page = empty($layout); // This is a layout page if "layout" was undefined before the page got rendered.

        $result = $this->_ci_load([
            '_ci_view' => $view,
            '_ci_vars' => $this->_ci_prepare_view_vars($vars),
            '_ci_return' => $return,
        ]);

        $layout = config('layout');

        if ($layout && $is_layout_page) {
            $result = $this->_ci_load([
                '_ci_view' => $layout['filename'],
                '_ci_vars' => $this->_ci_prepare_view_vars($vars),
                '_ci_return' => $return,
            ]);
        }

        return $result;
    }

    /**
     * Override the original database loader method so that the PostgreSQL driver uses EA_DB_postgre_driver.
     *
     * CodeIgniter always instantiates its own driver class, so for "postgre" this method does the work of DB() with
     * the Easy!Appointments subclass instead. Every other driver goes through the original loader unchanged.
     *
     * @param mixed $params Database group name, DSN string or configuration array.
     * @param bool $return Whether to return the database object instead of assigning it to $this->db.
     * @param bool|null $query_builder Whether to load the query builder.
     *
     * @return object|bool
     */
    public function database($params = '', $return = false, $query_builder = null)
    {
        $db_params = $this->resolve_database_params($params);

        if (($db_params['dbdriver'] ?? null) !== 'postgre') {
            return parent::database($params, $return, $query_builder);
        }

        $CI = &get_instance();

        // Do we even need to load the database class?
        if (
            $return === false &&
            $query_builder === null &&
            isset($CI->db) &&
            is_object($CI->db) &&
            !empty($CI->db->conn_id)
        ) {
            return false;
        }

        $db = $this->load_postgres_driver($db_params, $query_builder !== false);

        if ($return === true) {
            return $db;
        }

        $CI->db = '';

        $CI->db = $db;

        return $this;
    }

    /**
     * Get the connection settings that DB() would use, or NULL for a DSN string (handled by CodeIgniter).
     *
     * @param mixed $params Database group name, DSN string or configuration array.
     *
     * @return array|null
     */
    private function resolve_database_params($params): ?array
    {
        if (is_array($params)) {
            return $params;
        }

        if (!is_string($params) || str_contains($params, '://')) {
            return null;
        }

        $file_path = APPPATH . 'config/' . ENVIRONMENT . '/database.php';

        if (!file_exists($file_path)) {
            $file_path = APPPATH . 'config/database.php';
        }

        if (!file_exists($file_path)) {
            return null;
        }

        include $file_path;

        $group = $params !== '' ? $params : $active_group ?? 'default';

        return $db[$group] ?? null;
    }

    /**
     * Load the CodeIgniter database classes and connect with the Easy!Appointments PostgreSQL driver.
     *
     * @param array $params Connection settings.
     * @param bool $query_builder Whether to load the query builder.
     *
     * @return EA_DB_postgre_driver
     */
    private function load_postgres_driver(array $params, bool $query_builder): EA_DB_postgre_driver
    {
        require_once BASEPATH . 'database/DB_driver.php';

        if ($query_builder) {
            require_once BASEPATH . 'database/DB_query_builder.php';

            if (!class_exists('CI_DB', false)) {
                class_alias('CI_DB_query_builder', 'CI_DB');
            }
        } elseif (!class_exists('CI_DB', false)) {
            class_alias('CI_DB_driver', 'CI_DB');
        }

        require_once BASEPATH . 'database/drivers/postgre/postgre_driver.php';
        require_once BASEPATH . 'database/DB_result.php';
        require_once BASEPATH . 'database/drivers/postgre/postgre_result.php';
        require_once APPPATH . 'core/EA_DB_postgre_driver.php';

        $db = new EA_DB_postgre_driver($params);

        $db->initialize();

        return $db;
    }
}
