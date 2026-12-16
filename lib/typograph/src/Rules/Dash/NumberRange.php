<?php

namespace Yepteam\Typograph\Rules\Dash;

use Yepteam\Typograph\Helpers\TokenHelper;
use Yepteam\Typograph\Rules\BaseRule;

/**
 * Числовой диапазон: дефис или тире между числами превращается в короткое
 * тире (ndash) без пробелов.
 *
 *   10-15 минут    → 10–15 минут
 *   от 3 - 5 дней  → от 3–5 дней
 *   5 — 10 штук    → 5–10 штук
 *
 * Не трогает:
 *   — цепочки из трёх и более чисел: телефон 78-30-87, дата 2024-12-31;
 *   — число со знаком «плюс» перед ним: +7-495;
 *   — одиночное число со знаком «минус»: слева нет числа.
 *
 * Правило запускается раньше остальных правил тире, поэтому дефис между
 * числами не успевает превратиться в неразрывный дефис (nbhy).
 *
 * @package KashenkoTypograph
 */
final class NumberRange extends BaseRule
{
    /**
     * Символ короткого тире.
     */
    private const NDASH = '–';

    /**
     * @param int   $index   Индекс токена.
     * @param array $tokens  Массив всех токенов.
     * @param array $options Настройки типографа.
     * @return void
     */
    public static function apply(int $index, array &$tokens, array $options): void
    {
        if (empty($options['dash']['number-range'])) {
            return;
        }

        $type = $tokens[$index]['type'] ?? '';

        /*
         * Минус не трогаем: «−5» — это знак числа, а не диапазон.
         *
         * Учитываем и сущности: на обычном WordPress до нашего фильтра
         * отрабатывает wptexturize и превращает « - » в &#8211;. Такой
         * тире приходит уже не токеном ndash, а токеном entity — без
         * этой ветки диапазоны с пробелами на чистом WP не работали бы.
         */
        if ('entity' === $type) {
            $entity = strtolower(trim((string) ($tokens[$index]['value'] ?? '')));

            if (!in_array($entity, array('&#8211;', '&#8212;', '&#x2013;', '&#x2014;', '&ndash;', '&mdash;'), true)) {
                return;
            }
        } elseif (!in_array($type, array('hyphen', 'nbhy', 'ndash', 'mdash'), true)) {
            return;
        }

        $left  = self::neighbourNumber($tokens, $index, -1);
        $right = self::neighbourNumber($tokens, $index, 1);

        if (false === $left || false === $right) {
            return;
        }

        /* Цепочка из трёх и более чисел — телефон или дата. */
        if (self::isChain($tokens, $left, -1) || self::isChain($tokens, $right, 1)) {
            return;
        }

        /* Перед левым числом стоит «+» — это телефонный номер. */
        $before = self::rawNeighbour($tokens, $left, -1);

        if (false !== $before && 'plus' === ($tokens[$before]['type'] ?? '')) {
            return;
        }

        self::dropSpacesBetween($tokens, $left, $right);

        $tokens[$index] = array(
            'type'  => 'ndash',
            'value' => self::NDASH,
        );

        !empty($options['debug']) && TokenHelper::logRule($tokens[$index], __CLASS__ . ':' . __LINE__);
    }

    /**
     * Ближайшее число слева или справа, через пробелы и теги.
     *
     * @param array $tokens Массив токенов.
     * @param int   $index  Индекс токена.
     * @param int   $dir    -1 влево, 1 вправо.
     * @return int|false
     */
    private static function neighbourNumber(array $tokens, int $index, int $dir): int|false
    {
        $i = $index;

        while (true) {
            $i += $dir;

            if (!isset($tokens[$i])) {
                return false;
            }

            $type = $tokens[$i]['type'] ?? '';

            if (in_array($type, array('space', 'nbsp', 'tag', 'empty'), true)) {
                continue;
            }

            return 'number' === $type ? $i : false;
        }
    }

    /**
     * Соседний токен без учёта пробелов и тегов, любого типа.
     *
     * @param array $tokens Массив токенов.
     * @param int   $index  Индекс токена.
     * @param int   $dir    -1 влево, 1 вправо.
     * @return int|false
     */
    private static function rawNeighbour(array $tokens, int $index, int $dir): int|false
    {
        $i = $index;

        while (true) {
            $i += $dir;

            if (!isset($tokens[$i])) {
                return false;
            }

            if (in_array($tokens[$i]['type'] ?? '', array('space', 'nbsp', 'tag', 'empty'), true)) {
                continue;
            }

            return $i;
        }
    }

    /**
     * Число входит в цепочку вида «78-30-87» или «2024-12-31».
     *
     * @param array $tokens   Массив токенов.
     * @param int   $numIndex Индекс числа.
     * @param int   $dir      Направление поиска: -1 влево, 1 вправо.
     * @return bool
     */
    private static function isChain(array $tokens, int $numIndex, int $dir): bool
    {
        $i = $numIndex + $dir;

        while (isset($tokens[$i]) && 'tag' === ($tokens[$i]['type'] ?? '')) {
            $i += $dir;
        }

        if (!isset($tokens[$i])) {
            return false;
        }

        if (!in_array($tokens[$i]['type'] ?? '', array('hyphen', 'nbhy', 'ndash', 'mdash', 'entity'), true)) {
            return false;
        }

        if ('entity' === ($tokens[$i]['type'] ?? '')) {
            $entity = strtolower(trim((string) ($tokens[$i]['value'] ?? '')));

            if (!in_array($entity, array('&#8211;', '&#8212;', '&#x2013;', '&#x2014;', '&ndash;', '&mdash;'), true)) {
                return false;
            }
        }

        $j = $i + $dir;

        while (isset($tokens[$j]) && 'tag' === ($tokens[$j]['type'] ?? '')) {
            $j += $dir;
        }

        return isset($tokens[$j]) && 'number' === ($tokens[$j]['type'] ?? '');
    }

    /**
     * Убирает пробелы между числами и тире.
     *
     * @param array $tokens Массив токенов.
     * @param int   $left   Индекс левого числа.
     * @param int   $right  Индекс правого числа.
     * @return void
     */
    private static function dropSpacesBetween(array &$tokens, int $left, int $right): void
    {
        for ($i = $left + 1; $i < $right; $i++) {
            if (in_array($tokens[$i]['type'] ?? '', array('space', 'nbsp'), true)) {
                $tokens[$i] = array(
                    'type'  => 'empty',
                    'value' => '',
                );
            }
        }
    }
}