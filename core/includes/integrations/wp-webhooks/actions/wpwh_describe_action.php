<?php
if ( ! class_exists( 'WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_describe_action' ) ) :

	/**
	 * Load the wpwh_describe_action action
	 *
	 * @since 3.5.1
	 * @author Ironikus <info@ironikus.com>
	 */
	class WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_describe_action {
        // PHP 8.2 compatibility requires the declaration of all properties
        public $details;

	public function get_details(){

			$parameter = array(
				//Not named "action": that argument routes webhook requests (WP_Webhooks_Pro_Webhook::get_incoming_action())
				'action_slug' => array(
					'required'          => true,
					'short_description' => __( 'The slug of the WP Webhooks action to describe, e.g. create_post. Use wpwh_list_actions to find it.', 'wp-webhooks' ),
				),
			);

			$returns = array(
				'success' => array( 'short_description' => __( '(Bool) True if the action was described successfully, false if not.', 'wp-webhooks' ) ),
				'msg'     => array( 'short_description' => __( '(string) A message with more information about the current request.', 'wp-webhooks' ) ),
				'data'    => array( 'short_description' => __( '(array) The action summary, its input and output JSON Schema, the arguments that only work in WP Webhooks Pro and the settings action URLs can have.', 'wp-webhooks' ) ),
			);

			$returns_code = array(
				'success' => true,
				'msg'     => 'The action has been described.',
				'data'    => array(
					'action'             => 'create_post',
					'name'               => 'Create post',
					'integration'        => 'wordpress',
					'integration_name'   => 'WordPress',
					'short_description'  => 'Create a post via a webhook call.',
					'premium'            => false,
					'management'         => false,
					'exposed_as_ability' => true,
					'annotations'        => array(
						'readonly'    => false,
						'destructive' => false,
					),
					'ability_name'       => 'wp-webhooks/wordpress-create-post',
					'description'        => 'Create a post via a webhook call.',
					'input_schema'       => array(
						'type'       => 'object',
						'properties' => array(
							'post_title' => array(
								'type'        => 'string',
								'description' => 'The title of the post.',
							),
						),
					),
					'premium_arguments'  => array( 'manage_meta_data' ),
					'output_schema'      => array(
						'type'       => 'object',
						'properties' => array(),
					),
					'endpoint_settings'  => array(
						array(
							'id'          => 'wpwhpro_action_authentication',
							'label'       => 'Add authentication template',
							'type'        => 'select',
							'description' => 'Set a custom authentication template.',
							'editable'    => false,
						),
					),
				),
			);

			return array(
				'action'            => 'wpwh_describe_action',
				'name'              => __( 'Describe a WP Webhooks action', 'wp-webhooks' ),
				'sentence'          => __( 'describe the arguments, return values and settings of a WP Webhooks action', 'wp-webhooks' ),
				'parameter'         => $parameter,
				'returns'           => $returns,
				'returns_code'      => $returns_code,
				'short_description' => __( 'Describe the arguments, return values and webhook URL settings of one WP Webhooks action.', 'wp-webhooks' ),
				'description'       => WPWHPRO()->management->get_action_description(),
				'integration'       => 'wp-webhooks',
				'premium'           => false,
				'annotations'       => array(
					'readonly'    => true,
					'destructive' => false,
					'management'  => true,
				),
			);

		}

		public function execute( $return_data, $response_body ){

			$guard = WPWHPRO()->management->guard( 'wpwh_describe_action', $response_body );
			if( $guard !== true ){
				return $guard;
			}

			$return_args = array(
				'success' => false,
				'msg'     => '',
				'data'    => array(),
			);

			$action_slug = sanitize_text_field( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'action_slug' ) );

			if( empty( $action_slug ) ){
				$return_args['msg'] = __( 'Please set the action_slug argument as it is required.', 'wp-webhooks' );
				return $return_args;
			}

			//get_actions( $slug ) expects an integration slug, so the action is looked up in the full list
			$actions = WPWHPRO()->integrations->get_actions();

			if( ! isset( $actions[ $action_slug ] ) || ! is_array( $actions[ $action_slug ] ) ){
				$return_args['msg'] = __( 'The requested action could not be found. Use wpwh_list_actions to see the available actions.', 'wp-webhooks' );
				return $return_args;
			}

			$action  = $actions[ $action_slug ];
			$ability = WPWHPRO()->abilities->map_action_to_ability( $action );
			$args    = isset( $ability['args'] ) ? $ability['args'] : array();

			$output_schema = isset( $args['output_schema'] ) ? $args['output_schema'] : array();

			//Documented in the free version, but only processed by WP Webhooks Pro
			$premium_arguments = array();
			if( isset( $action['parameter'] ) && is_array( $action['parameter'] ) ){
				foreach( $action['parameter'] as $argument => $parameter ){
					if( is_array( $parameter ) && ! empty( $parameter['premium'] ) ){
						$premium_arguments[] = (string) $argument;
					}
				}
			}
			if( isset( $output_schema['examples'] ) ){
				$output_schema['examples'] = WPWHPRO()->management->redact( $output_schema['examples'] );
			}

			$return_args['success'] = true;
			$return_args['msg']     = empty( $premium_arguments ) ? __( 'The action has been described.', 'wp-webhooks' ) : sprintf( __( 'The action has been described. These arguments only work with WP Webhooks Pro and are ignored on this site: %s', 'wp-webhooks' ), implode( ', ', $premium_arguments ) );
			$return_args['data']    = array_merge( WPWHPRO()->management->get_action_summary( $action ), array(
				'ability_name'      => isset( $ability['name'] ) ? $ability['name'] : '',
				'description'       => isset( $args['description'] ) ? $args['description'] : '',
				'input_schema'      => isset( $args['input_schema'] ) ? $args['input_schema'] : array(),
				'output_schema'     => $output_schema,
				'premium_arguments' => $premium_arguments,
				//Action URLs are not bound to an action, every action URL has the same settings
				'endpoint_settings' => WPWHPRO()->management->get_endpoint_settings( 'action' ),
			) );

			WPWHPRO()->management->log_call( 'wpwh_describe_action', array(
				'success'     => true,
				'msg'         => __( 'The action has been described.', 'wp-webhooks' ),
				'object_type' => 'action',
				'object_id'   => $action_slug,
			) );

			return $return_args;

		}

	}

endif; // End if class_exists check.
