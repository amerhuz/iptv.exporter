<?php

namespace Tests\Unit;

use App\Support\TitleName;
use PHPUnit\Framework\TestCase;

class TitleNameTest extends TestCase
{
    public function test_prefix_is_split_from_the_title(): void
    {
        $this->assertSame('AR-EG', TitleName::prefix('AR-EG: عيار ناري'));
        $this->assertSame('عيار ناري', TitleName::strip('AR-EG: عيار ناري'));
        $this->assertSame('4K-AR', TitleName::prefix('4K-AR: احلى نصيب'));
        $this->assertSame('FR', TitleName::prefix('FR: NCIS : Origins (2024) (US)'));
        $this->assertSame('NCIS : Origins (2024) (US)', TitleName::strip('FR: NCIS : Origins (2024) (US)'));
        $this->assertSame('', TitleName::prefix('Gunshot (2018)'));
    }

    public function test_arabic_is_detected(): void
    {
        $this->assertTrue(TitleName::hasArabic('Top Chef VIP مش اي شيف'));
        $this->assertFalse(TitleName::hasArabic('Gunshot (2018)'));
        $this->assertFalse(TitleName::hasArabic('Joyeux Noël, Plankton'));
    }

    public function test_normalize_folds_arabic_variants_and_accents(): void
    {
        $this->assertSame(TitleName::normalize('الريس'), TitleName::normalize('AR-DUB: الرَّيس'));
        $this->assertSame(TitleName::normalize('احمد'), TitleName::normalize('أحمد'));
        $this->assertSame(TitleName::normalize('مدرسه'), TitleName::normalize('مدرسة'));
        $this->assertSame('joyeux noel, plankton', TitleName::normalize('FR: Joyeux Noël, Plankton'));
        // tatweel (ـ) and tanween are ignored
        $this->assertSame(TitleName::normalize('قريبا'), TitleName::normalize('قــــــريباً'));
    }

    public function test_year(): void
    {
        $this->assertSame('2018', TitleName::year('Gunshot (2018)'));
        $this->assertSame('', TitleName::year('The Ark'));
    }
}
