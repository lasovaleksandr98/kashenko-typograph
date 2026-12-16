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

echo "\nЗначения по умолчанию\n";
$defaults = Typographer::defaults();
assert_same( 'enabled = 1', $defaults['enabled'], 1 );
assert_same( 'post_types пуст', $defaults['post_types'], array() );
assert_same( 'country: preposition = 1', $defaults['preposition'], 1 );
assert_same( 'short_word = 0', $defaults['short_word'], 0 );
assert_same( 'full_page = 0', $defaults['full_page'], 0 );
assert_same( 'исключения содержат *_link', strpos( $defaults['exclude_fields'], '*_link' ) !== false, true );

echo "\nТест-раннер: прошло $passed, провалено $failed\n";

exit( $failed > 0 ? 1 : 0 );