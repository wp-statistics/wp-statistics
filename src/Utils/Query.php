<?php

namespace WP_Statistics\Utils;

use WP_Statistics\Components\DateRange;
use WP_Statistics\Traits\TransientCacheTrait;
use WP_STATISTICS\DB;
use InvalidArgumentException;
use WP_Statistics\Components\DateTime;

/**
 * Fluent SQL query builder for the WP Statistics tables.
 *
 * Build a query with select(), update(), delete(), insert() or union(), chain the
 * conditions, then run it with getAll(), getRow(), getVar(), getCol() or execute().
 * Values are bound with $wpdb->prepare() before the query runs.
 */
class Query
{
    use TransientCacheTrait;

    private $queries = [];
    private $operation;
    private $table;
    private $fields = '*';
    private $subQuery;
    private $orderClause;
    private $groupByClause;
    private $limitClause;
    private $havingClause;
    private $whereRelation = 'AND';
    private $setClauses = [];
    private $joinClauses = [];
    private $whereClauses = [];
    private $rawWhereClause = [];
    private $valuesToPrepare = [];
    private $allowCaching = false;
    private $decorator;

    /** @var wpdb $db */
    protected $db;

    /**
     * Creates a query builder bound to the global WordPress database object.
     *
     * @return void
     */
    public function __construct()
    {
        global $wpdb;
        $this->db = $wpdb;
    }

    /**
     * Starts a SELECT query.
     *
     * @param string|array $fields Columns to select, as a comma separated string or an array. Default '*'.
     * @return self New query builder instance.
     */
    public static function select($fields = '*')
    {
        $instance            = new self();
        $instance->operation = 'select';

        if (is_array($fields)) {
            $fields = implode(', ', $fields);
        }

        $instance->fields = $fields;

        return $instance;
    }

    /**
     * Starts an UPDATE query.
     *
     * @param string $table Table name, with or without the WP Statistics or database prefix.
     * @return self New query builder instance.
     */
    public static function update($table)
    {
        $instance            = new self();
        $instance->operation = 'update';
        $instance->table     = $instance->getTable($table);

        return $instance;
    }

    /**
     * Starts a DELETE query.
     *
     * @param string $table Table name, with or without the WP Statistics or database prefix.
     * @return self New query builder instance.
     */
    public static function delete($table)
    {
        $instance            = new self();
        $instance->operation = 'delete';
        $instance->table     = $instance->getTable($table);

        return $instance;
    }

    /**
     * Starts an INSERT query.
     *
     * @param string $table Table name, with or without the WP Statistics or database prefix.
     * @return self New query builder instance.
     */
    public static function insert($table)
    {
        $instance            = new self();
        $instance->operation = 'insert';
        $instance->table     = $instance->getTable($table);

        return $instance;
    }

    /**
     * Starts a UNION query that combines several SELECT queries.
     *
     * @param array $queries SQL strings of the SELECT queries to combine.
     * @return self New query builder instance.
     */
    public static function union($queries)
    {
        $instance            = new self();
        $instance->operation = 'union';
        $instance->queries   = $queries;

        return $instance;
    }

    /**
     * Sets the column values of an UPDATE or INSERT query.
     *
     * Strings are bound as %s and numbers or booleans as %d. For UPDATE queries, null values
     * are written as NULL. For INSERT queries, empty values are skipped.
     *
     * @param array $values Column names mapped to their new values.
     * @return $this
     */
    public function set($values)
    {
        if (empty($values)) return $this;

        if ($this->operation === 'update') {
            foreach ($values as $field => $value) {
                $column = '`' . str_replace('`', '``', $field) . '`';

                if (is_string($value)) {
                    $this->setClauses[]      = "$column = %s";
                    $this->valuesToPrepare[] = $value;
                } else if (is_numeric($value) || is_bool($value)) {
                    $this->setClauses[]      = "$column = %d";
                    $this->valuesToPrepare[] = $value;
                } else if (is_null($value)) {
                    $this->setClauses[] = "$column = NULL";
                }
            }
        }

        if ($this->operation === 'insert') {
            $identifiers    = [];
            $placeholders   = [];

            $values = array_filter($values);

            foreach ($values as $field => $value) {
                $identifiers[]  = '%i';

                if (is_string($value)) {
                    $placeholders[] = '%s';
                } else if (is_numeric($value) || is_bool($value)) {
                    $placeholders[] = '%d';
                }
            }

            $this->valuesToPrepare = array_merge(array_keys($values), array_values($values));

            $this->setClauses['identifiers'] = $identifiers;
            $this->setClauses['values']      = $placeholders;
        }

        return $this;
    }


    /**
     * Resolves a table name to its full database name.
     *
     * Checks the WP Statistics tables first, then the global WordPress tables, and finally
     * falls back to the current site prefix.
     *
     * @param string $table Table name.
     * @return string Full table name.
     */
    private function getTable($table)
    {
        if (DB::table($table)) {
            $table = DB::table($table);
        } else {
            $globalTables = $this->db->tables('global');
            if (in_array($table, array_keys($globalTables))) {
                $table = $globalTables[$table];
            } else {
                $table = "{$this->db->prefix}{$table}";
            }
        }

        return $table;
    }

    /**
     * Sets the table for the query.
     *
     * @param string $table The name of the table.
     */
    public function from($table)
    {
        $this->table = $this->getTable($table);
        return $this;
    }

    /**
     * Sets the sub-query for the query.
     * Useful for times we want to get fields from a certain sub-query, not table.
     *
     * @param string $subQuery The subquery to be used in the query.
     * @param string $alias The alias to be assigned to the subquery. Defaults to 'sub_query'.
     */
    public function fromQuery($subQuery, $alias = 'sub_query')
    {
        $this->subQuery = "($subQuery) AS {$alias}";
        return $this;
    }

    /**
     * Filters the records based on the given date range for a specific field.
     *
     * @param string $field The name of the field to filter by.
     * @param mixed $date The date range to filter by. Either an array of date range, or string date.
     *
     * @example [2024-01-01, 2024-01-31]
     * @example 'today', 'yesterday', 'year', etc...
     * @see TimeZone::getDateFilters() for a list of all supported string dates
     */
    public function whereDate($field, $date)
    {
        if (empty($date)) return $this;

        $from = '';
        $to   = '';

        if (is_array($date)) {
            $from = isset($date['from']) ? $date['from'] : '';
            $to   = isset($date['to']) ? $date['to'] : '';
        }

        if (is_string($date)) {
            $date = DateRange::get($date);
            $from = isset($date['from']) ? $date['from'] : '';
            $to   = isset($date['to']) ? $date['to'] : '';
        }

        if (!empty($from) && !empty($to)) {
            if (strlen($from) === 10) $from .= ' 00:00:00';
            if (strlen($to) === 10) $to .= ' 23:59:59';

            $condition                  = "$field BETWEEN %s AND %s";
            $this->whereClauses[]       = $condition;
            $this->valuesToPrepare[]    = $from;
            $this->valuesToPrepare[]    = $to;
        }

        // Determine whether caching should be allowed based on the date range
        $this->canUseCacheForDateRange($to);

        return $this;
    }

    /**
     * Adds a raw WHERE condition.
     *
     * When values are passed, the condition is run through $wpdb->prepare(), so it should
     * contain the matching placeholders (%s, %d, %i).
     *
     * @param string $condition SQL condition.
     * @param array $values Optional. Values for the placeholders in the condition.
     * @return $this
     */
    public function whereRaw($condition, $values = [])
    {

        if (!empty($values)) {
            $this->rawWhereClause[] = $this->prepareQuery($condition, $values);
        } else {
            $this->rawWhereClause[] = $condition;
        }

        return $this;
    }

    /**
     * Filters the records based on the given condition.
     *
     * @param string $field The name of the field to filter by.
     * @param string $operator The operator to use for the condition. Supported operators are: '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'IN', 'NOT IN', 'BETWEEN'.
     * @param mixed $value The value to compare against. For operators 'IN' and 'NOT IN', an array of values can be provided. For operator 'BETWEEN', an array of two values representing the range can be provided.
     */
    public function where($field, $operator, $value)
    {
        if (is_array($value)) {
            $value = array_filter(array_values($value));
        }

        // If the value is empty, we don't need to add it to the query (except for numbers)
        if (!is_numeric($value) && empty($value)) return $this;

        $condition = $this->generateCondition($field, $operator, $value);

        if (!empty($condition)) {
            $this->whereClauses[]  = $condition['condition'];
            $this->valuesToPrepare = array_merge($this->valuesToPrepare, $condition['values']);
        }

        return $this;
    }

    /**
     * Filters records by a value inside a JSON column.
     *
     * Empty values are ignored, except for numbers.
     *
     * @param string $field JSON column name.
     * @param string $key Key to read from the JSON document.
     * @param string $operator Comparison operator. See where() for the supported operators.
     * @param mixed $value Value to compare against.
     * @return $this
     */
    public function whereJson($field, $key, $operator, $value)
    {
        if (is_array($value)) {
            $value = array_filter(array_values($value));
        }

        // If the value is empty, we don't need to add it to the query (except for numbers)
        if (!is_numeric($value) && empty($value)) return $this;

        $field = "JSON_UNQUOTE(JSON_EXTRACT($field, '$.{$key}'))";

        $condition = $this->generateCondition($field, $operator, $value);

        if (!empty($condition)) {
            $this->whereClauses[]  = $condition['condition'];
            $this->valuesToPrepare = array_merge($this->valuesToPrepare, $condition['values']);
        }

        return $this;
    }

    /**
     * Requires the given fields to be neither NULL nor an empty string.
     *
     * @param string|array $fields Field name, comma separated field names, or an array of field names.
     * @return $this
     */
    public function whereNotNull($fields)
    {
        if (empty($fields)) return $this;

        if (is_string($fields)) {
            $fields = explode(',', $fields);
        }

        if (is_array($fields)) {
            foreach ($fields as $field) {
                $this->whereClauses[] = "{$field} IS NOT NULL AND {$field} != ''";
            }
        }

        return $this;
    }

    /**
     * Requires the given fields to be NULL or an empty string.
     *
     * @param string|array $fields Field name, comma separated field names, or an array of field names.
     * @return $this
     */
    public function whereNull($fields)
    {
        if (empty($fields)) return $this;

        if (is_string($fields)) {
            $fields = explode(',', $fields);
        }

        if (is_array($fields)) {
            foreach ($fields as $field) {
                $this->whereClauses[] = "({$field} IS NULL OR {$field} = '')";
            }
        }

        return $this;
    }


    /**
     * Sets how the WHERE conditions are combined.
     *
     * @param string $relation Either 'AND' or 'OR'. Other values are ignored.
     * @return $this
     */
    public function whereRelation($relation)
    {
        if (in_array($relation, ['AND', 'OR'])) {
            $this->whereRelation = $relation;
        }

        return $this;
    }

    /**
     * Builds a prepared SQL condition for one field.
     *
     * @param string $field Field name.
     * @param string $operator Supported operators: =, !=, >, >=, <, <=, LIKE, NOT LIKE, IN, NOT IN, BETWEEN.
     * @param mixed $value Value, array of values (IN, NOT IN) or two values (BETWEEN).
     * @return array|null Array with the 'condition' string and its 'values', or null when no condition applies.
     * @throws InvalidArgumentException If the operator is not supported.
     */
    protected function generateCondition($field, $operator, $value)
    {
        $condition = '';
        $values    = [];

        switch ($operator) {
            case '=':
            case '!=':
            case '>':
            case '>=':
            case '<':
            case '<=':
            case 'LIKE':
            case 'NOT LIKE':
                // For LIKE and NOT LIKE, remove the '%' from the value
                $rawValue = str_replace('%', '', $value);

                if (is_numeric($rawValue) || !empty($rawValue)) {
                    $condition = "$field $operator %s";
                    $values[]  = $value;
                }
                break;

            case 'IN':
            case 'NOT IN':
                if (is_string($value)) {
                    // Trim each item, so 'post, page' matches like 'post,page'.
                    $value = array_map('trim', explode(',', $value));
                }

                if (!empty($value) && is_array($value) && count($value) == 1) {
                    $operator = ($operator == 'IN') ? '=' : '!=';
                    return $this->generateCondition($field, $operator, reset($value));
                }

                if (!empty($value) && is_array($value)) {
                    $placeholders = implode(', ', array_fill(0, count($value), '%s'));
                    $condition    = "$field $operator ($placeholders)";
                    $values       = $value;
                }
                break;

            case 'BETWEEN':
                if (is_array($value) && count($value) === 2) {
                    $condition = "$field BETWEEN %s AND %s";
                    $values    = $value;
                }
                break;

            default:
                /* translators: %s: string value */
                throw new InvalidArgumentException(sprintf(esc_html__('Unsupported operator: %s', 'wp-statistics'), esc_html($operator)));
        }

        if (empty($condition)) return;

        return [
            'condition' => $condition,
            'values'    => $values
        ];
    }

    /**
     * Runs the query and returns a single value.
     *
     * Uses the transient cache when caching is allowed for this query.
     *
     * @return string|null The first column of the first row, or null if there is no result.
     */
    public function getVar()
    {
        $query = $this->buildQuery();
        $query = $this->prepareQuery($query, $this->valuesToPrepare);

        if ($this->allowCaching) {
            $cachedResult = $this->getCachedResult($query);
            if ($cachedResult !== false) {
                return $cachedResult;
            }
        }

        $result = $this->db->get_var($query);

        if ($this->allowCaching) {
            $this->setCachedResult($query, $result, WEEK_IN_SECONDS);
        }

        return $result;
    }

    /**
     * Retrieves all results from the database based on the built query.
     *
     * Results are decorated when a decorator is set with decorate().
     *
     * @return array Results from the database query.
     */
    public function getAll()
    {
        $query = $this->buildQuery();
        $query = $this->prepareQuery($query, $this->valuesToPrepare);

        if ($this->allowCaching) {
            $cachedResult = $this->getCachedResult($query);
            if ($cachedResult !== false) {
                return $this->maybeDecorate($cachedResult);
            }
        }

        $result = $this->db->get_results($query);

        if ($this->allowCaching) {
            $this->setCachedResult($query, $result, WEEK_IN_SECONDS);
        }

        return $this->maybeDecorate($result);
    }

    /**
     * Sets a decorator class that wraps each result of getAll() and getRow().
     *
     * @param string $decorator Fully qualified class name. It receives the result row in its constructor.
     * @return $this
     */
    public function decorate($decorator)
    {
        $this->decorator = $decorator;
        return $this;
    }

    /**
     * Decorates the result if a decorator is set and the decorator class exists.
     *
     * @param mixed $result The result to decorate. Can be an object or array of objects.
     * @return mixed The decorated result or the original result if no decorator is set or the class does not exist.
     */
    private function maybeDecorate($result)
    {
        // Check if a decorator is set and if the decorator class exists
        if (empty($this->decorator) || !class_exists($this->decorator)) {
            // If no decorator is set or the class doesn't exist, return the original result
            return $result;
        }

        if (is_null($result)) {
            return null;
        }

        $decoratedResult = [];

        // If result is an array, decorate each item individually
        if (is_array($result)) {
            foreach ($result as $item) {
                $decoratedResult[] = new $this->decorator($item);
            }
        }

        // If result is an object, decorate the object itself
        if (is_object($result)) {
            $decoratedResult = new $this->decorator($result);
        }

        // Return the decorated result
        return $decoratedResult;
    }

    /**
     * Runs the query and returns the values of one column.
     *
     * Uses the transient cache when caching is allowed for this query.
     *
     * @return array Values of the first column.
     */
    public function getCol()
    {
        $query = $this->buildQuery();
        $query = $this->prepareQuery($query, $this->valuesToPrepare);

        if ($this->allowCaching) {
            $cachedResult = $this->getCachedResult($query);
            if ($cachedResult !== false) {
                return $cachedResult;
            }
        }

        $result = $this->db->get_col($query);

        if ($this->allowCaching) {
            $this->setCachedResult($query, $result, WEEK_IN_SECONDS);
        }

        return $result;
    }

    /**
     * Runs the query and returns the first row.
     *
     * Uses the transient cache when caching is allowed for this query. The row is decorated
     * when a decorator is set.
     *
     * @return object|null The first row, or null if there is no result.
     */
    public function getRow()
    {
        $query = $this->buildQuery();
        $query = $this->prepareQuery($query, $this->valuesToPrepare);

        if ($this->allowCaching) {
            $cachedResult = $this->getCachedResult($query);
            if ($cachedResult !== false) {
                return $this->maybeDecorate($cachedResult);
            }
        }

        $result = $this->db->get_row($query);

        if ($this->allowCaching) {
            $this->setCachedResult($query, $result, WEEK_IN_SECONDS);
        }

        return $this->maybeDecorate($result);
    }

    /**
     * Runs a write query, such as INSERT, UPDATE or DELETE.
     *
     * @return int|bool Number of affected rows, or false on error.
     */
    public function execute()
    {
        $query  = $this->buildQuery();
        $query  = $this->prepareQuery($query, $this->valuesToPrepare);
        $result = $this->db->query($query);

        return $result;
    }


    /**
     * Joins the current table with another table based on a given condition.
     *
     * @param string $table The name of the table to join with.
     * @param array|string $on Table keys to join. Acceptable formats: `['table1.primary_key', 'table2.foreign_key']` OR `'table1.primary_key = table2.foreign_key'`.
     * @param array[] $conditions Array of extra join conditions to append. [['field', 'operator', 'value'], ...]
     * @param string $joinType The type of join to perform. Defaults to 'INNER'.
     *
     * @throws InvalidArgumentException If the join clause is invalid.
     */
    public function join($table, $on, $conditions = [], $joinType = 'INNER')
    {
        $joinTable = $this->getTable($table);

        if ((is_array($on) && count($on) == 2) || is_string($on)) {
            $joinClause = "{$joinType} JOIN {$joinTable} AS $table ON ";
            $joinClause .= is_array($on) ? "{$on[0]} = {$on[1]}" : "{$on}";

            if (!empty($conditions)) {
                foreach ($conditions as $condition) {
                    $field    = $condition[0];
                    $operator = $condition[1];
                    $value    = $condition[2];

                    $condition = $this->generateCondition($field, $operator, $value);

                    if (!empty($condition)) {
                        $condition  = $this->prepareQuery($condition['condition'], $condition['values']);
                        $joinClause .= " AND {$condition}";
                    }
                }
            }

            $this->joinClauses[$joinTable] = $joinClause;
        } else {
            throw new InvalidArgumentException(esc_html__('Invalid join clause', 'wp-statistics'));
        }

        return $this;
    }

    /**
     * Joins the current query with a subquery based on a given condition.
     *
     * @param string $subQuery The subquery to join with.
     * @param array $on Array of table keys to join. The array should contain two elements: the first element is the primary key of the current table, and the second element is the foreign key of the subquery table.
     * @param string $alias The alias to be assigned to the subquery.
     * @param string $joinType The type of join to perform. Defaults to 'INNER'.
     *
     * @throws InvalidArgumentException If the join clause is invalid.
     */
    public function joinQuery($subQuery, $on, $alias, $joinType = 'INNER')
    {
        if (is_array($on) && count($on) == 2) {
            $joinClause          = "{$joinType} JOIN ({$subQuery}) AS {$alias} ON {$on[0]} = {$on[1]}";
            $this->joinClauses[] = $joinClause;
        } else {
            throw new InvalidArgumentException(esc_html__('Invalid join clause', 'wp-statistics'));
        }

        return $this;
    }

    /**
     * Adds an ORDER BY clause.
     *
     * @param string|array $fields Field name, or an array of field names.
     * @param string $order Sort direction, 'ASC' or 'DESC'. Any other value falls back to 'DESC'.
     * @return $this
     */
    public function orderBy($fields, $order = 'DESC')
    {
        // Validate $order
        if (!in_array(strtoupper($order), ['ASC', 'DESC'])) {
            $order = 'DESC';
        }

        if (!empty($fields)) {
            if (is_string($fields)) {
                $fields = explode(',', $fields);
                $fields = array_map('trim', $fields);
            }

            if (is_array($fields)) {
                $orderParts = [];

                foreach ($fields as $field) {
                    if (preg_match('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)?$/', $field)) {
                        if (strpos($field, '.') !== false) {
                            list($table, $column) = explode('.', $field);

                            $orderParts[] = "`" . esc_sql($table) . "`.`" . esc_sql($column) . "` $order";
                        } else {
                            $orderParts[] = "`" . esc_sql($field) . "` $order";
                        }
                    } else {
                        continue;
                    }
                }
            }

            if (!empty($orderParts)) {
                $this->orderClause = 'ORDER BY ' . implode(', ', $orderParts);
            }
        }

        return $this;
    }

    /**
     * Limits the results to one page.
     *
     * Nothing is added unless both values are positive integers.
     *
     * @param int $page Page number, starting at 1. Default 1.
     * @param int $perPage Number of rows per page. Default 10.
     * @return $this
     */
    public function perPage($page = 1, $perPage = 10)
    {
        $page    = intval($page);
        $perPage = intval($perPage);

        if ($page > 0 && $perPage > 0) {
            $offset            = ($page - 1) * $perPage;
            $this->limitClause = "LIMIT {$perPage} OFFSET {$offset}";
        }

        return $this;
    }

    /**
     * Adds a GROUP BY clause.
     *
     * @param string|array $fields Field name, or an array of field names.
     * @return $this
     */
    public function groupBy($fields)
    {
        if (is_array($fields)) {
            $fields = implode(', ', $fields);
        }

        if (!empty($fields)) {
            $this->groupByClause = "GROUP BY {$fields}";
        }

        return $this;
    }

    /**
     * Adds a HAVING clause.
     *
     * @param string $expression SQL expression. It is not escaped, so it must not contain user input.
     * @return $this
     */
    public function having($expression)
    {
        if (!empty($expression)) {
            $this->havingClause = "HAVING {$expression}";
        }

        return $this;
    }

    /**
     * Builds the SQL string for the current operation, with placeholders still in place.
     *
     * @return string SQL query.
     */
    protected function buildQuery()
    {
        $queryMethod = "{$this->operation}Query";

        if (method_exists($this, $queryMethod)) {
            $query = $this->$queryMethod();
        } else {
            /* translators: %s: string value */
            throw new InvalidArgumentException(sprintf(esc_html__('%s method is not defined.', 'wp-statistics'), $queryMethod)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal exception, message is not rendered to HTML
        }

        return $query;
    }

    /**
     * Returns the final SQL string, with all values prepared, without running it.
     *
     * @return string Prepared SQL query.
     */
    public function getQuery()
    {
        $query         = $this->buildQuery();
        $preparedQuery = $this->prepareQuery($query, $this->valuesToPrepare);

        return $preparedQuery;
    }

    /**
     * Prepares a query with $wpdb->prepare() when it contains placeholders.
     *
     * @param string $query SQL query.
     * @param array $args Values for the placeholders.
     * @return string Prepared SQL query.
     */
    protected function prepareQuery($query, $args = [])
    {
        // Only if there's a placeholder, prepare the query
        if (preg_match('/%[i|s|f|d]/', $query)) {
            $query = $this->db->prepare($query, $args);
        }

        return $query;
    }

    /**
     * Builds the SELECT statement, including joins, WHERE, GROUP BY, HAVING, ORDER BY and LIMIT.
     *
     * @return string SQL query.
     */
    protected function selectQuery()
    {
        $query = "SELECT $this->fields FROM ";

        // Append table
        if (!empty($this->table)) {
            $query .= ' ' . $this->table;
            $query .= ' AS ' . $this->removeTablePrefix($this->table);
        }

        // Append sub query
        if (!empty($this->subQuery)) {
            $query .= ' ' . $this->subQuery;
        }

        // Append JOIN clauses
        $joinClauses = array_filter($this->joinClauses);
        if (!empty($joinClauses)) {
            $query .= ' ' . implode(' ', $joinClauses);
        }

        // Append WHERE clauses
        $whereClauses = array_filter($this->whereClauses);
        if (!empty($whereClauses)) {
            $query .= ' WHERE ' . implode(" $this->whereRelation ", $whereClauses);
        }

        if (!empty($this->rawWhereClause)) {
            $query .= empty($this->whereClauses) ? ' WHERE ' : ' ';
            $query .= implode(' ', $this->rawWhereClause);
        }

        // Append GROUP BY clauses
        if (!empty($this->groupByClause)) {
            $query .= ' ' . $this->groupByClause;
        }

        // Append HAVING clauses
        if (!empty($this->havingClause)) {
            $query .= ' ' . $this->havingClause;
        }

        // Append ORDER clauses
        if (!empty($this->orderClause)) {
            $query .= ' ' . $this->orderClause;
        }

        // Append LIMIT clauses
        if (!empty($this->limitClause)) {
            $query .= ' ' . $this->limitClause;
        }

        return $query;
    }

    /**
     * Builds the UPDATE statement, including SET and WHERE.
     *
     * @return string SQL query.
     */
    protected function updateQuery()
    {
        $query = "UPDATE $this->table";

        if (!empty($this->setClauses)) {
            $query .= ' SET ' . implode(', ', $this->setClauses);
        }

        // Append WHERE clauses
        $whereClauses = array_filter($this->whereClauses);
        if (!empty($whereClauses)) {
            $query .= ' WHERE ' . implode(" $this->whereRelation ", $whereClauses);
        }

        if (!empty($this->rawWhereClause)) {
            $query .= empty($this->whereClauses) ? ' WHERE ' : ' ';
            $query .= implode(' ', $this->rawWhereClause);
        }

        return $query;
    }

    /**
     * Builds the DELETE statement, including WHERE.
     *
     * @return string SQL query.
     */
    protected function deleteQuery()
    {
        $query = "DELETE FROM $this->table";

        // Append WHERE clauses
        $whereClauses = array_filter($this->whereClauses);
        if (!empty($whereClauses)) {
            $query .= ' WHERE ' . implode(" $this->whereRelation ", $whereClauses);
        }

        if (!empty($this->rawWhereClause)) {
            $query .= empty($this->whereClauses) ? ' WHERE ' : ' ';
            $query .= implode(' ', $this->rawWhereClause);
        }

        return $query;
    }

    /**
     * Builds the INSERT statement with identifier and value placeholders.
     *
     * @return string SQL query.
     */
    protected function insertQuery()
    {
        $query = "INSERT INTO $this->table";

        if (!empty($this->setClauses)) {
            $query .= ' (' . implode(', ', $this->setClauses['identifiers']) . ') ';
            $query .= ' VALUES (' . implode( ', ', $this->setClauses['values'] ) . ') ';
        }

        return $query;
    }

    /**
     * Builds the UNION statement from the queries given to union().
     *
     * @return string SQL query.
     */
    protected function unionQuery()
    {
        // Join the parts as "SELECT ... UNION SELECT ...", without parentheses.
        // SQLite (e.g. WordPress Playground) rejects "(SELECT ...) UNION (SELECT ...)".
        // A part with its own ORDER BY or LIMIT is wrapped as a derived table, since
        // neither engine accepts those on a bare part of a compound query.
        // Built into a local array so building the query twice gives the same SQL.
        $parts = [];
        $index = 0;
        foreach (array_values($this->queries) as $part) {
            if ($part instanceof self) {
                // Query part: wrap only when orderBy() or perPage() was called on it
                $wrap = $part->hasOrderOrLimit();
                $part = trim($part->getQuery());
            } else {
                $part = trim((string)$part);
                $wrap = self::sqlHasOwnOrderOrLimit($part);
            }

            if ($wrap) {
                $part = "SELECT * FROM ($part) AS union_part_$index";
            }

            $parts[] = $part;
            $index++;
        }

        $query = implode(' UNION ', $parts);

        // Append ORDER clauses
        if (!empty($this->orderClause)) {
            $query .= ' ' . $this->orderClause;
        }

        // Append LIMIT clauses
        if (!empty($this->limitClause)) {
            $query .= ' ' . $this->limitClause;
        }

        return $query;
    }

    /**
     * Whether orderBy() or perPage() set an ORDER BY or LIMIT on this query.
     *
     * @return bool
     */
    public function hasOrderOrLimit()
    {
        return !empty($this->orderClause) || !empty($this->limitClause);
    }

    /**
     * Whether a SQL string has its own ORDER BY or LIMIT at the top level.
     * Text inside parentheses (sub queries, functions) and quoted strings is ignored,
     * so "ORDER BY" in a sub query or a literal does not count.
     *
     * @param string $sql
     * @return bool
     */
    protected static function sqlHasOwnOrderOrLimit($sql)
    {
        $topLevel = '';
        $depth    = 0;
        $quote    = null;
        $length   = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];

            if ($quote !== null) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote     = $char;
                $topLevel .= ' ';
                continue;
            }

            if ($char === '(') {
                $depth++;
                continue;
            }

            if ($char === ')') {
                $depth = max(0, $depth - 1);
                $topLevel .= ' ';
                continue;
            }

            if ($depth === 0) {
                $topLevel .= $char;
            }
        }

        return (bool)preg_match('/\b(ORDER\s+BY|LIMIT)\b/i', $topLevel);
    }

    /**
     * @return $this
     * @deprecated Use allowCaching() instead.
     */
    public function bypassCache()
    {
        return $this;
    }

    /**
     * Allow caching for the query.
     *
     * @param $flag
     * @return $this
     */
    public function allowCaching($flag = true)
    {
        /**
         * Filter whether to allow caching in WP Statistics Query.
         *
         * @param bool $flag Current allowCaching flag.
         * @param object $query The current Query object.
         */
        $this->allowCaching = apply_filters('wp_statistics_query_allow_caching', $flag, $this);

        return $this;
    }

    /**
     * Returns the table name without its database prefix, for use as an alias.
     *
     * On a multisite sub-site, plugin tables use the site prefix (wp_2_) but global
     * tables such as users and usermeta keep the network base prefix (wp_), so the
     * longest matching prefix is removed, never a fixed number of characters.
     *
     * @param string $table Full table name.
     * @return string
     */
    public function removeTablePrefix($table)
    {
        $prefixes = array_unique(array_filter([$this->db->prefix, $this->db->base_prefix ?? '']));

        // Try the longer prefix first (wp_2_ before wp_).
        usort($prefixes, function ($a, $b) {
            return strlen($b) - strlen($a);
        });

        foreach ($prefixes as $prefix) {
            if (strpos($table, $prefix) === 0) {
                $table = substr($table, strlen($prefix));
                break;
            }
        }

        return str_replace('statistics_', '', $table);
    }

    /**
     * Determine whether caching is permissible based on the specified date range.
     *
     * @param string $to The end date of the range.
     * @return void
     */
    protected function canUseCacheForDateRange($to)
    {
        $today = DateTime::get();

        // Cache should be used if the date range does not include today
        if ($to < $today) {
            $this->allowCaching();
        }
    }
}
