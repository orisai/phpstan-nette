<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision\Api;

use Nette\Security\SimpleIdentity;
use stdClass;

final class PrecisionApiUserRepository
{

	public function getById(int $id): ?stdClass
	{
		return $id > 0 ? new stdClass() : null;
	}

	public function createIdentityByEntity(stdClass $user): SimpleIdentity
	{
		return new SimpleIdentity(1);
	}

}
