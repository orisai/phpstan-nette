<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

// Not read by the class hierarchy index (design-rulings.md 2026-12-11): the rows answer as without it.
$evaluated = 'namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;'
	. ' final class RowsEvaluated extends RowsAbstractControl'
	. ' { protected function createComponentNope(): RowsLeaf { return new RowsLeaf(); } }';
eval($evaluated);
