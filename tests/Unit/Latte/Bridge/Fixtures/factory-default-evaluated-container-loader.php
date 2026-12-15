<?php declare(strict_types = 1);

require_once __DIR__ . '/../../../../../tests/autoload.php';

// A container class of no readable file whose services fail to build.
return eval(<<<'PHP'
	return new class extends \Nette\DI\Container {

		public function getByType(string $type, bool $throw = true): ?object
		{
			throw new \RuntimeException('The service cannot be built.');
		}

	};
	PHP);
