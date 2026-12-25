<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\FixturePresenterMappingContainer;

require_once __DIR__ . '/../../../autoload.php';

return [
	'fixture' => new FixturePresenterMappingContainer([
		'Handed' => 'Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedPresenterForms\*Presenter',
	]),
];
