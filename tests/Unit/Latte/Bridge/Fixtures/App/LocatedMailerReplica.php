<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

final class LocatedMailerReplica
{

	/**
	 * @param array<string, mixed> $params
	 */
	public function createMessage(string $name, array $params): string
	{
		return $name . count($params);
	}

}
