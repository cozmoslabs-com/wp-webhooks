<?php

/**
 * WP_Webhooks_Pro_Management Class
 *
 * Shared safety layer for the management actions: the actions that let
 * AI agents inspect and draft the WP Webhooks configuration.
 *
 * @since 3.5.1
 */
class WP_Webhooks_Pro_Management {

	const OPTION_ENABLED = 'wpwhpro_allow_management_abilities';
	const REDACTED_VALUE = '[redacted]';

	/**
	 * Key and value that mark the webhook URLs drafted by the management actions.
	 *
	 * Agents may only change or delete what carries it, see is_agent_draft().
	 */
	const DRAFT_KEY   = 'created_by';
	const DRAFT_VALUE = 'management';

	/**
	 * Webhook URL settings agents may never change: who an endpoint runs as,
	 * secrets, credentials, and the protections of outgoing requests.
	 *
	 * The authentication templates hold credentials a human filled in, so an agent
	 * choosing one could send them to a URL it controls.
	 */
	const PROTECTED_SETTINGS = array(
		'wpwhpro_abilities_run_as_user',
		'wpwhpro_abilities_allow_destructive',
		'wpwhpro_action_access_token',
		'wpwhpro_action_authentication',
		'wpwhpro_trigger_authentication',
		'wpwhpro_trigger_allow_unsafe_urls',
		'wpwhpro_trigger_allow_unverified_ssl',
		'wpwhpro_trigger_payload_policy_mode',
		'wpwhpro_trigger_payload_policy_fields',
		'wpwhpro_trigger_payload_policy_patterns',
	);

	/**
	 * Setting field types agents can set through wpwh_update_webhook_url.
	 */
	const EDITABLE_SETTING_TYPES = array( 'checkbox', 'select', 'radio', 'text', 'textarea' );

	/**
	 * Key segments that mark a value as sensitive in endpoint configurations.
	 *
	 * Complements WP_Webhooks_Pro_Payload_Policy::is_sensitive_key(), which covers
	 * user data (password, token, secret, api_key, ...) but not request credentials.
	 */
	const SENSITIVE_KEY_SEGMENTS = array(
		'apikey',
		'auth',
		'authorization',
		'bearer',
		'cookie',
		'credential',
		'credentials',
		'pwd',
		'signature',
	);

	/**
	 * Check whether management actions are allowed on this site.
	 *
	 * Deliberately not filterable: the gate must only change through the settings page.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return get_option( self::OPTION_ENABLED ) === 'yes';
	}

	/**
	 * Check whether an action is a management action.
	 *
	 * Reads the declaration from get_details() directly, so the
	 * wpwhpro/abilities/action_annotation filter cannot remove the flag.
	 *
	 * @param array $action
	 *
	 * @return bool
	 */
	public function is_management_action( $action ) {
		return is_array( $action ) && ! empty( $action['annotations']['management'] );
	}

	/**
	 * Whether a webhook URL was drafted by the management actions.
	 *
	 * Only these drafts may be changed or deleted by agents. A URL a human
	 * created, or paused, never carries the marker. The marker goes away once a
	 * human changes the URL in the admin, see get_takeover_args().
	 *
	 * @param array $data The stored webhook URL data.
	 *
	 * @return bool
	 */
	public function is_agent_draft( $data ) {
		$data = (array) $data;

		return isset( $data[ self::DRAFT_KEY ] ) && $data[ self::DRAFT_KEY ] === self::DRAFT_VALUE;
	}

	/**
	 * Arguments for WP_Webhooks_Pro_Webhook::update() that hand a draft of the management actions over to a human.
	 *
	 * Used by every human change of a URL in the admin: the status, the settings and Send Demo.
	 * Once a human configured or tested a draft, agents can no longer change it, e.g. send it
	 * to another host after a human chose an authentication template.
	 *
	 * @param array|null $webhook The stored webhook URL data.
	 *
	 * @return array Empty if the URL is not a draft of the management actions.
	 */
	public function get_takeover_args( $webhook ) {
		return $this->is_agent_draft( $webhook ) ? array( self::DRAFT_KEY => '' ) : array();
	}

	/**
	 * Description of the management actions for the Receive Data tab, which expects a string.
	 *
	 * @return string
	 */
	public function get_action_description() {
		return __( 'This is a management action: it lets AI agents inspect or draft the WP Webhooks configuration. It only works while "Allow management abilities" is active within the settings, and the user it runs for needs the WP Webhooks admin capability. Anything it creates stays inactive until a person reviews and activates it. To call it through an action URL, choose a user within "Ability action settings" below.', 'wp-webhooks' );
	}

	/**
	 * Run the checks every management action needs before doing anything.
	 *
	 * @param string $action_slug
	 * @param array  $response_body
	 *
	 * @return true|array True if the call may proceed, otherwise the error response.
	 */
	public function guard( $action_slug, $response_body = array() ) {
		$msg = '';

		if( ! $this->is_enabled() ){
			$msg = __( 'Management abilities are disabled on this site. An administrator can enable them within the WP Webhooks settings.', 'wp-webhooks' );
		} else {
			$user_id = $this->resolve_user_id( $action_slug );

			if( empty( $user_id ) ){
				$msg = __( 'Management actions require a WordPress user. Please choose a user within the "Execute as user" setting of this action in "Receive Data".', 'wp-webhooks' );
			} elseif( ! user_can( $user_id, $this->get_capability( $action_slug ) ) ){
				$msg = __( 'The current user is not allowed to run management actions.', 'wp-webhooks' );
			}
		}

		if( ! empty( $msg ) ){
			return $this->get_error_response( $action_slug, $msg );
		}

		return true;
	}

	/**
	 * Log a refused management call and return its error response.
	 *
	 * @param string $action_slug
	 * @param string $msg
	 * @param array  $log_args Optional object_type and object_id for the log, see log_call().
	 *
	 * @return array
	 */
	public function get_error_response( $action_slug, $msg, $log_args = array() ) {
		$this->log_call( $action_slug, array_merge( $log_args, array(
			'success' => false,
			'msg'     => $msg,
		) ) );

		return array(
			'success' => false,
			'msg'     => $msg,
			'data'    => array(),
		);
	}

	/**
	 * Resolve the WordPress user a management call runs for.
	 *
	 * Webhook URLs have no logged-in user and are not bound to an action, so the
	 * "Execute as user" setting of the called management action is used. Everywhere
	 * else (REST, MCP) the authenticated user is used. The request method is not
	 * used to tell the two apart because it comes from the client.
	 *
	 * @param string $action_slug
	 *
	 * @return int The user ID, or 0 if no valid user is available.
	 */
	public function resolve_user_id( $action_slug ) {
		$current_webhook = WPWHPRO()->webhook->get_current_webhook_action();

		if( ! empty( $current_webhook ) ){
			//Deliberately not run through the wpwhpro/abilities/run_as_user_id filter: management needs an explicit user
			$user_id = WPWHPRO()->abilities->get_endpoint_run_as_user_id( $action_slug );
		} else {
			$user_id = get_current_user_id();
		}

		if( empty( $user_id ) || ! get_user_by( 'id', $user_id ) ){
			return 0;
		}

		return $user_id;
	}

	/**
	 * Return the capability required for a management action.
	 *
	 * @param string $action_slug
	 *
	 * @return string
	 */
	public function get_capability( $action_slug ) {
		return WPWHPRO()->settings->get_admin_cap( 'wpwhpro-management-' . $action_slug );
	}

	/**
	 * Report a management call.
	 *
	 * The free version has no logs table: the call is passed on to custom code
	 * and, with the debug mode on, written to the debug.log file.
	 *
	 * @param string $action_slug
	 * @param array  $args {
	 *     @type bool   $success
	 *     @type string $msg
	 *     @type string $object_type Type of the created or changed object, e.g. webhook.
	 *     @type mixed  $object_id
	 * }
	 *
	 * @return void
	 */
	public function log_call( $action_slug, $args = array() ) {
		$current_webhook = WPWHPRO()->webhook->get_current_webhook_action();

		$management_data = array(
			'user_id'     => $this->resolve_user_id( $action_slug ),
			'success'     => ! empty( $args['success'] ),
			'msg'         => isset( $args['msg'] ) ? $args['msg'] : '',
			'object_type' => isset( $args['object_type'] ) ? $args['object_type'] : '',
			'object_id'   => isset( $args['object_id'] ) ? $args['object_id'] : '',
		);

		WPWHPRO()->helpers->log_issue( sprintf(
			'%s management action %s called through %s from %s: %s',
			WPWH_NAME,
			$action_slug,
			! empty( $current_webhook ) ? 'a webhook URL' : 'the Abilities API',
			//Not helpers->get_current_ip(), which trusts headers like X-Forwarded-For that any caller can set
			isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
			wp_json_encode( $management_data )
		) );

		do_action( 'wpwhpro/management/log_call', $action_slug, $management_data );
	}

	/**
	 * Replace the values of sensitive keys, recursively.
	 *
	 * @param mixed $data
	 *
	 * @return mixed
	 */
	public function redact( $data ) {
		if( is_object( $data ) ){
			$data = json_decode( wp_json_encode( $data ), true );
		}

		if( ! is_array( $data ) ){
			return $data;
		}

		foreach( $data as $key => $value ){
			if( is_string( $key ) && $this->is_sensitive_key( $key ) ){
				$data[ $key ] = self::REDACTED_VALUE;
			} else {
				$data[ $key ] = $this->redact( $value );
			}
		}

		return $data;
	}

	/**
	 * Check whether a key name points to a sensitive value.
	 *
	 * Uses the payload policy patterns first, then the request credential
	 * segments that only matter for endpoint configurations.
	 *
	 * @param string $key
	 *
	 * @return bool
	 */
	public function is_sensitive_key( $key ) {
		//accessToken -> access_token, so the camelCase variants match the same patterns
		$normalized = strtolower( preg_replace( '/([a-z])([A-Z])/', '$1_$2', $key ) );

		if( WPWHPRO()->payload_policy->is_sensitive_key( $normalized ) ){
			return true;
		}

		$segments = preg_split( '/[^a-z0-9]+/', $normalized, -1, PREG_SPLIT_NO_EMPTY );

		if( $normalized === 'key' ){
			return true;
		}

		//api_key, private_key, access_key, license_key
		if( in_array( 'key', $segments, true ) && count( array_intersect( $segments, array( 'api', 'private', 'access', 'license' ) ) ) > 0 ){
			return true;
		}

		$sensitive_segments = apply_filters( 'wpwhpro/management/sensitive_key_segments', self::SENSITIVE_KEY_SEGMENTS );

		return count( array_intersect( $segments, $sensitive_segments ) ) > 0;
	}

	/**
	 * Return the short, agent-facing summary of a WP Webhooks action.
	 *
	 * @param array $action
	 *
	 * @return array
	 */
	public function get_action_summary( $action ) {
		$annotation  = WPWHPRO()->abilities->get_action_annotation( $action );
		$slug        = isset( $action['action'] ) ? $action['action'] : '';
		$integration = isset( $action['integration'] ) ? $action['integration'] : '';
		$details     = WPWHPRO()->integrations->get_details( $integration );

		return array(
			'action'             => $slug,
			'name'               => isset( $action['name'] ) ? wp_strip_all_tags( $action['name'] ) : $slug,
			'integration'        => $integration,
			'integration_name'   => isset( $details['name'] ) ? wp_strip_all_tags( $details['name'] ) : $integration,
			'short_description'  => isset( $action['short_description'] ) ? wp_strip_all_tags( $action['short_description'] ) : '',
			'premium'            => ! empty( $action['premium'] ),
			'management'         => $this->is_management_action( $action ),
			'exposed_as_ability' => WPWHPRO()->abilities->is_action_exposed( $slug ),
			'annotations'        => array(
				'readonly'    => ! empty( $annotation['readonly'] ),
				'destructive' => ! empty( $annotation['destructive'] ),
			),
		);
	}

	/**
	 * Return the short, agent-facing summary of a WP Webhooks trigger.
	 *
	 * @param array $trigger
	 *
	 * @return array
	 */
	public function get_trigger_summary( $trigger ) {
		$slug        = isset( $trigger['trigger'] ) ? $trigger['trigger'] : '';
		$integration = isset( $trigger['integration'] ) ? $trigger['integration'] : '';
		$details     = WPWHPRO()->integrations->get_details( $integration );

		return array(
			'trigger'           => $slug,
			'name'              => isset( $trigger['name'] ) ? wp_strip_all_tags( $trigger['name'] ) : $slug,
			'integration'       => $integration,
			'integration_name'  => isset( $details['name'] ) ? wp_strip_all_tags( $details['name'] ) : $integration,
			'short_description' => isset( $trigger['short_description'] ) ? wp_strip_all_tags( $trigger['short_description'] ) : '',
			//Premium triggers are only available in WP Webhooks Pro
			'premium'           => ! empty( $trigger['premium'] ),
		);
	}

	/**
	 * Decode a JSON argument of a management action, which webhook requests send as a string.
	 *
	 * Invalid JSON, an empty string or a JSON value that is no array or object returns false,
	 * so it is refused as invalid input instead of being treated as "not given".
	 *
	 * @param mixed $value
	 *
	 * @return array|false
	 */
	public function decode_json_argument( $value ) {
		if( is_string( $value ) && WPWHPRO()->helpers->is_json( $value ) ){
			$value = json_decode( $value, true );
		}

		return is_array( $value ) ? $value : false;
	}

	/**
	 * Whether agents may change a webhook URL setting.
	 *
	 * @param string $setting_id
	 * @param array  $setting    The setting definition.
	 *
	 * @return bool
	 */
	public function is_editable_setting( $setting_id, $setting ) {
		if( in_array( $setting_id, self::PROTECTED_SETTINGS, true ) || ! empty( $setting['deprecated'] ) ){
			return false;
		}

		//Catches secrets of settings added by integrations or custom code
		if( $this->is_sensitive_key( $setting_id ) ){
			return false;
		}

		$type = isset( $setting['type'] ) ? $setting['type'] : 'text';

		return in_array( $type, self::EDITABLE_SETTING_TYPES, true );
	}

	/**
	 * Validate the settings an agent wants to change on a webhook URL.
	 *
	 * Only the given settings are validated. An empty value (null, '' or false)
	 * removes the setting, so its default applies again.
	 *
	 * @param array $definitions Output of get_endpoint_setting_definitions().
	 * @param array $input       Setting ID => new value.
	 *
	 * @return array {
	 *     @type array $set    Setting ID => sanitized value.
	 *     @type array $remove Setting IDs to remove.
	 *     @type array $errors Setting ID => error message.
	 * }
	 */
	public function sanitize_endpoint_settings( $definitions, $input ) {
		$result = array(
			'set'    => array(),
			'remove' => array(),
			'errors' => array(),
		);

		foreach( $input as $setting_id => $value ){
			$setting_id = (string) $setting_id;

			if( ! isset( $definitions[ $setting_id ] ) || ! is_array( $definitions[ $setting_id ] ) ){
				$result['errors'][ $setting_id ] = __( 'This setting does not exist for this action or trigger.', 'wp-webhooks' );
				continue;
			}

			$setting = $definitions[ $setting_id ];

			if( ! $this->is_editable_setting( $setting_id, $setting ) ){
				$result['errors'][ $setting_id ] = __( 'This setting can only be changed by a human within the WP Webhooks admin.', 'wp-webhooks' );
				continue;
			}

			if( $value === null || $value === '' || $value === false || $value === array() ){
				$result['remove'][] = $setting_id;
				continue;
			}

			$type = isset( $setting['type'] ) ? $setting['type'] : 'text';

			switch( $type ){
				case 'checkbox':
					$flag = is_bool( $value ) ? $value : in_array( strtolower( (string) $value ), array( '1', 'yes', 'true', 'on' ), true );

					if( $flag ){
						//Stored like the admin form does, the runtime compares (int) $value === 1
						$result['set'][ $setting_id ] = '1';
					} else {
						$result['remove'][] = $setting_id;
					}
					break;

				case 'select':
				case 'radio':
					$multiple = ( $type === 'select' && ! empty( $setting['multiple'] ) );
					$values   = is_array( $value ) ? array_values( $value ) : array( $value );

					if( ! $multiple && count( $values ) > 1 ){
						$result['errors'][ $setting_id ] = __( 'This setting accepts only one value.', 'wp-webhooks' );
						break;
					}

					$values = array_map( 'sanitize_text_field', array_map( 'strval', array_filter( $values, 'is_scalar' ) ) );
					$valid  = $this->get_valid_choices( $setting, $values );
					$wrong  = array_diff( $values, $valid );

					if( ! empty( $wrong ) || empty( $values ) ){
						$msg = sprintf( __( 'Not an available choice: %s.', 'wp-webhooks' ), implode( ', ', $wrong ) );

						//The lists are short, so the agent gets them to correct the call
						if( ! empty( $setting['choices'] ) && is_array( $setting['choices'] ) ){
							$msg .= ' ' . sprintf( __( 'Available choices: %s.', 'wp-webhooks' ), implode( ', ', array_map( 'strval', array_keys( $setting['choices'] ) ) ) );
						}

						$result['errors'][ $setting_id ] = $msg;
						break;
					}

					$result['set'][ $setting_id ] = $multiple ? $values : $values[0];
					break;

				case 'textarea':
					if( ! is_scalar( $value ) ){
						$result['errors'][ $setting_id ] = __( 'This setting accepts only text.', 'wp-webhooks' );
						break;
					}

					$result['set'][ $setting_id ] = sanitize_textarea_field( (string) $value );
					break;

				default:
					if( ! is_scalar( $value ) ){
						$result['errors'][ $setting_id ] = __( 'This setting accepts only text.', 'wp-webhooks' );
						break;
					}

					$result['set'][ $setting_id ] = sanitize_text_field( (string) $value );
					break;
			}
		}

		return $result;
	}

	/**
	 * Return which of the given values are available choices of a select setting.
	 *
	 * @param array $setting The setting definition, with the choices of get_endpoint_setting_definitions().
	 * @param array $values
	 *
	 * @return array The valid values.
	 */
	private function get_valid_choices( $setting, $values ) {
		$choices = ( isset( $setting['choices'] ) && is_array( $setting['choices'] ) ) ? array_map( 'strval', array_keys( $setting['choices'] ) ) : array();

		return array_values( array_intersect( $values, $choices ) );
	}

	/**
	 * Validate the URL a trigger sends its data to.
	 *
	 * Only http and https URLs WordPress considers safe are accepted: internal
	 * targets (localhost, private networks, cloud metadata such as
	 * 169.254.169.254), hosts that can not be resolved and ports other than
	 * 80, 443 and 8080 are refused, so an agent can not draft a URL that
	 * reaches into the server's network.
	 *
	 * @param string $url
	 *
	 * @return string The sanitized URL, or an empty string if it is not valid.
	 */
	public function sanitize_target_url( $url ) {
		$url    = trim( (string) $url );
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );

		//Also keeps out the internal "wpwhflow" value sanitize_trigger_webhook_url() accepts
		if( ! in_array( strtolower( (string) $scheme ), array( 'http', 'https' ), true ) ){
			return '';
		}

		//Same check as the Send Data tab, it runs wp_http_validate_url()
		$url = WPWHPRO()->webhook->sanitize_trigger_webhook_url( $url );

		if( $url === '' || $this->is_internal_target_url( $url ) ){
			return '';
		}

		return $url;
	}

	/**
	 * Whether a URL points to a private or reserved address.
	 *
	 * wp_http_validate_url() only refuses link-local and cloud metadata
	 * addresses since later WordPress versions, so this covers the older ones.
	 * Same exceptions as there: the site's own host and the hosts allowed
	 * through the http_request_host_is_external filter.
	 *
	 * @param string $url A URL that passed wp_http_validate_url().
	 *
	 * @return bool
	 */
	private function is_internal_target_url( $url ) {
		$host      = trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' );
		$home_host = wp_parse_url( get_option( 'home' ), PHP_URL_HOST );

		if( $home_host && strtolower( $home_host ) === strtolower( $host ) ){
			return false;
		}

		$ip = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : gethostbyname( $host );

		if( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ){
			return false;
		}

		return ! apply_filters( 'http_request_host_is_external', false, $host, $url );
	}

	/**
	 * Find the webhook URL an agent wants to change or delete.
	 *
	 * Reads type, group and url_name from the request and refuses reserved Flow
	 * URL names, active URLs and URLs a human created or changed: agents only change the
	 * inactive drafts they created, see is_agent_draft(). Action URLs have no
	 * group, they can call every action.
	 *
	 * @param string $action_slug   The management action, for the log.
	 * @param array  $response_body
	 *
	 * @return array {
	 *     @type array|null $error     The error response if the URL can not be used, otherwise null.
	 *     @type string     $type
	 *     @type string     $group     Empty for action URLs.
	 *     @type string     $url_name
	 *     @type array      $webhook   The stored webhook URL data.
	 *     @type string     $admin_url Where a human manages the URL.
	 *     @type array      $log_args  object_type and object_id for log_call().
	 * }
	 */
	public function get_inactive_webhook( $action_slug, $response_body ) {
		$result = array(
			'error'     => null,
			'type'      => sanitize_title( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'type' ) ),
			'group'     => sanitize_text_field( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'group' ) ),
			'url_name'  => sanitize_title( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'url_name' ) ),
			'webhook'   => array(),
			'admin_url' => '',
			'log_args'  => array(),
		);

		$type     = $result['type'];
		$url_name = $result['url_name'];

		if( ! in_array( $type, array( 'action', 'trigger' ), true ) ){
			$result['error'] = $this->get_error_response( $action_slug, __( 'Please set the type argument to action or trigger.', 'wp-webhooks' ) );
			return $result;
		}

		if( $type === 'action' ){
			$result['group'] = '';
		}

		$group = $result['group'];

		if( empty( $url_name ) || ( $type === 'trigger' && empty( $group ) ) ){
			$result['error'] = $this->get_error_response( $action_slug, __( 'Please set the url_name argument and, for trigger URLs, the group argument as they are required.', 'wp-webhooks' ) );
			return $result;
		}

		$result['log_args'] = array(
			'object_type' => 'webhook',
			'object_id'   => ( $type === 'trigger' ) ? $type . '/' . $group . '/' . $url_name : $type . '/' . $url_name,
		);
		$result['admin_url'] = WPWHPRO()->webhook->get_endpoint_admin_url( $type, $group );

		if( $this->is_flow_url_name( $url_name ) ){
			$result['error'] = $this->get_error_response( $action_slug, __( 'This webhook URL name is reserved for internal use and can not be managed by an ability.', 'wp-webhooks' ), $result['log_args'] );
			return $result;
		}

		$webhook = $this->get_webhook( $type, $group, $url_name );

		if( empty( $webhook ) || ! is_array( $webhook ) ){
			$result['error'] = $this->get_error_response( $action_slug, __( 'The webhook URL could not be found. Use wpwh_list_webhooks to see the available URLs.', 'wp-webhooks' ), $result['log_args'] );
			return $result;
		}

		$result['webhook'] = $webhook;

		//The runtime only blocks URLs whose status is "inactive", so a missing status means active (D2, D8)
		if( ! isset( $result['webhook']['status'] ) || $result['webhook']['status'] !== 'inactive' ){
			$result['error'] = $this->get_error_response( $action_slug, sprintf( __( 'This webhook URL is active, so it can not be changed or deleted by an ability. A human can deactivate it here first: %s', 'wp-webhooks' ), $result['admin_url'] ), $result['log_args'] );
			return $result;
		}

		//An inactive URL can also be one a human paused or changed, agents only change their own untouched drafts
		if( ! $this->is_agent_draft( $result['webhook'] ) ){
			$result['error'] = $this->get_error_response( $action_slug, sprintf( __( 'This webhook URL was not created by an ability or a human changed it since, so it can only be changed or deleted by a human: %s', 'wp-webhooks' ), $result['admin_url'] ), $result['log_args'] );
		}

		return $result;
	}

	/**
	 * Return a saved webhook URL.
	 *
	 * Reads the full list: get_hooks() with a URL name does not check whether it exists.
	 *
	 * @param string $type     action or trigger
	 * @param string $group    The trigger, empty for action URLs.
	 * @param string $url_name
	 *
	 * @return array|null
	 */
	public function get_webhook( $type, $group, $url_name ) {
		$hooks = WPWHPRO()->webhook->get_hooks( $type );

		if( $type === 'trigger' ){
			return isset( $hooks[ $group ][ $url_name ] ) ? $hooks[ $group ][ $url_name ] : null;
		}

		return isset( $hooks[ $url_name ] ) ? $hooks[ $url_name ] : null;
	}

	/**
	 * Whether a webhook URL name uses the prefix reserved for Flows.
	 *
	 * Flows are only available in WP Webhooks Pro, but the Receive Data tab
	 * reserves the prefix in the free version as well.
	 *
	 * @param string $url_name
	 *
	 * @return bool
	 */
	public function is_flow_url_name( $url_name ) {
		return strpos( (string) $url_name, 'wpwh-flow-' ) === 0;
	}

	/**
	 * Return the short, agent-facing summary of a saved webhook URL, without any credential or target URL.
	 *
	 * @param string $type     action or trigger
	 * @param string $group    The trigger the URL belongs to, empty for action URLs.
	 * @param string $url_name
	 * @param array  $webhook  The stored webhook URL data.
	 *
	 * @return array
	 */
	public function get_webhook_summary( $type, $group, $url_name, $webhook ){
		$configured_settings = array();
		if( isset( $webhook['settings'] ) && is_array( $webhook['settings'] ) ){
			foreach( $webhook['settings'] as $setting_id => $setting_value ){
				if( $setting_value !== '' && $setting_value !== null && $setting_value !== array() ){
					$configured_settings[] = $setting_id;
				}
			}
		}

		$target_host = '';
		if( $type === 'trigger' && ! empty( $webhook['webhook_url'] ) ){
			$target_host = (string) wp_parse_url( $webhook['webhook_url'], PHP_URL_HOST );
		}

		return array(
			'type'                => $type,
			'url_name'            => (string) $url_name,
			//Action URLs can call every action, so they have no group
			'group'               => ( $type === 'trigger' ) ? (string) $group : null,
			//The runtime only blocks URLs whose status is "inactive", so a missing status means active
			'status'              => ( isset( $webhook['status'] ) && $webhook['status'] === 'inactive' ) ? 'inactive' : 'active',
			'date_created'        => isset( $webhook['date_created'] ) ? $webhook['date_created'] : '',
			//Trigger URLs carry credentials only through an authentication template, the free version stores no signing secret
			'has_credentials'     => ( $type === 'trigger' ) ? ! empty( $webhook['settings']['wpwhpro_trigger_authentication'] ) : ! empty( $webhook['api_key'] ),
			'target_host'         => $target_host,
			'configured_settings' => $configured_settings,
		);
	}

	/**
	 * Return the full definitions of the settings a webhook URL of an action or trigger can have.
	 *
	 * Uses the same sources as the Receive Data and Send Data tabs.
	 *
	 * @param string $type       action or trigger
	 * @param array  $definition The trigger metadata. Action URLs are not bound to an action, so it is not used for them.
	 *
	 * @return array Setting definitions keyed by setting ID.
	 */
	public function get_endpoint_setting_definitions( $type, $definition = array() ) {
		$settings = array();

		if( $type === 'trigger' ){
			if( isset( $definition['settings']['data'] ) && is_array( $definition['settings']['data'] ) ){
				$settings = $definition['settings']['data'];
			}

			if( isset( $definition['settings']['load_default_settings'] ) && $definition['settings']['load_default_settings'] === true ){
				$settings = array_merge( $settings, (array) WPWHPRO()->settings->get_default_trigger_settings() );
			}

			$settings = array_merge( $settings, (array) WPWHPRO()->settings->get_required_trigger_settings() );
		} else {
			$settings = (array) WPWHPRO()->settings->get_required_action_settings();
		}

		//The authentication template choices are not filled in: agents can not set a template (PROTECTED_SETTINGS)
		return $settings;
	}

	/**
	 * List the settings a webhook URL of an action or trigger can have, without values or choices.
	 *
	 * @param string $type       action or trigger
	 * @param array  $definition The trigger metadata, not used for action URLs.
	 *
	 * @return array
	 */
	public function get_endpoint_settings( $type, $definition = array() ) {
		$settings = $this->get_endpoint_setting_definitions( $type, $definition );

		$output = array();
		foreach( $settings as $setting_id => $setting ){
			if( ! is_array( $setting ) ){
				continue;
			}

			$output[] = array(
				'id'          => isset( $setting['id'] ) ? $setting['id'] : $setting_id,
				'label'       => isset( $setting['label'] ) ? wp_strip_all_tags( $setting['label'] ) : $setting_id,
				'type'        => isset( $setting['type'] ) ? $setting['type'] : 'text',
				'description' => isset( $setting['description'] ) ? wp_strip_all_tags( $setting['description'] ) : '',
				//Whether wpwh_update_webhook_url can change it
				'editable'    => $this->is_editable_setting( $setting_id, $setting ),
			);
		}

		return $output;
	}

	/**
	 * Filter summaries by the integration and search arguments of a request, then paginate them.
	 *
	 * @param array $summaries     Summaries, e.g. the output of get_action_summary().
	 * @param array $response_body
	 * @param array $search_keys   Summary keys the search argument is matched against.
	 *
	 * @return array Array with the keys total, count, limit, offset and items.
	 */
	public function filter_and_paginate( $summaries, $response_body, $search_keys ) {
		$integration = sanitize_title( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'integration' ) );
		$search      = strtolower( sanitize_text_field( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'search' ) ) );
		$pagination  = $this->get_pagination_args( $response_body );

		$matching = array();
		foreach( $summaries as $summary ){
			if( ! empty( $integration ) && ( ! isset( $summary['integration'] ) || $summary['integration'] !== $integration ) ){
				continue;
			}

			if( ! empty( $search ) ){
				$haystack = strtolower( implode( ' ', array_intersect_key( $summary, array_flip( $search_keys ) ) ) );
				if( strpos( $haystack, $search ) === false ){
					continue;
				}
			}

			$matching[] = $summary;
		}

		$items = array_slice( $matching, $pagination['offset'], $pagination['limit'] );

		return array(
			'total'  => count( $matching ),
			'count'  => count( $items ),
			'limit'  => $pagination['limit'],
			'offset' => $pagination['offset'],
			'items'  => $items,
		);
	}

	/**
	 * Read and clamp the pagination arguments of a management request.
	 *
	 * @param array $response_body
	 * @param int   $default_limit
	 * @param int   $max_limit
	 *
	 * @return array Array with the keys limit and offset.
	 */
	public function get_pagination_args( $response_body, $default_limit = 50, $max_limit = 200 ) {
		$limit  = absint( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'limit' ) );
		$offset = absint( WPWHPRO()->helpers->validate_request_value( $response_body['content'], 'offset' ) );

		if( empty( $limit ) ){
			$limit = $default_limit;
		}

		return array(
			'limit'  => min( $limit, $max_limit ),
			'offset' => $offset,
		);
	}

}
