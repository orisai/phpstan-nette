<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\ClassTag;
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

	public const Pattern = '/@orisai-nette-form-wizard(?:[^\S\n]+(\w+))?/';

	public const DefaultStepPrefix = 'createStep';

	public function getName(): string
	{
		return '@orisai-nette-form-wizard';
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
		return preg_match('/@orisai-nette-form-wizard\b/', $docComment) === 1;
	}

	public function valueOf(string $docComment, ClassReflection $writtenOn): TagValue
	{
		preg_match(self::Pattern, $docComment, $m);

		return new TextValue($m[1] ?? self::DefaultStepPrefix);
	}

	public function incompatibility(TagValue $override, TagValue $overridden, ClassReflection $subclass): ?string
	{
		assert($override instanceof TextValue && $overridden instanceof TextValue);

		return $override->getText() === $overridden->getText()
			? null
			: 'the prefix must stay ' . $overridden->getText();
	}

}
