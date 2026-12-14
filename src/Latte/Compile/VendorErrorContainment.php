<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Compile;

use function restore_error_handler;
use function set_error_handler;

/** Runs a vendor Latte invocation under a scoped error handler that passes every error to a callback. */
final class VendorErrorContainment
{

	/**
	 * @template T
	 * @param callable(): T $body
	 * @param callable(int, string): void $onError called inside the handler, while the caller's position state is current
	 * @return T
	 */
	public static function run(callable $body, callable $onError)
	{
		set_error_handler(static function (int $severity, string $message) use ($onError): bool {
			$onError($severity, $message);

			return true;
		});

		try {
			return $body();
		} finally {
			restore_error_handler();
		}
	}

}
