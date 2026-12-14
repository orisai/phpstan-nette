<?php declare(strict_types = 1);

namespace Fixture;

final class Ignored
{

	public function line(?string $value): string
	{
		if ($value === null) {
			return ''; // @codeCoverageIgnore no caller passes null
		}

		return $value;
	}

	public function block(string $path): string
	{
		$contents = @file_get_contents($path);
		// @codeCoverageIgnoreStart an unreadable file
		if ($contents === false) {
			return '';
		}

		// @codeCoverageIgnoreEnd
		return $contents;
	}

	/**
	 * @codeCoverageIgnore a target only reflection calls
	 */
	public function method(): int
	{
		return 1;
	}

	public function bare(): int
	{
		return 2; // @codeCoverageIgnore
	}

}
