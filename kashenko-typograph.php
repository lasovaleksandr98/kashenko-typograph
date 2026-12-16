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
 * Загружает переводы плагина.
 *
 * Строки интерфейса написаны по-русски, поэтому русский перевод не
 * нужен: файлы .mo подхватятся из languages/ для других языков.
 */
add_action(
	'init',
	static function () {
		load_plugin_textdomain(
			'kashenko-typograph',
			false,
			dirname( plugin_basename( KASHENKO_TYPOGRAPH_FILE ) ) . '/languages'
		);
	}
);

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