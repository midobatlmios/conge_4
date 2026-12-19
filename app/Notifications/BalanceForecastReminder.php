<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Once a year in October (roadmap 10.4): the manager's team members who, at
 * their current pace, will carry days into next year or lose some by the end
 * of the year (or of their contract). In the app and by e-mail.
 */
class BalanceForecastReminder extends Notification
{
    use Queueable;

    /** @param list<array<string, mixed>> $rows BalanceForecast rows */
    public function __construct(private readonly array $rows, private readonly int $year) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->message())
            ->greeting("Bonjour {$notifiable->name},")
            ->line("Au rythme actuel, ces membres de votre équipe auront encore des jours de congé à la fin de l'année {$this->year} :");

        foreach ($this->rows as $row) {
            $mail->line('- '.self::line($row));
        }

        return $mail
            ->line('Parlez-en avec eux pour planifier ces jours : un congé pris tôt évite les absences groupées en décembre.')
            ->action('Voir le calendrier de l\'équipe', route('calendar'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => $this->message(),
            'comment' => collect($this->rows)->pluck('name')->implode(', '),
            'year' => $this->year,
        ];
    }

    /** "Sara Bennani : 9 j restants au 31/12 (reportés), 2 j perdus" */
    public static function line(array $row): string
    {
        $days = fn (float $value) => str_replace('.', ',', (string) $value).' j';
        $parts = [$days($row['left']).' restants au '.Carbon::parse($row['horizon'])->format('d/m/Y')
            .($row['contract_ends'] ? ' (fin de contrat)' : ' (reportés sur l\'année suivante)')];
        if ($row['lost'] > 0) {
            $parts[] = $days($row['lost']).' reportés perdus';
        }

        return "{$row['name']} : ".implode(', ', $parts);
    }

    private function message(): string
    {
        $count = count($this->rows);

        return $count > 1
            ? "{$count} membres de votre équipe ont des congés à planifier avant la fin de l'année"
            : 'Un membre de votre équipe a des congés à planifier avant la fin de l\'année';
    }
}
