<?php

namespace App\Notifications;

use App\Enums\MailChannel;
use App\Filament\Teams\Resources\MerchandiseBasketLines\MerchandiseBasketLineResource;
use App\Mail\MerchandiseBasketStaleMail;
use App\Models\MerchandiseBasketLine;
use App\Models\MerchandiseBasketMeta;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Concerns\RecordsInbox;
use App\Notifications\Contracts\ClearsWhenSubjectViewed;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;

class MerchandiseBasketStaleNotification extends Notification implements ClearsWhenSubjectViewed
{
    use Queueable;
    use RecordsInbox;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public MerchandiseBasketMeta $meta)
    {
        $this->afterCommit();
        $this->meta->loadMissing(['team', 'reopenOrder']);
    }

    public function inboxTitle(object $notifiable): string
    {
        return $this->meta->isReopenBasket()
            ? __('Shop order paused')
            : __('Items in your shop basket');
    }

    public function inboxBody(object $notifiable): string
    {
        $teamName = $this->meta->team?->name ?? __('your team');

        if ($this->meta->isReopenBasket()) {
            return __('Your :team shop order is paused in your basket and will not continue until you submit it or cancel the reopen.', [
                'team' => $teamName,
            ]);
        }

        return __('You may have forgotten items in your :team shop basket.', [
            'team' => $teamName,
        ]);
    }

    public function inboxUrl(object $notifiable): ?string
    {
        $team = $this->meta->team;

        if (! $team instanceof Team) {
            return null;
        }

        return MerchandiseBasketLineResource::getUrl(
            'index',
            panel: 'teams',
            tenant: $team,
        );
    }

    public function inboxChannel(): ?MailChannel
    {
        return MailChannel::ShopMail;
    }

    public function inboxSubject(): ?MerchandiseBasketMeta
    {
        return $this->meta;
    }

    public function inboxTeam(?object $notifiable = null): ?Team
    {
        return $this->meta->team;
    }

    /**
     * @return array<string, mixed>
     */
    public function inboxRebuild(): array
    {
        return [
            'merchandise_basket_meta_id' => $this->meta->getKey(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromInbox(array $data): self
    {
        $meta = MerchandiseBasketMeta::query()->whereKey($data['rebuild']['merchandise_basket_meta_id'])->firstOrFail();

        return new self($meta);
    }

    public function toMail(object $notifiable): Mailable
    {
        assert($notifiable instanceof User);

        $team = $this->meta->team;
        assert($team instanceof Team);

        $lines = MerchandiseBasketLine::query()
            ->forTeamUser($team, $notifiable)
            ->oldest()
            ->get()
            ->map(fn (MerchandiseBasketLine $line): string => trim(sprintf(
                '%s%s × %d',
                $line->displayTitle(),
                filled($line->displayVariantLabel()) ? ' · '.$line->displayVariantLabel() : '',
                $line->quantity,
            )))
            ->values()
            ->all();

        return new MerchandiseBasketStaleMail(
            recipient: $notifiable,
            team: $team,
            lines: $lines,
            pausedOrder: $this->meta->isReopenBasket(),
            basketUrl: $this->inboxUrl($notifiable) ?? '',
        );
    }
}
