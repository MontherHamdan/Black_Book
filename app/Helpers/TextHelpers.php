<?php

if (! function_exists('detectLang')) {
    function detectLang(?string $text): string
    {
        if (! $text) {
            return 'ar';
        }

        return preg_match('/\p{Arabic}/u', $text) ? 'ar' : 'en';
    }
}

if (! function_exists('splitBilingualText')) {
    /**
     * Split a combined Arabic/English name into separate ['ar' => ?string, 'en' => ?string] parts.
     *
     * @return array{ar: ?string, en: ?string}
     */
    function splitBilingualText(?string $text): array
    {
        if ($text === null) {
            return ['ar' => null, 'en' => null];
        }

        $trimmed = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if ($trimmed === '') {
            return ['ar' => null, 'en' => null];
        }

        $hasArabic = (bool) preg_match('/\p{Arabic}/u', $trimmed);
        $hasLatin = (bool) preg_match('/[A-Za-z]/', $trimmed);

        if ($hasArabic && ! $hasLatin) {
            return ['ar' => $trimmed, 'en' => null];
        }

        if ($hasLatin && ! $hasArabic) {
            return ['ar' => null, 'en' => $trimmed];
        }

        if (! $hasArabic && ! $hasLatin) {
            return ['ar' => $trimmed, 'en' => null];
        }

        $unwrapOuterParens = static function (string $val): string {
            $val = trim($val, " \t\n\r\0\x0B-–—/|");
            if (preg_match('/^\(([^\(\)]+)\)$/u', $val, $m)) {
                return trim($m[1]);
            }

            return trim($val);
        };

        // 1) Format: "الجامعة الأردنية (The University of Jordan)" or "University of Jordan (الجامعة الأردنية)"
        if (preg_match('/^([^\(\)]+?)\s*\(([^\(\)]+)\)$/u', $trimmed, $m)) {
            $outside = trim($m[1]);
            $inside = trim($m[2]);

            $outAr = (bool) preg_match('/\p{Arabic}/u', $outside);
            $outEn = (bool) preg_match('/[A-Za-z]/', $outside);
            $inAr = (bool) preg_match('/\p{Arabic}/u', $inside);
            $inEn = (bool) preg_match('/[A-Za-z]/', $inside);

            if ($outAr && ! $outEn && $inEn && ! $inAr) {
                return ['ar' => $outside, 'en' => $inside];
            }
            if ($outEn && ! $outAr && $inAr && ! $inEn) {
                return ['ar' => $inside, 'en' => $outside];
            }
        }

        // 2) Explicit separators: "|", "/", spaced dashes " - ", or unspaced dash at script boundary
        $parts = preg_split(
            '/\s*(?:\||\/)\s*|\s+[-–—]+\s+|(?<=\p{Arabic})\s*[-–—]+\s*(?=[A-Za-z(])|(?<=[A-Za-z0-9)])\s*[-–—]+\s*(?=\p{Arabic})/u',
            $trimmed
        ) ?: [];

        // 3) Fallback: whitespace boundary directly between Arabic and Latin scripts
        if (count($parts) < 2) {
            $parts = preg_split(
                '/(?<=\p{Arabic})\s+(?=[A-Za-z(])|(?<=[A-Za-z0-9.)])\s+(?=\p{Arabic})/u',
                $trimmed
            ) ?: [$trimmed];
        }

        $arParts = [];
        $enParts = [];

        foreach ($parts as $part) {
            $clean = $unwrapOuterParens($part);
            if ($clean === '') {
                continue;
            }

            if (preg_match('/\p{Arabic}/u', $clean)) {
                $arParts[] = $clean;
            } elseif (preg_match('/[A-Za-z]/', $clean)) {
                $enParts[] = $clean;
            }
        }

        $ar = ! empty($arParts) ? implode(' - ', $arParts) : null;
        $en = ! empty($enParts) ? implode(' - ', $enParts) : null;

        return [
            'ar' => $ar !== '' ? $ar : null,
            'en' => $en !== '' ? $en : null,
        ];
    }
}
