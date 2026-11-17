<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\Api;

use RuntimeException;

final class PrecisionApiAuthentication
{

	public bool $valid = false;

	public function authenticate(): void
	{
		if (!$this->valid) {
			throw new RuntimeException('Not authenticated.');
		}
	}

	public function getAccessToken(): PrecisionApiToken
	{
		return new PrecisionApiToken();
	}

}
