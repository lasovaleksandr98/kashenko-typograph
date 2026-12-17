<?php
/**
 * Plugin Name:       KashenkoTypograph
 * Description:       Автоматическая типографика русского текста на выводе: неразрывные пробелы после предлогов и союзов, тире, кавычки, многоточия. Работает с контентом записей и полями ACF.
 * Version:           1.4.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Kashenko
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kashenko-typograph
 * Domain Path:       /languages
 *
 * @package KashenkoTypograph
 */

namespace Kashenko\Typograph;

defined( 'ABSPATH' ) || exit;

define( 'KASHENKO_TYPOGRAPH_VERSION', '1.4.0' );
define( 'KASHENKO_TYPOGRAPH_FILE', __FILE__ );
define( 'KASHENKO_TYPOGRAPH_DIR', __DIR__ );

require_once __DIR__ . '/lib/typograph/autoload.php';
require_once __DIR__ . '/includes/class-typographer.php';
require_once __DIR__ . '/includes/class-html-protector.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/class-filters.php';

Filters::init();

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-settings.php';

	Settings::init();
}

/**
 * Переводы: WordPress сам подгружает файлы .mo из languages/ по заголовку
 * Domain Path, поэтому load_plugin_textdomain() не вызываем.
 */

/**
 * При активации сохраняем настройки по умолчанию и сбрасываем кэш страниц.
 *
 * Ни один тип записи не выбран: пока пользователь не отметит нужные,
 * типограф ничего не обрабатывает. Но кэш страниц сбросить нужно сразу:
 * иначе после включения типографа сайт ещё сутки отдаёт старые страницы
 * из кэша плагина кэширования, и кажется, что ничего не изменилось.
 */
register_activation_hook(
	__FILE__,
	static function () {
		if ( false === get_option( Typographer::OPTION, false ) ) {
			add_option( Typographer::OPTION, Typographer::defaults() );
		}

		Typographer::purge_page_caches();
	}
);

/**
 * При деактивации чистим транзиенты плагина.
 */
register_deactivation_hook(
	__FILE__,
	static function () {
		Typographer::flush();
	}
);

/**
 * Сбрасываем кэш готовых страниц при изменении контента, меню и терминов.
 *
 * Кэш «всей страницы» — транзиент с готовым HTML на сутки. Без этих хуков
 * после правки записи плагин мог ещё до суток отдавать старый HTML (в том
 * числе со старыми nonce), даже когда кэш страниц уже сброшен.
 * Кэш самих плагинов кэширования тут не трогаем — они чистятся сами.
 */
add_action(
	'save_post',
	static function ( $post_id ) {
		if (
			wp_is_post_revision( $post_id ) ||
			wp_is_post_autosave( $post_id ) ||
			( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
		) {
			return;
		}

		Typographer::clear_cache();
	}
);

add_action( 'deleted_post', static function () { Typographer::clear_cache(); } );
add_action( 'created_term', static function () { Typographer::clear_cache(); } );
add_action( 'edited_term', static function () { Typographer::clear_cache(); } );
add_action( 'delete_term', static function () { Typographer::clear_cache(); } );
add_action( 'wp_update_nav_menu', static function () { Typographer::clear_cache(); } );
add_action( 'acf/save_post', static function () { Typographer::clear_cache(); } );

/*
 * Смена темы или обновление плагинов меняют весь HTML — сбрасываем
 * и транзиенты типографа, и кэш страниц.
 */
add_action( 'switch_theme', static function () { Typographer::flush(); } );
add_action( 'upgrader_process_complete', static function () { Typographer::flush(); } );