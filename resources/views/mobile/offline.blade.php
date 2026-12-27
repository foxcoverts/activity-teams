@php
    $notice = __('You may only use these details to contact team members regarding legitimate team matters. Any other use of these contact details, no matter how well intended, will be in breach of UK data protection laws.');

    $copy = [
        'app_name' => config('app.name'),
        'bookings' => __('Bookings'),
        'loading' => __('Loading saved bookings…'),
        'offline_note' => __('You’re offline. Showing bookings for today and tomorrow saved on this phone.'),
        'empty' => __('No bookings for today or tomorrow are saved on this phone.'),
        'partial' => __('Some details could not be saved for offline use. Pull to refresh when you have a connection.'),
        'missing_booking' => __('This booking isn’t saved on this phone.'),
        'missing_person' => __('This person isn’t available offline.'),
        'back_to_bookings' => __('Back to saved bookings'),
        'retry' => __('Try again'),
        'storage_unavailable' => __('Offline storage isn’t available in this browser.'),
        'signed_out' => __('Sign in again when you have a connection to use saved bookings.'),
        'lead' => __('Lead instructor'),
        'where' => __('Where'),
        'directions' => __('Directions'),
        'audience' => __('Audience'),
        'group' => __('Group'),
        'notes' => __('Notes'),
        'lead_notes' => __('Lead instructor notes'),
        'ended' => __('Ended'),
        'your_response' => __('Your response'),
        'respond_offline' => __('You can respond when you’re back online.'),
        'guest_list' => __('Guest list'),
        'no_guests' => __('No one on the guest list yet.'),
        'guest' => __('Guest'),
        'parent' => __('Parent'),
        'under_18' => __('Under 18'),
        'qualified' => __('Qualified'),
        'key_holder' => __('Key holder'),
        'contact' => __('Contact'),
        'phone' => __('Phone'),
        'emergency' => __('Emergency contact'),
        'name' => __('Name'),
        'notice_label' => __('Notice:'),
        'notice' => $notice,
        'confirm' => __('I have a legitimate reason to view these details'),
        'continue' => __('Continue'),
        'available_from' => __('Available from :date.'),
        'no_emergency' => __('No emergency contact on file.'),
        'no_emergency_ask' => __('No emergency contact on file. Ask a team manager — they may hold alternative details.'),
        'ack_failed' => __('Your confirmation could not be saved on this phone, so the details stay hidden.'),
        'qualifications' => __('Qualifications'),
        'no_qualifications' => __('No qualifications meet this activity.'),
        'show_other' => __('Show other qualifications'),
        'hide_other' => __('Hide other qualifications'),
        'expires' => __('Expires'),
        'keys' => __('Keys'),
        'no_keys' => __('No keys recorded.'),
        'operating_hours' => __('Operating hours'),
        'participant_numbers' => __('Participant numbers'),
        'weather' => __('Weather'),
        'equipment_used' => __('Equipment used'),
        'completed' => __('Completed'),
        'completed_by' => __('Completed by'),
        'manager' => __('Manager'),
        'lead_badge' => __('Lead'),
        'assignee' => __('Assignee'),
        'comment_offline' => __('Posting a comment needs a connection.'),
    ];
@endphp

<x-mobile.layout :title="$title" tab="bookings" :offline="true">
    <div data-mobile-offline-root data-mobile-bookings-url="{{ route('mobile.bookings') }}">
        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $copy['loading'] }}</p>
    </div>

    <script type="application/json" data-mobile-offline-copy>@json($copy)</script>
</x-mobile.layout>
