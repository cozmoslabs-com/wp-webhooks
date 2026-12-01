<?php
if ( ! class_exists( 'WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_update_webhook_url' ) ) :

	/**
	 * Load the wpwh_update_webhook_url action
	 *
	 * @since 3.5.1
	 * @author Ironikus <info@ironikus.com>
	 */
	class WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_update_webhook_url {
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
					'short_description' => __( 'The type of the webhook URL, as returned by wpwh_list_webhooks.', 'wp-webhooks' ),
				),
				'group' => array(
					'short_description' => __( 'Required for trigger URLs: the trigger the URL belongs to, e.g. post_create, as returned by wpwh_list_webhooks. Not used for action URLs.', 'wp-webhooks' ),
				),
				'url_name' => array(
					'required'          => true,
					'short_description' => __( 'The name of the webhook URL, as returned by wpwh_list_webhooks.', 'wp-webhooks' ),
				),
				'webhook_url' => array(
					'short_description' => __( 'Trigger URLs only: optionally set a new public http or https URL the trigger sends its data to. Internal addresses such as localhost or private networks are refused.', 'wp-webhooks' ),
				),
				'settings' => array(
					'type'              => 'object',
					'short_description' => __( 'Optionally set the settings to change, as a JSON object of setting ID and value, e.g. {"wpwhpro_trigger_request_method":"PUT","wpwhpro_post_create_trigger_on_post_type":["post","page"]}. Settings that are not given stay as they are, an empty value resets a setting. Use wpwh_describe_action or wpwh_describe_trigger to see the settings and which ones are editable.', 'wp-webhooks' ),
				),
			);

			$returns = array(
				'success' => array( 'short_description' => __( '(Bool) True if the webhook URL was updated successfully, false if not.', 'wp-webhooks' ) ),
				'msg'     => array( 'short_description' => __( '(string) A message with more information about the current request.', 'wp-webhooks' ) ),
				'data'    => array( 'short_description' => __( '(array) The updated webhook URL, the changed and reset settings, and the admin page where a human can review and activate it. On invalid settings, the error of every setting. API keys and secrets are never returned.', 'wp-webhooks' ) ),
			);

			$returns_code = array(
				'success' => true,
				'msg'     => 'The webhook URL has been updated and is still inactive. A human needs to review and activate it here: https://example.com/wp-admin/admin.php?page=wp-webhooks-pro&wpwhprovrs=send-data&wpwh-trigger=post_create',
				'data'    => array(
					'type'                => 'trigger',
					'url_name'            => 'my-crm',
					'group'               => 'post_create',
					'status'              => 'inactive',
					'date_created'        => '2026-10-29 09:00:00',
					'has_credentials'     => true,
					'target_host'         => 'crm.example.com',
					'configured_settings' => array( 'wpwhpro_trigger_request_method', 'wpwhpro_post_create_trigger_on_post_type' ),
					'admin_url'           => 'https://example.com/wp-admin/admin.php?page=wp-webhooks-pro&wpwhprovrs=send-data&wpwh-trigger=post_create',
					'webhook_url_changed' => false,
					'changed_settings'    => array( 'wpwhpro_trigger_request_method', 'wpwhpro_post_create_trigger_on_post_type' ),
					'reset_settings'      => array(),
				),
			);

			return array(
				'action'            => 'wpwh_update_webhook_url',
				'name'              => __( 'Update webhook URL', 'wp-webhooks' ),
				'sentence'          => __( 'change the settings of an inactive webhook URL', 'wp-webhooks' ),
				'parameter'         => $parameter,
				'returns'           => $returns,
				'returns_code'      => $returns_code,
				'short_description' => __( 'Change the target URL or the settings of an inactive webhook URL created with wpwh_create_webhook_url. Active URLs and URLs a human created or changed are refused. Authentication templates and other credentials can only be set by a human.', 'wp-webhooks' ),
				'description'       => WPWHPRO()->management->get_action_description(),
				'integration'       => 'wp-webhooks',
				'premium'           => false,
				'annotations'       => array(
					'readonly'    => false,
					'destructive' => true,
					'management'  => true,
				),
			);

		}

		public function execute( $return_data, $response_body ){

			$management = WPWHPRO()->management;

			$guard = $management->guard( 'wpwh_update_webhook_url', $response_body );
			if( $guard !== true ){
				return $guard;
			}

			$found = $management->get_inactive_webhook( 'wpwh_update_webhook_url', $response_body );
			if( $found['error'] !== null ){
				return $found['error'];
			}

			$type      = $found['type'];
			$group     = $found['group'];
			$url_name  = $found['url_name'];
			$webhook   = $found['webhook'];
			$admin_url = $found['admin_url'];
			$log_args  = $found['log_args'];

			$webhook_url = WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'webhook_url' );
			$settings    = WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'settings' );

			$has_webhook_url = ( $webhook_url !== false && $webhook_url !== '' );
			$has_settings    = ( $settings !== false && $settings !== '' );

			if( ! $has_webhook_url && ! $has_settings ){
				return $management->get_error_response( 'wpwh_update_webhook_url', __( 'Nothing to update. Please set the webhook_url or the settings argument.', 'wp-webhooks' ), $log_args );
			}

			$args = array();

			if( $has_webhook_url ){
				if( $type !== 'trigger' ){
					return $management->get_error_response( 'wpwh_update_webhook_url', __( 'Only trigger URLs have a webhook_url.', 'wp-webhooks' ), $log_args );
				}

				$args['webhook_url'] = $management->sanitize_target_url( $webhook_url );

				if( empty( $args['webhook_url'] ) ){
					return $management->get_error_response( 'wpwh_update_webhook_url', __( 'Please set the webhook_url argument to a public http or https URL. Internal addresses (e.g. localhost, private networks or 169.254.169.254), hosts that can not be resolved and ports other than 80, 443 and 8080 are refused.', 'wp-webhooks' ), $log_args );
				}
			}

			$changes = array(
				'set'    => array(),
				'remove' => array(),
				'errors' => array(),
			);

			$current_settings = ( isset( $webhook['settings'] ) && is_array( $webhook['settings'] ) ) ? $webhook['settings'] : array();

			if( $has_settings ){
				$settings = $management->decode_json_argument( $settings );

				if( empty( $settings ) || isset( $settings[0] ) ){
					return $management->get_error_response( 'wpwh_update_webhook_url', __( 'Please set the settings argument to a JSON object of setting ID and value.', 'wp-webhooks' ), $log_args );
				}

				//Action URLs are not bound to an action, every action URL has the same settings
				$triggers   = ( $type === 'trigger' ) ? WPWHPRO()->integrations->get_triggers() : array();
				$definition = isset( $triggers[ $group ] ) ? $triggers[ $group ] : array();

				$changes = $management->sanitize_endpoint_settings( $management->get_endpoint_setting_definitions( $type, $definition ), $settings );

				//All or nothing, so the agent never leaves a half-applied configuration
				if( ! empty( $changes['errors'] ) ){
					$error = $management->get_error_response( 'wpwh_update_webhook_url', __( 'Some settings are not valid, nothing was changed.', 'wp-webhooks' ), $log_args );
					$error['data']['errors'] = $changes['errors'];

					return $error;
				}

				$args['settings'] = array_diff_key( array_merge( $current_settings, $changes['set'] ), array_flip( $changes['remove'] ) );
			}

			//Only what really differs, a retry or a value the URL already has changes nothing
			$url_changed      = isset( $args['webhook_url'] ) && ( ! isset( $webhook['webhook_url'] ) || $webhook['webhook_url'] !== $args['webhook_url'] );
			$changed_settings = array();
			foreach( $changes['set'] as $setting_id => $value ){
				if( ! isset( $current_settings[ $setting_id ] ) || $current_settings[ $setting_id ] != $value ){
					$changed_settings[] = $setting_id;
				}
			}
			$reset_settings = array_values( array_intersect( $changes['remove'], array_keys( $current_settings ) ) );

			//update() returns false when nothing changes (update_option()), so it is only called when something does
			if( $url_changed || ! empty( $changed_settings ) || ! empty( $reset_settings ) ){
				//Never passes the status, so the URL stays inactive
				if( ! WPWHPRO()->webhook->update( $url_name, $type, $group, $args ) ){
					//update() validates a new target with wp_http_validate_url(), which also refuses hosts that do not resolve
					$msg = $url_changed
						? __( 'The webhook URL could not be updated. WordPress did not accept the webhook_url, e.g. because its host can not be resolved.', 'wp-webhooks' )
						: __( 'An error occurred while updating the webhook URL.', 'wp-webhooks' );

					return $management->get_error_response( 'wpwh_update_webhook_url', $msg, $log_args );
				}
			}

			$webhook = $management->get_webhook( $type, $group, $url_name );
			$msg     = sprintf( __( 'The webhook URL has been updated and is still inactive. A human needs to review and activate it here: %s', 'wp-webhooks' ), $admin_url );

			$management->log_call( 'wpwh_update_webhook_url', array_merge( $log_args, array(
				'success' => true,
				'msg'     => __( 'The webhook URL has been updated.', 'wp-webhooks' ),
			) ) );

			return array(
				'success' => true,
				'msg'     => $msg,
				'data'    => array_merge(
					$management->get_webhook_summary( $type, $group, $url_name, is_array( $webhook ) ? $webhook : array() ),
					array(
						'admin_url'           => $admin_url,
						'webhook_url_changed' => $url_changed,
						'changed_settings'    => $changed_settings,
						'reset_settings'      => $reset_settings,
					)
				),
			);

		}

	}

endif; // End if class_exists check.
