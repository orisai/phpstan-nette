<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Tracing;

use Nette\Utils\Finder;
use OriPhpstan\Nette\Component\Attachment\AttachmentWalk;
use OriPhpstan\Nette\Component\Attachment\ParentAccessors;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use Throwable;
use function array_pop;
use function assert;
use function count;
use function dirname;
use function file_get_contents;
use function ksort;
use function preg_match;
use function str_replace;
use function strlen;
use function substr;
use function substr_count;

// The parent accessor calls the per-body walk tagged as on a detached receiver, against what the component domain on
// the tracing core says of them, over every fixture of the suite.
final class AttachmentParityTest extends PHPStanTestCase
{

	// Every difference is a finding the walk could not make (silent before) or a false positive it made (A1, A4); a
	// possibly-detached receiver is reported under the weaker identifier, its reasons as AttachmentVerdict flags.
	private const DIFFERENCES = [
		// an override of the protected helper may differ: possibly (unknown)
		'Doubles/Component/Tracing/AttachmentBase.php:17' => '- -> possibly 4',
		// the implementation of the abstract hook is not read: possibly (unknown)
		'Doubles/Component/Tracing/AttachmentBase.php:25' => '- -> possibly 4',
		// A1: the component's own method attaches it, read in its file
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:25' => 'certain -> -',
		// A4: the path skipping the arm keeps the attachment the condition made
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:44' => 'certain -> possibly 2',
		// a static helper of another file only reads the component
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:58' => '- -> certain',
		// a dynamic method name is a call whose body is not read
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:91' => '- -> possibly 4',
		// the nullsafe detach runs on some paths
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:107' => '- -> possibly 2',
		// a closure capturing it by reference may replace it
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:117' => '- -> possibly 20',
		// a reference may replace it
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:125' => '- -> possibly 20',
		// an alias is the same object
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:140' => '- -> certain',
		// the one object a factory returns
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:146' => '- -> certain',
		// either of two objects a factory returns
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:152' => '- -> possibly 16',
		// a recursive call already on the stack is not entered again
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:159' => '- -> possibly 2',
		// the next run of the loop finds it attached
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:167' => '- -> possibly 2',
		// a catch may run after the attach
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:181' => '- -> possibly 6',
		// a match arm attaches it
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:192' => '- -> possibly 2',
		// stored, then a call that may reach the store
		'Doubles/Component/Tracing/UnattachedParentAccessTracingFixture.php:200' => '- -> possibly 4',
		// stored, and nothing runs before the access
		'Doubles/Component/UnattachedParentAccessRuleFixture.php:100' => '- -> certain',
		// the arms disagree
		'Doubles/Component/UnattachedParentAccessRuleFixture.php:110' => '- -> possibly 2',
		// the next run of the loop finds it attached
		'Doubles/Component/UnattachedParentAccessRuleFixture.php:165' => '- -> possibly 2',
		// the argument is evaluated before the call mentioning it again
		'Doubles/Component/UnattachedParentAccessRuleFixture.php:225' => '- -> certain',
		// the constructor handed arguments is followed and attaches nothing
		'Doubles/Component/UnattachedParentAccessRuleFixture.php:243' => '- -> certain',
		'Doubles/Component/UnattachedParentAccessRuleFixture.php:251' => '- -> certain',
	];

	public function testTheTraceAgreesWithTheWalkButForTheListedDifferences(): void
	{
		$tracer = self::getContainer()->getService('orisai.nette.component.attachmentTracer');
		assert($tracer instanceof AttachmentTracer);
		$parser = self::getContainer()->getService('orisai.nette.tracing.sharedRichParser');
		assert($parser instanceof Parser);
		$reflectionProvider = self::getContainer()->getByType(ReflectionProvider::class);
		$root = dirname(__DIR__, 3);

		$differences = [];
		foreach (Finder::findFiles('*.php')->from($root . '/Doubles', $root . '/Unit') as $file) {
			$path = (string) $file;
			$source = (string) file_get_contents($path);
			if (preg_match('~->(getForm|getPresenter|lookup|lookupPath|getUniqueId)\(~', $source) !== 1) {
				continue;
			}

			$relative = str_replace('\\', '/', substr($path, strlen($root) + 1));
			foreach (self::bodies($parser->parseFile($path)) as [$body, $class]) {
				$old = [];
				foreach (AttachmentWalk::detachedReceiverCalls(
					$body->getStmts() ?? [],
					ParentAccessors::methodNames(),
				) as $call) {
					$old[$call->getStartLine()] = 'certain';
				}

				try {
					$classReflection = $class === null || !$reflectionProvider->hasClass($class)
						? null
						: $reflectionProvider->getClass($class);
					$trace = $tracer->trace($classReflection, $body, $path);
				} catch (Throwable $e) {
					$differences[$relative . ':' . $body->getStartLine()] = 'error ' . $e->getMessage();

					continue;
				}

				$new = [];
				foreach ($trace->getVerdicts() as $position => $verdict) {
					if ($verdict->isPossible()) {
						$line = substr_count(substr($source, 0, $position), "\n") + 1;
						$new[$line] = $verdict->isCertain() ? 'certain' : 'possibly ' . $verdict->getReasons();
					}
				}

				foreach ($old + $new as $line => $_) {
					if (($old[$line] ?? '-') !== ($new[$line] ?? '-')) {
						$differences[$relative . ':' . $line] = ($old[$line] ?? '-') . ' -> ' . ($new[$line] ?? '-');
					}
				}
			}
		}

		$expected = self::DIFFERENCES;
		ksort($expected);
		ksort($differences);
		self::assertSame($expected, $differences);
	}

	/**
	 * @param array<Node> $nodes
	 * @return list<array{FunctionLike, string|null}>
	 */
	private static function bodies(array $nodes): array
	{
		$collector = new class extends NodeVisitorAbstract {

			/** @var list<array{FunctionLike, string|null}> */
			public array $found = [];

			/** @var list<string|null> */
			private array $classes = [];

			public function enterNode(Node $node): ?Node
			{
				if ($node instanceof ClassLike) {
					$this->classes[] = $node->namespacedName === null ? null : $node->namespacedName->toString();
				}

				if ($node instanceof FunctionLike) {
					$this->found[] = [$node, $this->classes[count($this->classes) - 1] ?? null];
				}

				return null;
			}

			public function leaveNode(Node $node): ?Node
			{
				if ($node instanceof ClassLike) {
					array_pop($this->classes);
				}

				return null;
			}

		};
		$traverser = new NodeTraverser();
		$traverser->addVisitor($collector);
		$traverser->traverse($nodes);

		return $collector->found;
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Fixtures/Component/phpstan-test.neon'];
	}

}
