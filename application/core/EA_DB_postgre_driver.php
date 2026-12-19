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
 * Easy!Appointments PostgreSQL driver.
 *
 * Keeps the behaviour that the application code relies on with MySQL:
 *
 * - Booleans are written as 1/0, because the flag columns are SMALLINT (a PostgreSQL BOOLEAN would be read back as
 *   "t"/"f", and "f" is truthy in PHP).
 * - LIKE searches ignore case and accents, as with the MySQL utf8mb4_unicode_ci collation ("jose" finds "José"), and
 *   also work on date and number columns: the column is cast to text and both sides go through unaccent() (an
 *   extension created by Postgres_schema) before an ILIKE comparison.
 *
 * It is loaded by EA_Loader::database() when the "postgre" driver is configured.
 *
 * @package Core
 */
class EA_DB_postgre_driver extends CI_DB_postgre_driver
{
    /**
     * Escape a value, writing booleans as 1/0 instead of TRUE/FALSE.
     *
     * @param mixed $str Value to escape.
     *
     * @return mixed
     */
    public function escape($str)
    {
        if (is_bool($str)) {
            return $str ? 1 : 0;
        }

        return parent::escape($str);
    }

    /**
     * Build a case-insensitive LIKE condition.
     *
     * Same as CI_DB_query_builder::_like(), except for the "unaccent(CAST(column AS TEXT)) ILIKE unaccent(pattern)"
     * comparison.
     *
     * @param mixed $field Field name or an associative array of field => match pairs.
     * @param string $match Value to match.
     * @param string $type AND or OR.
     * @param string $side Wildcard position (none, before, after or both).
     * @param string $not Empty or "NOT".
     * @param bool|null $escape Whether to escape the field name and the value.
     *
     * @return $this
     */
    protected function _like($field, $match = '', $type = 'AND ', $side = 'both', $not = '', $escape = null)
    {
        if (!is_array($field)) {
            $field = [$field => $match];
        }

        is_bool($escape) or ($escape = $this->_protect_identifiers);

        $side = strtolower($side);

        foreach ($field as $k => $v) {
            $prefix =
                count($this->qb_where) === 0 && count($this->qb_cache_where) === 0
                    ? $this->_group_get_type('')
                    : $this->_group_get_type($type);

            if ($escape === true) {
                $k = $this->protect_identifiers($k);
                $v = $this->escape_like_str($v);
            }

            $pattern = match ($side) {
                'none' => "'{$v}'",
                'before' => "'%{$v}'",
                'after' => "'{$v}%'",
                default => "'%{$v}%'",
            };

            $escape_clause =
                $escape === true && $this->_like_escape_str !== ''
                    ? sprintf($this->_like_escape_str, $this->_like_escape_chr)
                    : '';

            // The condition is complete, so it is stored unescaped to keep _compile_wh() from touching it again.
            $qb_where = [
                'condition' => "{$prefix} unaccent(CAST({$k} AS TEXT)) {$not} ILIKE unaccent({$pattern}){$escape_clause}",
                'value' => null,
                'escape' => false,
            ];

            $this->qb_where[] = $qb_where;

            if ($this->qb_caching === true) {
                $this->qb_cache_where[] = $qb_where;
                $this->qb_cache_exists[] = 'where';
            }
        }

        return $this;
    }
}
