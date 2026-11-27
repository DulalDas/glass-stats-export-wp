<?php
/**
 * Remove stats table and options on uninstall.
 *
 * @package GlassStatsExport
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'gse_hits' ); // phpcs:ignore WordPress.DB
delete_option( 'gse_shares' );
delete_option( 'gse_db_version' );
