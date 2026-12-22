<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule\Fixtures\Wording;

/** The members of a compiled template TemplateWording names, their blocks listed as one Latte line lists them. */
final class LatteTpl_wording_older_1a2b3c4d
{

	public const BLOCKS = [
		0 => ['col-value' => ['blockCol_value', 'html']],
		'snippet' => ['s' => ['blockSnippet_s', 'html'], '' => ['blockSnippet_', 'html']],
	];

	/**
	 * {block $name|upper}
	 */
	public function blockName(): void
	{
	}

	/**
	 * {block local "x,$a|", $b}
	 */
	public function block_x_(): void
	{
	}

	/**
	 * n:block="$name"
	 */
	public function blockAttr(): void
	{
	}

	/**
	 * n:inner-snippet="$id"
	 *
	 * @param int $a
	 */
	public function block1($a): void
	{
	}

}
