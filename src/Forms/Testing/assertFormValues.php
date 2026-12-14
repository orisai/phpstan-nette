<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Testing;

/**
 * Test helper: FormValuesAssertRule reports an error unless the values shape of $component, rendered as
 * dumpFormValues() does, equals $expected. No-op at runtime.
 *
 * @param mixed $component
 */
function assertFormValues($component, string $expected): void
{
}
