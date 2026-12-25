<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Graph;

use OriPhpstan\Nette\Forms\Graph\TemplateFormAccess;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\ParserFactory;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class TemplateFormAccessTest extends BaseTestCase
{

	public function testABodyNamesATemplate(): void
	{
		self::assertTrue(TemplateFormAccess::namesTemplate(self::method('$t = $this->getTemplate();')));
		self::assertFalse(TemplateFormAccess::namesTemplate(self::method('$t->form = $x;', '$t')));
		self::assertTrue(TemplateFormAccess::namesTemplate(self::method('$t->form = $x;', 'DefaultTemplate $t')));
	}

	/**
	 * @dataProvider provideBodies
	 */
	public function testAFormIsTakenFromTheTemplate(bool $expected, string $body): void
	{
		self::assertSame($expected, TemplateFormAccess::mayChange(self::method($body)));
	}

	private static function method(string $body, string $parameters = '$template, $other'): ClassMethod
	{
		$statements = (new ParserFactory())->createForNewestSupportedVersion()->parse(
			'<?php class A { function a(' . $parameters . ') { ' . $body . ' } }',
		);
		$class = $statements[0] ?? null;
		self::assertInstanceOf(Class_::class, $class);

		return $class->getMethods()[0];
	}

	/**
	 * @return array<string, array{bool, string}>
	 */
	public static function provideBodies(): array
	{
		return [
			'a call on a variable' => [true, '$this->template->form->addText("a");'],
			'a control of a variable' => [true, '$template->form["a"]->setRequired();'],
			'through a local' => [true, '$t = $this->getTemplate(); $t->form->addText("a");'],
			'a variable kept' => [true, '$form = $this->template->form;'],
			'a variable handed on' => [true, '$other->extend($this->template->form);'],
			'a variable returned' => [true, 'return $this->template->form;'],
			'the template handed on' => [true, '$other->extend($this->template);'],
			'the template returned' => [true, 'return $this->template;'],
			'the template in an array' => [true, '$other->x = [$this->template];'],
			'a write' => [false, '$this->template->form = $other;'],
			'a call on the template' => [false, '$this->template->render();'],
			'a read of the form' => [false, 'if ($this->template->form->isSubmitted()) { echo 1; }'],
			'a condition' => [false, 'if ($this->template->compact) { return; }'],
			'another object' => [false, '$other->form->addText("a");'],
		];
	}

}
