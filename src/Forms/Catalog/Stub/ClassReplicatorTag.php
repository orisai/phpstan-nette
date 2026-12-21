<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\ClassTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use OriPhpstan\Nette\Support\Tag\TextValue;
use PHPStan\Reflection\ClassReflection;
use function preg_match;

/**
 * `@orisai-nette-form-replicator <factory argument position> [class]` on a container class: it is a replicator, its
 * rows of the class, by default the one writing the tag; a subclass keeps the position and names the class or a
 * subclass.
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
		return '@orisai-nette-form-replicator';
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
		return preg_match('/@orisai-nette-form-replicator\b/', $docComment) === 1;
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
