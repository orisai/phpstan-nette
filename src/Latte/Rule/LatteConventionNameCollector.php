<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Nette\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use function count;
use function strpbrk;

/**
 * Collects each `setFile()` call with a literal bare name, per receiver class: the `$this->file` a convention locator
 * derives its template path from, written from outside the class.
 *
 * @implements Collector<MethodCall, list<array{class: string, name: string}>>
 */
final class LatteConventionNameCollector implements Collector
{

	private const SET_FILE_METHOD = 'setFile';

	private bool $enabled;

	private bool $discoveryStoreEnabled;

	public function __construct(ConfigurationGuard $guard)
	{
		$this->enabled = $guard->isLatteEnabled();
		$this->discoveryStoreEnabled = $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return MethodCall::class;
	}

	/**
	 * @param MethodCall $node
	 * @return list<array{class: string, name: string}>|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		if (!$this->enabled || !$this->discoveryStoreEnabled) {
			return null;
		}

		if (TemplatePath::is($scope->getFile())) {
			return null;
		}

		if (!$node->name instanceof Identifier || $node->name->toString() !== self::SET_FILE_METHOD) {
			return null;
		}

		$args = $node->getArgs();
		if (count($args) !== 1 || $args[0]->name !== null || $args[0]->unpack) {
			return null;
		}

		$constantStrings = $scope->getType($args[0]->value)->getConstantStrings();
		if (count($constantStrings) !== 1) {
			return null;
		}

		// A path is the literal setFile channel: the locator's file_exists() gate hands it back as the template file.
		$name = $constantStrings[0]->getValue();
		if ($name === '' || strpbrk($name, '/\\') !== false) {
			return null;
		}

		$sites = [];
		foreach ($scope->getType($node->var)->getObjectClassNames() as $className) {
			$sites[] = ['class' => $className, 'name' => $name];
		}

		return $sites === [] ? null : SentText::encode($sites);
	}

}
