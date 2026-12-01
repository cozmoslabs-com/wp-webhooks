<?php
if ( ! class_exists( 'WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_describe_trigger' ) ) :

	/**
	 * Load the wpwh_describe_trigger action
	 *
	 * @since 3.5.1
	 * @author Ironikus <info@ironikus.com>
	 */
	class WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_describe_trigger {
        // PHP 8.2 compatibility requires the declaration of all properties
        public $details;

	public function get_details(){

			$parameter = array(
				//Named like wpwh_describe_action's action_slug, see the note there
				'trigger_slug' => array(
					'required'          => true,
					'short_description' => __( 'The slug of the WP Webhooks trigger to describe, e.g. post_create. Use wpwh_list_triggers to find it.', 'wp-webhooks' ),
				),
			);

			$returns = array(
				'success' => array( 'short_description' => __( '(Bool) True if the trigger was described successfully, false if not.', 'wp-webhooks' ) ),
				'msg'     => array( 'short_description' => __( '(string) A message with more information about the current request.', 'wp-webhooks' ) ),
				'data'    => array( 'short_description' => __( '(array) The trigger summary, the fields of the payload it sends, an example payload and the settings its webhook URLs can have.', 'wp-webhooks' ) ),
			);

			$returns_code = array(
				'success' => true,
				'msg'     => 'The trigger has been described.',
				'data'    => array(
					'trigger'           => 'post_create',
					'name'              => 'Post created',
					'integration'       => 'wordpress',
					'integration_name'  => 'WordPress',
					'short_description' => 'This webhook fires as soon as a post was created.',
					'premium'           => false,
					'payload_fields'    => array(
						'post_id' => 'The post id of the created post.',
					),
					'payload_example'   => array(
						'post_id' => 1,
					),
					'endpoint_settings' => array(
						array(
							'id'          => 'wpwhpro_trigger_authentication',
							'label'       => 'Add authentication template',
							'type'        => 'select',
							'description' => 'Set a custom authentication template.',
							'editable'    => false,
						),
					),
				),
			);

			return array(
				'action'            => 'wpwh_describe_trigger',
				'name'              => __( 'Describe a WP Webhooks trigger', 'wp-webhooks' ),
				'sentence'          => __( 'describe the payload and settings of a WP Webhooks trigger', 'wp-webhooks' ),
				'parameter'         => $parameter,
				'returns'           => $returns,
				'returns_code'      => $returns_code,
				'short_description' => __( 'Describe the payload a WP Webhooks trigger sends and the settings its webhook URLs can have.', 'wp-webhooks' ),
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

			$guard = WPWHPRO()->management->guard( 'wpwh_describe_trigger', $response_body );
			if( $guard !== true ){
				return $guard;
			}

			$return_args = array(
				'success' => false,
				'msg'     => '',
				'data'    => array(),
			);

			$trigger_slug = sanitize_text_field( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'trigger_slug' ) );

			if( empty( $trigger_slug ) ){
				$return_args['msg'] = __( 'Please set the trigger_slug argument as it is required.', 'wp-webhooks' );
				return $return_args;
			}

			//get_triggers( $slug ) expects an integration slug, so the trigger is looked up in the full list
			$triggers = WPWHPRO()->integrations->get_triggers();

			if( ! isset( $triggers[ $trigger_slug ] ) || ! is_array( $triggers[ $trigger_slug ] ) ){
				$return_args['msg'] = __( 'The requested trigger could not be found. Use wpwh_list_triggers to see the available triggers.', 'wp-webhooks' );
				return $return_args;
			}

			$trigger = $triggers[ $trigger_slug ];

			$payload_fields = array();
			if( isset( $trigger['parameter'] ) && is_array( $trigger['parameter'] ) ){
				foreach( $trigger['parameter'] as $field_key => $field ){
					$payload_fields[ $field_key ] = ( is_array( $field ) && isset( $field['short_description'] ) ) ? wp_strip_all_tags( $field['short_description'] ) : '';
				}
			}

			$return_args['success'] = true;
			$return_args['msg']     = __( 'The trigger has been described.', 'wp-webhooks' );
			$return_args['data']    = array_merge( WPWHPRO()->management->get_trigger_summary( $trigger ), array(
				'payload_fields'    => $payload_fields,
				'payload_example'   => isset( $trigger['returns_code'] ) ? WPWHPRO()->management->redact( $trigger['returns_code'] ) : array(),
				'endpoint_settings' => WPWHPRO()->management->get_endpoint_settings( 'trigger', $trigger ),
			) );

			WPWHPRO()->management->log_call( 'wpwh_describe_trigger', array(
				'success'     => true,
				'msg'         => __( 'The trigger has been described.', 'wp-webhooks' ),
				'object_type' => 'trigger',
				'object_id'   => $trigger_slug,
			) );

			return $return_args;

		}

	}

endif; // End if class_exists check.
