<?php
if ( ! class_exists( 'WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_create_auth_template' ) ) :

	/**
	 * Load the wpwh_create_auth_template action
	 *
	 * @since 3.5.1
	 * @author Ironikus <info@ironikus.com>
	 */
	class WP_Webhooks_Integrations_wp_webhooks_Actions_wpwh_create_auth_template {
        // PHP 8.2 compatibility requires the declaration of all properties
        public $details;

	public function get_details(){

			$auth_types = array();
			foreach( WPWHPRO()->settings->get_authentication_methods() as $auth_type => $auth_method ){
				$auth_types[ $auth_type ] = array( 'label' => isset( $auth_method['name'] ) ? $auth_method['name'] : $auth_type );
			}

			$parameter = array(
				'name' => array(
					'required'          => true,
					'short_description' => __( 'The name of the template, e.g. my-crm-api-key. It is saved in lowercase with dashes.', 'wp-webhooks' ),
				),
				'auth_type' => array(
					'required'          => true,
					'type'              => 'select',
					'choices'           => $auth_types,
					'short_description' => __( 'The authentication type of the template, e.g. api_key, bearer_token or basic_auth.', 'wp-webhooks' ),
				),
			);

			$returns = array(
				'success' => array( 'short_description' => __( '(Bool) True if the template was created successfully, false if not.', 'wp-webhooks' ) ),
				'msg'     => array( 'short_description' => __( '(string) A message with more information about the current request.', 'wp-webhooks' ) ),
				'data'    => array( 'short_description' => __( '(array) The created template, the fields a human needs to fill in and where. Credentials are never accepted or returned.', 'wp-webhooks' ) ),
			);

			$returns_code = array(
				'success' => true,
				'msg'     => 'The authentication template has been created without credentials. A human needs to fill in its fields here: https://example.com/wp-admin/admin.php?page=wp-webhooks-pro&wpwhprovrs=authentication',
				'data'    => array(
					'id'                   => 3,
					'name'                 => 'my-crm-api-key',
					'auth_type'            => 'api_key',
					'auth_type_name'       => 'API Key',
					'requires_human_input' => true,
					'fields'               => array(
						array( 'id' => 'wpwhpro_auth_api_key_key', 'label' => 'Key' ),
						array( 'id' => 'wpwhpro_auth_api_key_value', 'label' => 'Value' ),
						array( 'id' => 'wpwhpro_auth_api_key_add_to', 'label' => 'Add to' ),
					),
					'admin_url'            => 'https://example.com/wp-admin/admin.php?page=wp-webhooks-pro&wpwhprovrs=authentication',
				),
			);

			return array(
				'action'            => 'wpwh_create_auth_template',
				'name'              => __( 'Create authentication template', 'wp-webhooks' ),
				'sentence'          => __( 'create an empty authentication template for a human to fill in', 'wp-webhooks' ),
				'parameter'         => $parameter,
				'returns'           => $returns,
				'returns_code'      => $returns_code,
				'short_description' => __( 'Create an authentication template without credentials. A human fills in the credentials within the Authentication tab and chooses the template on the webhook URLs that need it, agents can not set it. Action URLs accept only api_key and basic_auth templates.', 'wp-webhooks' ),
				'description'       => WPWHPRO()->management->get_action_description(),
				'integration'       => 'wp-webhooks',
				'premium'           => false,
				'annotations'       => array(
					'readonly'    => false,
					//Only adds an empty template, nothing existing is changed
					'destructive' => false,
					'management'  => true,
				),
			);

		}

		public function execute( $return_data, $response_body ){

			$management = WPWHPRO()->management;

			$guard = $management->guard( 'wpwh_create_auth_template', $response_body );
			if( $guard !== true ){
				return $guard;
			}

			//Same sanitizing as the Authentication tab
			$name      = sanitize_title( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'name' ) );
			$auth_type = sanitize_title( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'auth_type' ) );

			if( empty( $name ) ){
				return $management->get_error_response( 'wpwh_create_auth_template', __( 'Please set the name argument as it is required. Use letters, numbers and dashes.', 'wp-webhooks' ) );
			}

			$auth_methods = WPWHPRO()->settings->get_authentication_methods();

			if( empty( $auth_type ) || ! isset( $auth_methods[ $auth_type ] ) ){
				return $management->get_error_response( 'wpwh_create_auth_template', sprintf( __( 'Please set the auth_type argument to one of: %s.', 'wp-webhooks' ), implode( ', ', array_keys( $auth_methods ) ) ) );
			}

			$log_args = array(
				'object_type' => 'auth_template',
				'object_id'   => $name,
			);

			//The Authentication tab allows duplicates, but agents get one template per name so they can find it again
			//Uncached: add_template() does not refresh the cache, so a second call within the same request would miss it
			foreach( (array) WPWHPRO()->auth->get_auth_templates( 'all', false ) as $template ){
				if( is_object( $template ) && isset( $template->name ) && $template->name === $name ){
					return $management->get_error_response( 'wpwh_create_auth_template', sprintf( __( 'An authentication template with this name already exists (ID %d). Please use a different name.', 'wp-webhooks' ), $template->id ), $log_args );
				}
			}

			//No template data: credentials never pass through an agent (D5)
			$template_id = WPWHPRO()->auth->add_template( $name, $auth_type );

			if( empty( $template_id ) ){
				return $management->get_error_response( 'wpwh_create_auth_template', __( 'An error occurred while creating the authentication template.', 'wp-webhooks' ), $log_args );
			}

			$log_args['object_id'] = $template_id;

			$fields = array();
			if( isset( $auth_methods[ $auth_type ]['fields'] ) && is_array( $auth_methods[ $auth_type ]['fields'] ) ){
				foreach( $auth_methods[ $auth_type ]['fields'] as $field_id => $field ){
					$fields[] = array(
						'id'    => $field_id,
						'label' => ( is_array( $field ) && isset( $field['label'] ) ) ? wp_strip_all_tags( $field['label'] ) : $field_id,
					);
				}
			}

			$admin_url = WPWHPRO()->auth->get_admin_url();

			$management->log_call( 'wpwh_create_auth_template', array_merge( $log_args, array(
				'success' => true,
				'msg'     => __( 'The authentication template has been created without credentials.', 'wp-webhooks' ),
			) ) );

			return array(
				'success' => true,
				'msg'     => sprintf( __( 'The authentication template has been created without credentials. A human needs to fill in its fields here: %s', 'wp-webhooks' ), $admin_url ),
				'data'    => array(
					'id'                   => $template_id,
					'name'                 => $name,
					'auth_type'            => $auth_type,
					'auth_type_name'       => isset( $auth_methods[ $auth_type ]['name'] ) ? wp_strip_all_tags( $auth_methods[ $auth_type ]['name'] ) : $auth_type,
					'requires_human_input' => true,
					'fields'               => $fields,
					'admin_url'            => $admin_url,
				),
			);

		}

	}

endif; // End if class_exists check.
