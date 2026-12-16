<?php
/**
 * Защита блоков HTML от типографа по CSS-селекторам.
 *
 * В режиме «вся страница» типограф обрабатывает готовый HTML целиком.
 * Нужно уметь оставить нетронутыми отдельные блоки: таблицы цен,
 * код, элементы с классом no-typograph.
 *
 * Поддерживаются простые селекторы (без комбинаторов и псевдоклассов):
 *   .cls        — элемент с классом cls
 *   #id         — элемент с id
 *   tag         — элемент с таким тегом (div, p, table...)
 *   [attr]      — элемент с атрибутом
 *   [attr=val]  — атрибут равен значению (кавычки необязательны)
 *   [attr~=val] — одно из значений через пробел
 *   [attr^=val] — начинается с
 *   [attr$=val] — заканчивается на
 *   [attr*=val] — содержит
 *   и их сочетания: div.no-typograph, table#prices
 *
 * Защищённый блок заменяется на комментарий-заглушку <!--ktp-...-->-
 * комментарии токенизатор считает тегом и не трогает, а после обработки
 * блок возвращается на место.
 *
 * @package KashenkoTypograph
 */

namespace Kashenko\Typograph;

defined( 'ABSPATH' ) || exit;

/**
 * Защита фрагментов HTML от обработки.
 */
final class HtmlProtector {

	/**
	 * Теги, которые никогда не имеют закрывающего.
	 *
	 * @var string[]
	 */
	private const VOID_TAGS = array(
		'area',
		'base',
		'br',
		'col',
		'embed',
		'hr',
		'img',
		'input',
		'link',
		'meta',
		'param',
		'source',
		'track',
		'wbr',
	);

	/**
	 * Защищает блоки, подходящие под селекторы.
	 *
	 * @param string   $html      Исходный HTML.
	 * @param string[] $selectors Список селекторов.
	 * @return array{0: string, 1: array<string, string>} HTML с заглушками и карта заглушек.
	 */
	public static function protect( string $html, array $selectors ): array {
		if ( '' === $html || empty( $selectors ) ) {
			return array( $html, array() );
		}

		$rules = self::parse_selectors( $selectors );

		if ( empty( $rules ) ) {
			return array( $html, array() );
		}

		/* Ищем все теги и комментарии с позициями в строке. */
		if ( ! preg_match_all( '/<!--.*?-->|<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s', $html, $matches, PREG_OFFSET_CAPTURE ) ) {
			return array( $html, array() );
		}

		$stack   = array();
		$ranges  = array();
		$map     = array();
		$hash    = substr( md5( $html ), 0, 8 );

		foreach ( $matches[0] as $match ) {
			$text = $match[0];
			$pos  = (int) $match[1];
			$len  = strlen( $text );

			if ( 0 === strpos( $text, '<!--' ) || 0 === strpos( $text, '<!' ) || 0 === strpos( $text, '<?' ) ) {
				continue;
			}

			if ( 1 === preg_match( '/^<\s*\//', $text ) ) {
				if ( ! preg_match( '/^<\s*\/\s*([a-zA-Z0-9:-]+)/', $text, $cm ) ) {
					continue;
				}

				$name = strtolower( $cm[1] );

				while ( ! empty( $stack ) ) {
					$top = array_pop( $stack );

					if ( $top['name'] === $name ) {
						if ( $top['protected'] && ! self::hasProtected( $stack ) ) {
							$ranges[] = array( $top['start'], $pos + $len );
						}

						break;
					}
				}

				continue;
			}

			if ( ! preg_match( '/^<\s*([a-zA-Z0-9:-]+)/', $text, $om ) ) {
				continue;
			}

			$name = strtolower( $om[1] );
			$self = ( 1 === preg_match( '/\/\s*>$/', $text ) ) || in_array( $name, self::VOID_TAGS, true );

			$matched = self::tag_matches( $text, $rules );

			if ( $self ) {
				if ( $matched && ! self::hasProtected( $stack ) ) {
					$ranges[] = array( $pos, $pos + $len );
				}

				continue;
			}

			$stack[] = array(
				'name'      => $name,
				'start'     => $pos,
				'protected' => $matched || self::hasProtected( $stack ),
			);
		}

		if ( empty( $ranges ) ) {
			return array( $html, array() );
		}

		/* Заменяем найденные диапазоны на комментарии-заглушки, с конца строки. */
		usort(
			$ranges,
			static function ( $a, $b ) {
				return $b[0] <=> $a[0];
			}
		);

		$index = 0;

		foreach ( $ranges as $range ) {
			$start = $range[0];
			$end   = $range[1];

			if ( $start < 0 || $end <= $start || $end > strlen( $html ) ) {
				continue;
			}

			$token           = '<!--ktp-' . $hash . '-' . $index . '-->';
			$map[ $token ]   = substr( $html, $start, $end - $start );
			$html            = substr( $html, 0, $start ) . $token . substr( $html, $end );
			$index++;
		}

		return array( $html, $map );
	}

	/**
	 * Возвращает защищённые блоки на место.
	 *
	 * @param string                $html Результат типографа.
	 * @param array<string, string> $map  Карта заглушек.
	 * @return string
	 */
	public static function restore( string $html, array $map ): string {
		if ( empty( $map ) || '' === $html ) {
			return $html;
		}

		return strtr( $html, $map );
	}

	/**
	 * Есть ли защищённый элемент в стеке.
	 *
	 * @param array $stack Стек элементов.
	 * @return bool
	 */
	private static function hasProtected( array $stack ): bool {
		foreach ( $stack as $item ) {
			if ( ! empty( $item['protected'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Подходит ли тег под какой-либо селектор.
	 *
	 * @param string $tag   Текст тега целиком.
	 * @param array  $rules Правила.
	 * @return bool
	 */
	private static function tag_matches( string $tag, array $rules ): bool {
		foreach ( $rules as $rule ) {
			if ( self::matches( $tag, $rule ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Подходит ли тег под правило.
	 *
	 * @param string $tag  Текст тега.
	 * @param array  $rule Правило.
	 * @return bool
	 */
	private static function matches( string $tag, array $rule ): bool {
		if ( '' !== $rule['name'] && ! preg_match( '/^<\s*' . preg_quote( $rule['name'], '/' ) . '\b/i', $tag ) ) {
			return false;
		}

		$attrs = self::attributes( $tag );

		if ( ! empty( $rule['id'] ) ) {
			if ( ! isset( $attrs['id'] ) || $attrs['id'] !== $rule['id'] ) {
				return false;
			}
		}

		if ( ! empty( $rule['classes'] ) ) {
			$list = isset( $attrs['class'] ) ? preg_split( '/\s+/', trim( $attrs['class'] ) ) : array();

			foreach ( $rule['classes'] as $class ) {
				if ( ! in_array( $class, $list, true ) ) {
					return false;
				}
			}
		}

		foreach ( $rule['attrs'] as $attr ) {
			$name = $attr['name'];
			$op   = $attr['op'];
			$want = $attr['value'];

			if ( ! array_key_exists( $name, $attrs ) ) {
				return false;
			}

			$have = $attrs[ $name ];

			if ( '' === $op ) {
				continue;
			}

			if ( '=' === $op && $have !== $want ) {
				return false;
			}

			if ( '~=' === $op && ! in_array( $want, preg_split( '/\s+/', trim( $have ) ), true ) ) {
				return false;
			}

			if ( '^=' === $op && 0 !== strpos( $have, $want ) ) {
				return false;
			}

			if ( '$=' === $op && substr( $have, -strlen( $want ) ) !== $want ) {
				return false;
			}

			if ( '*=' === $op && false === strpos( $have, $want ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Атрибуты тега.
	 *
	 * @param string $tag Текст тега.
	 * @return array<string, string>
	 */
	private static function attributes( string $tag ): array {
		$out = array();

		if ( ! preg_match_all( '/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/', $tag, $m, PREG_SET_ORDER ) ) {
			return $out;
		}

		foreach ( $m as $item ) {
			$name = strtolower( $item[1] );

			if ( '' !== ( $item[2] ?? '' ) ) {
				$value = $item[2];
			} elseif ( '' !== ( $item[3] ?? '' ) ) {
				$value = $item[3];
			} else {
				$value = $item[4] ?? '';
			}

			$out[ $name ] = $value;
		}

		return $out;
	}

	/**
	 * Разбирает список селекторов.
	 *
	 * @param string[] $selectors Селекторы.
	 * @return array<int, array{name: string, id: string, classes: string[], attrs: array}>
	 */
	private static function parse_selectors( array $selectors ): array {
		$rules = array();

		foreach ( $selectors as $selector ) {
			$selector = trim( (string) $selector );

			if ( '' === $selector ) {
				continue;
			}

			if ( ! preg_match( '/^([a-zA-Z][a-zA-Z0-9-]*)?((?:\.[a-zA-Z0-9_-]+|#[a-zA-Z0-9_-]+)*)((?:\[[^\]]*\])*)$/', $selector, $m ) ) {
				continue;
			}

			$name    = isset( $m[1] ) ? strtolower( $m[1] ) : '';
			$simple  = $m[2] ?? '';
			$attrsPart = $m[3] ?? '';
			$classes = array();
			$id      = '';

			if ( '' !== $simple ) {
				if ( preg_match_all( '/\.([a-zA-Z0-9_-]+)/', $simple, $cm ) ) {
					$classes = $cm[1];
				}

				if ( preg_match( '/#([a-zA-Z0-9_-]+)/', $simple, $im ) ) {
					$id = $im[1];
				}
			}

			$attrs = array();

			if ( '' !== $attrsPart && preg_match_all( '/\[([^\]]*)\]/', $attrsPart, $am ) ) {
				foreach ( $am[1] as $raw ) {
					$raw = trim( $raw );

					if ( '' === $raw ) {
						continue;
					}

					if ( preg_match( '/^([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*([~^$*]?=)\s*(?:"([^"]*)"|\'([^\']*)\'|(.*))$/', $raw, $mm ) ) {
						$value = $mm[3] ?? '';

						if ( '' === $value && isset( $mm[4] ) && '' !== $mm[4] ) {
							$value = $mm[4];
						} elseif ( '' === $value && isset( $mm[5] ) ) {
							$value = $mm[5];
						}

						$attrs[] = array(
							'name'  => strtolower( $mm[1] ),
							'op'    => $mm[2],
							'value' => $value,
						);
					} elseif ( preg_match( '/^([a-zA-Z_:][-a-zA-Z0-9_:.]*)$/', $raw, $mm ) ) {
						$attrs[] = array(
							'name'  => strtolower( $mm[1] ),
							'op'    => '',
							'value' => '',
						);
					}
				}
			}

			$rules[] = array(
				'name'    => $name,
				'id'      => $id,
				'classes' => $classes,
				'attrs'   => $attrs,
			);
		}

		return $rules;
	}
}