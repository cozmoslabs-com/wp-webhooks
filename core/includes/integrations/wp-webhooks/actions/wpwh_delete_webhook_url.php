<?php
if ( ! class_exists( 'WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_delete_webhook_url' ) ) :

	/**
	 * Load the wpwh_delete_webhook_url action
	 *
	 * @since 3.5.1
	 * @author Ironikus <info@ironikus.com>
	 */
	class WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_delete_webhook_url {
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
			);

			$returns = array(
				'success' => array( 'short_description' => __( '(Bool) True if the webhook URL was deleted successfully, false if not.', 'wp-webhooks' ) ),
				'msg'     => array( 'short_description' => __( '(string) A message with more information about the current request.', 'wp-webhooks' ) ),
				'data'    => array( 'short_description' => __( '(array) The deleted webhook URL. API keys and secrets are never returned.', 'wp-webhooks' ) ),
			);

			$returns_code = array(
				'success' => true,
				'msg'     => 'The webhook URL has been deleted.',
				'data'    => array(
					'type'                => 'trigger',
					'url_name'            => 'my-crm',
					'group'               => 'post_create',
					'status'              => 'inactive',
					'date_created'        => '2026-10-29 09:00:00',
					'has_credentials'     => true,
					'target_host'         => 'crm.example.com',
					'configured_settings' => array( 'wpwhpro_trigger_request_method' ),
				),
			);

			return array(
				'action'            => 'wpwh_delete_webhook_url',
				'name'              => __( 'Delete webhook URL', 'wp-webhooks' ),
				'sentence'          => __( 'delete an inactive webhook URL', 'wp-webhooks' ),
				'parameter'         => $parameter,
				'returns'           => $returns,
				'returns_code'      => $returns_code,
				'short_description' => __( 'Delete an inactive webhook URL created with wpwh_create_webhook_url. Active URLs and URLs a human created or changed are refused.', 'wp-webhooks' ),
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

			$guard = $management->guard( 'wpwh_delete_webhook_url', $response_body );
			if( $guard !== true ){
				return $guard;
			}

			$found = $management->get_inactive_webhook( 'wpwh_delete_webhook_url', $response_body );
			if( $found['error'] !== null ){
				return $found['error'];
			}

			if( ! WPWHPRO()->webhook->unset_hooks( $found['url_name'], $found['type'], $found['group'] ) ){
				return $management->get_error_response( 'wpwh_delete_webhook_url', __( 'An error occurred while deleting the webhook URL.', 'wp-webhooks' ), $found['log_args'] );
			}

			$management->log_call( 'wpwh_delete_webhook_url', array_merge( $found['log_args'], array(
				'success' => true,
				'msg'     => __( 'The webhook URL has been deleted.', 'wp-webhooks' ),
			) ) );

			return array(
				'success' => true,
				'msg'     => __( 'The webhook URL has been deleted.', 'wp-webhooks' ),
				'data'    => $management->get_webhook_summary( $found['type'], $found['group'], $found['url_name'], $found['webhook'] ),
			);

		}

	}

endif; // End if class_exists check.
