<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SplitBilingualTextTest extends TestCase
{
    public static function bilingualInputs(): array
    {
        return [
            'dash separated ar first' => [
                'الجامعة الأردنية - The University of Jordan',
                'الجامعة الأردنية',
                'The University of Jordan',
            ],
            'dash separated with hyphenated english name' => [
                'جامعة البلقاء التطبيقية - Al-Balqa Applied University',
                'جامعة البلقاء التطبيقية',
                'Al-Balqa Applied University',
            ],
            'slash separated without spaces' => [
                'علم الحاسوب/Computer Science',
                'علم الحاسوب',
                'Computer Science',
            ],
            'pipe separated en first' => [
                'Software Engineering | هندسة البرمجيات',
                'هندسة البرمجيات',
                'Software Engineering',
            ],
            'parenthesized english suffix' => [
                'جامعة اليرموك (Yarmouk University)',
                'جامعة اليرموك',
                'Yarmouk University',
            ],
            'parenthesized arabic suffix' => [
                'Luminus Technical University College (كلية لومينوس الجامعية التقنية)',
                'كلية لومينوس الجامعية التقنية',
                'Luminus Technical University College',
            ],
            'english with abbreviation in parens' => [
                'جامعة العلوم والتكنولوجيا الأردنية - Jordan University of Science and Technology (JUST)',
                'جامعة العلوم والتكنولوجيا الأردنية',
                'Jordan University of Science and Technology (JUST)',
            ],
            'adjacent without delimiter ar first' => [
                'هندسة الحاسوب Computer Engineering',
                'هندسة الحاسوب',
                'Computer Engineering',
            ],
            'adjacent without delimiter en first' => [
                'Business Administration إدارة الأعمال',
                'إدارة الأعمال',
                'Business Administration',
            ],
            'arabic only' => [
                'العلوم الطبية المخبرية',
                'العلوم الطبية المخبرية',
                null,
            ],
            'english only' => [
                'Computer-Aided Design (CAD)',
                null,
                'Computer-Aided Design (CAD)',
            ],
            'null input' => [
                null,
                null,
                null,
            ],
            'blank input' => [
                '   ',
                null,
                null,
            ],
        ];
    }

    #[DataProvider('bilingualInputs')]
    public function test_splits_bilingual_text_accurately(?string $input, ?string $expectedAr, ?string $expectedEn): void
    {
        $result = splitBilingualText($input);

        $this->assertSame($expectedAr, $result['ar']);
        $this->assertSame($expectedEn, $result['en']);
    }
}
