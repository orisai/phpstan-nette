<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Forms\Catalog\ComponentClassName;
use OriPhpstan\Nette\Support\Tag\MethodTag;
use OriPhpstan\Nette\Support\Tag\TagOperands;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use OriPhpstan\Nette\Support\Tag\TextValue;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ObjectType;
use function assert;
use function explode;

/**
 * `@orisai-nette-form-replicator <factory argument position> [class]` on a method: it registers a replicator; an
 * override keeps the position and registers the class or a subclass.
 */
final class ReplicatorTag implements MethodTag
{

	public const Name = '@orisai-nette-form-replicator';

	public const Operands = '/^(\d+)(?:\s+([\\\\\w]+))?(?:\s|$)/';

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ControlAnnotationValueTypeReader $reader)
	{
		$this->reader = $reader;
	}

	public function getName(): string
	{
		return self::Name;
	}

	public function getIdentifierPrefix(): string
	{
		return 'orisai.nette.forms';
	}

	public function getParts(): array
	{
		return [
			new TagPart('the position of the factory argument', TagPart::Invariant),
			new TagPart('the class of the replicator it registers', TagPart::Output),
		];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return TagOperands::first(self::Name, $docComment) !== null;
	}

	public function valueOf(string $docComment, MethodReflection $writtenOn): ?TagValue
	{
		$meta = $this->reader->replicatorMetaWrittenOn($docComment, $writtenOn);

		return $meta === null
			? null
			: new TextValue('#' . $meta->getFactoryArgPosition() . ' ' . ($meta->getContainerClass() ?? ''));
	}

	public function incompatibility(TagValue $override, TagValue $overridden): ?string
	{
		return self::compare($override, $overridden);
	}

	/**
	 * Why a replicator value written on an override or a subclass breaks a caller holding what it overrides or extends.
	 */
	public static function compare(TagValue $override, TagValue $overridden): ?string
	{
		assert($override instanceof TextValue && $overridden instanceof TextValue);
		[$ownPosition, $ownClass] = explode(' ', $override->getText(), 2);
		[$position, $class] = explode(' ', $overridden->getText(), 2);
		if ($ownPosition !== $position) {
			return 'the factory argument must stay ' . $position;
		}

		if (
			$class !== ''
			&& (
				$ownClass === ''
				|| !(new ObjectType($class))->isSuperTypeOf(
					new ObjectType($ownClass),
				)->yes()
			)
		) {
			return 'the replicator must be ' . $class . ' or its subclass';
		}

		return null;
	}

	public function untaggedIncompatibility(
		TagValue $override,
		MethodReflection $overriding,
		MethodReflection $overridden
	): ?string
	{
		assert($override instanceof TextValue);
		[, $ownClass] = explode(' ', $override->getText(), 2);
		$returned = ComponentClassName::of($overridden->getVariants()[0]->getReturnType());
		if (
			$returned === null
			|| $ownClass === ''
			|| $this->reader->modelsByName($overridden->getName())
			|| (new ObjectType($returned))->isSuperTypeOf(new ObjectType($ownClass))->yes()
		) {
			return null;
		}

		return 'the replicator must be ' . $returned . ' or its subclass, the class the overridden method returns';
	}

}
