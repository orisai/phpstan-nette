<?php declare(strict_types = 1);

// phpcs:ignoreFile

return array (
  'dump Unit/Forms/Component/Fixtures/DumpType/CtUntypedAddHelperResolvesFromBody.php:86' => 
  array (
    0 => 'narrower: the trace reads the body of an untyped add helper',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{q: string, chained: string, arms: mixed, opaque: mixed, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{q: string, chained: string, arms: string, opaque: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/DisabledOpaqueControl.php:23' => 
  array (
    0 => 'narrower: the trace reads the add the indexed shape opens for',
    1 => '- Dumped type: array{a: string, ...<string, mixed>} ; + Dumped type: array{a: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MAbstractHookBaseStaysOpen.php:25' => 
  array (
    0 => 'narrower: an abstract class holds what its concrete subclasses hold, its own builder open where it calls an abstract hook',
    1 => '- Dumped type: array{baseField: string, ...<string, mixed>} ; + Dumped type: array{baseField: string, childField?: string, ...<string, mixed>}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MAbstractOwnerReadThroughConcrete.php:25' => 
  array (
    0 => 'narrower: an abstract class holds what one of its concrete subclasses holds',
    1 => '- Dumped type: array<string, mixed> ; + Dumped type: array{widget_type: int|string|null, widget_view_type_id?: int|string|null, slide?: string, ...<string, mixed>}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MAliasedFormStaysOpen.php:24' => 
  array (
    0 => 'narrower: an alias of the form',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{a: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{a: string, b: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MBareOwnerReceivers.php:105' => 
  array (
    0 => 'narrower: an abstract class holds what one of its concrete subclasses holds',
    1 => '- Dumped type: array{title: string, ...<string, mixed>} ; + Dumped type: array{title: string, note?: string, ico?: int|string|null, ...<string, mixed>}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MByRefClosureEscapesStaysOpen.php:32' => 
  array (
    0 => 'narrower: a closure capturing the form by reference',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{direct: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{direct: string, viaEscape: string|null}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MCallbackDeferredStoredStaysUnknown.php:52' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; + Dumped type: TextInput',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:101' => 
  array (
    0 => 'possibly there by the trace: a callback a public method may run before the read (G-1, 2026-11-27)',
    1 => '- Dumped type: array{base: string} ; + Dumped type: array{base: string, viaLater?: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:102' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => '- Dumped type: array{base: string, ...<string, mixed>} ; + Dumped type: array{base: string, viaUnknown?: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MChainedAssignAliasStaysOpen.php:23' => 
  array (
    0 => 'narrower: an alias of the form',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{viaForm: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{viaForm: string, viaAlias: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:153' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{fromHelper: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:171' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{fromOffset: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:189' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:263' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{csrf: string|null}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:278' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{fromSink: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:293' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{fromSink: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MCyclicVendorChain.php:34' => 
  array (
    0 => 'narrower: a shape of the values where there was none',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash ; + Dumped type: Nette\\Utils\\ArrayHash{...<mixed>}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MDestructureAliasStaysOpen.php:25' => 
  array (
    0 => 'narrower: an array literal destructured where it is written keeps its items (ArrayLocals)',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{viaForm: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{viaForm: string, viaAlias: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:137' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; + Dumped type: TextInput',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:139' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; + Dumped type: TextInput',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:140' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{base: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{base: string, viaCapture: string|null}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:141' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; + Dumped type: TextInput',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:144' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; + Dumped type: TextInput',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:145' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{base: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{base: string, viaButton: string|null}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MFactoryAddComponentFoldResolves.php:40' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; + Dumped type: TextInput',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MFactoryAddComponentFoldResolves.php:41' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; + Dumped type: TextInput',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MGenericFactoryLazyReadOpens.php:24' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '- Dumped type: array{a: string, ...<string, mixed>} ; + Dumped type: array{a: string, b: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MLocalNameSets.php:53' => 
  array (
    0 => 'narrower: names held in locals - a concatenated class constant, a local written on some paths, an iterated array literal - which the indexed shape opens for',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{single: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{single: string, meta_joined: string, first: string|null, second: string|null, looped: string, twice: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MOffsetWrittenFactoryContainer.php:50' => 
  array (
    0 => 'narrower: a container a factory creates, written by offset',
    1 => '- Dumped type: ~Unit\\Forms\\Component\\Fixtures\\DumpType\\MOffsetWrittenFactoryContainerPhone{number: string, …+unknown(container_reference)} ; + Dumped type: ~Unit\\Forms\\Component\\Fixtures\\DumpType\\MOffsetWrittenFactoryContainerPhone{number: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MOffsetWrittenFactoryContainer.php:53' => 
  array (
    0 => 'narrower: a container a factory creates, written by offset',
    1 => '- Dumped type: array{own: string, phone: array{number: string, ...<string, mixed>}, card: array{number: string}} ; + Dumped type: array{own: string, phone: array{number: string}, card: array{number: string}}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MParentRebindOffsetReadStaysOpen.php:31' => 
  array (
    0 => 'narrower: a rebind of the parent\'s form',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{fromChild: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{fromParent: string, fromChild: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:68' => 
  array (
    0 => 'narrower: a child a callback adds, possibly present',
    1 => '- Dumped type: array{box: array{}, ...<string, mixed>} ; + Dumped type: array{box: array{late?: string}, ...<string, mixed>}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MReferencedFormStaysOpen.php:24' => 
  array (
    0 => 'narrower: a reference to the form',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{r1: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{r1: string, r2: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MRowFactoryOwnerMethods.php:62' => 
  array (
    0 => 'narrower: a row factory the trace runs with its owner (a callable array, Closure::fromCallable(), a first-class callable, an invokable)',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{box: Nette\\Utils\\ArrayHash{items: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, text_cz: string, text_en: string}>}, byArray: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, byFromCallable: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, byInvokable: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{box: Nette\\Utils\\ArrayHash{items: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, text_cz: string, text_en: string}>}, byArray: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{x: string}>, byFromCallable: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{x: string}>, byInvokable: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{invoked: string}>}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MScriptFormAtRead.php:13' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '- Dumped type: ~Doubles\\Forms\\Form\\FormContainer{first: string, second: string} ; + Dumped type: ~Doubles\\Forms\\Form\\FormContainer{first: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MTwoFactoryRebindsStayOpen.php:158' => 
  array (
    0 => 'narrower: a rebind the trace follows',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{local: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{local: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:102' => 
  array (
    0 => 'narrower: the trace follows the callee',
    1 => '- Dumped type: array{known: string, ...<string, mixed>} ; + Dumped type: array{known: string, fromTweaker: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:104' => 
  array (
    0 => 'opened where the two answers contradict: the callee removes the child the indexed shape keeps',
    1 => '- Dumped type: array{known: string, ...<string, mixed>} ; + Dumped type: array{known?: string, ...<string, mixed>}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:105' => 
  array (
    0 => 'opened where the two answers contradict: the callee unsets the child the indexed shape keeps',
    1 => '- Dumped type: array{known: string, ...<string, mixed>} ; + Dumped type: array{known?: string, ...<string, mixed>}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/MultiplierUntaggedLookalikeNotReplicator.php:30' => 
  array (
    0 => 'narrower: a container class the catalog does not tag is a container whose children the trace reads',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{rep: mixed, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{rep: Nette\\Utils\\ArrayHash{}}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/OpenCrateUnsealedOffset.php:24' => 
  array (
    0 => 'narrower: the trace reads the add the indexed shape opens for',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{known: string, opaque: mixed, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{known: string, opaque: mixed}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/ScopeFreeConcreteLabelsResolve.php:79' => 
  array (
    0 => 'narrower: the class of a replicator\'s own children',
    1 => '- Dumped type: ~Doubles\\Forms\\Form\\ApplicationForm{filter: ~Doubles\\Forms\\Form\\FormContainer{note: string}, rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+own{…+unknown(container_reference)}} ; + Dumped type: ~Doubles\\Forms\\Form\\ApplicationForm{filter: ~Doubles\\Forms\\Form\\FormContainer{note: string}, rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/TwoFormsOneFactory.php:32' => 
  array (
    0 => 'narrower: the handler is given the form it is appended to',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; + Dumped type: TextInput',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpType/UFirstClassCallableAddOpensShape.php:23' => 
  array (
    0 => 'narrower: the trace follows a first-class callable add',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{plain: string, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{plain: string}',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpTypePhp84/EventStoredFirstClassCallable.php:34' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; + Dumped type: TextInput',
  ),
  'dump Unit/Forms/Component/Fixtures/DumpTypePhp84/MRowFactoryFirstClassCallable.php:28' => 
  array (
    0 => 'narrower: a row factory the trace runs with its owner (a callable array, Closure::fromCallable(), a first-class callable, an invokable)',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{rows: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{rows: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{x: string}>}',
  ),
  'dump Unit/Forms/Inference/Fixtures/DynamicForm.php:91' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '- Dumped type: Nette\\Utils\\ArrayHash{title: bool|float|int|string|Stringable|null, extra: Nette\\Utils\\ArrayHash{...<mixed>}, lines: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, ...<mixed>} ; + Dumped type: Nette\\Utils\\ArrayHash{title: string|null, extra: Nette\\Utils\\ArrayHash{...<mixed>}, lines: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, ...<mixed>}',
  ),
  'dump Unit/Forms/Inference/Fixtures/DynamicForm.php:92' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '- Dumped type: array{title?: bool|float|int|string|Stringable, extra: array<string, mixed>, lines: array<int, array<string, mixed>>, ...<string, mixed>} ; + Dumped type: array{title?: string, extra: array<string, mixed>, lines: array<int, array<string, mixed>>, ...<string, mixed>}',
  ),
  'dump Unit/Forms/Inference/Fixtures/Integration.php:575' => 
  array (
    0 => 'narrower: a local a first-party method returns, which the old engine\'s in-file walk does not track, is the trace\'s form at the read',
    1 => '- Dumped type: ~Doubles\\Forms\\Form\\ApplicationForm ; + Dumped type: ~Doubles\\Forms\\Form\\ApplicationForm{filter: ~Doubles\\Forms\\Form\\FormContainer{id: string|null, only_certified: 1|2|null, education_level: int|string|null, sex: 1|2|null, business_license: 1|2|null, employment_type: int|string|null, exclude_groups: list<int|string>, last_login: 183|365|null, recording: 0|1|null, age: ~Doubles\\Forms\\Form\\FormContainer{from: string+validated(string), to: string}, mark: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, fixed_internet: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, mobile_phone: ~Doubles\\Forms\\Form\\FormContainer{use_smartphone: 0|1|null, brand_id: int|string|null}, driver_licence: ~Doubles\\Forms\\Form\\FormContainer{use_driverLicence: 0|1|null, id: string|null, driverLicence: list<int|string>}, car: ~Doubles\\Forms\\Form\\FormContainer{from: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, to: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, motorbike: ~Doubles\\Forms\\Form\\FormContainer{from: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, to: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, building_insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, bank: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, electricity: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, gas: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, sazka?: ~Doubles\\Forms\\Form\\FormContainer{available: 0|1|2|3|4|null, used: 0|1|2|3|4|null}, tobacco: ~Doubles\\Forms\\Form\\FormContainer{products_classic: 0|1|null, products_electronic: 0|1|null, products_electronic_type: list<int|string>, products_others: 0|1|null}, voice_tariff: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool, type: 0|1|null, business_type: 0|1|null, indefinite: 0|1|null, manage_service: 0|1|null, contract: ~Doubles\\Forms\\Form\\FormContainer{from: int|string|null, to: int|string|null}}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, disable_employers: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, disable_employers_type: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer_type: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, language: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, language: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, client: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, client: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}}',
  ),
  'dump Unit/Forms/Inference/Fixtures/Rule/FormAdds.php:102' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '+ Component shape does not match assertComponent() expectation.',
  ),
  'dump Unit/Forms/Inference/Fixtures/Rule/FormAdds.php:119' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '+ Component shape does not match assertComponent() expectation.',
  ),
  'dump Unit/Forms/Inference/Fixtures/Rule/FormAdds.php:72' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '+ Component shape does not match assertComponent() expectation.',
  ),
  'dump Unit/Forms/Inference/Fixtures/Rule/HolderRebindKeepsAdds.php:37' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '+ Component shape does not match assertComponent() expectation.',
  ),
  'dump Unit/Forms/Inference/Fixtures/Rule/SpecificFormSubclass.php:103' => 
  array (
    0 => 'narrower: the trace reads the build method a constructor calls',
    1 => '- Component shape does not match assertComponent() expectation.',
  ),
  'dump Unit/Forms/Inference/Fixtures/Rule/SpecificFormSubclass.php:110' => 
  array (
    0 => 'narrower: the trace reads the build method a constructor calls',
    1 => '- Component shape does not match assertComponent() expectation.',
  ),
  'dump Unit/Forms/Inference/Fixtures/Rule/SpecificFormSubclass.php:116' => 
  array (
    0 => 'narrower: the trace reads the build method a constructor calls',
    1 => '- Component shape does not match assertComponent() expectation.',
  ),
  'dump Unit/Forms/Inference/Fixtures/Rule/SpecificFormSubclass.php:95' => 
  array (
    0 => 'narrower: the trace reads the build method a constructor calls',
    1 => '- Component shape does not match assertComponent() expectation.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/CtUntypedAddHelperResolvesFromBody.php:84' => 
  array (
    0 => 'correct code no longer reported: the trace reads the body of an untyped add helper',
    1 => '- Form value \'arms\' has an unknown type.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/CtUntypedAddHelperResolvesFromBody.php:85' => 
  array (
    0 => 'correct code no longer reported: the trace reads the body of an untyped add helper',
    1 => '- Form value \'opaque\' has an unknown type.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/DivergentCallsitesStayIComponent.php:35' => 
  array (
    0 => 'proven by the trace: the helper is handed one of two containers by its calls on $this, only one of which holds the name',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; + Dumped type: TextInput ; + Form component \'p\' may not exist.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:104' => 
  array (
    0 => 'possible where the trace does not know: a callback a public method may run before the read is possibly there, the indexed absence no longer certain (G-1, 2026-11-27)',
    1 => '- Dumped type: *ERROR* ; - Form component \'viaLater\' does not exist. ; + Dumped type: TextInput ; + Form component \'viaLater\' may not exist.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/MForeignScopeNamesNothing.php:22' => 
  array (
    0 => 'possible where the trace does not know: a local a first-party method returns holds a form open for names a loop adds, an unguarded literal name possibly missing',
    1 => '+ Form component \'user\' may not exist.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:68' => 
  array (
    0 => 'correct code no longer reported: the trace reads the name a hand-over or an element write outside the builder adds',
    1 => '- Call to an undefined method Nette\\ComponentModel\\IComponent::getValue().',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:69' => 
  array (
    0 => 'correct code no longer reported: the trace reads the name a hand-over or an element write outside the builder adds',
    1 => '- Call to an undefined method Nette\\ComponentModel\\IComponent::getValue().',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:93' => 
  array (
    0 => 'correct code no longer reported: the trace reads the name a hand-over or an element write outside the builder adds',
    1 => '- Call to an undefined method Nette\\ComponentModel\\IComponent::getValue().',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/MRowFactoryOwnerMethods.php:54' => 
  array (
    0 => 'correct code no longer reported: a row read by an index is the container the row factory the trace runs with its owner fills',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; - Offset int does not exist on ~Doubles\\Forms\\Form\\CustomReplicatorContainer. ; + Dumped type: ~Doubles\\Forms\\Form\\FormContainer{x: string}',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/MRowFactoryOwnerMethods.php:55' => 
  array (
    0 => 'correct code no longer reported: a row read by an index is the container the row factory the trace runs with its owner fills',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; - Offset int does not exist on ~Doubles\\Forms\\Form\\CustomReplicatorContainer. ; + Dumped type: ~Doubles\\Forms\\Form\\FormContainer{x: string}',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/MRowFactoryOwnerMethods.php:56' => 
  array (
    0 => 'correct code no longer reported: a row read by an index is the container the row factory the trace runs with its owner fills',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; - Offset int does not exist on ~Doubles\\Forms\\Form\\CustomReplicatorContainer. ; + Dumped type: ~Doubles\\Forms\\Form\\FormContainer{invoked: string}',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/MultiplierFactoryWithoutParameterRowEmpty.php:26' => 
  array (
    0 => 'correct code no longer reported: a row read by an index is the container the row factory the trace runs with its owner fills',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; - Offset int does not exist on ~Unit\\Forms\\Component\\Fixtures\\DumpType\\Support\\Multiplier. ; + Dumped type: ~Doubles\\Forms\\Form\\FormContainer{}',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/MultiplierUntaggedLookalikeNotReplicator.php:25' => 
  array (
    0 => 'correct code no longer reported: a container class the catalog does not tag is a container whose children the trace reads',
    1 => '- Form value \'rep\' has an unknown type.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/OpenCratePropertyAccess.php:25' => 
  array (
    0 => 'proven by the trace: the trace reads the add the indexed shape opens for, so the shape is closed',
    1 => '- Dumped type: mixed ; - Form field \'mysteryField\' may be missing from the values: reading it warns and gives null. ; + Dumped type: *ERROR* ; + Form field \'mysteryField\' is missing from the values: reading it warns and gives null.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/OpenCrateUnsealedOffset.php:26' => 
  array (
    0 => 'proven by the trace: the trace reads the add the indexed shape opens for, so the shape is closed',
    1 => '- Form field \'whoKnows\' may be missing from the values: reading it warns and gives null. ; + Form field \'whoKnows\' is missing from the values: reading it warns and gives null.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/ReplicatorNonEnumerableStaysIComponent.php:28' => 
  array (
    0 => 'correct code no longer reported: a row read by an index is the container the row factory the trace runs with its owner fills',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; - Offset 0 does not exist on ~Doubles\\Forms\\Form\\CustomReplicatorContainer. ; + Dumped type: ~Doubles\\Forms\\Form\\FormContainer{x: string}',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/ReplicatorSetFactoryReplacesRowFactory.php:45' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; - Offset 0 does not exist on ~Doubles\\Forms\\Form\\CustomReplicatorContainer. ; + Dumped type: ~Doubles\\Forms\\Form\\FormContainer{first?: string, second?: string, …+unknown(container_reference)}',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/ReplicatorUntypedParamStaysIComponent.php:24' => 
  array (
    0 => 'correct code no longer reported: a row read by a computed index is the container the row factory fills',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; - Offset int does not exist on ~Doubles\\Forms\\Form\\CustomReplicatorContainer. ; + Dumped type: ~Doubles\\Forms\\Form\\FormContainer{x: string}',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/TwoFormsOneFactory.php:31' => 
  array (
    0 => 'proven by the trace: the handler is given the form it is appended to, not the one the factory returns',
    1 => '+ Form component \'mainField\' does not exist.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpType/UndeclaredFactoryReturnStaysIComponent.php:35' => 
  array (
    0 => 'proven by the trace: a generated factory creates its declared class, built by its constructor',
    1 => '- Dumped type: Nette\\ComponentModel\\IComponent ; - Form component \'form\' may not exist. ; + Dumped type: *ERROR* ; + Form component \'form\' does not exist.',
  ),
  'finding Unit/Forms/Component/Fixtures/DumpTypePhp84/FirstClassCallableImmediateInvoke.php:28' => 
  array (
    0 => 'correct code no longer reported: the trace follows an immediately invoked first-class callable',
    1 => '- Form component \'firstClass\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/DynamicForm.php:187' => 
  array (
    0 => 'proven by the trace: a helper handed the open dynamic form by a call on $this reads a name it may not hold',
    1 => '+ Form component \'code\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/DynamicForm.php:188' => 
  array (
    0 => 'proven by the trace: a helper handed the open dynamic form by a call on $this reads a name it may not hold',
    1 => '+ Form component \'code\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/DynamicForm.php:309' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '+ setDefaults() writes key \'titel\', which names no control of the form.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Integration.php:234' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local (W1, W4) follows what the in-file walk opens for (W1)',
    1 => '- Cannot access offset \'year\' on Nette\\ComponentModel\\IComponent. ; - Cannot access offset \'year\' on Nette\\ComponentModel\\IComponent.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Integration.php:240' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local (W1, W4) follows what the in-file walk opens for (W1)',
    1 => '- Cannot access offset \'year\' on Nette\\ComponentModel\\IComponent.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Integration.php:265' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local (W1, W4) follows what the in-file walk opens for (W1)',
    1 => '- Cannot access offset \'year\' on Nette\\ComponentModel\\IComponent. ; - Cannot access offset \'year\' on Nette\\ComponentModel\\IComponent.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Integration.php:271' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local (W1, W4) follows what the in-file walk opens for (W1)',
    1 => '- Cannot access offset \'year\' on Nette\\ComponentModel\\IComponent.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Integration.php:564' => 
  array (
    0 => 'proven by the trace: a local a first-party method returns is typed by the trace, the values read without a submitter holding only the controls the submitting button may scope (the fixture\'s assertType() is the old engine\'s untyped expectation)',
    1 => '- Expected type string, actual: mixed ; + Expected type string, actual: string|null ; + Form field \'from\' may be missing from the values: reading it warns and gives null.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Integration.php:565' => 
  array (
    0 => 'proven by the trace: a local a first-party method returns is typed by the trace, the values read without a submitter holding only the controls the submitting button may scope (the fixture\'s assertType() is the old engine\'s untyped expectation)',
    1 => '- Expected type int|string|null, actual: mixed ; + Expected type int|string|null, actual: 1|2|null ; + Form field \'only_certified\' may be missing from the values: reading it warns and gives null.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Integration.php:566' => 
  array (
    0 => 'proven by the trace: a local a first-party method returns is typed by the trace, the values read without a submitter holding only the controls the submitting button may scope (the fixture\'s assertType() is the old engine\'s untyped expectation)',
    1 => '- Expected type array<int, Nette\\Utils\\ArrayHash{id: string|null, operator: int|string|null, opposite: bool, type: int|string|null, business_type: int|string|null, indefinite: int|string|null, manage_service: int|string|null, ...<mixed>}>, actual: mixed ; + Expected type array<int, Nette\\Utils\\ArrayHash{id: string|null, operator: int|string|null, opposite: bool, type: int|string|null, business_type: int|string|null, indefinite: int|string|null, manage_service: int|string|null, ...<mixed>}>, actual: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, operator: int|string|null, opposite: bool, type: 0|1|null, business_type: 0|1|null, indefinite: 0|1|null, manage_service: 0|1|null, contract: Nette\\Utils\\ArrayHash{from: int|string|null, to: int|string|null}}>',
  ),
  'finding Unit/Forms/Inference/Fixtures/InvalidCode.php:41' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '- Form field \'earlyOnly\' may be missing from the values: reading it warns and gives null. ; + Form field \'earlyOnly\' is missing from the values: reading it warns and gives null.',
  ),
  'finding Unit/Forms/Inference/Fixtures/InvalidCode.php:42' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local follows what the in-file walk opens for (W1)',
    1 => '- Form field \'lateOnly\' may be missing from the values: reading it warns and gives null.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:17' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local follows what the in-file walk opens for (W1)',
    1 => '- Form component \'b\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:27' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local follows what the in-file walk opens for (W1)',
    1 => '- Form component \'b\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:56' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local follows what the in-file walk opens for (W1)',
    1 => '- Form component \'b\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:66' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local follows what the in-file walk opens for (W1)',
    1 => '- Form component \'b\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/ConstantExistenceCheck.php:142' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '+ Form component \'nope\' in isset() never exists.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:323' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local follows what the in-file walk opens for (W1)',
    1 => '- Cannot access offset \'q\' on Nette\\ComponentModel\\IComponent. ; - Offset 0 does not exist on ~Doubles\\Forms\\Form\\CustomReplicatorContainer.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:360' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '- Form component \'nope\' may not exist. ; + Form component \'nope\' does not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:177' => 
  array (
    0 => 'correct code no longer reported: the handler\'s form built by a trait method has its full shape',
    1 => '- Form component \'traitSave\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:191' => 
  array (
    0 => 'correct code no longer reported: the handler\'s form built by a non-private helper has its full shape',
    1 => '- Form component \'helperSave\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:205' => 
  array (
    0 => 'correct code no longer reported: the handler\'s form built by a static factory has its full shape',
    1 => '- Form component \'staticSave\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:219' => 
  array (
    0 => 'correct code no longer reported: the handler\'s form a generated factory creates has its full shape',
    1 => '- Form component \'childSave\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:232' => 
  array (
    0 => 'possible where the trace does not know: a handler appended to a form handed to another component: open, registered outside a factory',
    1 => '+ Form component \'nope\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamDefaults.php:29' => 
  array (
    0 => 'proven by the trace: a public method given the form its class\'s calls hand it writes an int into a text control',
    1 => '+ Form field \'house_number\' (TextInput) reads int back as written, which its read type does not allow.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:113' => 
  array (
    0 => 'proven by the trace: a private method handed the form by a call on $this reads a name it may have unset',
    1 => '+ Form component \'gone\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:121' => 
  array (
    0 => 'proven by the trace: a private method handed the form by a call on $this reads a name the method it calls adds on some paths only',
    1 => '+ Form component \'early\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:148' => 
  array (
    0 => 'proven by the trace: a public method given the form its class\'s calls hand it, open for other classes\' calls, reads a name it does not hold',
    1 => '+ Form component \'unknown\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:49' => 
  array (
    0 => 'proven by the trace: a protected method given the form its class\'s calls hand it, open for other classes\' calls, reads a name it does not hold',
    1 => '+ Form component \'unknown\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:82' => 
  array (
    0 => 'proven by the trace: a private method handed the open form by a call on $this reads a name before it adds it',
    1 => '+ Form component \'late\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:92' => 
  array (
    0 => 'proven by the trace: a private method handed the form by a call on $this reads a name it adds on some paths only',
    1 => '+ Form component \'half\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamTwoForms.php:42' => 
  array (
    0 => 'correct code no longer reported: a private method is handed the forms its calls on $this hand it',
    1 => '- Call to an undefined method Nette\\ComponentModel\\IComponent::getValue().',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamTwoForms.php:44' => 
  array (
    0 => 'proven by the trace: a private method handed two forms by its calls on $this reads a name only one of them holds',
    1 => '- Call to an undefined method Nette\\ComponentModel\\IComponent::getValue(). ; + Form component \'first\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamTwoForms.php:52' => 
  array (
    0 => 'proven by the trace: a private method reads a name the calling builder adds once it returned (possible: the answer is the form at the call with what may be added until the builder ends)',
    1 => '- Call to an undefined method Nette\\ComponentModel\\IComponent::getValue(). ; + Form component \'later\' may not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/HelperParamTwoForms.php:53' => 
  array (
    0 => 'proven by the trace: a private method handed two closed forms by its calls on $this reads a name neither holds nor anything adds',
    1 => '+ Form component \'nope\' does not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/OpaqueSlotAccess.php:17' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local follows what the in-file walk opens for (W1)',
    1 => '- Form value \'a\' has an unknown type.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/OpaqueSlotAccess.php:27' => 
  array (
    0 => 'correct code no longer reported: the trace\'s form at the read of a local follows what the in-file walk opens for (W1)',
    1 => '- Form value \'a\' has an unknown type.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/OpenShapeNoFalsePositive.php:19' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '- Form field \'anythingGoes\' may be missing from the values: reading it warns and gives null. ; + Form field \'anythingGoes\' is missing from the values: reading it warns and gives null.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/TracedLocalFormPositions.php:15' => 
  array (
    0 => 'proven by the trace: a read before its add of a local form the body created throws on every path (TP-01, design-rulings.md 2026-11-27)',
    1 => '+ Form component \'late\' does not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/TracedLocalFormPositions.php:48' => 
  array (
    0 => 'correct code no longer reported: a read before its add under ?? finds no component (TP-04)',
    1 => '- Offset \'other\' on ~Doubles\\Forms\\Form\\ApplicationForm on left side of ?? always exists and is not nullable.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/TracedLocalFormPositions.php:59' => 
  array (
    0 => 'proven by the trace: the rebound local holds the second form, which never got the name (TP-05, design-rulings.md 2026-11-27)',
    1 => '+ Form component \'first\' does not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/UnknownAccess.php:51' => 
  array (
    0 => 'proven by the trace: a local a private method returns is the form that method builds, which lacks the name',
    1 => '+ Form component \'whatever\' does not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/UnknownAccess.php:81' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '- Form component \'nope\' may not exist. ; + Form component \'nope\' does not exist.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/UnknownValueReads.php:51' => 
  array (
    0 => 'proven by the trace: a local a private method returns is the form that method builds, which lacks the name',
    1 => '+ Form field \'whatever\' is missing from the values: reading it warns and gives null.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Rule/UnknownValueReads.php:91' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '- Form field \'nope\' may be missing from the values: reading it warns and gives null. ; + Form field \'nope\' is missing from the values: reading it warns and gives null.',
  ),
  'finding Unit/Forms/Inference/Fixtures/Type/CollidingChannelsOffset.php:117' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '- Form value \'bag\' has an unknown type. ; + Expected type ~Doubles\\Forms\\Form\\FormContainer{inner: string}, actual: TextInput|~Doubles\\Forms\\Form\\FormContainer{inner: string}',
  ),
  'finding Unit/Forms/Inference/Fixtures/Type/CollidingChannelsOffset.php:90' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '+ Expected type TextInput|~Doubles\\Forms\\Form\\FormContainer, actual: TextInput|~Doubles\\Forms\\Form\\FormContainer{h: string}',
  ),
  'finding Unit/Forms/Inference/Fixtures/Type/Offset.php:284' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '+ Expected type ~Doubles\\Forms\\Form\\CustomReplicatorContainer, actual: array<int, ~Doubles\\Forms\\Form\\FormContainer{a: string}>',
  ),
  'finding Unit/Forms/Inference/Fixtures/Type/Offset.php:285' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '- Offset 0 does not exist on ~Doubles\\Forms\\Form\\CustomReplicatorContainer. ; + Expected type Nette\\ComponentModel\\IComponent, actual: ~Doubles\\Forms\\Form\\FormContainer{a: string}',
  ),
  'finding Unit/Forms/Inference/Fixtures/Type/UnusableInnerShapeOffset.php:46' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '+ Expected type ~Doubles\\Forms\\Form\\CustomReplicatorContainer, actual: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>',
  ),
  'finding Unit/Forms/Inference/Fixtures/Type/UnusableInnerShapeOffset.php:47' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '- Offset 0 does not exist on ~Doubles\\Forms\\Form\\CustomReplicatorContainer. ; + Expected type Nette\\ComponentModel\\IComponent, actual: ~Doubles\\Forms\\Form\\FormContainer{x: string}',
  ),
  'finding Unit/Forms/Inference/Fixtures/Type/UnusableInnerShapeOffset.php:60' => 
  array (
    0 => 'proven by the trace: the trace\'s form at the read of a local (W1)',
    1 => '+ Expected type ~Doubles\\Forms\\Form\\FormContainer, actual: ~Doubles\\Forms\\Form\\FormContainer{h: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/CtUntypedAddHelperResolvesFromBody.php:86:getvalues:2875-2900' => 
  array (
    0 => 'narrower: the trace reads the body of an untyped add helper',
    1 => 'Nette\\Utils\\ArrayHash{q: string, chained: string, arms: mixed, opaque: mixed, ...<mixed>} -> Nette\\Utils\\ArrayHash{q: string, chained: string, arms: string, opaque: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/DisabledOpaqueControl.php:23:getvalues:536-565' => 
  array (
    0 => 'narrower: the trace reads the add the indexed shape opens for',
    1 => 'array{a: string, ...<string, mixed>} -> array{a: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/DivergentCallsitesStayIComponent.php:35:offset:699-705' => 
  array (
    0 => 'narrower: the helper is handed what its calls on $this hand it',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MAbstractHookBaseStaysOpen.php:25:getvalues:596-628' => 
  array (
    0 => 'narrower: an abstract class holds what its concrete subclasses hold, its own builder open where it calls an abstract hook',
    1 => 'array{baseField: string, ...<string, mixed>} -> array{baseField: string, childField?: string, ...<string, mixed>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MAbstractOwnerReadThroughConcrete.php:25:getvalues:554-586' => 
  array (
    0 => 'narrower: an abstract class holds what one of its concrete subclasses holds',
    1 => 'array<string, mixed> -> array{widget_type: int|string|null, widget_view_type_id?: int|string|null, slide?: string, ...<string, mixed>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MAliasedFormStaysOpen.php:24:getvalues:513-538' => 
  array (
    0 => 'narrower: an alias of the form',
    1 => 'Nette\\Utils\\ArrayHash{a: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{a: string, b: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MBareOwnerReceivers.php:105:getvalues:2437-2470' => 
  array (
    0 => 'narrower: an abstract class holds what one of its concrete subclasses holds',
    1 => 'array{title: string, ...<string, mixed>} -> array{title: string, note?: string, ico?: int|string|null, ...<string, mixed>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MByRefClosureEscapesStaysOpen.php:32:getvalues:664-689' => 
  array (
    0 => 'narrower: a closure capturing the form by reference',
    1 => 'Nette\\Utils\\ArrayHash{direct: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{direct: string, viaEscape: string|null}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MCallbackDeferredStoredStaysUnknown.php:52:offset:2166-2190' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:101:getvalues:3057-3087' => 
  array (
    0 => 'possibly there by the trace: a callback a public method may run before the read (G-1, 2026-11-27)',
    1 => 'array{base: string} -> array{base: string, viaLater?: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:102:getvalues:3147-3179' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => 'array{base: string, ...<string, mixed>} -> array{base: string, viaUnknown?: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:104:offset:3326-3351' => 
  array (
    0 => 'possibly there by the trace: a callback a public method may run before the read (G-1, 2026-11-27)',
    1 => '*ERROR* -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MChainedAssignAliasStaysOpen.php:23:getvalues:524-549' => 
  array (
    0 => 'narrower: an alias of the form',
    1 => 'Nette\\Utils\\ArrayHash{viaForm: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{viaForm: string, viaAlias: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MChainedAssignReadOnlyStaysClosed.php:16:getvalues:431-449' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Utils\\ArrayHash{...<mixed>} -> Nette\\Utils\\ArrayHash{a: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:153:getvalues:3892-3909' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => 'Nette\\Utils\\ArrayHash{...<mixed>} -> Nette\\Utils\\ArrayHash{fromHelper: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:171:getvalues:4341-4358' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => 'Nette\\Utils\\ArrayHash{...<mixed>} -> Nette\\Utils\\ArrayHash{fromOffset: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:189:getvalues:4802-4819' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => 'Nette\\Utils\\ArrayHash{...<mixed>} -> Nette\\Utils\\ArrayHash{}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:263:getvalues:6371-6396' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => 'Nette\\Utils\\ArrayHash{...<mixed>} -> Nette\\Utils\\ArrayHash{csrf: string|null}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:278:getvalues:6704-6729' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => 'Nette\\Utils\\ArrayHash{...<mixed>} -> Nette\\Utils\\ArrayHash{fromSink: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:293:getvalues:7046-7071' => 
  array (
    0 => 'narrower: a form class whose constructor the trace reads',
    1 => 'Nette\\Utils\\ArrayHash{...<mixed>} -> Nette\\Utils\\ArrayHash{fromSink: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MCyclicVendorChain.php:34:getvalues:638-663' => 
  array (
    0 => 'narrower: a shape of the values where there was none',
    1 => 'Nette\\Utils\\ArrayHash -> Nette\\Utils\\ArrayHash{...<mixed>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MDestructureAliasStaysOpen.php:25:getvalues:536-561' => 
  array (
    0 => 'narrower: an array literal destructured where it is written keeps its items (ArrayLocals)',
    1 => 'Nette\\Utils\\ArrayHash{viaForm: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{viaForm: string, viaAlias: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:137:offset:3788-3820' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:139:offset:3952-3982' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:140:getvalues:4034-4063' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => 'Nette\\Utils\\ArrayHash{base: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{base: string, viaCapture: string|null}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:141:offset:4145-4180' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:144:offset:4405-4435' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:145:getvalues:4487-4517' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => 'Nette\\Utils\\ArrayHash{base: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{base: string, viaButton: string|null}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MFactoryAddComponentFoldResolves.php:40:offset:1043-1056' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MFactoryAddComponentFoldResolves.php:41:offset:1108-1120' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MGenericFactoryLazyReadOpens.php:24:getvalues:819-846' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'array{a: string, ...<string, mixed>} -> array{a: string, b: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MLocalNameSets.php:53:getvalues:1189-1214' => 
  array (
    0 => 'narrower: names held in locals - a concatenated class constant, a local written on some paths, an iterated array literal - which the indexed shape opens for',
    1 => 'Nette\\Utils\\ArrayHash{single: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{single: string, meta_joined: string, first: string|null, second: string|null, looped: string, twice: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MOffsetWrittenFactoryContainer.php:41:offset:910-923' => 
  array (
    0 => 'narrower: a local a first-party method returns, which the old engine\'s in-file walk does not track, is the trace\'s form at the read',
    1 => '~Unit\\Forms\\Component\\Fixtures\\DumpType\\MOffsetWrittenFactoryContainerPhone{number: string, …+unknown(container_reference)} -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\MOffsetWrittenFactoryContainerPhone{number: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MOffsetWrittenFactoryContainer.php:50:offset:1111-1124' => 
  array (
    0 => 'narrower: a container a factory creates, written by offset',
    1 => '~Unit\\Forms\\Component\\Fixtures\\DumpType\\MOffsetWrittenFactoryContainerPhone{number: string, …+unknown(container_reference)} -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\MOffsetWrittenFactoryContainerPhone{number: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MOffsetWrittenFactoryContainer.php:51:offset:1259-1272' => 
  array (
    0 => 'narrower: a container a factory creates, written by offset',
    1 => '~Unit\\Forms\\Component\\Fixtures\\DumpType\\MOffsetWrittenFactoryContainerPhone{number: string, …+unknown(container_reference)} -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\MOffsetWrittenFactoryContainerPhone{number: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MOffsetWrittenFactoryContainer.php:53:getvalues:1481-1505' => 
  array (
    0 => 'narrower: a container a factory creates, written by offset',
    1 => 'array{own: string, phone: array{number: string, ...<string, mixed>}, card: array{number: string}} -> array{own: string, phone: array{number: string}, card: array{number: string}}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:62:offset:1226-1249' => 
  array (
    0 => 'narrower: the trace reads the name a hand-over or an element write outside the builder adds',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:68:offset:1419-1441' => 
  array (
    0 => 'narrower: the trace reads the name a hand-over or an element write outside the builder adds',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:69:offset:1458-1481' => 
  array (
    0 => 'narrower: the trace reads the name a hand-over or an element write outside the builder adds',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:93:offset:2018-2051' => 
  array (
    0 => 'narrower: the trace reads the name a hand-over or an element write outside the builder adds',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MParentRebindOffsetReadStaysOpen.php:31:getvalues:1126-1151' => 
  array (
    0 => 'narrower: a rebind of the parent\'s form',
    1 => 'Nette\\Utils\\ArrayHash{fromChild: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{fromParent: string, fromChild: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:68:getvalues:2145-2172' => 
  array (
    0 => 'narrower: a child a callback adds, possibly present',
    1 => 'array{box: array{}, ...<string, mixed>} -> array{box: array{late?: string}, ...<string, mixed>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MReferencedFormStaysOpen.php:24:getvalues:515-540' => 
  array (
    0 => 'narrower: a reference to the form',
    1 => 'Nette\\Utils\\ArrayHash{r1: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{r1: string, r2: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MRowFactoryOwnerMethods.php:54:offset:1543-1566' => 
  array (
    0 => 'narrower: a row factory the trace runs with its owner (a callable array, Closure::fromCallable(), a first-class callable, an invokable)',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MRowFactoryOwnerMethods.php:55:offset:1658-1688' => 
  array (
    0 => 'narrower: a row factory the trace runs with its owner (a callable array, Closure::fromCallable(), a first-class callable, an invokable)',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MRowFactoryOwnerMethods.php:56:offset:1780-1807' => 
  array (
    0 => 'narrower: a row factory the trace runs with its owner (a callable array, Closure::fromCallable(), a first-class callable, an invokable)',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{invoked: string}>',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MRowFactoryOwnerMethods.php:57:offset:1905-1924' => 
  array (
    0 => 'narrower: a row factory the trace runs with its owner (a callable array, Closure::fromCallable(), a first-class callable, an invokable)',
    1 => '~Doubles\\Forms\\Form\\FormContainer{items: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, text_cz: string, text_en: string}>+own{…+unknown(container_reference)}} -> ~Doubles\\Forms\\Form\\FormContainer{items: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, text_cz: string, text_en: string}>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MRowFactoryOwnerMethods.php:62:getvalues:2104-2129' => 
  array (
    0 => 'narrower: a row factory the trace runs with its owner (a callable array, Closure::fromCallable(), a first-class callable, an invokable)',
    1 => 'Nette\\Utils\\ArrayHash{box: Nette\\Utils\\ArrayHash{items: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, text_cz: string, text_en: string}>}, byArray: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, byFromCallable: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, byInvokable: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, ...<mixed>} -> Nette\\Utils\\ArrayHash{box: Nette\\Utils\\ArrayHash{items: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, text_cz: string, text_en: string}>}, byArray: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{x: string}>, byFromCallable: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{x: string}>, byInvokable: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{invoked: string}>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MScriptFormAtRead.php:13:offset:435-446' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '~Doubles\\Forms\\Form\\FormContainer{first: string, second: string} -> ~Doubles\\Forms\\Form\\FormContainer{first: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MTwoFactoryRebindsStayOpen.php:158:getvalues:3231-3256' => 
  array (
    0 => 'narrower: a rebind the trace follows',
    1 => 'Nette\\Utils\\ArrayHash{local: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{local: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:102:getvalues:2974-3014' => 
  array (
    0 => 'narrower: the trace follows the callee',
    1 => 'array{known: string, ...<string, mixed>} -> array{known: string, fromTweaker: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:104:getvalues:3194-3233' => 
  array (
    0 => 'opened where the two answers contradict: the callee removes the child the indexed shape keeps',
    1 => 'array{known: string, ...<string, mixed>} -> array{known?: string, ...<string, mixed>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:105:getvalues:3296-3336' => 
  array (
    0 => 'opened where the two answers contradict: the callee unsets the child the indexed shape keeps',
    1 => 'array{known: string, ...<string, mixed>} -> array{known?: string, ...<string, mixed>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MultiplierFactoryWithoutParameterRowEmpty.php:26:offset:634-653' => 
  array (
    0 => 'narrower: a row factory the trace runs with its owner (a callable array, Closure::fromCallable(), a first-class callable, an invokable)',
    1 => '~Unit\\Forms\\Component\\Fixtures\\DumpType\\Support\\Multiplier -> array<int, ~Doubles\\Forms\\Form\\FormContainer{}>',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MultiplierUntaggedLookalikeNotReplicator.php:25:offset:682-701' => 
  array (
    0 => 'narrower: a container class the catalog does not tag is a container whose children the trace reads',
    1 => '~Unit\\Forms\\Component\\Fixtures\\DumpType\\Support\\UntaggedLookalike -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\Support\\UntaggedLookalike{}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/MultiplierUntaggedLookalikeNotReplicator.php:30:getvalues:797-822' => 
  array (
    0 => 'narrower: a container class the catalog does not tag is a container whose children the trace reads',
    1 => 'Nette\\Utils\\ArrayHash{rep: mixed, ...<mixed>} -> Nette\\Utils\\ArrayHash{rep: Nette\\Utils\\ArrayHash{}}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/NestedAfterChainResolves.php:27:offset:704-723' => 
  array (
    0 => 'narrower: the class of a replicator\'s own children',
    1 => 'array<int, ~Doubles\\Forms\\Form\\FormContainer{subRep: array<int, ~Doubles\\Forms\\Form\\FormContainer{y: string}>+own{…+unknown(container_reference)}}> -> array<int, ~Doubles\\Forms\\Form\\FormContainer{subRep: array<int, ~Doubles\\Forms\\Form\\FormContainer{y: string}>}>',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/NestedReplicatorResolves.php:27:offset:704-723' => 
  array (
    0 => 'narrower: the class of a replicator\'s own children',
    1 => 'array<int, ~Doubles\\Forms\\Form\\FormContainer{subRep: array<int, ~Doubles\\Forms\\Form\\FormContainer{y: string}>+own{…+unknown(container_reference)}}> -> array<int, ~Doubles\\Forms\\Form\\FormContainer{subRep: array<int, ~Doubles\\Forms\\Form\\FormContainer{y: string}>}>',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/OpenCratePropertyAccess.php:23:getvalues:592-617' => 
  array (
    0 => 'narrower: the trace reads the add the indexed shape opens for',
    1 => 'Nette\\Utils\\ArrayHash{known: string, opaque: mixed, ...<mixed>} -> Nette\\Utils\\ArrayHash{known: string, opaque: mixed}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/OpenCrateUnsealedOffset.php:23:getvalues:592-617' => 
  array (
    0 => 'narrower: the trace reads the add the indexed shape opens for',
    1 => 'Nette\\Utils\\ArrayHash{known: string, opaque: mixed, ...<mixed>} -> Nette\\Utils\\ArrayHash{known: string, opaque: mixed}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/RemoveViaGetComponentDropsField.php:17:getcomponent:472-498' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '*ERROR* -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/RemoveViaGetComponentDropsField.php:37:offsetget:875-898' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '*ERROR* -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/ReplicatorNonEnumerableStaysIComponent.php:28:offset:650-669' => 
  array (
    0 => 'narrower: a row factory the trace runs with its owner (a callable array, Closure::fromCallable(), a first-class callable, an invokable)',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/ReplicatorSetFactoryReplacesRowFactory.php:45:offset:1295-1306' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{first?: string, second?: string, …+unknown(container_reference)}>',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/ReplicatorUntypedParamStaysIComponent.php:24:offset:555-574' => 
  array (
    0 => 'narrower: a row read by a computed index is the container the row factory fills',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:90:offset:2416-2435' => 
  array (
    0 => 'narrower: the class of a replicator\'s own children',
    1 => '~Doubles\\Forms\\Form\\FormContainer{rows: array<int, ~Doubles\\Forms\\Form\\FormContainer{name: string}>+own{…+unknown(container_reference)}} -> ~Doubles\\Forms\\Form\\FormContainer{rows: array<int, ~Doubles\\Forms\\Form\\FormContainer{name: string}>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:94:offset:2994-3013' => 
  array (
    0 => 'narrower: the class of a replicator\'s own children',
    1 => '~Doubles\\Forms\\Form\\FormContainer{rows: array<int, ~Doubles\\Forms\\Form\\FormContainer{name: string}>+own{…+unknown(container_reference)}} -> ~Doubles\\Forms\\Form\\FormContainer{rows: array<int, ~Doubles\\Forms\\Form\\FormContainer{name: string}>}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/TwoFormsOneFactory.php:32:offset:973-989' => 
  array (
    0 => 'narrower: the handler is given the form it is appended to',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/UFirstClassCallableAddOpensShape.php:23:getvalues:516-541' => 
  array (
    0 => 'narrower: the trace follows a first-class callable add',
    1 => 'Nette\\Utils\\ArrayHash{plain: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{plain: string}',
  ),
  'read Unit/Forms/Component/Fixtures/DumpType/UndeclaredFactoryReturnStaysIComponent.php:35:offset:732-753' => 
  array (
    0 => 'narrower: a child the trace proves absent',
    1 => 'Nette\\ComponentModel\\IComponent -> *ERROR*',
  ),
  'read Unit/Forms/Component/Fixtures/DumpTypePhp84/EventStoredFirstClassCallable.php:34:offset:956-982' => 
  array (
    0 => 'narrower: a callback stored on an event the trace runs, what it adds possibly there from its registration on',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Component/Fixtures/DumpTypePhp84/MRowFactoryFirstClassCallable.php:28:getvalues:696-721' => 
  array (
    0 => 'narrower: a row factory the trace runs with its owner (a callable array, Closure::fromCallable(), a first-class callable, an invokable)',
    1 => 'Nette\\Utils\\ArrayHash{rows: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, ...<mixed>} -> Nette\\Utils\\ArrayHash{rows: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{x: string}>}',
  ),
  'read Unit/Forms/Component/Fixtures/ReplicatorRows/Kdyby2/ReplicatorNestedInPlainContainerResolves.php:26:offset:680-701' => 
  array (
    0 => 'narrower: the class of a replicator\'s own children',
    1 => '~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+own{…+unknown(container_reference)}} -> ~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>}',
  ),
  'read Unit/Forms/Component/Fixtures/ReplicatorRows/Kdyby2/ReplicatorNestedInPlainContainerResolves.php:27:offset:808-829' => 
  array (
    0 => 'narrower: the class of a replicator\'s own children',
    1 => '~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+own{…+unknown(container_reference)}} -> ~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>}',
  ),
  'read Unit/Forms/Component/Fixtures/ReplicatorRows/Kdyby3/ReplicatorNestedInPlainContainerResolves.php:26:offset:680-701' => 
  array (
    0 => 'narrower: the class of a replicator\'s own children',
    1 => '~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+own{…+unknown(container_reference)}} -> ~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>}',
  ),
  'read Unit/Forms/Component/Fixtures/ReplicatorRows/Kdyby3/ReplicatorNestedInPlainContainerResolves.php:27:offset:808-829' => 
  array (
    0 => 'narrower: the class of a replicator\'s own children',
    1 => '~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+own{…+unknown(container_reference)}} -> ~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>}',
  ),
  'read Unit/Forms/Inference/Fixtures/DynamicForm.php:185:param:form:5412-5421' => 
  array (
    0 => 'narrower: the class of a method\'s form parameter is the trace\'s (W3)',
    1 => 'Nette\\Forms\\Form -> ~Doubles\\Forms\\Form\\ApplicationForm',
  ),
  'read Unit/Forms/Inference/Fixtures/DynamicForm.php:321:getvalues:8761-8778' => 
  array (
    0 => 'narrower: a local a first-party method returns, which the old engine\'s in-file walk does not track, is the trace\'s form at the read',
    1 => 'Nette\\Utils\\ArrayHash{title: string, agree: bool, ...<mixed>} -> Nette\\Utils\\ArrayHash{title: string, agree: bool}',
  ),
  'read Unit/Forms/Inference/Fixtures/DynamicForm.php:324:getvalues:8865-8889' => 
  array (
    0 => 'narrower: a local a first-party method returns, which the old engine\'s in-file walk does not track, is the trace\'s form at the read',
    1 => 'array{title: string, agree: bool, ...<string, mixed>} -> array{title: string, agree: bool}',
  ),
  'read Unit/Forms/Inference/Fixtures/DynamicForm.php:91:getvalues:2778-2795' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Utils\\ArrayHash{title: bool|float|int|string|Stringable|null, extra: Nette\\Utils\\ArrayHash{...<mixed>}, lines: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, ...<mixed>} -> Nette\\Utils\\ArrayHash{title: string|null, extra: Nette\\Utils\\ArrayHash{...<mixed>}, lines: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{...<mixed>}>, ...<mixed>}',
  ),
  'read Unit/Forms/Inference/Fixtures/DynamicForm.php:92:getvalues:2810-2834' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'array{title?: bool|float|int|string|Stringable, extra: array<string, mixed>, lines: array<int, array<string, mixed>>, ...<string, mixed>} -> array{title?: string, extra: array<string, mixed>, lines: array<int, array<string, mixed>>, ...<string, mixed>}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:234:offset:6993-7013' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:234:offset:6993-7021' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '- -> SelectBox',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:234:offset:7039-7057' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:234:offset:7039-7065' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '- -> SelectBox',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:240:offset:7214-7232' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:240:offset:7214-7240' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '- -> SelectBox',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:265:offset:8011-8037' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:265:offset:8011-8045' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '- -> SelectBox',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:265:offset:8063-8087' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:265:offset:8063-8095' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '- -> SelectBox',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:271:offset:8249-8273' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:271:offset:8249-8281' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '- -> SelectBox',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:563:getvalues:16716-16733' => 
  array (
    0 => 'narrower: a local a first-party method returns, which the old engine\'s in-file walk does not track, is the trace\'s form at the read',
    1 => 'Nette\\Utils\\ArrayHash -> Nette\\Utils\\ArrayHash{filter: Nette\\Utils\\ArrayHash{id: string|null, only_certified: 1|2|null, education_level: int|string|null, sex: 1|2|null, business_license: 1|2|null, employment_type: int|string|null, exclude_groups: list<int|string>|null, last_login: 183|365|null, recording: 0|1|null, age: Nette\\Utils\\ArrayHash{from: string|null, to: string|null}, mark: Nette\\Utils\\ArrayHash{from: string|null, to: string|null}, fixed_internet: Nette\\Utils\\ArrayHash{brands: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, operator: int|string|null, opposite: bool}>}, mobile_phone: Nette\\Utils\\ArrayHash{use_smartphone: 0|1|null, brand_id: int|string|null}, driver_licence: Nette\\Utils\\ArrayHash{use_driverLicence: 0|1|null, id: string|null, driverLicence: list<int|string>|null}, car: Nette\\Utils\\ArrayHash{from: Nette\\Utils\\ArrayHash{month: int|string|null, year: int|string|null}, to: Nette\\Utils\\ArrayHash{month: int|string|null, year: int|string|null}, brands: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, brand: int|string|null, opposite: bool}>}, motorbike: Nette\\Utils\\ArrayHash{from: Nette\\Utils\\ArrayHash{month: int|string|null, year: int|string|null}, to: Nette\\Utils\\ArrayHash{month: int|string|null, year: int|string|null}, brands: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, brand: int|string|null, opposite: bool}>}, insurance: Nette\\Utils\\ArrayHash{product_type: list<int|string>|null, brands: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, name: int|string|null, opposite: bool}>}, building_insurance: Nette\\Utils\\ArrayHash{product_type: list<int|string>|null, brands: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, name: int|string|null, opposite: bool}>}, bank: Nette\\Utils\\ArrayHash{product_type: list<int|string>|null, brands: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, name: int|string|null, opposite: bool}>}, electricity: Nette\\Utils\\ArrayHash{brands: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, operator: int|string|null, opposite: bool}>}, gas: Nette\\Utils\\ArrayHash{brands: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, operator: int|string|null, opposite: bool}>}, sazka: Nette\\Utils\\ArrayHash{available: 0|1|2|3|4|null, used: 0|1|2|3|4|null}|null, tobacco: Nette\\Utils\\ArrayHash{products_classic: 0|1|null, products_electronic: 0|1|null, products_electronic_type: list<int|string>|null, products_others: 0|1|null}, voice_tariff: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, operator: int|string|null, opposite: bool, type: 0|1|null, business_type: 0|1|null, indefinite: 0|1|null, manage_service: 0|1|null, contract: Nette\\Utils\\ArrayHash{from: int|string|null, to: int|string|null}}>, disable_employers: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, employer: int|string|null}>, disable_employers_type: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, employer_type: int|string|null}>, language: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, language: int|string|null}>, client: Nette\\Utils\\ArrayHash<Nette\\Utils\\ArrayHash{id: string|null, client: int|string|null, opposite: bool}>}}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:571:offset:17184-17198' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '~Doubles\\Forms\\Form\\FormContainer{id: string|null, only_certified: 1|2|null, education_level: int|string|null, sex: 1|2|null, business_license: 1|2|null, employment_type: int|string|null, exclude_groups: list<int|string>, last_login: 183|365|null, recording: 0|1|null, age: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, mark: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, fixed_internet: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, mobile_phone: ~Doubles\\Forms\\Form\\FormContainer{use_smartphone: 0|1|null, brand_id: int|string|null}, driver_licence: ~Doubles\\Forms\\Form\\FormContainer{use_driverLicence: 0|1|null, id: string|null, driverLicence: list<int|string>}, car: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}, …+unknown(dynamic_name)}, motorbike: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}, …+unknown(dynamic_name)}, insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, building_insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, bank: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, electricity: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, gas: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, sazka?: ~Doubles\\Forms\\Form\\FormContainer{available: 0|1|2|3|4|null, used: 0|1|2|3|4|null}, tobacco: ~Doubles\\Forms\\Form\\FormContainer{products_classic: 0|1|null, products_electronic: 0|1|null, products_electronic_type: list<int|string>, products_others: 0|1|null}, voice_tariff: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool, type: 0|1|null, business_type: 0|1|null, indefinite: 0|1|null, manage_service: 0|1|null, …+unknown(dynamic_name)}>+ownKdyby\\Replicator\\Container{}, disable_employers: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer: int|string|null}>+ownKdyby\\Replicator\\Container{}, disable_employers_type: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer_type: int|string|null}>+ownKdyby\\Replicator\\Container{}, language: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, language: int|string|null}>+ownKdyby\\Replicator\\Container{}, client: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, client: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}} -> ~Doubles\\Forms\\Form\\FormContainer{id: string|null, only_certified: 1|2|null, education_level: int|string|null, sex: 1|2|null, business_license: 1|2|null, employment_type: int|string|null, exclude_groups: list<int|string>, last_login: 183|365|null, recording: 0|1|null, age: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, mark: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, fixed_internet: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, mobile_phone: ~Doubles\\Forms\\Form\\FormContainer{use_smartphone: 0|1|null, brand_id: int|string|null}, driver_licence: ~Doubles\\Forms\\Form\\FormContainer{use_driverLicence: 0|1|null, id: string|null, driverLicence: list<int|string>}, car: ~Doubles\\Forms\\Form\\FormContainer{from: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, to: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, motorbike: ~Doubles\\Forms\\Form\\FormContainer{from: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, to: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, building_insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, bank: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, electricity: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, gas: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, sazka?: ~Doubles\\Forms\\Form\\FormContainer{available: 0|1|2|3|4|null, used: 0|1|2|3|4|null}, tobacco: ~Doubles\\Forms\\Form\\FormContainer{products_classic: 0|1|null, products_electronic: 0|1|null, products_electronic_type: list<int|string>, products_others: 0|1|null}, voice_tariff: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool, type: 0|1|null, business_type: 0|1|null, indefinite: 0|1|null, manage_service: 0|1|null, contract: ~Doubles\\Forms\\Form\\FormContainer{from: int|string|null, to: int|string|null}}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, disable_employers: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, disable_employers_type: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer_type: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, language: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, language: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, client: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, client: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:572:offset:17240-17254' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '~Doubles\\Forms\\Form\\FormContainer{id: string|null, only_certified: 1|2|null, education_level: int|string|null, sex: 1|2|null, business_license: 1|2|null, employment_type: int|string|null, exclude_groups: list<int|string>, last_login: 183|365|null, recording: 0|1|null, age: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, mark: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, fixed_internet: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, mobile_phone: ~Doubles\\Forms\\Form\\FormContainer{use_smartphone: 0|1|null, brand_id: int|string|null}, driver_licence: ~Doubles\\Forms\\Form\\FormContainer{use_driverLicence: 0|1|null, id: string|null, driverLicence: list<int|string>}, car: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}, …+unknown(dynamic_name)}, motorbike: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}, …+unknown(dynamic_name)}, insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, building_insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, bank: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, electricity: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, gas: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, sazka?: ~Doubles\\Forms\\Form\\FormContainer{available: 0|1|2|3|4|null, used: 0|1|2|3|4|null}, tobacco: ~Doubles\\Forms\\Form\\FormContainer{products_classic: 0|1|null, products_electronic: 0|1|null, products_electronic_type: list<int|string>, products_others: 0|1|null}, voice_tariff: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool, type: 0|1|null, business_type: 0|1|null, indefinite: 0|1|null, manage_service: 0|1|null, …+unknown(dynamic_name)}>+ownKdyby\\Replicator\\Container{}, disable_employers: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer: int|string|null}>+ownKdyby\\Replicator\\Container{}, disable_employers_type: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer_type: int|string|null}>+ownKdyby\\Replicator\\Container{}, language: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, language: int|string|null}>+ownKdyby\\Replicator\\Container{}, client: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, client: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}} -> ~Doubles\\Forms\\Form\\FormContainer{id: string|null, only_certified: 1|2|null, education_level: int|string|null, sex: 1|2|null, business_license: 1|2|null, employment_type: int|string|null, exclude_groups: list<int|string>, last_login: 183|365|null, recording: 0|1|null, age: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, mark: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, fixed_internet: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, mobile_phone: ~Doubles\\Forms\\Form\\FormContainer{use_smartphone: 0|1|null, brand_id: int|string|null}, driver_licence: ~Doubles\\Forms\\Form\\FormContainer{use_driverLicence: 0|1|null, id: string|null, driverLicence: list<int|string>}, car: ~Doubles\\Forms\\Form\\FormContainer{from: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, to: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, motorbike: ~Doubles\\Forms\\Form\\FormContainer{from: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, to: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, building_insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, bank: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, electricity: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, gas: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, sazka?: ~Doubles\\Forms\\Form\\FormContainer{available: 0|1|2|3|4|null, used: 0|1|2|3|4|null}, tobacco: ~Doubles\\Forms\\Form\\FormContainer{products_classic: 0|1|null, products_electronic: 0|1|null, products_electronic_type: list<int|string>, products_others: 0|1|null}, voice_tariff: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool, type: 0|1|null, business_type: 0|1|null, indefinite: 0|1|null, manage_service: 0|1|null, contract: ~Doubles\\Forms\\Form\\FormContainer{from: int|string|null, to: int|string|null}}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, disable_employers: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, disable_employers_type: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer_type: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, language: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, language: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, client: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, client: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:573:offset:17287-17301' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => '~Doubles\\Forms\\Form\\FormContainer{id: string|null, only_certified: 1|2|null, education_level: int|string|null, sex: 1|2|null, business_license: 1|2|null, employment_type: int|string|null, exclude_groups: list<int|string>, last_login: 183|365|null, recording: 0|1|null, age: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, mark: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, fixed_internet: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, mobile_phone: ~Doubles\\Forms\\Form\\FormContainer{use_smartphone: 0|1|null, brand_id: int|string|null}, driver_licence: ~Doubles\\Forms\\Form\\FormContainer{use_driverLicence: 0|1|null, id: string|null, driverLicence: list<int|string>}, car: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}, …+unknown(dynamic_name)}, motorbike: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}, …+unknown(dynamic_name)}, insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, building_insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, bank: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, electricity: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, gas: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}}, sazka?: ~Doubles\\Forms\\Form\\FormContainer{available: 0|1|2|3|4|null, used: 0|1|2|3|4|null}, tobacco: ~Doubles\\Forms\\Form\\FormContainer{products_classic: 0|1|null, products_electronic: 0|1|null, products_electronic_type: list<int|string>, products_others: 0|1|null}, voice_tariff: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool, type: 0|1|null, business_type: 0|1|null, indefinite: 0|1|null, manage_service: 0|1|null, …+unknown(dynamic_name)}>+ownKdyby\\Replicator\\Container{}, disable_employers: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer: int|string|null}>+ownKdyby\\Replicator\\Container{}, disable_employers_type: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer_type: int|string|null}>+ownKdyby\\Replicator\\Container{}, language: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, language: int|string|null}>+ownKdyby\\Replicator\\Container{}, client: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, client: int|string|null, opposite: bool}>+ownKdyby\\Replicator\\Container{}} -> ~Doubles\\Forms\\Form\\FormContainer{id: string|null, only_certified: 1|2|null, education_level: int|string|null, sex: 1|2|null, business_license: 1|2|null, employment_type: int|string|null, exclude_groups: list<int|string>, last_login: 183|365|null, recording: 0|1|null, age: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, mark: ~Doubles\\Forms\\Form\\FormContainer{from: string, to: string}, fixed_internet: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, mobile_phone: ~Doubles\\Forms\\Form\\FormContainer{use_smartphone: 0|1|null, brand_id: int|string|null}, driver_licence: ~Doubles\\Forms\\Form\\FormContainer{use_driverLicence: 0|1|null, id: string|null, driverLicence: list<int|string>}, car: ~Doubles\\Forms\\Form\\FormContainer{from: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, to: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, motorbike: ~Doubles\\Forms\\Form\\FormContainer{from: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, to: ~Doubles\\Forms\\Form\\FormContainer{month?: int|string|null, year: int|string|null}, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, brand: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, building_insurance: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, bank: ~Doubles\\Forms\\Form\\FormContainer{product_type: list<int|string>, brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, name: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, electricity: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, gas: ~Doubles\\Forms\\Form\\FormContainer{brands: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}, sazka?: ~Doubles\\Forms\\Form\\FormContainer{available: 0|1|2|3|4|null, used: 0|1|2|3|4|null}, tobacco: ~Doubles\\Forms\\Form\\FormContainer{products_classic: 0|1|null, products_electronic: 0|1|null, products_electronic_type: list<int|string>, products_others: 0|1|null}, voice_tariff: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, operator: int|string|null, opposite: bool, type: 0|1|null, business_type: 0|1|null, indefinite: 0|1|null, manage_service: 0|1|null, contract: ~Doubles\\Forms\\Form\\FormContainer{from: int|string|null, to: int|string|null}}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, disable_employers: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, disable_employers_type: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, employer_type: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, language: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, language: int|string|null}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}, client: array<int, ~Doubles\\Forms\\Form\\FormContainer{id: string|null, client: int|string|null, opposite: bool}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}',
  ),
  'read Unit/Forms/Inference/Fixtures/Integration.php:594:param:container:17644-17663' => 
  array (
    0 => 'narrower: the class of a method\'s form parameter is the trace\'s (W3)',
    1 => 'Nette\\Forms\\Container -> ~Doubles\\Forms\\Form\\FormContainer',
  ),
  'read Unit/Forms/Inference/Fixtures/InvalidCode.php:40:getvalues:926-943' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Utils\\ArrayHash{common: string, earlyOnly: string|null, lateOnly: string|null} -> Nette\\Utils\\ArrayHash{common: string, lateOnly: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/InvalidCode.php:41:getvalues:960-977' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Utils\\ArrayHash{common: string, earlyOnly: string|null, lateOnly: string|null} -> Nette\\Utils\\ArrayHash{common: string, lateOnly: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/InvalidCode.php:42:getvalues:993-1010' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Utils\\ArrayHash{common: string, earlyOnly: string|null, lateOnly: string|null} -> Nette\\Utils\\ArrayHash{common: string, lateOnly: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/InvalidCode.php:90:getcomponent:1934-1960' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '*ERROR* -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:17:offset:461-470' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:27:offset:732-741' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:46:offset:1236-1245' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:56:offset:1538-1547' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:66:offset:1845-1854' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/AliasedFormOpen.php:88:offset:2543-2562' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ConstantExistenceCheck.php:142:offset:3925-3940' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\FormContainer -> ~Doubles\\Forms\\Form\\FormContainer{inner: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ConstantExistenceCheck.php:142:offset:3925-3948' => 
  array (
    0 => 'narrower: the trace\'s form at the read does not hold the name, the read throws (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> *ERROR*',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:168:offset:4940-4953' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+ownKdyby\\Replicator\\Container{}} -> ~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:168:offset:4940-4968' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'SubmitButton -> ~Doubles\\Forms\\Form\\CustomSubmitButton',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:222:offset:7028-7051' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Forms\\Container -> ~Doubles\\Forms\\Form\\CustomSubmitButton',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:234:offset:7491-7514' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Forms\\Container -> ~Doubles\\Forms\\Form\\CustomSubmitButton',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:246:offset:7954-7967' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+own{…+unknown(container_reference)}} -> ~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:246:offset:7954-7982' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Forms\\Form\\CustomSubmitButton',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:256:getcomponent:8320-8357' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\Forms\\Container -> ~Doubles\\Forms\\Form\\CustomSubmitButton',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:269:offset:8761-8774' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+ownKdyby\\Replicator\\Container{}} -> ~Doubles\\Forms\\Form\\FormContainer{rep: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:285:offset:9454-9468' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\FormContainer -> ~Doubles\\Forms\\Form\\FormContainer{items: array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>+own~Doubles\\Forms\\Form\\CustomReplicatorContainer{}}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:285:offset:9454-9477' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:295:offset:9855-9866' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\FormContainer -> ~Doubles\\Forms\\Form\\FormContainer{z: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:295:offset:9855-9871' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:314:offset:10606-10618' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\FormContainer -> ~Doubles\\Forms\\Form\\FormContainer{h: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:314:offset:10606-10623' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:323:offset:10922-10935' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{q: string}>',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:323:offset:10922-10943' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '- -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:360:offset:12338-12350' => 
  array (
    0 => 'narrower: the trace\'s form at the read does not hold the name, the read throws (W1)',
    1 => 'Nette\\ComponentModel\\IComponent -> *ERROR*',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:205:offset:3731-3749' => 
  array (
    0 => 'narrower: the handler\'s form built by a static factory has its full shape',
    1 => 'Nette\\ComponentModel\\IComponent -> SubmitButton',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:124:param:container:3421-3440' => 
  array (
    0 => 'narrower: the class of a method\'s form parameter is the trace\'s (W3)',
    1 => 'Nette\\Forms\\Container -> ~Doubles\\Forms\\Form\\ApplicationForm',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:133:param:container:3595-3614' => 
  array (
    0 => 'narrower: the class of a method\'s form parameter is the trace\'s (W3)',
    1 => 'Nette\\Forms\\Container -> ~Doubles\\Forms\\Form\\ApplicationForm',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:145:offset:3786-3802' => 
  array (
    0 => 'narrower: the container holds the child a private method writes into it',
    1 => '~Doubles\\Forms\\Form\\FormContainer{citizenship: string} -> ~Doubles\\Forms\\Form\\FormContainer{citizenship: string, nickname?: string+validated(string)}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:56:offset:1987-2003' => 
  array (
    0 => 'narrower: the container holds the child a private method writes into it',
    1 => '~Doubles\\Forms\\Form\\FormContainer{citizenship: string} -> ~Doubles\\Forms\\Form\\FormContainer{citizenship: string, nickname?: string+validated(string)}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:56:offset:1987-2015' => 
  array (
    0 => 'narrower: the child a private method writes',
    1 => '*ERROR* -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HelperParamTwoForms.php:25:offset:1036-1050' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '*ERROR* -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HelperParamTwoForms.php:42:offset:1336-1350' => 
  array (
    0 => 'narrower: a private method is handed the forms its calls on $this hand it',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HelperParamTwoForms.php:44:offset:1389-1402' => 
  array (
    0 => 'narrower: a private method is handed the forms its calls on $this hand it',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HelperParamTwoForms.php:52:offset:1550-1563' => 
  array (
    0 => 'narrower: a private method is handed the forms its calls on $this hand it',
    1 => 'Nette\\ComponentModel\\IComponent -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/HolderRebindKeepsAdds.php:22:getvalues:644-661' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Utils\\ArrayHash{box: Nette\\Utils\\ArrayHash{kept: string}, other: Nette\\Utils\\ArrayHash{before: string, ...<mixed>}, last: Nette\\Utils\\ArrayHash{first: string, ...<mixed>}} -> Nette\\Utils\\ArrayHash{box: Nette\\Utils\\ArrayHash{kept: string}}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/OffsetWrittenUnknownValue.php:15:getvalues:310-327' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Utils\\ArrayHash{raw: mixed, ...<mixed>} -> Nette\\Utils\\ArrayHash{raw: mixed}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/OpaqueSlotAccess.php:27:getvalues:596-613' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Utils\\ArrayHash{a: mixed, c: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{a: string, c: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/OpenShapeNoFalsePositive.php:19:getvalues:428-445' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Utils\\ArrayHash{plain: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{plain: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ReadPointGuards.php:40:offset:1301-1312' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'Nette\\Forms\\Container{kept: string, late?: string} -> Nette\\Forms\\Container{kept: string, late: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/ReplicatorOffsetAccess.php:34:offset:1082-1105' => 
  array (
    0 => 'narrower: a name the replicator\'s own children lack is a row its createComponent() creates (design-rulings.md 2026-11-27)',
    1 => 'Nette\\Forms\\Container -> ~Doubles\\Forms\\Form\\FormContainer{x: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/TracedLocalFormPositions.php:15:offset:507-519' => 
  array (
    0 => 'narrower: a read before its add of a local form the body created, which throws on every path (TP-01)',
    1 => 'TextInput -> *ERROR*',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/TracedLocalFormPositions.php:48:offset:1279-1292' => 
  array (
    0 => 'narrower: a read before its add of a local form the body created, which throws on every path (TP-04)',
    1 => 'TextInput -> *ERROR*',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/TracedLocalFormPositions.php:59:offset:1609-1622' => 
  array (
    0 => 'narrower: the rebound local holds the second form (TP-05)',
    1 => 'Nette\\ComponentModel\\IComponent -> *ERROR*',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/UnknownAccess.php:51:offset:1669-1685' => 
  array (
    0 => 'narrower: a local a first-party method returns, which the old engine\'s in-file walk does not track, is the trace\'s form at the read',
    1 => 'Nette\\ComponentModel\\IComponent -> *ERROR*',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/UnknownAccess.php:81:offset:2580-2592' => 
  array (
    0 => 'narrower: a local a first-party method returns, which the old engine\'s in-file walk does not track, is the trace\'s form at the read',
    1 => 'Nette\\ComponentModel\\IComponent -> *ERROR*',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/UnknownValueReads.php:51:getvalues:1663-1680' => 
  array (
    0 => 'narrower: a local a first-party method returns, which the old engine\'s in-file walk does not track, is the trace\'s form at the read',
    1 => 'Nette\\Utils\\ArrayHash -> Nette\\Utils\\ArrayHash{a: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/UnknownValueReads.php:91:getvalues:2854-2871' => 
  array (
    0 => 'narrower: a local a first-party method returns, which the old engine\'s in-file walk does not track, is the trace\'s form at the read',
    1 => 'Nette\\Utils\\ArrayHash{a: string, ...<mixed>} -> Nette\\Utils\\ArrayHash{a: string, fromCallback: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Rule/read-point-global.php:26:offset:726-749' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1, W4)',
    1 => 'Nette\\Forms\\Container{setup: bool, group?: bool} -> Nette\\Forms\\Container{setup: bool, group: bool}',
  ),
  'read Unit/Forms/Inference/Fixtures/Type/CollidingChannelsOffset.php:117:offset:4308-4319' => 
  array (
    0 => 'opened where the two answers contradict: the name is a container on one path and a control on the other, the old engine drops the control',
    1 => '~Doubles\\Forms\\Form\\FormContainer{inner: string} -> TextInput|~Doubles\\Forms\\Form\\FormContainer{inner: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Type/CollidingChannelsOffset.php:28:param:c:1413-1429' => 
  array (
    0 => 'narrower: the class of a method\'s form parameter is the trace\'s (W3)',
    1 => 'Nette\\Forms\\Container -> ~Doubles\\Forms\\Form\\FormContainer',
  ),
  'read Unit/Forms/Inference/Fixtures/Type/CollidingChannelsOffset.php:92:offset:3338-3349' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => 'TextInput|~Doubles\\Forms\\Form\\FormContainer -> TextInput|~Doubles\\Forms\\Form\\FormContainer{h: string}',
  ),
  'read Unit/Forms/Inference/Fixtures/Type/Offset.php:197:offset:5138-5147' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '*ERROR* -> TextInput',
  ),
  'read Unit/Forms/Inference/Fixtures/Type/Offset.php:284:offset:8451-8460' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{a: string}>',
  ),
  'read Unit/Forms/Inference/Fixtures/Type/Offset.php:285:offset:8512-8521' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{a: string}>',
  ),
  'read Unit/Forms/Inference/Fixtures/Type/UnusableInnerShapeOffset.php:31:param:c:1356-1372' => 
  array (
    0 => 'narrower: the class of a method\'s form parameter is the trace\'s (W3)',
    1 => 'Nette\\Forms\\Container -> ~Doubles\\Forms\\Form\\FormContainer',
  ),
  'read Unit/Forms/Inference/Fixtures/Type/UnusableInnerShapeOffset.php:46:offset:1902-1913' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>',
  ),
  'read Unit/Forms/Inference/Fixtures/Type/UnusableInnerShapeOffset.php:47:offset:1965-1976' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\CustomReplicatorContainer -> array<int, ~Doubles\\Forms\\Form\\FormContainer{x: string}>',
  ),
  'read Unit/Forms/Inference/Fixtures/Type/UnusableInnerShapeOffset.php:60:offset:2440-2452' => 
  array (
    0 => 'narrower: the trace\'s form at the read of a local (W1)',
    1 => '~Doubles\\Forms\\Form\\FormContainer -> ~Doubles\\Forms\\Form\\FormContainer{h: string}',
  ),
);
