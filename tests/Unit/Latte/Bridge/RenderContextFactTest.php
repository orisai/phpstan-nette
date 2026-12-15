<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge;

use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class RenderContextFactTest extends BaseTestCase
{

	public function testAStoredCreationWithoutItsSiteIsDropped(): void
	{
		$creation = [
			'kind' => RenderContextFact::CREATED_BY_NEW,
			'class' => 'App\FooTemplate',
			'control' => null,
			'file' => 'FooControl.php',
			'line' => 12,
		];
		$context = new RenderContextFact(
			'FooControl::render()',
			null,
			null,
			false,
			[],
			[],
			[],
			[],
			[],
			[],
			[],
			[],
			false,
			[],
			[],
			false,
			null,
			[$creation],
		);

		$data = $context->toArray();
		$data['creations'][] = ['kind' => RenderContextFact::CREATED_BY_NEW, 'class' => 'App\FooTemplate', 'line' => 13];

		self::assertSame([$creation], RenderContextFact::fromArray($data)->getCreations());
	}

}
