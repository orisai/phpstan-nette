<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Testing;

/**
 * Debug helper: FormValuesDumpRule prints what getValues() of $component yields (`ArrayHash{field: …, …}`, an open
 * shape with `...<mixed>`). No-op at runtime.
 *
 * @param mixed $component
 */
function dumpFormValues($component): void
{
}
