<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Rule;

use Nette\Application\IPresenter;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;

/**
 * Collects that the analysed code has a presenter.
 *
 * @implements Collector<InClassNode, true>
 */
final class PresenterCollector implements Collector
{

	public function getNodeType(): string
	{
		return InClassNode::class;
	}

	/**
	 * @param InClassNode $node
	 * @return true|null
	 */
	public function processNode(Node $node, Scope $scope): ?bool
	{
		if (!$node->getClassReflection()->implementsInterface(IPresenter::class)) {
			return null;
		}

		return SentText::encode(true);
	}

}
