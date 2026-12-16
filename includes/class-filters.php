<?php
/**
 * Фильтры вывода: контент, заголовки, анонсы и поля ACF.
 *
 * Типограф работает на выводе и ничего не пишет в базу: в редакторе
 * текст остаётся чистым, а на сайте отдаётся уже с неразрывными
 * пробелами и правильными тире.
 *
 * @package KashenkoTypograph
 */

namespace Kashenko\Typograph;

defined( 'ABSPATH' ) || exit;

/**
 * Подключение фильтров.
 */
final class Filters {

	/**
	 * Тип записи основного запроса.
	 *
	 * Нужен для ACF-полей блоков: когда шорткод рендерит блок со
	 * страницы-донора, ACF отдаёт поля с типом page, хотя статья —
	 * это post. Ориентируемся на тип текущей страницы.
	 *
	 * @var string
	 */
	private static $queried_post_type = '';

	/**
	 * Включён ли для этого запроса режим «вся страница».
	 *
	 * Если да — фильтры the_content / the_title / ACF ничего не делают:
	 * иначе текст обработается дважды.
	 *
	 * @var bool
	 */
	private static $buffer_active = false;

	/**
	 * Кэш проверки исключения текущего запроса.
	 *
	 * @var bool|null
	 */
	private static $excluded_request = null;

	/**
	 * Вешает фильтры.
	 */
	public static function init() {
		add_action( 'wp', array( __CLASS__, 'capture_queried_post_type' ) );
		add_action( 'template_redirect', array( __CLASS__, 'start_buffer' ), 1 );

		/*
		 * Фильтры регистрируем всегда: режим «вся страница» теперь
		 * выбирается для каждого типа записи отдельно и становится
		 * известен только на template_redirect. Если буфер включён,
		 * фильтры ниже ничего не делают (см. $buffer_active), чтобы
		 * текст не обработался дважды.
		 */
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 20 );
		add_filter( 'the_excerpt', array( __CLASS__, 'filter_excerpt' ), 20 );
		add_filter( 'the_title', array( __CLASS__, 'filter_title' ), 20, 2 );

		if ( function_exists( 'acf_get_field' ) || class_exists( 'ACF' ) ) {
			add_filter( 'acf/format_value', array( __CLASS__, 'filter_acf_value' ), 5, 3 );
		}
	}

	/**
	 * Включает буферизацию вывода для режима «вся страница».
	 */
	public static function start_buffer() {
		if ( is_admin() || wp_doing_ajax() || is_feed() || is_404() ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		if ( ! self::is_type_allowed() ) {
			return;
		}

		/* Страница в списке исключений — не трогаем целиком. */
		if ( self::request_excluded() ) {
			return;
		}

		$type = self::current_type();

		/*
		 * Режим «вся страница» для этого типа записи может быть выключен —
		 * тогда работают обычные фильтры the_content / ACF по областям.
		 */
		if ( '' === $type || ! Typographer::is_full_page_for( $type ) ) {
			return;
		}

		self::$buffer_active = true;

		ob_start( array( __CLASS__, 'filter_full_page' ) );
	}

	/**
	 * Тип записи текущего запроса.
	 *
	 * @return string
	 */
	private static function current_type() {
		$type      = '';
		$object_id = get_queried_object_id();

		if ( $object_id ) {
			$type = get_post_type( $object_id );
			$type = $type ? $type : '';
		}

		if ( '' === $type && is_post_type_archive() ) {
			$query_type = get_query_var( 'post_type' );

			if ( is_array( $query_type ) ) {
				$query_type = reset( $query_type );
			}

			$type = (string) $query_type;
		}

		if ( '' === $type && ( is_home() || is_search() || is_category() || is_tag() || is_date() || is_author() || is_archive() ) ) {
			$type = 'post';
		}

		return (string) $type;
	}

	/**
	 * Разрешён ли тип записи текущей страницы.
	 *
	 * @return bool
	 */
	private static function is_type_allowed() {
		$type = self::current_type();

		if ( '' === $type ) {
			return true;
		}

		return Typographer::is_enabled_for( $type );
	}

	/**
	 * Типографирует готовый HTML страницы.
	 *
	 * @param string $html HTML документа.
	 * @return string
	 */
	public static function filter_full_page( $html ) {
		if ( ! is_string( $html ) || strlen( $html ) < 500 ) {
			return $html;
		}

		$head = ltrim( substr( $html, 0, 400 ) );

		// Не трогаем XML (карта сайта), JSON и прочие не-HTML ответы.
		if ( 0 === stripos( $head, '<?xml' ) ) {
			return $html;
		}

		if ( false === stripos( $head, '<!doctype' ) && false === stripos( $head, '<html' ) ) {
			return $html;
		}

		return Typographer::process_html( $html );
	}

	/**
	 * Запоминает тип записи основного запроса.
	 */
	public static function capture_queried_post_type() {
		$id = get_queried_object_id();

		if ( $id ) {
			$type = get_post_type( $id );

			if ( $type ) {
				self::$queried_post_type = $type;
			}
		}
	}

	/**
	 * Контент записи.
	 *
	 * @param string $content Контент.
	 * @return string
	 */
	public static function filter_content( $content ) {
		if ( self::$buffer_active || self::request_excluded() ) {
			return $content;
		}

		if ( ! is_string( $content ) || '' === $content || self::is_admin_context() ) {
			return $content;
		}

		$post_type = get_post_type();

		if ( ! $post_type ) {
			$post_type = self::$queried_post_type;
		}

		if ( '' === $post_type || ! Typographer::area_enabled( 'content', $post_type ) ) {
			return $content;
		}

		if ( Typographer::is_excluded_post( self::current_post_id() ) ) {
			return $content;
		}

		return Typographer::process_for_post( $content, $post_type );
	}

	/**
	 * Анонс записи.
	 *
	 * @param string $excerpt Анонс.
	 * @return string
	 */
	public static function filter_excerpt( $excerpt ) {
		if ( self::$buffer_active || self::request_excluded() ) {
			return $excerpt;
		}

		if ( ! is_string( $excerpt ) || '' === $excerpt || self::is_admin_context() ) {
			return $excerpt;
		}

		$post_type = get_post_type();

		if ( ! $post_type ) {
			$post_type = self::$queried_post_type;
		}

		if ( '' === $post_type || ! Typographer::area_enabled( 'excerpt', $post_type ) ) {
			return $excerpt;
		}

		if ( Typographer::is_excluded_post( self::current_post_id() ) ) {
			return $excerpt;
		}

		return Typographer::process_for_post( $excerpt, $post_type );
	}

	/**
	 * Заголовок записи.
	 *
	 * @param string $title   Заголовок.
	 * @param int    $post_id ID записи.
	 * @return string
	 */
	public static function filter_title( $title, $post_id = 0 ) {
		if ( self::$buffer_active || self::request_excluded() ) {
			return $title;
		}

		if ( ! is_string( $title ) || '' === $title || self::is_admin_context() ) {
			return $title;
		}

		$post_id   = (int) $post_id;
		$post_type = $post_id ? get_post_type( $post_id ) : '';

		if ( ! $post_type || ! Typographer::area_enabled( 'title', $post_type ) ) {
			return $title;
		}

		if ( Typographer::is_excluded_post( $post_id ) ) {
			return $title;
		}

		return Typographer::process_for_post( $title, $post_type );
	}

	/**
	 * ID текущей записи в цикле.
	 *
	 * @return int
	 */
	private static function current_post_id() {
		if ( function_exists( 'get_the_ID' ) ) {
			return (int) get_the_ID();
		}

		return 0;
	}

	/**
	 * Исключён ли текущий запрос (страница в списке исключений).
	 *
	 * Проверяется один раз за запрос: на странице прайса ACF-фильтр
	 * вызывается тысячи раз, и каждый раз гонять списки незачем.
	 *
	 * @return bool
	 */
	private static function request_excluded() {
		if ( null === self::$excluded_request ) {
			self::$excluded_request = Typographer::is_excluded_request();
		}

		return self::$excluded_request;
	}

	/**
	 * Значение поля ACF.
	 *
	 * Обрабатываем только текстовые поля: text, textarea, wysiwyg.
	 * Служебные text-поля (class, id, ссылки) пропускаем — их список
	 * задаётся в настройках.
	 *
	 * @param mixed $value   Значение поля.
	 * @param mixed $post_id ID записи, 'option' или 'term_12'.
	 * @param mixed $field   Массив описания поля.
	 * @return mixed
	 */
	public static function filter_acf_value( $value, $post_id = 0, $field = array() ) {
		if ( self::$buffer_active || self::request_excluded() ) {
			return $value;
		}

		if ( ! is_string( $value ) || '' === $value || self::is_admin_context() ) {
			return $value;
		}

		$field = is_array( $field ) ? $field : array();
		$type  = isset( $field['type'] ) ? (string) $field['type'] : '';
		$name  = isset( $field['name'] ) ? (string) $field['name'] : '';

		if ( 'wysiwyg' === $type ) {
			$area = 'acf_wysiwyg';
		} elseif ( 'text' === $type || 'textarea' === $type ) {
			$area = 'acf_text';

			if ( self::is_excluded_field( $name ) ) {
				return $value;
			}
		} else {
			return $value;
		}

		if ( self::looks_service_value( $value ) ) {
			return $value;
		}

		$field_post_type = self::resolve_post_type( $post_id );

		if ( ! Typographer::is_enabled_for( $field_post_type ) && ! Typographer::is_enabled_for( self::$queried_post_type ) ) {
			return $value;
		}

		/*
		 * Область ACF тоже своя для каждого типа записи: если для типа
		 * выключен wysiwyg или text, поле не обрабатывается.
		 */
		$area_ok = ( '' !== $field_post_type && Typographer::area_enabled( $area, $field_post_type ) )
			|| ( '' !== self::$queried_post_type && Typographer::area_enabled( $area, self::$queried_post_type ) );

		if ( ! $area_ok ) {
			return $value;
		}

		if ( is_numeric( $post_id ) && Typographer::is_excluded_post( (int) $post_id ) ) {
			return $value;
		}

		return Typographer::process( $value );
	}

	/**
	 * Тип записи по значению $post_id из ACF.
	 *
	 * @param mixed $post_id ID записи или строка вроде 'option'.
	 * @return string
	 */
	private static function resolve_post_type( $post_id ) {
		if ( ! is_numeric( $post_id ) ) {
			return '';
		}

		$type = get_post_type( (int) $post_id );

		return $type ? $type : '';
	}

	/**
	 * Поле исключено из обработки.
	 *
	 * Поддерживает шаблоны со звёздочкой: `*_link`, `link_*`.
	 *
	 * @param string $name Имя поля.
	 * @return bool
	 */
	private static function is_excluded_field( $name ) {
		if ( '' === $name ) {
			return false;
		}

		$options = Typographer::options();
		$list    = isset( $options['exclude_fields'] ) ? (string) $options['exclude_fields'] : '';

		if ( '' === $list ) {
			return false;
		}

		$items = preg_split( '/[\s,]+/', strtolower( $list ), -1, PREG_SPLIT_NO_EMPTY );
		$name  = strtolower( $name );

		foreach ( $items as $item ) {
			if ( $item === $name ) {
				return true;
			}

			if ( false !== strpos( $item, '*' ) ) {
				$pattern = '/^' . str_replace( '\*', '.*', preg_quote( $item, '/' ) ) . '$/';

				if ( preg_match( $pattern, $name ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Значение похоже на служебное: URL, CSS, JSON, id/класс.
	 *
	 * Дополнительная страховка, если поле не попало в список исключений.
	 *
	 * @param string $value Значение поля.
	 * @return bool
	 */
	private static function looks_service_value( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return true;
		}

		if ( preg_match( '#^(https?:)?//#i', $value ) || preg_match( '#^(mailto|tel):#i', $value ) ) {
			return true;
		}

		/* Одиночный токен без пробелов с признаками URL, CSS или JSON. */
		if ( ! preg_match( '/\s/u', $value ) && preg_match( '~[/\\\\:={};<>#]~', $value ) ) {
			return true;
		}

		/* CSS-функции вроде linear-gradient(...) или rgba(...). */
		if ( preg_match( '~^[a-z-]+\s*\(~i', $value ) && ! preg_match( '/[А-Яа-яЁё]/u', $value ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Контекст админки: не трогаем редактор и списки.
	 *
	 * @return bool
	 */
	private static function is_admin_context() {
		return is_admin() && ! wp_doing_ajax();
	}
}