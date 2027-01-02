<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use Latte\Token;
use function array_key_last;
use function array_pop;
use function array_splice;
use function count;
use function strpos;
use function strtolower;

/**
 * The block or define a tag is in, opened by a tag or by an n:attribute of an element.
 */
final class EnclosingBlocks
{

	/** @var list<array{element: string|null, depth: int, blocks: list<string|null>}> */
	private array $open = [];

	/**
	 * Call for every token of an HTML element or its attribute.
	 */
	public function html(Token $token, int $depth): void
	{
		$last = array_key_last($this->open);
		$element = $last === null ? null : $this->open[$last]['element'];
		if ($token->type === Token::HTML_TAG_BEGIN && $token->name !== null) {
			$name = strtolower($token->name);
			if (!$token->closing) {
				$this->open[] = ['element' => $name, 'depth' => $depth, 'blocks' => []];
			} else {
				$this->closeElement($name);
			}
		} elseif ($token->type === Token::HTML_ATTRIBUTE_BEGIN && isset(MacroPairing::BLOCK_ATTRIBUTES[$token->name])) {
			$this->open[(int) $last]['blocks'][] = self::name($token->value);
		} elseif (
			$token->type === Token::HTML_TAG_END
			&& $element !== null
			&& (isset(FormSiteScanner::VOID_ELEMENTS[$element]) || strpos($token->text, '/>') !== false)
		) {
			$this->closeElement($element);
		}
	}

	/**
	 * Call for every tag opening a block or a define.
	 *
	 * @param string $name empty for an anonymous one, which Latte looks past
	 * @param int $depth the nesting of its body
	 */
	public function enter(string $name, int $depth): void
	{
		if ($name !== '') {
			$this->open[] = ['element' => null, 'depth' => $depth, 'blocks' => [self::name($name)]];
		}
	}

	/**
	 * Call after every closing tag.
	 *
	 * @param int $depth the nesting the tag leaves
	 */
	public function leave(int $depth): void
	{
		while ($this->open !== [] && $this->open[array_key_last($this->open)]['depth'] > $depth) {
			array_pop($this->open);
		}
	}

	/**
	 * @return string|null the name of the innermost one, null for one known only at runtime
	 */
	public function current(): ?string
	{
		for ($i = count($this->open) - 1; $i >= 0; $i--) {
			$blocks = $this->open[$i]['blocks'];
			if ($blocks !== []) {
				return $blocks[count($blocks) - 1];
			}
		}

		return null;
	}

	private function closeElement(string $name): void
	{
		for ($i = count($this->open) - 1; $i >= 0 && $this->open[$i]['element'] !== null; $i--) {
			if ($this->open[$i]['element'] === $name) {
				array_splice($this->open, $i);

				return;
			}
		}
	}

	private static function name(string $name): ?string
	{
		$name = DeclarationScanner::blockName($name);

		return $name === '' || DeclarationScanner::isDynamicName($name) ? null : $name;
	}

}
