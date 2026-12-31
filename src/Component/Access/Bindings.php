<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;

/**
 * The bindings of the variables of the files asked about, the last one kept.
 */
final class Bindings
{

	private Parser $parser;

	private ?string $file = null;

	private ?FileBindings $bindings = null;

	private ?EventHandlers $handlers = null;

	public function __construct(Parser $parser)
	{
		$this->parser = $parser;
	}

	public function ofFile(string $file): FileBindings
	{
		if ($this->bindings === null || $this->file !== $file) {
			$this->file = $file;
			$this->handlers = null;
			$this->bindings = new FileBindings($this->parser->parseFile($file));
		}

		return $this->bindings;
	}

	/**
	 * The bindings of the file the scope's code is written in, a trait's own.
	 */
	public function at(Scope $scope): FileBindings
	{
		return $this->ofFile(self::fileOf($scope));
	}

	/**
	 * The callables of the file the scope's code is written in, a trait's own.
	 */
	public function handlersAt(Scope $scope): EventHandlers
	{
		$file = self::fileOf($scope);
		$bindings = $this->ofFile($file);

		return $this->handlers ??= new EventHandlers($this->parser->parseFile($file), $bindings);
	}

	private static function fileOf(Scope $scope): string
	{
		$trait = $scope->isInTrait() ? $scope->getTraitReflection() : null;
		$file = $trait === null ? null : $trait->getFileName();

		return $file ?? $scope->getFile();
	}

}
