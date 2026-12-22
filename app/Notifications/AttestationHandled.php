<?php

namespace App\Notifications;

use App\Enums\AttestationStatus;
use App\Models\Attestation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the employee their attestation is ready, was refused, or was revoked. In the app and by email. */
class AttestationHandled extends Notification
{
    use Queueable;

    public function __construct(protected Attestation $attestation) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(match ($this->attestation->status) {
                AttestationStatus::Issued => 'Votre attestation est prête',
                AttestationStatus::Revoked => 'Votre attestation a été révoquée',
                default => "Votre demande d'attestation a été refusée",
            })
            ->greeting("Bonjour {$notifiable->name},")
            ->line($this->message());

        if (! $this->issued()) {
            $mail->line("**Motif :** {$this->reason()}");
        }

        return $mail->action('Mes attestations', route('my-attestations'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'attestation_id' => $this->attestation->id,
            'message' => $this->message(),
            'comment' => $this->issued() ? null : $this->reason(),
        ];
    }

    private function issued(): bool
    {
        return $this->attestation->status === AttestationStatus::Issued;
    }

    private function reason(): ?string
    {
        return $this->attestation->status === AttestationStatus::Revoked ? $this->attestation->revocation_reason : $this->attestation->refusal_reason;
    }

    private function message(): string
    {
        $label = $this->lower($this->attestation->type->label());

        return match ($this->attestation->status) {
            AttestationStatus::Issued => "Votre {$label} (n° {$this->attestation->number}) est prête : téléchargez-la dans « Mes attestations ».",
            AttestationStatus::Revoked => "Votre {$label} (n° {$this->attestation->number}) a été révoquée : elle n'est plus valable.",
            default => "Votre demande d'{$label} a été refusée.",
        };
    }

    private function lower(string $label): string
    {
        return lcfirst($label);
    }
}
