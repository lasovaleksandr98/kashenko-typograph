<?php
/**
 * Удаление данных плагина при удалении через админку.
 *
 * @package KashenkoTypograph
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'kashenko_typograph' );
delete_site_option( 'kashenko_typograph' );