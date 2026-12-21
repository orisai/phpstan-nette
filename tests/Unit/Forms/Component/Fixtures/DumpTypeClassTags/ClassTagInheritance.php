<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeClassTags;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\Checkbox;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

/**
 * @orisai-nette-form-read-type int
 */
interface ReadsInt
{

}

/**
 * @orisai-nette-form-read-type string
 */
class StringControl extends BaseControl
{

}

final class FromInterface extends BaseControl implements ReadsInt
{

}

/**
 * @orisai-nette-form-read-type int
 */
final class IncompatibleOwn extends StringControl // !! @orisai-nette-form-read-type int on Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeClassTags\IncompatibleOwn is incompatible with @orisai-nette-form-read-type string on Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeClassTags\StringControl: it reads int, where a caller holding the class reads string.
{

}

final class Conflicting extends StringControl implements ReadsInt // !! Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeClassTags\Conflicting inherits @orisai-nette-form-read-type string from Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeClassTags\StringControl and @orisai-nette-form-read-type int from Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeClassTags\ReadsInt; declare one compatible with both.
{

}

/**
 * @orisai-nette-form-read-type int
 */
final class IntInput extends TextInput
{

}

/**
 * @orisai-nette-form-read-type int
 */
final class IntCheckbox extends Checkbox // !! @orisai-nette-form-read-type int on Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeClassTags\IntCheckbox is incompatible with @orisai-nette-form-read-type bool on Nette\Forms\Controls\Checkbox: it reads int, where a caller holding the class reads bool.
{

}

/**
 * @orisai-nette-form-read-type int of string
 */
final class MalformedInput extends TextInput // !! @orisai-nette-form-read-type on Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeClassTags\MalformedInput declares int, outside its own bound string.
{

}

final class ClassTagInheritance extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form['fromInterface'] = new FromInterface();
		$form['own'] = new IncompatibleOwn();
		$form['conflicting'] = new Conflicting();
		$form['int'] = new IntInput();
		$form['intCheckbox'] = new IntCheckbox();
		$form['malformed'] = new MalformedInput();

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']->getValues()); // => Nette\Utils\ArrayHash{fromInterface: int, own: int, conflicting: mixed, int: int, intCheckbox: int, malformed: mixed}
	}

}
