<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use OriPhpstan\Nette\Latte\Compile\SliceClassName;
use OriPhpstan\Nette\Latte\Compile\TemplateClassName;
use OriPhpstan\Nette\Latte\Declarations\TemplateClassProperties;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Modifiers;
use PhpParser\Node\Arg;
use PhpParser\Node\Const_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\Expression;
use function array_map;
use function array_merge;
use function array_unique;
use function sort;
use const SORT_STRING;

final class DependencyEdgeEmitter
{

	/**
	 * @param array<Stmt> $stmts
	 * @param list<string> $neighborRelPaths
	 * @return array<Stmt>
	 */
	public function emit(array $stmts, array $neighborRelPaths): array
	{
		return $this->emitClassRefs($stmts, array_map(
			static fn (string $rel): string => TemplateClassName::edgeForPath($rel),
			$neighborRelPaths,
		));
	}

	/**
	 * @param array<Stmt> $stmts
	 * @param list<string> $sliceIncluderRelPaths the includers whose slice file exists
	 * @return array<Stmt>
	 */
	public function emitSliceRefs(array $stmts, array $sliceIncluderRelPaths): array
	{
		return $this->emitClassRefs($stmts, array_map(
			static fn (string $rel): string => SliceClassName::forPath($rel),
			$sliceIncluderRelPaths,
		));
	}

	/**
	 * @param array<Stmt> $stmts
	 * @param list<string> $classNames existing classes
	 * @return array<Stmt>
	 */
	public function emitDiscoveryRefs(array $stmts, array $classNames): array
	{
		return $this->emitClassRefs($stmts, $classNames);
	}

	/**
	 * @param array<Stmt> $stmts
	 * @param list<string> $classNames the classes whose declared method return typed an include argument reaching the
	 *     template
	 * @return array<Stmt>
	 */
	public function emitArgumentCallRefs(array $stmts, array $classNames): array
	{
		return $this->emitClassRefs($stmts, $classNames);
	}

	/**
	 * @param array<Stmt> $stmts
	 * @param list<string> $classNames
	 * @return array<Stmt>
	 */
	private function emitClassRefs(array $stmts, array $classNames): array
	{
		if ($classNames === []) {
			return $stmts;
		}

		$main = MainMethodFinder::find($stmts);
		if ($main === null) {
			return $stmts;
		}

		$classNames = array_unique($classNames);
		sort($classNames, SORT_STRING);

		// Prepended: main()'s body ends in a `return`.
		$main->stmts = array_merge(array_map(
			static fn (string $className): Stmt => self::buildAnalyzedCall($className),
			$classNames,
		), $main->stmts ?? []);

		return $stmts;
	}

	/**
	 * Ties the result of the file to every {templateType} class its consumers reflect, which the generated code does not
	 * reference otherwise.
	 *
	 * @param array<Stmt> $stmts
	 * @param list<string> $templateTypeClasses every {templateType} class of the transitive include graph
	 * @return array<Stmt>
	 */
	public function emitTemplateTypeRef(
		array $stmts,
		array $templateTypeClasses,
		TemplateClassProperties $templateClassProperties
	): array
	{
		$existing = [];
		foreach ($templateTypeClasses as $templateTypeClass) {
			if ($templateClassProperties->isClass($templateTypeClass)) {
				$existing[] = $templateTypeClass;
			}
		}

		return $this->emitClassRefs($stmts, $existing);
	}

	/**
	 * @param array<Stmt> $stmts
	 * @return array<Stmt>
	 */
	public function emitFingerprint(array $stmts, string $fingerprint): array
	{
		$class = MainMethodFinder::findClass($stmts);
		if ($class === null) {
			return $stmts;
		}

		// Public: PHPStan's ExportedNodeResolver drops a private constant, so it would not be diffed.
		$const = new ClassConst(
			[new Const_('LATTE_EDGE_FINGERPRINT', new String_($fingerprint))],
			Modifiers::PUBLIC,
			['startLine' => 1, 'endLine' => 1],
		);

		$class->stmts = array_merge([$const], $class->stmts);

		return $stmts;
	}

	private static function buildAnalyzedCall(string $className): Expression
	{
		$call = new StaticCall(
			new FullyQualified(Helpers::class),
			new Identifier('analyzed'),
			[new Arg(new ClassConstFetch(new FullyQualified($className), new Identifier('class')))],
			['startLine' => 1, 'endLine' => 1],
		);

		return new Expression($call, ['startLine' => 1, 'endLine' => 1]);
	}

}
