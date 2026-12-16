<?php
/**
 * Публичные функции плагина.
 *
 * kt_typograph() — короткое имя для шаблонов, kashenko_typograph() —
 * полное. Обе типографируют произвольную строку и возвращают её.
 *
 * @package KashenkoTypograph
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'kashenko_typograph' ) ) {
	/**
	 * Типографирует текст.
	 *
	 * Удобно для текста, зашитого в шаблоне:
	 * echo kashenko_typograph( 'Запишитесь на прием' );
	 *
	 * @param string $text Исходный текст.
	 * @return string
	 */
	function kashenko_typograph( $text ) {
		return \Kashenko\Typograph\Typographer::process( (string) $text );
	}
}

if ( ! function_exists( 'kt_typograph' ) ) {
	/**
	 * Короткий алиас kashenko_typograph().
	 *
	 * @param string $text Исходный текст.
	 * @return string
	 */
	function kt_typograph( $text ) {
		return kashenko_typograph( $text );
	}
}