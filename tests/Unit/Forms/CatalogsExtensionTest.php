<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use Nette\Forms\Container;
use OriPhpstan\Nette\Forms\Catalog\ReplicatorMeta;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ObjectType;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Doubles\Forms\Catalog\ColorCatalog;
use Tests\OriPhpstan\Nette\Toolkit\RecordingDependencyTracker;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;

final class CatalogsExtensionTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 2) . '/Fixtures/Forms/Catalog/prototype.neon'];
	}

	/**
	 * @param list<string> $catalogs
	 */
	private function reader(array $catalogs): ControlAnnotationValueTypeReader
	{
		return new ControlAnnotationValueTypeReader(
			self::createReflectionProvider(),
			self::getContainer()->getByType(TypeStringResolver::class),
			self::getContainer()->getService('orisai.nette.tagFiles'),
			$catalogs,
		);
	}

	public function testUserCatalogAddsAMethod(): void
	{
		self::assertNull($this->reader([])->readTypeForAddMethod('addRgbColor'));

		$type = $this->reader([ColorCatalog::class])->readTypeForAddMethod('addRgbColor');
		self::assertNotNull($type);
		self::assertSame('non-empty-string|null', $type->describe(VerbosityLevel::precise()));
	}

	public function testBuiltInsStillAnswerNextToAUserCatalog(): void
	{
		$type = $this->reader([ColorCatalog::class])->readTypeForAddMethod('addText');
		self::assertNotNull($type);
		self::assertSame('string', $type->describe(VerbosityLevel::precise()));
	}

	public function testACatalogReadOnceIsADependencyOfEveryReader(): void
	{
		$reader = self::getContainer()->getByType(ControlAnnotationValueTypeReader::class);
		$type = new ObjectType(Container::class);
		$first = new RecordingDependencyTracker();
		$second = new RecordingDependencyTracker();

		$reader->trackDependencies(
			$first,
			static fn (): ?ReplicatorMeta => $reader->replicatorMetaForContainerType($type),
		);
		$reader->trackDependencies(
			$second,
			static fn (): ?ReplicatorMeta => $reader->replicatorMetaForContainerType($type),
		);

		self::assertNotSame([], $first->values);
		self::assertSame($first->values, $second->values);
	}

}
