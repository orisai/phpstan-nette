<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use function ltrim;
use function strncmp;
use function substr;

final class InterproceduralShapeKey
{

	public static function forMethodParam(string $declaringFqcn, string $methodName, int $paramIndex): string
	{
		return 'mp:' . ltrim($declaringFqcn, '\\') . '::' . $methodName . '#' . $paramIndex;
	}

	public static function forButtonHandlerForm(string $declaringFqcn, string $methodName): string
	{
		return 'bf:' . ltrim($declaringFqcn, '\\') . '::' . $methodName;
	}

	public static function forComponentMutation(string $componentName): string
	{
		return 'mut:' . $componentName;
	}

	public static function componentMutationName(string $key): ?string
	{
		return strncmp($key, 'mut:', 4) === 0 ? substr($key, 4) : null;
	}

}
