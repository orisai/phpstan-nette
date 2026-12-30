<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Form;
use function array_map;
use function array_walk;
use function register_shutdown_function;

final class ClosuresInPlace
{

	/** @var callable|null */
	private $kept;

	public function internalFunction(): void
	{
		$form = new Form();
		array_map(static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		}, [1]);
		$form->addText('a');
	}

	public function internalFunctionAfter(): void
	{
		$form = new Form();
		$form->addText('a');
		array_map(static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		}, [1]);
	}

	public function arrow(): void
	{
		$form = new Form();
		array_map(static fn (): bool => isset($form['a']), [1]);
		array_map(fn () => $form['a'], [1]);
		$form->addText('a');
	}

	public function annotatedMethod(): void
	{
		$form = new Form();
		$this->invoking(static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		});
		$form->addText('a');
	}

	public function unannotatedMethod(): void
	{
		$form = new Form();
		$this->keeping(static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		});
		$form->addText('a');
	}

	public function laterFunction(): void
	{
		$form = new Form();
		register_shutdown_function(static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		});
		$form->addText('a');
	}

	public function calledExpression(): void
	{
		$form = new Form();
		(static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		})();
		$form->addText('a');
	}

	public function calledBefore(): void
	{
		$form = new Form();
		$check = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		$check();
		$form->addText('a');
	}

	public function calledAfter(): void
	{
		$form = new Form();
		$check = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		$form->addText('a');
		$check();
		$form->addText('b');
	}

	public function calledBeforeAndAfter(): void
	{
		$form = new Form();
		$check = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		$check();
		$form->addText('a');
		$check();
	}

	public function calledAndKept(): void
	{
		$form = new Form();
		$check = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		$check();
		$form->addText('a');
		$form->onSuccess[] = $check;
	}

	public function byReference(): void
	{
		$form = new Form();
		$check = static function () use (&$form): void {
			isset($form['a']);
			$form['a'];
		};
		$form = new Form();
		$form->addText('b');
		$check();
		$form->addText('a');
	}

	public function nested(): void
	{
		$form = new Form();
		array_map(static function () use ($form): void {
			(static function () use ($form): void {
				isset($form['a']);
				$form['a'];
			})();
			$form->addText('a');
		}, [1]);
	}

	public function nestedInAKeptClosure(): void
	{
		$form = new Form();
		$form->onSuccess[] = static function () use ($form): void {
			array_map(static function () use ($form): void {
				isset($form['a']);
				$form['a'];
			}, [1]);
		};
		$form->addText('a');
	}

	public function firstClassCallable(): void
	{
		$form = new Form();
		$check = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		array_map($check(...), [1]);
		$form->addText('a');
	}

	public function recursion(): void
	{
		$form = new Form();
		$check = static function (int $times) use (&$check, $form): void {
			isset($form['a']);
			$form['a'];
			if (!isset($form['b'])) {
				$form->addText('b');
			}

			if ($times > 0) {
				$check($times - 1);
			}
		};
		$check(1);
		$form->addText('a');
	}

	public function runAgain(): void
	{
		$form = new Form();
		array_map(static function () use ($form): void {
			if (!isset($form['a'])) {
				$form->addText('a');
			}
		}, [1, 2]);
	}

	public function eventHandler(): void
	{
		$form = new Form();
		$form->onSuccess[] = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		$form->addText('a');
	}

	public function storedAndReturned(): callable
	{
		$form = new Form();
		$this->kept = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		$returned = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		$form->addText('a');

		return $returned;
	}

	public function addedByTheCallee(): void
	{
		$form = new Form();
		$this->filling($form, static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		});
		$form->addText('b');
	}

	public function removedBeforeTheCall(): void
	{
		$form = new Form();
		$form->addText('a');
		$check = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		$form->removeComponent($form['a']);
		$check();
	}

	public function inALoop(): void
	{
		$form = new Form();
		$check = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		foreach ([1, 2] as $number) {
			$check();
			$form->addText('a');
			$form->addText('b' . $number);
		}
	}

	/**
	 * @param list<int> $numbers
	 */
	public function directlyInALoop(array $numbers): void
	{
		$form = new Form();
		foreach ($numbers as $number) {
			isset($form['a']);
			$form['a'];
			$form->addText('a');
		}
	}

	/**
	 * @param list<int> $numbers
	 */
	public function calledInALoop(array $numbers): void
	{
		$form = new Form();
		$check = static function () use ($form): void {
			isset($form['a']);
			$form['a'];
		};
		foreach ($numbers as $number) {
			$check();
			$form->addText('a');
		}
	}

	public function loopingCallee(): void
	{
		$form = new Form();
		$this->each([1, 2], static function () use ($form): void {
			isset($form['a']);
			$form->addText('a');
		});
	}

	public function mappingCallee(): void
	{
		$form = new Form();
		$this->map([1, 2], static function () use ($form): void {
			isset($form['a']);
			$form->addText('a');
		});
	}

	public function assignedAgain(): void
	{
		$form = new Form();
		$check = static function () use ($form): void {
			isset($form['a']);
		};
		$check();
		$form->addText('a');
		$check = static function () use ($form): void {
			isset($form['a']);
		};
		$check();
	}

	public function captured(): void
	{
		$form = new Form();
		$check = static function () use ($form): void {
			isset($form['a']);
		};
		array_map(static function () use ($check): void {
			$check();
		}, [1]);
		$form->addText('a');
	}

	public function writtenByReference(): void
	{
		$form = new Form();
		$make = static function () use (&$form): void {
			$form = new Form();
			$form->addText('b');
			isset($form['b']);
			isset($form['a']);
		};
		$make();
		$form->addText('a');
	}

	public function container(): void
	{
		$form = new Form();
		$box = $form->addContainer('box');
		array_map(static function () use ($box, $form): void {
			isset($box['a']);
			$box['a'];
			isset($form['box']['a']);
		}, [1]);
		$box->addText('a');
	}

	/**
	 * @param list<int> $numbers
	 * @param-immediately-invoked-callable $callback
	 */
	private function each(array $numbers, callable $callback): void
	{
		foreach ($numbers as $number) {
			$callback($number);
		}
	}

	/**
	 * @param list<int> $numbers
	 * @param-immediately-invoked-callable $callback
	 */
	private function map(array $numbers, callable $callback): void
	{
		array_map($callback, $numbers);
	}

	/**
	 * @param-immediately-invoked-callable $callback
	 */
	private function invoking(callable $callback): void
	{
		$callback();
	}

	/**
	 * @param-immediately-invoked-callable $callback
	 */
	private function filling(Form $form, callable $callback): void
	{
		$form->addText('a');
		$callback();
	}

	private function keeping(callable $callback): void
	{
		$this->kept = $callback;
	}

}

function closureInPlaceOfAFunction(): void
{
	$form = new Form();
	$items = [1];
	array_walk($items, static function () use ($form): void {
		isset($form['a']);
		$form['a'];
	});
	$form->addText('a');
}
