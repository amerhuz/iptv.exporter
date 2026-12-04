<?php

namespace Tests\Unit;

use App\Support\Genres;
use PHPUnit\Framework\TestCase;

class GenresTest extends TestCase
{
    public function test_split_maps_provider_genres_to_english(): void
    {
        $this->assertSame(['Crime', 'Drama', 'Mystery'], Genres::split('Crime / Drame, Mystère'));
        $this->assertSame(['Drama', 'Comedy'], Genres::split('драма|Komödie|Drama'));
        $this->assertSame(['Podcast'], Genres::split('Podcast')); // unknown names pass through
        $this->assertSame([], Genres::split(null));
    }

    public function test_slug(): void
    {
        $this->assertSame('sci-fi-and-fantasy', Genres::slug('Sci-Fi & Fantasy'));
        $this->assertSame('drama', Genres::slug('Drama'));
        $this->assertNotSame('', Genres::slug('دراما خاصة'));
    }
}
