<?php
if ( ! class_exists( 'WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_create_webhook_url' ) ) :

	/**
	 * Load the wpwh_create_webhook_url action
	 *
	 * @since 3.5.1
	 * @author Ironikus <info@ironikus.com>
	 */
	class WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_create_webhook_url {
        // PHP 8.2 compatibility requires the declaration of all properties
        public $details;

	public function get_details(){

			$parameter = array(
				'type' => array(
					'required'          => true,
					'type'              => 'select',
					'choices'           => array(
						'action'  => array( 'label' => __( 'Action URL (receives data)', 'wp-webhooks' ) ),
						'trigger' => array( 'label' => __( 'Trigger URL (sends data)', 'wp-webhooks' ) ),
					),
					'short_description' => __( 'Whether to create a URL that receives data for actions, or a URL that a trigger sends data to. An action URL can call every action.', 'wp-webhooks' ),
				),
				'group' => array(
					'short_description' => __( 'Required for trigger URLs: the trigger the URL belongs to, e.g. post_create. Use wpwh_list_triggers to find it. Not used for action URLs.', 'wp-webhooks' ),
				),
				'url_name' => array(
					'short_description' => __( 'Optionally set a unique name for the URL, e.g. my-crm. If not set, a name is generated.', 'wp-webhooks' ),
				),
				'webhook_url' => array(
					'short_description' => __( 'Required for trigger URLs: the public http or https URL the trigger sends its data to. Internal addresses such as localhost or private networks are refused.', 'wp-webhooks' ),
				),
			);

			$returns = array(
				'success' => array( 'short_description' => __( '(Bool) True if the webhook URL was created successfully, false if not.', 'wp-webhooks' ) ),
				'msg'     => array( 'short_description' => __( '(string) A message with more information about the current request.', 'wp-webhooks' ) ),
				'data'    => array( 'short_description' => __( '(array) The created webhook URL, always inactive, and the admin page where a human can review and activate it. API keys and secrets are never returned.', 'wp-webhooks' ) ),
			);

			$returns_code = array(
				'success' => true,
				'msg'     => 'The webhook URL has been created as inactive. A human needs to review and activate it here: https://example.com/wp-admin/admin.php?page=wp-webhooks-pro&wpwhprovrs=send-data&wpwh-trigger=post_create',
				'data'    => array(
					'type'                => 'trigger',
					'url_name'            => 'my-crm',
					'group'               => 'post_create',
					'status'              => 'inactive',
					'date_created'        => '2026-10-29 09:00:00',
					'has_credentials'     => false,
					'target_host'         => 'crm.example.com',
					'configured_settings' => array( 'wpwhpro_trigger_payload_policy_mode' ),
					'admin_url'           => 'https://example.com/wp-admin/admin.php?page=wp-webhooks-pro&wpwhprovrs=send-data&wpwh-trigger=post_create',
				),
			);

			return array(
				'action'            => 'wpwh_create_webhook_url',
				'name'              => __( 'Create webhook URL', 'wp-webhooks' ),
				'sentence'          => __( 'create an inactive action URL or trigger URL', 'wp-webhooks' ),
				'parameter'         => $parameter,
				'returns'           => $returns,
				'returns_code'      => $returns_code,
				'short_description' => __( 'Create an action URL or a webhook URL for a trigger. The URL is always created as inactive, so it only works once a human activates it.', 'wp-webhooks' ),
				'description'       => WPWHPRO()->management->get_action_description(),
				'integration'       => 'wp-webhooks',
				'premium'           => false,
				'annotations'       => array(
					'readonly'    => false,
					//Only adds an inactive URL, nothing existing is changed
					'destructive' => false,
					'management'  => true,
				),
			);

		}

		public function execute( $return_data, $response_body ){

			$management = WPWHPRO()->management;

			$guard = $management->guard( 'wpwh_create_webhook_url', $response_body );
			if( $guard !== true ){
				return $guard;
			}

			$type        = sanitize_title( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'type' ) );
			$group       = sanitize_text_field( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'group' ) );
			$url_name    = trim( (string) WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'url_name' ) );
			$webhook_url = WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'webhook_url' );

			if( ! in_array( $type, array( 'action', 'trigger' ), true ) ){
				return $management->get_error_response( 'wpwh_create_webhook_url', __( 'Please set the type argument to action or trigger.', 'wp-webhooks' ) );
			}

			//Action URLs are not bound to an action, they can call every action
			if( $type === 'action' ){
				$group = '';
			} else {
				if( empty( $group ) ){
					return $management->get_error_response( 'wpwh_create_webhook_url', __( 'Please set the group argument as it is required for trigger URLs.', 'wp-webhooks' ) );
				}

				$triggers = WPWHPRO()->integrations->get_triggers();

				if( ! isset( $triggers[ $group ] ) || ! is_array( $triggers[ $group ] ) ){
					return $management->get_error_response( 'wpwh_create_webhook_url', __( 'The trigger could not be found. Use wpwh_list_triggers to see the available triggers.', 'wp-webhooks' ) );
				}

				//The Send Data tab offers no URL for these either
				if( ! empty( $triggers[ $group ]['premium'] ) ){
					return $management->get_error_response( 'wpwh_create_webhook_url', __( 'This trigger is only available in WP Webhooks Pro.', 'wp-webhooks' ) );
				}
			}

			//Same naming as the Receive Data and Send Data tabs
			if( $url_name !== '' ){
				$url_name = sanitize_title( $url_name );

				if( empty( $url_name ) ){
					return $management->get_error_response( 'wpwh_create_webhook_url', __( 'The url_name argument is not valid. Please use letters, numbers and dashes.', 'wp-webhooks' ) );
				}
			} else {
				$url_name = strtotime( date( 'Y-n-d H:i:s' ) ) . 999 . rand( 10, 9999 );
			}

			$log_args = array(
				'object_type' => 'webhook',
				'object_id'   => ( $type === 'trigger' ) ? $type . '/' . $group . '/' . $url_name : $type . '/' . $url_name,
			);

			if( $management->is_flow_url_name( $url_name ) ){
				return $management->get_error_response( 'wpwh_create_webhook_url', __( 'URL names starting with wpwh-flow- are reserved for internal use. Please use a different url_name.', 'wp-webhooks' ), $log_args );
			}

			if( $management->get_webhook( $type, $group, $url_name ) !== null ){
				return $management->get_error_response( 'wpwh_create_webhook_url', __( 'A webhook URL with this url_name already exists. Please use a different url_name.', 'wp-webhooks' ), $log_args );
			}

			$args = array(
				//Agents draft, humans activate
				'status'     => 'inactive',
				//Only these drafts can be changed or deleted by the management actions
				'created_by' => WP_Webhooks_Pro_Management::DRAFT_VALUE,
			);

			if( $type === 'trigger' ){
				$args['group']       = $group;
				$args['webhook_url'] = $management->sanitize_target_url( $webhook_url );

				if( empty( $args['webhook_url'] ) ){
					return $management->get_error_response( 'wpwh_create_webhook_url', __( 'Please set the webhook_url argument to a public http or https URL, as trigger URLs require it. Internal addresses (e.g. localhost, private networks or 169.254.169.254), hosts that can not be resolved and ports other than 80, 443 and 8080 are refused.', 'wp-webhooks' ), $log_args );
				}

				//Same safe default as the Send Data tab, so a new URL never sends credentials
				$args['settings'] = WPWHPRO()->payload_policy->get_seed_settings();
			}

			if( ! WPWHPRO()->webhook->create( $url_name, $type, $args ) ){
				//create() validates the target with wp_http_validate_url(), which also refuses hosts that do not resolve
				$msg = ( $type === 'trigger' )
					? __( 'The webhook URL could not be created. WordPress did not accept the webhook_url, e.g. because its host can not be resolved.', 'wp-webhooks' )
					: __( 'An error occurred while creating the webhook URL.', 'wp-webhooks' );

				return $management->get_error_response( 'wpwh_create_webhook_url', $msg, $log_args );
			}

			$admin_url = WPWHPRO()->webhook->get_endpoint_admin_url( $type, $group );
			$webhook   = $management->get_webhook( $type, $group, $url_name );

			if( $type === 'action' ){
				$msg = sprintf( __( 'The action URL has been created as inactive. Once activated, it can call every action of this site with its API key. A human needs to review and activate it here: %s', 'wp-webhooks' ), $admin_url );
			} else {
				$msg = sprintf( __( 'The webhook URL has been created as inactive. A human needs to review and activate it here: %s', 'wp-webhooks' ), $admin_url );
			}

			$management->log_call( 'wpwh_create_webhook_url', array_merge( $log_args, array(
				'success' => true,
				'msg'     => __( 'The webhook URL has been created as inactive.', 'wp-webhooks' ),
			) ) );

			return array(
				'success' => true,
				'msg'     => $msg,
				'data'    => array_merge(
					$management->get_webhook_summary( $type, $group, $url_name, is_array( $webhook ) ? $webhook : array() ),
					array( 'admin_url' => $admin_url )
				),
			);

		}

	}

endif; // End if class_exists check.
