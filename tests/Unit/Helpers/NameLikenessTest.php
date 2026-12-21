<?php

declare(strict_types=1);

namespace Tests\Unit\Helpers;

use App\Helpers\NameLikeness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NameLikenessTest extends TestCase
{
    /** @return array<string, array{string, string, bool}> */
    public static function pairs(): array
    {
        return [
            'the same name' => ['oscar', 'oscar', true],
            'a typing mistake' => ['darryl', 'daryl', true],
            'a dropped letter' => ['meredith', 'meridith', true],
            'a short form' => ['andy', 'andrew', true],
            'the start of the other name' => ['jim', 'jimmy', true],
            'two other people' => ['pam', 'jim', false],
            'a nickname that is not a spelling' => ['jim', 'james', false],
            'nothing on one side' => ['', 'kevin', false],
        ];
    }

    #[Test]
    #[DataProvider('pairs')]
    public function it_says_whether_two_given_names_are_likely_the_same(string $one, string $two, bool $isLikely): void
    {
        $this->assertSame($isLikely, NameLikeness::isLikely($one, $two));
    }

    #[Test]
    public function it_compares_the_first_and_middle_names_folded(): void
    {
        $this->assertSame('angela noelle', NameLikeness::givenNames('Ángela', 'Noelle', 'Angie', null, 'en'));
    }

    #[Test]
    public function it_falls_back_to_the_nickname_then_the_maiden_name_without_a_given_name(): void
    {
        $this->assertSame('prison mike', NameLikeness::givenNames(null, null, 'Prison Mike', 'Scott', 'en'));
        $this->assertSame('beesly', NameLikeness::givenNames(null, null, null, 'Beesly', 'en'));
        $this->assertSame('', NameLikeness::givenNames(null, null, null, null, 'en'));
    }
}
