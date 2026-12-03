<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPasswordNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Substitui o texto padrão (em inglês) do `ResetPassword` do Laravel por um
 * e-mail em pt-BR com a identidade visual do CertFlow/Parceiros ProjetaEAD.
 * É o único e-mail que um usuário novo recebe — é como ele define a própria
 * senha, já que não existe mais tela pública de registro.
 */
class ResetPasswordNotification extends BaseResetPasswordNotification
{
    public function toMail(mixed $notifiable): MailMessage
    {
        $expireMinutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Defina sua senha — '.config('app.name'))
            ->view('emails.reset-password', [
                'name' => $notifiable->name,
                'url' => $this->resetUrl($notifiable),
                'expireMinutes' => $expireMinutes,
            ]);
    }
}
