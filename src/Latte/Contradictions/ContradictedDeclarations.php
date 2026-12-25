<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Contradictions;

use Nette\Forms\Form;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Throwable;
use function array_column;
use function array_diff;
use function array_keys;
use function array_map;
use function array_values;
use function in_array;
use function sprintf;

/**
 * The declarations of a template that do not accept what PHP code renders it with.
 *
 * @phpstan-import-type Value from RenderedValues
 */
final class ContradictedDeclarations
{

	private RenderedValues $values;

	private DeclaredTypeJudge $judge;

	private LatteUniverse $universe;

	private TemplateEdgeIndex $index;

	private TypeStringResolver $typeStringResolver;

	/** @var array{string, array{contradictions: list<Contradiction>, classes: list<string>}}|null */
	private ?array $last = null;

	public function __construct(
		RenderedValues $values,
		DeclaredTypeJudge $judge,
		LatteUniverse $universe,
		TemplateEdgeIndex $index,
		TypeStringResolver $typeStringResolver
	)
	{
		$this->values = $values;
		$this->judge = $judge;
		$this->universe = $universe;
		$this->index = $index;
		$this->typeStringResolver = $typeStringResolver;
	}

	/**
	 * @return list<Contradiction>
	 */
	public function of(string $file): array
	{
		return $this->read($file)['contradictions'];
	}

	/**
	 * The classes the declared types and the values compared with them name.
	 *
	 * @return list<string>
	 */
	public function classesOf(string $file): array
	{
		return $this->read($file)['classes'];
	}

	/**
	 * Whether a variable declared as a form gets a value that is not one: which fields the form has is then not known.
	 */
	public function contradictsForm(string $file): bool
	{
		foreach ($this->of($file) as $contradiction) {
			if ((new ObjectType(Form::class))->isSuperTypeOf(
				TypeCombinator::removeNull($contradiction->getDeclared()),
			)->yes()) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array{contradictions: list<Contradiction>, classes: list<string>}
	 */
	private function read(string $file): array
	{
		if ($this->last === null || $this->last[0] !== $file) {
			$this->last = [$file, $this->judge($file)];
		}

		return $this->last[1];
	}

	/**
	 * @return array{contradictions: list<Contradiction>, classes: list<string>}
	 */
	private function judge(string $file): array
	{
		$template = $this->universe->relativePath($file);
		$contradictions = [];
		$classes = [];
		foreach ($this->declarationsOf($file) as [$name, $description, $line, $class]) {
			$given = $this->values->of($template, $name, $class !== null);
			if ($given['values'] === []) {
				continue;
			}

			try {
				$declared = $this->typeStringResolver->resolve($description);
			} catch (Throwable $e) {
				continue;
			}

			foreach ([$declared, ...array_column($given['values'], 'type')] as $type) {
				foreach ($type->getReferencedClasses() as $referenced) {
					$classes[$referenced] = true;
				}
			}

			$contradiction = $this->compare(
				$template,
				$name,
				$declared,
				$class === null ? 'Variable $' . $name : sprintf('Property %s::$%s', $class, $name),
				$line,
				$given['values'],
				$given['complete'],
			);
			if ($contradiction !== null) {
				$contradictions[] = $contradiction;
			}
		}

		return [
			'contradictions' => $contradictions,
			'classes' => array_map('strval', array_keys($classes)),
		];
	}

	/**
	 * @param list<Value> $values
	 */
	private function compare(
		string $template,
		string $name,
		Type $declared,
		string $subject,
		int $line,
		array $values,
		bool $complete
	): ?Contradiction
	{
		$refused = [];
		$fitting = [];
		$certain = $complete;
		$onlyNull = true;
		foreach ($values as $value) {
			$verdict = $this->judge->judge($declared, $value['type']);
			// The factory names the object by its class or an ancestor of it, which says nothing about a wider type.
			if ($value['factory'] && $verdict === DeclaredTypeJudge::MAY_NOT_FIT) {
				$verdict = DeclaredTypeJudge::UNKNOWN;
			}

			$certain = $certain && $verdict === DeclaredTypeJudge::CONTRADICTS;
			if ($verdict === DeclaredTypeJudge::FITS) {
				$fitting[] = $value;
			} elseif ($verdict !== DeclaredTypeJudge::UNKNOWN) {
				$refused[] = $value;
				$onlyNull = $onlyNull && $value['type']->isNull()->yes();
			}
		}

		// The rule level decides whether a value that may be null fits, whichever assignments it is null by.
		if (
			$refused === []
			|| ($onlyNull && $fitting !== [] && $this->judge->judge(
				$declared,
				TypeCombinator::union(...array_column([...$refused, ...$fitting], 'type')),
			) === DeclaredTypeJudge::FITS)
		) {
			return null;
		}

		foreach ($certain ? $this->values->handedOn($template, $name) : [] as $type) {
			$certain = $certain && $this->judge->judge($declared, $type) === DeclaredTypeJudge::CONTRADICTS;
		}

		return new Contradiction($subject, $declared, $line, $certain, $refused, $fitting);
	}

	/**
	 * The declarations of the variables the template gets from outside, the one in effect for each name.
	 *
	 * @return list<array{string, string, int, string|null}> name, type, line, the template class declaring it
	 */
	private function declarationsOf(string $file): array
	{
		$declarations = $this->index->declarationsFor($file);
		$facts = $this->index->factsFor($file);
		$found = [];
		$lines = $declarations->getHeaderVarTypeLines();
		foreach ($declarations->getHeaderVarTypes() as $name => $type) {
			$found[$name] = [$name, $type, $lines[$name], null];
		}

		foreach ($declarations->getParameters() ?? [] as [$type, $name, , $line]) {
			if ($type === null) {
				unset($found[$name]);
			} else {
				$found[$name] = [$name, $type, $line, null];
			}
		}

		$declared = $found;
		$class = $declarations->getTemplateTypeClass();
		$classLine = $declarations->getTemplateTypeLine();
		if ($class !== null && $classLine !== null) {
			foreach ($this->index->getTemplateClassProperties()->of($class) ?? [] as $name => $type) {
				$found[$name] ??= [$name, $type, $classLine, $class];
			}
		}

		$defaults = $facts->getTopLevelDefaults();
		foreach ($declarations->getTypedDefaults() as [$name, $type, $line]) {
			if (in_array($name, $defaults, true)) {
				$found[$name] ??= [$name, $type, $line, null];
			}
		}

		$found = array_values($found);
		$blocks = array_diff($facts->getBlockNames(), $facts->getDefineNames());
		$blockLines = $facts->getBlockDeclaredVarLines();
		foreach ($facts->getBlockDeclaredVars() as $block => $types) {
			foreach (in_array($block, $blocks, true) ? $types : [] as $name => $type) {
				$line = $blockLines[$block][$name] ?? null;
				if ($line !== null && !isset($declared[$name]) && !isset($facts->getTopLevelVars()[$name])) {
					$found[] = [$name, $type, $line, null];
				}
			}
		}

		return $found;
	}

}
