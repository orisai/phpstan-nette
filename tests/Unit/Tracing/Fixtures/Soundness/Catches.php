<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

use Exception;
use LogicException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

final class Catches
{

	public function notMatching(): void
	{
		try {
			throw new LogicException();
		} catch (RuntimeException $e) {
			mark('caught');
		}

		mark('afterTry');
	}

	public function matchingAParent(): void
	{
		try {
			throw new UnexpectedValueException();
		} catch (RuntimeException $e) {
			mark('caught');
		}

		mark('afterTry');
	}

	public function firstMatchingCatch(): void
	{
		try {
			throw new UnexpectedValueException();
		} catch (LogicException $e) {
			mark('logic');
		} catch (RuntimeException | LogicException $e) {
			mark('runtime');
		} catch (Exception $e) {
			mark('exception');
		}
	}

	public function unknownClass(Throwable $error): void
	{
		try {
			throw $error;
		} catch (RuntimeException $e) {
			mark('caught');
		}

		mark('afterTry');
	}

	public function throwableCatchesAll(Throwable $error): void
	{
		try {
			throw $error;
		} catch (Throwable $e) {
			mark('caught');
		}

		mark('afterTry');
	}

	public function thrownByACallee(): void
	{
		try {
			$this->fail();
		} catch (LogicException $e) {
			mark('caught');
		}

		mark('afterTry');
	}

	private function fail(): void
	{
		throw new RuntimeException();
	}

}
