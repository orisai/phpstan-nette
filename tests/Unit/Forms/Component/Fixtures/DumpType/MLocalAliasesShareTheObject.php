<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

// A local holding a container of a form the body created carries the container's shape, and an add through any alias
// is an add to the one object: the form, the local and every alias see it from there on.
final class MLocalAliasesShareTheObject extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$c = $form->addContainer('a');
		dumpType($c); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{}
		$c->addText('x');
		dumpType($c); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
		dumpType($c['x']); // => Nette\Forms\Controls\TextInput
		dumpType($form['a']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
		$alias = $c;
		$alias->addInteger('y');
		dumpType($c); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string, y: int|string|null+validated(int|null)}
		dumpType($alias); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string, y: int|string|null+validated(int|null)}
		dumpType($form['a']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string, y: int|string|null+validated(int|null)}
		$n = $c->addContainer('n');
		$n->addText('deep');
		dumpType($form['a']['n']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{deep: string}
		dumpType($c['n']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{deep: string}
		$c = $form->addContainer('b');
		$c->addText('z');
		dumpType($c); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{z: string}
		dumpType($alias); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string, y: int|string|null+validated(int|null), n: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{deep: string}}
		$input = $form->addInteger('count');
		$input->setRequired();
		$input->setDefaultValue(1);
		dumpType($input); // => Nette\Forms\Controls\TextInput
		dumpType($input->getValue()); // => int|string|null
		dumpType($form['count']->getValue()); // => int|string|null
		$note = $form->addText('note');
		$note->setNullable();
		dumpType($note->getValue()); // => non-empty-string|null
		dumpType($form['note']->getValue()); // => non-empty-string|null
		$pick = $form->addSelect('pick');
		$pick->setItems(['a' => 'A', 'b' => 'B']);
		dumpType($pick->getValue()); // => 'a'|'b'|null
		dumpType($form['pick']->getValue()); // => 'a'|'b'|null
		$other = $pick;
		$other->setItems(['c' => 'C']);
		dumpType($pick->getValue()); // => 'c'|null
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{count: int|string|null, note: non-empty-string|null, pick: 'c'|null, a: Nette\Utils\ArrayHash{x: string, y: int|string|null, n: Nette\Utils\ArrayHash{deep: string}}, b: Nette\Utils\ArrayHash{z: string}}
		$form->onAnchor[] = function () use ($alias, &$n, $form): void {
			dumpType($alias); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string, y: int|string|null+validated(int|null), filled: string, n: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{deep: string}}
			dumpType($alias['y']); // => Nette\Forms\Controls\TextInput
			dumpType($n); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{deep: string}
			dumpType($form['a']['n']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{deep: string}
		};
		$this->fill($alias);
		dumpType($form['a']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string, y: int|string|null+validated(int|null), filled: string, n: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{deep: string}}
		dumpType($alias); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string, y: int|string|null+validated(int|null), filled: string, n: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{deep: string}}

		return $form;
	}

	// A clone is another object, holding copies of the children, that the trace does not follow: an add through the clone
	// is possible on the original only, and the clone is open.
	public function cloned(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('kept');
		$clone = clone $form;
		$clone->addText('copy');
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{kept: string, copy?: string}
		dumpType($clone); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{kept?: string, copy?: string, …+unknown(unresolved_origin)}
		$form->addText('after');
		dumpType($clone); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{kept?: string, copy?: string, after?: string, …+unknown(unresolved_origin)}

		return $form;
	}

	private function fill(\Nette\Forms\Container $container): void
	{
		$container->addText('filled');
	}

}
