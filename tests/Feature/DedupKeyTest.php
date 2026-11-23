<?php

namespace Tests\Feature;

use App\Models\JobOffer;
use Tests\TestCase;

final class DedupKeyTest extends TestCase
{
    public function test_arabic_offers_no_longer_share_one_dedup_key(): void
    {
        $first = JobOffer::computeDedupKey('شركة النجاح', 'مهندس برمجيات', 'الدار البيضاء');
        $second = JobOffer::computeDedupKey('شركة النجاح', 'محلل بيانات', 'الدار البيضاء');

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertNotSame($first, $second, 'Deux intitulés arabes différents doivent produire deux clés distinctes.');
    }

    public function test_dedup_key_remains_stable_for_punctuation_and_case(): void
    {
        $a = JobOffer::computeDedupKey('ACME, SARL', 'Développeur Web', 'Casablanca');
        $b = JobOffer::computeDedupKey('  acme sarl  ', 'developpeur web', 'CASABLANCA ');

        $this->assertSame($a, $b);
    }

    public function test_missing_company_or_title_has_no_key(): void
    {
        $this->assertNull(JobOffer::computeDedupKey(null, 'Développeur', 'Casablanca'));
        $this->assertNull(JobOffer::computeDedupKey('ACME', '', 'Casablanca'));
    }
}
