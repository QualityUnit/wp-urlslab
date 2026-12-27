<?php

class Urlslab_Api_Redirects extends Urlslab_Api_Table {
	const SLUG = 'redirects';

	public function register_routes() {
		$base = '/' . self::SLUG;

		register_rest_route( self::NAMESPACE, $base . '/', $this->get_route_get_items() );
		register_rest_route( self::NAMESPACE, $base . '/create', $this->get_route_create_item() );
		register_rest_route( self::NAMESPACE, $base . '/count', $this->get_count_route( array( $this->get_route_get_items() ) ) );
		register_rest_route( self::NAMESPACE, $base . '/columns', $this->get_columns_route( array( $this, 'get_sorting_columns' ) ) );

		register_rest_route(
			self::NAMESPACE,
			$base . '/delete-all',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_all_items' ),
					'permission_callback' => array(
						$this,
						'delete_item_permissions_check',
					),
					'args'                => array(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			$base . '/delete',
			array(
				array(
					'methods'             => WP_REST_Server::ALLMETHODS,
					'callback'            => array( $this, 'delete_items' ),
					'permission_callback' => array(
						$this,
						'delete_item_permissions_check',
					),
					'args'                => array(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			$base . '/import',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'import_items' ),
					'permission_callback' => array(
						$this,
						'update_item_permissions_check',
					),
					'args'                => array(
						'rows' => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_array( $param ) && self::MAX_ROWS_PER_PAGE >= count( $param );
							},
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			$base . '/(?P<redirect_id>[0-9]+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array(
						$this,
						'update_item_permissions_check',
					),
					'args'                => array(
						'match_type'    => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return Urlslab_Data_Redirect::MATCH_TYPE_SUBSTRING == $param || Urlslab_Data_Redirect::MATCH_TYPE_EXACT == $param || Urlslab_Data_Redirect::MATCH_TYPE_REGEXP == $param;
							},
						),
						'match_url'     => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_string( $param );
							},
						),
						'replace_url'   => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_string( $param );
							},
						),
						'is_logged'     => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return Urlslab_Data_Redirect::LOGIN_STATUS_ANY == $param || Urlslab_Data_Redirect::LOGIN_STATUS_LOGIN_REQUIRED == $param || Urlslab_Data_Redirect::LOGIN_STATUS_NOT_LOGGED_IN == $param;
							},
						),
						'capabilities'  => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_string( $param ) || is_array( $param );
							},
						),
						'ip'            => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return 1 === preg_match( '/^[0-9\\.\\-\\/\\*]*$/', $param );
							},
						),
						'roles'         => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_string( $param ) || is_array( $param );
							},
						),
						'browser'       => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_string( $param );
							},
						),
						'cookie'        => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_string( $param );
							},
						),
						'headers'       => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_string( $param );
							},
						),
						'params'        => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_string( $param );
							},
						),
						'redirect_code' => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && 300 <= $param && 400 > $param;
							},
						),
						'if_not_found'  => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return Urlslab_Data_Redirect::NOT_FOUND_STATUS_NOT_FOUND == $param || Urlslab_Data_Redirect::NOT_FOUND_STATUS_FOUND == $param || Urlslab_Data_Redirect::NOT_FOUND_STATUS_ANY == $param;
							},
						),
						'labels'        => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_string( $param );
							},
						),
					),
				),
			)
		);
	}

	/**
	 * @return array[]
	 */
	public function get_route_create_item(): array {
		return array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'create_item' ),
			'args'                => array(
				'match_type'    => array(
					'required'          => true,
					'validate_callback' => function ( $param ) {
						return Urlslab_Data_Redirect::MATCH_TYPE_SUBSTRING == $param || Urlslab_Data_Redirect::MATCH_TYPE_EXACT == $param || Urlslab_Data_Redirect::MATCH_TYPE_REGEXP == $param;
					},
				),
				'match_url'     => array(
					'required'          => true,
					'validate_callback' => function ( $param ) {
						return is_string( $param );
					},
				),
				'replace_url'   => array(
					'required'          => true,
					'validate_callback' => function ( $param ) {
						return is_string( $param );
					},
				),
				'is_logged'     => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return Urlslab_Data_Redirect::LOGIN_STATUS_ANY == $param || Urlslab_Data_Redirect::LOGIN_STATUS_LOGIN_REQUIRED == $param || Urlslab_Data_Redirect::LOGIN_STATUS_NOT_LOGGED_IN == $param;
					},
				),
				'capabilities'  => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return is_string( $param ) || is_array( $param );
					},
				),
				'ip'            => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return 1 === preg_match( '/^[0-9\\.\\-\\/\\*]*$/', $param );
					},
				),
				'roles'         => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return is_string( $param ) || is_array( $param );
					},
				),
				'browser'       => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return is_string( $param );
					},
				),
				'cookie'        => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return is_string( $param );
					},
				),
				'headers'       => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return is_string( $param );
					},
				),
				'params'        => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return is_string( $param );
					},
				),
				'if_not_found'  => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return Urlslab_Data_Redirect::NOT_FOUND_STATUS_NOT_FOUND == $param || Urlslab_Data_Redirect::NOT_FOUND_STATUS_FOUND == $param || Urlslab_Data_Redirect::NOT_FOUND_STATUS_ANY == $param;
					},
				),
				'redirect_code' => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return is_numeric( $param ) && 300 <= $param && 400 > $param;
					},
				),
				'labels'        => array(
					'required'          => false,
					'validate_callback' => function ( $param ) {
						return is_string( $param );
					},
				),
			),
			'permission_callback' => array(
				$this,
				'create_item_permissions_check',
			),
		);
	}

	/**
	 * @param WP_REST_Request $request
	 *
	 * @return WP_Error|WP_REST_Response
	 */
	public function get_items( $request ) {
		$rows = $this->get_items_sql( $request )->get_results();

		if ( is_wp_error( $rows ) ) {
			return new WP_Error( 'error', __( 'Failed to get items', 'urlslab' ), array( 'status' => 400 ) );
		}

		foreach ( $rows as $row ) {
			$row->redirect_id   = (int) $row->redirect_id;
			$row->redirect_code = (int) $row->redirect_code;
			$row->cnt           = (int) $row->cnt;
			$row->capabilities  = empty( $row->capabilities ) ? array() : explode( ',', $row->capabilities );
			$row->roles         = empty( $row->roles ) ? array() : explode( ',', $row->roles );
		}

		return new WP_REST_Response( $rows, 200 );
	}


	/**
	 * Redirects are written to .htaccess file and can redirect all visitors to any website
	 */
	public function update_item_permissions_check( $request ) {
		return $this->admin_permission_check( $request );
	}

	public function create_item_permissions_check( $request ) {
		return $this->update_item_permissions_check( $request );
	}

	public function delete_item_permissions_check( $request ) {
		return $this->update_item_permissions_check( $request );
	}

	public function get_row_object( $params = array(), $loaded_from_db = true ): Urlslab_Data {
		return new Urlslab_Data_Redirect( $params, $loaded_from_db );
	}

	public function get_editable_columns(): array {
		return array(
			'match_type',
			'match_url',
			'replace_url',
			'is_logged',
			'capabilities',
			'ip',
			'roles',
			'browser',
			'cookie',
			'headers',
			'params',
			'if_not_found',
			'redirect_code',
			'labels',
		);
	}

	protected function on_items_updated( array $rows = array() ) {
		Urlslab_Widget_Redirects::delete_cache();

		return parent::on_items_updated( $rows );
	}

	protected function validate_item( Urlslab_Data $row ) {
		parent::validate_item( $row );
		if ( Urlslab_Data_Redirect::MATCH_TYPE_REGEXP == $row->get_public( 'match_type' ) ) {
			@preg_match( '|' . str_replace( '|', '\\|', $row->get_public( 'match_url' ) ) . '|uim', 'any text to match' );
			if ( PREG_NO_ERROR !== preg_last_error() ) {
				throw new Exception( esc_html( __( 'Invalid regular expression', 'urlslab' ) ) );
			}
		}
	}

	private function get_route_get_items(): array {
		return array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'get_items' ),
			'args'                => $this->get_table_arguments(),
			'permission_callback' => array(
				$this,
				'get_items_permissions_check',
			),
		);
	}

	public function before_import( Urlslab_Data $row_obj, array $row ): Urlslab_Data {
		$row_obj->set_public( 'cnt', 0 );

		return parent::before_import( $row_obj, $row );
	}
}
