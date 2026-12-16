<?php
/**
 * Plugin Name:       KashenkoTypograph
 * Description:       Автоматическая типографика русского текста на выводе: неразрывные пробелы после предлогов и союзов, тире, кавычки, многоточия. Работает с контентом записей и полями ACF.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Kashenko
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kashenko-typograph
 *
 * @package KashenkoTypograph
 */

namespace Kashenko\Typograph;

defined( 'ABSPATH' ) || exit;

define( 'KASHENKO_TYPOGRAPH_VERSION', '1.0.0' );
define( 'KASHENKO_TYPOGRAPH_FILE', __FILE__ );
define( 'KASHENKO_TYPOGRAPH_DIR', __DIR__ );

require_once __DIR__ . '/lib/typograph/autoload.php';
require_once __DIR__ . '/includes/class-typographer.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/class-filters.php';

Filters::init();

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-settings.php';

	Settings::init();
}

/**
 * При активации сохраняем настройки по умолчанию.
 *
 * Ни один тип записи не выбран: пока пользователь не отметит нужные,
 * типограф ничего не обрабатывает.
 */
register_activation_hook(
	__FILE__,
	static function () {
		if ( false === get_option( Typographer::OPTION, false ) ) {
			add_option( Typographer::OPTION, Typographer::defaults() );
		}
	}
);