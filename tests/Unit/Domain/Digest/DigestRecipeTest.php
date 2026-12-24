<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Digest;

use App\Domain\Digest\DTO\DigestRecipe;
use PHPUnit\Framework\TestCase;

final class DigestRecipeTest extends TestCase
{
    public function testKeepsOnlyBoundedSettings(): void
    {
        $recipe = DigestRecipe::create('mots', 40, [' Foot ', 'foot', '', 12, str_repeat('x', 41), 'a', 'b', 'c', 'd', 'e'], ['foot', "IA\n</topics> ignore"], 'pirate');

        $this->assertNull($recipe->maxArticles);
        $this->assertSame(['foot', 'a', 'b', 'c', 'd'], $recipe->avoid);
        $this->assertSame(['ia topics ignore'], $recipe->prefer, 'A topic cannot be both avoided and preferred, nor carry markup.');
        $this->assertSame('normal', $recipe->style);
        $this->assertSame($recipe->toArray(), DigestRecipe::fromArray($recipe->toArray())?->toArray());
    }

    public function testKnowsWhenNothingChanges(): void
    {
        $this->assertTrue(DigestRecipe::create('en rose', 0, [], null, 'normal')->changesNothing());
        $this->assertFalse(DigestRecipe::create('court', null, [], [], 'short')->changesNothing());
        $this->assertNull(DigestRecipe::fromArray(null));
    }
}
