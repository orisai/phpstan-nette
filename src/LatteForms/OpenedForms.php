<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Latte\Forms\FormOutlet;
use function array_keys;
use function array_map;
use function array_values;
use function ksort;
use function sort;
use const SORT_STRING;

/**
 * Every form found open at one place, and why another one, or none, may be.
 */
final class OpenedForms
{

	/** No class is known to render the template. */
	public const NO_RENDERER = 'noRenderer';

	/** A class renders the template itself, with no form open. */
	public const NO_FORM = 'noForm';

	/** The name of the form, or of the container around the tag, is not a constant. */
	public const DYNAMIC_NAME = 'dynamicName';

	/** No tag is known to render the block. */
	public const NO_CALL = 'noCall';

	/** A component library's template renders it. */
	public const OF_LIBRARY = 'ofLibrary';

	/** @var array<string, OpenedForm> */
	private array $forms = [];

	/** @var array<self::*, array<string, true>> */
	private array $unknown = [];

	private bool $chosenAtRuntime = false;

	private bool $cut = false;

	public function add(OpenedForm $form): void
	{
		$this->forms[$form->identity()] = $form;
	}

	/**
	 * @param self::NO_RENDERER|self::NO_FORM|self::DYNAMIC_NAME|self::NO_CALL|self::OF_LIBRARY $reason
	 */
	public function addUnknown(string $reason, string $template): void
	{
		$this->unknown[$reason][$template] = true;
	}

	/**
	 * Marks the forms as those of tags that may render the block, their target not a constant.
	 */
	public function chooseAtRuntime(): void
	{
		$this->chosenAtRuntime = true;
	}

	/**
	 * The same, each form open only where a tag computing its target may render the template.
	 */
	public function asPossible(): self
	{
		$possible = clone $this;
		$possible->forms = [];
		foreach ($this->forms as $form) {
			$possible->add($form->asPossible());
		}

		return $possible;
	}

	/**
	 * Marks the answer as one of an include cycle, complete only for the template it started at.
	 */
	public function cut(): void
	{
		$this->cut = true;
	}

	public function merge(self $other, ?string $template = null, ?FormOutlet $outlet = null): void
	{
		foreach ($other->forms as $form) {
			$this->add($outlet === null || $template === null ? $form : $form->at($template, $outlet));
		}

		foreach ($other->unknown as $reason => $templates) {
			foreach (array_keys($templates) as $unknown) {
				$this->addUnknown($reason, $unknown);
			}
		}

		$this->chosenAtRuntime = $this->chosenAtRuntime || $other->chosenAtRuntime;
		$this->cut = $this->cut || $other->cut;
	}

	/**
	 * @return list<OpenedForm>
	 */
	public function getForms(): array
	{
		return array_values($this->forms);
	}

	/**
	 * @return array<self::NO_RENDERER|self::NO_FORM|self::DYNAMIC_NAME|self::NO_CALL|self::OF_LIBRARY, list<string>> reason => templates, sorted
	 */
	public function getUnknown(): array
	{
		$unknown = array_map(static function (array $templates): array {
			$templates = array_keys($templates);
			sort($templates, SORT_STRING);

			return $templates;
		}, $this->unknown);
		ksort($unknown);

		return $unknown;
	}

	public function isChosenAtRuntime(): bool
	{
		return $this->chosenAtRuntime;
	}

	public function isCut(): bool
	{
		return $this->cut;
	}

	public function isEmpty(): bool
	{
		return $this->forms === [] && $this->unknown === [];
	}

}
