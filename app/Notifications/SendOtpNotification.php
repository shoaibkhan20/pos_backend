<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SendOtpNotification extends Notification
{
    use Queueable;

    protected $otp;

    public function __construct($otp)
    {
        $this->otp = $otp;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->subject('Your OTP Code for Login : '.$this->otp)
            ->greeting('Hello ' . ($notifiable->name ?? 'User') . ',')
            ->line('Use the OTP code below to complete your sign-in:')
            ->line('')
            ->line($this->otp)
            ->line('')
            ->line('This OTP will expire in 5 minutes')
            ->salutation('— The ' . config('app.name') . ' Team');
    }
}
