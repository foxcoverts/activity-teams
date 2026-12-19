<?php

namespace App\Filament\Support\Tables;

use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AccountStatusFilter
{
    public static function make(): EnumSelectFilter
    {
        return EnumSelectFilter::make('status')
            ->options(AccountStatus::class)
            ->query(self::apply(...));
    }

    /**
     * Mirror the precedence of User::status() and User::invitationStatus().
     *
     * @param  Builder<User>  $query
     * @param  array{value?: mixed}  $data
     * @return Builder<User>
     */
    private static function apply(Builder $query, array $data): Builder
    {
        $value = $data['value'] ?? null;
        $status = is_string($value) ? AccountStatus::tryFrom($value) : null;

        if ($status === null) {
            return $query;
        }

        if ($status === AccountStatus::Deleted) {
            return $query->whereNotNull('users.deleted_at');
        }

        $query->whereNull('users.deleted_at');

        if ($status === AccountStatus::Suspended) {
            return $query->where('users.suspended', true);
        }

        $query->where('users.suspended', false);

        if ($status === AccountStatus::Active) {
            return $query->whereNotNull('users.email');
        }

        $query->whereNull('users.email');

        if ($status === AccountStatus::NotInvited) {
            return $query->whereDoesntHave('invitation', fn (Builder $invitation): Builder => $invitation->whereNull('revoked_at'));
        }

        return $query->whereHas('invitation', function (Builder $invitation) use ($status): Builder {
            $invitation->whereNull('revoked_at');

            return match ($status) {
                AccountStatus::Declined => $invitation->whereNotNull('declined_at'),
                AccountStatus::Expired => $invitation->whereNull('declined_at')->wherePast('expires_at'),
                AccountStatus::Invited => $invitation->whereNull('declined_at')->whereNowOrFuture('expires_at'),
            };
        });
    }
}
