<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Index\FileFactIndex;
use OriPhpstan\Nette\Forms\Index\RegistrationIndex;
use OriPhpstan\Nette\Forms\Index\RegistrationRecognizer;
use OriPhpstan\Nette\Forms\Index\SubclassUniverse;
use OriPhpstan\Nette\Forms\Tracing\TracedFormShapes;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\DependencyInjection\Container;
use PHPStan\Parser\Parser;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\ReflectionProvider;
use function assert;
use function getcwd;

// The form shapes of a test traced over its own fixture directories as first-party code, with a shape store of its
// own.
final class TracedShapesForTests
{

	/**
	 * @param list<string> $paths
	 */
	public static function create(Container $container, FormShapeCache $cache, array $paths): TracedFormShapes
	{
		$reflectionProvider = $container->getByType(ReflectionProvider::class);
		$parser = $container->getService('orisai.nette.tracing.sharedRichParser');
		$summaries = $container->getService('orisai.nette.tracing.methodSummaries');
		$subclasses = $container->getService('orisai.nette.forms.subclasses');
		assert($parser instanceof Parser);
		assert($summaries instanceof MethodSummaries);
		assert($subclasses instanceof SubclassUniverse);

		return new TracedFormShapes(
			$reflectionProvider,
			$summaries,
			new ControlAnnotationValueTypeReader($reflectionProvider, $container->getByType(TypeStringResolver::class)),
			$cache,
			$parser,
			new RegistrationIndex(
				$paths,
				TestFileFinder::create((string) getcwd()),
				new FileFactIndex($cache, $parser, new RegistrationRecognizer()),
			),
			$subclasses,
			$paths,
		);
	}

}
