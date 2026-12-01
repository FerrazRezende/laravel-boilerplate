<?php

declare(strict_types=1);

namespace Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    /** Mail outages are temporary; a few spaced retries are enough. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(private readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = self::url($this->token, $notifiable->getEmailForPasswordReset());
        $appName = config('app.name');

        return (new MailMessage)
            ->subject(__('You have been invited to :app', ['app' => $appName]))
            ->markdown('identity::mail.invitation', [
                'name' => $notifiable->name,
                'appName' => $appName,
                'url' => $url,
                'expires' => config('auth.passwords.invitations.expire'),
            ]);
    }

    public static function url(string $token, string $email): string
    {
        return url(route('invitation.accept', [
            'token' => $token,
            'email' => $email,
        ], false));
    }
}
