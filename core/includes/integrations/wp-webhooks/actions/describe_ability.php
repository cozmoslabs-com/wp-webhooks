<?php
if ( ! class_exists( 'WP_Webhooks_Integrations_wp_webhooks_Actions_describe_ability' ) ) :

	/**
	 * Load the describe_ability action
	 *
	 * Requires WordPress 6.9.0 or newer (Abilities API).
	 *
	 * @since 3.5.0
	 * @author Ironikus <info@ironikus.com>
	 */
	class WP_Webhooks_Integrations_wp_webhooks_Actions_describe_ability {
        // PHP 8.2 compatibility requires the declaration of all properties
        public $details;

	public function get_details(){

			$parameter = array(
				'ability_name' => array(
					'required' => true,
					'short_description' => __( 'The namespaced WordPress Ability name you want to inspect. Example: wp-webhooks/wordpress-create-post', 'wp-webhooks' ),
				),
				'do_action' => array(
					'short_description' => __( 'Advanced: Register a custom action after Webhooks Pro describes this ability. More infos are in the description.', 'wp-webhooks' ),
				),
			);

			$returns = array(
				'success' => array( 'short_description' => __( '(Bool) True if the ability was described successfully, false if not.', 'wp-webhooks' ) ),
				'msg'     => array( 'short_description' => __( '(string) A message with more information about the current request.', 'wp-webhooks' ) ),
				'data'    => array( 'short_description' => __( '(array) The ability metadata, input schema, output schema, and examples where available.', 'wp-webhooks' ) ),
			);

			$returns_code = array(
				'success' => true,
				'msg'     => 'Ability has been retrieved.',
				'data'    => array(
					'name'          => 'wp-webhooks/wordpress-create-post',
					'label'         => 'Create post',
					'description'   => 'Create a WordPress post.',
					'category'      => 'wp-webhooks',
					'annotations'   => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'input_schema'  => array(
						'type'       => 'object',
						'properties' => array(),
					),
					'output_schema' => array(
						'type'       => 'object',
						'properties' => array(),
					),
				),
			);

		return array(
			'action'            => 'describe_ability',
			'name'              => __( 'Describe ability', 'wp-webhooks' ),
			'sentence'          => __( 'describe a WordPress Ability', 'wp-webhooks' ),
			'parameter'         => $parameter,
			'returns'           => $returns,
			'returns_code'      => $returns_code,
			'short_description' => __( 'Fetch the schema and metadata for a registered WordPress Ability.', 'wp-webhooks' ),
			'description'       => __( 'Fetch the schema, metadata, and examples for a registered WordPress Ability.', 'wp-webhooks' ),
			'integration'       => 'wp-webhooks',
		);

		}

		public function execute( $return_data, $response_body ){

			$return_args = array(
				'success' => false,
				'msg'     => '',
				'data'    => array(),
			);

			if( ! function_exists( 'wp_get_ability' ) ){
				$return_args['msg'] = __( 'The WordPress Abilities API is not available on this site.', 'wp-webhooks' );
				return $return_args;
			}

			$ability_name = WPWHPRO()->abilities->sanitize_ability_name( WPWHPRO()->abilities->get_request_value( $response_body, 'ability_name' ) );
			$do_action    = WPWHPRO()->abilities->get_request_value( $response_body, 'do_action' );

			if( empty( $ability_name ) ){
				$return_args['msg'] = __( 'Please set the ability_name argument as it is required.', 'action-describe_ability-error' );
				return $return_args;
			}

			if( ! apply_filters( 'wpwhpro/abilities/run_ability_enabled', true, $response_body ) ){
				$return_args['msg'] = __( 'Running abilities through WP Webhooks is currently disabled.', 'action-describe_ability-error' );
				return $return_args;
			}

			if( ! WPWHPRO()->abilities->is_ability_allowed_for_endpoint( $ability_name, $response_body ) ){
				$return_args['msg'] = __( 'The requested ability is not allowed for this endpoint.', 'action-describe_ability-error' );
				return $return_args;
			}

			if( function_exists( 'wp_has_ability' ) && ! wp_has_ability( $ability_name ) ){
				$return_args['msg'] = __( 'The requested ability could not be found.', 'action-describe_ability-error' );
				return $return_args;
			}

			$ability = wp_get_ability( $ability_name );
			if( empty( $ability ) ){
				$return_args['msg'] = __( 'The requested ability could not be found.', 'action-describe_ability-error' );
				return $return_args;
			}

			$previous_user_id = get_current_user_id();
			WPWHPRO()->abilities->maybe_set_run_as_user( 'describe_ability', $response_body );

			$can_execute = WPWHPRO()->abilities->current_user_can_execute_ability( $ability );

			wp_set_current_user( $previous_user_id );

			if( ! $can_execute ){
				$return_args['msg'] = __( 'The configured endpoint user is not allowed to execute this ability.', 'action-describe_ability-error' );
				return $return_args;
			}

			$return_args['success'] = true;
			$return_args['msg'] = __( 'Ability has been retrieved.', 'action-describe_ability-success' );
			$return_args['data'] = WPWHPRO()->abilities->serialize_ability( $ability, true );
			$return_args['data']['examples'] = $this->get_examples( $return_args['data']['meta'] );

			if( ! empty( $do_action ) ){
				do_action( $do_action, $return_args, $ability_name );
			}

			return $return_args;

		}

		private function get_examples( $meta ){
			if( isset( $meta['examples'] ) ){
				return $meta['examples'];
			}

			if( isset( $meta['example'] ) ){
				return $meta['example'];
			}

			return array();
		}

	}

endif; // End if class_exists check.
