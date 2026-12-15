<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Testing;

/**
 * Debug helper reported by ComponentAddsDumpRule. No-op at runtime.
 *
 * @param class-string $className
 */
function dumpComponentAdds(string $className, string $name): void
{
}
