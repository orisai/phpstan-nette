<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\ClassTag;
use OriPhpstan\Nette\Support\Tag\TagOperands;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use OriPhpstan\Nette\Support\Tag\TextValue;
use PHPStan\Reflection\ClassReflection;
use function assert;
use function preg_match;

/**
 * `@orisai-nette-form-wizard [stepPrefix]` on a wizard class: the methods creating its steps; a subclass keeps the
 * prefix.
 */
final class WizardTag implements ClassTag
{

	public const Name = '@orisai-nette-form-wizard';

	public const DefaultStepPrefix = 'createStep';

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
		return [new TagPart('the prefix of the methods creating the steps', TagPart::Invariant)];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return TagOperands::first(self::Name, $docComment) !== null;
	}

	public function valueOf(string $docComment, ClassReflection $writtenOn): TagValue
	{
		return new TextValue(self::stepPrefix($docComment));
	}

	public static function stepPrefix(string $docComment): string
	{
		return preg_match('/^\w+/', (string) TagOperands::first(self::Name, $docComment), $m) === 1
			? $m[0]
			: self::DefaultStepPrefix;
	}

	public function incompatibility(TagValue $override, TagValue $overridden, ClassReflection $subclass): ?string
	{
		assert($override instanceof TextValue && $overridden instanceof TextValue);

		return $override->getText() === $overridden->getText()
			? null
			: 'the prefix must stay ' . $overridden->getText();
	}

}
