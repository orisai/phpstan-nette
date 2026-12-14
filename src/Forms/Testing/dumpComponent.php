<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Testing;

/**
 * Debug helper: ComponentShapeDumpRule prints the shape of $component as a PHPStan-shape block. No-op at runtime.
 *
 * @param mixed $component
 * @param int|null $depth the nesting depth past which blocks are truncated
 * @param bool $formValues whether inputs show their `<write, read>` types
 */
function dumpComponent($component, ?int $depth = null, bool $formValues = true): void
{
}
