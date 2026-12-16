<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support\Tag\Fixtures;

use OriPhpstan\Nette\Support\Tag\MethodTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use PHPStan\Reflection\MethodReflection;
use function preg_match;

/**
 * `@test-label <word>`; a label that is not a word is invalid where written, and an override must keep the label.
 */
final class LabelTag implements MethodTag
{

	public function getName(): string
	{
		return '@test-label';
	}

	public function getIdentifierPrefix(): string
	{
		return 'test';
	}

	public function getParts(): array
	{
		return [new TagPart('label', TagPart::Invariant)];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return preg_match('~@test-label(?![\w-])~', $docComment) === 1;
	}

	public function valueOf(string $docComment, MethodReflection $writtenOn): ?TagValue
	{
		return preg_match('~@test-label[^\S\n]+(\w+)[^\S\n]*(?:\n|\*/)~', $docComment, $m) === 1
			? new Label($m[1])
			: null;
	}

	public function incompatibility(TagValue $override, TagValue $overridden): ?string
	{
		return $override->equals($overridden) ? null : 'the label must stay ' . $overridden->describe();
	}

	public function untaggedIncompatibility(
		TagValue $override,
		MethodReflection $overriding,
		MethodReflection $overridden
	): ?string
	{
		return null;
	}

}
