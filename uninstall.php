<?php
/**
 * Désinstallation : les tables (classification, parties, bilans) sont gardées,
 * sauf si l'option « cm_delete_data » vaut 1.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
if ( '1' === (string) get_option( 'cm_delete_data' ) ) {
	global $wpdb;
	foreach ( array( 'questions', 'modules', 'parties', 'tirages' ) as $t ) {
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'cm_' . $t ); // phpcs:ignore
	}
	foreach ( array( 'cm_settings', 'cm_imprevus', 'cm_db_version', 'cm_seed_version', 'cm_delete_data' ) as $o ) {
		delete_option( $o );
	}
}
