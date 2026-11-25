<?php declare(strict_types = 1);

// phpcs:ignoreFile

return array (
  'Unit/Forms/Component/Fixtures/DumpType/ClassComponentFactoryResolves.php:26:builder:createComponentEdit' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:rebind_unproven',
  ),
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
  'Unit/Forms/Component/Fixtures/DumpType/CreateOneChainedResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CrossControlNestedFormFieldResolves.php:26:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:rebind_unproven',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CrossControlNestedFormFieldResolves.php:41:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CtCustomControlResolves.php:31:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:extension_method',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CtFullCustomControlEndToEnd.php:41:builder:createComponentForm' => 
  array (
    0 => 'traced wrong: one object per `new`: the controls a first-party helper creates share one identity, so a modifier on one reaches the others (allocations are not call-site sensitive)',
    1 => 'viaMethod:value:\'a\'|\'b\'|\'c\'->\'a\'|\'b\'|\'c\'|null ; viaMethod:validated:\'a\'|\'b\'|\'c\'->\'a\'|\'b\'|\'c\'|null ; viaMethod:flags:Ronever->RNonever ; viaModifier:flags:Nonever->RNonever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CtReadByArgCustomControl.php:48:builder:createComponentForm' => 
  array (
    0 => 'traced wrong: one object per `new`: the controls a first-party helper creates share one identity, so a modifier on one reaches the others (allocations are not call-site sensitive)',
    1 => 'asFallback:value:string|null->mixed ; asFallback:validated:string|null->mixed ; asFallback:flags:onever->Ronever ; asInt:value:int|null->mixed ; asInt:validated:int|null->mixed ; asInt:flags:onever->Ronever ; asIntReq:value:int|null->mixed ; asIntReq:validated:int|null->mixed ; asJson:value:array<string, mixed>|null->mixed ; asJson:validated:array<string, mixed>|null->mixed ; asJson:flags:onever->Ronever ; dyn:flags:onever->Ronever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CtReplicatorContainerResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/CtUntypedAddHelperResolvesFromBody.php:69:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace reads the body of an untyped add helper',
    1 => 'open-old:extension_method ; arms:value:*->string ; arms:validated:*->string ; arms:class:->Nette\\Forms\\Controls\\TextArea,Nette\\Forms\\Controls\\TextInput ; opaque:value:*->string ; opaque:validated:*->string ; opaque:class:->Nette\\Forms\\Controls\\TextInput',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/DisabledOpaqueControl.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:extension_method',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/DivergentCallsitesStayIComponent.php:23:builder:createComponentB' => 
  array (
    0 => 'traced does not know: no path of the lazy read returns a form the trace holds; the cause is not established',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ForeachInnerResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/FormShapeTypeNullBailStaysIComponent.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/HelperFormParamResolves.php:25:handler#0:renderForm' => 
  array (
    0 => 'traced does not know: a method handed the form by a call, not appended to an event (8g)',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MAbstractHookBaseStaysOpen.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MAliasedFormStaysOpen.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:form_aliased ; name-new-only:b',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MByRefClosureEscapesStaysOpen.php:13:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:form_aliased ; name-new-only:viaEscape',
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
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'name-new-only:viaLater',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:54:builder:createComponentUnknown' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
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
  'Unit/Forms/Component/Fixtures/DumpType/MChainedAssignAliasStaysOpen.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:form_aliased ; name-new-only:viaAlias',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MClosureUseFormInRepCallback.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MClosureUseUntrackedVariableStaysIComponent.php:13:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a row factory that is no closure handed to the replicator factory',
    1 => 'rep[row]/class:FormContainer->Container ; rep[row]/open-new:non_enumerable_closure ; rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:142:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:constructor_build ; name-new-only:fromHelper',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:150:handler#0:process' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:constructor_build ; name-new-only:fromHelper',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:160:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:constructor_build ; name-new-only:fromOffset',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:168:handler#0:process' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:constructor_build ; name-new-only:fromOffset',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:178:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:constructor_build',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:186:handler#0:process' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:constructor_build',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:255:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:270:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorConfigureOnlyClosed.php:285:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorVarConstConcatNames.php:35:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'open-new:dynamic_name ; name-old-only:meta_id ; name-old-only:note',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MConstructorVarConstConcatNames.php:43:handler#0:process' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'open-new:dynamic_name ; name-old-only:meta_id ; name-old-only:note',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MCyclicVendorChain.php:27:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MDestructureAliasStaysOpen.php:12:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-old:form_aliased ; open-new:unfollowed_call',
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
    0 => 'traced does not know: a name held in a local',
    1 => 'name-old-only:extra ; name-old-only:flag',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationInHandlerValues.php:26:handler#0:succeeded' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'name-old-only:extra ; name-old-only:flag',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationInHandlerValues.php:43:builder:createComponentExtCtrl' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationUnreadableOpens.php:13:builder:createComponentAliasedForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:external_mutation_unmodelled',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationUnreadableOpens.php:22:handler#0:succeeded' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:external_mutation_unmodelled',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MExternalMutationUnreadableOpens.php:33:builder:createComponentAliasingCtrl' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFactoryAssignUnresolvableStaysOpen.php:20:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-old:rebind_unproven ; open-new:unresolved_origin',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormCustomChoiceTagged.php:74:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: the items of a custom choice control handed to its constructor',
    1 => 'closed:value:\'a\'|\'b\'|null->string|null ; closed:validated:\'a\'|\'b\'|null->string|null ; rating:value:1|2|string->int|string ; rating:validated:1|2|string->int|string',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormGetValuesIncludesReplicator.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; items[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormNestedContainerMappedType.php:17:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the children and mapped type of a container a helper builds',
    1 => 'person/name-new-only:note ; plain/mapped:->MappedFormDto ; plain/name-new-only:age ; plain/name-new-only:name',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormReplicatorFilledAfterIsValid.php:18:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; items[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MFormReplicatorItemMappedType.php:14:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rows[own]/class:->CustomReplicatorContainer ; rows[own]/open-old:container_reference ; rows[own]/open-new:unfollowed_call',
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
  'Unit/Forms/Component/Fixtures/DumpType/MHookEarlyReturnKeepsOptional.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MInheritedHelperReplicatorResolves.php:18:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'question_filter:type:Container/happens->CustomReplicatorContainer/happens ; question_filter[own]/class:Container->CustomReplicatorContainer ; question_filter[own]/open-new:unfollowed_call ; question_filter[own]/addNode:type:SubmitButton/happens->CustomSubmitButton/happens',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MInlineScopeVarNames.php:13:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'open-new:dynamic_name ; name-old-only:email',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MInlineScopeVarNames.php:33:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'open-new:dynamic_name ; name-old-only:one ; name-old-only:two',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MInlineScopeVarNames.php:54:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'open-new:dynamic_name ; name-old-only:foo',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MNestedCreateComponentResolves.php:28:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MOffsetWrittenFactoryContainer.php:37:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'phone/open-old:container_reference',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MParamPassThroughHelperResolves.php:25:handler#0:outerHelper' => 
  array (
    0 => 'traced does not know: a method handed the form by a call, not appended to an event (8g)',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MParamPassThroughHelperResolves.php:30:handler#0:innerHelper' => 
  array (
    0 => 'traced does not know: a method handed the form by a call, not appended to an event (8g)',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MParentRebindOffsetReadStaysOpen.php:20:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:container_reference ; open-old:rebind_unproven ; name-new-only:fromParent',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MParentRebindOffsetReadStaysOpen.php:41:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a form held in a property of the traced object, whose fields the trace does not keep',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MParentRebindOffsetReadStaysOpen.php:51:handler#0:process' => 
  array (
    0 => 'traced does not know: a form held in a property of the traced object, whose fields the trace does not keep',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:20:builder:createComponentForm' => 
  array (
    0 => 'old wrong: setRequired() inside a condition requires nothing unconditionally (FormValuesParityTest::testTheModifiersTheFormsDomainModels)',
    1 => 'birth:flags:Ronever->onever',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPassiveReaderHelperKeepsShapeClosed.php:35:builder:createComponentMutated' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:container_reference ; box/name-new-only:late',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MPropertyFetchReturnResolves.php:28:builder:createComponentChild' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MReferencedFormStaysOpen.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:form_aliased ; name-new-only:r2',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MScopeVarSoundnessChecks.php:13:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'open-new:dynamic_name ; name-old-only:realname',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MScopeVarSoundnessChecks.php:36:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'name-old-only:first',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MScopeVarSoundnessChecks.php:58:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'open-new:dynamic_name ; name-old-only:custom',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MSharedHelperDynamicContainerKeepsFormsSeparate.php:22:builder:createComponentA' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'question_filter:type:Container/happens->CustomReplicatorContainer/happens ; question_filter[own]/class:->CustomReplicatorContainer ; question_filter[own]/open-old:container_reference ; question_filter[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MSharedHelperDynamicContainerKeepsFormsSeparate.php:31:builder:createComponentB' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'question_filter:type:Container/happens->CustomReplicatorContainer/happens ; question_filter[own]/class:->CustomReplicatorContainer ; question_filter[own]/open-old:container_reference ; question_filter[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTraitFactoryAsAlias.php:35:handler#0:process' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTwoFactoryRebindsStayOpen.php:114:builder:createComponentForm' => 
  array (
    0 => 'traced wrong: a factory returning an object the trace does not know on some paths joins it away: an untraced value is no identity in the core',
    1 => 'open-old:rebind_unproven ; name-old-only:loop ; name-new-only:a',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTwoFactoryRebindsStayOpen.php:146:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:rebind_unproven',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTwoFactoryRebindsStayOpen.php:49:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-old:rebind_unproven ; open-new:unresolved_origin',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTwoFactoryRebindsStayOpen.php:72:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a form held in a property of the traced object, whose fields the trace does not keep',
    1 => 'new-none',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MTwoHopFactoryInnerUnresolvableStaysOpen.php:46:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-old:rebind_unproven ; open-new:unresolved_origin',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:33:builder:createComponentForeignReceiver' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:unfollowed_call ; name-new-only:fromTweaker',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:42:builder:createComponentOpenCallee' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-old:extension_method ; open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:51:builder:createComponentRemovingCallee' => 
  array (
    0 => 'traced does not know: a child added from outside the builder or through code the trace does not read',
    1 => 'open-old:unfollowed_call ; name-old-only:known',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:60:builder:createComponentUnsettingCallee' => 
  array (
    0 => 'traced does not know: a child added from outside the builder or through code the trace does not read',
    1 => 'open-old:unfollowed_call ; name-old-only:known',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnfollowableCalleeKeepsShapeOpen.php:69:builder:createComponentDisablingCallee' => 
  array (
    0 => 'traced more precise: the trace follows the callee disabling the control',
    1 => 'open-old:unfollowed_call ; known:flags:onever->ohappens',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MUnionContainerBranchesResolves.php:14:builder:createComponentForm' => 
  array (
    0 => 'traced less precise: a name of a container on one path and a control on another: each kind is present on every path the name is',
    1 => 'bag:presence:maybe->happens ; bag:presence:maybe->happens',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MVariableChaseFromForLoopOffset.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'users[own]/class:->CustomReplicatorContainer ; users[own]/open-old:container_reference ; users[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/MVariableChaseFromReplicatorOffset.php:13:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call ; rep[own]/name-new-only:0',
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
  'Unit/Forms/Component/Fixtures/DumpType/MultiplierUntaggedLookalikeNotReplicator.php:13:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: a container class the catalog does not tag is a container whose children the trace reads',
    1 => 'open-old:extension_method ; rep:slot-kind ; rep:type:UntaggedLookalike/happens-> ; rep:containers-kind',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/NestedAfterChainResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[row]/subRep:type:Container/happens->CustomReplicatorContainer/happens ; rep[row]/subRep[own]/class:->CustomReplicatorContainer ; rep[row]/subRep[own]/open-old:container_reference ; rep[row]/subRep[own]/open-new:unfollowed_call ; rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/NestedReplicatorResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[row]/subRep:type:Container/happens->CustomReplicatorContainer/happens ; rep[row]/subRep[own]/class:->CustomReplicatorContainer ; rep[row]/subRep[own]/open-old:container_reference ; rep[row]/subRep[own]/open-new:unfollowed_call ; rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/OpenCratePropertyAccess.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:extension_method',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/OpenCrateUnsealedOffset.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:extension_method',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:15:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: a removal under a dynamic name makes each child possibly absent, the shape stays closed',
    1 => 'open-old:unknown_removal ; present:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/RemoveUnknownNameOpensShape.php:34:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: a removal under a dynamic name makes each child possibly absent, the shape stays closed',
    1 => 'open-old:unknown_removal ; present:presence:happens->maybe',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorBareLeafResolvesToReplicatorType.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rows[own]/class:->CustomReplicatorContainer ; rows[own]/open-old:container_reference ; rows[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorCreateOneResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorDynamicOffsetResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorForeachResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorLiteralOffsetResolves.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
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
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorRuntimeIntOffsetHasNoNotFound.php:13:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rows[own]/class:->CustomReplicatorContainer ; rows[own]/open-old:container_reference ; rows[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ReplicatorUntypedParamStaysIComponent.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a row factory that is no closure handed to the replicator factory',
    1 => 'rep[row]/class:->Container ; rep[row]/x:value:*->string ; rep[row]/x:validated:*->string ; rep[row]/x:class:->Nette\\Forms\\Controls\\TextInput ; rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ScopeFreeConcreteLabelsResolve.php:29:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ScopeFreeConcreteLabelsResolve.php:61:handler#0:onOk' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/ScopeFreeConcreteLabelsResolve.php:69:handler#0:onOkDerived' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rep[own]/class:->CustomReplicatorContainer ; rep[own]/open-old:container_reference ; rep[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/Support/AbstractHookBaseControl.php:11:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:46:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'box/rows:type:Container/happens->CustomReplicatorContainer/happens ; box/rows[own]/class:->CustomReplicatorContainer ; box/rows[own]/open-old:container_reference ; box/rows[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/TwoFormsOneFactory.php:30:handler#0:filterSubmitted' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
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
  'Unit/Forms/Component/Fixtures/DumpType/UDynamicMethodOpensShape.php:12:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-old:dynamic_method ; open-new:unfollowed_call',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/UFirstClassCallableAddOpensShape.php:12:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:first_class_callable',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/UndecidableStaysIComponent.php:27:builder:createComponentEdit' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/UndecidableStaysIComponent.php:34:handler#0:fill' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/UndeclaredFactoryReturnStaysIComponent.php:26:builder:createComponentInner' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:rebind_unproven',
  ),
  'Unit/Forms/Component/Fixtures/DumpType/UnknownMethodOpensShape.php:12:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-old:extension_method ; open-new:unfollowed_call',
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
  'Unit/Forms/Component/Fixtures/DumpType/WizardOffsetAssignedIntoForm.php:13:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:unresolved_origin',
  ),
  'Unit/Forms/Inference/Fixtures/DynamicForm.php:304:builder:createComponentForm' => 
  array (
    0 => 'traced more precise: the trace follows what the old engine opens for',
    1 => 'open-old:container_reference',
  ),
  'Unit/Forms/Inference/Fixtures/DynamicForm.php:34:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a dynamic form; the scope of its button is recorded, not projected',
    1 => 'open-old:container_reference ; open-new:unfollowed_call ; lines[row]/open-new:unfollowed_call ; lines[own]/class:->CustomReplicatorContainer ; lines[own]/open-old:container_reference ; lines[own]/open-new:unfollowed_call ; title:flags:onevers1->onever',
  ),
  'Unit/Forms/Inference/Fixtures/DynamicForm.php:351:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-old:dynamic_method ; open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/DynamicForm.php:383:handler#0:handled' => 
  array (
    0 => 'both open, for another reason',
    1 => 'open-old:dynamic_method ; open-new:unfollowed_call',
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
  'Unit/Forms/Inference/Fixtures/Rule/ComponentShape.php:131:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; items[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ComponentShape.php:156:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; items[own]/open-new:unfollowed_call',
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
  'Unit/Forms/Inference/Fixtures/Rule/ComponentShape.php:55:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; items[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/CreateComponentUiForm.php:16:builder:createComponentApplicationForm' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/CreateComponentUiForm.php:22:builder:createComponentPlainUiForm' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/CreateComponentUiForm.php:28:builder:createComponentContentForm' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/CreateComponentUiForm.php:34:builder:createComponentBareForm' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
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
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:175:handler#0:processTrait' => 
  array (
    0 => 'traced more precise: the handler\'s form built by a trait method has its full shape, registered outside a component factory (open, REGISTERED_OUTSIDE_FACTORY)',
    1 => 'open-old:constructor_build ; open-new:unfollowed_call ; name-new-only:traitSave',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:189:handler#0:processHelper' => 
  array (
    0 => 'traced more precise: the handler\'s form built by a non-private helper has its full shape, registered outside a component factory (open, REGISTERED_OUTSIDE_FACTORY)',
    1 => 'open-old:constructor_build ; open-new:unfollowed_call ; name-new-only:helperSave',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:203:handler#0:processStatic' => 
  array (
    0 => 'traced more precise: the handler\'s form built by a static factory has its full shape, registered outside a component factory (open, REGISTERED_OUTSIDE_FACTORY)',
    1 => 'open-old:rebind_unproven ; open-new:unfollowed_call ; name-new-only:staticSave',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:217:handler#0:processGenerated' => 
  array (
    0 => 'traced more precise: the handler\'s form built by a generated factory has its full shape, registered outside a component factory (open, REGISTERED_OUTSIDE_FACTORY)',
    1 => 'open-old:rebind_unproven ; open-new:unfollowed_call ; name-new-only:childSave ; name-new-only:childText ; name-new-only:parentSave ; name-new-only:parentText',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:230:handler#0:processAttached' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:248:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'name-old-only:late',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/HandlerContextExistence.php:259:handler#0:processForm' => 
  array (
    0 => 'traced does not know: a name held in a local',
    1 => 'name-old-only:late',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/MappedTypeReplicator.php:12:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'items[own]/class:->CustomReplicatorContainer ; items[own]/open-old:container_reference ; items[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/MappedTypeReplicatorItem.php:12:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: a replicator\'s own children (the trace names its class)',
    1 => 'rowsBad[own]/class:->CustomReplicatorContainer ; rowsBad[own]/open-old:container_reference ; rowsBad[own]/open-new:unfollowed_call ; rowsGood[own]/class:->CustomReplicatorContainer ; rowsGood[own]/open-old:container_reference ; rowsGood[own]/open-new:unfollowed_call',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/OpaqueChainShape.php:28:builder:createComponentForm' => 
  array (
    0 => 'both open, for another reason: no form the old engine knows a child of',
    1 => 'new-none, old empty',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/SpecificFormSubclass.php:23:builder:createComponentPrivateBuild' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/SpecificFormSubclass.php:28:builder:createComponentProtectedBuild' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/SpecificFormSubclass.php:33:builder:createComponentVendorParent' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/SpecificFormSubclass.php:38:builder:createComponentNestedBuild' => 
  array (
    0 => 'traced more precise: only the trace has a shape',
    1 => 'old-none',
  ),
  'Unit/Forms/Inference/Fixtures/Rule/ValueReads.php:15:builder:createComponentForm' => 
  array (
    0 => 'traced does not know: a validation scope is recorded, not projected',
    1 => 'hidden:flags:ohappenss2->ohappens ; name:flags:onevers1->onever ; note:flags:omaybes2->omaybe',
  ),
);
