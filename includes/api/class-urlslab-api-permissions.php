<?php

class Urlslab_Api_Permissions extends Urlslab_Api_Base {
	const SLUG = 'permission';

	public function register_routes() {
		$base = '/' . self::SLUG;
		register_rest_route(
			self::NAMESPACE,
			$base . '/role',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_roles' ),
					'permission_callback' => array(
						$this,
						'get_items_permissions_check',
					),
					'args'                => array(),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_role' ),
					'permission_callback' => array(
						$this,
						'create_item_permissions_check',
					),
					'args'                => array(
						'role_id'      => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_string( $param ) && ! empty( $param );
							},
						),
						'role_name'    => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_string( $param ) && ! empty( $param );
							},
						),
						'capabilities' => array(
							'required'          => false,
							'default'           => array(),
							'validate_callback' => function ( $param ) {
								return $this->is_array_of_strings( $param );
							},
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			$base . '/capability',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_capabilities' ),
					'permission_callback' => array(
						$this,
						'get_items_permissions_check',
					),
					'args'                => array(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			$base . '/user',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_users' ),
					'permission_callback' => array(
						$this,
						'get_items_permissions_check',
					),
					'args'                => array(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			$base . '/role/(?P<role_id>[a-z0-9_]+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_role' ),
					'permission_callback' => array(
						$this,
						'delete_item_permissions_check',
					),
					'args'                => array(),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_role' ),
					'permission_callback' => array(
						$this,
						'update_item_permissions_check',
					),
					'args'                => array(
						'role_name'    => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return is_string( $param ) && ! empty( $param );
							},
						),
						'capabilities' => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return empty( $param ) || $this->is_array_of_strings( $param );
							},
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			$base . '/user/(?P<user_id>[0-9]+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_user_permissions' ),
					'permission_callback' => array(
						$this,
						'update_item_permissions_check',
					),
					'args'                => array(
						'capabilities' => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return empty( $param ) || $this->is_array_of_strings( $param );
							},
						),
						'roles'        => array(
							'required'          => false,
							'validate_callback' => function ( $param ) {
								return empty( $param ) || $this->is_array_of_strings( $param );
							},
						),
					),
				),
			)
		);
	}

	public function get_items_permissions_check( $request ) {
		return current_user_can( 'activate_plugins' ) || current_user_can( self::CAPABILITY_ADMINISTRATION );
	}

	/**
	 * Roles and capabilities are managed by WordPress, plugin permissions are not enough to change them.
	 * Otherwise, it would be possible to promote any user to administrator.
	 */
	public function update_item_permissions_check( $request ) {
		return current_user_can( 'activate_plugins' ) && current_user_can( 'promote_users' );
	}

	public function create_item_permissions_check( $request ) {
		return $this->update_item_permissions_check( $request );
	}

	public function delete_item_permissions_check( $request ) {
		return $this->update_item_permissions_check( $request );
	}

	/**
	 * User can grant just capabilities he already has or capabilities of this plugin
	 */
	private function can_grant_capabilities( array $capabilities ): bool {
		$plugin_capabilities = array(
			self::CAPABILITY_ADMINISTRATION,
			self::CAPABILITY_READ,
			self::CAPABILITY_WRITE,
			self::CAPABILITY_DELETE,
			self::CAPABILITY_TRANSLATE,
			self::CAPABILITY_AUGMENT,
		);

		foreach ( $capabilities as $capability ) {
			if ( ! is_string( $capability ) || ! strlen( $capability ) ) {
				return false;
			}
			if ( ! in_array( $capability, $plugin_capabilities, true ) && ! is_super_admin() && ! current_user_can( $capability ) ) {
				return false;
			}
		}

		return true;
	}

	private function is_array_of_strings( $param ): bool {
		return is_array( $param ) && count( $param ) === count( array_filter( $param, 'is_string' ) );
	}

	private function get_editable_role_ids(): array {
		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		return array_map( 'strval', array_keys( get_editable_roles() ) );
	}

	private function get_forbidden_error(): WP_Error {
		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'urlslab' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public function create_role( WP_REST_Request $request ) {
		$requested_capabilities = $request->get_param( 'capabilities' );
		$requested_capabilities = is_array( $requested_capabilities ) ? $requested_capabilities : array();
		$role_id                = sanitize_key( $request->get_param( 'role_id' ) );
		if ( empty( $role_id ) ) {
			return new WP_Error( 'error', __( 'Failed to create role', 'urlslab' ), array( 'status' => 400 ) );
		}
		if ( ! $this->can_grant_capabilities( $requested_capabilities ) ) {
			return $this->get_forbidden_error();
		}

		$role = add_role( $role_id, sanitize_text_field( $request->get_param( 'role_name' ) ), array_fill_keys( $requested_capabilities, true ) );//phpcs:ignore
		if ( $role ) {
			return new WP_REST_Response( $role, 200 );
		} else {
			return new WP_REST_Response(
				(object) array(
					'message' => __( 'Failed to create role', 'urlslab' ),
				),
				500
			);
		}
	}

	public function update_role( WP_REST_Request $request ) {
		$role_id = $request->get_param( 'role_id' );
		$role    = get_role( $role_id );
		if ( empty( $role ) ) {
			return new WP_REST_Response(
				(object) array(
					__( 'Role not found.', 'urlslab' ),
				),
				404
			);
		}

		if ( ! in_array( $role_id, $this->get_editable_role_ids(), true ) ) {
			return $this->get_forbidden_error();
		}

		$capabilities = $request->get_param( 'capabilities' );
		if ( is_array( $capabilities ) ) {
			$added_capabilities   = array_diff( $capabilities, array_keys( $role->capabilities ) );
			$removed_capabilities = array_diff( array_keys( $role->capabilities ), $capabilities );
			if ( ! $this->can_grant_capabilities( $added_capabilities ) || ( 'administrator' === $role_id && ! empty( $removed_capabilities ) ) ) {
				return $this->get_forbidden_error();
			}
		}

		$role_name = $request->get_param( 'role_name' );
		if ( is_string( $role_name ) && strlen( $role_name ) && 'administrator' !== $role_id ) {
			$role_name = sanitize_text_field( $role_name );
			if ( ( wp_roles()->get_names()[ $role_id ] ?? '' ) !== $role_name ) {
				$old_capabilities = $role->capabilities;

				// Role can be renamed just by creating it again with the same capabilities
				remove_role( $role_id );
				$role = add_role( $role_id, $role_name, $old_capabilities );//phpcs:ignore
			}
		}

		if ( is_array( $capabilities ) ) {
			foreach ( $removed_capabilities as $capability_id ) {
				$role->remove_cap( $capability_id );
			}

			foreach ( $capabilities as $capability_id ) {
				if ( ! $role->has_cap( $capability_id ) ) {
					$role->add_cap( $capability_id, true );
				}
			}
		}

		return new WP_REST_Response( $role, 200 );
	}

	public function delete_role( WP_REST_Request $request ) {
		$role_id = $request->get_param( 'role_id' );
		if (
			'administrator' === $role_id ||
			get_option( 'default_role' ) === $role_id ||
			in_array( $role_id, wp_get_current_user()->roles, true ) ||
			! in_array( $role_id, $this->get_editable_role_ids(), true )
		) {
			return $this->get_forbidden_error();
		}

		remove_role( $role_id );

		return new WP_REST_Response(
			(object) array(
				'message' => __( 'Deleted', 'urlslab' ),
			),
			200
		);
	}

	public function get_capabilities( WP_REST_Request $request ) {
		global $wp_roles;
		$all_capabilities = array();

		// Loop through all roles
		foreach ( $wp_roles->roles as $role_key => $role ) {
			foreach ( $role['capabilities'] as $capability => $value ) {
				$all_capabilities[ $capability ] = (object) array(
					'label' => ucwords( preg_replace( '/(_|-)/', ' ', $capability ) ),
					'id'    => $capability,
				);
			}
		}
		return new WP_REST_Response( $all_capabilities, 200 );
	}

	public function get_roles( WP_REST_Request $request ) {
		global $wp_roles;
		$all_roles = array();
		
		// Loop through all roles
		foreach ( $wp_roles->roles as $role_key => $role ) {
			$all_capabilities = array();
			foreach ( $role['capabilities'] as $capability => $value ) {
				$all_capabilities[ $capability ] = ucwords( preg_replace( '/(_|-)/', ' ', $capability ) );
			}
			$all_roles[ $role_key ] = (object) array(
				'name'         => $role['name'],
				'capabilities' => $all_capabilities,
			);
		}

		return new WP_REST_Response( (object) $all_roles, 200 );
	}

	public function get_users( WP_REST_Request $request ) {
		$users = get_users();

		$resultset = array();
		foreach ( $users as $user ) {
			$resultset[] = (object) array(
				'user_id'             => $user->ID,
				'user_login'          => $user->user_login,
				'user_email'          => $user->data->user_email,
				'user_status'         => $user->data->user_status,
				'display_name'        => $user->data->display_name,
				'roles'               => (array) $user->roles,
				'custom_capabilities' => array_keys( $user->caps ),
				'all_capabilities'    => array_keys( $user->allcaps ),
			);
		}

		return new WP_REST_Response( $resultset, 200 );
	}

	public function update_user_permissions( WP_REST_Request $request ) {
		$user = get_user_by( 'id', $request->get_param( 'user_id' ) );
		if ( ! $user || ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) ) {
			return new WP_REST_Response(
				(object) array(
					'message' => __( 'User not found', 'urlslab' ),
				),
				404
			);
		}

		if ( ! current_user_can( 'promote_user', $user->ID ) || ! current_user_can( 'edit_user', $user->ID ) ) {
			return $this->get_forbidden_error();
		}

		// validate everything before the first change
		$roles         = $request->get_param( 'roles' );
		$added_roles   = array();
		$removed_roles = array();
		if ( is_array( $roles ) ) {
			$added_roles   = array_diff( $roles, $user->roles );
			$removed_roles = array_diff( $user->roles, $roles );
			if (
				! empty( array_diff( array_merge( $added_roles, $removed_roles ), $this->get_editable_role_ids() ) ) ||
				( get_current_user_id() === $user->ID && in_array( 'administrator', $removed_roles, true ) )
			) {
				return $this->get_forbidden_error();
			}
		}

		$capabilities         = $request->get_param( 'capabilities' );
		$added_capabilities   = array();
		$removed_capabilities = array();
		if ( is_array( $capabilities ) ) {
			// names of roles are stored between capabilities of user too
			$role_ids             = array_map( 'strval', array_keys( wp_roles()->roles ) );
			$user_capabilities    = array_diff( array_map( 'strval', array_keys( $user->caps ) ), $role_ids );
			$added_capabilities   = array_diff( $capabilities, $user_capabilities, $user->roles, $added_roles );
			$removed_capabilities = array_diff( $user_capabilities, $capabilities );
			if ( ! empty( array_intersect( $added_capabilities, $role_ids ) ) || ! $this->can_grant_capabilities( $added_capabilities ) ) {
				return $this->get_forbidden_error();
			}
		}

		foreach ( $removed_roles as $role ) {
			$user->remove_role( $role );
		}
		foreach ( $added_roles as $role ) {
			$user->add_role( $role );
		}
		foreach ( $removed_capabilities as $capability ) {
			$user->remove_cap( $capability );
		}
		foreach ( $added_capabilities as $capability ) {
			$user->add_cap( $capability );
		}

		// never return WP_User object, it contains hash of the password
		return new WP_REST_Response(
			(object) array(
				'user_id'             => $user->ID,
				'user_login'          => $user->user_login,
				'display_name'        => $user->display_name,
				'roles'               => array_values( $user->roles ),
				'custom_capabilities' => array_keys( $user->caps ),
				'all_capabilities'    => array_keys( $user->allcaps ),
			),
			200
		);
	}
}
