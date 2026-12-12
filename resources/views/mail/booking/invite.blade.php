<x-mail::message>
# {{ $title ?? __('You have been invited') }}

{{ $intro ?? __('You have been invited to help with a booking.') }}

**{{ __('Activity') }}:** {{ $booking->activityTitle() }}<br>
@if (filled($booking->audience?->name))
**{{ __('Audience') }}:** {{ $booking->audience->name }}  
@endif
**{{ __('Venue') }}:** {{ $booking->venue->name }}@if (filled($booking->group_name))  
**{{ __('Group') }}:** {{ $booking->group_name }}@endif  
<x-booking.schedule :booking="$booking" variant="mail" />

@if ($choiceUrls !== [])
<x-mail.choices :urls="$choiceUrls" />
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
