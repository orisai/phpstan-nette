<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Declarations\PhpDocTypeQualifier;
use OriPhpstan\Nette\Latte\Postprocess\DeclarationInjector;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapterAccessor;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use function array_keys;
use function array_map;
use function count;
use function preg_match;
use function sprintf;

// Reads an include-family site's argument list through the installed adapter, so no consumer
// tokenizes Latte syntax itself.
final class ArgTyper
{

	private LatteVersionAdapterAccessor $adapterAccessor;

	public function __construct(LatteVersionAdapterAccessor $adapterAccessor)
	{
		$this->adapterAccessor = $adapterAccessor;
	}

	// What the arguments provide in Latte's order (a later item overrides an earlier one, as in the PHP array the tag
	// compiles to): a name every value of the arguments has (with the union of its types), a name only some have
	// (`maybe`, why) and whether a spread or a key the type does not prove leaves the names open (`opener`, why). A
	// spread proves its names when its type is a sealed array shape, or a union of them, with string keys; a key
	// expression when its type is a constant string. What opens the set leaves the names written before it with an
	// unknown type.

	/**
	 * @return array{vars: array<string, string>, maybe: array<string, array{string, string}>, open: bool, opener: string|null}
	 */
	public function typeArgs(IncludeTarget $site, TemplateContext $context): array
	{
		$vars = [];
		$maybe = [];
		$opener = null;

		foreach ($this->parse($site) as $arg) {
			if ($arg->isSpread()) {
				$type = $arg->getVariable() !== null ? $context->getVars()[$arg->getVariable()] ?? 'mixed' : 'mixed';
				$shapes = self::shapes($type);
				$unpacked = $arg->getVariable() !== null ? '$' . $arg->getVariable() : $arg->getSource();
				if ($shapes === null) {
					$opener ??= sprintf('unpacks %s (%s), whose keys are not known', $unpacked, $type);
					self::openUp($vars, $maybe);

					continue;
				}

				$keys = [];
				foreach ($shapes as $shape) {
					foreach ($shape as $key => $_) {
						$keys[$key] = true;
					}
				}

				foreach (array_keys($keys) as $key) {
					$types = [];
					$always = true;
					foreach ($shapes as $shape) {
						if (!isset($shape[$key])) {
							$always = false;

							continue;
						}

						$types[] = $shape[$key][0];
						$always = $always && !$shape[$key][1];
					}

					self::provide(
						$vars,
						$maybe,
						$key,
						DeclarationInjector::flatUnion($types),
						$always,
						sprintf('unpacks %s (%s), which might not have the key \'%s\'', $unpacked, $type, $key),
					);
				}
			} elseif ($arg->isDynamicKey()) {
				$keySource = (string) $arg->getKeySource();
				if (preg_match('~^\d+$~D', $keySource) === 1) {
					continue;
				}

				$keyType = $arg->getKeyVariable() !== null
					? $context->getVars()[$arg->getKeyVariable()] ?? 'mixed'
					: 'mixed';
				$names = self::constantStrings($keyType);
				if ($names === null) {
					$opener ??= sprintf(
						'names a key by %s%s, whose value is not known',
						$keySource,
						$arg->getKeyVariable() !== null ? ' (' . $keyType . ')' : '',
					);
					self::openUp($vars, $maybe);

					continue;
				}

				foreach ($names as $name) {
					self::provide(
						$vars,
						$maybe,
						$name,
						$this->classifyExprType($arg, $context),
						count($names) === 1,
						sprintf('names a key by %s (%s), which might be another one', $keySource, $keyType),
					);
				}
			} elseif ($arg->getName() !== null) {
				$vars[$arg->getName()] = $this->classifyExprType($arg, $context);
				unset($maybe[$arg->getName()]);
			}
		}

		return ['vars' => $vars, 'maybe' => $maybe, 'open' => $opener !== null, 'opener' => $opener];
	}

	/**
	 * @param array<string, string> $vars
	 * @param array<string, array{string, string}> $maybe
	 */
	private static function provide(
		array &$vars,
		array &$maybe,
		string $name,
		string $type,
		bool $always,
		string $reason
	): void
	{
		if ($always) {
			$vars[$name] = $type;
			unset($maybe[$name]);
		} elseif (isset($vars[$name])) {
			$vars[$name] = DeclarationInjector::flatUnion([$vars[$name], $type]);
		} elseif (isset($maybe[$name])) {
			$maybe[$name][0] = DeclarationInjector::flatUnion([$maybe[$name][0], $type]);
		} else {
			$maybe[$name] = [$type, $reason];
		}
	}

	/**
	 * @param array<string, string> $vars
	 * @param array<string, array{string, string}> $maybe
	 */
	private static function openUp(array &$vars, array &$maybe): void
	{
		foreach ($vars as $name => $_) {
			$vars[$name] = 'mixed';
		}

		foreach ($maybe as $name => $_) {
			$maybe[$name][0] = 'mixed';
		}
	}

	// The members of a sealed array shape, or of a union of them, by string key: value type and whether the key is
	// optional; null for any other type, an integer key (a positional argument) or an unsealed shape.

	/**
	 * @return list<array<string, array{string, bool}>>|null
	 */
	private static function shapes(string $type): ?array
	{
		$node = PhpDocTypeQualifier::parse($type);
		$members = $node instanceof UnionTypeNode ? $node->types : [$node];
		$shapes = [];
		foreach ($members as $member) {
			if (!$member instanceof ArrayShapeNode || !$member->sealed) {
				return null;
			}

			$shape = [];
			foreach ($member->items as $item) {
				if ($item->keyName instanceof IdentifierTypeNode) {
					$key = $item->keyName->name;
				} elseif ($item->keyName instanceof ConstExprStringNode) {
					$key = $item->keyName->value;
				} else {
					return null;
				}

				// A decimal integer string is an integer key in a PHP array.
				if ((string) (int) $key === $key) {
					return null;
				}

				$shape[$key] = [(string) $item->valueType, $item->optional];
			}

			$shapes[] = $shape;
		}

		return $shapes;
	}

	/**
	 * @return list<string>|null
	 */
	private static function constantStrings(string $type): ?array
	{
		$node = PhpDocTypeQualifier::parse($type);
		$members = $node instanceof UnionTypeNode ? $node->types : [$node];
		$values = [];
		foreach ($members as $member) {
			if (!$member instanceof ConstTypeNode || !$member->constExpr instanceof ConstExprStringNode) {
				return null;
			}

			$values[$member->constExpr->value] = true;
		}

		return array_map('strval', array_keys($values));
	}

	// Block params bind POSITIONALLY at the call site (BlockDispatchEliminator's own direct-call
	// rewrite matches by position), but typeArgs() above only recognizes `name: expr`/`name =>
	// expr` pairs - a bare positional argument is invisible to it. Consumers checking a block's
	// own declared params against what an edge provides must know when this gap could hide a
	// real binding, rather than silently trusting an unrelated same-named ambient value.
	public function hasPositionalArgs(IncludeTarget $site): bool
	{
		foreach ($this->parse($site) as $arg) {
			if (!$arg->isSpread() && !$arg->isDynamicKey() && $arg->getName() === null) {
				return true;
			}
		}

		return false;
	}

	// Every non-spread argument's expression source in call order, a `name:`/`name =>` prefix
	// stripped: block params thread by declaration order, so a name a caller writes never picks
	// the target param.

	/**
	 * @return list<string>
	 */
	public function argSources(IncludeTarget $site): array
	{
		$sources = [];
		foreach ($this->parse($site) as $arg) {
			if (!$arg->isSpread() && !$arg->isDynamicKey()) {
				$sources[] = $arg->getSource();
			}
		}

		return $sources;
	}

	/**
	 * @return list<array{string, string}>
	 */
	public function namedArgSources(IncludeTarget $site): array
	{
		$pairs = [];
		foreach ($this->parse($site) as $arg) {
			if (!$arg->isSpread() && $arg->getName() !== null) {
				$pairs[] = [$arg->getName(), $arg->getSource()];
			}
		}

		return $pairs;
	}

	/**
	 * @return list<TagArgument>
	 */
	private function parse(IncludeTarget $site): array
	{
		return $this->adapterAccessor->get()->parseTagArguments($site->getArgsSource());
	}

	private function classifyExprType(TagArgument $arg, TemplateContext $context): string
	{
		if ($arg->getVariable() !== null) {
			return $context->getVars()[$arg->getVariable()] ?? 'mixed';
		}

		return $arg->getLiteralType() ?? 'mixed';
	}

}
