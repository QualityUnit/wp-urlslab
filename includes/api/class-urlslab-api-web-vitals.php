<?php

class Urlslab_Api_Web_Vitals extends Urlslab_Api_Table {
	const SLUG = 'web-vitals';

	// limits of the public logging endpoint
	const MAX_BODY_LENGTH = 262144;
	const MAX_METRICS_PER_REQUEST = 20;
	const MAX_METRIC_JSON_LENGTH = 60000;
	const METRIC_NAMES = array( 'LCP', 'FID', 'FCP', 'CLS', 'TTFB', 'INP' );

	public function register_public_routes() {
		$base = '/' . self::SLUG;
		register_rest_route(
			self::NAMESPACE,
			$base . '/wvmetrics',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'log_web_vitals' ),
					'permission_callback' => array(
						$this,
						'log_web_vitals_permissions_check',
					),
					'args'                => array(),
				),
			)
		);
	}

	public function register_routes() {
		$base = '/' . self::SLUG;

		register_rest_route( self::NAMESPACE, $base . '/', $this->get_route_get_items() );
		register_rest_route( self::NAMESPACE, $base . '/count', $this->get_count_route( array( $this->get_route_get_items() ) ) );
		register_rest_route(
			self::NAMESPACE,
			$base . '/columns',
			$this->get_columns_route(
				array(
					$this,
					'get_sorting_columns',
				)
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
			$base . '/charts/metric-type',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'get_chart_by_metric_type' ),
					'permission_callback' => array(
						$this,
						'get_items_permissions_check',
					),
					'args'                => $this->get_table_chart_arguments( 'created' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$base . '/charts/country',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'get_chart_by_country' ),
					'permission_callback' => array(
						$this,
						'get_items_permissions_check',
					),
					'args'                => $this->get_table_chart_arguments( 'created' ),
				),
			)
		);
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
			$row->wv_id = (int) $row->wv_id;
		}

		return new WP_REST_Response( $rows, 200 );
	}

	public function get_chart_by_metric_type( $request ) {
		$sql = new Urlslab_Api_Table_Sql( $request );
		$sql->add_select_column( 'AVG(value)', false, 'metric_avg' );
		$sql->add_select_column( 'metric_type' );
		$sql->add_select_column( 'UNIX_TIMESTAMP(DATE_FORMAT(created, \'%%Y-%%m-%%d %%H:00:00\'))', false, 'time_bucket', false );
		$sql->add_from( URLSLAB_WEB_VITALS_TABLE );
		$columns = $this->prepare_columns( $this->get_row_object()->get_columns() );
		$sql->add_filters( $columns, $request );
		$sql->add_sorting( $columns, $request );
		$sql->add_group_by( 'metric_type' );
		$sql->add_group_by( 'time_bucket' );

		$rows = $sql->get_results();

		// rows fetched
		if ( is_wp_error( $rows ) ) {
			return new WP_Error( 'error', __( 'Failed to get items', 'urlslab' ), array( 'status' => 400 ) );
		}

		$grouped_by_time = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $grouped_by_time[ $row->time_bucket ] ) ) {
				$grouped_by_time[ $row->time_bucket ] = array();
			}

			$grouped_by_time[ $row->time_bucket ][] = (object) array(
				'metric_type' => $row->metric_type,
				'metric_avg'  => (float) round( $row->metric_avg, 2 ),
			);
		}

		return new WP_REST_Response( (object) $grouped_by_time, 200 );
	}

	public function get_chart_by_country( $request ) {
		$sql = new Urlslab_Api_Table_Sql( $request );
		$sql->add_select_column( 'AVG(value)', false, 'metric_avg' );
		$sql->add_select_column( 'metric_type' );
		$sql->add_select_column( 'country' );
		$sql->add_from( URLSLAB_WEB_VITALS_TABLE );
		$columns = $this->prepare_columns( $this->get_row_object()->get_columns() );
		$sql->add_filters( $columns, $request );
		$sql->add_sorting( $columns, $request );
		$sql->add_group_by( 'country' );
		$sql->add_group_by( 'metric_type' );

		$rows = $sql->get_results();

		// rows fetched
		if ( is_wp_error( $rows ) ) {
			return new WP_Error( 'error', __( 'Failed to get items', 'urlslab' ), array( 'status' => 400 ) );
		}

		$grouped_by_country = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $grouped_by_country[ $row->country ] ) ) {
				$grouped_by_country[ $row->country ] = array();
			}

			$grouped_by_country[ $row->country ][] = (object) array(
				'metric_type' => $row->metric_type,
				'metric_avg'  => (float) round( $row->metric_avg, 2 ),
			);
		}

		return new WP_REST_Response( (object) $grouped_by_country, 200 );
	}


	public function log_web_vitals( $request ) {
		if ( self::MAX_BODY_LENGTH < strlen( $request->get_body() ) ) {
			return new WP_Error( 'too_large', __( 'Request is too large', 'urlslab' ), array( 'status' => 413 ) );
		}
		$body = json_decode( $request->get_body(), true );
		if ( ! is_array( $body ) || ! isset( $body['url'], $body['entries'] ) || ! is_string( $body['url'] ) || 2048 < strlen( $body['url'] ) || ! is_array( $body['entries'] ) ) {
			return new WP_Error( 'invalid_json', __( 'Invalid request', 'urlslab' ), array( 'status' => 400 ) );
		}
		try {
			if (
				Urlslab_User_Widget::get_instance()->get_widget( Urlslab_Widget_Web_Vitals::SLUG )->get_option( Urlslab_Widget_Web_Vitals::SETTING_NAME_WEB_VITALS ) &&
				@preg_match( '|' . str_replace( '|', '\\|', Urlslab_User_Widget::get_instance()->get_widget( Urlslab_Widget_Web_Vitals::SLUG )->get_option( Urlslab_Widget_Web_Vitals::SETTING_NAME_WEB_VITALS_URL_REGEXP ) ) . '|uim', $body['url'] )
			) {
				$url               = new Urlslab_Url( $body['url'], true );
				$store_attribution = Urlslab_User_Widget::get_instance()->get_widget( Urlslab_Widget_Web_Vitals::SLUG )->get_option( Urlslab_Widget_Web_Vitals::SETTING_NAME_WEB_VITALS_ATTRIBUTION );
				$entries           = array();
				if ( ! $url->is_wp_domain() ) {
					return new WP_Error( 'invalid_url', __( 'Invalid request', 'urlslab' ), array( 'status' => 400 ) );
				}
				foreach ( array_slice( $body['entries'], 0, self::MAX_METRICS_PER_REQUEST ) as $metric ) {
					if (
						! is_array( $metric ) ||
						! isset( $metric['name'], $metric['value'] ) ||
						! in_array( $metric['name'], self::METRIC_NAMES, true ) ||
						! is_numeric( $metric['value'] )
					) {
						continue;
					}
					$attribution = isset( $metric['attribution'] ) && is_array( $metric['attribution'] ) ? $metric['attribution'] : array();
					$rating      = $this->get_metric_string( $metric['rating'] ?? '', 20 );
					$log_obj = new Urlslab_Data_Web_Vital(
						array(
							'event_id'    => $this->get_metric_string( $metric['id'] ?? '', 50 ),
							'metric_type' => $metric['name'],
							'nav_type'    => $this->get_metric_string( $metric['navigationType'] ?? '', 30 ),
							'rating'      => $rating,
							'url_id'      => $url->get_url_id(),
							'url_name'    => $body['url'],
							'value'       => (float) $metric['value'],
							'post_type'   => $this->get_metric_string( $body['pt'] ?? '', 20 ),
							'attribution' => ( 'good' !== $rating && $store_attribution ) ? $this->get_metric_json( $attribution ) : '',
							'element'     => $this->get_metric_string( $attribution['element'] ?? $attribution['largestShiftTarget'] ?? $attribution['eventTarget'] ?? '', 250 ),
							'entries'     => ( 'good' !== $rating && $store_attribution ) ? $this->get_metric_json( $metric['entries'] ?? array() ) : '',
						),
						false
					);

					switch ( $log_obj->get_metric_type() ) {
						case Urlslab_Data_Web_Vital::METRIC_TYPE_LCP:
						case Urlslab_Data_Web_Vital::METRIC_TYPE_FCP:
						case Urlslab_Data_Web_Vital::METRIC_TYPE_TTFB:
							$log_obj->set_value( $log_obj->get_value() / 1000 );
							break;
						default:
							//no change
					}


					if ( $log_obj->is_valid() ) {
						$entries[] = $log_obj;
					}
				}
			}
			if ( ! empty( $entries ) ) {
				$entries[0]->insert_all( $entries, false );
			}
		} catch ( Throwable $e ) {
		}

		return new WP_REST_Response( (object) array( 'message' => '' ), 200, $this->get_headers_no_cache() );
	}

	/**
	 * Metrics are reported by browsers of anonymous visitors, endpoint has to be public if the logging is active
	 */
	public function log_web_vitals_permissions_check( $request ) {
		$widget = Urlslab_User_Widget::get_instance()->get_widget( Urlslab_Widget_Web_Vitals::SLUG );

		return $widget && Urlslab_User_Widget::get_instance()->is_widget_activated( Urlslab_Widget_Web_Vitals::SLUG ) && $widget->get_option( Urlslab_Widget_Web_Vitals::SETTING_NAME_WEB_VITALS );
	}

	private function get_metric_string( $value, int $max_length ): string {
		return is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, $max_length ) : '';
	}

	private function get_metric_json( $value ): string {
		$json = wp_json_encode( $value );

		return is_string( $json ) && self::MAX_METRIC_JSON_LENGTH >= strlen( $json ) ? $json : '';
	}

	public function get_row_object( $params = array(), $loaded_from_db = true ): Urlslab_Data {
		return new Urlslab_Data_Web_Vital( $params, $loaded_from_db );
	}

	public function get_editable_columns(): array {
		return array();
	}
}
