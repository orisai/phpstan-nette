<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\Api;

use RuntimeException;
use Throwable;

final class PrecisionApiException extends RuntimeException
{

	public static function unauthorized(string $message, ?Throwable $previous = null): self
	{
		return new self($message, 401, $previous);
	}

	public static function notFound(string $message): self
	{
		return new self($message, 404);
	}

}
