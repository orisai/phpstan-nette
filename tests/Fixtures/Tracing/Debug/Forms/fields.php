<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug\Forms;

use Nette\Forms\Form;
use function OriPhpstan\Trace\Testing\dumpTrace;

/**
 * @param array<int, string> $items
 * @param mixed $value
 */
function buildFields(array $items, $value): void
{
	$form = new Form();
	$select = $form->addSelect('pick', 'Pick', $items);
	$select->setDefaultValue($value);
	dumpTrace($form);
	dumpTrace($select);
}
