<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssertPhp81;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function array_column;
use function array_map;
use function sprintf;
use function strval;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;
use function OriPhpstan\Nette\Forms\Testing\assertFormValues;

final class EnumNames
{

	public function e01(): void
	{
		$form = new AppForm();
		foreach (Suit::cases() as $suit) {
			$form->addText($suit->value);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  clubs: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  hearts: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  spades: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
		assertFormValues($form, 'Nette\Utils\ArrayHash{hearts: string, spades: string, clubs: string}');
	}

	public function e02(): void
	{
		$form = new AppForm();
		foreach (Suit::cases() as $suit) {
			$form->addText($suit->name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  Clubs: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  Hearts: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  Spades: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e03(): void
	{
		$form = new AppForm();
		foreach (Suit::cases() as $suit) {
			$form->addText($suit->label());
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  black: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  red: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e04(): void
	{
		$form = new AppForm();
		foreach (Suit::cases() as $suit) {
			$form->addText($suit->code());
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  cl: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  he: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  sp: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e05(): void
	{
		$form = new AppForm();
		foreach (Suit::cases() as $suit) {
			$form->addText($suit->caption());
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  c: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  h: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  s: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e06(): void
	{
		$form = new AppForm();
		$form->addText(Suit::Hearts->value);
		$form->addText(Suit::Spades->name);
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  Spades: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  hearts: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e07(): void
	{
		$form = new AppForm();
		foreach (array_map(static fn (Suit $suit): string => $suit->value, Suit::cases()) as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  clubs: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  hearts: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  spades: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e08(): void
	{
		$form = new AppForm();
		foreach (array_column(Suit::cases(), 'value') as $name) {
			$form->addText($name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  clubs: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  hearts: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  spades: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e09(): void
	{
		$form = new AppForm();
		foreach ([Suit::Hearts, Suit::Spades] as $suit) {
			$form->addText($suit->value);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  hearts: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  spades: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e10(): void
	{
		$form = new AppForm();
		foreach (Suit::PICKED as $suit) {
			$form->addText($suit->value);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  clubs: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  hearts: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e11(): void
	{
		$form = new AppForm();
		foreach (Suit::shaped() as $suit) {
			$form->addText($suit->value);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  hearts: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  spades: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e12(): void
	{
		$form = new AppForm();
		foreach (Suit::listed() as $suit) {
			$form->addText($suit->value);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  clubs?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  hearts?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  spades?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e13(): void
	{
		$form = new AppForm();
		foreach (Many::cases() as $case) {
			$form->addText($case->name);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

	public function e14(): void
	{
		$form = new AppForm();
		foreach (Level::cases() as $level) {
			$form->addText('level' . $level->value);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  level1: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  level2: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e15(bool $flag): void
	{
		$form = new AppForm();
		foreach (Suit::cases() as $suit) {
			if ($flag) {
				continue;
			}
			$form->addText($suit->value);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  clubs?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  hearts?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  spades?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e16(): void
	{
		$form = new AppForm();
		foreach (Suit::cases() as $suit) {
			$form->addText($suit->opaque());
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  x?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  y?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e17(): void
	{
		$form = new AppForm();
		foreach (Suit::cases() as $suit) {
			$this->addSuit($form, $suit);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  Clubs: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  Hearts: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  Spades: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	private function addSuit(AppForm $form, Suit $suit): void
	{
		$form->addText($suit->name);
	}

	public function e18(): void
	{
		$form = new AppForm();
		foreach (Level::cases() as $level) {
			$form->addText((string) $level->value);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  1: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  2: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
		assertFormValues($form, 'Nette\Utils\ArrayHash{1: string, 2: string}');
	}

	public function e19(): void
	{
		$form = new AppForm();
		foreach (Level::cases() as $level) {
			$form->addText(strval($level->value));
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  1: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  2: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e20(): void
	{
		$form = new AppForm();
		foreach (Level::cases() as $level) {
			$form->addText("{$level->value}");
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  1: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  2: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e21(): void
	{
		$form = new AppForm();
		foreach (Level::cases() as $level) {
			$form->addText('' . $level->value);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  1: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  2: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e22(): void
	{
		$form = new AppForm();
		foreach (Level::cases() as $level) {
			$form->addText(sprintf('%d', $level->value));
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  1?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  2?: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	public function e23(): void
	{
		$form = new AppForm();
		$form->addText((string) Level::High->value);
		$form->addText(sprintf('%s', Level::Low->value));
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  1: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  2: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
		assertFormValues($form, 'Nette\Utils\ArrayHash{2: string, 1: string}');
	}

	public function e24(): void
	{
		$form = new AppForm();
		foreach (Level::cases() as $level) {
			// @phpstan-ignore argument.type
			$form->addText($level->value);
		}
		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  ...<IComponent>,
			}
			OUTPUT);
	}

}
