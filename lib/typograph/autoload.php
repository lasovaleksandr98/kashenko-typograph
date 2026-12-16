<?php
/**
 * Автозагрузчик библиотеки Yepteam\Typograph.
 *
 * Библиотека лежит в lib/typograph/src и подключается без Composer,
 * чтобы плагин можно было поставить на любой сайт простым копированием.
 *
 * @package KashenkoTypograph
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'Yepteam\\Typograph\\';

		if ( 0 !== strncmp( $class, $prefix, strlen( $prefix ) ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = __DIR__ . '/src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_file( $file ) ) {
			require $file;
		}
	}
);