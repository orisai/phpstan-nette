<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Reflection\ClassReflection;

// The body being composed: for which class, in which class's source, under which name for messages.
final class Frame
{

	private ClassReflection $entryClass;

	private ClassReflection $lexicalClass;

	private string $methodName;

	private string $file;

	private string $key;

	/** @var ClassMethod|Closure|ArrowFunction */
	private $node;

	/**
	 * @param ClassMethod|Closure|ArrowFunction $node
	 */
	public function __construct(
		ClassReflection $entryClass,
		ClassReflection $lexicalClass,
		string $methodName,
		string $file,
		string $key,
		$node
	)
	{
		$this->node = $node;
		$this->entryClass = $entryClass;
		$this->lexicalClass = $lexicalClass;
		$this->methodName = $methodName;
		$this->file = $file;
		$this->key = $key;
	}

	public function getEntryClass(): ClassReflection
	{
		return $this->entryClass;
	}

	public function getLexicalClass(): ClassReflection
	{
		return $this->lexicalClass;
	}

	public function getMethodName(): string
	{
		return $this->methodName;
	}

	public function getFile(): string
	{
		return $this->file;
	}

	// The body's identity (file and start line, or a closure's), for locals and recursion.
	public function getKey(): string
	{
		return $this->key;
	}

	/**
	 * @return ClassMethod|Closure|ArrowFunction
	 */
	public function getNode()
	{
		return $this->node;
	}

	public function label(): string
	{
		return $this->lexicalClass->getName() . '::' . $this->methodName . '()';
	}

}
