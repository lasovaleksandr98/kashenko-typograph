<?php
/**
 * Минимальный раннер тестов: без PHPUnit и без WordPress.
 *
 * Запуск: php tests/run.php
 *
 * @package KashenkoTypograph
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/fake-wp/' );

/*
 * Заглушки функций WordPress, которые нужны классу настроек.
 */
function get_option( $name, $default = false ) {
	global $kt_test_options;

	return $kt_test_options[ $name ] ?? $default;
}

function update_option( $name, $value ) {
	global $kt_test_options;

	$kt_test_options[ $name ] = $value;

	return true;
}

function delete_option( $name ) {
	global $kt_test_options;

	unset( $kt_test_options[ $name ] );

	return true;
}

function delete_site_option( $name ) {
	return delete_option( $name );
}

function delete_transient( $name ) {
	global $kt_test_options;

	unset( $kt_test_options[ '_transient_' . $name ] );

	return true;
}

function sanitize_text_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function wp_unslash( $value ) {
	return $value;
}

function get_post_types( $args = array(), $output = 'names' ) {
	$types = array(
		'post'       => (object) array( 'name' => 'post', 'labels' => (object) array( 'name' => 'Записи' ) ),
		'page'       => (object) array( 'name' => 'page', 'labels' => (object) array( 'name' => 'Страницы' ) ),
		'attachment' => (object) array( 'name' => 'attachment', 'labels' => (object) array( 'name' => 'Медиа' ) ),
	);

	return 'objects' === $output ? $types : array_keys( $types );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_textarea_field( $text ) {
	return trim( preg_replace( '/[\r\n]+/', "\n", strip_tags( (string) $text ) ) );
}

function add_filter() {}
function add_action() {}
function do_action() {}
function register_setting() {}
function add_options_page() {}
function add_settings_section() {}
function wp_cache_flush() {}
function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

function wp_json_encode( $value ) {
	return json_encode( $value, JSON_UNESCAPED_UNICODE );
}

require __DIR__ . '/../lib/typograph/autoload.php';
require __DIR__ . '/../includes/class-typographer.php';
require __DIR__ . '/../includes/class-html-protector.php';
require __DIR__ . '/../includes/class-settings.php';

use Kashenko\Typograph\Typographer;
use Kashenko\Typograph\Settings;

$kt_test_options = array();

$passed = 0;
$failed = 0;

/**
 * Проверка значения.
 *
 * @param string $label Описание.
 * @param mixed  $actual Фактически полученное.
 * @param mixed  $expected Ожидаемое.
 * @param string $context Контекст при ошибке.
 */
function assert_same( string $label, $actual, $expected, string $context = '' ): void {
	global $passed, $failed;

	if ( $actual === $expected ) {
		$passed++;
		echo "  OK   $label\n";
		return;
	}

	$failed++;
	echo "  FAIL $label\n";
	echo '       ожидалось: ' . var_export( $expected, true ) . "\n";
	echo '       получено:  ' . var_export( $actual, true ) . "\n";

	if ( '' !== $context ) {
		echo "       $context\n";
	}
}

/**
 * Типографирует строку с нужными опциями.
 *
 * @param string $text    Исходный текст.
 * @param array  $options Опции nbsp.
 * @return string
 */
function typo( string $text, array $options = array() ): string {
	$base = array(
		'entities' => \Yepteam\Typograph\Typograph::ENTITIES_RAW,
		'nbsp'     => array(
			'initial'           => true,
			'mdash'             => true,
			'number'            => true,
			'short-word'        => false,
			'preposition'       => true,
			'preposition-extra' => array(),
		),
	);

	$base['nbsp'] = array_merge( $base['nbsp'], $options );

	$t = new \Yepteam\Typograph\Typograph( $base );

	return str_replace( "\u{00A0}", '~', $t->format( $text ) );
}

echo "Словарь предлогов, союзов и частиц\n";
assert_same( 'предлог «и»', typo( 'и узнайте' ), 'и~узнайте' );
assert_same( 'предлог «с»', typo( 'с Wavelight' ), 'с~Wavelight' );
assert_same( 'предлог «для» (3 буквы)', typo( 'для консультации' ), 'для~консультации' );
assert_same( 'союз «или»', typo( 'или позвоните' ), 'или~позвоните' );
assert_same( 'предлог «через»', typo( 'через день' ), 'через~день' );
assert_same( 'предлог «между»', typo( 'между нами' ), 'между~нами' );
assert_same( 'предлог «согласно»', typo( 'согласно приказу' ), 'согласно~приказу' );
assert_same( 'частица «ли» — к предыдущему', typo( 'подходит ли вам' ), 'подходит~ли вам' );
assert_same( 'составной предлог', typo( 'в течение месяца' ), 'в~течение~месяца' );
assert_same( 'составной предлог 2', typo( 'в соответствии с приказом' ), 'в~соответствии~с~приказом' );
assert_same( 'в том числе', typo( 'в том числе' ), 'в~том~числе' );
assert_same( 'за счёт', typo( 'за счёт клиники' ), 'за~счёт~клиники' );
assert_same( 'то есть', typo( 'то есть бесплатно' ), 'то~есть~бесплатно' );
assert_same( 'из-за', typo( 'из-за угла' ), 'из‑за~угла' );
assert_same( 'после запятой не клеим', typo( 'и, возможно, он' ), 'и, возможно, он' );
assert_same( 'не трогаем HTML-атрибуты', typo( '<a href="и тест">и текст</a>' ), '<a href="и тест">и~текст</a>' );
assert_same( 'внутри code не трогаем', typo( '<code>и тест</code> или да' ), '<code>и тест</code> или~да' );
assert_same( 'внутри pre не трогаем', typo( '<pre>и тест</pre> или да' ), '<pre>и тест</pre> или~да' );
assert_same( 'внутри title не трогаем', typo( '<title>и тест</title><p>и тест</p>' ), '<title>и тест</title><p>и~тест</p>' );
assert_same(
	'свои слова',
	typo( 'например лазерная', array( 'preposition-extra' => array( 'например' ) ) ),
	'например~лазерная'
);
assert_same( 'слово без предлога не клеим', typo( 'врач пришёл' ), 'врач пришёл' );
assert_same( 'короткие слова выключены', typo( 'цена руб.' ), 'цена руб.' );

echo "\nПравило по длине (short-word)\n";
assert_same( 'short-word=2', typo( 'врач пришёл', array( 'short-word' => 2 ) ), 'врач пришёл' );
assert_same( 'short-word=2, «и»', typo( 'и пациент', array( 'short-word' => 2 ) ), 'и~пациент' );

echo "\nТокенизация отступов (память)\n";
$deep = str_repeat( "\t\t\t\t\t<p>и тест</p>\n", 1000 );
$t    = new \Yepteam\Typograph\Typograph();
$out  = $t->format( $deep );
$tabs = 0;
foreach ( $t->getTokens() as $tk ) {
	if ( is_array( $tk ) && ( $tk['type'] ?? '' ) === 'tab' ) {
		$tabs++;
	}
}
assert_same( 'отступ схлопнут: табов не больше строк', $tabs <= 1000, true );
assert_same( 'токенов на 1000 строк меньше 10000', count( $t->getTokens() ) < 10000, true );
assert_same( 'текст после отступа обработан', strpos( $out, "\u{00A0}" ) !== false, true );
assert_same( 'отступ сохранён (есть ведущий таб)', strpos( $out, "\t<p>" ) !== false, true );

echo "\nДиапазоны чисел\n";
assert_same( 'дефис между числами', typo( '10-15 минут' ), '10–15~минут' );
assert_same( 'тире с пробелами', typo( 'от 3 - 5 дней' ), 'от~3–5~дней' );
assert_same( 'длинное тире между числами', typo( '5 — 10 штук' ), '5–10~штук' );
assert_same( 'телефон не трогаем', typo( '78-30-87' ), "78\u{2011}30\u{2011}87" );
assert_same( 'дата не трогаем', typo( '2024-12-31' ), "2024\u{2011}12\u{2011}31" );
assert_same( 'минус не трогаем', strpos( typo( 't = -5' ), '–' ) === false, true );
assert_same( 'сущность ndash (wptexturize)', typo( 'от 3 &#8211; 5 дней' ), 'от~3–5~дней' );
assert_same( 'сущность mdash', typo( '5 &#8212; 10 штук' ), '5–10~штук' );

echo "\nСокращения\n";
assert_same( 'т.е.', typo( 'т.е. и т.д.' ), 'т.е.~и~т.д.' );
assert_same( 'г. и ул.', typo( 'г. Омск, ул. Ленина' ), 'г.~Омск, ул.~Ленина' );
assert_same( 'конец предложения не клеим', typo( 'Он пришёл. Врач сказал.' ), 'Он пришёл. Врач сказал.' );
assert_same( 'после слова с точкой не клеим', typo( 'Это слово. Другое' ), 'Это слово. Другое' );

echo "\nЗащита блоков селекторами\n";
$html = '<div class="a"><p>и он</p><div class="no-typograph"><p>и он</p></div></div>';
$res  = \Kashenko\Typograph\HtmlProtector::protect( $html, array( '.no-typograph' ) );
assert_same( 'блок заменён заглушкой', count( $res[1] ), 1 );
assert_same( 'возврат на место', \Kashenko\Typograph\HtmlProtector::restore( $res[0], $res[1] ), $html );
assert_same( 'несовпадающий селектор', count( \Kashenko\Typograph\HtmlProtector::protect( $html, array( '.other' ) )[1] ), 0 );
assert_same( 'селектор по id', count( \Kashenko\Typograph\HtmlProtector::protect( '<span id="x">и он</span>', array( '#x' ) )[1] ), 1 );
assert_same( 'селектор по тегу', count( \Kashenko\Typograph\HtmlProtector::protect( '<table><tr><td>и он</td></tr></table>', array( 'table' ) )[1] ), 1 );
assert_same( 'селектор по атрибуту', count( \Kashenko\Typograph\HtmlProtector::protect( '<div data-no="1">и он</div>', array( '[data-no]' ) )[1] ), 1 );

echo "\nСанитизация настроек\n";

$clean = Settings::sanitize(
	array(
		'enabled'           => 1,
		'post_types'        => array( 'post', 'page', 'bad_type', '<script>alert(1)</script>' ),
		'areas'             => array( 'content' => 1 ),
		'preposition'       => 1,
		'preposition_extra' => "также, поэтому\nкоторые",
		'short_word'        => 99,
		'full_page'         => 1,
		'exclude_fields'    => 'link, *_link',
	)
);

assert_same( 'типы переданы', implode( ',', $clean['post_types'] ), 'post,page' );
assert_same( 'несуществующий тип отброшен', in_array( 'bad_type', $clean['post_types'], true ), false );
assert_same( 'short_word ограничен сверху', $clean['short_word'], 5 );
assert_same( 'short_word отрицательный → 0', Settings::sanitize( array( 'short_word' => -7 ) )['short_word'], 0 );
assert_same( 'areas свернуты в 0/1', $clean['areas']['title'], 0 );
assert_same( 'areas включённая область сохранена', $clean['areas']['content'], 1 );
assert_same( 'preposition сохранён', $clean['preposition'], 1 );
assert_same( 'full_page сохранён', $clean['full_page'], 1 );
assert_same( 'exclude_fields сохранён', $clean['exclude_fields'], 'link, *_link' );
assert_same( 'свои слова сохранены', $clean['preposition_extra'], "также, поэтому\nкоторые" );
assert_same( 'пустой ввод → значения по умолчанию', Settings::sanitize( array() )['enabled'], 0 );
assert_same( 'пустой список типов', Settings::sanitize( array() )['post_types'], array() );

echo "\nМатрица настроек по типам записей\n";
$clean2 = Settings::sanitize(
	array(
		'enabled'  => 1,
		'per_type' => array(
			'post' => array( 'content' => 1, 'acf_text' => 1 ),
			'page' => array( 'full_page' => 1 ),
		),
		'range'        => 1,
		'abbreviation' => 0,
		'exclude_ids'  => '1088, 2139; drop table',
		'exclude_slugs' => 'price, contacts',
		'exclude_templates' => 'page-pris.php',
		'exclude_selectors' => ".no-typograph\n.price-table",
	)
);
assert_same( 'типы из матрицы', implode( ',', $clean2['post_types'] ), 'post,page' );
assert_same( 'post: контент включён', $clean2['per_type']['post']['content'], 1 );
assert_same( 'post: вся страница выключена', $clean2['per_type']['post']['full_page'], 0 );
assert_same( 'page: вся страница включена', $clean2['per_type']['page']['full_page'], 1 );
assert_same( 'page: контент выключен', $clean2['per_type']['page']['content'], 0 );
assert_same( 'range сохранён', $clean2['range'], 1 );
assert_same( 'abbreviation выключен', $clean2['abbreviation'], 0 );
assert_same( 'ID исключений очищены', $clean2['exclude_ids'], '1088, 2139' );
assert_same( 'ярлыки исключений сохранены', $clean2['exclude_slugs'], 'price, contacts' );
assert_same( 'шаблоны исключений сохранены', $clean2['exclude_templates'], 'page-pris.php' );
assert_same( 'селекторы исключений сохранены', $clean2['exclude_selectors'], ".no-typograph\n.price-table" );
assert_same( 'тип без галочек выключен', Settings::sanitize( array( 'per_type' => array() ) )['post_types'], array() );

echo "\nСброс кэша типографа\n";
$kt_test_options[ Typographer::CACHE_KEYS_OPTION ] = array( 'kt_html_a', 'kt_html_b' );
$kt_test_options['_transient_kt_html_a']         = 'x';
Typographer::clear_cache();
assert_same( 'список ключей удалён', get_option( Typographer::CACHE_KEYS_OPTION, 'нет' ), 'нет' );
assert_same( 'транзиент удалён', get_option( '_transient_kt_html_a', 'нет' ), 'нет' );

echo "\nЗначения по умолчанию\n";
$defaults = Typographer::defaults();
assert_same( 'enabled = 1', $defaults['enabled'], 1 );
assert_same( 'range = 1', $defaults['range'], 1 );
assert_same( 'abbreviation = 1', $defaults['abbreviation'], 1 );
assert_same( 'per_type пуст', $defaults['per_type'], array() );
assert_same( 'exclude_ids пуст', $defaults['exclude_ids'], '' );
assert_same( 'exclude_selectors пуст', $defaults['exclude_selectors'], '' );
assert_same( 'post_types пуст', $defaults['post_types'], array() );
assert_same( 'country: preposition = 1', $defaults['preposition'], 1 );
assert_same( 'short_word = 0', $defaults['short_word'], 0 );
assert_same( 'full_page = 0', $defaults['full_page'], 0 );
assert_same( 'исключения содержат *_link', strpos( $defaults['exclude_fields'], '*_link' ) !== false, true );

echo "\nТест-раннер: прошло $passed, провалено $failed\n";

exit( $failed > 0 ? 1 : 0 );