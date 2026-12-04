<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** Email tautan atur ulang kata sandi dalam bahasa Indonesia (FR-04). */
class AturUlangSandi extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = url(route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()], false));

        return (new MailMessage)
            ->subject('Atur ulang kata sandi Hilwa Kost')
            ->greeting('Halo '.$notifiable->nama.',')
            ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun Hilwa Kost kamu.')
            ->action('Atur ulang kata sandi', $url)
            ->line('Tautan ini berlaku 60 menit dan hanya bisa dipakai sekali.')
            ->line('Bila kamu tidak meminta ini, abaikan email ini. Kata sandi kamu tidak berubah.')
            ->salutation('Hilwa Kost');
    }
}
