<?php

namespace Yepteam\Typograph\Rules\Nbsp;

use Yepteam\Typograph\Helpers\TokenHelper;
use Yepteam\Typograph\Rules\BaseRule;

/**
 * Неразрывные пробелы по словарю: предлоги, союзы, частицы.
 *
 * Правило ShortWord работает по длине слова и поэтому клеит любые
 * короткие слова («врач~пришёл»). Здесь наоборот: клеятся только
 * служебные слова из списков, независимо от их длины, — «или»,
 * «для», «через», «между», «согласно».
 *
 * Два направления:
 *   - предлоги и союзы — к следующему слову («для&nbsp;вас»);
 *   - частицы бы/ли/же — к предыдущему («подходит&nbsp;ли»).
 *
 * Составные предлоги («в течение», «в соответствии», «за счёт»)
 * склеиваются цепочкой: первое слово клеит второе, второе — следующее.
 *
 * @package KashenkoTypograph
 */
final class Preposition extends BaseRule
{
    /**
     * Предлоги и союзы: неразрывный пробел после слова.
     *
     * @var string[]
     */
    public static array $glue_after = [
        // однобуквенные и короткие предлоги и союзы
        'а', 'в', 'во', 'да', 'до', 'за', 'и', 'из', 'изо', 'к', 'ко', 'на',
        'над', 'надо', 'не', 'ни', 'но', 'о', 'об', 'обо', 'от', 'ото',
        'по', 'под', 'подо', 'при', 'про', 'с', 'со', 'у',
        // предлоги длиннее двух букв
        'без', 'безо', 'благодаря', 'ввиду', 'вдоль', 'взамен', 'включая',
        'вместо', 'вне', 'внутри', 'возле', 'вокруг', 'вопреки', 'вплоть',
        'вроде', 'вслед', 'вследствие', 'для', 'меж', 'между', 'мимо',
        'навстречу', 'наперекор', 'наподобие', 'напротив', 'наряду',
        'насчёт', 'около', 'перед', 'передо', 'поверх', 'подле', 'позади',
        'помимо', 'поперёк', 'после', 'посреди', 'путём', 'ради',
        'рядом', 'сквозь', 'согласно', 'сообразно', 'соответственно',
        'среди', 'спустя', 'через', 'чрез',
        // предлоги через дефис
        'из-за', 'из-под',
        // союзы, союзные слова и частицы — к следующему слову
        'будто', 'ведь', 'вот', 'даже', 'едва', 'если', 'же', 'зато',
        'именно', 'или', 'либо', 'лишь', 'когда', 'коли', 'кроме',
        'нежели', 'пока', 'поскольку', 'потому', 'поэтому', 'притом',
        'причём', 'словно', 'так', 'также', 'то', 'тоже', 'только',
        'хотя', 'чем', 'что', 'чтобы', 'чуть', 'якобы',
    ];

    /**
     * Частицы: неразрывный пробел перед словом.
     *
     * @var string[]
     */
    public static array $glue_before = [
        'б', 'бы', 'ж', 'же', 'ли', 'ль',
    ];

    /**
     * Составные предлоги: слово => предыдущее слово.
     *
     * Первое слово цепочки клеится само (оно есть в $glue_after),
     * а хвост цепочки должен приклеить следующее слово.
     *
     * @var array<string, string>
     */
    public static array $chain = [
        'время'         => 'во',
        'отличие'       => 'в',
        'отношении'     => 'в',
        'области'       => 'в',
        'продолжение'   => 'в',
        'протяжении'    => 'на',
        'процессе'      => 'в',
        'результате'    => 'в',
        'связи'         => 'в',
        'случае'        => 'в',
        'соответствии'  => 'в',
        'сравнению'     => 'по',
        'счёт'          => 'за',
        'течение'       => 'в',
        'том'           => 'в',
        'условиях'      => 'в',
        'целях'         => 'в',
        'числе'         => 'том',
        'зависимости'   => 'в',
        'мере'          => 'по',
        'основании'     => 'на',
        'поводу'        => 'по',
        'помощи'        => 'при',
        'помощью'       => 'с',
        'силу'          => 'в',
        'целью'         => 'с',
        'есть'          => 'то',
    ];

    /**
     * Составные предлоги через дефис.
     *
     * @var string[]
     */
    public static array $hyphenated = [
        'из-за', 'из-под',
    ];

    /**
     * Кэш словарей для быстрого поиска.
     *
     * @var array{after: array<string,bool>, before: array<string,bool>}|null
     */
    private static ?array $lookup = null;

    /**
     * Подпись набора своих слов, для которого построен словарь.
     *
     * @var string|null
     */
    private static ?string $lookup_key = null;

    /**
     * Расстановка неразрывных пробелов по словарю.
     *
     * @param int   $index   Индекс токена.
     * @param array $tokens  Массив всех токенов.
     * @param array $options Настройки типографа.
     * @return void
     */
    public static function apply(int $index, array &$tokens, array $options): void
    {
        if (empty($options['nbsp']['preposition'])) {
            return;
        }

        if (!in_array($tokens[$index]['type'], ['word', 'char'], true)) {
            return;
        }

        $word = self::normalize($tokens[$index]['value']);

        if ('' === $word) {
            return;
        }

        $lookup = self::lookup($options['nbsp']['preposition-extra'] ?? []);

        $prev_index = TokenHelper::findPrevToken($tokens, $index);

        // Второе слово составного слова через дефис: «кто-то», «где-то».
        // Составные предлоги «из-за», «из-под» наоборот — клеят следующее слово.
        if (false !== $prev_index && in_array($tokens[$prev_index]['type'], ['hyphen', 'nbhy'], true)) {
            $before_hyphen = TokenHelper::findPrevToken($tokens, $prev_index, ['word', 'char']);

            if (false !== $before_hyphen) {
                $compound = self::normalize($tokens[$before_hyphen]['value']) . '-' . $word;

                if (in_array($compound, self::$hyphenated, true)) {
                    self::glueNext($index, $tokens);
                }
            }

            return;
        }

        if (isset($lookup['after'][$word])) {
            self::glueNext($index, $tokens);
        }

        if (isset($lookup['before'][$word])) {
            self::gluePrev($index, $tokens);
            return;
        }

        // Хвост составного предлога: «в течение», «в соответствии».
        if (isset(self::$chain[$word])) {
            $prev_word = self::prevWord($tokens, $index);

            if ('' !== $prev_word && self::$chain[$word] === $prev_word) {
                self::glueNext($index, $tokens);
            }
        }
    }

    /**
     * Ставит неразрывный пробел после слова.
     *
     * @param int   $index  Индекс токена.
     * @param array $tokens Массив всех токенов.
     * @return void
     */
    private static function glueNext(int $index, array &$tokens): void
    {
        $space_index = TokenHelper::findNextToken($tokens, $index, ['space', 'nbsp']);

        if (false === $space_index) {
            return;
        }

        if ('nbsp' === $tokens[$space_index]['type']) {
            return;
        }

        $next_index = TokenHelper::findNextToken($tokens, $space_index);

        if (false === $next_index) {
            return;
        }

        $next_type = $tokens[$next_index]['type'] ?? '';

        if (!in_array($next_type, ['word', 'number', 'char', 'quote', 'url', 'email'], true)) {
            return;
        }

        $tokens[$space_index] = [
            'type'  => 'nbsp',
            'value' => "\u{00A0}",
        ];
    }

    /**
     * Ставит неразрывный пробел перед словом.
     *
     * @param int   $index  Индекс токена.
     * @param array $tokens Массив всех токенов.
     * @return void
     */
    private static function gluePrev(int $index, array &$tokens): void
    {
        $space_index = TokenHelper::findPrevToken($tokens, $index, ['space', 'nbsp']);

        if (false === $space_index) {
            return;
        }

        if ('nbsp' === $tokens[$space_index]['type']) {
            return;
        }

        // Перед пробелом должно быть слово: частица в начале строки не клеится.
        $prev_index = TokenHelper::findPrevToken($tokens, $space_index, ['word', 'char', 'quote', 'number']);

        if (false === $prev_index) {
            return;
        }

        $tokens[$space_index] = [
            'type'  => 'nbsp',
            'value' => "\u{00A0}",
        ];
    }

    /**
     * Предыдущее слово до текущего токена.
     *
     * @param array $tokens Массив всех токенов.
     * @param int   $index  Индекс токена.
     * @return string
     */
    private static function prevWord(array $tokens, int $index): string
    {
        $space_index = TokenHelper::findPrevToken($tokens, $index, ['space', 'nbsp']);

        if (false === $space_index) {
            return '';
        }

        $word_index = TokenHelper::findPrevToken($tokens, $space_index, ['word', 'char']);

        if (false === $word_index) {
            return '';
        }

        return self::normalize($tokens[$word_index]['value']);
    }

    /**
     * Приводит слово к нижнему регистру и убирает кавычки и скобки.
     *
     * @param string $value Значение токена.
     * @return string
     */
    private static function normalize(string $value): string
    {
        // Неразрывный и типографский дефисы приводим к обычному:
        // правило тире может заменить дефис раньше нашего правила.
        $value = str_replace(array("\u{2011}", "\u{2010}"), '-', $value);
        $value = trim($value, " \t\n\r\0\x0B()[]{}\"'«»„“”‘’.,;:!?");
        $value = mb_strtolower($value, 'UTF-8');

        return $value;
    }

    /**
     * Словари в виде карт для быстрого поиска.
     *
     * @param string[] $extra Дополнительные слова из настроек.
     * @return array{after: array<string,bool>, before: array<string,bool>}
     */
    private static function lookup(array $extra): array
    {
        // Ключ кэша зависит от набора своих слов: разные настройки —
        // разные словари, иначе второй вызов получил бы чужой словарь.
        $extra = array_values(array_filter(array_map('strval', $extra), static fn ($word) => '' !== trim($word)));
        sort($extra);

        $signature = md5(implode('|', $extra));

        if (null !== self::$lookup && self::$lookup_key === $signature) {
            return self::$lookup;
        }

        $after  = array_fill_keys(self::$glue_after, true);
        $before = array_fill_keys(self::$glue_before, true);

        foreach ($extra as $word) {
            $word = self::normalize((string) $word);

            if ('' !== $word) {
                $after[$word] = true;
            }
        }

        self::$lookup = [
            'after'  => $after,
            'before' => $before,
        ];
        self::$lookup_key = $signature;

        return self::$lookup;
    }
}