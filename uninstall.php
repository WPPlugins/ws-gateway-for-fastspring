<?php
/**
 * Remove the plugin's settings when it is deleted. Orders and their notes stay.
 *
 * @package WSGFS
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_ws_fastspring_settings' );
