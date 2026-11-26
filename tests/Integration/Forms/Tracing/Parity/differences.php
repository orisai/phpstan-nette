<?php declare(strict_types = 1);

// phpcs:ignoreFile

return array (
  'Unit/Forms/Component/Fixtures/DumpType/ClassFactoryServiceOneHop.php:40:builder:createComponentInner' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ContainerRefDynamicReassignMirror.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'monitored_areas/areas:type:Container/happens->CustomReplicatorContainer/happens ; monitored_areas/areas[own]/class:Container->CustomReplicatorContainer ; monitored_areas/areas[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CrossControlNestedFormFieldResolves.php:41:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/DivergentCallsitesStayIComponent.php:23:builder:createComponentB' => 
  array (
    0 => 'old wrong: the builder hands its container `y` to fill(), which reads `p`, a name `y` never holds: the read throws on every path, so creating the component always fails and the trace has no form, where the old engine gives the shape as if the builder returned',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MAbstractClassFormShapeResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: an abstract class is traced through its concrete subclasses and has no traced answer of its own',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MAbstractHookBaseStaysOpen.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: an abstract class is traced through its concrete subclasses and has no traced answer of its own',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCallbackDeferredStoredStaysUnknown.php:32:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a callback stored for later (an event handler) may add a child; the builder\'s shape leaves it out (8g)',
    1 => 'open-old:callback_timing',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:32:builder:createComponentImmediate' => 
  array (
    0 => 'traced less precise: a callback runs as an arm the path may skip',
    1 => 'viaImmediate:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:43:builder:createComponentLater' => 
  array (
    0 => 'traced less precise: a callback proven to run later is a maybe arm of the trace, the builder\'s shape leaves it out (8g)',
    1 => 'name-new-only:viaLater',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:54:builder:createComponentUnknown' => 
  array (
    0 => 'traced does not know: a callback whose call may come later: the old engine opens for it (callback_timing, 8g)',
    1 => 'open-old:callback_timing ; name-new-only:viaUnknown',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCallbackTimingKeepsFormsSeparate.php:22:builder:createComponentA' => 
  array (
    0 => 'traced less precise: a callback runs as an arm the path may skip',
    1 => 'aViaCallback:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCallbackTimingKeepsFormsSeparate.php:32:builder:createComponentB' => 
  array (
    0 => 'traced less precise: a callback runs as an arm the path may skip',
    1 => 'bViaCallback:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MClosureUseUntrackedVariableStaysIComponent.php:13:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a row factory that is no closure handed to the replicator factory',
    1 => 'rep[row]/class:FormContainer->Container ; rep[row]/open-new:non_enumerable_closure ; rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MDestructureListReadOnlyStaysClosed.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced less precise: a form stored in an array literal is out of sight, also where it is only read',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventCallbackFormParamResolves.php:31:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventFormReceiverClosureResolves.php:28:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventLocalVarFormReceiverResolves.php:35:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:125:handler#0:registersOnForm' => 
  array (
    0 => 'traced does not know: a callback stored for later (an event handler) may add a child; the builder\'s shape leaves it out (8g)',
    1 => 'open-old:callback_timing',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:42:builder:createComponentLiteralParam' => 
  array (
    0 => 'traced does not know: a callback stored for later (an event handler) may add a child; the builder\'s shape leaves it out (8g)',
    1 => 'open-old:callback_timing',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:53:builder:createComponentCaptured' => 
  array (
    0 => 'traced does not know: a callback stored for later (an event handler) may add a child; the builder\'s shape leaves it out (8g)',
    1 => 'open-old:callback_timing',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:64:builder:createComponentArrayCallable' => 
  array (
    0 => 'traced does not know: a callback stored for later (an event handler) may add a child; the builder\'s shape leaves it out (8g)',
    1 => 'open-old:callback_timing',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:73:builder:createComponentFromCallable' => 
  array (
    0 => 'traced does not know: a callback stored for later (an event handler) may add a child; the builder\'s shape leaves it out (8g)',
    1 => 'open-old:callback_timing',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:82:builder:createComponentWholeList' => 
  array (
    0 => 'traced does not know: a callback stored for later (an event handler) may add a child; the builder\'s shape leaves it out (8g)',
    1 => 'open-old:callback_timing',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:95:builder:createComponentOnControl' => 
  array (
    0 => 'traced does not know: a callback stored for later (an event handler) may add a child; the builder\'s shape leaves it out (8g)',
    1 => 'open-old:callback_timing',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationInHandlerValues.php:14:builder:createComponentExtForm' => 
  array (
    0 => 'traced does not know: a field another method of the owner adds to the form later (a signal handler), which the old engine folds in as possibly present',
    1 => 'name-old-only:extra ; name-old-only:flag',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationInHandlerValues.php:26:handler#0:succeeded' => 
  array (
    0 => 'traced does not know: a field another method of the owner adds to the form later (a signal handler), which the old engine folds in as possibly present',
    1 => 'name-old-only:extra ; name-old-only:flag',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationInHandlerValues.php:44:builder:createComponentExtCtrl' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationUnreadableOpens.php:13:builder:createComponentAliasedForm' => 
  array (
    0 => 'traced does not know: adds from outside the builder the old engine opens for (external_mutation_unmodelled)',
    1 => 'open-old:external_mutation_unmodelled',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationUnreadableOpens.php:22:handler#0:succeeded' => 
  array (
    0 => 'traced does not know: adds from outside the builder the old engine opens for (external_mutation_unmodelled)',
    1 => 'open-old:external_mutation_unmodelled',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationUnreadableOpens.php:33:builder:createComponentAliasingCtrl' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormSetDefaultsReadBackAsWritten.php:18:builder:createComponentDefaults' => 
  array (
    0 => 'traced less precise: a written value that is no literal is typed as anything a text control accepts (no scope)',
    1 => 'label:value:string->bool|float|int|string|Stringable',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormUnknownInputTrackedAsMixed.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a child added from outside the builder or through code the trace does not read',
    1 => 'open-old:extension_method ; open-new:unfollowed_call ; name-old-only:rating',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormValidationScope.php:15:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a validation scope is recorded, not projected',
    1 => 'note:flags:onevers1->onever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormValidationScopeReach.php:18:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a validation scope is recorded, not projected',
    1 => 'name:flags:onevers1->onever ; note:flags:onevers2->onever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormValidationScopeReach.php:64:handler#0:processForm' => 
  array (
    0 => 'traced does not know: a validation scope is recorded, not projected',
    1 => 'name:flags:onevers1->onever ; note:flags:onevers2->onever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormValidationScopeReplicator.php:17:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a validation scope is recorded, not projected',
    1 => 'name:flags:onevers2->onever ; rows[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MHelperFormParamCallers.php:42:handler#0:joined' => 
  array (
    0 => 'old wrong: a method handed different forms by its calls on $this may miss a name one of them lacks; the old engine claims every name of every call',
    1 => 'x:presence:happens->maybe ; y:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MHelperFormParamCallers.php:47:handler#0:exposed' => 
  array (
    0 => 'old wrong: a method that is not private may be called by other classes with forms the trace does not read; the old engine closes the form its class\'s calls hand it',
    1 => 'open-new:unresolved_origin',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MHookEarlyReturnKeepsOptional.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: an abstract class is traced through its concrete subclasses and has no traced answer of its own',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MInheritedHelperReplicatorResolves.php:18:builder:createComponentForm' => 
  array (
    0 => 'traced less precise: the replicator\'s own children are open where the trace hands the container to code it does not read',
    1 => 'question_filter:type:Container/happens->CustomReplicatorContainer/happens ; question_filter[own]/class:Container->CustomReplicatorContainer ; question_filter[own]/open-new:unfollowed_call ; question_filter[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MLocalNameSets.php:40:builder:createComponentWritten' => 
  array (
    0 => 'traced does not know: a local a function writes through a by-reference argument (settype()) has no literal name for the trace; the old engine reads the scope',
    1 => 'open-new:dynamic_name ; name-old-only:typed',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MNestedCreateComponentResolves.php:28:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MParentRebindOffsetReadStaysOpen.php:41:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a form held in a property of the traced object, whose fields the trace does not keep',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MParentRebindOffsetReadStaysOpen.php:51:handler#0:process' => 
  array (
    0 => 'traced does not know: a form held in a property of the traced object, whose fields the trace does not keep',
    1 => 'class:ApplicationForm-> ; open-old:rebind_unproven ; open-new:unresolved_origin ; name-old-only:local',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:20:builder:createComponentForm' => 
  array (
    0 => 'old wrong: setRequired() inside a condition requires nothing unconditionally (FormValuesParityTest::testTheModifiersTheFormsDomainModels)',
    1 => 'birth:flags:Ronever->onever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:35:builder:createComponentMutated' => 
  array (
    0 => 'both open, for another reason: a child the trace holds where the old engine closes the container: their join, opened',
    1 => 'open-old:container_reference ; box/name-new-only:late',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPropertyFetchReturnResolves.php:28:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTraitFactoryAsAlias.php:35:handler#0:process' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTwoFactoryRebindsStayOpen.php:114:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: the form may be an object the trace does not know (a foreach value): its fields are possibly present and a call on it opens the form',
    1 => 'open-old:rebind_unproven ; open-new:unfollowed_call ; open-new:unresolved_origin ; name-old-only:local ; name-old-only:loop ; name-new-only:a',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTwoFactoryRebindsStayOpen.php:72:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a form held in a property of the traced object, whose fields the trace does not keep',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:52:builder:createComponentRemovingCallee' => 
  array (
    0 => 'traced does not know: a child added from outside the builder or through code the trace does not read',
    1 => 'open-old:unfollowed_call ; name-old-only:known',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:61:builder:createComponentUnsettingCallee' => 
  array (
    0 => 'traced does not know: a child added from outside the builder or through code the trace does not read',
    1 => 'open-old:unfollowed_call ; name-old-only:known',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:70:builder:createComponentDisablingCallee' => 
  array (
    0 => 'traced more precise: the trace follows the callee disabling the control, but an omission is taken from the trace only where both agree',
    1 => 'open-old:unfollowed_call ; known:flags:onever->ohappens',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MultiplierThirdPartyResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a row factory that is no closure handed to the replicator factory',
    1 => 'rep[row]/class:Container->Multiplier ; rep[row]/open-new:non_enumerable_closure ; rep[row]/name-old-only:x ; rep[own]/class:->Multiplier ; rep[own]/open-old:container_reference',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MultiplierUnresolvableFactoryOpens.php:12:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a row factory neither resolves',
    1 => 'open-old:non_enumerable_closure ; rep[row]/class:FormContainer->Multiplier ; rep[row]/open-old:container_reference ; rep[row]/open-new:non_enumerable_closure ; rep[own]/class:->Multiplier ; rep[own]/open-old:container_reference',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:15:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: a removal under a dynamic name makes each child possibly absent, less certain than the old engine\'s open shape claims',
    1 => 'open-old:unknown_removal ; present:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:34:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: a removal under a dynamic name makes each child possibly absent, less certain than the old engine\'s open shape claims',
    1 => 'open-old:unknown_removal ; present:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorNonEnumerableStaysIComponent.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a row factory neither resolves',
    1 => 'open-old:non_enumerable_closure ; rep[row]/class:FormContainer->Container ; rep[row]/open-old:container_reference ; rep[row]/open-new:non_enumerable_closure ; rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorOwnChildResolvesToItsType.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rows[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/Support/AbstractHookBaseControl.php:11:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: an abstract class is traced through its concrete subclasses and has no traced answer of its own',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/TwoHopResolvesThroughDeclaredClasses.php:48:builder:createComponentSub' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/TwoHopResolvesThroughDeclaredClasses.php:74:builder:createComponentInner' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/UndecidableStaysIComponent.php:27:builder:createComponentEdit' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/UndecidableStaysIComponent.php:34:handler#0:fill' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'class:Form->',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/VNestedCreateComponentResolves.php:14:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/VPropertyFetchReturnResolves.php:14:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ValuesPropertyIsGetValues.php:14:builder:createComponentProfile' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ValuesPropertyIsGetValues.php:28:handler#0:profileSucceeded' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/DynamicForm.php:34:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a dynamic form; the scope of its button is recorded, not projected',
    1 => 'open-old:container_reference ; open-new:unfollowed_call ; lines[row]/open-new:unfollowed_call ; lines[own]/class:->CustomReplicatorContainer ; lines[own]/open-old:container_reference ; lines[own]/open-new:unfollowed_call ; title:flags:onevers1->onever',
  ),
  'Unit/Forms/Inference/Fixtures/Integration.php:31:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: an owner that is no container: its factory is called, not read lazily, and the trace answers containers only',
    1 => 'new-none',
  ),
  'Unit/Forms/Inference/Fixtures/Integration.php:646:builder:createComponentPrebuilt' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ComponentShape.php:179:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a row factory that is no closure handed to the replicator factory',
    1 => 'items[row]/class:FormContainer->Container ; items[row]/open-new:non_enumerable_closure ; items[row]/name-old-only:label ; items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; items[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ComponentShape.php:203:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a row factory that is no closure handed to the replicator factory',
    1 => 'items[row]/class:FormContainer->Container ; items[row]/open-new:non_enumerable_closure ; items[row]/name-old-only:label ; items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; items[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:127:handler#0:process' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:147:handler#0:processPlain' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:161:handler#0:processInherited' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:248:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a field another method of the owner adds to the form later (a signal handler), which the old engine folds in as possibly present',
    1 => 'name-old-only:late',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:259:handler#0:processForm' => 
  array (
    0 => 'traced does not know: a field another method of the owner adds to the form later (a signal handler), which the old engine folds in as possibly present',
    1 => 'name-old-only:late',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HelperParamDefaults.php:16:builder:createComponentForm' => 
  array (
    0 => 'traced less precise: a written value that is no literal is typed as anything a text control accepts (no scope)',
    1 => 'address/house_number:value:string->bool|float|int|string|Stringable',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HelperParamOwnAdds.php:23:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a row factory handing the row to a method of the owner (`$this->addLanguageInputs($row)`): the row is traced without the owner, so the call is unfollowed and the row open where the old engine reads the method',
    1 => 'open-old:dynamic_method ; name-new-only:gone ; name-new-only:mobile ; items[row]/open-new:unfollowed_call ; items[row]/name-old-only:text_cz ; items[row]/name-old-only:text_en ; items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; items[own]/open-new:unfollowed_call ; personal/name-new-only:nickname ; texts/open-old:container_reference ; texts/name-new-only:text_cz ; texts/name-new-only:text_en',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/OpaqueChainShape.php:28:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ValueReads.php:15:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a validation scope is recorded, not projected',
    1 => 'hidden:flags:ohappenss2->ohappens ; name:flags:onevers1->onever ; note:flags:omaybes2->omaybe',
  ),
);
