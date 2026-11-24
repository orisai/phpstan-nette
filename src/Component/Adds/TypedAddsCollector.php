<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\FileNode;
use function in_array;
use function strncmp;
use function strtolower;

/**
 * @phpstan-type FileAdds array{string, list<Declaration>, list<list<list<string>>>}|array{}
 * @phpstan-import-type Declaration from DeclaredHierarchy
 *
 * @implements Collector<FileNode, FileAdds>
 */
// The facts of the analysed file that may give a reason (ComponentAdds::mayGiveReason()), the declarations with the
// methods a judgement asks about, and the sites of the facts kept; an empty array for a file that has none, so the end
// of the run knows the file was analysed.
final class TypedAddsCollector implements Collector
{

	private TypedAddSites $sites;

	private ComponentAdds $adds;

	private bool $enabled;

	private ?ComponentAdds $local = null;

	public function __construct(TypedAddSites $sites, ComponentAdds $adds, bool $enabled)
	{
		$this->sites = $sites;
		$this->adds = $adds;
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return FileNode::class;
	}

	/**
	 * @param FileNode $node
	 * @return FileAdds|null
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (!$this->enabled) {
			return null;
		}

		$file = $scope->getFile();
		[$adds, $declarations, $sites, $widening] = (new ComponentAddExtractor())->extract($node->getNodes(), true);
		$local = $this->local ??= $this->adds->local();
		$kept = [];
		$keptSites = [];
		$called = [];
		foreach ($adds as $at => $data) {
			$add = ComponentAdd::fromArray($file, $data);
			if (!$local->mayGiveReason($add, isset($widening[$at]))) {
				continue;
			}

			$kept[] = $data;
			$keptSites[] = $sites[$at];
			$callee = $add->getCallee();
			if ($add->getClass() !== null && ($callee[0] ?? '') === 'method' && ($callee[2] ?? '') === 'this') {
				$called[strtolower($add->getClass())][] = strtolower($callee[1]);
			} elseif ($add->getClass() !== null && ($callee[0] ?? '') === 'static') {
				$called[strtolower($add->getClass())][] = strtolower($callee[2]);
			}
		}

		$this->sites->expect($file, $keptSites);
		if ($kept === [] && $declarations === []) {
			return [];
		}

		foreach ($declarations as $index => $declaration) {
			$methods = [];
			foreach ($declaration[4] as $method) {
				if (
					strncmp($method, 'createcomponent', 15) === 0
					|| in_array($method, $called[strtolower($declaration[1])] ?? [], true)
				) {
					$methods[] = $method;
				}
			}

			$declarations[$index][4] = $methods;
		}

		return [$kept === [] ? '' : ComponentAddIndex::encode($kept), $declarations, $keptSites];
	}

}
