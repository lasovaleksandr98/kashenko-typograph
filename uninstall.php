<?php
/**
 * Удаление данных плагина при удалении через админку.
 *
 * @package KashenkoTypograph
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'kashenko_typograph' );
delete_site_option( 'kashenko_typograph' );
delete_option( 'kashenko_typograph_cache_keys' );
delete_site_option( 'kashenko_typograph_cache_keys' );

/*
 * Удаляем транзиенты плагина: при удалении плагина они больше некому
 * чистить, а это мегабайты HTML в таблице wp_options.
 *
 * Сначала — по списку ключей через API транзиентов, затем подчищаем
 * остатки от старых версий, где список ключей ещё не вёлся.
 */
global $wpdb;

if ( isset( $wpdb ) ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_kt_html_%' OR option_name LIKE '_transient_timeout_kt_html_%'"
	);
}
