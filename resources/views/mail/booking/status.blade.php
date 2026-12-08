<x-mail::message>
# {{ $title }}

{{ $intro }}

@if ($leadResponsibilityNotice)
<x-mail.panel tone="info">
**{{ __('You are the lead instructor') }}**

{{ __('You have been given lead-instructor responsibility for this booking.') }}
</x-mail.panel>
@elseif ($leadNeededNotice)
<x-mail.panel tone="warning">
**{{ __('Lead instructor needed') }}**

{{ __('This booking has no lead instructor.') }}
</x-mail.panel>
@elseif ($changeList->summary())
<x-mail.panel tone="neutral">
@if ($changeNotice)
**{{ $changeNotice }}**

@endif
**{{ __('Changes') }}:** {{ $changeList->summary() }}
</x-mail.panel>
@endif

**{{ __('Activity') }}:** {{ $booking->activityTitle() }}{{ $changeList->suffix('activity_id') }}<br>
@if (filled($booking->audience?->name) || $changeList->has('audience_id'))
**{{ __('Audience') }}:** {{ filled($booking->audience?->name) ? $booking->audience->name : '-' }}{{ $changeList->suffix('audience_id') }}  
@endif
**{{ __('Venue') }}:** {{ $booking->venue->name }}{{ $changeList->suffix('venue_id') }}@if (filled($booking->group_name) || $changeList->has('group_name'))  
**{{ __('Group') }}:** {{ filled($booking->group_name) ? $booking->group_name : '-' }}{{ $changeList->suffix('group_name') }}@endif  
<x-booking.schedule :booking="$booking" variant="mail" :changed="$changeList->scheduleLabels()" />
@if ($changeList->has('notes'))
**{{ __('Notes') }}:** {{ $booking->notes }} {{ __('(changed)') }}  
@endif
@if ($changeList->has('lead_instructor_id') && ! $leadResponsibilityNotice && ! $leadNeededNotice)
**{{ __('Lead instructor') }}:** {{ $changeList->leadInstructorName() ?? '_'.__('none').'_' }} {{ __('(changed)') }}  
@endif
@if ($changeList->has('status'))
**{{ __('Status') }}:** {{ $changeList->statusLabel() }} {{ __('(changed)') }}  
@endif
@if (filled($leadNotes))
**{{ __('Lead instructor notes') }}:** {{ $leadNotes }}  
@endif

@if ($attendance && ! $attendance->needsAction())
<x-mail.response :status="$attendance->status">
{{ $attendance->status->responseSentence() }}
</x-mail.response>
@endif
@if ($choiceUrls !== [])
<x-mail.choices :urls="$choiceUrls" />
@elseif ($respondUrl)
<x-mail::button :url="$respondUrl">
{{ __('View response') }}
</x-mail::button>
@elseif ($bookingUrl ?? null)
<x-mail::button :url="$bookingUrl">
{{ __('View booking') }}
</x-mail::button>
@endif

<x-mail.thanks :team="$booking->team" />

<x-mail::preferences :url="$manageNotificationsUrl ?? null">
{{ $manageNotificationsLabel ?? '' }}
</x-mail::preferences>
</x-mail::message>
