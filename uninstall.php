<?php
/**
 * Удаление данных плагина при удалении через админку.
 *
 * @package KashenkoTypograph
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'kashenko_typograph' );
delete_site_option( 'kashenko_typograph' );

/*
 * Удаляем транзиенты плагина: при удалении плагина они больше некому
 * чистить, а это мегабайты HTML в таблице wp_options.
 */
global $wpdb;

if ( isset( $wpdb ) ) {
	$wpdb->query(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_kt_html_%' OR option_name LIKE '_transient_timeout_kt_html_%'"
	);
}