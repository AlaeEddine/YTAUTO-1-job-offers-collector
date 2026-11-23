<?php

namespace Tests\Unit;

use App\Services\SalaryParser;
use PHPUnit\Framework\TestCase;

class SalaryParserTest extends TestCase
{
    public function test_thousand_separators_keep_the_same_value(): void
    {
        $parser = new SalaryParser;

        // « 500 000 », « 500,000 », « 500.000 » et « 500000 » doivent tous
        // vouloir dire cinq cent mille — jamais « cinq cent zéro zéro zéro ».
        foreach (['500 000', '500,000', '500.000', '500000'] as $amount) {
            $result = $parser->parse('Salaire mensuel : '.$amount.' DH');

            $this->assertSame(500000.0, $result['min'], $amount);
            $this->assertSame(500000.0, $result['max'], $amount);
            $this->assertSame('MAD', $result['currency'], $amount);
            $this->assertSame('mensuel', $result['periodicity'], $amount);
        }
    }

    public function test_arabic_indic_digits_are_understood(): void
    {
        $parser = new SalaryParser;

        // Les chiffres arabo-indiens/persans valent leurs équivalents latins :
        // « ٥٠٠٠٠٠ درهم » = 500 000 dirhams, en AR comme en FR.
        foreach (['٥٠٠٠٠٠', '۵۰۰۰۰۰', '٥٠٠٬٠٠٠'] as $amount) {
            $result = $parser->parse('راتب شهري '.$amount.' درهم');

            $this->assertSame(500000.0, $result['min'], $amount);
            $this->assertSame(500000.0, $result['max'], $amount);
            $this->assertSame('MAD', $result['currency'], $amount);
        }
    }

    public function test_range_with_thousand_separators(): void
    {
        $result = (new SalaryParser)->parse('Salaire mensuel : 14 000 à 19 050 DH');

        $this->assertSame(14000.0, $result['min']);
        $this->assertSame(19050.0, $result['max']);
    }

    public function test_short_decimal_is_not_a_thousand_group(): void
    {
        $result = (new SalaryParser)->parse('Salaire : 12,5 DH par heure');

        $this->assertSame(12.5, $result['min']);
        $this->assertSame(12.5, $result['max']);
    }

    public function test_currency_glued_to_the_amount_is_not_truncated(): void
    {
        $parser = new SalaryParser;

        // Régression : « 14000DH » donnait 1400 et aucune devise, car le
        // regex backtrackait sur le chiffre final et \b échouait.
        foreach (['14000DH' => 14000.0, '14 000DH' => 14000.0,
            '12,000dh' => 12000.0, '500000MAD' => 500000.0,
            '500000درهم' => 500000.0] as $raw => $expected) {
            $result = $parser->parse($raw);

            $this->assertSame($expected, $result['min'], $raw);
            $this->assertSame($expected, $result['max'], $raw);
            $this->assertSame('MAD', $result['currency'], $raw);
        }
    }

    public function test_short_decimal_with_glued_currency(): void
    {
        $result = (new SalaryParser)->parse('12,5dh par heure');

        $this->assertSame(12.5, $result['min']);
        $this->assertSame('MAD', $result['currency']);
        $this->assertSame('horaire', $result['periodicity']);
    }

    public function test_vague_salary_invents_nothing(): void
    {
        $result = (new SalaryParser)->parse('Salaire : à négocier');

        $this->assertNull($result['min']);
        $this->assertNull($result['max']);
    }
}
