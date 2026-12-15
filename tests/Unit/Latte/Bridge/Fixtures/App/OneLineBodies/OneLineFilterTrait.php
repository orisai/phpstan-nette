<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLineBodies;

trait OneLineFilterTrait { private function own(int $i): string { return (string) $i; } } final class OneLineFilterTraitDecoy { private function own(bool $b): int { return 1; } }
