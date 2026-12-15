<?php

use App\Notifications\ContactRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

/* 9.9: contact from the public site — WhatsApp and phone once set, and a form e-mailed to the platform. */

uses(RefreshDatabase::class);

function siteUrl(string $path): string
{
    return rtrim(config('app.url'), '/').$path;
}

$message = fn (array $extra = []) => [
    'name' => 'Leila Ouazzani', 'company' => 'Boulangerie Atlas', 'email' => 'leila@boulangerie.ma',
    'phone' => '0612345678', 'employees' => '14', 'message' => 'Nous démarrons en juin, comment importer les soldes ?', ...$extra,
];

test('WhatsApp and phone show only once they are set', function () {
    config(['site.whatsapp' => null, 'site.phone' => null]);
    $this->get(siteUrl('/contact'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Site/Contact')
        ->where('siteContact', ['whatsapp' => null, 'phone' => null]));

    config(['site.whatsapp' => '212612345678', 'site.phone' => '+212 6 12 34 56 78']);
    $this->get(siteUrl('/'))->assertInertia(fn ($page) => $page
        ->where('siteContact', ['whatsapp' => '212612345678', 'phone' => '+212 6 12 34 56 78']));
});

test('a message is e-mailed to the contact address, the visitor as reply-to', function () use ($message) {
    Notification::fake();
    config(['site.contact_email' => 'contact@conges.ma']);

    $this->from(siteUrl('/contact'))->post(siteUrl('/contact'), $message())
        ->assertRedirect(siteUrl('/contact'))
        ->assertSessionHas('success');

    Notification::assertSentOnDemand(ContactRequest::class, function (ContactRequest $notification, array $channels, AnonymousNotifiable $notifiable) {
        $mail = $notification->toMail($notifiable);

        return $notifiable->routes['mail'] === 'contact@conges.ma'
            && $mail->replyTo === [['leila@boulangerie.ma', 'Leila Ouazzani']]
            && str_contains($mail->subject, 'Boulangerie Atlas')
            && in_array('Employés : 14', $mail->introLines, true);
    });
});

test('without a contact address, messages go to the platform sender address', function () use ($message) {
    Notification::fake();
    config(['site.contact_email' => null, 'mail.from.address' => 'hello@conges.ma']);

    $this->post(siteUrl('/contact'), $message(['company' => '', 'phone' => '', 'employees' => '']))->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(ContactRequest::class, fn ($n, $c, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'hello@conges.ma');
});

test('robots and incomplete messages send nothing', function () use ($message) {
    Notification::fake();

    // The hidden field: looks sent, nothing goes out.
    $this->post(siteUrl('/contact'), $message(['website' => 'http://spam.example']))->assertSessionHas('success');
    $this->post(siteUrl('/contact'), $message(['email' => 'pas-un-email', 'message' => '']))->assertSessionHasErrors(['email', 'message']);

    Notification::assertNothingSent();
});

test('the header and the footer link to the contact page', function () {
    $layout = file_get_contents(resource_path('js/layouts/site-layout.tsx'));

    expect(substr_count($layout, "route('contact')"))->toBe(2)
        ->and($layout)->toContain('siteContact.whatsapp')
        ->toContain('siteContact.phone');
});
