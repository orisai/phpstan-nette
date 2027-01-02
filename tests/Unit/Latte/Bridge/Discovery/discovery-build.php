<?php declare(strict_types = 1);

// Runs Latte's discovery build of a config in a process of its own and prints, as JSON, the
// files the renderers it linked read: argv[1] the config, argv[2] its tmpDir, argv[3] the path symbols are looked up in besides the config's, argv[4] a fault
// of the build's forked workers ('kill' ends the worker computing argv[5], a class of both steps), with the counts of the
// build's work (bodies entered, files' reader facts extracted and values computed in this process); argv[6] the number of forked workers,
// on a machine with fewer CPU cores too, without it PHPStan's parallel.maximumNumberOfProcesses.

use OriPhpstan\Nette\Component\Tracing\Events\EventAppendIndex;
use OriPhpstan\Nette\Forms\Index\FileFactIndex;
use OriPhpstan\Nette\Forms\Tracing\FactoryFormsAhead;
use OriPhpstan\Nette\Forms\Tracing\OutsideAddsAhead;
use OriPhpstan\Nette\Latte\Bridge\Callers\MethodCallIndex;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRecordSource;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Bridge\Discovery\PreAnalysisIndexBuilder;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\TemplatePropertyStore;
use OriPhpstan\Trace\Support\ForkedRunner;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\PhpstanRuntimeStubs;
use PHPStan\DependencyInjection\ContainerFactory;

require __DIR__ . '/../../../../autoload.php';

[, $config, $tmpDir, $path] = $argv;
$fault = $argv[4] ?? 'none';
$faultUnit = $argv[5] ?? '';
$root = (string) realpath(__DIR__ . '/../../../../..');
$factory = new ContainerFactory($root);
$container = $factory->create(
	$tmpDir,
	[$factory->getConfigDirectory() . '/config.level8.neon', $config],
	[],
	[$root],
	[$path],
	'8',
);

PhpstanRuntimeStubs::ensureLoaded();
$builder = $container->getService('latteDiscoveryPreAnalysisIndexBuilder');
assert($builder instanceof PreAnalysisIndexBuilder);
$runner = $container->getService('orisai.trace.forkedRunner');
assert($runner instanceof ForkedRunner);
if (isset($argv[6])) {
	$workers = new ReflectionProperty(ForkedRunner::class, 'workers');
	$workers->setAccessible(true);
	$workers->setValue($runner, (int) $argv[6]);
}

$runner->notifyWith(static function (string $message): void {
});
if ($fault === 'kill') {
	// The walks have a job per unit, the read-ahead one per batch of files.
	assert(class_exists($faultUnit));
	$faultFile = (new ReflectionClass($faultUnit))->getFileName();
	$runner->injectWorkerFault(static function (string $job) use ($faultUnit, $faultFile): void {
		if ($job === $faultUnit || in_array($faultFile, explode("\0", $job), true)) {
			posix_kill((int) getmypid(), SIGKILL);
		}
	});
}

$builder->build();
$assembler = $container->getService('latteRenderFactsAssembler');
assert($assembler instanceof RenderFactsAssembler);
$bodiesEntered = $assembler->getBodiesEntered();

$extracted = 0;
foreach ([
	'fileFactIndex' => FileFactIndex::class,
	'latteMethodCallIndex' => MethodCallIndex::class,
	'orisai.nette.component.eventAppends' => EventAppendIndex::class,
] as $service => $class) {
	$index = $container->getService($service);
	assert($index instanceof $class);
	$extracted += $index->getExtracted();
}

$questions = $container->getService('orisai.trace.openQuestions');
assert($questions instanceof OpenQuestions);
$computations = $questions->computations();

$store = $container->getService('latteDiscoveryStore');
assert($store instanceof DiscoveryStore);
$source = $container->getService('latteDiscoveryRecordSource');
assert($source instanceof DiscoveryRecordSource);

$read = [];
foreach ($store->linkedClasses() as $renderer) {
	foreach ($source->factsFor($renderer)->getReadSet() as $file) {
		$read[(string) realpath($file)] = true;
	}
}

$judged = $container->getService('latteTemplatePropertyStore');
assert($judged instanceof TemplatePropertyStore);
$answers = new ReflectionProperty(TemplatePropertyStore::class, 'loaded');
$answers->setAccessible(true);
$loaded = $answers->getValue($judged);

// Left to compute by the forms every factory returns, before their questions are settled here.
$factoryForms = $container->getService('orisai.nette.forms.factoryFormsAhead');
assert($factoryForms instanceof FactoryFormsAhead);
$answersBefore = $questions->computations()['forms answer'] ?? 0;
$formQuestions = [count($factoryForms->questions()), count($factoryForms->lateQuestions())];
foreach ([...$factoryForms->questions(), ...$factoryForms->lateQuestions()] as $question) {
	$factoryForms->settle($question);
}

$factoryFormsLeft = ($questions->computations()['forms answer'] ?? 0) - $answersBefore;

$ahead = $container->getService('orisai.nette.forms.outsideAddsAhead');
assert($ahead instanceof OutsideAddsAhead);
$questionsAhead = $ahead->questions();
foreach ($questionsAhead as $question) {
	$ahead->settle($question);
}

echo json_encode([
	'linked' => count($store->linkedClasses()),
	'read' => array_keys($read),
	'forks' => $runner->getForks(),
	'redone' => $runner->getRedone(),
	'failures' => count($runner->getWorkerFailures()),
	'bodiesEntered' => $bodiesEntered,
	'extracted' => $extracted,
	'fileUses' => $computations['file uses'] ?? 0,
	'dicUsages' => $computations['dic usages'] ?? 0,
	'aheadQuestions' => count($questionsAhead),
	'aheadLeft' => ($questions->computations()['forms outside adds'] ?? 0),
	'factoryForms' => $formQuestions,
	'factoryFormsLeft' => $factoryFormsLeft,
	'judged' => is_array($loaded) ? $loaded['answers'] : null,
]);
