<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use OriPhpstan\Nette\Latte\Includes\ArgTyper;
use OriPhpstan\Nette\Latte\Includes\EdgeScope;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\TemplateContext;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;

final class EdgeScopeTest extends BaseTestCase
{

	public function testASandboxSeesNoneOfTheIncludersVariables(): void
	{
		self::assertFalse(EdgeScope::inheritsScope($this->site('sandbox', ''), false));
		self::assertTrue(EdgeScope::inheritsScope($this->site('include', ''), false));
	}

	public function testAPossiblyProvidedNameTheIncluderDefinesJoinsBothTypes(): void
	{
		$scope = EdgeScope::resolve(
			$this->site('include', '...$n ? [\'a\' => \'x\'] : []'),
			TemplateContext::root(['a' => 'int', 'n' => 'int']),
			new ArgTyper(TestAdapter::accessor()),
			static fn (): array => [],
			false,
		);

		self::assertSame([], $scope['maybe']);
		self::assertSame(['a' => 'int|string'], $scope['namedKeys']);
	}

	private function site(string $tag, string $argsSource): IncludeTarget
	{
		return new IncludeTarget($tag, IncludeTarget::KIND_STATIC_FILE, 'p.latte', 'p.latte', $argsSource, 1);
	}

}
