<?php

namespace App\Notifications;

use App\Enums\MailChannel;
use App\Filament\Teams\Resources\MerchandiseOrders\MerchandiseOrderResource;
use App\Models\MerchandiseOrder;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Concerns\RecordsInbox;
use App\Notifications\Contracts\ClearsWhenSubjectViewed;
use App\Notifications\Messages\MailMessage;
use App\Support\TeamMailIdentity;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MerchandiseOrderRejectedNotification extends Notification implements ClearsWhenSubjectViewed
{
    use Queueable;
    use RecordsInbox;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public MerchandiseOrder $order)
    {
        $this->afterCommit();
    }

    public function inboxTitle(object $notifiable): string
    {
        return __('Shop order rejected');
    }

    public function inboxBody(object $notifiable): string
    {
        $reason = $this->order->rejection_reason;

        if (filled($reason)) {
            return __('Your shop order was rejected: :reason', [
                'reason' => $reason,
            ]);
        }

        return __('Your shop order was rejected.');
    }

    public function inboxUrl(object $notifiable): ?string
    {
        $team = $this->order->team;

        if (! $team instanceof Team) {
            return null;
        }

        return MerchandiseOrderResource::getUrl(
            'view',
            ['record' => $this->order],
            panel: 'teams',
            tenant: $team,
        );
    }

    public function inboxChannel(): ?MailChannel
    {
        return MailChannel::ShopMail;
    }

    public function inboxSubject(): ?MerchandiseOrder
    {
        return $this->order;
    }

    public function inboxTeam(?object $notifiable = null): ?Team
    {
        return $this->order->team;
    }

    /**
     * @return array<string, mixed>
     */
    public function inboxRebuild(): array
    {
        return [
            'merchandise_order_id' => $this->order->getKey(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromInbox(array $data): self
    {
        $order = MerchandiseOrder::query()->whereKey($data['rebuild']['merchandise_order_id'])->firstOrFail();

        return new self($order);
    }

    public function toMail(object $notifiable): MailMessage
    {
        assert($notifiable instanceof User);

        $this->order->loadMissing('team');

        $mail = (new MailMessage)
            ->subject(__('Shop order rejected'))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line($this->inboxBody($notifiable))
            ->line(__('Open the order to see what to change, then reopen it into your basket and submit it again.'));

        $url = $this->inboxUrl($notifiable);

        if (filled($url)) {
            $mail->action(__('View order'), $url);
        }

        $team = $this->order->team;

        if ($team instanceof Team) {
            TeamMailIdentity::applyToMailMessage($mail, $team);
        }

        return $mail;
    }
}
