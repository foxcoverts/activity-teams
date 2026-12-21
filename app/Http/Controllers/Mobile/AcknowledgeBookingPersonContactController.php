<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\AcknowledgePersonalDataAction;
use App\Enums\PersonalDataSection;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingAttendance;
use App\Models\User;
use App\Support\Mobile\BookingPersonAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AcknowledgeBookingPersonContactController extends Controller
{
    public function __invoke(Request $request, Booking $booking, User $user): RedirectResponse
    {
        Gate::authorize('view', $booking);

        $viewer = $request->user();
        abort_unless($viewer instanceof User, 403);

        $validated = $request->validate([
            'section' => ['required', 'string', Rule::enum(PersonalDataSection::class)],
        ]);

        $section = PersonalDataSection::from($validated['section']);
        $access = new BookingPersonAccess($viewer, $booking, $user);

        abort_unless($access->attendance() instanceof BookingAttendance, 404);
        abort_unless($this->sectionAllowed($access, $section), 403);
        abort_unless($this->sectionHasDetails($user, $section), 403);

        $acknowledgement = resolve(AcknowledgePersonalDataAction::class)($viewer, $user, $section);

        if ($acknowledgement !== null) {
            $request->session()->flash('mobile_acknowledged', [
                'subject' => (string) $user->getKey(),
                'section' => $section->value,
                'acknowledged_at' => $acknowledgement->acknowledged_at->toIso8601String(),
                'expires_at' => $acknowledgement->expiresAt()->toIso8601String(),
            ]);
        }

        return redirect()
            ->route('mobile.booking.person', [$booking, $user])
            ->withFragment($section === PersonalDataSection::ContactDetails ? 'phone' : 'emergency');
    }

    private function sectionAllowed(BookingPersonAccess $access, PersonalDataSection $section): bool
    {
        return match ($section) {
            PersonalDataSection::ContactDetails => $access->canViewPhone(),
            PersonalDataSection::EmergencyContact => $access->canViewEmergency(),
        };
    }

    private function sectionHasDetails(User $person, PersonalDataSection $section): bool
    {
        return match ($section) {
            PersonalDataSection::ContactDetails => filled($person->phone),
            PersonalDataSection::EmergencyContact => filled($person->emergency_phone),
        };
    }
}
