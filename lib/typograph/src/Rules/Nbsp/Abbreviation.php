<?php

namespace Yepteam\Typograph\Rules\Nbsp;

use Yepteam\Typograph\Helpers\TokenHelper;
use Yepteam\Typograph\Rules\BaseRule;

/**
 * Неразрывный пробел после сокращений: «т.е.», «т.д.», «и др.», «г.», «ул.».
 *
 *    т.е. и т.д.     → т.е.&nbsp;и т.д.
 *    г. Омск, ул. …  → г.&nbsp;Омск, ул.&nbsp;…
 *
 * Сокращение определяется по словарю: назад от пробела собираются слова
 * и точки («т», «.», «е», «.» → «т.е.»), и если получилось известное
 * сокращение — пробел становится неразрывным.
 *
 * Обычное слово с точкой в конце предложения в словарь не попадает,
 * поэтому между предложениями пробел остаётся обычным.
 *
 * @package KashenkoTypograph
 */
final class Abbreviation extends BaseRule
{
    /**
     * Сокращения, после которых пробел должен быть неразрывным.
     *
     * Пишутся через точку, в нижнем регистре: сравнение идёт после
     * приведения к нижнему регистру.
     *
     * @var string[]
     */
    public static array $abbreviations = array(
        // составные: «и др.», «и т.д.»
        'т.е.', 'т.д.', 'т.п.', 'т.к.', 'т.н.', 'т.о.',
        'др.', 'пр.', 'проч.',
        'напр.', 'ок.', 'прим.', 'см.', 'ср.',
        // адрес, организация
        'г.', 'гг.', 'гор.', 'ул.', 'пер.', 'просп.', 'пл.', 'эт.',
        'д.', 'корп.', 'кв.', 'оф.', 'стр.', 'им.',
        // документы
        'рис.', 'табл.', 'сх.', 'фото',
        'разд.',
        'ст.', 'ч.', 'п.', 'пп.', 'абз.', 'гл.',
        // деньги и единицы
        'руб.', 'коп.', 'тыс.', 'млн.', 'млрд.',
        'сек.', 'мин.', 'час.', 'сут.', 'нед.', 'мес.',
        'кг.', 'гр.', 'мг.', 'мкг.', 'мл.', 'л.', 'мм.', 'см.', 'м.', 'км.',
        'шт.', 'уп.', 'фл.', 'амп.', 'таб.', 'кап.',
    );

    /**
     * Готовый словарь для быстрого поиска.
     *
     * @var array<string, bool>|null
     */
    private static ?array $lookup = null;

    /**
     * @param int   $index   Индекс токена.
     * @param array $tokens  Массив всех токенов.
     * @param array $options Настройки типографа.
     * @return void
     */
    public static function apply(int $index, array &$tokens, array $options): void
    {
        if (empty($options['nbsp']['abbreviation'])) {
            return;
        }

        if (($tokens[$index]['type'] ?? '') !== 'space') {
            return;
        }

        $dot = self::prevSignificant($tokens, $index);

        if (false === $dot || 'dot' !== ($tokens[$dot]['type'] ?? '')) {
            return;
        }

        $abbreviation = self::abbreviationBefore($tokens, $dot);

        if ('' === $abbreviation) {
            return;
        }

        $lookup = self::lookup();

        if (!isset($lookup[$abbreviation])) {
            return;
        }

        /* После пробела должно быть слово, число или ссылка — не конец строки. */
        $next = self::nextSignificant($tokens, $index);

        if (false === $next) {
            return;
        }

        $next_type = $tokens[$next]['type'] ?? '';

        if (!in_array($next_type, array('word', 'number', 'char', 'quote', 'url', 'email'), true)) {
            return;
        }

        $tokens[$index] = array(
            'type'  => 'nbsp',
            'value' => "\u{00A0}",
        );

        !empty($options['debug']) && TokenHelper::logRule($tokens[$index], __CLASS__ . ':' . __LINE__);
    }

    /**
     * Собирает сокращение назад от точки.
     *
     * @param array $tokens Массив токенов.
     * @param int   $dot    Индекс точки.
     * @return string
     */
    private static function abbreviationBefore(array $tokens, int $dot): string
    {
        $text  = '';
        $steps = 0;
        $i     = $dot;

        while ($i >= 0 && $steps < 12) {
            $type = $tokens[$i]['type'] ?? '';

            if (!in_array($type, array('word', 'dot', 'char'), true)) {
                break;
            }

            $text = (string) ($tokens[$i]['value'] ?? '') . $text;
            $i--;
            $steps++;
        }

        return mb_strtolower(trim($text), 'UTF-8');
    }

    /**
     * Ближайший значимый токен влево (не пробел, не тег).
     *
     * @param array $tokens Массив токенов.
     * @param int   $index  Индекс токена.
     * @return int|false
     */
    private static function prevSignificant(array $tokens, int $index): int|false
    {
        for ($i = $index - 1; $i >= 0; $i--) {
            if (in_array($tokens[$i]['type'] ?? '', array('space', 'nbsp', 'tag', 'empty'), true)) {
                continue;
            }

            return $i;
        }

        return false;
    }

    /**
     * Ближайший значимый токен вправо (не пробел, не тег).
     *
     * @param array $tokens Массив токенов.
     * @param int   $index  Индекс токена.
     * @return int|false
     */
    private static function nextSignificant(array $tokens, int $index): int|false
    {
        $count = count($tokens);

        for ($i = $index + 1; $i < $count; $i++) {
            if (in_array($tokens[$i]['type'] ?? '', array('space', 'nbsp', 'tag', 'empty'), true)) {
                continue;
            }

            return $i;
        }

        return false;
    }

    /**
     * Словарь сокращений.
     *
     * @return array<string, bool>
     */
    private static function lookup(): array
    {
        if (null !== self::$lookup) {
            return self::$lookup;
        }

        self::$lookup = array_fill_keys(self::$abbreviations, true);

        return self::$lookup;
    }
}