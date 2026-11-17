<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Analyzer\CalleeShapeResolver;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\TraitAwareMethodLocator;
use OriPhpstan\Nette\Tracing\Parse\SharedRichParser;
use PhpParser\Error;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\FormShapeTestCase;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\BodyVisibilityHelpers;
use function is_dir;
use function strpos;
use function sys_get_temp_dir;
use function uniqid;

final class UnparsableBodyFileTest extends FormShapeTestCase
{

	/** @var list<string> */
	private array $dirs = [];

	protected function tearDown(): void
	{
		parent::tearDown();
		foreach ($this->dirs as $dir) {
			if (is_dir($dir)) {
				FileSystem::delete($dir);
			}
		}
	}

	public function testAParserErrorReachesACalleeResolverHandedTheParserItself(): void
	{
		$this->expectException(ParserErrorsException::class);

		$this->resolve($this->resolverWith($this->rejectingParser()), 'adds');
	}

	public function testACalleeInAFileNoParserReadsIsUnresolvedNeverAbsent(): void
	{
		$resolver = $this->resolverWith(new SharedRichParser($this->rejectingParser(), 8));

		self::assertNull($this->resolve($resolver, 'adds'));
		self::assertNull($this->resolve($resolver, 'emptyBody'));
	}

	public function testAMethodInAFileNoParserReadsIsNotLocated(): void
	{
		$locator = new TraitAwareMethodLocator(new SharedRichParser($this->rejectingParser(), 8));

		self::assertNull($locator->locate(new ReflectionMethod(BodyVisibilityHelpers::class, 'adds')));
	}

	/**
	 * @return array{method: ClassMethod, file: string, paramName: string, paramClass: string}|null
	 */
	private function resolve(CalleeShapeResolver $resolver, string $method): ?array
	{
		return $resolver->resolveContainerParam(
			new MethodCall(new Variable('this'), new Identifier($method), [new Arg(new Variable('form'))]),
			0,
			BodyVisibilityHelpers::class,
		);
	}

	private function resolverWith(Parser $parser): CalleeShapeResolver
	{
		$dir = sys_get_temp_dir() . '/unparsable-body-file-' . uniqid('', true);
		FileSystem::createDir($dir);
		$this->dirs[] = $dir;

		return new CalleeShapeResolver($parser, self::createReflectionProvider(), new FormShapeCache($dir));
	}

	private function rejectingParser(): Parser
	{
		return new class ($this->createRichParser()) implements Parser {

			private Parser $inner;

			public function __construct(Parser $inner)
			{
				$this->inner = $inner;
			}

			public function parseFile(string $file): array
			{
				if (strpos($file, 'BodyVisibilityHelpers') !== false) {
					// @phpstan-ignore phpstanApi.constructor (the exception PHPStan's parsers throw is what has to be met)
					throw new ParserErrorsException([new Error('Syntax error, unexpected T_STATIC')], $file);
				}

				return $this->inner->parseFile($file);
			}

			public function parseString(string $sourceCode): array
			{
				return $this->inner->parseString($sourceCode);
			}

		};
	}

}
