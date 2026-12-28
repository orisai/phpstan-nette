<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\ClassTag;
use OriPhpstan\Nette\Support\Tag\TagOperands;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use OriPhpstan\Nette\Support\Tag\TextValue;
use PHPStan\Reflection\ClassReflection;

/**
 * The replicator tag of a container class, its rows of the class named or the one writing it; a subclass keeps the
 * factory argument and names the class or a subclass.
 */
final class ClassReplicatorTag implements ClassTag
{

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ControlAnnotationValueTypeReader $reader)
	{
		$this->reader = $reader;
	}

	public function getName(): string
	{
		return ReplicatorTag::Name;
	}

	public function getIdentifierPrefix(): string
	{
		return 'orisai.nette.forms';
	}

	public function getParts(): array
	{
		return [
			new TagPart('the position of the factory argument', TagPart::Invariant),
			new TagPart('the class of the replicator', TagPart::Output),
		];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return TagOperands::first(ReplicatorTag::Name, $docComment) !== null;
	}

	public function valueOf(string $docComment, ClassReflection $writtenOn): ?TagValue
	{
		$meta = $this->reader->replicatorMetaWrittenOnClass($docComment, $writtenOn);

		return $meta === null
			? null
			: new TextValue('#' . $meta->getFactoryArgPosition() . ' ' . ($meta->getContainerClass() ?? ''));
	}

	public function incompatibility(TagValue $override, TagValue $overridden, ClassReflection $subclass): ?string
	{
		return ReplicatorTag::compare($override, $overridden);
	}

}
