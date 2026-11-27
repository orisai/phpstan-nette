<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Shapes\ShapePrecision;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Parity\FormShapeParityRule;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_diff;
use function array_keys;
use function array_merge;
use function array_unique;
use function array_values;
use function dirname;
use function getenv;
use function implode;
use function in_array;
use function is_array;
use function json_decode;
use function ksort;
use function preg_grep;
use function preg_match;
use function preg_match_all;
use function sort;
use function str_replace;
use function strlen;
use function strrpos;
use function substr;
use function var_export;
use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;
use const PREG_SET_ORDER;

/**
 * Every form builder (`createComponent<Name>()`), every method a form is handed as its first parameter and every local
 * of a method the old engine's in-file walk types as a form (LocalFormParityRule: the body's shape against the traced
 * one where the body returns, `local$<name>`) in the Forms fixture trees (the dumpType fixtures and the inference
 * fixtures), every property a form may be held in (RootFormParityRule, `property$<name>`) and every literal read of a
 * child of a container class's own form (OwnChildParityRule, `own$<name>`, the class only): the shape the old engine
 * gives (IndexShapeResolver,
 * with `forms.internals.tracedShapes` off) against the shape the forms domain on the tracing core gives
 * (Forms\Shapes\FormShapes), read in one analysis by FormShapeParityRule with which of the two a read takes
 * (ShapePrecision). The counts of each answer are pinned; a site whose read stays on the old engine (the trace is not
 * more precise, or the two contradict) is pinned with what differs and why (Parity/differences.php, UPDATE_SNAPSHOTS=1
 * rewrites the facts and keeps the classes it can derive): the trace does not know something the old engine knows, it
 * is less precise, or the old engine is wrong; the classes are listed in
 * docs/internals/forms.md#the-forms-domain-on-the-tracing-core.
 */
final class FormShapeParityTest extends BaseTestCase
{

	public const TRACED_MORE_PRECISE = 'traced more precise';

	public const BOTH_OPEN = 'both open, for another reason';

	public const TRACED_UNKNOWN = 'traced does not know';

	public const TRACED_LESS_PRECISE = 'traced less precise';

	public const OLD_WRONG = 'old wrong';

	// How many sites take which answer (ShapePrecision): the traced one where it is more precise, the indexed one where
	// the two are equal or the trace is less precise, their opened join where they contradict.
	private const VERDICTS = [
		ShapePrecision::CONTRADICTS => 20,
		ShapePrecision::EQUAL => 1_054,
		ShapePrecision::INDEXED => 83,
		ShapePrecision::TRACED => 401,
	];

	private const CAUSES = [
		// Pinned by hand: the class the rules below cannot derive, and why.
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		'Unit/Forms/Component/Fixtures/DumpType/MFormAddsTagKeepsBodyModifiers.php:67:builder:createComponentForm' => [self::OLD_WRONG, 'a `@form-adds` body\'s `setNullable()` runs (the old engine takes the tag alone), and the trace reads the names the abstract hook adds in the concrete subclass'],
		'Unit/Forms/Component/Fixtures/DumpType/MFormAddsTagKeepsBodyModifiers.php:109:path$control-form:-' => [self::OLD_WRONG, 'a `@form-adds` body\'s `setNullable()` runs (the old engine takes the tag alone), and the protection\'s token is an omitted control'],
		'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:20:builder:createComponentForm' => [self::OLD_WRONG, 'setRequired() inside a condition requires nothing unconditionally (FormValuesParityTest::testTheModifiersTheFormsDomainModels)'],
		'Unit/Forms/Component/Fixtures/DumpType/MTwoFactoryRebindsStayOpen.php:114:builder:createComponentForm' => [self::BOTH_OPEN, 'the form may be an object the trace does not know (a foreach value): its fields are possibly present and a call on it opens the form'],
		'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:70:builder:createComponentDisablingCallee' => [self::TRACED_MORE_PRECISE, 'the trace follows the callee disabling the control, but an omission is taken from the trace only where both agree'],
		'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:15:builder:createComponentForm' => [self::TRACED_MORE_PRECISE, 'a removal under a dynamic name makes each child possibly absent, less certain than the old engine\'s open shape claims'],
		'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:34:builder:createComponentForm' => [self::TRACED_MORE_PRECISE, 'a removal under a dynamic name makes each child possibly absent, less certain than the old engine\'s open shape claims'],
		'Unit/Forms/Inference/Fixtures/Integration.php:31:builder:createComponentForm' => [self::TRACED_MORE_PRECISE, 'an owner that is no container, its factory called directly (`$form = $this->createComponentForm()`), answered from what the factory returns: the trace knows the helpers\' names and both scoping buttons of each of the 13 replicators (26, the old engine counts 13), but a slot\'s scope flags keep the old engine\'s answer'],
		'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:43:builder:createComponentLater' => [self::BOTH_OPEN, 'a callback proven to run later is a maybe arm of the trace, which the builder\'s closed shape leaves out: the read takes the indexed shape with the name possibly there (ShapePrecision::withPossiblyAdded(), G-1)'],
		'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:35:builder:createComponentMutated' => [self::BOTH_OPEN, 'a child the trace holds where the old engine closes the container: their join, opened'],
		'Unit/Forms/Component/Fixtures/DumpType/Support/AbstractHookBaseControl.php:11:builder:createComponentForm' => [self::OLD_WRONG, 'a subclass overrides a hook the abstract builder calls and adds no `footer` there (MAbstractHookOverrideFollowedDeeper::buildFooter()): the trace joins the concrete subclasses, the old engine claims the base\'s add certain'],
		'Unit/Forms/Component/Fixtures/DumpType/MLocalNameSets.php:40:builder:createComponentWritten' => [self::TRACED_UNKNOWN, 'deliberate, not blocking: a local a function writes through a by-reference argument (settype()) has no literal name for the trace, which opens the form for a dynamic name (every other name possibly there, a read of one possibly missing) where the old engine reads the scope and closes it with `typed`: the trace claims less, never more'],
		'Unit/Forms/Component/Fixtures/DumpType/MHelperFormParamCallers.php:42:handler#0:joined' => [self::OLD_WRONG, 'a method handed different forms by its calls on $this may miss a name one of them lacks; the old engine claims every name of every call'],
		'Unit/Forms/Component/Fixtures/DumpType/MHelperFormParamCallers.php:47:handler#0:exposed' => [self::OLD_WRONG, 'a method that is not private may be called by other classes with forms the trace does not read; the old engine closes the form its class\'s calls hand it'],
		'Unit/Forms/Inference/Fixtures/Rule/HelperParamDefaults.php:16:builder:createComponentForm' => [self::OLD_WRONG, 'the builder calls loadDefaultValues(), which writes the int property into the text control: it reads back as written (`int|string`) until a submission replaces it; the old engine does not follow the write and gives `string`'],
		'Unit/Forms/Component/Fixtures/DumpType/DivergentCallsitesStayIComponent.php:23:builder:createComponentB' => [self::OLD_WRONG, 'the builder hands its container `y` to fill(), which reads `p`, a name `y` never holds: the read throws on every path, so creating the component always fails and the trace has no form, where the old engine gives the shape as if the builder returned'],
		'Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:23:builder:createComponentForm' => [self::BOTH_OPEN, 'a replicator\'s own children, open on both for different reasons (the row, traced with its owner, is equal)'],
		'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:52:builder:createComponentRemovingCallee' => [self::TRACED_MORE_PRECISE, 'the trace follows the callee removing the control: certainly absent, where the old engine keeps it possibly present; a name the indexed shape may hold is never given up'],
		'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:61:builder:createComponentUnsettingCallee' => [self::TRACED_MORE_PRECISE, 'the trace follows the callee unsetting the control: certainly absent, where the old engine keeps it possibly present; a name the indexed shape may hold is never given up'],
		'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:116:builder:createComponentFromProperty' => [self::OLD_WRONG, 'a handler read off a property may add a component later: the trace opens the form, the old engine closes it and claims the name absent'],
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	];

	public function testTheTracedShapesAgainstTheOldEngine(): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('The differences are pinned for the primary dependency profile.');
		}

		$root = dirname(__DIR__, 3);
		$isolated = IsolatedPhpstanConfig::create(__DIR__ . '/Parity/parity.neon');
		try {
			$process = new Process(
				[
					PHP_BINARY,
					dirname($root) . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					$root . '/Unit/Forms/Component/Fixtures/DumpType',
					$root . '/Unit/Forms/Inference/Fixtures',
					'-c',
					$isolated->getConfigPath(),
					'--error-format=raw',
					'--no-progress',
					'--memory-limit=4G',
				],
				dirname($root),
			);
			$process->setTimeout(600.0);
			$process->run();
			$out = $process->getOutput() . $process->getErrorOutput();
		} finally {
			$isolated->cleanup();
		}

		preg_match_all(
			'~^(?<file>.+?\.php):(?<line>\d+):' . FormShapeParityRule::PREFIX
				. '\|(?<kind>[^|]*)\|(?<method>[^|]*)\|(?<verdict>[^|]*)\|(?<old>[^|]*)\|(?<new>.*?)(?: \[identifier=[^\]]+\])?$~m',
			$out,
			$matches,
			PREG_SET_ORDER,
		);
		self::assertNotSame([], $matches, $out);

		$sites = 0;
		$verdicts = [];
		$differences = [];
		foreach ($matches as $match) {
			$verdicts[$match['verdict']] = ($verdicts[$match['verdict']] ?? 0) + 1;
			$old = $match['old'] === '-' ? null : json_decode(
				str_replace('¦', '|', $match['old']),
				true,
				512,
				JSON_THROW_ON_ERROR,
			);
			$new = $match['new'] === '-' ? null : json_decode(
				str_replace('¦', '|', $match['new']),
				true,
				512,
				JSON_THROW_ON_ERROR,
			);
			$sites++;
			if ($old === null) {
				$facets = ['old-none'];
			} elseif ($new === null) {
				$facets = [self::names($old) === [] ? 'new-none, old empty' : 'new-none'];
			} else {
				$facets = self::facets($old, $new, '');
			}

			if (
				$facets === []
				|| $match['verdict'] === ShapePrecision::TRACED
				|| $match['verdict'] === ShapePrecision::EQUAL
			) {
				continue;
			}

			$key = substr($match['file'], strlen($root) + 1) . ':' . $match['line'] . ':' . $match['kind'] . ':'
				. $match['method'];
			$differences[$key] = [
				isset(self::CAUSES[$key]) ? implode(': ', self::CAUSES[$key]) : self::classified($facets),
				implode(' ; ', $facets),
			];
		}

		ksort($differences);
		$expectedFile = __DIR__ . '/Parity/differences.php';
		if (getenv('UPDATE_SNAPSHOTS') === '1') {
			FileSystem::write(
				$expectedFile,
				"<?php declare(strict_types = 1);\n\n// phpcs:ignoreFile\n\nreturn " . var_export(
					$differences,
					true,
				) . ";\n",
			);
		}

		self::assertGreaterThan(300, $sites);
		ksort($verdicts);
		self::assertSame(self::VERDICTS, $verdicts);
		foreach (array_keys(self::CAUSES) as $cause) {
			self::assertArrayHasKey($cause, $differences, 'a cause pinned for a site the reads take the trace for');
		}

		self::assertSame(require $expectedFile, $differences);
	}

	/**
	 * @param array<string, mixed> $old
	 * @param array<string, mixed> $new
	 * @return list<string>
	 */
	private static function facets(array $old, array $new, string $at): array
	{
		$facets = [];
		if (self::short($old['class']) !== self::short($new['class'])) {
			$facets[] = $at . 'class:' . self::short($old['class']) . '->' . self::short($new['class']);
		}

		foreach (array_diff($old['open'], $new['open']) as $reason) {
			$facets[] = $at . 'open-old:' . $reason;
		}

		foreach (array_diff($new['open'], $old['open']) as $reason) {
			$facets[] = $at . 'open-new:' . $reason;
		}

		if ($old['mapped'] !== $new['mapped']) {
			$facets[] = $at . 'mapped:' . self::short($old['mapped']) . '->' . self::short($new['mapped']);
		}

		$oldNames = self::names($old);
		$newNames = self::names($new);
		foreach (array_diff($oldNames, $newNames) as $name) {
			$facets[] = $at . 'name-old-only:' . $name;
		}

		foreach (array_diff($newNames, $oldNames) as $name) {
			$facets[] = $at . 'name-new-only:' . $name;
		}

		foreach (array_values(array_unique(array_merge($oldNames, $newNames))) as $name) {
			if (!in_array($name, $oldNames, true) || !in_array($name, $newNames, true)) {
				continue;
			}

			$a = self::map($old['slots'])[$name] ?? null;
			$b = self::map($new['slots'])[$name] ?? null;
			if (($a === null) !== ($b === null)) {
				$facets[] = $at . $name . ':slot-kind';
			} elseif (is_array($a) && is_array($b)) {
				foreach (['value', 'validated', 'presence', 'flags', 'class'] as $facet) {
					if ($a[$facet] !== $b[$facet]) {
						$facets[] = $at . $name . ':' . $facet . ':' . self::text($a[$facet]) . '->' . self::text(
							$b[$facet],
						);
					}
				}
			}

			$typeA = self::map($old['types'])[$name] ?? null;
			$typeB = self::map($new['types'])[$name] ?? null;
			if ($typeA !== $typeB) {
				$facets[] = $at . $name . ':type:' . self::short($typeA) . '->' . self::short($typeB);
			}

			foreach (['containers' => ['shape'], 'replicators' => ['row', 'own']] as $kind => $parts) {
				$x = self::map($old[$kind])[$name] ?? null;
				$y = self::map($new[$kind])[$name] ?? null;
				if (($x === null) !== ($y === null)) {
					$facets[] = $at . $name . ':' . $kind . '-kind';

					continue;
				}

				if (!is_array($x) || !is_array($y)) {
					continue;
				}

				if ($x['presence'] !== $y['presence']) {
					$facets[] = $at . $name . ':presence:' . $x['presence'] . '->' . $y['presence'];
				}

				foreach ($parts as $part) {
					$inner = $part === 'shape' ? $at . $name . '/' : $at . $name . '[' . $part . ']/';
					$facets = array_merge($facets, self::facets($x[$part], $y[$part], $inner));
				}
			}
		}

		return $facets;
	}

	// The class a difference falls in from what differs: a shape only one side has, the replicator's own children open
	// on both, a reason the old engine opens for and the trace resolves, the names the trace does not know, and so on.

	/**
	 * @param list<string> $facets
	 */
	private static function classified(array $facets): string
	{
		if ($facets === ['new-none']) {
			return self::TRACED_UNKNOWN . ': no shape';
		}

		if ($facets === ['new-none, old empty']) {
			return self::BOTH_OPEN . ': no form the old engine knows a child of';
		}

		if ($facets === ['old-none']) {
			return self::TRACED_MORE_PRECISE . ': only the trace has a shape';
		}

		$rest = [];
		foreach ($facets as $facet) {
			if (
				preg_match(
					'~\[own\]/(class:(Container)?->|open-old:container_reference$|open-new:unfollowed_call$)~',
					$facet,
				) !== 1
				&& preg_match('~:type:Container/happens->CustomReplicatorContainer/happens$~', $facet) !== 1
			) {
				$rest[] = $facet;
			}
		}

		if ($rest === []) {
			return self::BOTH_OPEN . ': a replicator\'s own children (the trace names its class)';
		}

		$kinds = [];
		foreach ($rest as $facet) {
			$kinds[self::kind($facet)] = true;
		}

		$kinds = array_keys($kinds);
		sort($kinds);
		$only = static fn (string ...$allowed): bool => array_diff($kinds, $allowed) === [];

		if ($only('scope')) {
			return self::TRACED_UNKNOWN . ': a validation scope is recorded, not projected';
		}

		if ($only('presence-maybe')) {
			return self::TRACED_LESS_PRECISE . ': a callback runs as an arm the path may skip';
		}

		if (preg_grep('~^open-old:callback_timing$~', $rest) === $rest) {
			return self::TRACED_UNKNOWN . ': a callback stored for later (an event handler) may add a child; the builder\'s shape leaves it out (8g)';
		}

		if (
			$only('open-old', 'open-new', 'name-new')
			&& in_array('open-new', $kinds, true)
			&& in_array('name-new', $kinds, true)
		) {
			return self::TRACED_MORE_PRECISE . ': both open, the trace knows more names';
		}

		if ($only('open-old', 'name-new', 'class', 'type')) {
			return self::TRACED_MORE_PRECISE . ': the trace follows what the old engine opens for';
		}

		if ($only('open-old', 'open-new')) {
			return self::BOTH_OPEN;
		}

		if ($only('open-new-dynamic', 'name-old')) {
			return self::TRACED_UNKNOWN . ': a name held in a local';
		}

		if ($only('name-old', 'open-old', 'open-new')) {
			return self::TRACED_UNKNOWN . ': a child added from outside the builder or through code the trace does not read';
		}

		if ($only('row')) {
			return self::TRACED_UNKNOWN . ': a row factory that is no closure handed to the replicator factory';
		}

		if ($only('flags-omission')) {
			return self::TRACED_UNKNOWN . ': a disabler the old engine reads';
		}

		return 'unclassified: ' . implode(',', $kinds);
	}

	private static function kind(string $facet): string
	{
		if (preg_match('~\[row\]/~', $facet) === 1) {
			return 'row';
		}

		if (preg_match('~:flags:[^>]*s\d+->~', $facet) === 1) {
			return 'scope';
		}

		if (preg_match('~:flags:~', $facet) === 1) {
			return 'flags-omission';
		}

		if (preg_match('~:presence:happens->maybe$~', $facet) === 1) {
			return 'presence-maybe';
		}

		if (preg_match('~open-new:dynamic_name$~', $facet) === 1) {
			return 'open-new-dynamic';
		}

		foreach (['open-old', 'open-new', 'name-old', 'name-new', 'class', 'mapped'] as $kind) {
			if (preg_match('~(^|/)' . $kind . '[-:]~', $facet) === 1) {
				return $kind;
			}
		}

		if (preg_match('~:type:~', $facet) === 1) {
			return 'type';
		}

		return 'other';
	}

	/**
	 * @param array<string, mixed> $shape
	 * @return list<string>
	 */
	private static function names(array $shape): array
	{
		$names = [];
		foreach (['slots', 'types', 'containers', 'replicators'] as $kind) {
			foreach (array_keys(self::map($shape[$kind])) as $name) {
				$names[] = $name;
			}
		}

		$names = array_values(array_unique($names));
		sort($names);

		return $names;
	}

	/**
	 * @param mixed $value
	 * @return array<string, mixed>
	 */
	private static function map($value): array
	{
		return is_array($value) ? $value : [];
	}

	/**
	 * @param mixed $value
	 */
	private static function text($value): string
	{
		return is_array($value) ? implode(',', $value) : (string) $value;
	}

	/**
	 * @param mixed $class
	 */
	private static function short($class): string
	{
		$class = (string) $class;

		return substr($class, (int) strrpos($class, '\\') + ($class !== '' && strrpos($class, '\\') !== false ? 1 : 0));
	}

}
