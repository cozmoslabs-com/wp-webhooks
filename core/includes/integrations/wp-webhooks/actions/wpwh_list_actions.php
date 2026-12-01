<?php
if ( ! class_exists( 'WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_list_actions' ) ) :

	/**
	 * Load the wpwh_list_actions action
	 *
	 * @since 3.5.1
	 * @author Ironikus <info@ironikus.com>
	 */
	class WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_list_actions {
        // PHP 8.2 compatibility requires the declaration of all properties
        public $details;

	public function get_details(){

			$parameter = array(
				'integration' => array(
					'short_description' => __( 'Optionally return only the actions of one integration. Use the integration slug, e.g. wordpress or woocommerce.', 'wp-webhooks' ),
				),
				'search' => array(
					'short_description' => __( 'Optionally return only actions whose slug, name or description contains this text.', 'wp-webhooks' ),
				),
				'limit' => array(
					'type'              => 'integer',
					'short_description' => __( 'Optionally limit the number of returned actions. Default 50, maximum 200.', 'wp-webhooks' ),
				),
				'offset' => array(
					'type'              => 'integer',
					'short_description' => __( 'Optionally skip a number of matching actions before returning results.', 'wp-webhooks' ),
				),
			);

			$returns = array(
				'success' => array( 'short_description' => __( '(Bool) True if the actions were listed successfully, false if not.', 'wp-webhooks' ) ),
				'msg'     => array( 'short_description' => __( '(string) A message with more information about the current request.', 'wp-webhooks' ) ),
				'data'    => array( 'short_description' => __( '(array) The matching WP Webhooks actions together with the pagination details.', 'wp-webhooks' ) ),
			);

			$returns_code = array(
				'success' => true,
				'msg'     => 'Actions have been retrieved.',
				'data'    => array(
					'total'   => 1,
					'count'   => 1,
					'limit'   => 50,
					'offset'  => 0,
					'actions' => array(
						array(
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
						),
					),
				),
			);

			return array(
				'action'            => 'wpwh_list_actions',
				'name'              => __( 'List WP Webhooks actions', 'wp-webhooks' ),
				'sentence'          => __( 'list the WP Webhooks actions available on this site', 'wp-webhooks' ),
				'parameter'         => $parameter,
				'returns'           => $returns,
				'returns_code'      => $returns_code,
				'short_description' => __( 'List the WP Webhooks actions available on this site, optionally filtered by integration or text.', 'wp-webhooks' ),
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

			$guard = WPWHPRO()->management->guard( 'wpwh_list_actions', $response_body );
			if( $guard !== true ){
				return $guard;
			}

			$return_args = array(
				'success' => false,
				'msg'     => '',
				'data'    => array(
					'actions' => array(),
				),
			);

			$summaries = array();
			foreach( WPWHPRO()->integrations->get_actions() as $action ){
				if( is_array( $action ) && ! empty( $action['action'] ) ){
					$summaries[] = WPWHPRO()->management->get_action_summary( $action );
				}
			}

			$result = WPWHPRO()->management->filter_and_paginate( $summaries, $response_body, array( 'action', 'name', 'short_description' ) );

			$return_args['success'] = true;
			$return_args['msg']     = __( 'Actions have been retrieved.', 'wp-webhooks' );
			$return_args['data']    = array(
				'total'   => $result['total'],
				'count'   => $result['count'],
				'limit'   => $result['limit'],
				'offset'  => $result['offset'],
				'actions' => $result['items'],
			);

			WPWHPRO()->management->log_call( 'wpwh_list_actions', array(
				'success' => true,
				'msg'     => sprintf( __( '%d actions returned.', 'wp-webhooks' ), $result['count'] ),
			) );

			return $return_args;

		}

	}

endif; // End if class_exists check.
