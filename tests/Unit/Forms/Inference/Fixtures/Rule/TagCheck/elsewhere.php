<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck;

/**
 * @orisai-nette-form-modifer nullable
 * @orisai-nette-form-adds $name
 * @orisai-nette-latte-generic-render $template
 * @orisai-nette-form-write-spec text
 */
final class Elsewhere
{

	/** @orisai-nette-form-adds $name */
	private const Name = 'name';

	/** @orisai-nette-form-modifier nullable */
	public string $name = '';

	public function __construct(
		/** @orisai-nette-form-read-type string */
		string $promoted = ''
	)
	{
		/** @orisai-nette-form-disabler */
		$this->name = '';
		/** @orisai-nette-something-entirely-different */
	}

	/**
	 * Mentions @orisai-nette-form-modifer in a sentence.
	 */
	public function mentioned(): void
	{
	}

}

/** @orisai-nette-form-adds $name */
function add(string $name): void
{
}

/** @orisai-nette-latte-generic-render $template */
function render(object $template): void
{
}

/** @orisai-nette-form-adds $name */
$add = static function (string $name): void {
};
