<?php
/**
 * Deinstallation: Optionen und Metadaten entfernen, eingebettete Kopien löschen.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Räumt Optionen, Metadaten und eingebettete Kopien beim Deinstallieren auf.
 */
function mvaik_uninstall_cleanup() {
	global $wpdb;

	// Eingebettete Kopien löschen.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_mvaik_burned_files'" );
	foreach ( $rows as $serialized ) {
		$files = maybe_unserialize( $serialized );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				if ( is_string( $file ) && file_exists( $file ) ) {
					wp_delete_file( $file );
				}
			}
		}
	}

	// Metadaten entfernen.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_mvaik_flagged','_mvaik_burned_map','_mvaik_burned_files')" );

	// Option entfernen.
	delete_option( 'mvaik_settings' );
}

mvaik_uninstall_cleanup();
