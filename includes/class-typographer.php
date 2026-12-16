<?php
/**
 * Типографика: обёртка над библиотекой Yepteam\Typograph.
 *
 * Здесь хранятся настройки, собираются опции движка и кэшируются
 * результаты. Настройки — один массив в опции kashenko_typograph.
 *
 * @package KashenkoTypograph
 */

namespace Kashenko\Typograph;

defined( 'ABSPATH' ) || exit;

/**
 * Настройки и обработка текста.
 */
final class Typographer {

	/**
	 * Имя опции в базе.
	 */
	public const OPTION = 'kashenko_typograph';

	/**
	 * Движок типографа. Собирается один раз за запрос.
	 *
	 * @var \Yepteam\Typograph\Typograph|null
	 */
	private static $engine = null;

	/**
	 * Кэш результатов за текущий запрос: md5(текст) => результат.
	 *
	 * @var array<string, string>
	 */
	private static $cache = array();

	/**
	 * Настройки за текущий запрос.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $options = null;

	/**
	 * Настройки по умолчанию.
	 *
	 * Ни один тип записи не выбран: пока не выбрано, типограф
	 * ничего не обрабатывает.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'enabled'        => 1,
			'post_types'     => array(),
			'areas'          => array(
				'content'     => 1,
				'acf_wysiwyg' => 1,
				'acf_text'    => 1,
				'title'       => 0,
				'excerpt'     => 0,
			),
			'quotes'         => 1,
			'dash'           => 1,
			'ellipsis'       => 1,
			'short_word'     => 0,
			'preposition'    => 1,

			/*
			 * Свои слова, после которых нужен неразрывный пробел:
			 * по одному в строке или через запятую.
			 */
			'preposition_extra' => '',

			/*
			 * Типографировать всю страницу целиком: нужно для текста,
			 * зашитого прямо в шаблонах темы.
			 */
			'full_page'      => 0,

			'nbsp_number'    => 1,
			'nbsp_initial'   => 1,
			'nbsp_mdash'     => 1,
			'special'        => 1,

			/*
			 * Поля ACF типа text/textarea, которые выводятся внутрь
			 * HTML-атрибутов (class, id, href, style) или служебных мест.
			 * Их типографировать нельзя: неразрывный пробел внутри
			 * class, id или CSS-значения ломает вёрстку.
			 *
			 * Поддерживаются шаблоны со звёздочкой: *_link — любое поле,
			 * оканчивающееся на _link.
			 */
			'exclude_fields' => 'link, *_link, link_step, url, href, src, soc_link, bg, background, color, class, dop_class, dop-class, id, icon, flag, anchor, slug, code, style, target, rel, tel, phone, email, mail, rec, form, popup_form, promotion_form, shortcode, map, video, css, js',
		);
	}

	/**
	 * Настройки с учётом сохранённых значений.
	 *
	 * @return array<string, mixed>
	 */
	public static function options() {
		if ( null !== self::$options ) {
			return self::$options;
		}

		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$options = self::defaults();

		foreach ( $saved as $key => $value ) {
			if ( 'areas' === $key ) {
				$areas = is_array( $value ) ? $value : array();

				foreach ( $options['areas'] as $area => $default ) {
					if ( array_key_exists( $area, $areas ) ) {
						$options['areas'][ $area ] = empty( $areas[ $area ] ) ? 0 : 1;
					}
				}

				continue;
			}

			if ( array_key_exists( $key, $options ) ) {
				$options[ $key ] = $value;
			}
		}

		self::$options = $options;

		return self::$options;
	}

	/**
	 * Сбрасывает закэшированные настройки. Нужно после сохранения.
	 */
	public static function flush() {
		self::$options = null;
		self::$engine  = null;
		self::$cache   = array();
	}

	/**
	 * Включён ли типограф для типа записи.
	 *
	 * @param string $post_type Тип записи.
	 * @return bool
	 */
	public static function is_enabled_for( $post_type ) {
		$options = self::options();

		if ( empty( $options['enabled'] ) ) {
			return false;
		}

		$post_type = (string) $post_type;

		if ( '' === $post_type ) {
			return false;
		}

		return in_array( $post_type, array_map( 'strval', (array) $options['post_types'] ), true );
	}

	/**
	 * Типографирует текст, если типограф включён.
	 *
	 * @param string $text Исходный текст или HTML.
	 * @return string
	 */
	public static function process( $text ) {
		$options = self::options();

		if ( empty( $options['enabled'] ) ) {
			return $text;
		}

		if ( ! is_string( $text ) || '' === $text || strlen( $text ) < 2 ) {
			return $text;
		}

		$key = md5( $text );

		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}

		try {
			$result = self::engine()->format( $text );
		} catch ( \Throwable $e ) {
			// Типограф не должен ронять сайт: при любой ошибке
			// отдаём исходный текст.
			return $text;
		}

		if ( count( self::$cache ) > 300 ) {
			self::$cache = array();
		}

		self::$cache[ $key ] = $result;

		return $result;
	}

	/**
	 * Типографирует текст для конкретного типа записи.
	 *
	 * @param string $text      Исходный текст или HTML.
	 * @param string $post_type Тип записи.
	 * @return string
	 */
	public static function process_for_post( $text, $post_type ) {
		if ( ! self::is_enabled_for( $post_type ) ) {
			return $text;
		}

		return self::process( $text );
	}

	/**
	 * Типографирует текст для формы проверки в настройках.
	 *
	 * Не зависит от выключателя и выбранных типов записей — чтобы
	 * настройки можно было проверить сразу после установки.
	 *
	 * @param string $text Исходный текст.
	 * @return string
	 */
	public static function preview( $text ) {
		if ( ! is_string( $text ) || '' === trim( $text ) ) {
			return '';
		}

		try {
			return self::engine()->format( $text );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Движок типографа с текущими настройками.
	 *
	 * @return \Yepteam\Typograph\Typograph
	 */
	private static function engine() {
		if ( null !== self::$engine ) {
			return self::$engine;
		}

		$options = self::options();

		$dash = $options['dash'] ? array(
			'hyphen-to-mdash' => true,
			'hyphen-to-minus' => true,
			'mdash-to-ndash'  => true,
			'ndash-to-mdash'  => true,
			'hyphen-to-nbhy'  => true,
		) : array();

		$special = $options['special'] ? array(
			'copyright'  => true,
			'plus-minus' => true,
			'reg-mark'   => true,
			'times'      => true,
			'trade'      => true,
		) : array();

		$short_word = (int) $options['short_word'];

		$extra_words = array();

		if ( ! empty( $options['preposition_extra'] ) ) {
			$parts = preg_split( '/[\s,]+/', (string) $options['preposition_extra'], -1, PREG_SPLIT_NO_EMPTY );

			foreach ( $parts as $part ) {
				$extra_words[] = $part;
			}
		}

		self::$engine = new \Yepteam\Typograph\Typograph(
			array(
				'entities' => \Yepteam\Typograph\Typograph::ENTITIES_RAW,
				'ellipsis' => $options['ellipsis']
					? \Yepteam\Typograph\Typograph::ELLIPSIS_HELLIP
					: \Yepteam\Typograph\Typograph::ELLIPSIS_NONE,
				'quotes'   => $options['quotes'] ? array( array( '«', '»' ), array( '„', '“' ) ) : array(),
				'dash'     => $dash,
				'nbsp'     => array(
					'initial'           => (bool) $options['nbsp_initial'],
					'mdash'             => (bool) $options['nbsp_mdash'],
					'number'            => (bool) $options['nbsp_number'],
					'short-word'        => $short_word > 0 ? $short_word : false,
					'preposition'       => (bool) $options['preposition'],
					'preposition-extra' => $extra_words,
				),
				'special'  => $special,
			)
		);

		return self::$engine;
	}
}