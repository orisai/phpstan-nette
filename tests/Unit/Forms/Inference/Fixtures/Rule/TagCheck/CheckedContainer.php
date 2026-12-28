<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagCheck;

use Nette\Forms\Container;

abstract class CheckedContainer extends Container
{

	/** @orisai-nette-form-replicator 1 */
	public function addRows(string $name, callable $factory): Container
	{
		return $this->addContainer($name);
	}

	/** @orisai-nette-form-replicator 1 \Nette\Forms\Container of rows */
	public function addNamed(string $name, callable $factory): void
	{
	}

	/** @orisai-nette-form-replicator 9 */
	public function addVariadic(string $name, callable ...$factories): Container
	{
		return $this->addContainer($name);
	}

	/** @orisai-nette-form-replicator 1 */
	abstract public function addAbstract(string $name, callable $factory);

	/** @orisai-nette-form-replicator $factory */
	public function addByName(string $name, callable $factory): Container
	{
		return $this->addContainer($name);
	}

	/** @orisai-nette-form-replicator 2 */
	public function addBeyond(string $name, callable $factory): Container
	{
		return $this->addContainer($name);
	}

	/** @orisai-nette-form-replicator 1 */
	public function addNoClass(string $name, callable $factory): void
	{
	}

	/** @orisai-nette-form-replicator 1 App\Nope */
	public function addUnknown(string $name, callable $factory): void
	{
	}

	/** @orisai-nette-form-replicator 1 DateTimeImmutable */
	public function addInvalid(string $name, callable $factory): void
	{
	}

	/** @orisai-nette-form-disabler */
	public function disableAll(): void
	{
	}

	/** @orisai-nette-form-modifier nullable */
	public function optional(): void
	{
	}

	/** @orisai-nette-form-read-by-arg *=int */
	public function setMode(string $mode): void
	{
	}

}
