<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\TemplateProperties;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\FileUses;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\UseClassResolver;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function strtolower;

final class UseClassResolverTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAMethodsResultIsTheClassItsReturnTypeDeclaresAndUnknownWhereTheMethodIsNotFound(): void
	{
		$control = strtolower(Control::class);

		self::assertSame(
			[
				$control,
				'nette\application\ui\template',
				strtolower(Presenter::class),
				strtolower(ReflectionProvider::class),
				FileUses::UNKNOWN,
				FileUses::UNKNOWN,
				FileUses::UNKNOWN,
				FileUses::UNKNOWN,
			],
			(new UseClassResolver(self::createReflectionProvider()))->resolved([
				$control,
				$control . '::gettemplate',
				$control . '::getpresenter',
				strtolower(UseClassResolver::class) . '::$reflectionProvider',
				$control . '::nosuchmethod',
				$control . '::$nosuchproperty',
				$control . '::$onAnchor',
				'app\nosuchclass::make',
			]),
		);
	}

}
