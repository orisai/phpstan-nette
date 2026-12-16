<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use OriPhpstan\Nette\Link\Destination\LinkContext;

/**
 * Destinations read by the link model and by the installed nette/application alike: the presenter context links from
 * the Source presenter, the component context from its probe control, the generator context from LinkGenerator.
 */
final class DestinationCases
{

	public const PROBLEM = 'problem';

	/**
	 * @return iterable<string, array{string, LinkContext::*, list<mixed>, string, string}> destination, context,
	 *         arguments, model on nette/application 3.1, model on 3.2 and newer
	 */
	public static function cases(): iterable
	{
		yield 'presenter action' => ['Target:show', LinkContext::PRESENTER, [1], 'action Target:show', 'action Target:show'];
		yield 'absolute presenter' => [':Target:show', LinkContext::PRESENTER, [1], 'action :Target:show', 'action :Target:show'];
		yield 'module presenter' => [':Admin:Dash:', LinkContext::PRESENTER, [], 'action :Admin:Dash:', 'action :Admin:Dash:'];
		yield 'own action' => ['default', LinkContext::PRESENTER, [], 'action <current>:default', 'action <current>:default'];
		yield 'colon only' => [':', LinkContext::PRESENTER, [], 'action <current>:', 'action <current>:'];
		yield 'this' => ['this', LinkContext::PRESENTER, [], 'action <current>:<this>', 'action <current>:<this>'];
		yield 'absolute url' => ['//Target:show', LinkContext::PRESENTER, [1], 'action Target:show', 'action Target:show'];
		yield 'fragment' => ['Target:show#top', LinkContext::PRESENTER, [1], 'action Target:show', 'action Target:show'];
		yield 'query' => ['Target:show?id=1', LinkContext::PRESENTER, [], 'action Target:show ?query', 'action Target:show ?query'];
		yield 'own signal' => ['click!', LinkContext::PRESENTER, [1], 'signal <self>:click', 'signal <self>:click'];
		yield 'subcomponent signal' => ['probe:toggle!', LinkContext::PRESENTER, [1], 'signal probe:toggle', 'signal probe:toggle'];
		yield 'dashed signal' => ['probe-toggle!', LinkContext::PRESENTER, [], 'signal <self>:probe-toggle', 'signal <self>:probe-toggle'];
		yield 'this signal' => ['this!', LinkContext::PRESENTER, [], 'signal <self>:this', 'signal <self>:this'];
		yield 'alias' => ['@home', LinkContext::PRESENTER, [], 'action <current>:@home', 'alias home'];
		yield 'empty' => ['', LinkContext::PRESENTER, [], self::PROBLEM, self::PROBLEM];
		yield 'no presenter after colon' => ['::show', LinkContext::PRESENTER, [], self::PROBLEM, self::PROBLEM];
		yield 'empty signal' => ['probe:!', LinkContext::PRESENTER, [], self::PROBLEM, self::PROBLEM];
		yield 'empty component name' => [':probe:toggle!', LinkContext::PRESENTER, [1], self::PROBLEM, self::PROBLEM];
		yield 'control signal' => ['toggle', LinkContext::COMPONENT, [1], 'signal <self>:toggle', 'signal <self>:toggle'];
		yield 'control signal with mark' => ['toggle!', LinkContext::COMPONENT, [1], 'signal <self>:toggle', 'signal <self>:toggle'];
		yield 'control subcomponent signal' => ['inner:deep', LinkContext::COMPONENT, ['x'], 'signal inner:deep', 'signal inner:deep'];
		yield 'control this' => ['this', LinkContext::COMPONENT, [], 'signal <self>:this', 'signal <self>:this'];
		yield 'control absolute presenter' => [':Target:show', LinkContext::COMPONENT, [1], self::PROBLEM, self::PROBLEM];
		yield 'control empty signal' => ['inner:', LinkContext::COMPONENT, [], self::PROBLEM, self::PROBLEM];
		yield 'generator action' => ['Target:show', LinkContext::GENERATOR, [1], 'action :Target:show', 'action Target:show'];
		yield 'generator absolute' => [':Target:show', LinkContext::GENERATOR, [1], self::PROBLEM, 'action :Target:show'];
		yield 'generator fragment' => ['Target:show#top', LinkContext::GENERATOR, [1], 'action :Target:show', 'action Target:show'];
		yield 'generator absolute url' => ['//Target:show', LinkContext::GENERATOR, [1], self::PROBLEM, 'action Target:show'];
		yield 'generator query' => ['Target:show?id=1', LinkContext::GENERATOR, [], self::PROBLEM, 'action Target:show ?query'];
		yield 'generator alias' => ['@home', LinkContext::GENERATOR, [], self::PROBLEM, 'alias home'];
		yield 'generator no presenter' => ['show', LinkContext::GENERATOR, [], self::PROBLEM, self::PROBLEM];
		yield 'generator this' => ['this', LinkContext::GENERATOR, [], self::PROBLEM, self::PROBLEM];
		yield 'generator signal' => ['click!', LinkContext::GENERATOR, [1], self::PROBLEM, self::PROBLEM];
	}

}
