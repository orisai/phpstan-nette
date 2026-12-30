<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function sprintf;

/**
 * Whether a closure capturing a form runs in place is what the callee's PHPDoc in another file says, its own or an
 * inherited one.
 */
final class ClosureInPlaceInvalidationTest extends FormsInvalidationMatrixCase
{

	private const IMMEDIATELY = '@param-immediately-invoked-callable $callback';

	private const LATER = '@param-later-invoked-callable $callback';

	public function testTheCalleesPhpDocChanges(): void
	{
		$this->assertScenario(
			'closure-in-place',
			[
				['mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
					'Contract.php',
					self::contract(self::LATER),
				), 'expect' => [self::check(12, 'always'), self::read(20), self::read(28)]],
				['mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
					'Runner.php',
					self::runner(self::LATER),
				), 'expect' => [self::check(12, 'always'), self::read(28)]],
				['mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
					'functions.php',
					self::functions(self::LATER),
				), 'expect' => [self::check(12, 'always')]],
				['mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
					'Contract.php',
					self::contract(self::IMMEDIATELY),
				), 'expect' => [self::check(12, 'never')]],
			],
		);
	}

	public function testWorkersAndOneProcessReportTheSameInEitherFileOrder(): void
	{
		$reports = [];
		foreach (['a', 'z'] as $directory) {
			foreach ([true, false] as $single) {
				$scenario = $this->newScenario('closure-in-place-order');
				if ($single) {
					$scenario->singleProcess();
				}

				try {
					$scenario->write($directory . '/Contract.php', self::contract(self::IMMEDIATELY));
					$scenario->write($directory . '/Runner.php', self::runner(self::IMMEDIATELY));
					$scenario->write($directory . '/functions.php', self::functions(self::IMMEDIATELY));
					$scenario->write('m/Consumer.php', self::consumer());
					$reports[] = $scenario->pristine()->getErrorText();
					$reports[] = $scenario->run()->getErrorText();
				} finally {
					$scenario->cleanup();
				}
			}
		}

		self::assertStringContainsString("Form component 'a' does not exist.", $reports[0]);
		foreach ($reports as $report) {
			self::assertSame($reports[0], $report);
		}
	}

	/**
	 * @return list<string>
	 */
	protected function seedErrors(): array
	{
		return [self::check(12, 'never'), self::read(20), self::read(28)];
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('Contract.php', self::contract(self::IMMEDIATELY));
		$scenario->write('Runner.php', self::runner(self::IMMEDIATELY));
		$scenario->write('functions.php', self::functions(self::IMMEDIATELY));
		$scenario->write('Consumer.php', self::consumer());
	}

	private static function check(int $line, string $when): string
	{
		return sprintf(
			"Consumer.php:%d :: orisai.nette.component.constantExistenceCheck :: Form component 'a' in isset() %s exists.",
			$line,
			$when,
		);
	}

	private static function read(int $line): string
	{
		return sprintf(
			"Consumer.php:%d :: orisai.nette.component.noSuchComponent :: Form component 'a' does not exist.",
			$line,
		);
	}

	private static function contract(string $tag): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

interface Contract
{

	/**
	 * $tag
	 */
	public function inherited(callable \$callback): void;

}

PHP;
	}

	private static function runner(string $tag): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class Runner implements Contract
{

	public function inherited(callable \$callback): void
	{
		\$callback();
	}

	/**
	 * $tag
	 */
	public function own(callable \$callback): void
	{
		\$callback();
	}

}

PHP;
	}

	private static function functions(string $tag): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

/**
 * $tag
 */
function runCallback(callable \$callback): void
{
	\$callback();
}

PHP;
	}

	private static function consumer(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

final class Consumer
{

	public function inherited(Runner $runner): void
	{
		$form = new Form();
		$runner->inherited(static function () use ($form): void {
			var_dump(isset($form['a']));
		});
		$form->addText('a');
	}

	public function own(Runner $runner): void
	{
		$form = new Form();
		$runner->own(static fn () => $form['a']);
		$form->addText('a');
	}

	public function ofAFunction(): void
	{
		$form = new Form();
		runCallback(static function () use ($form): void {
			var_dump($form['a']);
		});
		$form->addText('a');
	}

}

PHP;
	}

}
