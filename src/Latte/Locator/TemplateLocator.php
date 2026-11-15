<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Locator;

// An application's own knowledge of where a call renders its template - a mail manager's createMessage('name', $data),
// a PDF builder's render('contract') - shared as code instead of a path formula in configuration. Registered as a
// service tagged orisai.nette.latte.templateLocator. An implementation must be pure: the same call and the same files
// it declares as inputs give the same answer, in the coordinator, every worker, a cold and a warm run.
interface TemplateLocator
{

	/**
	 * The methods whose calls it locates templates of, as `Class::method` - a call of the method declared by that class
	 * or a subclass.
	 *
	 * @return list<string>
	 */
	public function getCalls(): array;

	// Null when it cannot tell which templates the call renders (a name it cannot read): the call is reported as one
	// whose template is not known.
	public function locate(LocatorCall $call): ?LocatedTemplates;

}
