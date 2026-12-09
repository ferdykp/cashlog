<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyEmailNotification extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    public function toMail($notifiable): MailMessage
    {
        $url = $this->verificationUrl($notifiable);

        return (new MailMessage)
            ->subject('Verifikasi Email Ledger')
            ->greeting('Halo '.$notifiable->name.',')
            ->line('Klik tombol di bawah untuk memastikan email ini milik Anda.')
            ->action('Verifikasi Email', $url)
            ->line('Tautan ini berlaku selama '.config('auth.verification.expire', 60).' menit.')
            ->line('Undangan Keuangan Bersama hanya dapat diterima setelah email terverifikasi.')
            ->line('Jika Anda tidak membuat akun Ledger, abaikan email ini.');
    }
}
