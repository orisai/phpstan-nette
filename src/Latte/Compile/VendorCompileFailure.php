<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Compile;

use InvalidArgumentException;
use Latte\CompileException;
use Latte\SecurityViolationException;
use Throwable;
use function dirname;
use function strpos;
use const DIRECTORY_SEPARATOR;

/** The template error message of a throwable from vendor Latte compilation; one from this library is rethrown. */
final class VendorCompileFailure
{

	/**
	 * @throws Throwable
	 */
	public static function message(Throwable $e): string
	{
		if ($e instanceof CompileException || $e instanceof SecurityViolationException) {
			return EngineMessage::withoutPosition($e->getMessage());
		}

		if (strpos($e->getFile(), dirname(__DIR__, 2) . DIRECTORY_SEPARATOR) === 0) {
			throw $e;
		}

		$message = EngineMessage::withoutPosition($e->getMessage());

		return $e instanceof InvalidArgumentException
			? $message
			: "Thrown exception '" . $message . "'";
	}

}
