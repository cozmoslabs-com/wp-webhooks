<?php

$webhooks                 = WPWHPRO()->webhook->get_hooks( 'action' );
$current_url              = WPWHPRO()->helpers->get_current_url(false);
$clear_form_url           = WPWHPRO()->helpers->get_current_url();
$action_nonce_data        = WPWHPRO()->settings->get_action_nonce();
$actions                  = WPWHPRO()->webhook->get_actions();
$authentication_templates = WPWHPRO()->auth->get_auth_templates();

if( ! empty( $actions ) ){
    usort($actions, function($a, $b) {
        $aname = isset( $a['name'] ) ? $a['name'] : '';
        $bname = isset( $b['name'] ) ? $b['name'] : '';
        return strcmp($aname, $bname);
    });
}

//Validate templates to only allow available features
$allowed_auth_methods = array(
    'api_key',
    'basic_auth',
);
foreach( $authentication_templates as $template_key => $template_data ){
    if( isset( $template_data->auth_type ) && ! in_array( $template_data->auth_type, $allowed_auth_methods ) ){
        unset( $authentication_templates[ $template_key ] );
    }
}

if( isset( $_POST['ironikus-webhook-action-name'] ) ){
    if ( check_admin_referer( $action_nonce_data['action'], $action_nonce_data['arg'] ) ) {
		$webhook_slug = str_replace( '§', '', $_POST['ironikus-webhook-action-name'] );
		$webhook_slug = sanitize_title( $webhook_slug );

        if( strpos( $webhook_slug, 'wpwh-flow-' ) !== FALSE && substr( $webhook_slug, 0, 10 ) === 'wpwh-flow-' ){
            echo WPWHPRO()->helpers->create_admin_notice( 'Please adjust your webhook name as this notation is reserved for internal use only.', 'warning', true );
        } else {
            if( ! isset( $webhooks[ $webhook_slug ] ) ){
                $check = WPWHPRO()->webhook->create( $webhook_slug, 'action' );
    
                if( $check ){
                    echo WPWHPRO()->helpers->create_admin_notice( 'The webhook URL has been added.', 'success', true );
                } else {
                    echo WPWHPRO()->helpers->create_admin_notice( 'Error while adding the webhook URL.', 'warning', true );
                }
    
                //Reload webhooks
                $webhooks = WPWHPRO()->webhook->get_hooks( 'action' );
            }
        }
		
	}
}

if( isset( $_POST['ironikus-ability-action-settings-action'] ) ){
    if ( check_admin_referer( $action_nonce_data['action'], $action_nonce_data['arg'] ) && current_user_can( WPWHPRO()->settings->get_admin_cap() ) ) {
        $ability_action = sanitize_title( wp_unslash( $_POST['ironikus-ability-action-settings-action'] ) );
        $ability_actions_with_settings = array( 'run_ability', 'list_abilities', 'describe_ability' );

        //Management actions have their own "Execute as user" setting, used when an action URL calls them
        foreach( $actions as $settings_action ){
            if( isset( $settings_action['action'] ) && WPWHPRO()->management->is_management_action( $settings_action ) ){
                $ability_actions_with_settings[] = $settings_action['action'];
            }
        }

        if( in_array( $ability_action, $ability_actions_with_settings, true ) ){
            $ability_action_settings = get_option( 'wpwhpro_abilities_consumer_action_settings', array() );
            $ability_action_settings = is_array( $ability_action_settings ) ? $ability_action_settings : array();

            $ability_action_settings[ $ability_action ] = array(
                'wpwhpro_abilities_run_as_user' => isset( $_POST['wpwhpro_abilities_run_as_user'] ) ? absint( $_POST['wpwhpro_abilities_run_as_user'] ) : 0,
            );

            if( $ability_action === 'run_ability' ){
                $ability_action_settings[ $ability_action ]['wpwhpro_abilities_allow_destructive'] = isset( $_POST['wpwhpro_abilities_allow_destructive'] ) ? 1 : 0;
            }

            update_option( 'wpwhpro_abilities_consumer_action_settings', $ability_action_settings, false );
            echo WPWHPRO()->helpers->create_admin_notice( 'The ability action settings have been saved.', 'success', true );
        }
    }
}

//Sort webhooks
$grouped_actions = array();
$grouped_actions_pro = array();
$ability_consumer_actions = array( 'run_ability', 'list_abilities', 'describe_ability' );
$ability_consumer_destructive_actions = array( 'run_ability' );
$ability_consumer_settings = get_option( 'wpwhpro_abilities_consumer_action_settings', array() );
$ability_consumer_settings = is_array( $ability_consumer_settings ) ? $ability_consumer_settings : array();
$management_settings_url = admin_url( 'admin.php?page=' . WPWHPRO()->settings->get_page_name() . '&wpwhprovrs=settings' );
$ability_consumer_user_choices = array(
    '0' => WPWHPRO()->helpers->translate( 'No user (anonymous)', 'wpwhpro-page-actions' ),
);

foreach( get_users( array( 'fields' => array( 'ID', 'user_login', 'user_email' ) ) ) as $ability_user ){
    $ability_user_label = ! empty( $ability_user->user_email ) ? $ability_user->user_email : $ability_user->user_login;
    $ability_consumer_user_choices[ (string) $ability_user->ID ] = $ability_user_label;
}

//IDs of the users that can run management actions, one query per capability instead of a check per user
$management_user_ids = array();

foreach( $actions as $identkey => $webhook_action ){
    $group = 'ungrouped';

    if( isset( $webhook_action['integration'] ) ){
        $group = $webhook_action['integration'];
    }

    if( isset( $webhook_action['premium'] ) && $webhook_action['premium'] ){
        if( ! isset( $grouped_actions_pro[ $group ] ) ){
            $grouped_actions_pro[ $group ] = array(
                $identkey => $webhook_action
            );
        } else {
            $grouped_actions_pro[ $group ][ $identkey ] = $webhook_action;
        }
    } else {
        if( ! isset( $grouped_actions[ $group ] ) ){
            $grouped_actions[ $group ] = array(
                $identkey => $webhook_action
            );
        } else {
            $grouped_actions[ $group ][ $identkey ] = $webhook_action;
        }
    }

}

//add ungroped elements at the end
if( isset( $grouped_actions['ungrouped'] ) ){
	$ungrouped_actions = $grouped_actions['ungrouped'];
	unset( $grouped_actions['ungrouped'] );
	$grouped_actions['ungrouped'] = $ungrouped_actions;
}

//Map premium actions
if( ! empty( $grouped_actions_pro ) ){
	foreach( $grouped_actions_pro as $gtpk => $gtpv ){
		if( isset( $grouped_actions[ $gtpk ] ) ){
			$grouped_actions[ $gtpk ] = array_merge( $grouped_actions[ $gtpk ], $gtpv );
		} else {
			$grouped_actions[ $gtpk ] = $gtpv;
		}
	}
}

$active_trigger = isset( $_GET['wpwh-action'] ) ? sanitize_text_field( $_GET['wpwh-action'] ) : 'create_user';

if ( empty( $active_trigger ) ) {
    $active_trigger = isset( $_GET['wpwh-trigger'] ) ? sanitize_text_field( $_GET['wpwh-trigger'] ) : 'create_user';
}

?>
<?php add_ThickBox(); ?>

<style>
.integration-pro {
    background-color: #ff8e6b;
    background: linear-gradient(
180deg
,#ff8e6b 0,#f1592a 100%);
    color: #fff;
    padding: 2px 10px;
    border-radius: 50px;
	margin-left:10px;
}
.wpwh-go-pro{
	background-color: rgba(42,157,143,0.1);
    padding: 1.5rem 1.875rem;
    border-radius: 8px;
    margin-top:20px;
}
</style>

<div class="wpwh-container">
  <div class="wpwh-title-area mb-5">
    <h2><?php echo sprintf( WPWHPRO()->helpers->translate( 'Receive Data On %s', 'wpwhpro-page-actions' ), WPWH_NAME ); ?></h2>
  </div>

  <nav>
    <div class="nav nav-tabs" id="nav-tab" role="tablist">
      <a class="nav-link active" id="nav-webhook-urls-tab" data-toggle="tab" href="#nav-webhook-urls" role="tab" aria-controls="nav-webhook-urls" aria-selected="true"><?php echo WPWHPRO()->helpers->translate( 'Webhooks URLs', 'wpwhpro-page-actions' ); ?></a>
      <a class="nav-link" id="nav-webhook-actions-tab" data-toggle="tab" href="#nav-webhook-actions" role="tab" aria-controls="nav-webhook-actions" aria-selected="false"><?php echo WPWHPRO()->helpers->translate( 'Webhooks Actions', 'wpwhpro-page-actions' ); ?></a>
    </div>
  </nav>

  <div class="tab-content" id="nav-tabContent">
    <div class="tab-pane fade show active" id="nav-webhook-urls" role="tabpanel" aria-labelledby="nav-webhook-urls-tab">
        <div class="wpwh-content">
            <p class="mb-4">
                <?php echo wp_kses_post( sprintf(WPWHPRO()->helpers->translate( 'Use the webhook URL down below to connect your external service with your site. This URL receives data from external endpoints and does certain actions on your WordPress site. Please note, that deleting the default main webhook creates automatically a new one. If you need more information, check out the installation and documentation by clicking <a class="text-secondary" href="%s" target="_blank" >here</a>.', 'wpwhpro-page-actions' ), 'https://wp-webhooks.com/docs/knowledge-base/how-to-use-wp-webhooks/') ); ?>
            </p>
        </div>
        <div class="wpwh-table-container" data-wpwh-webook-search>
          <div class="wpwh-table-header d-flex align-items-center justify-content-between">
            <h2 class="mb-0"><?php echo WPWHPRO()->helpers->translate( 'Webhook Action URLs', 'wpwhpro-page-actions' ); ?></h2>
            <div>
                <button class="wpwh-btn wpwh-btn--secondary" title="<?php echo WPWHPRO()->helpers->translate( 'Create Webhook URL', 'wpwhpro-page-actions' ); ?>" data-toggle="modal" data-target="#wpwhCreateActionModal">
                    <?php echo WPWHPRO()->helpers->translate( 'Create Webhook URL', 'wpwhpro-page-actions' ); ?>
                </button>
                <!-- <span data-tippy data-tippy-offset="[0, 20]" data-tippy-content="Search webhook name or URL and press enter"><input type="text" class="wpwh-form-input wpwh-webhook-search__input" placeholder="search webhook and press enter..." data-wpwh-webhook-search></span> -->
            </div>
          </div>
          <table class="wpwh-table wpwh-table--sm">
            <thead>
              <tr>
                <th></th>
                <th><?php echo WPWHPRO()->helpers->translate( 'Name', 'wpwhpro-page-actions' ); ?></th>
                <th><?php echo WPWHPRO()->helpers->translate( 'URL', 'wpwhpro-page-actions' ); ?></th>
                <th><?php echo WPWHPRO()->helpers->translate( 'API Key', 'wpwhpro-page-actions' ); ?></th>
                <th class="text-center"><?php echo WPWHPRO()->helpers->translate( 'Actions', 'wpwhpro-page-actions' ); ?></th>
              </tr>
            </thead>
            <tbody>
                <?php foreach( $webhooks as $webhook => $webhook_data ) :
                    $uid = $webhook;

                    if( strpos( $uid, 'wpwh-flow-' ) !== FALSE && substr( $uid, 0, 10 ) === 'wpwh-flow-' ){
                        continue;
                    }

                    //Map default action_attributes if available
                    $settings = array();
                    if( ! empty( $webhook_data['settings'] ) ){

                        if( isset( $webhook_data['settings']['data'] ) ){
                            $settings = (array) $webhook_data['settings']['data'];
                        }

                        if( isset( $webhook_data['settings']['load_default_settings'] ) && $webhook_data['settings']['load_default_settings'] === true ){
                            // $settings = array_merge( WPWHPRO()->settings->get_default_action_settings(), $settings );
                        }

                    }

                    //Map dynamic settings
                    $required_settings = WPWHPRO()->settings->get_required_action_settings();
                    foreach( $required_settings as $settings_ident => $settings_data ){

                        if( $settings_ident == 'wpwhpro_action_authentication' ){
                            if( ! empty( $authentication_templates ) ){
                                $required_settings[ $settings_ident ]['choices'] = array_replace( $required_settings[ $settings_ident ]['choices'], WPWHPRO()->auth->flatten_authentication_data( $authentication_templates ) );
                            } else {
                                unset( $required_settings[ $settings_ident ] ); //if empty
                            }
                        }

                    }

                    $settings = array_merge( $required_settings, $settings );

                    $status = 'active';
                    $status_name = 'Deactivate';
                    if( isset( $webhook_data['status'] ) && $webhook_data['status'] == 'inactive' ){
                        $status = 'inactive';
                        $status_name = 'Activate';
                    }

                    //webook_data api_key might not be set
                    if( ! isset( $webhook_data['api_key'] ) ){
                        $webhook_data['api_key'] = '';
                    }
                    ?>
                    <tr id="<?php echo esc_attr( 'webhook-action-' . $webhook ); ?>" class="<?php echo esc_attr( 'is-' . $status ); ?>" data-wpwh-webhook-search-name="<?php echo esc_attr( $webhook ); ?>" data-wpwh-webhook-search-url="<?php echo esc_attr( WPWHPRO()->webhook->built_url( $webhook, $webhook_data['api_key'] ) ); ?>">
                        <td class="align-middle wpwh-status-cell wpwh-status-cell--<?php echo esc_attr( $status ); ?>"><span data-tippy data-tippy-content="<?php echo esc_attr( WPWHPRO()->helpers->translate( $status, 'wpwhpro-page-actions' ) ); ?>"></span></td>
                        <td class="align-middle"><?php echo esc_html( $webhook ); ?></td>
                        <td>
                            <div class="wpwh-copy-wrapper" data-wpwh-tippy-content="<?php echo esc_attr( WPWHPRO()->helpers->translate( 'copied!', 'wpwhpro-page-actions' ) ); ?>"><input class="wpwh-form-input w-100" type="text" value="<?php echo esc_attr( WPWHPRO()->webhook->built_url( $webhook, $webhook_data['api_key'] ) ); ?>" readonly /></div>
                        </td>
                        <td>
                            <div class="wpwh-copy-wrapper" data-wpwh-tippy-content="<?php echo esc_attr( WPWHPRO()->helpers->translate( 'copied!', 'wpwhpro-page-actions' ) ); ?>"><input class="wpwh-form-input w-100" type="text" value="<?php echo esc_attr( $webhook_data['api_key'] ); ?>" readonly /></div>
                        </td>
                        <td class="py-0 align-middle text-center" style="width:100px;">
                            <div class="dropdown">
                            <button class="wpwh-btn wpwh-btn--link px-2 py-3 wpwh-dropdown-trigger" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <img src="<?php echo esc_url( WPWH_PLUGIN_URL . 'core/includes/assets/img/settings.svg' ); ?>" alt="Settings Icon">
                                <span class="sr-only"><?php echo WPWHPRO()->helpers->translate( 'Options', 'wpwhpro-page-actions' ); ?></span>
                            </button>
                            <div class="dropdown-menu">
                                <a
                                    href="#"
                                    class="dropdown-item"

                                    data-wpwh-event="delete"
                                    data-wpwh-event-type="receive"
                                    data-wpwh-event-element="<?php echo esc_attr( '#webhook-action-' . $webhook ); ?>"

                                    data-wpwh-webhook-slug="<?php echo esc_attr( $webhook ); ?>"
                                >
                                    <img src="<?php echo esc_url( WPWH_PLUGIN_URL . 'core/includes/assets/img/delete.svg' ); ?>" alt="Delete">
                                    <span><?php echo WPWHPRO()->helpers->translate( 'Delete', 'wpwhpro-page-actions' ); ?></span>
                                </a>
                                <a
                                    href="#"
                                    class="dropdown-item"

                                    data-wpwh-event="deactivate"
                                    data-wpwh-event-type="receive"
                                    data-wpwh-event-element="<?php echo esc_attr( '#webhook-action-' . $webhook ); ?>"

                                    data-wpwh-webhook-status="<?php echo esc_attr( $status ); ?>"
                                    data-wpwh-webhook-slug="<?php echo esc_attr( $webhook ); ?>"
                                >
                                    <img src="<?php echo esc_url( WPWH_PLUGIN_URL . 'core/includes/assets/img/deactivate.svg' ); ?>" alt="Deactivate" class="img-deactivate" <?php if ( $status === 'inactive' ): ?> style="display:none;" <?php endif; ?>>
                                    <img src="<?php echo esc_url( WPWH_PLUGIN_URL . 'core/includes/assets/img/activate.svg' ); ?>" alt="Activate" class="img-activate" <?php if ( $status === 'active' ): ?> style="display:none;" <?php endif; ?>>
                                    <span><?php echo WPWHPRO()->helpers->translate( $status_name, 'wpwhpro-page-actions' ); ?></span>
                                </a>
                                <button class="dropdown-item wpwh-action-settings-wrapper" title="<?php echo esc_attr( $webhook ); ?>" data-toggle="modal" data-target="<?php echo esc_attr( '#wpwhActionSettings' . $webhook ); ?>">
                                    <img src="<?php echo esc_url( WPWH_PLUGIN_URL . 'core/includes/assets/img/cog.svg' ); ?>" alt="Settings">
                                    <span><?php echo WPWHPRO()->helpers->translate( 'Settings', 'wpwhpro-page-actions' ); ?></span>
                                </button>
                            </div>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
          </table>
        </div>
    </div>
    <div class="tab-pane fade" id="nav-webhook-actions" role="tabpanel" aria-labelledby="nav-webhook-actions-tab">
        <p><?php echo WPWHPRO()->helpers->translate( 'Below you will find a list of all available webhook actions that you can use to send data from an external service to your WordPress site.', 'wpwhpro-page-actions' ); ?></p>
        <div class="wpwh-triggers" data-wpwh-trigger="">
          <div class="wpwh-triggers__sidebar">
            <div class="wpwh-trigger-search wpwh-box">
              <div class="wpwh-trigger-search__search">
                <input type="search" data-wpwh-trigger-search class="wpwh-form-input" name="search-trigger" id="search-trigger" placeholder="<?php echo WPWHPRO()->helpers->translate( 'Search actions', 'wpwhpro-page-actions' ); ?>">
              </div>
              <div class="wpwh-trigger-search__items">
                <?php if( ! empty( $actions ) ) : ?>
                    <?php foreach( $grouped_actions as $group => $single_actions ) :

                    if( $group === 'ungrouped' ){
                        echo '<a class="wpwh-trigger-search__item wpwh-trigger-search__item--group">' . esc_html( WPWHPRO()->helpers->translate( 'Others', 'wpwhpro-page-actions' ) ) . '</a>';
                    } else {
                        $group_details = WPWHPRO()->integrations->get_details( $group );
                        if( is_array( $group_details ) && isset( $group_details['name'] ) && ! empty( $group_details['name'] ) ){
                            echo '<a class="wpwh-trigger-search__item wpwh-trigger-search__item--group wpwh-trigger-search__item--group-icon">';

                            if( isset( $group_details['icon'] ) && ! empty( $group_details['icon'] ) ){
                                echo '<img class="wpwh-trigger-search__item-image" src="' . esc_url( $group_details['icon'] ) . '" />';
                            }

                            echo '<span class="wpwh-trigger-search__item-name">' . esc_html( $group_details['name'] ) . '</span>';
                            echo '</a>';
                        }
                    }

                    ?>
                        <?php $i = 0; foreach( $single_actions as $identkey => $action ) :
                            $is_active = $action['action'] === $active_trigger;
                            $action_name = isset( $action['name'] ) ? $action['name'] : $action['action'];

                            if( isset( $action['premium'] ) && $action['premium'] ){
                                $action_name .= '<span class="integration-pro">Pro</span>';
                            }
                        ?>
                            <a href="#webhook-action-catalog-<?php echo esc_attr( $action['action'] ); ?>" data-wpwh-trigger-id="<?php echo esc_attr( $action['action'] ); ?>" class="wpwh-trigger-search__item<?php echo $is_active ? ' wpwh-trigger-search__item--active' : ''; ?>"><?php echo wp_kses_post( $action_name ); ?></a>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <div class="wpwh-triggers__content" data-wpwh-trigger-content="">
              <div class="wpwh-trigger-items">
                <?php if( ! empty( $actions ) ) : ?>
                    <?php foreach( $actions as $identkey => $action ) :
                        $is_active = $action['action'] === $active_trigger;
                        $is_premium = ( isset( $action['premium'] ) && $action['premium'] ) ? true : false;
                        $action_integration = isset( $action['integration'] ) ? $action['integration'] : '';
						$action_details = WPWHPRO()->integrations->get_details( $action_integration );

							$action_integration_icon = '';
						if( isset( $action_details['icon'] ) && ! empty( $action_details['icon'] ) ){
							$action_integration_icon = esc_url( $action_details['icon'] );
						}

						$trigger_integration_name = '';
						if( isset( $action_details['name'] ) && ! empty( $action_details['name'] ) ){
							$trigger_integration_name = esc_html( $action_details['name'] );
						}

						$ability_ui = array();
						$show_ability_controls = false;
						if( function_exists( 'wp_register_ability' ) && isset( WPWHPRO()->abilities ) && WPWHPRO()->abilities->is_action_allowed_for_ability( $action ) ){
							$ability_ui = WPWHPRO()->abilities->get_action_ability_ui_data( $action );
							$show_ability_controls = true;
						}

                        $is_management_action = WPWHPRO()->management->is_management_action( $action );
                        $management_capability = $is_management_action ? WPWHPRO()->management->get_capability( $action['action'] ) : '';
                        if( $is_management_action && ! isset( $management_user_ids[ $management_capability ] ) ){
                            //WordPress < 5.9 ignores the capability argument and returns every user, as the list did before
                            $management_user_ids[ $management_capability ] = array_map( 'strval', get_users( array( 'capability' => $management_capability, 'fields' => 'ID' ) ) );
                        }
                        $show_management_gate_notice = function_exists( 'wp_register_ability' ) && $is_management_action && ! WPWHPRO()->management->is_enabled();
                        //An exposure made while the gate was on can still be removed, otherwise it would come back once the gate is turned on again
                        $gate_allows_removal = $show_management_gate_notice && isset( WPWHPRO()->abilities ) && WPWHPRO()->abilities->is_action_exposed( $action['action'] );
                        $show_ability_consumer_settings = in_array( $action['action'], $ability_consumer_actions, true ) || $is_management_action;
                        $ability_consumer_action_settings = isset( $ability_consumer_settings[ $action['action'] ] ) && is_array( $ability_consumer_settings[ $action['action'] ] ) ? $ability_consumer_settings[ $action['action'] ] : array();
                        $ability_consumer_run_as_user = isset( $ability_consumer_action_settings['wpwhpro_abilities_run_as_user'] ) ? absint( $ability_consumer_action_settings['wpwhpro_abilities_run_as_user'] ) : 0;
                        $ability_consumer_allow_destructive = isset( $ability_consumer_action_settings['wpwhpro_abilities_allow_destructive'] ) ? (int) $ability_consumer_action_settings['wpwhpro_abilities_allow_destructive'] === 1 : false;
                        $ability_consumer_settings_url = add_query_arg( 'wpwh-action', $action['action'], $clear_form_url ) . '#nav-webhook-actions';
                    ?>
                        <div class="wpwh-trigger-item<?php echo $is_active ? ' wpwh-trigger-item--active' : ''; ?> wpwh-table-container" id="<?php echo esc_attr( 'webhook-action-catalog-' . $action['action'] ); ?>">
                            <div class="wpwh-table-header">
                                <div class="mb-2 d-flex align-items-center justify-content-between">
									<h2 class="d-flex align-items-end" data-wpwh-trigger-name>
										<?php if( ! empty( $action_integration_icon ) ) : ?>
											<img class="wpwh-trigger-search__item-image mb-1" style="height:40px;max-height:40px;width:40px;max-width:40px;" src="<?php echo esc_url( $action_integration_icon ); ?>" />
										<?php endif; ?>
										<div class="d-flex flex-column">
											<span class="wpwh-trigger-integration-name wpwh-text-small"><?php echo $trigger_integration_name; ?></span>
											<?php echo wp_kses_post( isset( $action['name'] ) ? $action['name'] : $action['action'] ); ?>
										</div>
									</h2>
									<div class="d-flex flex-column align-items-end">
										<div class="wpwh-trigger-webhook-name wpwh-trigger-webhook-name--chip"><?php echo esc_html( $action['action'] ); ?></div>
										<?php if( $show_ability_controls ) :
											$ability_label_enabled  = esc_html__( 'Ability: Enabled', 'wp-webhooks' );
											$ability_label_disabled = esc_html__( 'Ability: Disabled', 'wp-webhooks' );
											$ability_is_exposed     = ! empty( $ability_ui['is_exposed'] );
											?>
											<div class="d-flex align-items-center mt-2">
												<?php if( $is_management_action ) : ?>
													<span class="wpwh-ability-pill wpwh-text-small mr-2 is-management"><?php echo esc_html__( 'Management', 'wp-webhooks' ); ?></span>
												<?php endif; ?>
												<span
													class="wpwh-ability-pill wpwh-text-small mr-3 <?php echo $ability_is_exposed ? 'is-enabled' : 'is-disabled'; ?>"
													data-wpwh-ability-pill="<?php echo esc_attr( $action['action'] ); ?>"
													data-wpwh-label-enabled="<?php echo esc_attr( $ability_label_enabled ); ?>"
													data-wpwh-label-disabled="<?php echo esc_attr( $ability_label_disabled ); ?>"
												><?php echo $ability_is_exposed ? $ability_label_enabled : $ability_label_disabled; ?></span>
												<div class="wpwh-toggle wpwh-toggle--on-off" data-tippy="" data-tippy-content="<?php echo esc_attr__( 'Expose this action as a WordPress Ability', 'wp-webhooks' ); ?>">
													<input
														type="checkbox"
														id="wpwh-ability-toggle-header-<?php echo esc_attr( $action['action'] ); ?>"
														class="wpwh-toggle__input"
														data-wpwh-event="toggle-ability"
														data-wpwh-event-type="receive"
														data-wpwh-action-slug="<?php echo esc_attr( $action['action'] ); ?>"
														data-wpwh-ability-readonly="<?php echo ! empty( $ability_ui['annotation']['readonly'] ) ? 'yes' : 'no'; ?>"
														<?php echo ! empty( $ability_ui['is_exposed'] ) ? 'checked="checked"' : ''; ?>
													>
													<label class="wpwh-toggle__btn" for="wpwh-ability-toggle-header-<?php echo esc_attr( $action['action'] ); ?>"></label>
												</div>
											</div>
										<?php endif; ?>
										<?php if( $show_management_gate_notice ) : ?>
											<div class="d-flex align-items-center mt-2">
												<span class="wpwh-ability-pill wpwh-text-small mr-3 is-management"><?php echo esc_html__( 'Management', 'wp-webhooks' ); ?></span>
												<?php if( $gate_allows_removal ) : ?>
												<div class="wpwh-toggle wpwh-toggle--on-off" data-tippy="" data-tippy-content="<?php echo esc_attr__( 'Management abilities are disabled, so this exposure has no effect. You can still remove it.', 'wp-webhooks' ); ?>">
													<input
														type="checkbox"
														id="wpwh-ability-toggle-header-<?php echo esc_attr( $action['action'] ); ?>"
														class="wpwh-toggle__input"
														data-wpwh-event="toggle-ability"
														data-wpwh-event-type="receive"
														data-wpwh-action-slug="<?php echo esc_attr( $action['action'] ); ?>"
														<?php //Exposing it again is refused while the gate is off, so no confirmation is asked first ?>
														data-wpwh-ability-readonly="yes"
														checked="checked"
													>
												<?php else : ?>
												<div class="wpwh-toggle wpwh-toggle--on-off" data-tippy="" data-tippy-content="<?php echo esc_attr__( 'Management abilities are disabled. Activate "Allow management abilities" within the settings first.', 'wp-webhooks' ); ?>">
													<input
														type="checkbox"
														id="wpwh-ability-toggle-header-<?php echo esc_attr( $action['action'] ); ?>"
														class="wpwh-toggle__input"
														disabled="disabled"
													>
												<?php endif; ?>
													<label class="wpwh-toggle__btn" for="wpwh-ability-toggle-header-<?php echo esc_attr( $action['action'] ); ?>"></label>
												</div>
											</div>
											<a class="wpwh-text-small mt-1" href="<?php echo esc_url( $management_settings_url ); ?>"><?php echo esc_html__( 'Enable management abilities', 'wp-webhooks' ); ?></a>
										<?php endif; ?>
									</div>
								</div>
                                <div class="wpwh-content mb-0">
                                    <?php echo wp_kses_post( $action['short_description'] ); ?>
								</div>
                                <?php if( $is_premium ) : ?>
									<div class="wpwh-go-pro">
										<h4 class="mb-0"><?php echo WPWHPRO()->helpers->translate( 'Interested in this action?', 'wpwhpro-page-actions' ); ?></h4>
										<p>
											<?php echo wp_kses_post( sprintf( WPWHPRO()->helpers->translate( 'Get full access to this and all other premium actions with %s', 'wpwhpro-page-triggers' ), '<strong>' . esc_html( $this->page_title ) . ' Pro</strong>' ) ); ?>
										</p>
										<a href="https://wp-webhooks.com/compare-wp-webhooks-pro/?utm_source=wpwh&utm_medium=action-prem-<?php echo urlencode( $action['action'] ); ?>&utm_campaign=Go%20Pro" target="_blank" class="wpwh-btn wpwh-btn--sm wpwh-btn--secondary" title="<?php echo WPWHPRO()->helpers->translate( 'Go Pro', 'wpwhpro-page-actions' ); ?>">
											<?php echo WPWHPRO()->helpers->translate( 'Go Pro', 'wpwhpro-page-actions' ); ?>
										</a>
									</div>
								<?php endif; ?>
                            </div>
                            <div class="wpwh-accordion" id="wpwh_accordion_1">
                                <div class="wpwh-accordion__item border-top-0 pt-0">
                                    <button class="wpwh-accordion__heading wpwh-btn wpwh-btn--link wpwh-btn--block text-left collapsed" type="button" data-toggle="collapse" data-target="#wpwh_accordion_arguments_<?php echo esc_attr( $action['action'] ); ?>" aria-expanded="true" aria-controls="wpwh_accordion_arguments_<?php echo esc_attr( $action['action'] ); ?>">
                                        <span><?php echo WPWHPRO()->helpers->translate( 'Accepted arguments', 'wpwhpro-page-actions'); ?></span>
                                        <span class="text-secondary">
                                            <span class="wpwh-text-expand"><?php echo WPWHPRO()->helpers->translate( 'Expand', 'wpwhpro-page-actions'); ?></span>
                                            <span class="wpwh-text-close"><?php echo WPWHPRO()->helpers->translate( 'Close', 'wpwhpro-page-actions'); ?></span>
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="9" fill="none" class="ml-1">
                                                <defs />
                                                <path stroke="#F1592A" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M1 1l7 7 7-7" />
                                            </svg>
                                        </span>
                                    </button>
                                    <div id="wpwh_accordion_arguments_<?php echo esc_attr( $action['action'] ); ?>" class="wpwh-accordion__content collapse" aria-labelledby="headingOne">
                                        <table class="wpwh-table wpwh-text-small">
                                            <thead>
                                                <tr>
                                                    <th><?php echo WPWHPRO()->helpers->translate( 'Argument', 'wpwhpro-page-actions' ); ?></th>
                                                    <th><?php echo WPWHPRO()->helpers->translate( 'Description', 'wpwhpro-page-actions' ); ?></th>
                                                    <th><?php echo WPWHPRO()->helpers->translate( 'More', 'wpwhpro-page-actions' ); ?></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr class="wpwh-is-required">
                                                    <td class="wpwh-w-25"><strong class="text-lg">action</strong><br><span class="text-primary"><?php echo WPWHPRO()->helpers->translate( 'Required', 'wpwhpro-page-actions' ); ?></span></td>
                                                    <td><?php echo WPWHPRO()->helpers->translate( 'Always required. Determines which webhook action you want to target. (Alternatively, set this value as a query parameter within the URL). For this webhook action, please set it to ', 'wpwhpro-page-actions'); ?><strong><?php echo esc_html( $action['action'] ); ?></strong></td>
                                                    <td>
                                                        <a
															class="action-argument-details-<?php echo esc_attr( $action['action'] ); ?>"
															href="#"
															data-toggle="modal"
															data-target="#wpwhaction-argument-detail-modal-<?php echo esc_attr( $action['action'] ); ?>-action"
														>
															<span><?php echo WPWHPRO()->helpers->translate( 'Details', 'wpwhpro-page-triggers' ); ?></span>
														</a>
                                                    </td>
                                                </tr>
                                                <?php foreach( $action['parameter'] as $param => $param_data ) : ?>
                                                    <tr <?php if( ! empty( $param_data['required'] ) ) { echo 'class="wpwh-is-required"'; } ; ?>>
                                                        <td class="wpwh-w-25"><strong class="text-lg"><?php echo esc_html( $param ); ?></strong>
                                                            <?php if( ! empty( $param_data['required'] ) ) : ?>
                                                                <br><span class="text-primary"><?php echo WPWHPRO()->helpers->translate( 'Required', 'wpwhpro-page-actions' ); ?></span>
                                                            <?php endif; ?>
                                                            <?php if( isset( $param_data['premium'] ) && $param_data['premium'] ) : ?>
                                                                <span class="integration-pro">Pro</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td><?php echo wp_kses_post( $param_data['short_description'] ); ?></td>
                                                        <td>
                                                            <?php if( isset( $param_data['description'] ) && ! empty( $param_data['description'] ) ) : ?>
                                                                <a
                                                                    class="action-argument-details-<?php echo esc_attr( $action['action'] ); ?>"
                                                                    href="#"
                                                                    data-toggle="modal"
                                                                    data-target="#wpwhaction-argument-detail-modal-<?php echo esc_attr( $action['action'] ); ?>-<?php echo esc_attr( $param ); ?>"
                                                                >
                                                                    <span><?php echo WPWHPRO()->helpers->translate( 'Details', 'wpwhpro-page-triggers' ); ?></span>
                                                                </a>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <div class="wpwh-accordion__item">
                                    <button class="wpwh-accordion__heading wpwh-btn wpwh-btn--link wpwh-btn--block text-left collapsed" type="button" data-toggle="collapse" data-target="#wpwh_accordion_return_values_<?php echo esc_attr( $action['action'] ); ?>" aria-expanded="true" aria-controls="wpwh_accordion_return_values_<?php echo esc_attr( $action['action'] ); ?>">
                                        <span><?php echo WPWHPRO()->helpers->translate( 'Return values', 'wpwhpro-page-actions'); ?></span>
                                        <span class="text-secondary">
                                            <span class="wpwh-text-expand"><?php echo WPWHPRO()->helpers->translate( 'Expand', 'wpwhpro-page-actions'); ?></span>
                                            <span class="wpwh-text-close"><?php echo WPWHPRO()->helpers->translate( 'Close', 'wpwhpro-page-actions'); ?></span>
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="9" fill="none" class="ml-1">
                                                <defs />
                                                <path stroke="#F1592A" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M1 1l7 7 7-7" />
                                            </svg>
                                        </span>
                                    </button>
                                    <div id="wpwh_accordion_return_values_<?php echo esc_attr( $action['action'] ); ?>" class="wpwh-accordion__content collapse" aria-labelledby="headingTwo">
                                        <?php if( ! empty( $action['returns'] ) ) : ?>
                                            <table class="wpwh-table wpwh-text-small mb-4">
                                                <thead>
                                                    <tr>
                                                        <th><?php echo WPWHPRO()->helpers->translate( 'Argument', 'wpwhpro-page-actions' ); ?></th>
                                                        <th><?php echo WPWHPRO()->helpers->translate( 'Description', 'wpwhpro-page-actions' ); ?></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach( $action['returns'] as $param => $param_data ) : ?>
                                                        <tr>
                                                            <th class="wpwh-text-left wpwh-w-25"><strong class="text-lg"><?php echo esc_html( $param ); ?></strong></th>
                                                            <td><?php echo wp_kses_post( $param_data['short_description'] ); ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>

                                            <?php if( ! empty( $action['returns_code'] ) ) :

                                                $display_code = $action['returns_code'];
                                                if( is_array( $action['returns_code'] ) ){
                                                    $display_code = '<pre>' . htmlspecialchars( json_encode( $display_code, JSON_PRETTY_PRINT ) ) . '</pre>';
                                                }

                                            ?>
                                                <div class="wpwh-content">
                                                    <p>
                                                        <?php echo WPWHPRO()->helpers->translate( 'Here is an example of all the available fields. The fields may vary based on custom extensions, third party plugins or different values.', 'wpwhpro-page-actions'); ?>
                                                    </p>
                                                    <?php echo wp_kses_post( $display_code ); ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="wpwh-accordion__item">
                                    <button class="wpwh-accordion__heading wpwh-btn wpwh-btn--link wpwh-btn--block text-left collapsed" type="button" data-toggle="collapse" data-target="#wpwh_accordion_description_<?php echo esc_attr( $action['action'] ); ?>" aria-expanded="true" aria-controls="wpwh_accordion_description_<?php echo esc_attr( $action['action'] ); ?>">
                                        <span><?php echo WPWHPRO()->helpers->translate( 'Description', 'wpwhpro-page-actions'); ?></span>
                                        <span class="text-secondary">
                                            <span class="wpwh-text-expand"><?php echo WPWHPRO()->helpers->translate( 'Expand', 'wpwhpro-page-actions'); ?></span>
                                            <span class="wpwh-text-close"><?php echo WPWHPRO()->helpers->translate( 'Close', 'wpwhpro-page-actions'); ?></span>
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="9" fill="none" class="ml-1">
                                                <defs />
                                                <path stroke="#F1592A" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M1 1l7 7 7-7" />
                                            </svg>
                                        </span>
                                    </button>
                                    <div id="wpwh_accordion_description_<?php echo esc_attr( $action['action'] ); ?>" class="wpwh-accordion__content collapse" aria-labelledby="headingThree">
                                        <div class="wpwh-content">
                                            <?php echo wp_kses_post( wpautop( $action['description'] ) ); ?>
                                        </div>
                                    </div>
                                </div>
                                <?php if( ! $is_premium ) : ?>
                                <div class="wpwh-accordion__item">
                                    <button class="wpwh-accordion__heading wpwh-btn wpwh-btn--link wpwh-btn--block text-left collapsed" type="button" data-toggle="collapse" data-target="#wpwh_accordion_test_action_<?php echo esc_attr( $action['action'] ); ?>" aria-expanded="true" aria-controls="wpwh_accordion_test_action_<?php echo esc_attr( $action['action'] ); ?>">
                                        <span><?php echo WPWHPRO()->helpers->translate( 'Test action', 'wpwhpro-page-actions'); ?></span>
                                        <span class="text-secondary">
                                            <span class="wpwh-text-expand"><?php echo WPWHPRO()->helpers->translate( 'Expand', 'wpwhpro-page-actions'); ?></span>
                                            <span class="wpwh-text-close"><?php echo WPWHPRO()->helpers->translate( 'Close', 'wpwhpro-page-actions'); ?></span>
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="9" fill="none" class="ml-1">
                                                <defs />
                                                <path stroke="#F1592A" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M1 1l7 7 7-7" />
                                            </svg>
                                        </span>
                                    </button>
                                    <div id="wpwh_accordion_test_action_<?php echo esc_attr( $action['action'] ); ?>" class="wpwh-accordion__content collapse" aria-labelledby="headingFour">
                                        <div class="wpwh-content">
                                            <p>
                                                <?php echo WPWHPRO()->helpers->translate( 'Here you can test the specified webhook. Please note, that this test can modify the data of your website (Depending on what action you test). Also, you will see the response as any web service receives it.', 'wpwhpro-page-actions'); ?>
                                            </p>
                                            <p>
                                                <?php echo WPWHPRO()->helpers->translate( 'Please choose the webhook you are going to run the test with. Simply select the one you want to use down below.', 'wpwhpro-page-actions'); ?>
                                            </p>
                                            <select
                                                class="wpwh-form-input wpwh-webhook-receive-test-action"
                                                data-wpwh-identkey="<?php echo esc_attr( $action['action'] ); ?>"
                                                data-wpwh-target="#wpwh-action-testing-form-<?php echo esc_attr( $action['action'] ); ?>"
                                            >
                                                <option value="empty"><?php echo WPWHPRO()->helpers->translate( 'Choose action...', 'wpwhpro-page-data-mapping' ); ?></option>
                                                <?php if( ! empty( $webhooks ) ) : ?>
                                                    <?php foreach( $webhooks as $subwebhook => $subwebhook_data ) : 
                                                    
                                                    if( strpos( $subwebhook, 'wpwh-flow-' ) !== FALSE && substr( $subwebhook, 0, 10 ) === 'wpwh-flow-' ){
                                                        continue;
                                                    }

                                                    if( !isset( $subwebhook_data['api_key'] ) ){
                                                        continue;
                                                    }

                                                    if( !isset( $subwebhook_data['api_key'] ) ){
                                                        continue;
                                                    }

                                                    ?>
                                                        <option class="<?php echo esc_attr( $subwebhook ); ?>" value="<?php echo esc_attr( WPWHPRO()->webhook->built_url( $subwebhook, $subwebhook_data['api_key'] ) . '&wpwhpro_direct_test=1' ); ?>"><?php echo esc_html( $subwebhook ); ?></option>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </select>
                                            <form id="wpwh-action-testing-form-<?php echo esc_attr( $action['action'] ); ?>" method="post" class="wpwh-actions-testing-form mt-4" action="" target="_blank" style="display:none;">
                                                <table class="wpwh-table wpwh-table--in-content">
                                                    <tbody>
                                                        <tr valign="top">
                                                            <td>
                                                                <input id="wpwhprotest_<?php echo esc_attr( $action['action'] ); ?>_action" class="wpwh-form-input" type="text" name="action" value="<?php echo esc_attr( $action['action'] ); ?>" placeholder="<?php echo WPWHPRO()->helpers->translate( 'Required', 'wpwhpro-page-actions'); ?>">
                                                            </td>
                                                            <td scope="row" valign="top">
                                                                <label for="wpwhprotest_<?php echo esc_attr( $action['action'] ); ?>_action">
                                                                    <strong>action</strong>
                                                                </label>
                                                            </td>
                                                            <td>
                                                                <?php echo WPWHPRO()->helpers->translate( 'Always required. This argument determines which webhook you want to target. For this webhook action, please set it to ', 'wpwhpro-page-actions'); ?><strong><?php echo esc_html( $action['action'] ); ?></strong>
                                                            </td>
                                                        </tr>
                                                        <?php foreach( $action['parameter'] as $param => $param_data ) : ?>
                                                            <tr valign="top">
                                                                <td>
                                                                    <input id="wpwhprotest_<?php echo esc_attr( $action['action'] ); ?>_<?php echo esc_attr( $param ); ?>" class="wpwh-form-input" type="text" name="<?php echo esc_attr( $param ); ?>" placeholder="<?php echo esc_attr( ( ! empty( $param_data['required'] ) ) ? WPWHPRO()->helpers->translate( 'Required', 'wpwhpro-page-actions') : '' ); ?>">
                                                                </td>
                                                                <td scope="row" valign="top">
                                                                    <label for="wpwhprotest_<?php echo esc_attr( $action['action'] ); ?>_<?php echo esc_attr( $param ); ?>">
                                                                        <strong><?php echo esc_html( $param ); ?></strong>
                                                                    </label>
                                                                </td>
                                                                <td>
                                                                    <?php echo wp_kses_post( $param_data['short_description'] ); ?>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                        <tr valign="top">
                                                            <td>
                                                                <input id="wpwhprotest_<?php echo esc_attr( $action['action'] ); ?>_access_token" class="wpwh-form-input" type="text" name="access_token">
                                                            </td>
                                                            <td scope="row" valign="top">
                                                                <label for="wpwhprotest_<?php echo esc_attr( $action['action'] ); ?>_access_token">
                                                                    <strong>access_token</strong>
                                                                </label>
                                                            </td>
                                                            <td>
                                                                <?php echo WPWHPRO()->helpers->translate( 'This is a static input field. You only need to set it in case you activated the access_token functionality within the webhook settings.', 'wpwhpro-page-actions' ); ?>
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                                <div class="wpwh-text-center my-3">
                                                    <input type="submit" name="submit" id="submit-<?php echo esc_attr( $action['action'] ); ?>" class="wpwh-btn wpwh-btn--secondary" value="<?php echo esc_attr( WPWHPRO()->helpers->translate( 'Test action', 'admin-settings' ) ); ?>">
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <?php if( $show_ability_consumer_settings ) : ?>
                                <div class="wpwh-accordion__item">
                                    <button class="wpwh-accordion__heading wpwh-btn wpwh-btn--link wpwh-btn--block text-left collapsed" type="button" data-toggle="collapse" data-target="#wpwh_accordion_ability_action_settings_<?php echo esc_attr( $action['action'] ); ?>" aria-expanded="true" aria-controls="wpwh_accordion_ability_action_settings_<?php echo esc_attr( $action['action'] ); ?>">
                                        <span><?php echo esc_html__( 'Ability action settings', 'wp-webhooks' ); ?></span>
                                        <span class="text-secondary">
                                            <span class="wpwh-text-expand"><?php echo esc_html__( 'Expand', 'wp-webhooks' ); ?></span>
                                            <span class="wpwh-text-close"><?php echo esc_html__( 'Close', 'wp-webhooks' ); ?></span>
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="9" fill="none" class="ml-1">
                                                <defs />
                                                <path stroke="#F1592A" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M1 1l7 7 7-7" />
                                            </svg>
                                        </span>
                                    </button>
                                    <div id="wpwh_accordion_ability_action_settings_<?php echo esc_attr( $action['action'] ); ?>" class="wpwh-accordion__content collapse" aria-labelledby="headingAbilityActionSettings">
                                        <div class="wpwh-content">
                                            <form method="post" action="<?php echo esc_url( $ability_consumer_settings_url ); ?>">
                                                <input type="hidden" name="ironikus-ability-action-settings-action" value="<?php echo esc_attr( $action['action'] ); ?>">
                                                <?php echo WPWHPRO()->helpers->get_nonce_field( $action_nonce_data ); ?>
                                                <table class="wpwh-table wpwh-table--in-content wpwh-text-small mb-3">
                                                    <tbody>
                                                        <tr valign="top">
                                                            <td>
                                                                <select class="wpwh-form-input wpwh-w-100" name="wpwhpro_abilities_run_as_user" style="min-width:230px;">
                                                                    <?php foreach( $ability_consumer_user_choices as $ability_user_id => $ability_user_label ) :
                                                                        if( $is_management_action && (string) $ability_user_id === '0' ){
                                                                            $ability_user_label = __( 'No user (calls are refused)', 'wp-webhooks' );
                                                                        } elseif( $is_management_action && ! in_array( (string) $ability_user_id, $management_user_ids[ $management_capability ], true ) ){
                                                                            //Only users that can run management actions are offered, a saved one that lost the capability stays visible
                                                                            if( (string) $ability_consumer_run_as_user !== (string) $ability_user_id ){
                                                                                continue;
                                                                            }

                                                                            if( ! user_can( (int) $ability_user_id, $management_capability ) ){
                                                                                $ability_user_label .= ' ' . __( '(not allowed)', 'wp-webhooks' );
                                                                            }
                                                                        }
                                                                    ?>
                                                                        <option value="<?php echo esc_attr( $ability_user_id ); ?>" <?php selected( (string) $ability_consumer_run_as_user, (string) $ability_user_id ); ?>><?php echo esc_html( $ability_user_label ); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </td>
                                                            <td scope="row" valign="top">
                                                                <label class="wpwh-form-label">
                                                                    <strong><?php echo $is_management_action ? esc_html__( 'Execute as user', 'wp-webhooks' ) : esc_html__( 'Execute abilities as user', 'wp-webhooks' ); ?></strong>
                                                                </label>
                                                            </td>
                                                            <td>
                                                                <?php if( $is_management_action ) : ?>
                                                                    <?php echo esc_html( sprintf( __( 'Required for calls through action URLs. Choose the WordPress user this management action runs for. Only administrators can run management actions (users with the %s capability), so only they are listed. Every active action URL can call this action as this user, and calls without a user are refused.', 'wp-webhooks' ), $management_capability ) ); ?>
                                                                <?php elseif( $action['action'] === 'list_abilities' ) : ?>
                                                                    <?php echo esc_html__( 'Choose the WordPress user used for ability discovery permission checks. Only abilities this user can execute are listed.', 'wp-webhooks' ); ?>
                                                                <?php elseif( $action['action'] === 'describe_ability' ) : ?>
                                                                    <?php echo esc_html__( 'Choose the WordPress user used for ability permission checks. The ability schema is only returned if this user can execute the ability.', 'wp-webhooks' ); ?>
                                                                <?php else : ?>
                                                                    <?php echo esc_html__( 'Choose the WordPress user used for ability permission checks and execution. The ability permission callback is still enforced.', 'wp-webhooks' ); ?>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
                                                        <?php if( in_array( $action['action'], $ability_consumer_destructive_actions, true ) ) : ?>
                                                        <tr valign="top">
                                                            <td>
                                                                <div class="wpwh-toggle wpwh-toggle--on-off">
                                                                    <input id="wpwhpro_abilities_allow_destructive_<?php echo esc_attr( $action['action'] ); ?>" name="wpwhpro_abilities_allow_destructive" class="wpwh-toggle__input" type="checkbox" value="1" <?php checked( $ability_consumer_allow_destructive ); ?> />
                                                                    <label class="wpwh-toggle__btn" for="wpwhpro_abilities_allow_destructive_<?php echo esc_attr( $action['action'] ); ?>"></label>
                                                                </div>
                                                            </td>
                                                            <td scope="row" valign="top">
                                                                <label class="wpwh-form-label" for="wpwhpro_abilities_allow_destructive_<?php echo esc_attr( $action['action'] ); ?>">
                                                                    <strong><?php echo esc_html__( 'Allow destructive abilities', 'wp-webhooks' ); ?></strong>
                                                                </label>
                                                            </td>
                                                            <td>
                                                                <?php echo esc_html__( 'Allow this action to execute abilities marked as destructive. Keep this disabled unless this action is intentionally allowed to delete, uninstall, overwrite, or otherwise perform destructive operations.', 'wp-webhooks' ); ?>
                                                            </td>
                                                        </tr>
                                                        <?php endif; ?>
                                                    </tbody>
                                                </table>
                                                <input type="submit" class="wpwh-btn wpwh-btn--secondary wpwh-btn--sm" value="<?php echo esc_attr__( 'Save Settings', 'wp-webhooks' ); ?>">
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <?php if( $show_ability_controls ) : ?>
                                <div class="wpwh-accordion__item">
                                    <button class="wpwh-accordion__heading wpwh-btn wpwh-btn--link wpwh-btn--block text-left collapsed" type="button" data-toggle="collapse" data-target="#wpwh_accordion_expose_ability_<?php echo esc_attr( $action['action'] ); ?>" aria-expanded="true" aria-controls="wpwh_accordion_expose_ability_<?php echo esc_attr( $action['action'] ); ?>">
                                        <span><?php echo esc_html__( 'Expose as Ability', 'wpwhpro-page-actions'); ?></span>
                                        <span class="text-secondary">
                                            <span class="wpwh-text-expand"><?php echo esc_html__( 'Expand', 'wpwhpro-page-actions'); ?></span>
                                            <span class="wpwh-text-close"><?php echo esc_html__( 'Close', 'wpwhpro-page-actions'); ?></span>
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="9" fill="none" class="ml-1">
                                                <defs />
                                                <path stroke="#F1592A" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M1 1l7 7 7-7" />
                                            </svg>
                                        </span>
                                    </button>
                                    <div id="wpwh_accordion_expose_ability_<?php echo esc_attr( $action['action'] ); ?>" class="wpwh-accordion__content collapse" aria-labelledby="headingAbility">
                                        <div class="wpwh-content">
                                            <div class="d-flex align-items-center mb-3">
                                                <div class="wpwh-toggle wpwh-toggle--on-off mr-3">
                                                    <input
                                                        type="checkbox"
                                                        id="wpwh-ability-toggle-accordion-<?php echo esc_attr( $action['action'] ); ?>"
                                                        class="wpwh-toggle__input"
                                                        data-wpwh-event="toggle-ability"
                                                        data-wpwh-event-type="receive"
                                                        data-wpwh-action-slug="<?php echo esc_attr( $action['action'] ); ?>"
                                                        data-wpwh-ability-readonly="<?php echo ! empty( $ability_ui['annotation']['readonly'] ) ? 'yes' : 'no'; ?>"
                                                        <?php echo ! empty( $ability_ui['is_exposed'] ) ? 'checked="checked"' : ''; ?>
                                                    >
                                                    <label class="wpwh-toggle__btn" for="wpwh-ability-toggle-accordion-<?php echo esc_attr( $action['action'] ); ?>"></label>
                                                </div>
                                                <strong><?php echo esc_html__( 'Expose this action as a WordPress Ability', 'wp-webhooks' ); ?></strong>
                                            </div>

                                            <table class="wpwh-table wpwh-table--in-content wpwh-text-small mb-3">
                                                <tbody>
                                                    <tr>
                                                        <th class="wpwh-text-left wpwh-w-25"><?php echo esc_html__( 'Ability name', 'wp-webhooks' ); ?></th>
                                                        <td><code class="wpwh-inline-chip"><?php echo esc_html( $ability_ui['ability_name'] ); ?></code></td>
                                                    </tr>
                                                    <?php if( $is_management_action ) : ?>
                                                        <tr>
                                                            <th class="wpwh-text-left wpwh-w-25"><?php echo esc_html__( 'Type', 'wp-webhooks' ); ?></th>
                                                            <td><?php echo esc_html__( 'Management action. It lets AI agents inspect or draft the WP Webhooks configuration. Anything it creates stays inactive until a person activates it.', 'wp-webhooks' ); ?></td>
                                                        </tr>
                                                    <?php endif; ?>
                                                    <tr>
                                                        <th class="wpwh-text-left wpwh-w-25"><?php echo esc_html__( 'Safety', 'wp-webhooks' ); ?></th>
                                                        <td>
                                                            <?php if( ! empty( $ability_ui['annotation']['readonly'] ) ) : ?>
                                                                <?php echo esc_html__( 'Read-only action. This can be exposed in one click.', 'wp-webhooks' ); ?>
                                                            <?php elseif( ! empty( $ability_ui['annotation']['destructive'] ) ) : ?>
                                                                <?php echo esc_html__( 'Destructive action. Enabling this ability requires explicit confirmation.', 'wp-webhooks' ); ?>
                                                            <?php else : ?>
                                                                <?php echo esc_html__( 'Non-read-only action. Enabling this ability requires explicit confirmation.', 'wp-webhooks' ); ?>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <th class="wpwh-text-left wpwh-w-25"><?php echo esc_html__( 'Permission', 'wp-webhooks' ); ?></th>
                                                        <td><?php echo sprintf( wp_kses_post( __( 'Callers need the %s capability on their authenticated WordPress user.', 'wp-webhooks' ) ), '<code class="wpwh-inline-chip">' . esc_html( $ability_ui['permission'] ) . '</code>' ); ?></td>
                                                    </tr>
                                                </tbody>
                                            </table>

                                                <div class="wpwh-ability-notice">
                                                	<svg class="wpwh-ability-notice__icon" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                                                		<circle cx="10" cy="10" r="9" stroke="currentColor" stroke-width="1.6"/>
                                                		<path d="M10 9v5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                                		<circle cx="10" cy="6.2" r="1.1" fill="currentColor"/>
                                                	</svg>
                                                	<div class="wpwh-ability-notice__body wpwh-text-small">
                                                		<strong class="wpwh-ability-notice__title"><?php echo esc_html__( 'You\'ll need an MCP server to use this ability', 'wp-webhooks' ); ?></strong>
                                                		<p><?php echo esc_html__( 'Turning this on adds the action to the WordPress ability registry, a list that other software can read. The registry doesn\'t run anything on its own.', 'wp-webhooks' ); ?></p>
                                                		<p><?php echo sprintf( wp_kses_post( __( 'For an AI assistant to run this action, install an MCP server on this site, like the official %s. It connects WordPress abilities to the Model Context Protocol and picks this one up automatically. Whichever client calls it, the action runs as a real WordPress user and needs the capability above.', 'wp-webhooks' ) ), '<a href="' . esc_url( 'https://wordpress.org/plugins/mcp-adapter/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'MCP Adapter plugin', 'wp-webhooks' ) . '</a>' ); ?></p>
                                                	</div>
                                                </div>

                                            <?php if( ! empty( $ability_ui['explorer_url'] ) ) : ?>
                                                <a
                                                    href="<?php echo esc_url( $ability_ui['explorer_url'] ); ?>"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    data-wpwh-ability-explorer="<?php echo esc_attr( $action['action'] ); ?>"
                                                    <?php echo empty( $ability_ui['is_exposed'] ) ? 'style="display:none;"' : ''; ?>
                                                ><?php echo esc_html__( 'View in Abilities Explorer', 'wp-webhooks' ); ?></a>
                                            <?php endif; ?>
                                            <span class="wpwh-ability-toggle-message wpwh-text-small ml-3" data-wpwh-ability-message="<?php echo esc_attr( $action['action'] ); ?>"></span>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
              </div>
          </div>
        </div>
    </div>
  </div>
</div>

<div class="modal fade" id="wpwhCreateActionModal" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h3 class="modal-title"><?php echo WPWHPRO()->helpers->translate( 'Create Webhook URL', 'wpwhpro-page-actions' ); ?></h3>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M13 1L1 13" stroke="#264653" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
            <path d="M1 1L13 13" stroke="#264653" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </button>
      </div>
      <form action="<?php echo esc_url( $clear_form_url ); ?>" method="post">
        <div class="modal-body">
          <label class="wpwh-form-label" for="wpwh_webhook_action_name"><?php echo WPWHPRO()->helpers->translate( 'Webhook Name', 'wpwhpro-page-actions' ); ?></label>
          <input class="wpwh-form-input w-100" type="text" id="wpwh_webhook_action_name" name="ironikus-webhook-action-name" placeholder="<?php echo WPWHPRO()->helpers->translate( 'Enter webhook name', 'wpwhpro-page-actions' ); ?>" />
        </div>
        <div class="modal-footer">
          <?php echo WPWHPRO()->helpers->get_nonce_field( $action_nonce_data ); ?>
          <input type="submit" name="submit" id="submit" class="wpwh-btn wpwh-btn--secondary w-100" value="<?php echo WPWHPRO()->helpers->translate( 'Create', 'wpwhpro-page-actions' ); ?>">
        </div>
      </form>
    </div>
  </div>
</div>

<?php foreach( $webhooks as $webhook => $webhook_data ) :
    $uid = $webhook;
    $abilities_consumer_actions = array( 'run_ability', 'list_abilities', 'describe_ability' );
    $destructive_ability_actions = array( 'run_ability' );

    //Map default action_attributes if available
    $settings = array();
    $settings_data = array();
    if( ! empty( $webhook_data['settings'] ) ){

        $settings_data = $webhook_data['settings'];

        if( isset( $webhook_data['settings']['data'] ) ){
            $settings = (array) $webhook_data['settings']['data'];
        }

        if( isset( $webhook_data['settings']['load_default_settings'] ) && $webhook_data['settings']['load_default_settings'] === true ){
            // $settings = array_merge( WPWHPRO()->settings->get_default_action_settings(), $settings );
        }

    }

    //Map dynamic settings
    $required_settings = WPWHPRO()->settings->get_required_action_settings();
    $has_custom_ability_settings = (
        ( isset( $settings_data['wpwhpro_abilities_run_as_user'] ) && ! empty( absint( $settings_data['wpwhpro_abilities_run_as_user'] ) ) )
        || ( isset( $settings_data['wpwhpro_abilities_allow_destructive'] ) && (int) $settings_data['wpwhpro_abilities_allow_destructive'] === 1 )
    );
    $show_ability_run_as_setting = in_array( $webhook, $abilities_consumer_actions, true ) || $has_custom_ability_settings;
    $show_ability_destructive_setting = in_array( $webhook, $destructive_ability_actions, true ) || ( isset( $settings_data['wpwhpro_abilities_allow_destructive'] ) && (int) $settings_data['wpwhpro_abilities_allow_destructive'] === 1 );

    foreach( $required_settings as $settings_ident => $settings_data ){

        if( $settings_ident == 'wpwhpro_action_authentication' ){
            if( ! empty( $authentication_templates ) ){
                $required_settings[ $settings_ident ]['choices'] = array_replace( $required_settings[ $settings_ident ]['choices'], WPWHPRO()->auth->flatten_authentication_data( $authentication_templates ) );
            } else {
                unset( $required_settings[ $settings_ident ] ); //if empty
            }
        }

        if( $settings_ident === 'wpwhpro_abilities_run_as_user' && ! $show_ability_run_as_setting ){
            unset( $required_settings[ $settings_ident ] );
        }

        if( $settings_ident === 'wpwhpro_abilities_allow_destructive' && ! $show_ability_destructive_setting ){
            unset( $required_settings[ $settings_ident ] );
        }

    }

    $settings = array_merge( $required_settings, $settings );

    $status = 'active';
    $status_name = 'Deactivate';
    if( isset( $webhook_data['status'] ) && $webhook_data['status'] == 'inactive' ){
        $status = 'inactive';
        $status_name = 'Activate';
    }

    //webook_data api_key might not be set
    if( ! isset( $webhook_data['api_key'] ) ){
        $webhook_data['api_key'] = '';
    }
    ?>
    <div class="modal modal--lg fade" id="<?php echo esc_attr( 'wpwhActionSettings' . $webhook ); ?>" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title"><?php echo esc_html( WPWHPRO()->helpers->translate( 'Action Settings for', 'wpwhpro-page-actions' ) ); ?> "<?php echo esc_html( $webhook ); ?>"</h3>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M13 1L1 13" stroke="#264653" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M1 1L13 13" stroke="#264653" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="d-flex align-items-center">
                        <strong class="mr-4 flex-shrink-0">Webhook url:</strong>
                        <input type="text" class="wpwh-form-input wpwh-w-100" value="<?php echo esc_attr( WPWHPRO()->webhook->built_url( $webhook, $webhook_data['api_key'] ) ); ?>" readonly>
                    </div>
                    <div class="ironikus-tb-webhook-settings">
                        <?php if( $settings ) : ?>
                            <form id="<?php echo esc_attr( 'ironikus-webhook-action-form-' . $webhook ); ?>">
                                <table class="wpwh-table wpwh-table--sm mb-4">
                                    <tbody>
                                        <?php

                                        $settings_data = array();
                                        if( isset( $webhook_data['settings'] ) && ! empty( $webhook_data['settings'] ) ){
                                            $settings_data = $webhook_data['settings'];
                                        }

                                        foreach( $settings as $setting_name => $setting ) :

                                            $is_checked = ( $setting['type'] == 'checkbox' && $setting['default_value'] == 'yes' ) ? 'checked' : '';
                                            $value = ( $setting['type'] != 'checkbox' && isset( $setting['default_value'] ) ) ? $setting['default_value'] : '1';
                                            $setting_input_min_width = $setting_name === 'wpwhpro_abilities_run_as_user' ? '230px' : '170px';

                                            if( isset( $settings_data[ $setting_name ] ) ){
                                                $value = $settings_data[ $setting_name ];
                                                $is_checked = ( $setting['type'] == 'checkbox' && $value == 1 ) ? 'checked' : '';
                                            }

                                            ?>
                                            <tr valign="top">
                                                <td>
                                                    <?php if( in_array( $setting['type'], array( 'text', 'checkbox' ) ) ) : ?>
                                                        <?php if ( $setting['type'] === 'text' ): ?>
                                                            <input class="wpwh-form-input wpwh-w-100" id="wpwh-input-id-<?php echo esc_attr( $setting_name ); ?>-<?php echo esc_attr( $webhook ); ?>" name="<?php echo esc_attr( $setting_name ); ?>" type="<?php echo esc_attr( $setting['type'] ); ?>" value="<?php echo esc_attr( is_scalar( $value ) ? (string) $value : '' ); ?>" style="min-width:<?php echo esc_attr( $setting_input_min_width ); ?>;" />
                                                        <?php else: ?>
                                                            <div class="wpwh-toggle wpwh-toggle--on-off">
                                                                <input id="wpwh-input-id-<?php echo esc_attr( $setting_name ); ?>-<?php echo esc_attr( $webhook ); ?>" name="<?php echo esc_attr( $setting_name ); ?>" class="wpwh-toggle__input" type="<?php echo esc_attr( $setting['type'] ); ?>" value="<?php echo esc_attr( is_scalar( $value ) ? (string) $value : '' ); ?>" <?php echo $is_checked; ?> />
                                                                <label class="wpwh-toggle__btn" for="wpwh-input-id-<?php echo esc_attr( $setting_name ); ?>-<?php echo esc_attr( $webhook ); ?>"></label>
                                                            </div>
                                                        <?php endif; ?>
                                                    <?php elseif( $setting['type'] === 'select' && isset( $setting['choices'] ) ) : ?>
                                                        <select class="wpwh-form-input wpwh-w-100" name="<?php echo esc_attr( $setting_name ); ?><?php echo ( isset( $setting['multiple'] ) && $setting['multiple'] ) ? '[]' : ''; ?>" <?php echo ( isset( $setting['multiple'] ) && $setting['multiple'] ) ? 'multiple' : ''; ?> style="min-width:<?php echo esc_attr( $setting_input_min_width ); ?>;">
                                                            <?php
                                                                if( isset( $settings_data[ $setting_name ] ) ){
                                                                    $settings_data[ $setting_name ] = ( is_array( $settings_data[ $setting_name ] ) ) ? array_flip( $settings_data[ $setting_name ] ) : $settings_data[ $setting_name ];
                                                                }
                                                            ?>
                                                            <?php foreach( $setting['choices'] as $choice_name => $choice_label ) : 

                                                                    //Compatibility with 4.3.0
                                                                    if( is_array( $choice_label ) ){
                                                                        if( isset( $choice_label['label'] ) ){
                                                                            $choice_label = $choice_label['label'];
                                                                        } else {
                                                                            $choice_label = $choice_name;
                                                                        }
                                                                    }

                                                                    $selected = '';
                                                                    if( isset( $settings_data[ $setting_name ] ) ){

                                                                        if( is_array( $settings_data[ $setting_name ] ) ){
                                                                            if( isset( $settings_data[ $setting_name ][ $choice_name ] ) ){
                                                                                $selected = 'selected="selected"';
                                                                            }
                                                                        } else {
                                                                            if( (string) $settings_data[ $setting_name ] === (string) $choice_name ){
                                                                                $selected = 'selected="selected"';
                                                                            }
                                                                        }

                                                                    } else {
                                                                        //Make sure we also cover webhooks that settings haven't been saved yet
                                                                        if( $choice_name === $value ){
                                                                            $selected = 'selected="selected"';
                                                                        }
                                                                    }
                                                                ?>
                                                                <option value="<?php echo esc_attr( is_scalar( $choice_name ) ? (string) $choice_name : '' ); ?>" <?php echo $selected; ?>><?php echo esc_html( WPWHPRO()->helpers->translate( $choice_label, 'wpwhpro-page-actions' ) ); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    <?php endif; ?>
                                                </td>
                                                <td scope="row" valign="top">
                                                    <label class="wpwh-form-label" for="wpwh-input-id-<?php echo esc_attr( $setting_name ); ?>-<?php echo esc_attr( $webhook ); ?>">
                                                        <strong><?php echo esc_html( $setting['label'] ); ?></strong>
                                                    </label>
                                                </td>
                                                <td><?php echo wp_kses_post( $setting['description'] ); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                                <button
                                    type="button"
                                    class="wpwh-btn wpwh-btn--secondary wpwh-btn--sm"

                                    data-wpwh-event="save"
                                    data-wpwh-event-type="receive"
                                    data-wpwh-event-element="wpwhActionSettings<?php echo esc_attr( $webhook ); ?>"

                                    data-webhook-id="<?php echo esc_attr( $webhook ); ?>"
                                >
                                    <span><?php echo WPWHPRO()->helpers->translate( 'Save Settings', 'wpwhpro-page-actions' ); ?></span>
                                </button>
                            </form>
                        <?php else : ?>
                            <div class="wpwhpro-empty">
                                <?php echo WPWHPRO()->helpers->translate( 'For your current webhook are no settings available.', 'wpwhpro-page-actions' ); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<!-- Action argument modals -->
<?php if( ! empty( $actions ) ) : ?>
    <?php foreach( $actions as $identkey => $action ) :
        $is_active = $action['action'] === $active_trigger;
    ?>

        <div class="modal modal--lg fade" id="wpwhaction-argument-detail-modal-<?php echo esc_attr( $action['action'] ); ?>-action" tabindex="-1" role="dialog">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title"><?php echo WPWHPRO()->helpers->translate( 'Details for:', 'wpwhpro-page-actions' ); ?> action</h3>
                </div>
                <div class="modal-body">
                    <p><?php echo WPWHPRO()->helpers->translate( 'This argument is always required since it tells our plugin which wehook endpoint you are calling.', 'wpwhpro-page-actions' ); ?></p>
                    <p><?php echo wp_kses_post( sprintf( WPWHPRO()->helpers->translate( 'The argument can be defined within the URL as a query parameter (<code>&action=%s</code>), or within the payload (the real data of your request). Within external services such as Integromat, Pabbly or Zapier, we offer a predefined field for the argument.', 'wpwhpro-page-actions' ), esc_html( $action['action'] ) ) ); ?></p>
                    <p><?php echo WPWHPRO()->helpers->translate( 'For this webhook action, please set the <strong>action</strong> argument to', 'wpwhpro-page-actions' ); ?> <strong><?php echo esc_html( $action['action'] ); ?></strong></p>
                </div>
                </div>
            </div>
        </div>

        <?php foreach( $action['parameter'] as $param => $param_data ) :

            if( ! isset( $param_data['description'] ) || empty( $param_data['description'] ) ){
                continue;
            }

        ?>
            <div class="modal modal--lg fade" id="wpwhaction-argument-detail-modal-<?php echo esc_attr( $action['action'] ); ?>-<?php echo esc_attr( $param ); ?>" tabindex="-1" role="dialog">
                <div class="modal-dialog" role="document">
                    <div class="modal-content">
                    <div class="modal-header">
                        <h3 class="modal-title"><?php echo esc_html( WPWHPRO()->helpers->translate( 'Details for:', 'wpwhpro-page-actions' ) ); ?> <?php echo esc_html( $param ); ?></h3>
                    </div>
                    <?php if( isset( $param_data['premium'] ) && $param_data['premium'] ) : ?>
                        <div class="wpwh-go-pro">
                            <h4 class="mb-0"><?php echo WPWHPRO()->helpers->translate( 'Interested in this argument?', 'wpwhpro-page-actions' ); ?></h4>
                            <p>
                                <?php echo wp_kses_post( sprintf( WPWHPRO()->helpers->translate( 'Get full access to this and all other premium arguments with %s', 'wpwhpro-page-triggers' ), '<strong>' . esc_html( $this->page_title ) . ' Pro</strong>' ) ); ?>
                            </p>
                            <a href="<?php echo esc_url( 'https://wp-webhooks.com/compare-wp-webhooks-pro/?utm_source=wpwh&utm_medium=action-prem-' . rawurlencode( $action['action'] ) . '-arg-' . rawurlencode( $param ) . '&utm_campaign=Go%20Pro' ); ?>" target="_blank" class="wpwh-btn wpwh-btn--sm wpwh-btn--secondary" title="<?php echo esc_attr( WPWHPRO()->helpers->translate( 'Go Pro', 'wpwhpro-page-actions' ) ); ?>">
                                <?php echo WPWHPRO()->helpers->translate( 'Go Pro', 'wpwhpro-page-actions' ); ?>
                            </a>
                        </div>
                    <?php endif; ?>
                    <div class="modal-body">
                        <?php echo wp_kses_post( wpautop( $param_data['description'] ) ); ?>
                    </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

    <?php endforeach; ?>
<?php endif; ?>
