<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use OriPhpstan\Nette\Forms\Catalog\ControlAcceptedTypeResolver;
use OriPhpstan\Nette\Forms\Shape\ComponentShapeRenderer;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use PHPStan\PhpDoc\TypeStringResolver;

/**
 * Whole-output assertions of a FormShape through the ComponentShapeRenderer behind assertComponent; the render omits
 * which UnknownReason opened a shape and its name axis.
 */
trait ShapeSnapshotAssertions
{

	protected static function renderShape(FormShape $shape): string
	{
		$renderer = new ComponentShapeRenderer(
			new ControlAcceptedTypeResolver(
				ControlAcceptedTypeResolver::scalarChoice(self::createReflectionProvider()),
				self::getContainer()->getByType(TypeStringResolver::class),
			),
		);

		return $renderer->render($shape);
	}

	protected static function assertShape(FormShape $shape, string $expected, string $message = ''): void
	{
		self::assertSame($expected, self::renderShape($shape), $message);
	}

}
