<?php

namespace App\Support;

use App\Filament\Teams\Resources\BookingDebriefs\BookingDebriefResource;
use App\Filament\Teams\Resources\Bookings\BookingResource;
use App\Filament\Teams\Resources\Documents\DocumentResource;
use App\Filament\Teams\Resources\NewsPosts\NewsPostResource;
use App\Filament\Teams\Resources\Tasks\TaskResource;
use App\Models\Booking;
use App\Models\BookingDebrief;
use App\Models\Document;
use App\Models\NewsPost;
use App\Models\Task;
use App\Models\Team;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Resource as FilamentResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Throwable;

final class RecoverTeamScopedRecordUrl
{
    /**
     * @return array<string, array{model: class-string<Booking|BookingDebrief|Document|NewsPost|Task>, resource: class-string<FilamentResource>}>
     */
    private function registry(): array
    {
        return [
            'bookings' => [
                'model' => Booking::class,
                'resource' => BookingResource::class,
            ],
            'tasks' => [
                'model' => Task::class,
                'resource' => TaskResource::class,
            ],
            'news' => [
                'model' => NewsPost::class,
                'resource' => NewsPostResource::class,
            ],
            'debriefs' => [
                'model' => BookingDebrief::class,
                'resource' => BookingDebriefResource::class,
            ],
            'documents' => [
                'model' => Document::class,
                'resource' => DocumentResource::class,
            ],
        ];
    }

    public function url(Request $request): ?string
    {
        $route = $request->route();

        if ($route === null) {
            return null;
        }

        $name = $route->getName();

        if (! is_string($name) || ! preg_match('/^filament\.teams\.resources\.([a-z0-9-]+)\.(view|edit)$/', $name, $matches)) {
            return null;
        }

        $entry = $this->registry()[$matches[1]] ?? null;

        if ($entry === null) {
            return null;
        }

        $tenantParameter = $route->parameter('tenant');
        $recordParameter = $route->parameter('record');

        if ($tenantParameter === null || $recordParameter === null) {
            return null;
        }

        $urlSlug = $tenantParameter instanceof Team ? $tenantParameter->slug : $tenantParameter;

        if (! is_string($urlSlug)) {
            return null;
        }

        $recordKey = $recordParameter instanceof Model
            ? $recordParameter->getRouteKey()
            : $recordParameter;

        $model = new $entry['model'];
        $query = $model->newQuery();
        $tenancyScope = Filament::getCurrentPanel()?->getTenancyScopeName();

        if (is_string($tenancyScope)) {
            $query->withoutGlobalScope($tenancyScope);
        }

        try {
            $record = $query->where($model->getRouteKeyName(), $recordKey)->first();
        } catch (Throwable) {
            return null;
        }

        if (! $record instanceof Model) {
            return null;
        }

        if ($record instanceof BookingDebrief) {
            $record->loadMissing('booking.team');
            $team = $record->booking?->team;
        } else {
            $record->loadMissing('team');
            $team = $record->team;
        }

        if (! $team instanceof Team || (string) $team->slug === $urlSlug) {
            return null;
        }

        $user = $request->user();

        if ($user instanceof User) {
            // Keep Filament tenant isolation: a real (but wrong) team slug stays 404.
            // Only rewrite unknown/broken slugs, and only when the user can open that team.
            if (Team::query()->where('slug', $urlSlug)->exists()) {
                return null;
            }

            if (! $user->canAccessTenant($team)) {
                return null;
            }
        } elseif ($matches[1] !== 'bookings' || $matches[2] !== 'view') {
            return null;
        }

        return $entry['resource']::getUrl(
            $matches[2],
            ['record' => $record],
            panel: 'teams',
            tenant: $team,
        );
    }
}
