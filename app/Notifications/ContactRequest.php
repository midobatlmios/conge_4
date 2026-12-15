<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A message from the public site's contact form (9.9), sent to the platform's
 * contact address. Replying answers the visitor directly. Nothing is stored.
 */
class ContactRequest extends Notification
{
    use Queueable;

    /** @param array{name: string, company: ?string, email: string, phone: ?string, employees: ?int, message: string} $data */
    public function __construct(public array $data) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->data;
        $mail = (new MailMessage)
            ->subject('Contact site : '.$data['name'].($data['company'] ? ' ('.$data['company'].')' : ''))
            ->replyTo($data['email'], $data['name'])
            ->greeting('Nouveau message depuis le site')
            ->line('Nom : '.$data['name'])
            ->line('E-mail : '.$data['email']);

        foreach (['company' => 'Entreprise', 'phone' => 'Téléphone', 'employees' => 'Employés'] as $key => $label) {
            if (filled($data[$key] ?? null)) {
                $mail->line($label.' : '.$data[$key]);
            }
        }

        return $mail->line('Message :')->line($data['message'])->salutation('Répondez à cet e-mail pour lui écrire.');
    }
}
