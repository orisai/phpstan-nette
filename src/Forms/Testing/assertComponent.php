<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Testing;

/**
 * Test helper: ComponentShapeAssertRule reports an error unless the shape of $component, rendered as dumpComponent()
 * does, equals $expected. No-op at runtime.
 *
 * @param mixed $component
 * @param int|null $depth as dumpComponent()
 * @param bool $formValues as dumpComponent()
 */
function assertComponent($component, string $expected, ?int $depth = null, bool $formValues = true): void
{
}
