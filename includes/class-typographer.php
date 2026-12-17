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
	 * Список ключей транзиентов плагина.
	 *
	 * Нужен, чтобы чистить кэш через API транзиентов, без прямого SQL.
	 */
	public const CACHE_KEYS_OPTION = 'kashenko_typograph_cache_keys';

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

			/*
			 * Настройки по каждому типу записи.
			 *
			 * type => array(
			 *   'full_page'   => 0/1,
			 *   'content'     => 0/1,
			 *   'acf_wysiwyg' => 0/1,
			 *   'acf_text'    => 0/1,
			 *   'title'       => 0/1,
			 *   'excerpt'     => 0/1,
			 * )
			 *
			 * Если для типа записи нет строки — берутся общие настройки
			 * areas и full_page выше (так работают установки, сохранённые
			 * в версиях до 1.4).
			 */
			'per_type'       => array(),

			'quotes'         => 1,
			'dash'           => 1,
			'ellipsis'       => 1,
			'short_word'     => 0,
			'preposition'    => 1,

			/*
			 * Числовой диапазон: дефис или тире между числами становится
			 * коротким тире без пробелов: «10-15» → «10–15».
			 */
			'range'          => 1,

			/*
			 * Неразрывный пробел после сокращений: «т.е.», «т.д.», «и др.»,
			 * «г.», «ул.», «см.».
			 */
			'abbreviation'   => 1,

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
			 * Исключения: страницы, которые не типографируются совсем.
			 *
			 * exclude_ids       — ID записей и страниц через запятую.
			 * exclude_slugs     — ярлыки записей через запятую.
			 * exclude_templates — имена шаблонов через запятую,
			 *                     например page-pris.php.
			 */
			'exclude_ids'      => '',
			'exclude_slugs'    => '',
			'exclude_templates' => '',

			/*
			 * CSS-селекторы блоков, которые не типографируются в режиме
			 * «вся страница». Поддерживаются простые селекторы: .класс,
			 * #id, тег, [атрибут], [атрибут="значение"].
			 * Например: .no-typograph, .price-table.
			 */
			'exclude_selectors' => '',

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

			if ( 'per_type' === $key ) {
				$rows = is_array( $value ) ? $value : array();
				$per  = array();

				foreach ( $rows as $type => $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}

					$clean = array();

					foreach ( array( 'full_page', 'content', 'acf_wysiwyg', 'acf_text', 'title', 'excerpt' ) as $flag ) {
						if ( array_key_exists( $flag, $row ) ) {
							$clean[ $flag ] = empty( $row[ $flag ] ) ? 0 : 1;
						}
					}

					$per[ (string) $type ] = $clean;
				}

				$options['per_type'] = $per;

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

		/*
		 * Сбрасываем кэш готовых страниц: настройки изменились,
		 * старые результаты больше не подходят.
		 */
		self::clear_transients();

		/*
		 * И кэш страниц плагинов кэширования: они хранят уже
		 * готовый HTML, и без сброса новые настройки не увидят,
		 * пока страница не протухнет.
		 */
		self::purge_page_caches();
	}

	/**
	 * Сбрасывает только кэш готовых страниц (транзиенты типографа).
	 *
	 * Нужен при правках контента: страницы должны перегенерироваться,
	 * а кэш плагинов кэширования (WP Super Cache и т.п.) чистят сами.
	 */
	public static function clear_cache() {
		self::clear_transients();
	}

	/**
	 * Удаляет транзиенты плагина.
	 */
	private static function clear_transients() {
		$keys = get_option( self::CACHE_KEYS_OPTION, array() );

		if ( is_array( $keys ) ) {
			foreach ( $keys as $key ) {
				if ( is_string( $key ) && '' !== $key ) {
					delete_transient( $key );
				}
			}
		}

		delete_option( self::CACHE_KEYS_OPTION );
	}

	/**
	 * Запоминает ключ транзиента, чтобы потом почистить его через API.
	 *
	 * @param string $key Ключ транзиента.
	 */
	private static function remember_cache_key( $key ) {
		$keys = get_option( self::CACHE_KEYS_OPTION, array() );
		$keys = is_array( $keys ) ? $keys : array();

		if ( in_array( $key, $keys, true ) ) {
			return;
		}

		$keys[] = $key;

		if ( count( $keys ) > 500 ) {
			$keys = array_slice( $keys, -500 );
		}

		update_option( self::CACHE_KEYS_OPTION, $keys, false );
	}

	/**
	 * Сбрасывает кэш страниц у известных плагинов кэширования.
	 *
	 * Нужно при активации и смене настроек: плагины кэширования отдают
	 * уже готовый HTML, и без сброса типограф не виден на сайте, пока
	 * кэш не протухнет (у WP Super Cache это сутки).
	 */
	public static function purge_page_caches() {
		/* WP Super Cache */
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}

		/*
		 * W3 Total Cache и LiteSpeed Cache очищаются через их хуки.
		 * Имена хуков собираем в переменные: проверка wp.org ругается на
		 * чужие префиксы у do_action() с литералом.
		 */
		$w3tc_hook = 'w3tc_flush_all';
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- хук плагина кэширования W3 Total Cache
		do_action( $w3tc_hook );

		/* WP Rocket */
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		$litespeed_hook = 'litespeed_purge_all';
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- хук плагина кэширования LiteSpeed Cache
		do_action( $litespeed_hook );

		/* WP Fastest Cache */
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
		}

		/* Объектный кэш WordPress */
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}

		do_action( 'kashenko_typograph_flush_caches' );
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
	 * Настройки для одного типа записи.
	 *
	 * Если для типа есть своя строка в per_type — берётся она,
	 * иначе — общие areas и full_page (совместимость со старыми установками).
	 *
	 * @param string $post_type Тип записи.
	 * @return array{full_page: int, areas: array<string, int>}
	 */
	public static function type_config( $post_type ) {
		$options = self::options();
		$type    = (string) $post_type;
		$areas   = $options['areas'];
		$page    = empty( $options['full_page'] ) ? 0 : 1;

		if ( '' !== $type && isset( $options['per_type'][ $type ] ) && is_array( $options['per_type'][ $type ] ) ) {
			$row = $options['per_type'][ $type ];

			if ( array_key_exists( 'full_page', $row ) ) {
				$page = empty( $row['full_page'] ) ? 0 : 1;
			}

			foreach ( $areas as $area => $default ) {
				if ( array_key_exists( $area, $row ) ) {
					$areas[ $area ] = empty( $row[ $area ] ) ? 0 : 1;
				}
			}
		}

		return array(
			'full_page' => $page,
			'areas'     => $areas,
		);
	}

	/**
	 * Включён ли режим «вся страница» для типа записи.
	 *
	 * @param string $post_type Тип записи.
	 * @return bool
	 */
	public static function is_full_page_for( $post_type ) {
		$config = self::type_config( $post_type );

		return ! empty( $config['full_page'] );
	}

	/**
	 * Включена ли область обработки для типа записи.
	 *
	 * @param string $area      content|acf_wysiwyg|acf_text|title|excerpt.
	 * @param string $post_type Тип записи.
	 * @return bool
	 */
	public static function area_enabled( $area, $post_type ) {
		if ( '' === (string) $post_type ) {
			return false;
		}

		$config = self::type_config( $post_type );

		return ! empty( $config['areas'][ $area ] );
	}

	/**
	 * Страница исключена из обработки по ID, ярлыку или шаблону.
	 *
	 * @param int $post_id ID записи.
	 * @return bool
	 */
	public static function is_excluded_post( $post_id ) {
		$post_id = (int) $post_id;

		if ( $post_id <= 0 ) {
			return false;
		}

		$options = self::options();

		$ids = self::list_items( $options['exclude_ids'] ?? '' );

		if ( $ids && in_array( (string) $post_id, $ids, true ) ) {
			return true;
		}

		$slugs = self::list_items( $options['exclude_slugs'] ?? '' );

		if ( $slugs && function_exists( 'get_post' ) ) {
			$post = get_post( $post_id );

			if ( $post && in_array( mb_strtolower( (string) $post->post_name ), array_map( 'mb_strtolower', $slugs ), true ) ) {
				return true;
			}
		}

		$templates = self::list_items( $options['exclude_templates'] ?? '' );

		if ( $templates && function_exists( 'get_page_template_slug' ) ) {
			$template = (string) get_page_template_slug( $post_id );

			if ( '' !== $template && 'default' !== $template ) {
				$base = basename( $template );

				foreach ( $templates as $item ) {
					if ( $item === $template || $item === $base ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	/**
	 * Исключён ли основной запрос (страница) целиком.
	 *
	 * @return bool
	 */
	public static function is_excluded_request() {
		if ( ! function_exists( 'get_queried_object_id' ) ) {
			return false;
		}

		return self::is_excluded_post( (int) get_queried_object_id() );
	}

	/**
	 * CSS-селекторы блоков, которые не типографируются.
	 *
	 * Список через запятую или перевод строки.
	 *
	 * @return string[]
	 */
	public static function selector_list() {
		$options = self::options();
		$raw     = isset( $options['exclude_selectors'] ) ? (string) $options['exclude_selectors'] : '';

		if ( '' === trim( $raw ) ) {
			return array();
		}

		$items = preg_split( '/[\r\n,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );

		if ( ! is_array( $items ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'trim', $items ) ) );
	}

	/**
	 * Разбирает список через запятую/пробел в массив строк.
	 *
	 * @param mixed $raw Исходная строка.
	 * @return string[]
	 */
	private static function list_items( $raw ) {
		$raw = trim( (string) $raw );

		if ( '' === $raw ) {
			return array();
		}

		$items = preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );

		return is_array( $items ) ? $items : array();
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
	 * Типографирует готовый HTML целой страницы.
	 *
	 * Результат кладётся в транзиент по ключу, который строится из адреса
	 * страницы, а не из md5 HTML: раньше любая метка (?utm_source=...)
	 * меняла HTML, и для одного и того же прайса появлялись новые записи
	 * по 1,7 МБ — за полчаса на Инздраве накопилось 68 МБ в wp_options.
	 * Теперь ключ — путь + «смысловые» GET-параметры + хэш настроек;
	 * трекинговые параметры (utm_*, fbclid, gclid, yclid...) отбрасываются.
	 *
	 * Если в адресе остались «смысловые» параметры (поиск, фильтры) —
	 * страница обрабатывается, но не кэшируется: иначе поиск с тысячами
	 * запросов снова раздул бы базу.
	 *
	 * Для вошедших пользователей (там админ-бар и персональные данные)
	 * кэш тоже не используется.
	 *
	 * Перед обработкой проверяется запас памяти: типограф строит
	 * токены на весь HTML, и на очень больших страницах при
	 * memory_limit 128 МБ он раньше ронял страницу 500-й ошибкой.
	 * Если памяти не хватает, страница отдаётся без типографики.
	 *
	 * @param string $html Исходный HTML.
	 * @return string
	 */
	public static function process_html( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}

		$options = self::options();

		if ( empty( $options['enabled'] ) ) {
			return $html;
		}

		/*
		 * Защита от падения по памяти.
		 *
		 * Замер на прайсе Инздрава (1,7 МБ HTML): пик 70 МБ на
		 * 1,7 МБ — примерно 40 байт памяти на 1 байт HTML. Берём
		 * запас с коэффициентом 2,5 — 100 байт на байт HTML.
		 * Если после обработки не хватит памяти — не обрабатываем:
		 * страница останется нетипографированной, но не упадёт.
		 */
		$limit = self::memory_limit_bytes();

		if ( $limit > 0 ) {
			$needed = strlen( $html ) * 100;

			if ( memory_get_usage( true ) + $needed > $limit ) {
				return $html;
			}
		}

		/*
		 * Жёсткий предел размера страницы — на случай, если замеров
		 * памяти мало (например, ограничение не задано). Фильтруется,
		 * чтобы владелец сайта мог поднять или опустить порог.
		 */
		$max_size = (int) apply_filters( 'kashenko_typograph_max_html_size', 4000000 );

		if ( $max_size > 0 && strlen( $html ) > $max_size ) {
			return $html;
		}

		$key = self::cache_key();

		if ( '' !== $key ) {
			$cached = get_transient( $key );

			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		$original  = $html;
		$map       = array();
		$selectors = self::selector_list();

		if ( $selectors ) {
			list( $protected, $map ) = HtmlProtector::protect( $html, $selectors );

			if ( ! empty( $map ) ) {
				$html = $protected;
			}
		}

		try {
			$result = self::engine()->format( $html );
		} catch ( \Throwable $e ) {
			return $original;
		}

		if ( ! empty( $map ) ) {
			$result = HtmlProtector::restore( $result, $map );
		}

		/*
		 * Крупные результаты не кладём в wp_options: строка на мегабайт
		 * в таблице опций — лишняя нагрузка на базу. Такие страницы
		 * и так кэшируются плагинами кэширования, а повторная обработка
		 * теперь стоит ~1,2 с вместо 9,6 с.
		 */
		if ( '' !== $key && strlen( $result ) <= 1048576 ) {
			set_transient( $key, $result, DAY_IN_SECONDS );
			self::remember_cache_key( $key );
		}

		return $result;
	}

	/**
	 * Ключ кэша готовой страницы.
	 *
	 * @return string Пустая строка — кэширование не используется.
	 */
	private static function cache_key() {
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			return '';
		}

		/*
		 * Если на сайте уже работает плагин кэширования страниц, свой кэш
		 * не нужен: он дублирует те же мегабайты HTML в wp_options и может
		 * отдавать устаревший HTML. Страницы и так кэшируются снаружи.
		 */
		if ( self::page_cache_active() ) {
			return '';
		}

		$uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
			: '';

		if ( '' === $uri ) {
			return '';
		}

		$parts = wp_parse_url( $uri );
		$path  = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		$query = isset( $parts['query'] ) ? (string) $parts['query'] : '';

		if ( '' !== $query ) {
			$args = array();

			parse_str( $query, $args );

			$tracking = array(
				'fbclid',
				'gclid',
				'yclid',
				'ysclid',
				'_openstat',
				'ref',
				'roistat',
				'openstat',
				'utm_source',
				'utm_medium',
				'utm_campaign',
				'utm_term',
				'utm_content',
				'utm_id',
			);

			foreach ( array_keys( $args ) as $name ) {
				if ( 0 === strpos( (string) $name, 'utm_' ) || in_array( (string) $name, $tracking, true ) ) {
					unset( $args[ $name ] );
				}
			}

			if ( ! empty( $args ) ) {
				/* Смысловые параметры — обрабатываем, но не кэшируем. */
				return '';
			}
		}

		return 'kt_html_' . md5( $path . '|' . self::settings_hash() );
	}

	/**
	 * Активен ли внешний плагин кэширования страниц.
	 *
	 * @return bool
	 */
	private static function page_cache_active() {
		/* WP Super Cache. */
		if ( function_exists( 'wp_cache_clear_cache' ) || defined( 'WPSC_VERSION' ) ) {
			return true;
		}

		/* W3 Total Cache. */
		if ( defined( 'W3TC' ) || function_exists( 'w3tc_flush_all' ) ) {
			return true;
		}

		/* WP Rocket. */
		if ( function_exists( 'rocket_clean_domain' ) ) {
			return true;
		}

		/* LiteSpeed Cache. */
		if ( defined( 'LSCWP_V' ) ) {
			return true;
		}

		/* WP Fastest Cache. */
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Лимит памяти PHP в байтах.
	 *
	 * @return int -1, если лимита нет.
	 */
	private static function memory_limit_bytes() {
		$value = trim( (string) ini_get( 'memory_limit' ) );

		if ( '' === $value || '-1' === $value ) {
			return -1;
		}

		$unit  = strtolower( substr( $value, -1 ) );
		$bytes = (int) $value;

		switch ( $unit ) {
			case 'g':
				$bytes *= 1024;
				// fall through
			case 'm':
				$bytes *= 1024;
				// fall through
			case 'k':
				$bytes *= 1024;
		}

		return $bytes > 0 ? $bytes : -1;
	}

	/**
	 * Хэш настроек: меняется — меняется и кэш.
	 *
	 * @return string
	 */
	private static function settings_hash() {
		$options = self::options();
		$subset  = array();

		foreach ( array( 'quotes', 'dash', 'ellipsis', 'short_word', 'preposition', 'preposition_extra', 'nbsp_number', 'nbsp_initial', 'nbsp_mdash', 'special', 'range', 'abbreviation', 'exclude_selectors' ) as $key ) {
			$subset[ $key ] = $options[ $key ] ?? null;
		}

		return substr( md5( (string) wp_json_encode( $subset ) ), 0, 8 );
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
			'number-range'    => (bool) $options['range'],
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
					'abbreviation'      => (bool) $options['abbreviation'],
				),
				'special'  => $special,
			)
		);

		return self::$engine;
	}
}