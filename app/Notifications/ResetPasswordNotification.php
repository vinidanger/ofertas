<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(public string $token)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);
        return (new MailMessage)
            ->subject('Criar nova senha — ' . config('app.name'))
            ->greeting('Olá, ' . $notifiable->name . '!')
            ->line('Recebemos um pedido para criar uma nova senha na sua conta.')
            ->action('Criar nova senha', $url)
            ->line('O link vale por ' . config('auth.passwords.users.expire', 60) . ' minutos.')
            ->line('Se não foi você, pode ignorar este e-mail: sua senha continua a mesma.')
            ->salutation('— ' . config('app.name'));
    }
}
