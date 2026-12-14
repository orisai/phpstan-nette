<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use OriPhpstan\Nette\Component\Shape\Certainty;

/**
 * A template class with the channel it came from: class-level channels are judged for conflicts, per-site ones
 * (createTemplate, factoryStatic) never, and factoryDefault and templateFloor are fallbacks, no observations.
 */
final class TemplateClassFact
{

	/** A createTemplate() call site outside the override. */
	public const CHANNEL_CREATE_TEMPLATE = 'createTemplate';

	/** The return of the entry class's resolved getTemplateClass() or formatTemplateClass(). */
	public const CHANNEL_CONVENTION = 'convention';

	/** The creation inside the entry class's resolved createTemplate() override. */
	public const CHANNEL_NEW = 'new';

	public const CHANNEL_FACTORY_STATIC = 'factoryStatic';

	/** The template surface reflection resolves, inherited and generic members included, vendor-declared ones not. */
	public const CHANNEL_GENERIC_BINDING = 'genericBinding';

	/** The entry class's own `@property` of the template. */
	public const CHANNEL_PHPDOC = 'phpdoc';

	public const CHANNEL_FACTORY_DEFAULT = 'factoryDefault';

	public const CHANNEL_TEMPLATE_FLOOR = 'templateFloor';

	/** The class name of a convention hook returning no resolvable `::class` constant, an opaque finding. */
	public const DYNAMIC_CLASS_NAME = '*dynamic*';

	private string $className;

	/** @var self::CHANNEL_* */
	private string $channel;

	/** @var Certainty::* */
	private string $certainty;

	/** @var list<int> */
	private array $sites;

	/**
	 * @param self::CHANNEL_* $channel
	 * @param Certainty::* $certainty
	 * @param list<int> $sites
	 */
	public function __construct(string $className, string $channel, string $certainty, array $sites = [])
	{
		$this->className = $className;
		$this->channel = $channel;
		$this->certainty = $certainty;
		$this->sites = $sites;
	}

	/**
	 * @param array{className: string, channel: self::CHANNEL_*, certainty: Certainty::*, sites: list<int>} $data
	 */
	public static function fromArray(array $data): self
	{
		return new self($data['className'], $data['channel'], $data['certainty'], $data['sites']);
	}

	public function getClassName(): string
	{
		return $this->className;
	}

	/**
	 * @return self::CHANNEL_*
	 */
	public function getChannel(): string
	{
		return $this->channel;
	}

	/**
	 * @return Certainty::*
	 */
	public function getCertainty(): string
	{
		return $this->certainty;
	}

	/**
	 * @return list<int>
	 */
	public function getSites(): array
	{
		return $this->sites;
	}

	/**
	 * @return array{className: string, channel: self::CHANNEL_*, certainty: Certainty::*, sites: list<int>}
	 */
	public function toArray(): array
	{
		return [
			'className' => $this->className,
			'channel' => $this->channel,
			'certainty' => $this->certainty,
			'sites' => $this->sites,
		];
	}

}
