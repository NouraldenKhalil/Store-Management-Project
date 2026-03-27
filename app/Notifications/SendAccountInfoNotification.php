<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SendAccountInfoNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */

    public $message;

    public $subject;

    public $fromEmail;

    public $mailer;

    public $accountInfo;

    public function __construct(array $accountInfo)
    {
        $this->accountInfo = $accountInfo;
        $this->fromEmail = env('MAIL_FROM_ADDRESS');
        $this->mailer = env('MAIL_MAILER');
        $this->subject = 'Account Information';
        $this->message = 'Use this Information for Login';

    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->mailer($this->mailer)
            ->subject($this->subject)
            ->greeting('Hello '.$notifiable->owner_name.'!')
            ->line($this->message)
            ->line('Email: '.$this->accountInfo['email'])
            ->line('Password: '.$this->accountInfo['password']);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
