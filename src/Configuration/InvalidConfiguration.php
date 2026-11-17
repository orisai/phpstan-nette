<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Configuration;

use LogicException;
use function is_file;
use function is_readable;
use function sprintf;

final class InvalidConfiguration extends LogicException
{

	public static function assertReadableFile(string $option, ?string $path): void
	{
		if ($path !== null && (!is_file($path) || !is_readable($path))) {
			throw new self(sprintf('orisai.nette.%s "%s" is not a readable file.', $option, $path));
		}
	}

}
