<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Tags;

use Latte\Engine;

final class TagsMailer
{

	public function inherited(): string
	{
		$latte = new Engine();
		$latte->onCompile[] = static function (Engine $latte): void {
			TagChildMacros::install($latte->getCompiler());
		};

		return $latte->renderToString(__DIR__ . '/t.latte');
	}

	public function direct(): string
	{
		$latte = new Engine();
		TagMacros::install($latte->getCompiler());

		return $latte->renderToString(__DIR__ . '/t.latte');
	}

	public function otherStaticCalls(string $method): string
	{
		$latte = new Engine();
		$latte->onCompile[] = static function (Engine $latte) use ($method): void {
			TagMacros::prepare();
			TagMacros::$method();
			TagSelfMacros::install($latte->getCompiler());
		};

		return $latte->renderToString(__DIR__ . '/t.latte');
	}

	public function dynamicClass(string $class): string
	{
		$latte = new Engine();
		$latte->onCompile[] = static function (Engine $latte) use ($class): void {
			$class::install($latte->getCompiler());
		};

		return $latte->renderToString(__DIR__ . '/t.latte');
	}

	public function unknownClass(): string
	{
		$latte = new Engine();
		$latte->onCompile[] = static function (Engine $latte): void {
			TagUnknownMacros::install($latte->getCompiler());
		};

		return $latte->renderToString(__DIR__ . '/t.latte');
	}

	public function dynamicMacroName(): string
	{
		$latte = new Engine();
		$latte->onCompile[] = static function (Engine $latte): void {
			TagDynamicMacros::install($latte->getCompiler());
		};

		return $latte->renderToString(__DIR__ . '/t.latte');
	}

	public function inheritedDynamicMacroName(): string
	{
		$latte = new Engine();
		$latte->onCompile[] = static function (Engine $latte): void {
			TagDynamicChildMacros::install($latte->getCompiler());
		};

		return $latte->renderToString(__DIR__ . '/t.latte');
	}

	public function parentOfRoot(): string
	{
		$latte = new Engine();
		$latte->onCompile[] = static function (Engine $latte): void {
			TagRootMacros::install($latte->getCompiler());
		};

		return $latte->renderToString(__DIR__ . '/t.latte');
	}

	public function dynamicAddMacro(string $name): string
	{
		$latte = new Engine();
		$latte->addMacro($name, 'echo 1;');

		return $latte->renderToString(__DIR__ . '/t.latte');
	}

}
