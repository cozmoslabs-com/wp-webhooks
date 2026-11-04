<?php
if ( ! class_exists( 'WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_list_webhooks' ) ) :

	/**
	 * Load the wpwh_list_webhooks action
	 *
	 * @since 3.5.1
	 * @author Ironikus <info@ironikus.com>
	 */
	class WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_list_webhooks {
        // PHP 8.2 compatibility requires the declaration of all properties
        public $details;

	public function get_details(){

			$parameter = array(
				'type' => array(
					'type'              => 'select',
					'choices'           => array(
						'all'     => array( 'label' => __( 'All', 'wp-webhooks' ) ),
						'action'  => array( 'label' => __( 'Action URLs (receive data)', 'wp-webhooks' ) ),
						'trigger' => array( 'label' => __( 'Trigger URLs (send data)', 'wp-webhooks' ) ),
					),
					'default_value'     => 'all',
					'short_description' => __( 'Optionally return only action URLs or only trigger URLs. Default: all.', 'wp-webhooks' ),
				),
				'group' => array(
					'short_description' => __( 'Optionally return only the URLs of one trigger, e.g. post_create. Action URLs are not bound to an action, they can call every action.', 'wp-webhooks' ),
				),
				'status' => array(
					'type'              => 'select',
					'choices'           => array(
						'active'   => array( 'label' => __( 'Active', 'wp-webhooks' ) ),
						'inactive' => array( 'label' => __( 'Inactive', 'wp-webhooks' ) ),
					),
					'short_description' => __( 'Optionally return only active or only inactive URLs.', 'wp-webhooks' ),
				),
				'limit' => array(
					'type'              => 'integer',
					'short_description' => __( 'Optionally limit the number of returned URLs. Default 50, maximum 200.', 'wp-webhooks' ),
				),
				'offset' => array(
					'type'              => 'integer',
					'short_description' => __( 'Optionally skip a number of matching URLs before returning results.', 'wp-webhooks' ),
				),
			);

			$returns = array(
				'success' => array( 'short_description' => __( '(Bool) True if the webhook URLs were listed successfully, false if not.', 'wp-webhooks' ) ),
				'msg'     => array( 'short_description' => __( '(string) A message with more information about the current request.', 'wp-webhooks' ) ),
				'data'    => array( 'short_description' => __( '(array) The matching webhook URLs together with the pagination details. API keys, secrets and target URLs are never returned.', 'wp-webhooks' ) ),
			);

			$returns_code = array(
				'success' => true,
				'msg'     => 'Webhook URLs have been retrieved.',
				'data'    => array(
					'total'    => 1,
					'count'    => 1,
					'limit'    => 50,
					'offset'   => 0,
					'webhooks' => array(
						array(
							'type'                => 'trigger',
							'url_name'            => 'my-crm',
							'group'               => 'post_create',
							'status'              => 'active',
							'date_created'        => '2026-10-27 09:00:00',
							'has_credentials'     => true,
							'target_host'         => 'crm.example.com',
							'configured_settings' => array( 'wpwhpro_trigger_authentication' ),
						),
					),
				),
			);

			return array(
				'action'            => 'wpwh_list_webhooks',
				'name'              => __( 'List webhook URLs', 'wp-webhooks' ),
				'sentence'          => __( 'list the webhook URLs configured on this site', 'wp-webhooks' ),
				'parameter'         => $parameter,
				'returns'           => $returns,
				'returns_code'      => $returns_code,
				'short_description' => __( 'List the action and trigger webhook URLs configured on this site. API keys, secrets and target URLs are never returned.', 'wp-webhooks' ),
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

			$guard = WPWHPRO()->management->guard( 'wpwh_list_webhooks', $response_body );
			if( $guard !== true ){
				return $guard;
			}

			$return_args = array(
				'success' => false,
				'msg'     => '',
				'data'    => array(
					'webhooks' => array(),
				),
			);

			$type        = sanitize_title( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'type' ) );
			$group       = sanitize_text_field( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'group' ) );
			$status      = sanitize_title( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'status' ) );
			$pagination  = WPWHPRO()->management->get_pagination_args( $response_body );

			$types = array( 'action', 'trigger' );
			if( in_array( $type, $types, true ) ){
				$types = array( $type );
			}

			$matching = array();
			foreach( $types as $hook_type ){
				foreach( $this->get_webhook_summaries( $hook_type ) as $webhook ){
					if( ! empty( $group ) && $webhook['group'] !== $group ){
						continue;
					}

					if( ! empty( $status ) && $webhook['status'] !== $status ){
						continue;
					}

					$matching[] = $webhook;
				}
			}

			$webhooks = array_slice( $matching, $pagination['offset'], $pagination['limit'] );

			$return_args['success'] = true;
			$return_args['msg']     = __( 'Webhook URLs have been retrieved.', 'wp-webhooks' );
			$return_args['data']    = array(
				'total'    => count( $matching ),
				'count'    => count( $webhooks ),
				'limit'    => $pagination['limit'],
				'offset'   => $pagination['offset'],
				'webhooks' => $webhooks,
			);

			WPWHPRO()->management->log_call( 'wpwh_list_webhooks', array(
				'success' => true,
				'msg'     => sprintf( __( '%d webhook URLs returned.', 'wp-webhooks' ), count( $webhooks ) ),
			) );

			return $return_args;

		}

		/**
		 * Summarise every saved URL of one type, without any credential or target URL.
		 *
		 * Action URLs are stored without a group, trigger URLs per trigger. URL names
		 * reserved for Flows are left out, like in the Receive Data tab.
		 *
		 * @param string $type action or trigger
		 *
		 * @return array
		 */
		private function get_webhook_summaries( $type ){
			$summaries = array();

			foreach( WPWHPRO()->webhook->get_hooks( $type ) as $key => $data ){
				if( ! is_array( $data ) ){
					continue;
				}

				if( $type === 'action' ){
					if( ! WPWHPRO()->management->is_flow_url_name( $key ) ){
						$summaries[] = WPWHPRO()->management->get_webhook_summary( $type, '', $key, $data );
					}
					continue;
				}

				foreach( $data as $url_name => $webhook ){
					if( is_array( $webhook ) && ! WPWHPRO()->management->is_flow_url_name( $url_name ) ){
						$summaries[] = WPWHPRO()->management->get_webhook_summary( $type, $key, $url_name, $webhook );
					}
				}
			}

			return $summaries;
		}

	}

endif; // End if class_exists check.
