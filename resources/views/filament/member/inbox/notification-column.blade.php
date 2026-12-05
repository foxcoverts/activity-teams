@php
    use App\Filament\Inbox\InboxRespondActions;
    use App\Filament\Tasks\TaskResponseChoices;

    $record = $getRecord();
    $actor = $record->actorId()
        ? \App\Models\User::query()->find($record->actorId())
        : null;
    $viewUrl = \App\Filament\Member\Resources\Inbox\InboxResource::getUrl('view', ['record' => $record]);
    $bookingHasResponded = InboxRespondActions::bookingHasResponded($record);
    $bookingResponses = InboxRespondActions::bookingResponsesFor($record);
    $taskHasResponded = InboxRespondActions::taskHasResponded($record);
    $taskStatuses = InboxRespondActions::taskStatusesFor($record);
    $showActions = $bookingHasResponded || $bookingResponses !== [] || $taskHasResponded || $taskStatuses !== [];
@endphp

<x-inbox.row
    :notification="$record"
    :actor="$actor"
    :url="$viewUrl"
    :show-actions="$showActions"
    chrome="plain"
>
    <x-slot:actions>
        @if ($bookingHasResponded)
            {!! $this->bookingRespondGroupFor($record)->toHtml() !!}
        @else
            @foreach ($bookingResponses as $response)
                <x-filament::button
                    size="xs"
                    :color="$response->getColor()"
                    wire:click="mountTableAction('{{ InboxRespondActions::recordBookingActionName($response) }}', '{{ $record->getKey() }}')"
                >
                    {{ $response->getLabel() }}
                </x-filament::button>
            @endforeach
        @endif

        @if ($taskHasResponded)
            {!! $this->taskRespondGroupFor($record)->toHtml() !!}
        @else
            @foreach ($taskStatuses as $status)
                <x-filament::button
                    size="xs"
                    :color="TaskResponseChoices::color($status)"
                    wire:click="mountTableAction('{{ InboxRespondActions::recordTaskActionName($status) }}', '{{ $record->getKey() }}')"
                >
                    {{ TaskResponseChoices::label($status) }}
                </x-filament::button>
            @endforeach
        @endif
    </x-slot:actions>
</x-inbox.row>
