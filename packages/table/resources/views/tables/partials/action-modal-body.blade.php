{{-- Body of the table action modal / slide-over: optional wizard step indicator
     + the action's own content, then the form or infolist instance. Shared by
     both surfaces. Rendered via the Htmlable Modal/SlideOver object's bodyView
     (Rule 5). Expects $isWizard, $wizardSteps, $wizardCurrentStep,
     $actionModalContent, $actionFormInstance, $actionInfolistInstance in scope
     (passed as bodyData). --}}
@if($isWizard)
    @include('wire-table::tables.partials.wizard-steps', [
        'steps' => $wizardSteps,
        'currentStep' => $wizardCurrentStep,
    ])
@endif

@if($actionModalContent)
    {{ $actionModalContent }}
@endif

@if($actionFormInstance)
    {{ $actionFormInstance }}
@elseif($actionInfolistInstance)
    {{ $actionInfolistInstance }}
@endif
