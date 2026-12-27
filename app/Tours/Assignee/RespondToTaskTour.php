<?php

declare(strict_types=1);

namespace App\Tours\Assignee;

use App\Filament\Member\Pages\Dashboard as MemberDashboardPage;
use App\Filament\Teams\Pages\Dashboard as TeamsDashboardPage;
use App\Models\Team;
use App\Models\User;
use App\Support\MemberDashboard;
use App\Tours\Contracts\Tour;
use App\Tours\TourEnsure;
use App\Tours\TourOverlayClickBehavior;
use App\Tours\TourStep;
use Filament\Facades\Filament;

class RespondToTaskTour implements Tour
{
    public const KEY = 'assignee.respond-to-task';

    public function key(): string
    {
        return self::KEY;
    }

    public function rank(): int
    {
        return 26;
    }

    public function label(): string
    {
        return __('Respond to a task');
    }

    /**
     * @return list<string>
     */
    public function keywords(): array
    {
        return [
            'task',
            'respond',
            'accept task',
        ];
    }

    /**
     * @return list<class-string>
     */
    public function pages(): array
    {
        return [
            MemberDashboardPage::class,
            TeamsDashboardPage::class,
        ];
    }

    public function autoStart(): bool
    {
        return true;
    }

    public function isOffered(User $user): bool
    {
        return true;
    }

    public function isAvailable(User $user, ?string $pageClass): bool
    {
        $team = null;

        if ($pageClass === TeamsDashboardPage::class) {
            $tenant = Filament::getTenant();

            if (! $tenant instanceof Team) {
                return false;
            }

            $team = $tenant;
        }

        return (new MemberDashboard($user, $team))->hasUnansweredTaskInvites();
    }

    public function unavailableHint(User $user, ?string $pageClass): ?string
    {
        return __('This tour needs a task waiting for your response.');
    }

    public function overlayClickBehavior(): TourOverlayClickBehavior
    {
        return TourOverlayClickBehavior::None;
    }

    /**
     * @return list<TourStep>
     */
    public function steps(): array
    {
        return [
            TourStep::make(
                null,
                __('A task for you'),
                __("Looks like you've been asked to complete a task. Outstanding task invites appear on Home and your team overview. Overdue invites are listed first; the rest sit under Needs your response."),
            ),
            TourStep::make(
                'member.dashboard.task-invites',
                __('Tasks'),
                __('Each invite shows the summary, when it is due, and asks whether you can take it on.'),
                'bottom',
            ),
            TourStep::make(
                'member.dashboard.task-respond',
                __('Respond'),
                __('Open :respond to accept or decline.', [
                    'respond' => '<strong>'.__('Respond').'</strong>',
                ]),
                'left',
            )->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                '[data-tour="member.dashboard.task-respond-choice"] .fi-dropdown-panel',
                __('Choose an answer'),
                __('Pick :accept if you can take it on, or :decline if you cannot. You can change this later from the task.', [
                    'accept' => '<strong>'.__('Accept').'</strong>',
                    'decline' => '<strong>'.__('Decline').'</strong>',
                ]),
                'left',
            )->ensure(TourEnsure::TaskRespondMenuOpen)->allowPageInteraction()->advanceOn('click'),
            TourStep::make(
                null,
                __('Done'),
                __('Accepted tasks that are still due move into :your_tasks on Home. Overdue work stays under :overdue. Find every task from the menu.', [
                    'your_tasks' => '<strong>'.__('Your tasks').'</strong>',
                    'overdue' => '<strong>'.__('Overdue').'</strong>',
                ]),
            ),
        ];
    }
}
