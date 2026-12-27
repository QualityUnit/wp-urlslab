<?php

class Urlslab_Api_Table_Sql {
	private array $select_sql = array();
	private array $having_sql = array();
	private array $query_data = array();
	private array $where_sql = array();
	private array $order_sql = array();
	private array $group_by_sql = array();

	private $limit_sql = '';
	private $from_sql = array();

	private WP_REST_Request $request;
	private bool $is_union = false;

	public function __construct( WP_REST_Request $request ) {
		$this->request = $request;
	}

	public function add_filters( array $columns, WP_REST_Request $request ) {
		if ( isset( $request->get_json_params()['filters'] ) && is_array( $request->get_json_params()['filters'] ) && ! empty( $columns ) ) {
			$this->add_filter_array( 'AND', $columns, $request->get_json_params()['filters'] );
		}
	}

	public function add_filters_raw( array $columns, array $filters ) {
		$this->add_filter_array( 'AND', $columns, $filters );
	}

	public function add_having_filters( array $columns, WP_REST_Request $request ) {
		if ( isset( $request->get_json_params()['filters'] ) && is_array( $request->get_json_params()['filters'] ) && ! empty( $columns ) ) {
			$this->add_having_filter_array( 'AND', $columns, $request->get_json_params()['filters'] );
		}
	}

	private function add_filter( array $filter, array $column_format ) {
		if ( $column_format['prefix'] && false === strpos( $filter['col'], '.' ) ) {
			$filter['col'] = $column_format['prefix'] . '.' . $filter['col'];
		}
		if ( isset( $column_format['format'] ) ) {
			$filter_sql = $this->get_column_filter_sql( $filter, $column_format['format'] );
			if ( ! empty( $filter_sql ) ) {
				$this->where_sql[] = $filter_sql['sql'];
				$this->add_query_data( $filter_sql['data'] );
			}
		}
	}

	private function add_having_filter( array $filter, array $column_format ) {
		if ( $column_format['prefix'] && false === strpos( $filter['col'], '.' ) ) {
			$filter['col'] = $column_format['prefix'] . '.' . $filter['col'];
		}
		if ( isset( $column_format['format'] ) ) {
			$filter_sql = $this->get_column_filter_sql( $filter, $column_format['format'] );
			if ( ! empty( $filter_sql ) ) {
				$this->having_sql[] = $filter_sql['sql'];
				$this->add_query_data( $filter_sql['data'] );
			}
		}
	}

	public function add_query_data( $data ) {
		if ( ! is_array( $data ) ) {
			$data = array( $data );
		}
		$this->query_data = array_merge( $this->query_data, $data );
	}

	public function add_order( $order_column, $sort_direction = 'ASC', $table_prefix = false ) {
		if ( $table_prefix ) {
			$order_column = $table_prefix . '.' . $order_column;
		}
		$this->order_sql[] = esc_sql( $order_column ) . ' ' . ( 'DESC' !== strtoupper( $sort_direction ) ? 'ASC' : 'DESC' );
	}

	public function add_select_column( $column, $table_prefix = false, $alias = false, bool $escape = true ) {
		if ( '*' !== $column && $escape ) {
			$column = esc_sql( $column );
		}
		$alias              = esc_sql( $alias );
		$this->select_sql[] = ( $table_prefix ? esc_sql( $table_prefix ) . '.' : '' ) . $column . ( $alias ? ' AS ' . $alias : '' );
	}

	public function add_from( $from_string ) {
		if ( false !== strpos( $from_string, 'UNION' ) ) {
			$this->is_union = true;
		}
		$this->from_sql[] = $from_string;
	}

	public function get_results() {
		global $wpdb;
		$this->init_table_limit();

		return $wpdb->get_results( $this->get_query(), OBJECT ); // phpcs:ignore
	}

	public function get_count(): int {
		global $wpdb;

		$results = $wpdb->get_results( $this->get_count_select()->get_query(), OBJECT ); // phpcs:ignore

		if ( empty( $results ) ) {
			return 0;
		}

		return $results[0]->cnt;
	}

	public function add_group_by( string $column, string $table_prefix = '' ) {
		$this->group_by_sql[] = ( $table_prefix ? esc_sql( $table_prefix ) . '.' : '' ) . esc_sql( $column );
	}

	public function set_limit( int $limit ) {
		$this->limit_sql = '%d';
		$this->add_query_data( $limit );
	}

	public function get_request(): WP_REST_Request {
		return $this->request;
	}

	private function init_table_limit() {
		if ( $this->request->get_param( 'rows_per_page' ) ) {
			$this->limit_sql = '%d';
			$this->add_query_data( (int) $this->request->get_param( 'rows_per_page' ) );
		}
	}

	private function get_column_filter_sql( array $filter, $format ): array {
		switch ( $format ) {
			case '%d':
				return $this->get_numeric_filter_sql( $filter );

			case '%s':
			default:
				return $this->get_string_filter_sql( $filter );
		}
	}

	private function get_count_select(): Urlslab_Api_Table_Sql {
		$this->order_sql = array();
		$this->limit_sql = '';
		if ( empty( $this->group_by_sql ) && empty( $this->having_sql ) && ! $this->is_union ) {
			$this->select_sql = array();
			$this->add_select_column( 'count(*)', false, 'cnt' );

			return $this;
		}
		$cnt_select = new Urlslab_Api_Table_Sql( $this->get_request() );
		$cnt_select->add_select_column( 'count(*)', false, 'cnt' );
		$cnt_select->add_from( '(' . $this->get_query() . ') as tbl' );

		return $cnt_select;
	}

	/**
	 * @param $wpdb
	 *
	 * @return mixed
	 */
	public function get_query() {
		global $wpdb;

		return $wpdb->prepare(
			'SELECT ' . implode( ',', $this->select_sql ) . // phpcs:ignore
			' FROM ' . implode( ' ', $this->from_sql ) . // phpcs:ignore
			( ! empty( $this->where_sql ) ? ' WHERE ' . implode( ' ', $this->where_sql ) : '' ) . // phpcs:ignore
			( ! empty( $this->group_by_sql ) ? ' GROUP BY ' . implode( ',', $this->group_by_sql ) : '' ) . // phpcs:ignore
			( ! empty( $this->having_sql ) ? ' HAVING ' . implode( ' ', $this->having_sql ) : '' ) . // phpcs:ignore
			( ! empty( $this->order_sql ) ? ' ORDER BY ' . implode( ',', $this->order_sql ) : '' ) . // phpcs:ignore
			( strlen( $this->limit_sql ) ? ' LIMIT ' . $this->limit_sql : '' ), // phpcs:ignore
			$this->query_data
		);
	}

	private function get_numeric_filter_sql( array $filter ): array {
		$data       = array();
		$sql_string = '';

		switch ( $filter['op'] ) {
			case 'IN':
				if ( ! is_array( $filter['val'] ) ) {
					$filter['val'] = explode( ',', $filter['val'] );
				}
				if ( ! empty( $filter['val'] ) ) {
					$sql_string = esc_sql( $filter['col'] ) . ' IN (' . implode( ',', array_fill( 0, count( $filter['val'] ), '%d' ) ) . ')';
					foreach ( $filter['val'] as $in_value ) {
						if ( is_numeric( $in_value ) ) {
							$data[] = $in_value;
						} else {
							throw new Exception( 'Invalid filter input value: IN should have numeric values' );
						}
					}
				}

				break;

			case 'NOTIN':
				if ( ! is_array( $filter['val'] ) ) {
					$filter['val'] = explode( ',', $filter['val'] );
				}
				if ( ! empty( $filter['val'] ) ) {
					$sql_string = esc_sql( $filter['col'] ) . ' NOT IN (' . implode( ',', array_fill( 0, count( $filter['val'] ), '%d' ) ) . ')';
					foreach ( $filter['val'] as $in_value ) {
						if ( is_numeric( $in_value ) ) {
							$data[] = $in_value;
						} else {
							throw new Exception( 'Invalid filter input value: NOTIN should have numeric values' );
						}
					}
				}

				break;

			case 'BETWEEN':
				$sql_string = esc_sql( $filter['col'] ) . ' BETWEEN %d AND %d';
				$data[]     = $filter['val']['min'];
				$data[]     = $filter['val']['max'];

				break;

			case '>':
				$sql_string = esc_sql( $filter['col'] ) . '>%d';
				$data[]     = $filter['val'];
				break;

			case '>=':
				$sql_string = esc_sql( $filter['col'] ) . '>=%d';
				$data[]     = $filter['val'];
				break;

			case '<':
				$sql_string = esc_sql( $filter['col'] ) . '<%d';
				$data[]     = $filter['val'];
				break;

			case '<=':
				$sql_string = esc_sql( $filter['col'] ) . '<=%d';
				$data[]     = $filter['val'];
				break;

			case '<>':
			case '!=':
				$sql_string = esc_sql( $filter['col'] ) . '<>%d';
				$data[]     = $filter['val'];
				break;

			case '=':
			default:
				$sql_string = esc_sql( $filter['col'] ) . '=%d';
				$data[]     = $filter['val'];

				break;
		}

		return array(
			'sql'  => $sql_string,
			'data' => $data,
		);
	}

	private function get_string_filter_sql( array $filter ): array {
		global $wpdb;
		$data = array();

		switch ( $filter['op'] ) {
			case 'IN':
				if ( ! is_array( $filter['val'] ) ) {
					$filter['val'] = explode( ',', $filter['val'] );
				}
				if ( ! empty( $filter['val'] ) ) {
					$sql_string = esc_sql( $filter['col'] ) . ' IN (' . implode( ',', array_fill( 0, count( $filter['val'] ), '%s' ) ) . ')';
					foreach ( $filter['val'] as $in_value ) {
						$data[] = $in_value;
					}
				}
				break;

			case 'NOTIN':
				if ( ! is_array( $filter['val'] ) ) {
					$filter['val'] = explode( ',', $filter['val'] );
				}
				if ( ! empty( $filter['val'] ) ) {
					$sql_string = esc_sql( $filter['col'] ) . ' NOT IN (' . implode( ',', array_fill( 0, count( $filter['val'] ), '%s' ) ) . ')';
					foreach ( $filter['val'] as $in_value ) {
						$data[] = $in_value;
					}
				}
				break;

			case 'BETWEEN':
				$sql_string = esc_sql( $filter['col'] ) . ' BETWEEN %s AND %s';
				$data[]     = $filter['val']['min'];
				$data[]     = $filter['val']['max'];
				break;

			case '>':
				$sql_string = esc_sql( $filter['col'] ) . '>%s';
				$data[]     = $filter['val'];
				break;

			case '>=':
				$sql_string = esc_sql( $filter['col'] ) . '>=%s';
				$data[]     = $filter['val'];
				break;

			case '<':
				$sql_string = esc_sql( $filter['col'] ) . '<%s';
				$data[]     = $filter['val'];
				break;

			case '<=':
				$sql_string = esc_sql( $filter['col'] ) . '<=%s';
				$data[]     = $filter['val'];
				break;

			case '<>':
			case '!=':
				$sql_string = esc_sql( $filter['col'] ) . '<>%s';
				$data[]     = $filter['val'];
				break;

			case 'LIKE':
				$sql_string = esc_sql( $filter['col'] ) . ' LIKE %s';
				$data[]     = '%' . $wpdb->esc_like( $filter['val'] ) . '%';

				break;

			case 'NOTLIKE':
				$sql_string = esc_sql( $filter['col'] ) . ' NOT LIKE %s';
				$data[]     = '%' . $wpdb->esc_like( $filter['val'] ) . '%';

				break;

			case 'LIKE%':
				$sql_string = esc_sql( $filter['col'] ) . ' LIKE %s';
				$data[]     = $wpdb->esc_like( $filter['val'] ) . '%';

				break;

			case 'NOTLIKE%':
				$sql_string = esc_sql( $filter['col'] ) . ' NOT LIKE %s';
				$data[]     = $wpdb->esc_like( $filter['val'] ) . '%';

				break;

			case '%LIKE':
				$sql_string = esc_sql( $filter['col'] ) . ' LIKE %s';
				$data[]     = '%' . $wpdb->esc_like( $filter['val'] );

				break;

			case 'NOT%LIKE':
				$sql_string = esc_sql( $filter['col'] ) . ' NOT LIKE %s';
				$data[]     = '%' . $wpdb->esc_like( $filter['val'] );

				break;

			case '=':
			default:
				$sql_string = esc_sql( $filter['col'] ) . '=%s';
				$data[]     = $filter['val'];

				break;
		}

		return array(
			'sql'  => $sql_string,
			'data' => $data,
		);
	}


	public function add_sorting( array $columns, WP_REST_Request $request ) {
		$column_names = array_keys( $columns );
		if ( ! empty( $columns ) && isset( $request->get_json_params()['sorting'] ) && is_array( $request->get_json_params()['sorting'] ) ) {
			foreach ( $request->get_json_params()['sorting'] as $sorting ) {
				if ( is_array( $sorting ) && isset( $sorting['col'] ) && is_string( $sorting['col'] ) && in_array( $sorting['col'], $column_names, true ) ) {
					if ( isset( $sorting['dir'] ) && is_string( $sorting['dir'] ) && 'DESC' === strtoupper( $sorting['dir'] ) ) {
						$direction = 'DESC';
					} else {
						$direction = 'ASC';
					}
					$this->add_order( $sorting['col'], $direction, $columns[ $sorting['col'] ]['prefix'] );
				}
			}
		}
	}

	/**
	 * Logical operands come from the request body and are appended to the SQL query as they are, allow just known values.
	 */
	private function sanitize_operand( $operand ): string {
		return is_string( $operand ) && 'OR' === strtoupper( trim( $operand ) ) ? 'OR' : 'AND';
	}

	/**
	 * Values come from the request body, make sure each filter has expected structure before it is used to build the query.
	 */
	private function is_valid_filter( $filter, array $columns ): bool {
		if ( ! is_array( $filter ) || ! isset( $filter['col'] ) || ! is_string( $filter['col'] ) || ! isset( $columns[ $filter['col'] ] ) ) {
			return false;
		}

		$operator = $filter['op'] ?? '=';
		$value    = $filter['val'] ?? '';
		switch ( $operator ) {
			case 'IN':
			case 'NOTIN':
				if ( is_array( $value ) ) {
					return ! empty( $value ) && count( $value ) === count( array_filter( $value, 'is_scalar' ) );
				}

				return is_scalar( $value );

			case 'BETWEEN':
				return is_array( $value ) && isset( $value['min'], $value['max'] ) && is_scalar( $value['min'] ) && is_scalar( $value['max'] );

			default:
				return is_string( $operator ) && is_scalar( $value );
		}
	}

	private function normalize_filter( array $filter ): array {
		$filter['op']  = $filter['op'] ?? '=';
		$filter['val'] = $filter['val'] ?? '';

		return $filter;
	}

	private function add_filter_array( string $operand, array $columns, array $filters ) {
		$operand = $this->sanitize_operand( $operand );
		if ( ! empty( $filters ) ) {
			$this->add_filter_str( '(', $operand );
			foreach ( $filters as $filter ) {
				if ( is_array( $filter ) && isset( $filter['cond'] ) ) {
					if ( isset( $filter['filters'] ) && is_array( $filter['filters'] ) ) {
						$this->add_filter_array( $this->sanitize_operand( $filter['cond'] ), $columns, $filter['filters'] );
					}
				} else if ( $this->is_valid_filter( $filter, $columns ) ) {
					if ( isset( $this->where_sql[ count( $this->where_sql ) - 1 ] ) && '(' !== $this->where_sql[ count( $this->where_sql ) - 1 ] ) {
						$this->add_filter_str( $operand );
					}
					$this->add_filter( $this->normalize_filter( $filter ), $columns[ $filter['col'] ] );
				}
			}
			if ( isset( $this->where_sql[ count( $this->where_sql ) - 1 ] ) && '(' === $this->where_sql[ count( $this->where_sql ) - 1 ] ) {
				array_pop( $this->where_sql );
				if ( in_array( end( $this->where_sql ), array( 'AND', 'OR' ), true ) ) {
					array_pop( $this->where_sql ); // operand without second part of the condition
				}
			} else {
				$this->add_filter_str( ')' );
			}
		}
	}

	private function add_having_filter_array( string $operand, array $columns, array $filters ) {
		$operand = $this->sanitize_operand( $operand );
		if ( ! empty( $filters ) ) {
			$this->add_having_filter_str( '(', $operand );
			foreach ( $filters as $filter ) {
				if ( is_array( $filter ) && isset( $filter['cond'] ) ) {
					if ( isset( $filter['filters'] ) && is_array( $filter['filters'] ) ) {
						$this->add_having_filter_array( $this->sanitize_operand( $filter['cond'] ), $columns, $filter['filters'] );
					}
				} else if ( $this->is_valid_filter( $filter, $columns ) ) {
					if ( isset( $this->having_sql[ count( $this->having_sql ) - 1 ] ) && '(' !== $this->having_sql[ count( $this->having_sql ) - 1 ] ) {
						$this->add_having_filter_str( $operand );
					}
					$this->add_having_filter( $this->normalize_filter( $filter ), $columns[ $filter['col'] ] );
				}
			}
			//invalid filter validation
			if ( isset( $this->having_sql[ count( $this->having_sql ) - 1 ] ) && '(' === $this->having_sql[ count( $this->having_sql ) - 1 ] ) {
				array_pop( $this->having_sql );
				if ( in_array( end( $this->having_sql ), array( 'AND', 'OR' ), true ) ) {
					array_pop( $this->having_sql ); // operand without second part of the condition
				}
			} else {
				$this->add_having_filter_str( ')' );
			}
		}
	}

	public function add_filter_str( string $control_string, $prefix_operand = false ) {
		if ( false !== $prefix_operand && ! empty( $this->where_sql ) && ! in_array( end( $this->where_sql ), array( '(', 'AND', 'OR' ), true ) ) {
			$this->add_filter_str( $prefix_operand );
		}
		$this->where_sql[] = $control_string;
	}

	public function add_having_filter_str( string $control_string, $prefix_operand = false ) {
		if ( false !== $prefix_operand && ! empty( $this->having_sql ) && ! in_array( end( $this->having_sql ), array( '(', 'AND', 'OR' ), true ) ) {
			$this->add_having_filter_str( $prefix_operand );
		}
		$this->having_sql[] = $control_string;
	}
}
