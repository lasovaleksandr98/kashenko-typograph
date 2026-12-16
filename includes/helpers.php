<?php
/**
 * Публичные функции плагина.
 *
 * kashenko_typograph() типографирует произвольную строку и возвращает её.
 * Удобно для текста, зашитого в шаблоне:
 *
 *     echo kashenko_typograph( 'Запишитесь на прием' );
 *
 * Имя функции совпадает с именем плагина (kashenko-typograph), чтобы
 * не занимать в WordPress короткий общий префикс.
 *
 * @package KashenkoTypograph
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'kashenko_typograph' ) ) {
	/**
	 * Типографирует текст.
	 *
	 * @param string $text Исходный текст.
	 * @return string
	 */
	function kashenko_typograph( $text ) {
		return \Kashenko\Typograph\Typographer::process( (string) $text );
	}
}