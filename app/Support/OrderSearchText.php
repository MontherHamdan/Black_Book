<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** Search keys only. Never apply these rules to saved names or design files. */
final class OrderSearchText
{
    // The group picker uses these same rules in the browser.
    public const LETTERS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي',
    ];

    public const IGNORED = "[ءـ\\s\u{200B}-\u{200D}\u{0610}-\u{061A}\u{064B}-\u{065F}\u{0670}"
        ."\u{06D6}-\u{06DC}\u{06DF}-\u{06E8}\u{06EA}-\u{06ED}]+";

    private readonly string $expression;

    private readonly array $bindings;

    public function __construct(Builder|QueryBuilder $query, string $search)
    {
        $expression = 'LOWER(%s)';
        $bindings = [];
        $value = mb_strtolower($search, 'UTF-8');

        // Keep ordinary phone, English and numeric lookups inexpensive.
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $value)) {
            $value = self::normalize($value);
            $connection = $query->getConnection();
            if ($connection->getDriverName() === 'sqlite') {
                // SQLite has no built-in REGEXP_REPLACE.
                $connection->getPdo()->sqliteCreateFunction('order_search_key',
                    static fn (?string $text) => $text === null ? null : self::normalize($text), 1);
                $expression = 'order_search_key(%s)';
            } else {
                $expression = "REGEXP_REPLACE(LOWER(%s), ?, '')";
                $bindings[] = self::IGNORED;
                foreach (self::LETTERS as $from => $to) {
                    $expression = "REPLACE($expression, ?, ?)";
                    $bindings[] = $from;
                    $bindings[] = $to;
                }
            }
        }

        // A query consisting solely of ignored marks must not match every row.
        $bindings[] = $value === '' ? null : '%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $this->expression = $expression." LIKE ? ESCAPE '!'";
        $this->bindings = $bindings;
    }

    private static function normalize(string $text): string
    {
        $text = preg_replace('/'.self::IGNORED.'/u', '', $text);

        return strtr(mb_strtolower($text, 'UTF-8'), self::LETTERS);
    }

    public function whereAny(Builder|QueryBuilder $query, string ...$columns): void
    {
        $query->where(function (Builder|QueryBuilder $fields) use ($columns) {
            $grammar = $fields->getConnection()->getQueryGrammar();
            foreach ($columns as $column) {
                $fields->orWhereRaw(sprintf($this->expression, $grammar->wrap($column)), $this->bindings);
            }
        });
    }
}
